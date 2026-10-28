import React, { useEffect, useState } from "react";
import { Pressable, ScrollView, StyleSheet, Text, View } from "react-native";
import { api, CalendarResult, Space } from "./api";
import { Button, Choices } from "./components";
import { SkeletonRows, tap } from "./ui";
import { PlantIcon } from "./plantIcons";
import PlantPreview from "./PlantPreview";

const FIT = { good_fit: "Good fit", conditional_fit: "Conditional fit" } as const;

/** Twelve months of what could be planted in one growing space, from its light, size and ten years of local climate history. */
export default function PlantingCalendar({ spaces, onPlant }: {
  spaces: Space[];
  onPlant: (species: string, label: string, space: Space) => void;
}) {
  const [spaceId, setSpaceId] = useState(spaces[0] ? String(spaces[0].id) : "");
  const [data, setData] = useState<CalendarResult | null>(null);
  const [selected, setSelected] = useState(0);
  const [shown, setShown] = useState<string | null>(null);
  const [error, setError] = useState("");
  const space = spaces.find((s) => String(s.id) === spaceId);

  useEffect(() => {
    if (!spaces.some((s) => String(s.id) === spaceId)) setSpaceId(spaces[0] ? String(spaces[0].id) : "");
  }, [spaces]);
  useEffect(() => {
    if (!spaceId) return;
    let cancelled = false;
    setData(null);
    setError("");
    setSelected(0);
    api<CalendarResult>(`/spaces/${spaceId}/calendar`)
      .then((result) => !cancelled && setData(result))
      .catch((e) => !cancelled && setError(e instanceof Error ? e.message : "Could not load the calendar."));
    return () => {
      cancelled = true;
    };
  }, [spaceId]);

  if (!spaces.length) return <Text style={styles.muted}>Add a growing space to see what you can plant each month.</Text>;
  const month = data?.months[selected];

  return (
    <View style={{ gap: 14 }}>
      {spaces.length > 1 && <Choices values={spaces.map((s) => String(s.id))} labels={Object.fromEntries(spaces.map((s) => [String(s.id), s.name]))} value={spaceId} onChange={setSpaceId} />}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {!data && !error && <SkeletonRows count={4} />}
      {data && (
        <>
          {data.climate.status === "unavailable" && <Text style={styles.notice}>{data.climate.note ?? "Climate history is unavailable, so these matches are provisional."}</Text>}
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
            {data.months.map((m, index) => (
              <Pressable key={`${m.year}-${m.month}`} accessibilityRole="button" accessibilityState={{ selected: index === selected }} onPress={() => { tap(); setSelected(index); }}
                style={[styles.month, index === selected && styles.monthOn]}>
                <Text style={[styles.monthText, index === selected && { color: "#fff" }]}>{m.label.slice(0, 3)}</Text>
                <Text style={[styles.monthYear, index === selected && { color: "#dbe7cf" }]}>{m.current ? "now" : String(m.year).slice(2)}</Text>
              </Pressable>
            ))}
          </ScrollView>
          {month && (
            <>
              <Text style={styles.heading}>{month.label}</Text>
              {!month.crops.length && <Text style={styles.muted}>Nothing in this catalogue suits {data.space_name} in this month. Try a different space or month.</Text>}
              {month.crops.map((crop) => (
                <View key={crop.species} style={styles.cropCard}>
                  <Pressable accessibilityRole="button" accessibilityState={{ expanded: shown === crop.species }} accessibilityHint="Shows a photo and details of this plant"
                    onPress={() => { tap(); setShown(shown === crop.species ? null : crop.species); }} style={styles.crop}>
                    <PlantIcon species={crop.species} size={34} />
                    <View style={{ flex: 1, gap: 2 }}>
                      <Text style={styles.cropName}>{crop.label}</Text>
                      <Text style={styles.cropMeta}>{crop.difficulty} · {FIT[crop.suitability]} · harvest in about {crop.harvest_days.join("–")} days</Text>
                      {!!crop.warning && <Text style={styles.warning}>{crop.warning}</Text>}
                    </View>
                    {month.current && space && <Button secondary title="Plant" onPress={() => onPlant(crop.species, crop.label, space)} />}
                  </Pressable>
                  {shown === crop.species && <PlantPreview target={{ species: crop.species }} expandable />}
                </View>
              ))}
              <Text style={styles.small}>Based on this space’s light, size and drainage plus ten years of local weather history. Plans for later months are guidance, not a forecast.</Text>
            </>
          )}
        </>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  muted: { fontSize: 14, color: "#7C6D58", lineHeight: 20 },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 14, borderRadius: 12, lineHeight: 22 },
  notice: { backgroundColor: "#EBE2CC", color: "#1F3A2A", padding: 14, borderRadius: 12, lineHeight: 22 },
  month: { minWidth: 56, paddingVertical: 8, paddingHorizontal: 12, borderRadius: 16, backgroundColor: "#EBE2CC", alignItems: "center", minHeight: 52, justifyContent: "center" },
  monthOn: { backgroundColor: "#1F3A2A" },
  monthText: { fontSize: 15, fontWeight: "700", color: "#1F3A2A" },
  monthYear: { fontSize: 11, color: "#7C6D58" },
  heading: { fontSize: 20, fontWeight: "800", color: "#261D14" },
  cropCard: { backgroundColor: "#FFFCF4", borderRadius: 20, borderWidth: 1, borderColor: "#DDD2B8", padding: 14, gap: 10 },
  crop: { flexDirection: "row", alignItems: "center", gap: 12 },
  cropName: { fontSize: 16, fontWeight: "700", color: "#261D14" },
  cropMeta: { fontSize: 12, color: "#7C6D58" },
  warning: { fontSize: 12, color: "#B5651D", lineHeight: 17 },
  small: { fontSize: 12, color: "#7C6D58", lineHeight: 18 },
});
