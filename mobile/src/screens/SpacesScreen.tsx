import React from "react";
import { Text, View } from "react-native";
import { useApp } from "../AppContext";
import { Button } from "../components";
import { s } from "../styles";
import { JoinSpace } from "../Sharing";
import { MaterialCommunityIcons } from "@expo/vector-icons";

export default function SpacesScreen() {
  const app = useApp();
  return (
    <>
      {!app.garden.spaces.length && (
        <View style={s.empty}>
          <MaterialCommunityIcons name="flower-outline" size={56} color="#5E8C3A" />
          <Text style={s.sectionTitle}>Give your plants a place.</Text>
          <Text style={[s.muted, { textAlign: "center" }]}>One windowsill or an entire garden.</Text>
          <Button title="Add a growing space" onPress={app.openSpaceForm} />
        </View>
      )}
      {app.garden.spaces.map((space) => {
        const owner = space.role !== "member";
        return (
          <View key={space.id} style={s.card}>
            <View style={{ flexDirection: "row", alignItems: "center", gap: 8 }}>
              <MaterialCommunityIcons name={space.kind === "pot" ? "pot-outline" : "grass"} size={24} color="#5E8C3A" />
              <Text style={s.sectionTitle}>{space.name}</Text>
            </View>
            {!owner && <Text style={s.notice}>Shared with you by {space.owner_name ?? "its owner"}.</Text>}
            <Text style={s.body}>
              {space.kind} · {space.exposure} · {space.indoors ? "indoors" : "outdoors"}
              {space.volume_litres ? ` · ${space.volume_litres} L` : ""}
            </Text>
            <Text style={s.muted}>
              {space.latitude != null && space.longitude != null ? `${space.latitude.toFixed(4)}, ${space.longitude.toFixed(4)} · ` : ""}
              {space.timezone}
            </Text>
            <Text style={s.small}>
              {space.plants.length} plants{space.polygon ? ` · ${space.polygon.length} outline points` : ""} · {space.drainage ? "Good drainage" : "Check drainage"}
            </Text>
            <View style={s.wrap}>
              <Button secondary title="Suggest plants" onPress={() => app.openSuggestions(String(space.id))} />
              {owner && <Button secondary title="Edit" onPress={() => app.editSpace(space)} />}
              <Button secondary title={owner ? "Share" : "People"} onPress={() => app.shareSpace(space)} />
            </View>
          </View>
        );
      })}
      <View style={s.card}>
        <JoinSpace
          onJoined={(name) =>
            app.run(async () => {
              await app.load();
              app.setNotice(`You joined “${name}”.`);
            })
          }
        />
      </View>
    </>
  );
}
