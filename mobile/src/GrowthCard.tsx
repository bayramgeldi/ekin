import React, { useCallback, useEffect, useState } from "react";
import { Pressable, StyleSheet, Text, View } from "react-native";
import { api, Lifecycle, PlantHistory, Season } from "./api";
import { Button, Choices, Field } from "./components";
import { SkeletonRows, success, tap } from "./ui";

const shortDate = (iso: string) => new Date(iso + "T12:00:00").toLocaleDateString(undefined, { day: "numeric", month: "short" });
const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
const monthRange = (months: number[]) => (months.length ? (months.length === 1 ? MONTHS[months[0] - 1] : `${MONTHS[months[0] - 1]}–${MONTHS[months[months.length - 1] - 1]}`) : "");
const PHASE_COLORS: Record<string, string> = {
  dormant: "#b9c4d4", slow: "#c9d8cc", bud_break: "#cfe5a8", blossom: "#f2b8c6", fruit_growth: "#8cc47a", harvest: "#e9a23b", recovery: "#a8c6b0", leaf_fall: "#d9b38c",
};
/** "in about 3 years" for long horizons, days otherwise. */
const horizon = (days: number) => (days >= 365 ? `about ${Math.round(days / 365)} ${Math.round(days / 365) === 1 ? "year" : "years"}` : days >= 60 ? `about ${Math.round(days / 30)} months` : `about ${days} ${days === 1 ? "day" : "days"}`);

/** The yearly cycle of a tree, vine or berry shrub: this season, what comes next and the twelve months at a glance. */
function SeasonSection({ season, currentMonth }: { season: Season; currentMonth: number }) {
  return (
    <View style={styles.season}>
      <Text style={styles.focusLabel}>This season · {season.phase.label}</Text>
      <Text style={styles.body}>{season.phase.summary}</Text>
      <Text style={styles.body}>{season.phase.focus}</Text>
      {season.next && <Text style={styles.small}>Next: {season.next.label} from {shortDate(season.next.date)} (in about {Math.max(1, Math.round(season.next.in_days / 7))} {Math.round(season.next.in_days / 7) <= 1 ? "week" : "weeks"}).</Text>}
      {season.harvest_months.length > 0 && <Text style={styles.small}>Harvest season: {monthRange(season.harvest_months)}.</Text>}
      <View style={styles.strip} accessibilityLabel="Twelve months of the year with this plant's season in each">
        {season.calendar.map((m) => (
          <View key={m.month} style={styles.stripCol}>
            <View style={[styles.stripBar, { backgroundColor: PHASE_COLORS[m.phase] ?? "#e4e9dc" }, m.month === currentMonth && styles.stripNow]} />
            <Text style={[styles.stripMonth, m.month === currentMonth && { color: "#233b2a", fontWeight: "800" }]}>{MONTHS[m.month - 1][0]}</Text>
          </View>
        ))}
      </View>
      <Text style={styles.small}>
        {season.hemisphere === "south" ? "Seasons are shifted for the Southern Hemisphere. " : ""}General guidance; your climate and variety can shift these by weeks.
      </Text>
    </View>
  );
}

/** Bars for the most recent height measurements, so growth is visible at a glance. */
export function GrowthChart({ points }: { points: { date: string; value: number }[] }) {
  const shown = points.slice(-8);
  if (shown.length < 2) return null;
  const max = Math.max(...shown.map((p) => p.value), 1);
  return (
    <View accessibilityLabel={`Height over time: ${shown.map((p) => `${p.value} centimetres on ${shortDate(p.date)}`).join(", ")}`} style={styles.chart}>
      {shown.map((p) => (
        <View key={p.date + p.value} style={styles.barCol}>
          <Text style={styles.barValue}>{p.value}</Text>
          <View style={[styles.bar, { height: Math.max(6, (p.value / max) * 70) }]} />
          <Text style={styles.barDate}>{shortDate(p.date)}</Text>
        </View>
      ))}
    </View>
  );
}

/** Where a plant is in its life: stage, progress, what to do now, what is next, and ways to correct or add to the picture. */
export default function GrowthCard({ plantId, version, onChanged }: { plantId: number; version: number; onChanged: () => void }) {
  const [life, setLife] = useState<Lifecycle | null>(null);
  const [history, setHistory] = useState<PlantHistory | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [choosing, setChoosing] = useState(false);
  const [stage, setStage] = useState("");
  const [height, setHeight] = useState("");

  const load = useCallback(async () => {
    try {
      const [l, h] = await Promise.all([api<Lifecycle>(`/plants/${plantId}/lifecycle`), api<PlantHistory>(`/plants/${plantId}/history`)]);
      setLife(l);
      setHistory(h);
      setError("");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not load growth details.");
    }
  }, [plantId]);
  useEffect(() => {
    load();
  }, [load, version]);

  async function save(body: Record<string, unknown>, after: () => void) {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      await api(`/plants/${plantId}/journal`, body);
      success();
      after();
      onChanged();
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not save.");
    } finally {
      setBusy(false);
    }
  }

  if (!life && !error) return <View style={styles.card}><SkeletonRows count={2} /></View>;
  if (!life) return <Text style={styles.error}>{error}</Text>;
  const label = (key: string) => life.stages.find((s) => s.key === key)?.label ?? key;
  const measurements = history?.stats.measurements ?? [];
  const growth = history?.stats.growth;

  return (
    <View style={styles.card}>
      <View style={styles.row}>
        <Text style={styles.heading}>Growth</Text>
        <Text style={styles.pill}>{life.current.label}</Text>
      </View>
      <View accessibilityRole="progressbar" accessibilityValue={{ min: 0, max: 100, now: life.progress_percent }} style={styles.track}>
        <View style={[styles.fill, { width: `${Math.max(3, life.progress_percent)}%` }]} />
      </View>
      <Text style={styles.small}>
        {life.age_label} old · {life.progress_percent}% of the way to {life.progress_toward}
      </Text>
      <Text style={styles.body}>{life.current.summary}</Text>
      <View style={styles.focus}>
        <Text style={styles.focusLabel}>What to do now</Text>
        <Text style={styles.body}>{life.current.focus}</Text>
      </View>

      <View style={styles.stages}>
        {life.stages.map((s) => (
          <View key={s.key} style={styles.stage}>
            <View style={[styles.dot, s.state === "done" && styles.dotDone, s.state === "current" && styles.dotCurrent]}>
              {s.state === "done" && <Text style={styles.tick}>✓</Text>}
            </View>
            <Text style={[styles.stageName, s.state === "current" && { color: "#233b2a", fontWeight: "700" }]} numberOfLines={2}>{s.label}</Text>
            {s.state === "upcoming" && s.starts_on && <Text style={styles.stageWhen}>{shortDate(s.starts_on)}</Text>}
          </View>
        ))}
      </View>

      {life.next ? (
        <Text style={styles.small}>
          Next: {life.next.label}{life.next.in_days > 0 ? ` in about ${life.next.in_days} ${life.next.in_days === 1 ? "day" : "days"} (${shortDate(life.next.date)})` : " — any day now"}.
        </Text>
      ) : (
        <Text style={styles.small}>This is the last stage in its life cycle.</Text>
      )}
      {life.harvest && !life.perennial && (
        <Text style={styles.small}>
          {life.harvest.started
            ? `In its harvest window${life.harvest.to ? ` until about ${shortDate(life.harvest.to)}` : ""}.`
            : `First harvest expected around ${shortDate(life.harvest.from)} (in ${horizon(life.harvest.days_to_first)}).`}
        </Text>
      )}
      {life.harvest && life.perennial && !life.harvest.started && (
        <Text style={styles.small}>First fruit expected in {horizon(life.harvest.days_to_first)}, usually between years {Math.round((life.harvest.days_to_first + life.age_days) / 365)} and {Math.round(((life.harvest.to ? Math.max(0, (Date.parse(life.harvest.to) - Date.parse(life.harvest.from)) / 86400000) : 0) + life.harvest.days_to_first + life.age_days) / 365)} of its life.</Text>
      )}
      {life.season && <SeasonSection season={life.season} currentMonth={new Date().getMonth() + 1} />}
      <Text style={styles.small}>
        {life.basis === "observation" && life.observed ? `Based on what you saw on ${shortDate(life.observed.date)}: ${label(life.observed.stage)}.` : "Estimated from the planting date. Tell Ekin what you see to make it more accurate."}
      </Text>

      {!choosing ? (
        <Button secondary title="I see a new stage" onPress={() => { setChoosing(true); setStage(life.stage_options[0]?.key ?? ""); }} />
      ) : (
        <View style={{ gap: 8 }}>
          <Text style={styles.label}>Which stage is it in now?</Text>
          <Choices values={life.stage_options.map((o) => o.key)} labels={Object.fromEntries(life.stage_options.map((o) => [o.key, o.label]))} value={stage} onChange={setStage} />
          <View style={styles.row}>
            <Button disabled={busy || !stage} title="Save stage" onPress={() => save({ kind: "milestone", milestone: stage }, () => setChoosing(false))} />
            <Button secondary title="Cancel" onPress={() => setChoosing(false)} />
          </View>
        </View>
      )}

      <View style={styles.measure}>
        <Text style={styles.label}>Measure growth</Text>
        <View style={styles.row}>
          <View style={{ flex: 1 }}><Field label="Height (cm)" value={height} onChange={setHeight} numeric /></View>
          <Pressable accessibilityRole="button" disabled={busy || !(Number(height) > 0)} onPress={() => { tap(); save({ kind: "measurement", value: Number(height) }, () => setHeight("")); }} style={[styles.log, (busy || !(Number(height) > 0)) && { opacity: 0.5 }]}>
            <Text style={styles.logText}>Log</Text>
          </Pressable>
        </View>
        <GrowthChart points={measurements} />
        {growth && <Text style={styles.small}>Grew from {growth.from} to {growth.to} cm, about {growth.cm_per_week} cm per week.</Text>}
      </View>
      {!!error && <Text style={styles.error}>{error}</Text>}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: "#fff", borderRadius: 18, padding: 16, gap: 10, shadowColor: "#2b3d24", shadowOpacity: 0.07, shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, elevation: 1 },
  row: { flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 10 },
  heading: { fontSize: 18, fontWeight: "700", color: "#233b2a" },
  pill: { fontSize: 13, fontWeight: "700", color: "#2f6b3d", backgroundColor: "#e7eedc", paddingHorizontal: 12, paddingVertical: 5, borderRadius: 14, overflow: "hidden" },
  track: { height: 10, borderRadius: 5, backgroundColor: "#e4e9dc", overflow: "hidden" },
  fill: { height: 10, borderRadius: 5, backgroundColor: "#35573d" },
  body: { fontSize: 14, lineHeight: 21, color: "#41513d" },
  small: { fontSize: 12, lineHeight: 18, color: "#77806f" },
  label: { fontSize: 13, fontWeight: "600", color: "#40513b" },
  focus: { backgroundColor: "#f1f6ea", borderRadius: 12, padding: 12, gap: 2 },
  season: { backgroundColor: "#f6f3ea", borderRadius: 12, padding: 12, gap: 6 },
  strip: { flexDirection: "row", gap: 3, marginTop: 4 },
  stripCol: { flex: 1, alignItems: "center", gap: 3 },
  stripBar: { height: 16, width: "100%", borderRadius: 4 },
  stripNow: { borderWidth: 2, borderColor: "#233b2a" },
  stripMonth: { fontSize: 10, color: "#8b9484" },
  focusLabel: { fontSize: 11, fontWeight: "700", letterSpacing: 0.8, color: "#55734e", textTransform: "uppercase" },
  stages: { flexDirection: "row", gap: 4, marginTop: 2 },
  stage: { flex: 1, alignItems: "center", gap: 4 },
  dot: { width: 20, height: 20, borderRadius: 10, borderWidth: 2, borderColor: "#cbd3c1", alignItems: "center", justifyContent: "center", backgroundColor: "#fff" },
  dotDone: { backgroundColor: "#35573d", borderColor: "#35573d" },
  dotCurrent: { borderColor: "#35573d", backgroundColor: "#bfe3a8" },
  tick: { color: "#fff", fontSize: 11, fontWeight: "800" },
  stageName: { fontSize: 10, color: "#77806f", textAlign: "center", lineHeight: 13 },
  stageWhen: { fontSize: 9, color: "#9aa291" },
  measure: { gap: 6, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: "#e1e6d7", paddingTop: 10 },
  log: { backgroundColor: "#35573d", borderRadius: 14, paddingHorizontal: 20, minHeight: 50, justifyContent: "center", marginTop: 6 },
  logText: { color: "#fff", fontSize: 15, fontWeight: "600" },
  chart: { flexDirection: "row", alignItems: "flex-end", justifyContent: "space-around", gap: 6, minHeight: 110, paddingTop: 6 },
  barCol: { flex: 1, alignItems: "center", justifyContent: "flex-end", gap: 3 },
  bar: { width: "70%", maxWidth: 26, borderRadius: 6, backgroundColor: "#7fae6e" },
  barValue: { fontSize: 10, color: "#41513d", fontWeight: "600" },
  barDate: { fontSize: 9, color: "#9aa291" },
  error: { fontSize: 13, color: "#983e30" },
});
