import { Platform } from "react-native";
import * as SecureStore from "expo-secure-store";
import { notifyAiBlock } from "./aiBlock";
import { parseSse, StreamEvent } from "./stream";

export type Task = {
  id: number;
  kind: string;
  instruction: string;
  due_at: string;
  completed_at: string | null;
  observation?: "dry" | "damp" | "wet" | null;
};
/** Care details estimated by the AI for a plant outside the built-in catalogue. Growth stages follow its closest catalogue species. */
export type PlantProfile = {
  label: string;
  scientific_name?: string | null;
  template?: string;
  /** The key of this plant's shared drawing (set by the server once the plant is saved). */
  icon_key?: string;
  watering_days: number;
  light: "sun" | "partial" | "shade";
  tip: string;
  confidence?: "high" | "medium" | "low" | null;
};
export type IdentifyCandidate = {
  name: string;
  scientific_name: string | null;
  confidence: "high" | "medium" | "low";
  /** The catalogue species to use (the exact match, or the closest one when the plant is not in the catalogue). */
  species: string;
  catalogue_match: boolean;
  species_label: string;
  profile: PlantProfile | null;
};
export type IdentifyResult = { mode: "ai" | "limit" | "unavailable" | "not_a_plant"; message: string | null; candidates: IdentifyCandidate[] };
export type Plant = {
  id: number;
  name: string;
  species: string;
  planted_at: string;
  notes?: string;
  interval_adjust?: number;
  /** Present when the plant was added from a photo or an AI idea and is not in the built-in catalogue. */
  profile?: PlantProfile | null;
  /** Whole years old on the planting date (for trees bought as saplings or planted long ago). */
  age_at_planting?: number | null;
  /** Where the plant is in its life (computed by the server). */
  stage?: PlantStage;
  tasks: Task[];
};
export type PlantStage = { key: string; label: string; age_days: number; age_label?: string; progress_percent: number; season?: string | null };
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
  /** A yearly task for a long-lived plant: it stays on the list through its month, identified by `key_date`. */
  monthly?: boolean;
};
export type PlantWithSpace = Plant & { space: Space };
export type User = {
  id?: number;
  name: string;
  email: string;
  google_linked?: boolean;
  /** Which sign-in is linked to the account: Google, Apple, or none (password only). */
  sign_in_provider?: "google.com" | "apple.com" | null;
  email_verified?: boolean;
  reminder_hour?: number;
  weekly_digest?: boolean;
  planting_reminders?: boolean;
  is_pro?: boolean;
  /** Whether AI-written explanations are added to planting suggestions (they cost AI calls). */
  ai_explanations?: boolean;
};
export type AiUsage = {
  used: number;
  limit: number;
  resets_at: string;
  plan: "free" | "pro";
  plan_expires_at: string | null;
  /** Where Pro comes from: bought in the store (can be managed there), or included with the account by an admin. Null on the free plan. */
  plan_source: "store" | "granted" | null;
  /** Why AI cannot be used right now, if it cannot: an unconfirmed account, or the month's allowance used up. */
  blocked: "verify" | "limit" | null;
  free_limit: number;
  pro_limit: number;
  /** True on a development server: the paywall then offers a button that grants Pro without paying. */
  dev_unlock: boolean;
};
export type Garden = { user: User; spaces: Space[]; archived_count?: number };
/** Open-data details for a plant name (GBIF, Wikipedia, Wikimedia Commons), as returned by GET /plant-lookup. */
export type PlantLookup = {
  query: string;
  status: "found" | "not_found" | "unavailable";
  plant?: { scientific_name: string; common_name: string | null; family: string | null; rank: string; gbif_key: number };
  summary?: { text: string; description: string | null; source_url: string; license: string } | null;
  /** Only present when the photo's licence allows reuse; show the author and licence beside it. */
  image?: { url: string; /** A bigger version for the full-screen view (older cached answers do not have one). */ large_url?: string | null; width: number | null; height: number | null; license: string; license_url: string | null; author: string | null; source_url: string } | null;
  sources?: { name: string; url: string; license: string }[];
};
export type Catalogue = Record<
  string,
  { label: string; days: number; tip: string; type?: "annual" | "houseplant" | "tree" | "shrub" | "vine"; companions?: { good: string[]; avoid: string[] } }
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
  type: "planted" | "check" | "note" | "harvest" | "milestone" | "measurement" | "archived";
  date: string;
  body: string;
  by: string | null;
  deletable: boolean;
  milestone?: string | null;
  value?: number | null;
};
export type LifecycleStage = { key: string; label: string; start_day: number; state: "done" | "current" | "upcoming"; starts_on: string | null };
export type Season = {
  hemisphere: "north" | "south";
  type: "tree" | "shrub" | "vine";
  evergreen: boolean;
  phase: { key: string; label: string; summary: string; focus: string };
  next: { key: string; label: string; in_days: number; date: string } | null;
  harvest_months: number[];
  calendar: { month: number; phase: string }[];
};
export type Lifecycle = {
  plant_id: number;
  species: string;
  age_days: number;
  age_label: string;
  perennial: boolean;
  season: Season | null;
  basis: "age" | "observation";
  observed: { stage: string; date: string } | null;
  current: { key: string; label: string; summary: string; focus: string };
  next: { key: string; label: string; in_days: number; date: string } | null;
  progress_percent: number;
  progress_toward: string;
  harvest: { days_to_first: number; from: string; to: string | null; started: boolean } | null;
  stages: LifecycleStage[];
  stage_options: { key: string; label: string }[];
};
export type ArchiveReason = "finished" | "died" | "removed" | "other";
export type ArchivedPlant = {
  id: number;
  name: string;
  species: string;
  space_id: number;
  space_name: string | null;
  planted_at: string;
  archived_at: string;
  archive_reason: ArchiveReason | null;
  days_grown: number;
  harvests: number;
  checks_done: number;
};
export type PlantHistory = {
  plant: {
    id: number; name: string; species: string; label: string; space_id: number; space_name: string | null; planted_at: string;
    archived: boolean; archived_at: string | null; archive_reason: ArchiveReason | null; archive_note: string | null;
  };
  stats: {
    planted_at: string; ended_on: string; days_grown: number; checks_done: number;
    soil: { dry: number; damp: number; wet: number; observed: number };
    harvests: number; first_harvest_day: number | null; typical_first_harvest_day: number | null; notes: number;
    milestones: { stage: string; label: string; date: string; day: number }[];
    measurements: { date: string; value: number }[];
    growth: { from: number; to: number; cm_per_week: number } | null;
    learned_interval_adjust: number;
  };
  lifecycle: Lifecycle;
  lessons: string[];
  lessons_mode: "rules" | "ai";
};
export type Insights = {
  archived_plants: number;
  species: {
    species: string; label: string; plants: number; finished: number; died: number; removed: number;
    avg_days_grown: number | null; avg_first_harvest_day: number | null; typical_first_harvest_day: number | null; notes: string[];
  }[];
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
/** An extra idea from the AI that suits the place and season; checked against the same climate rules and labelled as an estimate. */
export type AiExtra = Omit<PlantSuggestion, "label" | "sources"> & {
  ai_estimated: true;
  name: string;
  scientific_name: string | null;
  species_label: string;
  profile: PlantProfile;
};
export type SuggestionResult = {
  space_id: number; planting_date: string; mode: "ai" | "rules";
  climate: { status: string; note: string; reference_years?: number[]; fetched_at?: string;
    months?: Record<string, { mean_c: number; low_p10_c: number; high_p90_c: number; frost_frequency: number; mean_monthly_rain_mm: number }> };
  forecast: { status: string; days?: { date: string; min_c: number; max_c: number; rain_mm: number }[] };
  suggestions: PlantSuggestion[]; warnings: string[];
  ai_extras?: AiExtra[];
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
  const timer = setTimeout(() => controller.abort(), ["/helper", "/plant-suggestions", "/digest/summary"].includes(path) || path.endsWith("/events/advice") || path.endsWith("/symptoms/explain") || path.endsWith("/history/lessons") ? 50000 : 45000);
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
    notifyAiBlock(response.headers.get("X-Ai-Block"));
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

/**
 * POST and read a server-sent event stream (the AI answers). `onDelta` gets each piece of text as it arrives; the promise
 * resolves with the final `done` event, whose fields replace what was streamed (it is validated, or a rule-based fallback).
 * XMLHttpRequest is used because React Native's fetch cannot read a response body while it is still arriving.
 */
export function streamApi<T extends Record<string, unknown>>(
  path: string,
  input: { json?: unknown; form?: FormData },
  onDelta: (text: string) => void,
  signal?: AbortSignal,
): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    let seen = 0;
    let rest = "";
    let finished = false;
    const finish = (fn: () => void) => {
      if (finished) return;
      finished = true;
      fn();
    };
    const consume = () => {
      const text = xhr.responseText || "";
      const parsed = parseSse(rest + text.slice(seen));
      seen = text.length;
      rest = parsed.rest;
      for (const event of parsed.events as StreamEvent[]) {
        if (event.type === "delta") onDelta(event.text);
        else if (event.type === "error") finish(() => reject(new Error(event.message || "Something went wrong.")));
        else if (event.type === "done") {
          const { type: _type, ...result } = event;
          notifyAiBlock((result as { ai_block?: unknown }).ai_block);
          finish(() => resolve(result as T));
        }
      }
    };
    xhr.open("POST", base + path);
    xhr.setRequestHeader("Accept", "text/event-stream");
    if (token) xhr.setRequestHeader("Authorization", `Bearer ${token}`);
    if (input.json !== undefined) xhr.setRequestHeader("Content-Type", "application/json");
    xhr.timeout = 70000;
    xhr.onprogress = () => {
      if (xhr.status === 200) consume();
    };
    xhr.onload = () => {
      if (xhr.status === 200) {
        consume();
        finish(() => reject(new Error("The answer was cut off. Please try again.")));
        return;
      }
      let message = "Request failed.";
      try {
        const data = JSON.parse(xhr.responseText);
        message = data.errors ? (Object.values(data.errors).flat() as string[]).join("\n") : data.message || message;
      } catch {
        // Not JSON: keep the generic message.
      }
      finish(() => reject(new Error(message)));
    };
    xhr.onerror = () => finish(() => reject(new Error(NETWORK_ERROR)));
    xhr.ontimeout = () => finish(() => reject(new Error(NETWORK_ERROR)));
    xhr.onabort = () => finish(() => reject(new Error("Stopped.")));
    signal?.addEventListener("abort", () => xhr.abort());
    xhr.send(input.form ?? (input.json !== undefined ? JSON.stringify(input.json) : undefined));
  });
}

/**
 * Upload a photo (multipart) and read the JSON reply. XMLHttpRequest is used instead of fetch because Expo's fetch rejects the
 * {uri, name, type} file descriptor that React Native uses for local files ("Unsupported FormDataPart implementation").
 */
export function uploadApi<T>(path: string, form: FormData): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", base + path);
    xhr.setRequestHeader("Accept", "application/json");
    if (token) xhr.setRequestHeader("Authorization", `Bearer ${token}`);
    xhr.timeout = 60000;
    xhr.onload = () => {
      let data: any = null;
      try {
        data = JSON.parse(xhr.responseText);
      } catch {
        // Not JSON: fall through to the generic message.
      }
      notifyAiBlock(xhr.getResponseHeader("X-Ai-Block") ?? data?.ai_block);
      if (xhr.status >= 200 && xhr.status < 300 && data) resolve(data as T);
      else reject(new Error(data?.errors ? (Object.values(data.errors).flat() as string[]).join("\n") : data?.message || "Request failed."));
    };
    xhr.onerror = () => reject(new Error(NETWORK_ERROR));
    xhr.ontimeout = () => reject(new Error(NETWORK_ERROR));
    xhr.send(form);
  });
}
