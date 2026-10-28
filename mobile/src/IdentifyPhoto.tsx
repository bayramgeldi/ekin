import React, { useEffect, useState } from "react";
import { Platform, StyleSheet, Text, View } from "react-native";
import AsyncStorage from "@react-native-async-storage/async-storage";
import { IdentifyCandidate, IdentifyResult, uploadApi } from "./api";
import { Button } from "./components";
import { photoForm, pickPhoto } from "./photo";
import { success } from "./ui";

const CONSENT_KEY = "ekin-photo-consent";
const CONFIDENCE: Record<string, string> = { high: "Confident", medium: "Likely", low: "Unsure" };

/**
 * "Add this plant from a photo": the AI names the plant and, when it is not one of the built-in plants, estimates its care.
 * Nothing is saved here; the person picks a candidate and the plant form is filled in for them to confirm.
 */
export default function IdentifyPhoto({ onPick }: { onPick: (candidate: IdentifyCandidate) => void }) {
  const [consent, setConsent] = useState<boolean | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [result, setResult] = useState<IdentifyResult | null>(null);

  useEffect(() => {
    AsyncStorage.getItem(CONSENT_KEY).then((v) => setConsent(v === "yes")).catch(() => setConsent(false));
  }, []);

  async function start(source: "camera" | "library") {
    if (busy) return;
    setError("");
    setResult(null);
    try {
      const uri = await pickPhoto(source);
      if (!uri) return;
      setBusy(true);
      const found = await uploadApi<IdentifyResult>("/plants/identify", await photoForm(uri));
      setResult(found);
      if (found.candidates.length) success();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not identify the photo.");
    } finally {
      setBusy(false);
    }
  }

  if (consent === null) return null;
  if (!consent) {
    return (
      <View style={styles.box}>
        <Text style={styles.title}>Add it from a photo</Text>
        <Text style={styles.small}>
          The photo you choose is sent to Google’s Gemini service to name the plant and suggest its care. Ekin does not keep the photo, and location data is removed before it is sent. The result is a guess you confirm.
        </Text>
        <Button
          secondary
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
    <View style={styles.box}>
      <Text style={styles.title}>Add it from a photo</Text>
      <View style={styles.row}>
        {Platform.OS !== "web" && <Button secondary disabled={busy} title="Take a photo" onPress={() => start("camera")} />}
        <Button secondary disabled={busy} title={busy ? "Looking…" : "Choose a photo"} onPress={() => start("library")} />
      </View>
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {!!result && !result.candidates.length && <Text style={styles.small}>{result.message}</Text>}
      {result?.candidates.map((c) => (
        <View key={`${c.name}-${c.species}`} style={styles.candidate}>
          <Text style={styles.name}>{c.name} <Text style={styles.conf}>· {CONFIDENCE[c.confidence] ?? c.confidence}</Text></Text>
          {!!c.scientific_name && <Text style={styles.sci}>{c.scientific_name}</Text>}
          <Text style={styles.small}>
            {c.catalogue_match ? "Ekin has hand-written care rules for this plant." : `AI-estimated care. Its growth stages follow ${c.species_label}; check it against local guidance.`}
          </Text>
          <Button title={c.catalogue_match ? "Use this plant" : "Use with estimated care"} onPress={() => { onPick(c); setResult(null); }} />
        </View>
      ))}
      {!!result?.candidates.length && <Text style={styles.small}>A guess from a photo. Check the name and care before you save.</Text>}
    </View>
  );
}

const styles = StyleSheet.create({
  box: { backgroundColor: "#EBE2CC", borderRadius: 16, padding: 14, gap: 10 },
  title: { fontSize: 15, fontWeight: "700", color: "#261D14" },
  row: { flexDirection: "row", flexWrap: "wrap", gap: 8 },
  small: { fontSize: 13, lineHeight: 19, color: "#4E4234" },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 12, borderRadius: 12, lineHeight: 20 },
  candidate: { backgroundColor: "#fff", borderRadius: 14, padding: 12, gap: 6 },
  name: { fontSize: 16, fontWeight: "700", color: "#261D14" },
  conf: { fontSize: 13, fontWeight: "600", color: "#7C6D58" },
  sci: { fontSize: 13, fontStyle: "italic", color: "#7C6D58" },
});
