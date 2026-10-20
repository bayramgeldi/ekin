import React, { useCallback, useEffect, useState } from "react";
import { ActivityIndicator, Platform, StyleSheet, Text, View } from "react-native";
import { useApp } from "../AppContext";
import { api, PlantHistory } from "../api";
import { REASON_LABELS } from "../ArchivePanel";
import { Button, confirmDelete } from "../components";
import { dateInZone } from "../PlantSuggestions";
import { GrowthChart } from "../GrowthCard";
import Journal from "../Journal";
import { s } from "../styles";
import { tap, Sheet, SkeletonRows } from "../ui";
import { PlantIcon } from "../plantIcons";

const date = (iso: string) => new Date(iso + "T12:00:00").toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" });

/** The story of one archived plant: what happened, what it taught, and what to do with that next. */
export default function HistorySheet({ plantId, onClose }: { plantId: number | null; onClose: () => void }) {
  const app = useApp();
  const [history, setHistory] = useState<PlantHistory | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    if (!plantId) return;
    try {
      setHistory(await api<PlantHistory>(`/plants/${plantId}/history`));
      setError("");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not load this history.");
    }
  }, [plantId]);
  useEffect(() => {
    setHistory(null);
    load();
  }, [load]);

  async function rewrite() {
    if (!plantId || busy) return;
    setBusy(true);
    setError("");
    try {
      setHistory(await api<PlantHistory>(`/plants/${plantId}/history/lessons`, {}));
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not rewrite the lessons.");
    } finally {
      setBusy(false);
    }
  }

  const stats = history?.stats;
  const p = history?.plant;
  const soilTotal = stats?.soil.observed ?? 0;

  function plantAgain() {
    if (!p) return;
    const space = app.garden.spaces.find((x) => x.id === p.space_id) ?? app.garden.spaces[0];
    if (!space) return;
    onClose();
    // iOS cannot present one sheet while another is still dismissing.
    setTimeout(() => app.startPlanting(p.species, app.catalogue[p.species]?.label ?? p.label, space, dateInZone(space.timezone)), Platform.OS === "ios" ? 450 : 0);
  }
  async function restore() {
    if (!p) return;
    onClose();
    await app.run(async () => {
      await api(`/plants/${p.id}/unarchive`, {});
      await app.load();
      app.setNotice(`${p.name} is back in your garden with a fresh soil check.`);
    });
  }
  async function remove() {
    if (!p) return;
    if (!(await confirmDelete("Delete this history?", `“${p.name}” and all its records will be removed. You can undo this for a few seconds.`))) return;
    onClose();
    await app.run(async () => {
      await api(`/plants/${p.id}`, undefined, "DELETE");
      await app.load();
      app.offerUndo(`Deleted “${p.name}”`, async () => {
        await api(`/plants/${p.id}/restore`, {});
        await app.load();
      });
    });
  }

  return (
    <Sheet visible={!!plantId} title={p?.name ?? "History"} closeLabel="Done" onClose={onClose}>
      {!!error && <Text accessibilityRole="alert" style={s.error}>{error}</Text>}
      {!history && !error && <SkeletonRows count={4} />}
      {history && p && stats && (
        <>
          <View style={{ alignItems: "center", gap: 6 }}>
            <View style={s.detailArt}>
              <PlantIcon species={p.species} size={64} />
            </View>
            <Text style={s.detailName}>{p.name}</Text>
            <Text style={s.muted}>
              {p.label}{p.space_name ? ` · ${p.space_name}` : ""}
            </Text>
            <Text style={s.small}>
              {date(stats.planted_at)} → {date(stats.ended_on)} · {stats.days_grown} days
              {p.archive_reason ? ` · ${REASON_LABELS[p.archive_reason]}` : ""}
            </Text>
          </View>

          <View style={s.card}>
            <Text style={s.sectionTitle}>What this taught</Text>
            {history.lessons.map((lesson, index) => (
              <Text key={index} style={s.body}>• {lesson}</Text>
            ))}
            <Text style={s.small}>{history.lessons_mode === "ai" ? "Rewritten by AI from your own logs." : "Worked out from your own logs."}</Text>
            {busy && <ActivityIndicator color="#31523d" />}
            {history.lessons_mode !== "ai" && <Button secondary disabled={busy} title="Rewrite with AI" onPress={rewrite} />}
          </View>

          <View style={s.card}>
            <Text style={s.sectionTitle}>The numbers</Text>
            <View style={styles.grid}>
              {[
                [stats.days_grown, "days grown"],
                [stats.checks_done, "soil checks"],
                [stats.harvests, "harvests"],
                [stats.first_harvest_day ?? "—", stats.typical_first_harvest_day ? `first harvest day (usually ${stats.typical_first_harvest_day})` : "first harvest day"],
              ].map(([value, label]) => (
                <View key={String(label)} style={styles.cell}>
                  <Text style={styles.value}>{value}</Text>
                  <Text style={styles.cellLabel}>{label}</Text>
                </View>
              ))}
            </View>
            {soilTotal > 0 && (
              <View style={{ gap: 6 }}>
                <Text style={s.label}>Soil at your checks</Text>
                <View style={styles.soilBar} accessibilityLabel={`${stats.soil.dry} dry, ${stats.soil.damp} damp, ${stats.soil.wet} wet`}>
                  {stats.soil.dry > 0 && <View style={[styles.soilPart, { flex: stats.soil.dry, backgroundColor: "#d9b36c" }]} />}
                  {stats.soil.damp > 0 && <View style={[styles.soilPart, { flex: stats.soil.damp, backgroundColor: "#7fae6e" }]} />}
                  {stats.soil.wet > 0 && <View style={[styles.soilPart, { flex: stats.soil.wet, backgroundColor: "#5f8fb4" }]} />}
                </View>
                <Text style={s.small}>{stats.soil.dry} dry · {stats.soil.damp} damp · {stats.soil.wet} wet</Text>
              </View>
            )}
            {stats.milestones.length > 0 && (
              <View style={{ gap: 4 }}>
                <Text style={s.label}>Stages you recorded</Text>
                {stats.milestones.map((m) => (
                  <Text key={m.stage + m.date} style={s.body}>{m.label} · day {m.day}</Text>
                ))}
              </View>
            )}
            <GrowthChart points={stats.measurements} />
            {stats.growth && <Text style={s.small}>Grew from {stats.growth.from} to {stats.growth.to} cm, about {stats.growth.cm_per_week} cm per week.</Text>}
            {stats.learned_interval_adjust !== 0 && (
              <Text style={s.small}>
                Ekin learned to check this plant {Math.abs(stats.learned_interval_adjust)} {Math.abs(stats.learned_interval_adjust) === 1 ? "day" : "days"} {stats.learned_interval_adjust > 0 ? "less" : "more"} often than the standard schedule. A new {p.label.toLowerCase()} in the same space starts with that.
              </Text>
            )}
          </View>

          {p.archived && (
            <>
              <Button title="Plant it again" onPress={plantAgain} />
              <Button secondary disabled={app.busy} title="Restore to my garden" onPress={restore} />
            </>
          )}
          <Journal plantId={p.id} readOnly />
          {p.archived && <Button secondary disabled={app.busy} title="Delete this history" onPress={() => { tap(); remove(); }} />}
        </>
      )}
    </Sheet>
  );
}

const styles = StyleSheet.create({
  grid: { flexDirection: "row", flexWrap: "wrap", gap: 10 },
  cell: { flexBasis: "47%", flexGrow: 1, backgroundColor: "#f4f7ee", borderRadius: 12, padding: 12, gap: 2 },
  value: { fontSize: 24, fontWeight: "800", color: "#35573d" },
  cellLabel: { fontSize: 11, color: "#727d6e", lineHeight: 15 },
  soilBar: { flexDirection: "row", height: 14, borderRadius: 7, overflow: "hidden", backgroundColor: "#e4e9dc" },
  soilPart: { height: 14 },
});
