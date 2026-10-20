import { useEffect, useState } from "react";
import * as Location from "expo-location";
import { api, Garden, PlantProfile, PlantWithSpace, Space } from "./api";
import { confirmDelete, today } from "./components";

type Deps = {
  garden: Garden | null;
  run: (action: () => Promise<void>) => Promise<void>;
  load: () => Promise<Garden>;
  setNotice: (message: string) => void;
  offerUndo: (message: string, restore: () => Promise<void>) => void;
};
type Editing = { type: "plant" | "space"; id: number } | null;

/** State and actions for the add/edit plant and space sheets. */
export function useForms({ garden, run, load, setNotice, offerUndo }: Deps) {
  const [form, setForm] = useState<"space" | "plant" | null>(null);
  const [editing, setEditing] = useState<Editing>(null);
  // Space form
  const [spaceName, setSpaceName] = useState("");
  const [kind, setKind] = useState("pot");
  const [exposure, setExposure] = useState("sun");
  const [indoors, setIndoors] = useState(false);
  const [drainage, setDrainage] = useState(true);
  const [volume, setVolume] = useState("10");
  const [lat, setLat] = useState("");
  const [lon, setLon] = useState("");
  const [timezone, setTimezone] = useState(Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC");
  const [polygon, setPolygon] = useState<number[][]>([]);
  // Plant form
  const [plantName, setPlantName] = useState("");
  const [species, setSpecies] = useState("basil");
  const [spaceId, setSpaceId] = useState("");
  const [planted, setPlanted] = useState(today());
  const [notes, setNotes] = useState("");
  const [ageAtPlanting, setAgeAtPlanting] = useState("");
  const [plantingContext, setPlantingContext] = useState("");
  const [plantingConfirmed, setPlantingConfirmed] = useState(true);
  /** AI-estimated care for a plant outside the catalogue (from a photo or an AI idea); null for catalogue plants. */
  const [profile, setProfile] = useState<PlantProfile | null>(null);

  // Closing the form always leaves edit mode, however it was closed.
  useEffect(() => {
    if (!form) setEditing(null);
  }, [form]);

  const validCoords =
    lat.trim() !== "" && lon.trim() !== "" && Number.isFinite(Number(lat)) && Number.isFinite(Number(lon)) &&
    Math.abs(Number(lat)) <= 90 && Math.abs(Number(lon)) <= 180;
  // Indoor pots only need a timezone; outdoor spaces and plots need coordinates for weather and the map.
  const coordsRequired = !indoors || kind === "plot";
  const coordsBlank = lat.trim() === "" && lon.trim() === "";

  async function locate() {
    await run(async () => {
      const permission = await Location.requestForegroundPermissionsAsync();
      if (!permission.granted) throw new Error("Location permission was declined. Enter coordinates manually.");
      const position = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      setLat(String(position.coords.latitude));
      setLon(String(position.coords.longitude));
      setPolygon([]);
    });
  }

  async function createSpace() {
    await run(async () => {
      if (!(coordsBlank && !coordsRequired) && !validCoords) throw new Error("Enter valid latitude and longitude, or use your location.");
      if (kind === "plot" && polygon.length < 3 && !editing) throw new Error("Tap at least three points on the map to outline your plot.");
      const body = {
        name: spaceName,
        kind,
        exposure,
        indoors,
        drainage,
        latitude: coordsBlank ? null : Number(lat),
        longitude: coordsBlank ? null : Number(lon),
        timezone,
        volume_litres: kind === "pot" ? Number(volume) : null,
        // When editing, an untouched map keeps the saved outline.
        ...(kind === "plot" ? (polygon.length >= 3 || !editing ? { polygon } : {}) : { polygon: null }),
      };
      if (editing?.type === "space") await api(`/spaces/${editing.id}`, body, "PATCH");
      else await api("/spaces", body);
      await load();
      setSpaceName("");
      setPolygon([]);
      setForm(null);
    });
  }

  async function createPlant() {
    await run(async () => {
      const age = ageAtPlanting.trim();
      if (age !== "" && !/^\d{1,2}$/.test(age)) throw new Error("Age when planted must be a whole number of years, or left blank.");
      const body = { name: plantName, species, space_id: Number(spaceId), planted_at: planted, notes, age_at_planting: age === "" ? null : Number(age), ...(profile && !editing ? { profile } : {}) };
      if (editing?.type === "plant") await api(`/plants/${editing.id}`, body, "PATCH");
      else await api("/plants", body);
      await load();
      setPlantName("");
      setNotes("");
      setAgeAtPlanting("");
      setProfile(null);
      setForm(null);
    });
  }

  /** Open the new-plant sheet; with no spaces yet, start with the space instead. */
  function openPlantForm() {
    setProfile(null);
    setAgeAtPlanting("");
    setPlantingContext("");
    setPlantingConfirmed(true);
    if (!garden?.spaces.length) {
      setForm("space");
      setNotice("Create a growing space before adding your first plant.");
    } else {
      setSpaceId(String(garden.spaces[0].id));
      setForm("plant");
    }
  }
  function openSpaceForm() {
    setForm("space");
  }

  /** Prefill the new-plant sheet from a recommendation, asking the user to confirm the real planting date. */
  function startPlanting(speciesId: string, label: string, space: Space, intendedDate: string, localToday: string, estimated: PlantProfile | null = null) {
    setProfile(estimated);
    setSpaceId(String(space.id));
    setSpecies(speciesId);
    setPlantName(label);
    setPlanted(localToday);
    setNotes("");
    setAgeAtPlanting("");
    setPlantingConfirmed(false);
    setPlantingContext(
      intendedDate > localToday
        ? "Suggested for " + intendedDate + ". This is a future plan. Confirm the date you actually planted before adding it; care starts when you save."
        : "Confirm the actual planting date before starting care.",
    );
    setForm("plant");
  }

  function openEditPlant(plant: PlantWithSpace) {
    setProfile(plant.profile ?? null);
    setEditing({ type: "plant", id: plant.id });
    setPlantName(plant.name);
    setSpecies(plant.species);
    setSpaceId(String(plant.space.id));
    setPlanted(plant.planted_at.slice(0, 10));
    setNotes(plant.notes || "");
    setAgeAtPlanting(plant.age_at_planting != null ? String(plant.age_at_planting) : "");
    setPlantingContext("");
    setPlantingConfirmed(true);
    setForm("plant");
  }
  function openEditSpace(space: Space) {
    setEditing({ type: "space", id: space.id });
    setSpaceName(space.name);
    setKind(space.kind);
    setExposure(space.exposure);
    setIndoors(space.indoors);
    setDrainage(space.drainage);
    setVolume(space.volume_litres != null ? String(space.volume_litres) : "10");
    setLat(space.latitude != null ? String(space.latitude) : "");
    setLon(space.longitude != null ? String(space.longitude) : "");
    setTimezone(space.timezone);
    setPolygon([]);
    setForm("space");
  }

  /** Deleting is undoable for a while, so the confirmation is gentle and an Undo bar follows. */
  async function deleteEditing() {
    if (!editing) return;
    const isSpace = editing.type === "space";
    const name = isSpace ? spaceName : plantName;
    const confirmed = await confirmDelete(
      isSpace ? "Delete growing space?" : "Delete plant?",
      isSpace ? `“${name}” and every plant in it will be removed. You can undo this for a few seconds.` : `“${name}” and its care history will be removed. You can undo this for a few seconds.`,
    );
    if (!confirmed) return;
    const target = { path: isSpace ? "spaces" : "plants", id: editing.id };
    await run(async () => {
      await api(`/${target.path}/${target.id}`, undefined, "DELETE");
      await load();
      setForm(null);
      offerUndo(`Deleted “${name}”`, async () => {
        await api(`/${target.path}/${target.id}/restore`, {});
        await load();
      });
    });
  }

  return {
    form, setForm, editing,
    space: { name: spaceName, setName: setSpaceName, kind, setKind, exposure, setExposure, indoors, setIndoors, drainage, setDrainage, volume, setVolume, lat, setLat, lon, setLon, timezone, setTimezone, polygon, setPolygon, validCoords },
    plant: { name: plantName, setName: setPlantName, species, setSpecies, spaceId, setSpaceId, planted, setPlanted, notes, setNotes, ageAtPlanting, setAgeAtPlanting, plantingContext, plantingConfirmed, setPlantingConfirmed, profile, setProfile },
    locate, createSpace, createPlant, openPlantForm, openSpaceForm, startPlanting, openEditPlant, openEditSpace, deleteEditing,
  };
}
