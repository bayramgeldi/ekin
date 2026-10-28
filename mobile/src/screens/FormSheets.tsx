import React from "react";
import { ActivityIndicator, Switch, Text, View } from "react-native";
import type { Catalogue, Space } from "../api";
import { Button, Choices, Field } from "../components";
import type { useForms } from "../forms";
import IdentifyPhoto from "../IdentifyPhoto";
import PlotMap from "../PlotMap";
import { s } from "../styles";
import { Sheet } from "../ui";

type Forms = ReturnType<typeof useForms>;

/** The add/edit sheet for growing spaces and plants. */
export default function FormSheets({ forms, catalogue, spaces, busy, error, notice }: {
  forms: Forms;
  catalogue: Catalogue;
  spaces: Space[];
  busy: boolean;
  error: string;
  notice: string;
}) {
  const { form, editing, space: sp, plant: pl } = forms;
  const title = form === "space" ? (editing ? "Edit space" : "New space") : editing ? "Edit plant" : "New plant";
  const action =
    form === "space"
      ? { label: editing ? "Save" : "Add", onPress: forms.createSpace, disabled: busy || !sp.name.trim() }
      : { label: editing ? "Save" : "Add", onPress: forms.createPlant, disabled: busy || !pl.name.trim() || !pl.plantingConfirmed };
  const speciesLabels = Object.fromEntries(Object.entries(catalogue).map(([key, value]) => [key, value.label]));
  const labelOf = (id: string) => catalogue[id]?.label ?? id;
  /** Choosing a catalogue plant by hand replaces any AI-estimated care picked from a photo. */
  const pickSpecies = (id: string) => {
    pl.setSpecies(id);
    pl.setProfile(null);
  };
  const companions = catalogue[pl.species]?.companions;
  const isLongLived = (type?: string) => type === "tree" || type === "shrub" || type === "vine";
  const speciesOf = (match: (type?: string) => boolean) => Object.keys(catalogue).filter((id) => match(catalogue[id].type));
  const longLived = isLongLived(catalogue[pl.species]?.type);

  return (
    <Sheet visible={!!form} title={title} onClose={() => forms.setForm(null)} action={action}>
      {!!error && (
        <Text accessibilityRole="alert" style={s.error}>
          {error}
        </Text>
      )}
      {!!notice && <Text style={s.notice}>{notice}</Text>}
      {busy && <ActivityIndicator color="#1F3A2A" />}
      {form === "space" ? (
        <>
          <Field label="Space name" placeholder="Kitchen windowsill, terrace pot…" value={sp.name} onChange={sp.setName} />
          <Text style={s.label}>Growing type</Text>
          <Choices
            values={["pot", "plot"]}
            labels={{ pot: "Pot or container", plot: "Plot or bed" }}
            value={sp.kind}
            onChange={(v) => {
              sp.setKind(v);
              sp.setPolygon([]);
            }}
          />
          <Text style={s.label}>Light exposure</Text>
          <Choices values={["sun", "partial", "shade"]} labels={{ sun: "Full sun", partial: "Partial", shade: "Shade" }} value={sp.exposure} onChange={sp.setExposure} />
          <View style={s.switchRow}>
            <Text style={s.switchText}>Indoors or sheltered from outdoor weather</Text>
            <Switch value={sp.indoors} onValueChange={sp.setIndoors} />
          </View>
          <View style={s.switchRow}>
            <Text style={s.switchText}>Has good drainage</Text>
            <Switch value={sp.drainage} onValueChange={sp.setDrainage} />
          </View>
          {sp.kind === "pot" && <Field label="Pot volume (litres)" value={sp.volume} onChange={sp.setVolume} numeric />}
          <Button secondary disabled={busy} title="Use my current location" onPress={forms.locate} />
          <Text style={s.small}>
            Your coordinates are stored with this space and sent to Open-Meteo for outdoor forecasts. Map tiles load from Google Maps when drawing a plot.
          </Text>
          <Field label="Latitude" value={sp.lat} onChange={(v) => { sp.setLat(v); sp.setPolygon([]); }} numeric />
          <Field label="Longitude" value={sp.lon} onChange={(v) => { sp.setLon(v); sp.setPolygon([]); }} numeric />
          <Field label="Timezone (IANA name)" value={sp.timezone} onChange={sp.setTimezone} />
          {sp.kind === "plot" && sp.validCoords && (
            <>
              <Text style={s.label}>Tap the corners of your growing area ({sp.polygon.length}/100)</Text>
              <PlotMap latitude={Number(sp.lat)} longitude={Number(sp.lon)} onChange={sp.setPolygon} />
              <Text style={s.small}>Outline is approximate. Tap Clear outline on the map to start again.</Text>
            </>
          )}
          {editing?.type === "space" && (
            <>
              <Text style={s.small}>
                Changing light, size, drainage or location replans this space’s open soil checks. To redraw a plot, tap new corners on the map; leave it untouched to keep the saved outline.
              </Text>
              <Button secondary disabled={busy} title="Delete this space" onPress={forms.deleteEditing} />
            </>
          )}
        </>
      ) : form === "plant" ? (
        <>
          {editing?.type !== "plant" && (
            <IdentifyPhoto
              onPick={(c) => {
                if (!pl.name.trim()) pl.setName(c.name);
                pl.setSpecies(c.species);
                pl.setProfile(c.profile);
              }}
            />
          )}
          <Field label="Plant nickname" placeholder="My balcony basil" value={pl.name} onChange={pl.setName} />
          <Text style={s.label}>Vegetables, herbs and houseplants</Text>
          <Choices values={speciesOf((t) => !isLongLived(t))} labels={speciesLabels} value={pl.species} onChange={pickSpecies} />
          <Text style={s.label}>Trees, vines and shrubs</Text>
          <Choices values={speciesOf(isLongLived)} labels={speciesLabels} value={pl.species} onChange={pickSpecies} />
          {!!pl.profile && (
            <View style={s.advice}>
              <Text style={s.eyebrow}>AI-ESTIMATED CARE</Text>
              <Text style={s.body}>
                {pl.profile.label}
                {pl.profile.scientific_name ? ` (${pl.profile.scientific_name})` : ""}: soil checks about every {pl.profile.watering_days} days, {pl.profile.light === "sun" ? "full sun" : pl.profile.light === "partial" ? "partial shade" : "shade"}. Growth stages follow {labelOf(pl.species)}.
              </Text>
              <Text style={s.small}>{pl.profile.tip} Estimates come from AI: confirm them with local guidance.</Text>
            </View>
          )}
          <Text style={s.label}>Growing space</Text>
          <Choices
            values={spaces.map((space) => String(space.id))}
            labels={Object.fromEntries(spaces.map((space) => [String(space.id), space.name]))}
            value={pl.spaceId}
            onChange={pl.setSpaceId}
          />
          <Field label="Planted on (YYYY-MM-DD)" value={pl.planted} onChange={pl.setPlanted} />
          {longLived && (
            <>
              <Field label="Age when planted, in years (optional)" placeholder="0 for a new sapling" value={pl.ageAtPlanting} onChange={pl.setAgeAtPlanting} numeric />
              <Text style={s.small}>
                Trees are often bought as saplings that are already a few years old, or planted long ago. Enter its age on the planting date, or its approximate age if you are not sure of the date, so Ekin knows where it is in its life.
              </Text>
            </>
          )}
          <Field label="Notes" placeholder="Recent repotting, soil mix, symptoms…" value={pl.notes} onChange={pl.setNotes} />
          {!!pl.plantingContext && (
            <View style={{ gap: 8 }}>
              <Text style={s.notice}>{pl.plantingContext}</Text>
              <View style={s.switchRow}>
                <Text style={s.switchText}>I planted this on the date shown above</Text>
                <Switch accessibilityLabel="Confirm actual planting date" value={pl.plantingConfirmed} onValueChange={pl.setPlantingConfirmed} />
              </View>
            </View>
          )}
          {!pl.profile && <Text style={s.small}>{catalogue[pl.species]?.tip}</Text>}
          {!!companions && (companions.good.length > 0 || companions.avoid.length > 0) && (
            <Text style={s.small}>
              {companions.good.length > 0 ? `Grows well with: ${companions.good.map(labelOf).join(", ")}. ` : ""}
              {companions.avoid.length > 0 ? `Keep apart from: ${companions.avoid.map(labelOf).join(", ")}.` : ""}
            </Text>
          )}
          {editing?.type === "plant" && (
            <>
              <Text style={s.small}>Changing the plant type or growing space replans its next soil check.</Text>
              <Button secondary disabled={busy} title="Delete this plant" onPress={forms.deleteEditing} />
            </>
          )}
        </>
      ) : null}
    </Sheet>
  );
}
