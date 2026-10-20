import React from "react";
import { Platform, Text, View } from "react-native";
import { useApp } from "../AppContext";
import { Button, icons } from "../components";
import Journal from "../Journal";
import PlantEvents from "../PlantEvents";
import { s } from "../styles";
import { Sheet } from "../ui";
import WhySchedule from "../WhySchedule";

/** Everything about one plant: upcoming care, why its schedule is what it is, companions, journal and actions. */
export default function PlantSheet({ plantId, onClose }: { plantId: number | null; onClose: () => void }) {
  const app = useApp();
  const plant = app.plants.find((p) => p.id === plantId) ?? null;
  const labelOf = (id: string) => app.catalogue[id]?.label ?? id;
  const companions = plant ? app.catalogue[plant.species]?.companions : undefined;
  const shared = plant?.space.role === "member";

  return (
    <Sheet visible={!!plant} title={plant?.name ?? ""} closeLabel="Done" onClose={onClose}>
      {plant && (
        <>
          <View style={{ alignItems: "center", gap: 6 }}>
            <View style={s.detailArt}>
              <Text style={{ fontSize: 56 }}>{icons[plant.species] || "🌱"}</Text>
            </View>
            <Text style={s.detailName}>{plant.name}</Text>
            <Text style={s.muted}>
              {labelOf(plant.species)} · {plant.space.name}
            </Text>
            <Text style={s.small}>
              {plant.space.indoors ? "Indoor" : "Outdoor"} · {plant.space.exposure} light · {plant.space.kind}
              {shared && plant.space.owner_name ? ` · shared by ${plant.space.owner_name}` : ""}
            </Text>
          </View>
          {!!plant.notes && (
            <View style={s.card}>
              <Text style={s.label}>Notes</Text>
              <Text style={s.body}>{plant.notes}</Text>
            </View>
          )}
          <View style={s.card}>
            <WhySchedule plantId={plant.id} />
            <PlantEvents plantId={plant.id} defaultOpen />
          </View>
          {!!companions && (companions.good.length > 0 || companions.avoid.length > 0) && (
            <View style={s.card}>
              <Text style={s.label}>Neighbours</Text>
              {companions.good.length > 0 && <Text style={s.body}>🌿 Grows well with {companions.good.map(labelOf).join(", ")}.</Text>}
              {companions.avoid.length > 0 && <Text style={s.body}>⚠️ Best kept apart from {companions.avoid.map(labelOf).join(", ")}.</Text>}
              <Text style={s.small}>General companion-planting guidance; results vary with variety and spacing.</Text>
            </View>
          )}
          <Journal plantId={plant.id} />
          <Button
            title="Something looks wrong"
            onPress={() => {
              onClose();
              app.askHelper(plant.id, "guided");
            }}
          />
          <Button
            secondary
            title="Ask the plant helper"
            onPress={() => {
              onClose();
              app.askHelper(plant.id, "ask");
            }}
          />
          <Button
            secondary
            title="Edit or delete"
            onPress={() => {
              const target = plant;
              onClose();
              // iOS cannot present one sheet while another is still dismissing.
              setTimeout(() => app.editPlant(target), Platform.OS === "ios" ? 450 : 0);
            }}
          />
        </>
      )}
    </Sheet>
  );
}
