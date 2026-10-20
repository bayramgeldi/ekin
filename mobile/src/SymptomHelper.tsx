import React, { useEffect, useState } from "react";
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from "react-native";
import { api, streamApi, PlantWithSpace, SymptomAnswers, SymptomOptions, SymptomResult } from "./api";
import { Button, Choices } from "./components";
import { plainText } from "./stream";
import { SkeletonRows, success, tap } from "./ui";
import { PlantIcon, plantIconKey } from "./plantIcons";

const QUESTIONS: { field: keyof Omit<SymptomAnswers, "symptom">; label: string }[] = [
  { field: "soil", label: "What does the soil feel like?" },
  { field: "watering", label: "How do you water it?" },
  { field: "light", label: "How much light does it get?" },
  { field: "recent_change", label: "Did anything change recently?" },
  { field: "onset", label: "How quickly did it start?" },
  { field: "pests_seen", label: "Can you see any insects?" },
];
const PILL: Record<string, { text: string; color: string }> = {
  high: { text: "Strong match", color: "#2f6b3d" },
  medium: { text: "Possible match", color: "#8a6a1c" },
  low: { text: "Weaker match", color: "#6f7a69" },
};

/** Guided questions about what is wrong with a plant, ending in ranked possible causes and what to check first. */
export default function SymptomHelper({ plants, initialPlantId }: { plants: PlantWithSpace[]; initialPlantId?: number }) {
  const [options, setOptions] = useState<SymptomOptions | null>(null);
  const [plantId, setPlantId] = useState(initialPlantId && plants.some((p) => p.id === initialPlantId) ? String(initialPlantId) : plants[0] ? String(plants[0].id) : "");
  const [step, setStep] = useState<"symptom" | "details" | "result">("symptom");
  const [area, setArea] = useState("leaves");
  const [answers, setAnswers] = useState<Partial<SymptomAnswers>>({});
  const [result, setResult] = useState<SymptomResult | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [saved, setSaved] = useState(false);
  const [writing, setWriting] = useState("");

  useEffect(() => {
    api<SymptomOptions>("/symptoms/options").then(setOptions).catch((e) => setError(e instanceof Error ? e.message : "Could not load the questions."));
  }, []);
  useEffect(() => {
    if (!plants.some((p) => String(p.id) === plantId)) setPlantId(plants[0] ? String(plants[0].id) : "");
  }, [plants]);

  const plant = plants.find((p) => String(p.id) === plantId);
  const set = (field: keyof SymptomAnswers, value: string) => setAnswers((prev) => ({ ...prev, [field]: value }));

  async function check(path: "symptoms" | "symptoms/explain") {
    if (!plant || !answers.symptom || busy) return;
    setBusy(true);
    setError("");
    try {
      if (path === "symptoms") {
        setResult(await api<SymptomResult>(`/plants/${plant.id}/symptoms`, answers));
        setStep("result");
      } else {
        // The summary is written live into the summary card; the final event carries the full validated result.
        setWriting("");
        setResult(await streamApi<SymptomResult>(`/plants/${plant.id}/symptoms/explain/stream`, { json: answers }, (piece) => setWriting((text) => text + piece)));
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not check the symptom.");
    } finally {
      setBusy(false);
      setWriting("");
    }
  }
  async function saveToJournal() {
    if (!plant || !result) return;
    const top = result.causes[0];
    try {
      await api(`/plants/${plant.id}/journal`, { kind: "note", body: `Symptom check: ${result.symptom}.${top ? ` Most likely: ${top.label.toLowerCase()}.` : ""}` });
      success();
      setSaved(true);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not save to the journal.");
    }
  }
  function startOver() {
    setStep("symptom");
    setAnswers({});
    setResult(null);
    setSaved(false);
    setError("");
  }

  if (!plants.length) return <Text style={styles.muted}>Add a plant to use the guided check.</Text>;
  if (!options) return error ? <Text style={styles.error}>{error}</Text> : <SkeletonRows count={3} />;

  return (
    <View style={{ gap: 14 }}>
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {step === "symptom" && (
        <>
          <Text style={styles.title}>What’s wrong?</Text>
          {plants.length > 1 && (
            <>
              <Text style={styles.label}>Which plant?</Text>
              <Choices values={plants.map((p) => String(p.id))} labels={Object.fromEntries(plants.map((p) => [String(p.id), p.name]))} value={plantId} onChange={setPlantId} />
            </>
          )}
          <Text style={styles.label}>Where do you see it?</Text>
          <Choices values={Object.keys(options.area)} labels={options.area} value={area} onChange={(v) => { setArea(v); setAnswers((prev) => ({ ...prev, symptom: undefined })); }} />
          <Text style={styles.label}>What does it look like?</Text>
          <View style={{ gap: 8 }}>
            {Object.entries(options.symptom)
              .filter(([, symptom]) => symptom.area === area)
              .map(([id, symptom]) => (
                <Pressable key={id} accessibilityRole="button" accessibilityState={{ selected: answers.symptom === id }} onPress={() => { tap(); set("symptom", id); }}
                  style={[styles.option, answers.symptom === id && styles.optionOn]}>
                  <Text style={[styles.optionText, answers.symptom === id && { color: "#fff" }]}>{symptom.label}</Text>
                </Pressable>
              ))}
          </View>
          <Button title="Continue" disabled={!answers.symptom} onPress={() => setStep("details")} />
        </>
      )}
      {step === "details" && (
        <>
          <Text style={styles.title}>A few details</Text>
          <Text style={styles.muted}>Answer what you can; every answer sharpens the result.</Text>
          {QUESTIONS.map(({ field, label }) => (
            <View key={field} style={{ gap: 4 }}>
              <Text style={styles.label}>{label}</Text>
              <Choices values={Object.keys(options[field])} labels={options[field]} value={answers[field] ?? ""} onChange={(v) => set(field, v)} />
            </View>
          ))}
          <View style={styles.row}>
            <Button secondary title="Back" onPress={() => setStep("symptom")} />
            <Button title={busy ? "Checking…" : "Find likely causes"} disabled={busy} onPress={() => check("symptoms")} />
          </View>
        </>
      )}
      {step === "result" && result && (
        <>
          <View style={{ flexDirection: "row", alignItems: "center", gap: 10 }}>
            {!!plant && <PlantIcon species={plant.species} iconKey={plantIconKey(plant)} size={34} />}
            <Text style={styles.title}>{plant ? plant.name : "Result"}</Text>
          </View>
          <View style={styles.summary}>
            <Text style={styles.eyebrow}>{busy && writing ? "AI IS WRITING…" : result.mode === "ai" ? "SUMMARY WRITTEN BY AI" : "SUMMARY FROM CARE RULES"}</Text>
            <Text style={styles.summaryText}>{plainText(busy && writing ? writing : result.summary)}</Text>
          </View>
          {result.causes.map((cause) => (
            <View key={cause.id} style={styles.cause}>
              <View style={styles.row}>
                <Text style={styles.causeTitle}>{cause.label}</Text>
                <Text style={[styles.pill, { color: PILL[cause.likelihood].color }]}>{PILL[cause.likelihood].text}</Text>
              </View>
              <Text style={styles.sub}>Why it fits</Text>
              {cause.because.map((clue) => <Text key={clue} style={styles.bullet}>• {clue}</Text>)}
              <Text style={styles.sub}>Check first</Text>
              {cause.checks.map((item) => <Text key={item} style={styles.bullet}>• {item}</Text>)}
              <Text style={styles.sub}>What you can try</Text>
              {cause.actions.map((item) => <Text key={item} style={styles.bullet}>• {item}</Text>)}
            </View>
          ))}
          <Text style={styles.disclaimer}>{result.disclaimer}</Text>
          {busy && <ActivityIndicator color="#31523d" />}
          <View style={styles.row}>
            {result.mode !== "ai" && result.enough_information && (
              <Button secondary disabled={busy} title="Explain with AI" onPress={() => check("symptoms/explain")} />
            )}
            <Button secondary disabled={saved} title={saved ? "Saved to journal" : "Save to journal"} onPress={saveToJournal} />
            <Button secondary title="Start over" onPress={startOver} />
          </View>
        </>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  title: { fontSize: 22, fontWeight: "800", color: "#233b2a", letterSpacing: -0.4 },
  label: { fontSize: 14, fontWeight: "700", color: "#40513b" },
  muted: { fontSize: 14, color: "#727d6e", lineHeight: 20 },
  error: { backgroundColor: "#fcebe5", color: "#983e30", padding: 14, borderRadius: 12, lineHeight: 22 },
  option: { backgroundColor: "#fff", borderRadius: 14, paddingHorizontal: 16, paddingVertical: 14, minHeight: 50, justifyContent: "center", borderWidth: 1.5, borderColor: "#e0e5d8" },
  optionOn: { backgroundColor: "#35573d", borderColor: "#35573d" },
  optionText: { fontSize: 16, color: "#2c4432", fontWeight: "500" },
  row: { flexDirection: "row", flexWrap: "wrap", gap: 8, alignItems: "center", justifyContent: "space-between" },
  summary: { backgroundColor: "#edf2e7", borderRadius: 16, padding: 16, gap: 6 },
  eyebrow: { fontSize: 11, fontWeight: "700", letterSpacing: 1.2, color: "#55734e" },
  summaryText: { fontSize: 16, lineHeight: 24, color: "#2c4432" },
  cause: { backgroundColor: "#fff", borderRadius: 16, padding: 16, gap: 4 },
  causeTitle: { flex: 1, fontSize: 17, fontWeight: "700", color: "#233b2a" },
  pill: { fontSize: 12, fontWeight: "700" },
  sub: { fontSize: 12, fontWeight: "700", letterSpacing: 0.5, color: "#6f7a69", marginTop: 8, textTransform: "uppercase" },
  bullet: { fontSize: 14, lineHeight: 21, color: "#41513d" },
  disclaimer: { fontSize: 12, lineHeight: 18, color: "#77806f" },
});
