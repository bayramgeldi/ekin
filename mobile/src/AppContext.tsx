import React, { createContext, useContext } from "react";
import type { ArchiveReason, Catalogue, Garden, PlantProfile, PlantWithSpace, Space, Task, UserEvent } from "./api";

export type Page = "garden" | "care" | "spaces" | "helper" | "suggestions" | "account" | "history";
export type HelperMode = "guided" | "ask" | "photo";
export type TaskWithPlant = { plant: PlantWithSpace; task: Task };

/** Everything the signed-in screens need from the app shell: data, and the actions that change it. */
export type AppApi = {
  garden: Garden;
  catalogue: Catalogue;
  events: UserEvent[];
  plants: PlantWithSpace[];
  /** Open soil checks, earliest first. */
  tasks: TaskWithPlant[];
  due: TaskWithPlant[];
  /** Maintenance and weather events (soil checks are listed from `tasks`). */
  upkeep: UserEvent[];
  upkeepNow: UserEvent[];
  busy: boolean;
  /** Bumped whenever data changed, so cards that fetch their own data can reload. */
  dataVersion: number;
  run: (action: () => Promise<void>) => Promise<void>;
  load: () => Promise<Garden>;
  setNotice: (message: string) => void;
  go: (page: Page) => void;
  openPlantForm: () => void;
  openSpaceForm: () => void;
  editPlant: (plant: PlantWithSpace) => void;
  editSpace: (space: Space) => void;
  showPlant: (plantId: number) => void;
  /** Open the plant helper, optionally on a given plant and mode. */
  askHelper: (plantId: number, mode?: HelperMode) => void;
  helperPlantId: string;
  openSuggestions: (spaceId?: string) => void;
  suggestSpace: string;
  /** Start adding a plant the suggestions or calendar recommended. */
  startPlanting: (species: string, label: string, space: Space, intendedDate: string, profile?: PlantProfile | null) => void;
  markEventDone: (event: UserEvent) => Promise<void>;
  snoozeEvent: (event: UserEvent) => Promise<void>;
  changeReminderHour: (hour: number) => Promise<void>;
  completeTask: (taskId: number, soil?: "dry" | "damp" | "wet") => Promise<void>;
  shareSpace: (space: Space) => void;
  /** Archived plants (kept for learning) and the screen that lists them. */
  archivedCount: number;
  openHistory: () => void;
  showHistory: (plantId: number) => void;
  archivePlant: (plant: PlantWithSpace, reason: ArchiveReason, note: string) => Promise<void>;
  /** Show a "…Undo" bar after something was deleted. */
  offerUndo: (message: string, restore: () => Promise<void>) => void;
};

const AppContext = createContext<AppApi | null>(null);
export const AppProvider = AppContext.Provider;

export function useApp(): AppApi {
  const value = useContext(AppContext);
  if (!value) throw new Error("useApp must be used inside the signed-in app shell.");
  return value;
}
