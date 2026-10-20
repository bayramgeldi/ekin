import AsyncStorage from "@react-native-async-storage/async-storage";
import type { Catalogue, Garden, UserEvent } from "./api";

const KEY = "ekin-snapshot-v1";

export type Snapshot = { garden: Garden; catalogue: Catalogue; events: UserEvent[]; savedAt: string };

/**
 * Keep the last garden the server sent so the app can still show it without a connection. Device storage is not encrypted, so
 * locations are dropped before saving: exact coordinates and plot outlines are never kept in the snapshot.
 */
export function withoutLocations(garden: Garden): Garden {
  return {
    ...garden,
    spaces: garden.spaces.map((space) => ({ ...space, latitude: null, longitude: null, polygon: undefined })),
  };
}

export async function saveSnapshot(garden: Garden, catalogue: Catalogue, events: UserEvent[]): Promise<void> {
  try {
    const snapshot: Snapshot = { garden: withoutLocations(garden), catalogue, events, savedAt: new Date().toISOString() };
    await AsyncStorage.setItem(KEY, JSON.stringify(snapshot));
  } catch {
    // The cache is a convenience; failing to write it must never break the app.
  }
}

export async function loadSnapshot(): Promise<Snapshot | null> {
  try {
    const raw = await AsyncStorage.getItem(KEY);
    if (!raw) return null;
    const snapshot = JSON.parse(raw) as Snapshot;
    return snapshot?.garden && Array.isArray(snapshot.garden.spaces) ? snapshot : null;
  } catch {
    return null;
  }
}

export async function clearSnapshot(): Promise<void> {
  try {
    await AsyncStorage.removeItem(KEY);
  } catch {
    // Nothing to do.
  }
}
