import type { Garden, UserEvent } from "./api";

export const MAX_SCHEDULED = 60;
export type PlannedReminder = { at: Date; title: string; body: string };

// Maintenance and weather events have a date but no time of day; remind at the user's preferred hour on this device.
export const eventReminderTime = (date: string, hour = 9): Date => {
  const [year, month, day] = date.split("-").map(Number);
  return new Date(year, month - 1, day, hour, 0, 0);
};

/**
 * Everything worth a phone notification, earliest first, capped at what the operating system allows us to schedule.
 * Open soil checks keep their due time. Maintenance and weather events fire at the preferred hour on their day.
 * Soil-check events are left out because the same check already comes from the care task.
 */
export function planReminders(garden: Garden, events: UserEvent[], now: Date = new Date()): PlannedReminder[] {
  const checks = garden.spaces.flatMap((space) =>
    space.plants.flatMap((plant) =>
      plant.tasks
        .filter((task) => !task.completed_at)
        .map((task) => ({ at: new Date(task.due_at), title: `Time to check ${plant.name}`, body: task.instruction })),
    ),
  );
  const hour = garden.user.reminder_hour ?? 9;
  const upkeep = events
    .filter((event) => event.type !== "watering")
    .map((event) => ({ at: eventReminderTime(event.date, hour), title: `${event.plant_name}: ${event.title}`, body: event.advice }));
  return [...checks, ...upkeep]
    .filter((item) => item.at.getTime() > now.getTime())
    .sort((a, b) => a.at.getTime() - b.at.getTime())
    .slice(0, MAX_SCHEDULED);
}
