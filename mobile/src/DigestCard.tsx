import React, { useCallback, useEffect, useState } from "react";
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from "react-native";
import { api, Digest } from "./api";
import { Skeleton, tap } from "./ui";

/** "This week" summary on the garden screen: what was done, what is overdue, and what is coming. */
export default function DigestCard({ refreshKey }: { refreshKey: number }) {
  const [digest, setDigest] = useState<Digest | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    try {
      setDigest(await api<Digest>("/digest"));
      setError("");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not load your weekly summary.");
    }
  }, []);
  useEffect(() => {
    load();
  }, [load, refreshKey]);

  async function rewrite() {
    setBusy(true);
    setError("");
    try {
      setDigest(await api<Digest>("/digest/summary", {}));
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not write the summary.");
    } finally {
      setBusy(false);
    }
  }

  if (!digest && !error) {
    return (
      <View style={styles.card}>
        <Skeleton height={16} width="40%" />
        <Skeleton height={14} />
        <Skeleton height={14} width="80%" />
      </View>
    );
  }
  if (!digest || digest.plants === 0) return null;
  const { stats } = digest;
  return (
    <View style={styles.card}>
      <Text style={styles.title}>This week</Text>
      <View style={styles.stats}>
        {[
          [stats.checks_done, "checks done"],
          [stats.harvests, "harvests"],
          [stats.overdue, "overdue"],
          [stats.upkeep_coming, "coming up"],
        ].map(([value, label]) => (
          <View key={label} style={styles.stat}>
            <Text style={[styles.value, label === "overdue" && Number(value) > 0 && { color: "#a15c33" }]}>{value}</Text>
            <Text style={styles.label}>{label}</Text>
          </View>
        ))}
      </View>
      <Text style={styles.summary}>{digest.summary}</Text>
      {!!error && <Text style={styles.error}>{error}</Text>}
      <View style={styles.row}>
        <Text style={styles.small}>{digest.mode === "ai" ? "Written by AI from your numbers" : "From your care history"}</Text>
        {busy ? <ActivityIndicator color="#31523d" /> : digest.mode !== "ai" && (
          <Pressable accessibilityRole="button" onPress={() => { tap(); rewrite(); }} hitSlop={8}>
            <Text style={styles.link}>Rewrite with AI</Text>
          </Pressable>
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: "#fff", borderRadius: 18, padding: 16, gap: 10, shadowColor: "#2b3d24", shadowOpacity: 0.07, shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, elevation: 1 },
  title: { fontSize: 18, fontWeight: "700", color: "#233b2a" },
  stats: { flexDirection: "row", justifyContent: "space-between" },
  stat: { alignItems: "center", flex: 1 },
  value: { fontSize: 24, fontWeight: "800", color: "#35573d" },
  label: { fontSize: 11, color: "#727d6e" },
  summary: { fontSize: 15, lineHeight: 22, color: "#41513d" },
  row: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", gap: 8 },
  small: { fontSize: 12, color: "#8b9484", flex: 1 },
  link: { fontSize: 13, fontWeight: "700", color: "#35573d" },
  error: { fontSize: 13, color: "#983e30" },
});
