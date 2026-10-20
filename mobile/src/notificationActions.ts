// Turns a tap on a notification (or one of its action buttons) into something the app should do. Pure logic, no React Native
// imports, so it can be tested without a device.

export const TASK_CATEGORY = "care-task";
export const EVENT_CATEGORY = "care-event";
// What the system reports when the notification itself is tapped rather than one of its buttons.
export const DEFAULT_ACTION = "expo.modules.notifications.actions.DEFAULT";

export type NotificationAction =
  | { kind: "complete-task"; taskId: number }
  | { kind: "event-done"; plantId: number; eventId: string; keyDate: string }
  | { kind: "event-snooze"; plantId: number; eventId: string; keyDate: string }
  | { kind: "open"; tab: "garden" | "care" | "suggestions" };

const whole = (value: unknown): number | null => {
  const n = typeof value === "string" && value.trim() !== "" ? Number(value) : value;
  return typeof n === "number" && Number.isInteger(n) && n > 0 ? n : null;
};
const text = (value: unknown, pattern: RegExp): string | null => (typeof value === "string" && pattern.test(value) ? value : null);

export function interpretResponse(actionIdentifier: string, data: unknown): NotificationAction | null {
  if (!data || typeof data !== "object") return null;
  const d = data as Record<string, unknown>;
  switch (d.kind) {
    case "task": {
      const taskId = whole(d.task_id);
      if (actionIdentifier === "checked" && taskId) return { kind: "complete-task", taskId };
      return { kind: "open", tab: "care" };
    }
    case "event": {
      const plantId = whole(d.plant_id);
      const eventId = text(d.event_id, /^[a-z0-9-]{1,64}$/);
      const keyDate = text(d.key_date, /^\d{4}-\d{2}-\d{2}$/);
      if (plantId && eventId && keyDate && actionIdentifier === "done") return { kind: "event-done", plantId, eventId, keyDate };
      if (plantId && eventId && keyDate && actionIdentifier === "snooze") return { kind: "event-snooze", plantId, eventId, keyDate };
      return { kind: "open", tab: "care" };
    }
    case "digest":
      return { kind: "open", tab: "garden" };
    case "planting":
      return { kind: "open", tab: "suggestions" };
    default:
      return null;
  }
}
