import { Platform } from "react-native";
import * as Notifications from "expo-notifications";
import * as SecureStore from "expo-secure-store";
import Constants from "expo-constants";
import { api, Garden, UserEvent } from "./api";
import { EVENT_CATEGORY, TASK_CATEGORY } from "./notificationActions";
import { planReminders } from "./reminderPlan";

// Show notifications that arrive while the app is open instead of silently dropping them.
if (Platform.OS !== "web") {
  Notifications.setNotificationHandler({
    handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: false }),
  });
}

/** Buttons on notifications: Checked on soil checks, Done and Snooze on maintenance and weather events. */
export async function setupNotificationCategories(): Promise<void> {
  if (Platform.OS === "web") return;
  await Notifications.setNotificationCategoryAsync(TASK_CATEGORY, [
    { identifier: "checked", buttonTitle: "Checked", options: { opensAppToForeground: true } },
  ]);
  await Notifications.setNotificationCategoryAsync(EVENT_CATEGORY, [
    { identifier: "done", buttonTitle: "Done", options: { opensAppToForeground: true } },
    { identifier: "snooze", buttonTitle: "Snooze 1 day", options: { opensAppToForeground: true } },
  ]);
}

export const notificationStatusText =
  "When push notifications are available on this phone, reminders are delivered by the server even if Ekin is closed. Otherwise up to 60 upcoming reminders are scheduled on this device and refreshed whenever you open the app.";

const PUSH_KEY = "ekin-push-token";

/**
 * Register this phone for push notifications from the server, which reach it even when Ekin is closed. Returns the token, or
 * null when push is not available (the web, Expo Go on Android, a missing project ID, or the user has not allowed notifications).
 * In that case reminders stay local.
 */
export async function registerForPush(): Promise<string | null> {
  if (Platform.OS === "web") return null;
  try {
    const projectId = (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId ?? Constants.easConfig?.projectId;
    const token = (await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined)).data;
    await api("/push-tokens", { token, platform: Platform.OS });
    await SecureStore.setItemAsync(PUSH_KEY, token);
    return token;
  } catch {
    return null;
  }
}

/** Tell the server to stop notifying this phone. Call before signing out, while the session still works. */
export async function unregisterPush(): Promise<void> {
  if (Platform.OS === "web") return;
  try {
    const token = await SecureStore.getItemAsync(PUSH_KEY);
    if (token) {
      await api("/push-tokens", { token }, "DELETE");
      await SecureStore.deleteItemAsync(PUSH_KEY);
    }
  } catch {
    // Signing out must never fail because of this; the server also forgets devices that stop responding.
  }
}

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
  await setupNotificationCategories();
  // With push registered the server does the notifying, so local copies would arrive twice.
  if (await registerForPush()) {
    await Notifications.cancelAllScheduledNotificationsAsync();
    return "Push notifications are on: reminders reach this phone even when Ekin is closed.";
  }
  await Notifications.cancelAllScheduledNotificationsAsync();
  const upcoming = planReminders(garden, events);
  for (const item of upcoming)
    await Notifications.scheduleNotificationAsync({
      content: { title: item.title, body: item.body, data: item.data, categoryIdentifier: item.category },
      trigger: {
        type: Notifications.SchedulableTriggerInputTypes.DATE,
        date: item.at,
        channelId: "plant-care",
      },
    });
  return `${upcoming.length} upcoming reminders scheduled on this phone (soil checks, maintenance and weather alerts). Open the app after completing care to schedule the next ones.`;
}
