import React from "react";
import { Pressable, StyleSheet, Text, View } from "react-native";
import { UserEvent } from "./api";
import { MaterialCommunityIcons } from "@expo/vector-icons";

const icon = { watering: "water-outline", maintenance: "content-cut", weather: "weather-partly-cloudy" } as const;

export function localDateKey(): string {
  const now = new Date();
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}
export function whenLabel(event: Pick<UserEvent, "date" | "overdue">): string {
  const key = localDateKey();
  if (event.overdue || event.date < key) return "Overdue";
  if (event.date === key) return "Today";
  const days = Math.round((Date.parse(event.date) - Date.parse(key)) / 86400000);
  return days === 1 ? "Tomorrow" : `In ${days} days`;
}

export default function EventReminders({ events, onDone, onSnooze, disabled = false }: {
  events: UserEvent[];
  onDone?: (event: UserEvent) => void;
  onSnooze?: (event: UserEvent) => void;
  disabled?: boolean;
}) {
  return (
    <View style={{ gap: 10 }}>
      {events.map((event) => {
        const label = whenLabel(event);
        return (
          <View key={`${event.plant_id}:${event.id}`} style={styles.card}>
            <View style={styles.row}>
              <View style={{ flexDirection: "row", alignItems: "center", gap: 6 }}>
                <MaterialCommunityIcons name={icon[event.type]} size={18} color="#4f8a4b" />
                <Text style={[styles.title, { flex: 1 }]}>{event.plant_name}: {event.title}</Text>
              </View>
              <Text style={[styles.small, (label === "Overdue" || label === "Today") && styles.due]}>{label}</Text>
            </View>
            <Text style={styles.small}>{event.space_name} · {event.date}</Text>
            <Text style={styles.body}>{event.advice}</Text>
            {(onDone || onSnooze) && (
              <View style={styles.actions}>
                {onDone && <Pressable accessibilityRole="button" disabled={disabled} onPress={() => onDone(event)} style={[styles.action, styles.primary, disabled && { opacity: 0.5 }]}><Text style={styles.primaryText}>Done</Text></Pressable>}
                {onSnooze && <Pressable accessibilityRole="button" disabled={disabled} onPress={() => onSnooze(event)} style={[styles.action, disabled && { opacity: 0.5 }]}><Text style={styles.actionText}>Snooze 1 day</Text></Pressable>}
              </View>
            )}
          </View>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { padding: 16, borderWidth: 1, borderColor: "#e0e5d8", borderRadius: 16, backgroundColor: "#fff", gap: 6 },
  row: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", gap: 8 },
  title: { flex: 1, fontSize: 15, fontWeight: "600", color: "#2c4432" },
  body: { fontSize: 14, lineHeight: 21, color: "#41513d" },
  small: { fontSize: 12, lineHeight: 18, color: "#77806f" },
  due: { color: "#a15c33", fontWeight: "700" },
  actions: { flexDirection: "row", gap: 8, marginTop: 4 },
  action: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 10, backgroundColor: "#edf1e7" },
  actionText: { color: "#31523d", fontSize: 13, fontWeight: "600" },
  primary: { backgroundColor: "#35573d" },
  primaryText: { color: "#fff", fontSize: 13, fontWeight: "600" },
});
