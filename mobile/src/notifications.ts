import { Platform } from "react-native";
import * as Notifications from "expo-notifications";
import { Garden } from "./api";

export async function syncReminders(garden: Garden): Promise<string> {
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
  const tasks = garden.spaces.flatMap((s) =>
    s.plants.flatMap((p) =>
      p.tasks
        .filter((t) => !t.completed_at)
        .map((t) => ({ plant: p.name, task: t })),
    ),
  );
  const upcoming = tasks
    .filter((x) => new Date(x.task.due_at).getTime() > Date.now())
    .sort((a, b) => Date.parse(a.task.due_at) - Date.parse(b.task.due_at))
    .slice(0, 60);
  for (const { plant, task } of upcoming)
    await Notifications.scheduleNotificationAsync({
      content: { title: `Time to check ${plant}`, body: task.instruction },
      trigger: {
        type: Notifications.SchedulableTriggerInputTypes.DATE,
        date: new Date(task.due_at),
        channelId: "plant-care",
      },
    });
  return `${upcoming.length} upcoming reminders scheduled on this phone. Open the app after completing care to schedule the next check.`;
}
