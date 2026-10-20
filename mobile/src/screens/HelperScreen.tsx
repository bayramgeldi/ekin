import React, { useRef, useState } from "react";
import { Text, View } from "react-native";
import { useApp, HelperMode } from "../AppContext";
import { streamApi } from "../api";
import { Button, Field, icons } from "../components";
import { s } from "../styles";
import PhotoCheck from "../PhotoCheck";
import { plainText } from "../stream";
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
  const [streaming, setStreaming] = useState(false);
  const [asking, setAsking] = useState("");
  const abort = useRef<AbortController | null>(null);

  /** Streams the answer into the card as it is written; the final event replaces it with the validated text. */
  async function ask() {
    if (streaming || !selectedPlant || !question.trim()) return;
    const controller = new AbortController();
    abort.current = controller;
    setStreaming(true);
    setAsking("");
    setAnswer("");
    setAnswerMode("ai");
    setWeatherNote("");
    try {
      const response = await streamApi<{ answer: string; mode: string; care: { weather: { status: string; fetched_at?: string } } }>(
        "/helper/stream",
        { json: { plant_id: Number(selectedPlant), question } },
        (piece) => setAnswer((text) => text + piece),
        controller.signal,
      );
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
    } catch (e) {
      const message = e instanceof Error ? e.message : "Something went wrong.";
      if (message !== "Stopped.") setAsking(message);
    } finally {
      setStreaming(false);
      abort.current = null;
    }
  }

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
          { key: "photo", label: "Photo" },
          { key: "ask", label: "Ask" },
        ]}
        value={mode}
        onChange={onModeChange}
      />
      {mode === "guided" ? (
        <SymptomHelper key={app.helperPlantId} plants={app.plants} initialPlantId={app.helperPlantId ? Number(app.helperPlantId) : undefined} />
      ) : mode === "photo" ? (
        <PhotoCheck key={app.helperPlantId} plants={app.plants} initialPlantId={app.helperPlantId ? Number(app.helperPlantId) : undefined} />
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
            Your question, plant notes, space conditions, and forecast are sent to Google’s Gemini AI service to write the answer. Exact coordinates and account details are excluded.
          </Text>
          {!!asking && <Text accessibilityRole="alert" style={s.small}>{asking}</Text>}
          {streaming ? (
            <Button secondary title="Stop" onPress={() => abort.current?.abort()} />
          ) : (
            <Button title="Ask my plant helper" disabled={!selectedPlant || !question.trim()} onPress={ask} />
          )}
          {!!answer && (
            <View style={s.advice}>
              <Text style={s.eyebrow}>{streaming ? "EKIN AI · WRITING…" : answerMode === "ai" ? "EKIN AI" : "BASELINE CARE RULES · AI UNAVAILABLE"}</Text>
              <Text style={s.body}>{plainText(answer)}</Text>
              <Text style={s.small}>{weatherNote}</Text>
            </View>
          )}
        </View>
      )}
    </View>
  );
}
