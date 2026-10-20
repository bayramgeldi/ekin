import React, { useEffect, useRef, useState } from "react";
import { Image, Platform, StyleSheet, Text, View } from "react-native";
import AsyncStorage from "@react-native-async-storage/async-storage";
import * as ImageManipulator from "expo-image-manipulator";
import * as ImagePicker from "expo-image-picker";
import { PlantWithSpace, streamApi } from "./api";
import { Button, Choices, Field, icons } from "./components";
import { plainText } from "./stream";
import { success } from "./ui";

const CONSENT_KEY = "ekin-photo-consent";
const MAX_SIDE = 1024;

/** Shrinks a photo to about 1,024 px on the long side and re-encodes it as JPEG: smaller to upload, and the location data in the original is dropped. */
async function prepare(uri: string, width: number, height: number) {
  const resize = width >= height ? { width: Math.min(width, MAX_SIDE) } : { height: Math.min(height, MAX_SIDE) };
  const out = await ImageManipulator.manipulateAsync(uri, [{ resize }], { compress: 0.7, format: ImageManipulator.SaveFormat.JPEG });
  return out.uri;
}

/** Appends the file the way each platform's FormData expects: a Blob on the web, a {uri, name, type} descriptor on phones. */
async function photoForm(uri: string, note: string) {
  const form = new FormData();
  if (Platform.OS === "web") form.append("photo", await (await fetch(uri)).blob(), "plant.jpg");
  else form.append("photo", { uri, name: "plant.jpg", type: "image/jpeg" } as unknown as Blob);
  if (note.trim()) form.append("note", note.trim());
  return form;
}

/** Take or choose one photo of a plant and get a streamed description of what is visible. The photo is sent for analysis and not stored. */
export default function PhotoCheck({ plants, initialPlantId }: { plants: PlantWithSpace[]; initialPlantId?: number }) {
  const [plantId, setPlantId] = useState(initialPlantId && plants.some((p) => p.id === initialPlantId) ? String(initialPlantId) : plants[0] ? String(plants[0].id) : "");
  const [consent, setConsent] = useState<boolean | null>(null);
  const [photo, setPhoto] = useState<string | null>(null);
  const [note, setNote] = useState("");
  const [text, setText] = useState("");
  const [mode, setMode] = useState("");
  const [streaming, setStreaming] = useState(false);
  const [error, setError] = useState("");
  const abort = useRef<AbortController | null>(null);

  useEffect(() => {
    AsyncStorage.getItem(CONSENT_KEY).then((v) => setConsent(v === "yes")).catch(() => setConsent(false));
    return () => abort.current?.abort();
  }, []);

  async function choose(source: "camera" | "library") {
    setError("");
    try {
      const permission = source === "camera" ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!permission.granted && Platform.OS !== "web") {
        setError(source === "camera" ? "Allow camera access in your phone settings to take a photo." : "Allow photo access in your phone settings to choose a photo.");
        return;
      }
      const options: ImagePicker.ImagePickerOptions = { mediaTypes: ["images"], quality: 1, allowsEditing: false };
      const picked = source === "camera" ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
      if (picked.canceled || !picked.assets[0]) return;
      const asset = picked.assets[0];
      setPhoto(await prepare(asset.uri, asset.width, asset.height));
      setText("");
      setMode("");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not open the photo.");
    }
  }

  async function analyse() {
    if (!photo || !plantId || streaming) return;
    setStreaming(true);
    setError("");
    setText("");
    setMode("");
    const controller = new AbortController();
    abort.current = controller;
    try {
      const result = await streamApi<{ mode: string; answer: string }>(`/plants/${plantId}/photo-check`, { form: await photoForm(photo, note) }, (piece) => setText((t) => t + piece), controller.signal);
      setText(result.answer);
      setMode(result.mode);
      if (result.mode === "ai") success();
    } catch (e) {
      const message = e instanceof Error ? e.message : "Could not check the photo.";
      if (message !== "Stopped.") setError(message);
    } finally {
      setStreaming(false);
      abort.current = null;
    }
  }

  if (!plants.length) return <Text style={styles.muted}>Add a plant to check its photo.</Text>;
  if (consent === null) return null;
  if (!consent) {
    return (
      <View style={styles.card}>
        <Text style={styles.title}>Before your first photo</Text>
        <Text style={styles.body}>
          The photo you choose, your note and basic plant details are sent to Google’s Gemini service to be analysed. Ekin does not keep the photo, and location data is removed before it is sent. The result is a guess from a picture, not a diagnosis.
        </Text>
        <Button
          title="I understand, continue"
          onPress={() => {
            AsyncStorage.setItem(CONSENT_KEY, "yes").catch(() => undefined);
            setConsent(true);
          }}
        />
      </View>
    );
  }
  return (
    <View style={{ gap: 14 }}>
      {plants.length > 1 && (
        <>
          <Text style={styles.label}>Which plant?</Text>
          <Choices values={plants.map((p) => String(p.id))} labels={Object.fromEntries(plants.map((p) => [String(p.id), `${icons[p.species] ?? "🌱"} ${p.name}`]))} value={plantId} onChange={setPlantId} />
        </>
      )}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {photo ? <Image accessibilityLabel="The photo to check" source={{ uri: photo }} style={styles.preview} resizeMode="cover" /> : <Text style={styles.muted}>Take a clear, well-lit photo of the affected leaves or the whole plant.</Text>}
      <View style={styles.row}>
        {Platform.OS !== "web" && <Button secondary disabled={streaming} title="Take a photo" onPress={() => choose("camera")} />}
        <Button secondary disabled={streaming} title={photo ? "Choose another" : "Choose a photo"} onPress={() => choose("library")} />
      </View>
      {!!photo && (
        <>
          <Field label="Anything to add? (optional)" placeholder="Spots appeared last week after moving it" value={note} onChange={setNote} />
          {streaming ? <Button secondary title="Stop" onPress={() => abort.current?.abort()} /> : <Button title="Check this photo" onPress={analyse} />}
        </>
      )}
      {(streaming || !!text) && (
        <View style={styles.answer}>
          <Text style={styles.eyebrow}>{streaming ? "LOOKING AT YOUR PHOTO…" : mode === "ai" ? "EKIN AI · FROM YOUR PHOTO" : "PHOTO CHECK"}</Text>
          {!!text && <Text style={styles.body}>{plainText(text)}</Text>}
          {mode === "ai" && <Text style={styles.small}>A guess from a photo, not a diagnosis. Use the guided check to narrow it down.</Text>}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: "#fff", borderRadius: 18, padding: 18, gap: 12 },
  title: { fontSize: 20, fontWeight: "800", color: "#233b2a" },
  label: { fontSize: 14, fontWeight: "700", color: "#40513b" },
  muted: { fontSize: 14, color: "#727d6e", lineHeight: 20 },
  body: { fontSize: 16, lineHeight: 24, color: "#2c4432" },
  small: { fontSize: 12, lineHeight: 18, color: "#77806f" },
  error: { backgroundColor: "#fcebe5", color: "#983e30", padding: 14, borderRadius: 12, lineHeight: 22 },
  row: { flexDirection: "row", flexWrap: "wrap", gap: 8 },
  preview: { width: "100%", aspectRatio: 4 / 3, borderRadius: 16, backgroundColor: "#e0e5d8" },
  answer: { backgroundColor: "#edf2e7", borderRadius: 16, padding: 16, gap: 6 },
  eyebrow: { fontSize: 11, fontWeight: "700", letterSpacing: 1.2, color: "#55734e" },
});
