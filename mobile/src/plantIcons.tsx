import React, { useEffect, useSyncExternalStore } from "react";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import AsyncStorage from "@react-native-async-storage/async-storage";
import { SvgXml } from "react-native-svg";
import { api, Plant } from "./api";

/**
 * Plant pictures. Each plant has a small flat SVG drawn by the AI the first time it is needed and stored on the server (sanitised
 * there); the app downloads what exists, keeps a copy on the phone, and draws them with react-native-svg. Until a drawing exists, or if the
 * server cannot be reached, a vector icon from the icon font stands in, so there is never a blank space or an emoji.
 */
type Glyph = React.ComponentProps<typeof MaterialCommunityIcons>["name"];

const STORAGE_KEY = "ekin-plant-icons-v1";
const FALLBACK: Record<string, Glyph> = {
  basil: "leaf", tomato: "fruit-cherries", rosemary: "sprout", lettuce: "leaf", strawberry: "fruit-cherries", monstera: "flower", aloe: "cactus",
  radish: "sprout", spinach: "leaf", chard: "leaf", kale: "leaf", peas: "seed", bush_beans: "seed", carrot: "carrot",
  beetroot: "carrot", cucumber: "sprout", zucchini: "sprout", pepper: "chili-mild", eggplant: "sprout", parsley: "leaf",
  apple: "food-apple", pear: "fruit-pear", cherry: "fruit-cherries", plum: "tree", peach: "tree", apricot: "tree", fig: "tree",
  olive: "tree", lemon: "fruit-citrus", orange: "fruit-citrus", pomegranate: "tree", grapevine: "fruit-grapes", blueberry: "fruit-cherries",
  raspberry: "fruit-cherries", hazelnut: "tree",
};

let icons: Record<string, string> = {};
const listeners = new Set<() => void>();
const publish = (next: Record<string, string>) => {
  icons = next;
  listeners.forEach((l) => l());
};
const subscribe = (l: () => void) => {
  listeners.add(l);
  return () => listeners.delete(l);
};
let started = false;
let lastFetch = 0;

/** Load the saved drawings, then refresh them from the server. Safe to call more than once; failures keep what is already shown. */
export async function loadPlantIcons(force = false) {
  if (!started) {
    started = true;
    try {
      const saved = await AsyncStorage.getItem(STORAGE_KEY);
      if (saved) publish({ ...JSON.parse(saved), ...icons });
    } catch {
      // No saved copy: the server answer below fills them in.
    }
  } else if (!force || Date.now() - lastFetch < 60000) {
    // Refreshes are rate-limited so every pull-to-refresh does not re-download the set.
    return;
  }
  lastFetch = Date.now();
  try {
    const fresh = await api<{ icons: Record<string, string> }>("/plant-icons");
    publish(fresh.icons);
    AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(fresh.icons)).catch(() => undefined);
  } catch {
    // Offline or not signed in: keep the saved drawings.
  }
}

/** Show a drawing straight away (for example after redrawing one) and keep a copy on the phone. */
export function putPlantIcon(key: string, svg: string) {
  publish({ ...icons, [key]: svg });
  AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(icons)).catch(() => undefined);
}

/** The drawing key of a plant: its AI-estimated name's key if it has one, otherwise its catalogue species. */
export const plantIconKey = (plant: Pick<Plant, "species" | "profile">) => plant.profile?.icon_key ?? plant.species;

const asked = new Map<string, number>();
const RETRY_AFTER_FAILURE_MS = 5 * 60 * 1000;
const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Ask the server to draw a plant's icon the first time it is needed. Nothing is predrawn: the server draws it with the AI, keeps it,
 * and every later request (from anyone) gets the saved drawing. At most one request per key is in flight, and a failure is not
 * retried for five minutes, so a missing drawing never causes a storm of requests.
 */
async function requestIcon(key: string) {
  const last = asked.get(key);
  if (last !== undefined && (last === 0 || Date.now() - last < RETRY_AFTER_FAILURE_MS)) return;
  asked.set(key, 0);
  try {
    for (let attempt = 0; attempt < 6; attempt++) {
      // 202 means another request is already drawing it; wait and ask again.
      const answer = await api<{ key?: string; svg?: string; pending?: boolean }>(key.startsWith("custom:") ? "/plant-icons/custom" : "/plant-icons", { key });
      if (answer.svg) {
        publish({ ...icons, [key]: answer.svg });
        AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(icons)).catch(() => undefined);
        asked.delete(key);
        return;
      }
      await sleep(4000);
    }
    asked.set(key, Date.now());
  } catch {
    asked.set(key, Date.now());
  }
}

/**
 * A plant's picture at the given size: its drawing if there is one. If not, a vector icon stands in while the server draws it
 * (first use only); the drawing then replaces the stand-in without reloading anything.
 */
export function PlantIcon({ species, iconKey, size = 32 }: { species: string; iconKey?: string | null; size?: number }) {
  const all = useSyncExternalStore(subscribe, () => icons);
  const key = iconKey ?? species;
  const svg = all[key];
  useEffect(() => {
    if (!svg) requestIcon(key);
  }, [key, svg]);
  if (svg) return <SvgXml xml={svg} width={size} height={size} />;
  return <MaterialCommunityIcons name={FALLBACK[species] ?? "sprout"} size={Math.round(size * 0.9)} color="#5E8C3A" />;
}
