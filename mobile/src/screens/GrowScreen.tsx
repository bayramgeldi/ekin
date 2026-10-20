import React, { useState } from "react";
import { View } from "react-native";
import { useApp } from "../AppContext";
import PlantingCalendar from "../PlantingCalendar";
import PlantSuggestions, { dateInZone } from "../PlantSuggestions";
import { Segmented } from "../ui";

/** "What can I grow?": ideas for a chosen date, or a twelve-month calendar for each space. */
export default function GrowScreen() {
  const app = useApp();
  const [mode, setMode] = useState<"ideas" | "calendar">("ideas");
  return (
    <View style={{ gap: 16 }}>
      <Segmented
        options={[
          { key: "ideas", label: "Ideas" },
          { key: "calendar", label: "Calendar" },
        ]}
        value={mode}
        onChange={setMode}
      />
      {mode === "ideas" ? (
        <PlantSuggestions
          key={app.suggestSpace}
          spaces={app.garden.spaces}
          initialSpace={app.suggestSpace}
          onCreate={app.openSpaceForm}
          onChoose={(item, space, intendedDate) => app.startPlanting(item.species, item.label, space, intendedDate)}
          onChooseExtra={(item, space, intendedDate) => app.startPlanting(item.species, item.name, space, intendedDate, item.profile)}
        />
      ) : (
        <PlantingCalendar
          spaces={app.garden.spaces}
          onPlant={(species, label, space) => app.startPlanting(species, label, space, dateInZone(space.timezone))}
        />
      )}
    </View>
  );
}
