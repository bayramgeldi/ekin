import React, { useEffect, useRef, useState } from "react";
import { ActivityIndicator, Pressable, StyleSheet, Text, TextInput, View } from "react-native";
import { api, Space, SuggestionResult, PlantSuggestion, AiExtra } from "./api";
import PlantPreview from "./PlantPreview";

export function dateInZone(timezone: string): string {
  const parts = new Intl.DateTimeFormat("en-US", { timeZone: timezone, year: "numeric", month: "2-digit", day: "2-digit" }).formatToParts(new Date());
  const part = (key: string) => parts.find((p) => p.type === key)!.value;
  return `${part("year")}-${part("month")}-${part("day")}`;
}

export default function PlantSuggestions({ spaces, initialSpace, onChoose, onChooseExtra, onCreate }: {
  spaces: Space[]; initialSpace: string;
  onChoose: (item: PlantSuggestion, space: Space, intendedDate: string) => void;
  onChooseExtra: (item: AiExtra, space: Space, intendedDate: string) => void;
  onCreate: () => void;
}) {
  const [spaceId, setSpaceId] = useState(initialSpace || String(spaces[0]?.id || ""));
  const space = spaces.find((s) => String(s.id) === spaceId);
  const [date, setDate] = useState(() => dateInZone(space?.timezone || "UTC"));
  const [result, setResult] = useState<SuggestionResult | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [limit, setLimit] = useState(9);
  const generation = useRef(0);
  useEffect(() => () => { generation.current++; }, []);
  function reset() { generation.current++; setResult(null); setError(""); setBusy(false); setLimit(9); }
  async function suggest() {
    if (!space) return;
    const ticket = ++generation.current;
    setBusy(true); setError(""); setResult(null); setLimit(9);
    try {
      const data = await api<SuggestionResult>("/plant-suggestions", { space_id: space.id, planting_date: date });
      if (ticket === generation.current) setResult(data);
    } catch (e) {
      if (ticket === generation.current) setError(e instanceof Error ? e.message : "Could not load suggestions.");
    } finally { if (ticket === generation.current) setBusy(false); }
  }
  const button = (title: string, onPress: () => void, disabled = false) => <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={[styles.button, disabled && { opacity: .5 }]}><Text style={styles.buttonText}>{title}</Text></Pressable>;
  return <View style={styles.stack}>
    <Text>Find edible plants for your space and planting date, from easy to hard.</Text>
    {!spaces.length ? <View style={styles.card}><Text>Create a growing space first so Ekin can check light, size and local conditions.</Text>{button("Add a growing space", onCreate)}</View> : <>
      <Text style={styles.heading}>Growing space</Text>
      <View style={styles.wrap}>{spaces.map((s) => <Pressable key={s.id} accessibilityRole="button" accessibilityState={{ selected: s.id === space?.id }} onPress={() => { reset(); setSpaceId(String(s.id)); setDate(dateInZone(s.timezone)); }} style={[styles.chip, s.id === space?.id && styles.selected]}><Text>{s.name}</Text></Pressable>)}</View>
      {space && <Text>{space.kind} · {space.indoors ? "indoors" : "outdoors"} · {space.exposure} light · {space.volume_litres ? `${space.volume_litres} L · ` : ""}{space.drainage ? "good drainage" : "drainage needs attention"}{"\n"}{space.timezone}</Text>}
      <Text style={styles.heading}>Planting date (YYYY-MM-DD)</Text>
      <TextInput accessibilityLabel="Planned planting date" value={date} onChangeText={(value) => { reset(); setDate(value); }} placeholder="YYYY-MM-DD" style={styles.input} />
      <Text style={styles.small}>Choose today through the next 12 months in your space’s timezone. Recommendations do not create plants or reminders.</Text>
      {button("Find plants", suggest, busy || !space || !/^\d{4}-\d{2}-\d{2}$/.test(date))}
      {busy && <View><ActivityIndicator color="#1F3A2A" /><Text>Checking growing conditions and asking AI. This usually takes a few seconds.</Text></View>}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {result && <>
        <View style={styles.card}>
          <Text style={styles.heading}>{result.planting_date} · {result.mode === "ai" ? "AI explanations" : "Growing-rule explanations · AI unavailable"}</Text>
          <Text>{result.climate.note}</Text>
          {result.climate.reference_years && <Text>Open-Meteo historical weather · {result.climate.reference_years.join("–")}{"\n"}Retrieved {new Date(result.climate.fetched_at!).toLocaleDateString()}</Text>}
          {result.climate.months && <Text style={styles.small}>{Object.entries(result.climate.months).map(([month, c]) => `${month}: mean ${c.mean_c}°C, frost ${Math.round(c.frost_frequency * 100)}%`).join(" · ")}</Text>}
          <Text style={styles.small}>{result.forecast.status === "live" ? `Near-term forecast checked: ${result.forecast.days!.map((d) => d.date).join(", ")}` : result.forecast.status === "not_applicable" ? "Current outdoor forecast does not apply to this selection." : "Near-term forecast unavailable."}</Text>
          {result.warnings.filter((w) => w !== result.climate.note).map((w) => <Text key={w} style={styles.small}>{w}</Text>)}
        </View>
        {(["easy", "moderate", "hard"] as const).map((difficulty) => {
          const items = result.suggestions.slice(0, limit).filter((item) => item.difficulty === difficulty);
          return items.length ? <View key={difficulty} style={styles.stack}><Text style={styles.heading}>{difficulty.toUpperCase()}</Text>{items.map((item) => <View key={item.species} style={styles.card}>
            <Text style={styles.heading}>{item.label} · {item.suitability === "good_fit" ? "Good fit" : "Conditional fit"}</Text>
            <PlantPreview target={{ species: item.species }} expandable />
            <Text style={styles.small}>{item.difficulty_reason}</Text>
            <Text>{item.planting_method}</Text>
            <Text>Approximate first harvest: {item.harvest_days.join("–")} days</Text>
            <Text style={styles.small}>Container minimum {item.min_volume_litres} L · {item.light.join(" or ")} light · good drainage required</Text>
            {item.warnings.map((w) => <Text key={w} style={styles.caution}>{w}</Text>)}
            <Text>{item.advice}</Text>
            {button("Choose this plant", () => onChoose(item, space!, result.planting_date))}
          </View>)}</View> : null;
        })}
        {result.suggestions.length > limit && button("Show more", () => setLimit(result.suggestions.length))}
        {!!result.ai_extras?.length && <View style={styles.stack}>
          <Text style={styles.heading}>MORE IDEAS FOR YOUR AREA</Text>
          <Text style={styles.small}>Suggested by AI for your place and season, then checked against the same climate numbers. Growing needs are estimates: confirm them with local guidance.</Text>
          {result.ai_extras.map((item) => <View key={item.name} style={styles.card}>
            <Text style={styles.heading}>{item.name} · {item.suitability === "good_fit" ? "Good fit" : "Conditional fit"} · AI-estimated</Text>
            <PlantPreview target={{ name: item.scientific_name || item.name }} expandable />
            <Text>{item.planting_method}</Text>
            <Text>Approximate first harvest: {item.harvest_days.join("–")} days</Text>
            <Text style={styles.small}>Container minimum {item.min_volume_litres} L · {item.light.join(" or ")} light · care schedule follows {item.species_label}</Text>
            {item.warnings.map((w) => <Text key={w} style={styles.caution}>{w}</Text>)}
            <Text>{item.advice}</Text>
            {button("Choose this plant", () => onChooseExtra(item, space!, result.planting_date))}
          </View>)}
        </View>}
        {!result.suggestions.length && result.excluded.map((item) => <Text key={item.species} style={styles.small}>{item.label}: {item.reasons.join(" ")}</Text>)}
      </>}
    </>}
  </View>;
}

const styles = StyleSheet.create({
  stack: { gap: 14 }, title: { fontSize: 30, color: "#1F3A2A", fontWeight: "700" },
  heading: { fontSize: 17, fontWeight: "700", color: "#1F3A2A" },
  card: { padding: 18, backgroundColor: "#FBF7EC", borderRadius: 18, gap: 10 },
  wrap: { flexDirection: "row", flexWrap: "wrap", gap: 8 },
  chip: { padding: 12, borderWidth: 1, borderColor: "#DDD2B8", borderRadius: 12 }, selected: { backgroundColor: "#dce8ce" },
  input: { borderWidth: 1, borderColor: "#DDD2B8", padding: 12, borderRadius: 10, backgroundColor: "white" },
  button: { backgroundColor: "#1F3A2A", padding: 13, borderRadius: 12, alignSelf: "flex-start" }, buttonText: { color: "white", fontWeight: "600" },
  small: { fontSize: 13, color: "#4E4234", lineHeight: 19 }, error: { color: "#A8412A" }, caution: { color: "#B5651D", lineHeight: 20 },
});
