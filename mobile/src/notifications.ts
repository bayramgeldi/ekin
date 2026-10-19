import { Platform } from "react-native";
import * as Notifications from "expo-notifications";
import { Garden, UserEvent } from "./api";

const MAX_SCHEDULED = 60;
// Maintenance and weather events have a date but no time of day; remind at the user's preferred hour on this device.
export const eventReminderTime = (date: string, hour = 9): Date => {
  const [year, month, day] = date.split("-").map(Number);
  return new Date(year, month - 1, day, hour, 0, 0);
};

export async function syncReminders(garden: Garden, events: UserEvent[] = []): Promise<string> {
  if (Platform.OS === "web")
    return "Phone reminders are available in the iOS and Android app. Your checklist is available here.";
  if (Platform.OS === "android")
    await Notifications.setNotificationChannelAsync("plant-care", {
      name: "Plant care",
      importance: Notifications.AndroidImportance.DEFAULT,
    });
  const permission = await Notifications.requestPermissionsAsync();
  if (!permission.granted)
    return "Notifications are disabled. Your care checklist will still show upcoming checks.";
  await Notifications.cancelAllScheduledNotificationsAsync();
  const checks = garden.spaces.flatMap((s) =>
    s.plants.flatMap((p) =>
      p.tasks
        .filter((t) => !t.completed_at)
        .map((t) => ({
          at: new Date(t.due_at),
          title: `Time to check ${p.name}`,
          body: t.instruction,
        })),
    ),
  );
  // Soil checks already come from care tasks above, so watering events are not scheduled twice.
  const upkeep = events
    .filter((e) => e.type !== "watering")
    .map((e) => ({
      at: eventReminderTime(e.date, garden.user.reminder_hour ?? 9),
      title: `${e.plant_name}: ${e.title}`,
      body: e.advice,
    }));
  const upcoming = [...checks, ...upkeep]
    .filter((x) => x.at.getTime() > Date.now())
    .sort((a, b) => a.at.getTime() - b.at.getTime())
    .slice(0, MAX_SCHEDULED);
  for (const item of upcoming)
    await Notifications.scheduleNotificationAsync({
      content: { title: item.title, body: item.body },
      trigger: {
        type: Notifications.SchedulableTriggerInputTypes.DATE,
        date: item.at,
        channelId: "plant-care",
      },
    });
  return `${upcoming.length} upcoming reminders scheduled on this phone (soil checks, maintenance and weather alerts). Open the app after completing care to schedule the next ones.`;
}
