import React, { useState } from "react";
import { Platform, Text, View } from "react-native";
import { useApp } from "../AppContext";
import ArchivePanel from "../ArchivePanel";
import { Button } from "../components";
import GrowthCard from "../GrowthCard";
import Journal from "../Journal";
import PlantEvents from "../PlantEvents";
import { s } from "../styles";
import { Sheet } from "../ui";
import WhySchedule from "../WhySchedule";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import { PlantIcon, plantIconKey } from "../plantIcons";

/** Everything about one plant: its growth stage, upcoming care, schedule, companions, journal and actions. */
export default function PlantSheet({ plantId, onClose }: { plantId: number | null; onClose: () => void }) {
  const app = useApp();
  const [version, setVersion] = useState(0);
  const [archiving, setArchiving] = useState(false);
  const plant = app.plants.find((p) => p.id === plantId) ?? null;
  const labelOf = (id: string) => app.catalogue[id]?.label ?? id;
  const companions = plant ? app.catalogue[plant.species]?.companions : undefined;
  const shared = plant?.space.role === "member";
  const close = () => {
    setArchiving(false);
    onClose();
  };

  return (
    <Sheet visible={!!plant} title={plant?.name ?? ""} closeLabel="Done" onClose={close}>
      {plant && (
        <>
          <View style={{ alignItems: "center", gap: 6 }}>
            <View style={s.detailArt}>
              <PlantIcon species={plant.species} iconKey={plantIconKey(plant)} size={64} />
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
          {!!plant.profile && (
            <View style={s.card}>
              <Text style={s.label}>AI-estimated care</Text>
              <Text style={s.body}>
                {plant.profile.scientific_name ? `${plant.profile.scientific_name}. ` : ""}Soil checks about every {plant.profile.watering_days} days. Growth stages follow {labelOf(plant.species)}.
              </Text>
              <Text style={s.small}>{plant.profile.tip} These details were estimated by AI: confirm them with local guidance.</Text>
            </View>
          )}
          {!!plant.notes && (
            <View style={s.card}>
              <Text style={s.label}>Notes</Text>
              <Text style={s.body}>{plant.notes}</Text>
            </View>
          )}
          <GrowthCard plantId={plant.id} version={version} onChanged={() => { setVersion((v) => v + 1); app.load().catch(() => {}); }} />
          <View style={s.card}>
            <WhySchedule plantId={plant.id} />
            <PlantEvents plantId={plant.id} defaultOpen />
          </View>
          {!!companions && (companions.good.length > 0 || companions.avoid.length > 0) && (
            <View style={s.card}>
              <Text style={s.label}>Neighbours</Text>
              {companions.good.length > 0 && <View style={{ flexDirection: "row", gap: 8, alignItems: "flex-start" }}>
                  <MaterialCommunityIcons name="leaf" size={18} color="#4f8a4b" style={{ marginTop: 2 }} />
                  <Text style={[s.body, { flex: 1 }]}>Grows well with {companions.good.map(labelOf).join(", ")}.</Text>
                </View>}
              {companions.avoid.length > 0 && <View style={{ flexDirection: "row", gap: 8, alignItems: "flex-start" }}>
                  <MaterialCommunityIcons name="alert-outline" size={18} color="#b0732a" style={{ marginTop: 2 }} />
                  <Text style={[s.body, { flex: 1 }]}>Best kept apart from {companions.avoid.map(labelOf).join(", ")}.</Text>
                </View>}
              <Text style={s.small}>General companion-planting guidance; results vary with variety and spacing.</Text>
            </View>
          )}
          <Journal plantId={plant.id} version={version} />
          {archiving ? (
            <ArchivePanel
              plantName={plant.name}
              busy={app.busy}
              onCancel={() => setArchiving(false)}
              onConfirm={async (reason, note) => {
                const target = plant;
                close();
                await app.archivePlant(target, reason, note);
              }}
            />
          ) : (
            <>
              <Button
                title="Something looks wrong"
                onPress={() => {
                  close();
                  app.askHelper(plant.id, "guided");
                }}
              />
              <Button
                secondary
                title="Ask the plant helper"
                onPress={() => {
                  close();
                  app.askHelper(plant.id, "ask");
                }}
              />
              <Button
                secondary
                title="Edit or delete"
                onPress={() => {
                  const target = plant;
                  close();
                  // iOS cannot present one sheet while another is still dismissing.
                  setTimeout(() => app.editPlant(target), Platform.OS === "ios" ? 450 : 0);
                }}
              />
              <Button secondary title="Archive this plant…" onPress={() => setArchiving(true)} />
            </>
          )}
        </>
      )}
    </Sheet>
  );
}
