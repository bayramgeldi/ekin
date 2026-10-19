import { Platform } from "react-native";
import * as Notifications from "expo-notifications";
import { Garden, UserEvent } from "./api";
import { planReminders } from "./reminderPlan";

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
  const upcoming = planReminders(garden, events);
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
