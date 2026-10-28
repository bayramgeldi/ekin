import React, { useEffect, useState } from "react";
import { Text, View } from "react-native";
import { useApp } from "../AppContext";
import { api, ArchivedPlant, Insights } from "../api";
import { REASON_LABELS } from "../ArchivePanel";
import { s } from "../styles";
import { Group, ListRow, SkeletonRows } from "../ui";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import { PlantIcon } from "../plantIcons";

/** Archived plants and what past seasons have taught, so each new planting can start wiser than the last. */
export default function HistoryScreen({ onOpen }: { onOpen: (plantId: number) => void }) {
  const app = useApp();
  const [rows, setRows] = useState<ArchivedPlant[] | null>(null);
  const [insights, setInsights] = useState<Insights | null>(null);
  const [error, setError] = useState("");

  useEffect(() => {
    let cancelled = false;
    Promise.all([api<{ plants: ArchivedPlant[] }>("/archive"), api<Insights>("/history/insights")])
      .then(([archive, summary]) => {
        if (cancelled) return;
        setRows(archive.plants);
        setInsights(summary);
        setError("");
      })
      .catch((e) => !cancelled && setError(e instanceof Error ? e.message : "Could not load your history."));
    return () => {
      cancelled = true;
    };
  }, [app.dataVersion]);

  if (error) return <Text accessibilityRole="alert" style={s.error}>{error}</Text>;
  if (!rows || !insights) return <SkeletonRows count={4} />;
  if (!rows.length) {
    return (
      <View style={s.empty}>
        <MaterialCommunityIcons name="archive-outline" size={56} color="#A39581" />
        <Text style={s.sectionTitle}>Nothing archived yet.</Text>
        <Text style={[s.muted, { textAlign: "center" }]}>
          When a plant finishes its season, archive it from its page. Its checks, harvests and notes are kept here so you can learn from them.
        </Text>
      </View>
    );
  }
  return (
    <>
      {insights.species.length > 0 && (
        <>
          <Text style={s.sectionLabel}>What past seasons taught</Text>
          {insights.species.map((sp) => (
            <View key={sp.species} style={s.card}>
              <View style={{ flexDirection: "row", alignItems: "center", gap: 8 }}>
                <PlantIcon species={sp.species} size={26} />
                <Text style={s.sectionTitle}>{sp.label}</Text>
              </View>
              <Text style={s.muted}>
                {sp.plants} {sp.plants === 1 ? "plant" : "plants"}
                {sp.finished ? ` · ${sp.finished} finished` : ""}
                {sp.died ? ` · ${sp.died} died` : ""}
                {sp.avg_days_grown ? ` · about ${sp.avg_days_grown} days each` : ""}
              </Text>
              {sp.notes.map((note) => (
                <Text key={note} style={s.body}>• {note}</Text>
              ))}
              {!sp.notes.length && <Text style={s.small}>Log soil feedback and harvests to see patterns here.</Text>}
            </View>
          ))}
        </>
      )}
      <Text style={s.sectionLabel}>Archived plants</Text>
      <Group>
        {rows.map((plant) => (
          <ListRow
            key={plant.id}
            icon={<PlantIcon species={plant.species} size={34} />}
            title={plant.name}
            subtitle={`${plant.archive_reason ? REASON_LABELS[plant.archive_reason] : "Archived"} · ${plant.days_grown} days`}
            meta={`${plant.harvests} ${plant.harvests === 1 ? "harvest" : "harvests"} · ${plant.checks_done} soil checks${plant.space_name ? ` · ${plant.space_name}` : ""}`}
            onPress={() => onOpen(plant.id)}
          />
        ))}
      </Group>
    </>
  );
}
