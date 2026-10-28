import React, { useState } from "react";
import { Pressable, StyleSheet, Text, View } from "react-native";
import { api, Recommendation } from "./api";
import { SkeletonRows } from "./ui";

/** Explains, on request, why this plant's soil check falls when it does: the baseline and every adjustment to it. */
export default function WhySchedule({ plantId }: { plantId: number }) {
  const [open, setOpen] = useState(false);
  const [data, setData] = useState<Recommendation | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  async function toggle() {
    const next = !open;
    setOpen(next);
    if (next && !data) {
      setLoading(true);
      setError("");
      try {
        setData(await api<Recommendation>(`/plants/${plantId}/advice`));
      } catch (e) {
        setError(e instanceof Error ? e.message : "Could not load the explanation.");
      } finally {
        setLoading(false);
      }
    }
  }

  return (
    <View style={styles.box}>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={toggle} hitSlop={8}>
        <Text style={styles.toggle}>{open ? "▾ Why this schedule?" : "▸ Why this schedule?"}</Text>
      </Pressable>
      {open && loading && <SkeletonRows count={2} />}
      {open && !!error && <Text style={styles.error}>{error}</Text>}
      {open && data && (
        <View style={{ gap: 8 }}>
          {data.factors.map((factor, index) => (
            <View key={index} style={styles.row}>
              <Text style={styles.label}>{factor.label}</Text>
              <Text style={[styles.change, factor.change ? (factor.change > 0 ? styles.up : styles.down) : null]}>
                {factor.change === null ? `${factor.days} days` : `${factor.change > 0 ? "+" : "−"}${Math.abs(factor.change)} day${Math.abs(factor.change) === 1 ? "" : "s"} → ${factor.days}`}
              </Text>
            </View>
          ))}
          <Text style={styles.result}>Check about every {data.interval_days} {data.interval_days === 1 ? "day" : "days"}.</Text>
          {data.weather.status === "live" ? (
            <Text style={styles.small}>The forecast was included in this plan.</Text>
          ) : (
            <Text style={styles.small}>{data.weather.note ?? "Outdoor weather does not apply here."}</Text>
          )}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  box: { gap: 8, paddingTop: 4 },
  toggle: { fontSize: 14, fontWeight: "600", color: "#1F3A2A", paddingVertical: 4 },
  row: { flexDirection: "row", justifyContent: "space-between", gap: 12, backgroundColor: "#FBF7EC", borderRadius: 10, paddingHorizontal: 12, paddingVertical: 9 },
  label: { flex: 1, fontSize: 13, color: "#4E4234" },
  change: { fontSize: 13, fontWeight: "600", color: "#4E4234" },
  up: { color: "#1F3A2A" },
  down: { color: "#B5651D" },
  result: { fontSize: 14, fontWeight: "700", color: "#261D14" },
  small: { fontSize: 12, color: "#7C6D58", lineHeight: 18 },
  error: { fontSize: 13, color: "#A8412A" },
});
