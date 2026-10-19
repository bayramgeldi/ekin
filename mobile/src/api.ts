import { Platform } from "react-native";
import * as SecureStore from "expo-secure-store";

export type Task = {
  id: number;
  kind: string;
  instruction: string;
  due_at: string;
  completed_at: string | null;
};
export type Plant = {
  id: number;
  name: string;
  species: string;
  planted_at: string;
  notes?: string;
  tasks: Task[];
};
export type Space = {
  id: number;
  name: string;
  kind: "pot" | "plot";
  exposure: string;
  latitude: number;
  longitude: number;
  timezone: string;
  indoors: boolean;
  drainage: boolean;
  volume_litres?: number;
  polygon?: number[][];
  plants: Plant[];
};
export type Garden = { user: { name: string; email: string }; spaces: Space[] };
export type Catalogue = Record<
  string,
  { label: string; days: number; tip: string }
>;
const base = (
  process.env.EXPO_PUBLIC_API_URL || "http://localhost:8000/api"
).replace(/\/$/, "");
let token: string | null = null;
// Web sessions stay in memory; native tokens use the operating system's secure storage.
export async function restoreToken() {
  token =
    Platform.OS === "web"
      ? null
      : await SecureStore.getItemAsync("growmate-token");
  return token;
}
export async function saveToken(value: string | null) {
  token = value;
  if (Platform.OS !== "web") {
    if (value) await SecureStore.setItemAsync("growmate-token", value);
    else await SecureStore.deleteItemAsync("growmate-token");
  }
}
export async function api<T>(
  path: string,
  body?: unknown,
  method?: string,
): Promise<T> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 45000);
  try {
    const response = await fetch(base + path, {
      method: method || (body ? "POST" : "GET"),
      signal: controller.signal,
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    if (response.status === 204) return undefined as T;
    const data = await response.json();
    if (!response.ok)
      throw new Error(
        data.errors
          ? Object.values(data.errors).flat().join("\n")
          : data.message || "Request failed.",
      );
    return data;
  } catch (e) {
    if (
      e instanceof Error &&
      (e.name === "AbortError" ||
        e.message === "Failed to fetch" ||
        e.message === "Network request failed")
    )
      throw new Error(
        "Cannot reach the garden API. Check the server and EXPO_PUBLIC_API_URL.",
      );
    throw e;
  } finally {
    clearTimeout(timer);
  }
}
