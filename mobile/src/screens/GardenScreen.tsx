import React from "react";
import { Text, View } from "react-native";
import { useApp } from "../AppContext";
import { Button } from "../components";
import DigestCard from "../DigestCard";
import EventReminders from "../EventReminders";
import { s } from "../styles";
import { Group, ListRow } from "../ui";
import type { PlantWithSpace } from "../api";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import { PlantIcon, plantIconKey } from "../plantIcons";

const nextCheck = (plant: PlantWithSpace) => {
  const open = plant.tasks.filter((t) => !t.completed_at).sort((a, b) => Date.parse(a.due_at) - Date.parse(b.due_at))[0];
  if (!open) return undefined;
  return Date.parse(open.due_at) <= Date.now()
    ? "Check due now"
    : `Next check ${new Date(open.due_at).toLocaleDateString(undefined, { month: "short", day: "numeric" })}`;
};

export default function GardenScreen({ onOpenPlant }: { onOpenPlant: (plantId: number) => void }) {
  const app = useApp();
  return (
    <>
      {!!app.upkeepNow.length && (
        <View style={s.card}>
          <Text style={s.sectionTitle}>Today’s reminders</Text>
          <EventReminders events={app.upkeepNow} disabled={app.busy} onDone={app.markEventDone} onSnooze={app.snoozeEvent} />
        </View>
      )}
      <View style={s.stats}>
        {[
          [app.plants.length, "plants"],
          [app.garden.spaces.length, "spaces"],
          [app.due.length, "checks due"],
        ].map(([value, label]) => (
          <View key={label} style={s.stat}>
            <Text style={s.statValue}>{value}</Text>
            <Text style={s.statLabel}>{label}</Text>
          </View>
        ))}
      </View>
      <DigestCard refreshKey={app.dataVersion} />
      {!app.plants.length ? (
        <View style={s.empty}>
          <MaterialCommunityIcons name="sprout" size={56} color="#4f8a4b" />
          <Text style={s.sectionTitle}>Every garden starts with one plant.</Text>
          <Text style={[s.muted, { textAlign: "center" }]}>Add a pot or draw a plot, then choose what you’re growing.</Text>
          <Button title="Plant the first seed" onPress={app.openPlantForm} />
          <Button secondary title="What can I grow?" onPress={() => app.openSuggestions()} />
        </View>
      ) : (
        <>
          <Text style={s.sectionLabel}>Your plants</Text>
          <Group>
            {app.plants.map((plant) => (
              <ListRow
                key={plant.id}
                icon={<PlantIcon species={plant.species} iconKey={plantIconKey(plant)} size={34} />}
                title={plant.name}
                subtitle={`${app.catalogue[plant.species]?.label ?? plant.species} · ${plant.space.name}`}
                meta={[plant.stage ? `${plant.stage.label} · ${plant.stage.season ?? plant.stage.age_label ?? `day ${plant.stage.age_days}`}` : "", nextCheck(plant)].filter(Boolean).join(" · ")}
                onPress={() => onOpenPlant(plant.id)}
              />
            ))}
          </Group>
        </>
      )}
      {app.archivedCount > 0 && (
        <Button secondary title={`Archive and history (${app.archivedCount})`} onPress={app.openHistory} />
      )}
    </>
  );
}
