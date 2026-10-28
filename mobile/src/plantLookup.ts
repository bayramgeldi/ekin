import { useCallback, useEffect, useState } from "react";
import AsyncStorage from "@react-native-async-storage/async-storage";
import { api, PlantLookup } from "./api";

/**
 * Open-data details for a plant (GBIF, Wikipedia, Wikimedia Commons), fetched through the server, which keeps its own cache. The app
 * adds three layers so a screen full of plants never turns into a burst of requests: answers are kept in memory and on the phone for
 * two weeks, the same plant is only ever asked for once at a time, and at most three requests are in flight together. A plant the
 * server could not look up right now ("unavailable") is not kept, so the next visit tries again.
 */
const STORAGE_KEY = "ekin-plant-lookups-v1";
const MAX_AGE_MS = 14 * 24 * 60 * 60 * 1000;
const MAX_ENTRIES = 120;
const CONCURRENCY = 3;

type Entry = { at: number; data: PlantLookup };
const kept = new Map<string, Entry>();
const inFlight = new Map<string, Promise<PlantLookup>>();
let loaded: Promise<void> | null = null;
let active = 0;
const waiting: (() => void)[] = [];

/** Read the copy saved on the phone once; a missing or damaged copy just means the first lookups go to the server. */
function restore(): Promise<void> {
  loaded ??= AsyncStorage.getItem(STORAGE_KEY)
    .then((saved) => {
      const entries: [string, Entry][] = saved ? JSON.parse(saved) : [];
      for (const [key, entry] of entries) if (Date.now() - entry.at < MAX_AGE_MS && !kept.has(key)) kept.set(key, entry);
    })
    .catch(() => undefined);
  return loaded;
}
let saveTimer: ReturnType<typeof setTimeout> | undefined;
function persist() {
  clearTimeout(saveTimer);
  saveTimer = setTimeout(() => {
    const newest = [...kept.entries()].sort((a, b) => b[1].at - a[1].at).slice(0, MAX_ENTRIES);
    AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(newest)).catch(() => undefined);
  }, 1000);
}

async function slot<T>(work: () => Promise<T>): Promise<T> {
  if (active >= CONCURRENCY) await new Promise<void>((resolve) => waiting.push(resolve));
  active++;
  try {
    return await work();
  } finally {
    active--;
    waiting.shift()?.();
  }
}

/** The details at a server path ("species/tomato" or "?q=…"), from the caches when possible. */
async function fetchLookup(key: string, path: string): Promise<PlantLookup> {
  await restore();
  const hit = kept.get(key);
  if (hit && Date.now() - hit.at < MAX_AGE_MS) return hit.data;
  const pending = inFlight.get(key);
  if (pending) return pending;
  const request = slot(() => api<PlantLookup>(path))
    .then((data) => {
      if (data.status === "unavailable") throw new Error("unavailable");
      kept.set(key, { at: Date.now(), data });
      persist();
      return data;
    })
    .finally(() => inFlight.delete(key));
  inFlight.set(key, request);
  return request;
}

/** A catalogue plant by its key (works before sign-in, so the onboarding can use it). */
export const lookupSpecies = (species: string) => fetchLookup(`s:${species}`, `/plant-lookup/species/${encodeURIComponent(species)}`);
/** Any plant by name (signed in). */
export const lookupName = (name: string) => {
  const q = name.trim().toLowerCase();
  return fetchLookup(`q:${q}`, `/plant-lookup?q=${encodeURIComponent(q)}`);
};

/** What to look up: a catalogue plant by key, or any other plant by name. */
export type LookupTarget = { species: string } | { name: string };

/** Details for one plant, with loading and failure states. `data` is null while loading and for a plant that was not found. */
export function usePlantLookup(target: LookupTarget) {
  const cacheKey = "species" in target ? `s:${target.species}` : `q:${target.name.trim().toLowerCase()}`;
  const [data, setData] = useState<PlantLookup | null>(kept.get(cacheKey)?.data ?? null);
  const [failed, setFailed] = useState(false);
  const run = useCallback(() => {
    let cancelled = false;
    setFailed(false);
    (("species" in target ? lookupSpecies(target.species) : lookupName(target.name)) as Promise<PlantLookup>)
      .then((result) => !cancelled && setData(result))
      .catch(() => !cancelled && setFailed(true));
    return () => {
      cancelled = true;
    };
    // The key identifies the target, so the effect re-runs only when the plant changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cacheKey]);
  useEffect(() => run(), [run]);
  const found = data?.status === "found" && data.plant ? data : null;
  return { data: found, loading: !data && !failed, notFound: !!data && !found, failed, retry: () => { setData(null); run(); } };
}
