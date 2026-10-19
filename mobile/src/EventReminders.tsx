import React from "react";
import { StyleSheet, Text, View } from "react-native";
import { UserEvent } from "./api";

const icon = { watering: "💧", maintenance: "✂️", weather: "🌦️" } as const;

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

export default function EventReminders({ events }: { events: UserEvent[] }) {
  return (
    <View style={{ gap: 10 }}>
      {events.map((event) => {
        const label = whenLabel(event);
        return (
          <View key={`${event.plant_id}:${event.id}`} style={styles.card}>
            <View style={styles.row}>
              <Text style={styles.title}>{icon[event.type]} {event.plant_name}: {event.title}</Text>
              <Text style={[styles.small, (label === "Overdue" || label === "Today") && styles.due]}>{label}</Text>
            </View>
            <Text style={styles.small}>{event.space_name} · {event.date}</Text>
            <Text style={styles.body}>{event.advice}</Text>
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
});
