import { getApps, initializeApp } from "firebase/app";
import { Auth, initializeAuth, inMemoryPersistence } from "firebase/auth";
import Constants, { ExecutionEnvironment } from "expo-constants";
import { Platform } from "react-native";

const settings = {
  apiKey: process.env.EXPO_PUBLIC_FIREBASE_API_KEY,
  authDomain: process.env.EXPO_PUBLIC_FIREBASE_AUTH_DOMAIN,
  projectId: process.env.EXPO_PUBLIC_FIREBASE_PROJECT_ID,
  appId: process.env.EXPO_PUBLIC_FIREBASE_APP_ID,
};
let auth: Auth | undefined;
/** Why Firebase itself (used by both Google and Apple sign-in) cannot be used, or null when it is configured. */
export function firebaseConfigurationProblem(): string | null {
  return !settings.apiKey || !settings.authDomain || !settings.projectId || !settings.appId ? "Sign-in is not configured for this build yet." : null;
}
export function googleConfigurationProblem(): string | null {
  if (Platform.OS !== "web" && Constants.executionEnvironment === ExecutionEnvironment.StoreClient) {
    return "Google sign-in requires the Ekin development build. Email login is available in Expo Go.";
  }
  if (!settings.apiKey || !settings.authDomain || !settings.projectId || !settings.appId) return "Google sign-in is not configured for this build yet.";
  if (Platform.OS !== "web" && !process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID) return "Google sign-in needs the Google web OAuth client ID.";
  if (Platform.OS === "ios" && !process.env.EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID) return "Google sign-in needs the iOS OAuth client ID.";
  return null;
}
export function firebaseAuth(): Auth {
  if (!settings.apiKey || !settings.authDomain || !settings.projectId || !settings.appId) throw new Error("Firebase client configuration is missing.");
  if (!auth) {
    const app = getApps().find((item) => item.name === "ekin") || initializeApp(settings, "ekin");
    // Ekin persists only its API token in native SecureStore. Firebase's session
    // stays in memory and is never written to unencrypted AsyncStorage.
    auth = initializeAuth(app, { persistence: inMemoryPersistence });
  }
  return auth;
}
