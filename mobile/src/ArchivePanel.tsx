import React, { useState } from "react";
import { StyleSheet, Text, TextInput, View } from "react-native";
import type { ArchiveReason } from "./api";
import { Button, Choices } from "./components";

export const REASON_LABELS: Record<ArchiveReason, string> = {
  finished: "Finished its season",
  died: "It died",
  removed: "I removed it",
  other: "Other",
};

/** Asks why a plant is leaving the garden, and what was learned, before archiving it. Its history is kept either way. */
export default function ArchivePanel({ plantName, busy, onConfirm, onCancel }: {
  plantName: string;
  busy: boolean;
  onConfirm: (reason: ArchiveReason, note: string) => void;
  onCancel: () => void;
}) {
  const [reason, setReason] = useState<ArchiveReason>("finished");
  const [note, setNote] = useState("");
  return (
    <View style={styles.card}>
      <Text style={styles.heading}>Archive {plantName}</Text>
      <Text style={styles.muted}>
        It leaves your garden and stops sending reminders. Every check, harvest, measurement and note is kept so you can learn from it.
      </Text>
      <Text style={styles.label}>What happened?</Text>
      <Choices values={Object.keys(REASON_LABELS)} labels={REASON_LABELS} value={reason} onChange={(v) => setReason(v as ArchiveReason)} />
      <Text style={styles.label}>What did you learn? (optional)</Text>
      <TextInput accessibilityLabel="What did you learn" style={styles.input} value={note} onChangeText={setNote} multiline maxLength={1000} placeholder="Too much shade, picked too late, loved the flavour…" />
      <View style={styles.row}>
        <Button disabled={busy} title="Archive plant" onPress={() => onConfirm(reason, note.trim())} />
        <Button secondary disabled={busy} title="Cancel" onPress={onCancel} />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: "#fff", borderRadius: 18, padding: 16, gap: 10 },
  heading: { fontSize: 18, fontWeight: "700", color: "#233b2a" },
  muted: { fontSize: 13, lineHeight: 19, color: "#727d6e" },
  label: { fontSize: 13, fontWeight: "600", color: "#40513b" },
  input: { borderWidth: 1, borderColor: "#dbe1d4", borderRadius: 14, padding: 12, fontSize: 16, minHeight: 70, textAlignVertical: "top", color: "#2c4432", backgroundColor: "#fff" },
  row: { flexDirection: "row", gap: 8, flexWrap: "wrap" },
});
