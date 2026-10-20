import { Platform } from "react-native";
import * as SecureStore from "expo-secure-store";

export type Task = {
  id: number;
  kind: string;
  instruction: string;
  due_at: string;
  completed_at: string | null;
  observation?: "dry" | "damp" | "wet" | null;
};
export type Plant = {
  id: number;
  name: string;
  species: string;
  planted_at: string;
  notes?: string;
  interval_adjust?: number;
  tasks: Task[];
};
export type Space = {
  id: number;
  name: string;
  kind: "pot" | "plot";
  exposure: string;
  latitude: number | null;
  longitude: number | null;
  timezone: string;
  indoors: boolean;
  drainage: boolean;
  volume_litres?: number;
  polygon?: number[][];
  /** Whether the signed-in user owns this space or was invited into it. */
  role?: "owner" | "member";
  owner_name?: string;
  plants: Plant[];
};
export type UserEvent = {
  id: string;
  type: "watering" | "maintenance" | "weather";
  title: string;
  date: string;
  key_date: string;
  due_at: string | null;
  overdue: boolean;
  advice: string;
  plant_id: number;
  plant_name: string;
  species: string;
  space_name: string;
};
export type PlantWithSpace = Plant & { space: Space };
export type User = {
  id?: number;
  name: string;
  email: string;
  google_linked?: boolean;
  email_verified?: boolean;
  reminder_hour?: number;
  weekly_digest?: boolean;
  planting_reminders?: boolean;
};
export type Garden = { user: User; spaces: Space[] };
export type Catalogue = Record<
  string,
  { label: string; days: number; tip: string; companions?: { good: string[]; avoid: string[] } }
>;
export type ScheduleFactor = { label: string; days: number; change: number | null };
export type Recommendation = {
  interval_days: number;
  instruction: string;
  factors: ScheduleFactor[];
  weather: { status: string; note?: string };
};
export type JournalItem = {
  id: string;
  type: "planted" | "check" | "note" | "harvest";
  date: string;
  body: string;
  by: string | null;
  deletable: boolean;
};
export type SymptomOptions = {
  area: Record<string, string>;
  symptom: Record<string, { label: string; area: string }>;
  soil: Record<string, string>;
  watering: Record<string, string>;
  light: Record<string, string>;
  recent_change: Record<string, string>;
  onset: Record<string, string>;
  pests_seen: Record<string, string>;
};
export type SymptomAnswers = {
  symptom: string;
  soil?: string;
  watering?: string;
  light?: string;
  recent_change?: string;
  onset?: string;
  pests_seen?: string;
};
export type SymptomCause = {
  id: string;
  label: string;
  likelihood: "high" | "medium" | "low";
  because: string[];
  checks: string[];
  actions: string[];
};
export type SymptomResult = {
  symptom: string;
  causes: SymptomCause[];
  enough_information: boolean;
  disclaimer: string;
  mode: "rules" | "ai";
  summary: string;
};
export type CalendarMonth = {
  month: number;
  year: number;
  label: string;
  current: boolean;
  crops: { species: string; label: string; difficulty: "easy" | "moderate" | "hard"; suitability: "good_fit" | "conditional_fit"; harvest_days: number[]; warning: string | null }[];
};
export type CalendarResult = {
  space_id: number;
  space_name: string;
  climate: { status: string; note: string | null };
  months: CalendarMonth[];
};
export type Digest = {
  period: { from: string; to: string; until: string };
  plants: number;
  stats: { checks_done: number; harvests: number; overdue: number; upkeep_coming: number };
  risks: { plant: string; title: string; date: string }[];
  upcoming: { plant: string; title: string; date: string }[];
  summary: string;
  mode: "rules" | "ai";
};
export type Members = {
  space_id: number;
  role: "owner" | "member";
  owner: { id: number; name: string };
  members: { id: number; name: string }[];
  invites: { code: string; expires_at: string }[];
};
export type PlantSuggestion = {
  species: string; label: string; difficulty: "easy" | "moderate" | "hard";
  difficulty_reason: string; suitability: "good_fit" | "conditional_fit";
  planting_method: string; harvest_days: number[]; min_volume_litres: number;
  light: string[]; growing_months: number[]; warnings: string[]; advice: string; sources: string[];
};
export type SuggestionResult = {
  space_id: number; planting_date: string; mode: "ai" | "rules";
  climate: { status: string; note: string; reference_years?: number[]; fetched_at?: string;
    months?: Record<string, { mean_c: number; low_p10_c: number; high_p90_c: number; frost_frequency: number; mean_monthly_rain_mm: number }> };
  forecast: { status: string; days?: { date: string; min_c: number; max_c: number; rain_mm: number }[] };
  suggestions: PlantSuggestion[]; warnings: string[];
  excluded: { species: string; label: string; reasons: string[] }[];
};
/** The message shown when the server cannot be reached at all (offline, wrong address or the server is down). */
export const NETWORK_ERROR = "Cannot reach the garden API. Check the server and EXPO_PUBLIC_API_URL.";
export const isNetworkError = (e: unknown) => e instanceof Error && e.message === NETWORK_ERROR;
const base = (
  process.env.EXPO_PUBLIC_API_URL || "http://localhost:8000/api"
).replace(/\/$/, "");
let token: string | null = null;
// Web sessions stay in memory; native tokens use the operating system's secure storage.
async function restoreNativeToken() {
  const current = await SecureStore.getItemAsync("ekin-token");
  const legacy = await SecureStore.getItemAsync("growmate-token");
  if (current) {
    if (legacy) await SecureStore.deleteItemAsync("growmate-token");
    return current;
  }
  if (legacy) {
    await SecureStore.setItemAsync("ekin-token", legacy);
    await SecureStore.deleteItemAsync("growmate-token");
  }
  return legacy;
}
export async function restoreToken() {
  token =
    Platform.OS === "web"
      ? null
      : await restoreNativeToken();
  return token;
}
export async function saveToken(value: string | null) {
  token = value;
  if (Platform.OS !== "web") {
    if (value) await SecureStore.setItemAsync("ekin-token", value);
    else await SecureStore.deleteItemAsync("ekin-token");
    await SecureStore.deleteItemAsync("growmate-token");
  }
}
export async function api<T>(
  path: string,
  body?: unknown,
  method?: string,
): Promise<T> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), ["/helper", "/plant-suggestions", "/digest/summary"].includes(path) || path.endsWith("/events/advice") || path.endsWith("/symptoms/explain") ? 100000 : 45000);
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
        NETWORK_ERROR,
      );
    throw e;
  } finally {
    clearTimeout(timer);
  }
}
