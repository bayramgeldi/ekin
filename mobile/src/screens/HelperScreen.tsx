import React, { useState } from "react";
import { Text, View } from "react-native";
import { useApp, HelperMode } from "../AppContext";
import { api } from "../api";
import { Button, Field, icons } from "../components";
import { s } from "../styles";
import SymptomHelper from "../SymptomHelper";
import { Segmented } from "../ui";

/** Two ways to get help with a plant: guided questions about a problem, or a free-form question for the AI helper. */
export default function HelperScreen({ mode, onModeChange }: { mode: HelperMode; onModeChange: (mode: HelperMode) => void }) {
  const app = useApp();
  const [selectedPlant, setSelectedPlant] = useState(app.helperPlantId);
  const [question, setQuestion] = useState("");
  const [answer, setAnswer] = useState("");
  const [answerMode, setAnswerMode] = useState("");
  const [weatherNote, setWeatherNote] = useState("");

  if (!app.plants.length) {
    return (
      <View style={s.empty}>
        <Text>Add your first plant to get contextual advice.</Text>
        <Button title="Add a plant" onPress={app.openPlantForm} />
      </View>
    );
  }
  return (
    <View style={{ gap: 16 }}>
      <Segmented
        options={[
          { key: "guided", label: "Guided check" },
          { key: "ask", label: "Ask a question" },
        ]}
        value={mode}
        onChange={onModeChange}
      />
      {mode === "guided" ? (
        <SymptomHelper key={app.helperPlantId} plants={app.plants} initialPlantId={app.helperPlantId ? Number(app.helperPlantId) : undefined} />
      ) : (
        <View style={s.card}>
          <Text style={s.label}>Choose a plant</Text>
          <View style={s.wrap}>
            {app.plants.map((p) => (
              <Button
                key={p.id}
                secondary={selectedPlant !== String(p.id)}
                title={`${icons[p.species] || "🌱"} ${p.name}`}
                onPress={() => {
                  setSelectedPlant(String(p.id));
                  setAnswer("");
                }}
              />
            ))}
          </View>
          <Field label="What would you like to know?" placeholder="Why are the lower leaves turning yellow?" value={question} onChange={setQuestion} />
          <Text style={s.small}>
            Your question, plant notes, space conditions, and forecast are processed by your AI service. Exact coordinates and account details are excluded.
          </Text>
          <Button
            title="Ask my plant helper"
            disabled={app.busy || !selectedPlant || !question.trim()}
            onPress={() =>
              app.run(async () => {
                const response = await api<{ answer: string; mode: string; care: { weather: { status: string; fetched_at?: string } } }>("/helper", {
                  plant_id: Number(selectedPlant),
                  question,
                });
                setAnswer(response.answer);
                setAnswerMode(response.mode);
                const weather = response.care.weather;
                setWeatherNote(
                  weather.status === "live"
                    ? `Open-Meteo forecast · updated ${new Date(weather.fetched_at!).toLocaleString()}`
                    : weather.status === "indoors"
                      ? "Indoor plant · outdoor weather does not affect this plan."
                      : "Weather unavailable · using the plant baseline.",
                );
              })
            }
          />
          {!!answer && (
            <View style={s.advice}>
              <Text style={s.eyebrow}>{answerMode === "ai" ? "EKIN AI" : "BASELINE CARE RULES · AI UNAVAILABLE"}</Text>
              <Text style={s.body}>{answer}</Text>
              <Text style={s.small}>{weatherNote}</Text>
            </View>
          )}
        </View>
      )}
    </View>
  );
}
