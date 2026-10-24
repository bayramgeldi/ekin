import React, { useState } from "react";
import { StyleSheet, Text, View } from "react-native";
import { api, PlantProfile } from "./api";
import { Button, Choices, Field } from "./components";
import { putPlantIcon } from "./plantIcons";
import { success } from "./ui";

const LIGHT_LABELS = { sun: "Full sun", partial: "Partial shade", shade: "Shade" };

/**
 * The care details the AI estimated for a plant outside the built-in catalogue, with a way to correct them and to draw the picture
 * again. A correction replans the next soil check from the new values.
 */
export default function EstimateCard({ plantId, profile, baseLabel, onChanged }: { plantId: number; profile: PlantProfile; baseLabel: string; onChanged: () => void }) {
  const [editing, setEditing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [label, setLabel] = useState(profile.label);
  const [days, setDays] = useState(String(profile.watering_days));
  const [light, setLight] = useState<string>(profile.light);
  const [tip, setTip] = useState(profile.tip);

  function open() {
    setLabel(profile.label);
    setDays(String(profile.watering_days));
    setLight(profile.light);
    setTip(profile.tip);
    setError("");
    setEditing(true);
  }
  async function attempt(work: () => Promise<void>) {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      await work();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  }
  const save = () =>
    attempt(async () => {
      if (!/^\d{1,2}$/.test(days.trim()) || Number(days) < 1 || Number(days) > 30) throw new Error("Days between soil checks must be a whole number from 1 to 30.");
      await api(`/plants/${plantId}/profile`, { label: label.trim(), watering_days: Number(days), light, tip: tip.trim() }, "PATCH");
      success();
      setEditing(false);
      onChanged();
    });
  const redraw = () =>
    attempt(async () => {
      const key = profile.icon_key;
      if (!key) throw new Error("Save the plant first.");
      const answer = await api<{ svg?: string; pending?: boolean }>("/plant-icons/custom/redraw", { key });
      if (answer.svg) {
        putPlantIcon(key, answer.svg);
        success();
      } else {
        throw new Error("The picture is being drawn already. Try again in a moment.");
      }
    });

  return (
    <View style={styles.card}>
      <Text style={styles.label}>AI-estimated care</Text>
      {!editing ? (
        <>
          <Text style={styles.body}>
            {profile.scientific_name ? `${profile.scientific_name}. ` : ""}Soil checks about every {profile.watering_days} days · {LIGHT_LABELS[profile.light] ?? profile.light}. Growth stages follow {baseLabel}.
          </Text>
          <Text style={styles.small}>
            {profile.tip} {profile.confidence ? "These details were estimated by AI: confirm them with local guidance." : "You corrected these details."}
          </Text>
          {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
          <View style={styles.row}>
            <Button secondary disabled={busy} title="Correct this estimate" onPress={open} />
            <Button secondary disabled={busy} title={busy ? "Drawing…" : "Redraw the picture"} onPress={redraw} />
          </View>
        </>
      ) : (
        <>
          <Field label="Name" value={label} onChange={setLabel} />
          <Field label="Days between soil checks (1–30)" value={days} onChange={setDays} numeric />
          <Text style={styles.label}>Light</Text>
          <Choices values={["sun", "partial", "shade"]} labels={LIGHT_LABELS} value={light} onChange={setLight} />
          <Field label="Care tip" value={tip} onChange={setTip} />
          {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
          <View style={styles.row}>
            <Button disabled={busy || !label.trim() || !tip.trim()} title="Save" onPress={save} />
            <Button secondary disabled={busy} title="Cancel" onPress={() => setEditing(false)} />
          </View>
          <Text style={styles.small}>Saving replans the next soil check from these values.</Text>
        </>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: "#fff", borderRadius: 18, padding: 18, gap: 10 },
  label: { fontSize: 14, fontWeight: "700", color: "#40513b" },
  body: { fontSize: 15, lineHeight: 22, color: "#2c4432" },
  small: { fontSize: 13, lineHeight: 19, color: "#727d6e" },
  error: { backgroundColor: "#fcebe5", color: "#983e30", padding: 12, borderRadius: 12, lineHeight: 20 },
  row: { flexDirection: "row", flexWrap: "wrap", gap: 8 },
});
