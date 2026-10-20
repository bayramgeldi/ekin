import React, { useEffect, useRef, useState } from "react";
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from "react-native";
import { SkeletonRows } from "./ui";
import { api } from "./api";
import { MaterialCommunityIcons } from "@expo/vector-icons";

type PlantEvent = {
  id: string;
  type: "watering" | "maintenance" | "weather";
  title: string;
  date: string;
  due_at: string | null;
  overdue: boolean;
  advice: string;
  source: "rules" | "ai";
};
type EventsResult = { plant_id: number; today: string; mode: "rules" | "ai"; events: PlantEvent[] };

const icon = { watering: "water-outline", maintenance: "content-cut", weather: "weather-partly-cloudy" } as const;

function when(date: string, today: string, overdue: boolean): string {
  if (overdue) return "Overdue";
  const days = Math.round((Date.parse(date) - Date.parse(today)) / 86400000);
  if (days <= 0) return "Today";
  if (days === 1) return "Tomorrow";
  return `In ${days} days`;
}

export default function PlantEvents({ plantId, defaultOpen = false }: { plantId: number; defaultOpen?: boolean }) {
  const [open, setOpen] = useState(defaultOpen);
  const [data, setData] = useState<EventsResult | null>(null);
  const [loading, setLoading] = useState(false);
  const [explaining, setExplaining] = useState(false);
  const [error, setError] = useState("");
  const generation = useRef(0);
  useEffect(() => {
    if (defaultOpen) request(false);
    return () => { generation.current++; };
  }, []);

  async function request(ai: boolean) {
    const ticket = ++generation.current;
    ai ? setExplaining(true) : setLoading(true);
    setError("");
    try {
      const result = ai
        ? await api<EventsResult>(`/plants/${plantId}/events/advice`, {})
        : await api<EventsResult>(`/plants/${plantId}/events`);
      if (ticket !== generation.current) return;
      setData(result);
      if (ai && result.mode !== "ai") setError("AI advice is unavailable right now, so these are standard care notes.");
    } catch (e) {
      if (ticket === generation.current) setError(e instanceof Error ? e.message : "Could not load upcoming care.");
    } finally {
      if (ticket === generation.current) { setLoading(false); setExplaining(false); }
    }
  }
  function toggle() {
    const next = !open;
    setOpen(next);
    if (next && !data) request(false);
  }

  return (
    <View style={styles.box}>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={toggle}>
        <Text style={styles.toggle}>{open ? "▾ Upcoming care" : "▸ Upcoming care"}</Text>
      </Pressable>
      {open && (
        <View style={{ gap: 10 }}>
          {loading && <SkeletonRows count={2} />}
          {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
          {data && !data.events.length && <Text style={styles.small}>Nothing scheduled in the next two weeks.</Text>}
          {data?.events.map((event) => (
            <View key={event.id} style={styles.event}>
              <View style={styles.row}>
                <View style={{ flexDirection: "row", alignItems: "center", gap: 6 }}>
                  <MaterialCommunityIcons name={icon[event.type]} size={18} color="#4f8a4b" />
                  <Text style={[styles.title, { flex: 1 }]}>{event.title}</Text>
                </View>
                <Text style={[styles.small, event.overdue && styles.due]}>{when(event.date, data.today, event.overdue)}</Text>
              </View>
              <Text style={styles.body}>{event.advice}</Text>
            </View>
          ))}
          {data && !!data.events.length && (
            <>
              <Text style={styles.small}>{data.mode === "ai" ? "Advice written by AI from your plant and space. Dates come from care rules." : "Standard care notes. Dates come from care rules."}</Text>
              {data.mode !== "ai" && (
                <Pressable accessibilityRole="button" disabled={explaining} onPress={() => request(true)} style={[styles.button, explaining && { opacity: 0.5 }]}>
                  <Text style={styles.buttonText}>{explaining ? "Asking AI… up to 90 seconds" : "Explain with AI"}</Text>
                </Pressable>
              )}
              {explaining && <ActivityIndicator color="#31523d" />}
            </>
          )}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  box: { gap: 10, paddingTop: 6, borderTopWidth: 1, borderTopColor: "#e1e6d9" },
  toggle: { fontSize: 14, fontWeight: "600", color: "#31523d", paddingVertical: 6 },
  event: { backgroundColor: "#f4f7ee", borderRadius: 12, padding: 12, gap: 4 },
  row: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", gap: 8 },
  title: { flex: 1, fontSize: 14, fontWeight: "600", color: "#2c4432" },
  body: { fontSize: 13, lineHeight: 19, color: "#41513d" },
  small: { fontSize: 12, lineHeight: 18, color: "#77806f" },
  due: { color: "#a15c33", fontWeight: "700" },
  error: { backgroundColor: "#fcebe5", color: "#983e30", padding: 10, borderRadius: 10, lineHeight: 20 },
  button: { backgroundColor: "#edf1e7", paddingHorizontal: 16, paddingVertical: 12, borderRadius: 12, alignSelf: "flex-start" },
  buttonText: { color: "#31523d", fontSize: 13, fontWeight: "600" },
});
