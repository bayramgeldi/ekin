import React, { useCallback, useEffect, useState } from "react";
import { Pressable, StyleSheet, Text, TextInput, View } from "react-native";
import { api, JournalItem } from "./api";
import { confirmDelete } from "./components";
import { SkeletonRows, success, tap } from "./ui";
import { MaterialCommunityIcons } from "@expo/vector-icons";

const ICON: Record<JournalItem["type"], React.ComponentProps<typeof MaterialCommunityIcons>["name"]> = { planted: "sprout", check: "check-circle-outline", note: "note-text-outline", harvest: "basket-outline", milestone: "flag-checkered", measurement: "ruler", archived: "archive-outline" };

/** A plant's timeline: planting, every soil check with what the soil was like, and the user's own notes and harvests. */
export default function Journal({ plantId, readOnly = false, version = 0 }: { plantId: number; readOnly?: boolean; version?: number }) {
  const [items, setItems] = useState<JournalItem[] | null>(null);
  const [kind, setKind] = useState<"note" | "harvest">("note");
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    try {
      setItems((await api<{ items: JournalItem[] }>(`/plants/${plantId}/journal`)).items);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not load the journal.");
    }
  }, [plantId]);
  useEffect(() => {
    load();
  }, [load, version]);

  async function add() {
    if (busy || !text.trim()) return;
    setBusy(true);
    setError("");
    try {
      await api(`/plants/${plantId}/journal`, { kind, body: text.trim() });
      setText("");
      success();
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not save the entry.");
    } finally {
      setBusy(false);
    }
  }
  async function remove(item: JournalItem) {
    if (!(await confirmDelete("Delete this entry?", item.body))) return;
    try {
      await api(`/journal/${item.id.replace("j-", "")}`, undefined, "DELETE");
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not delete the entry.");
    }
  }

  return (
    <View style={styles.box}>
      <Text style={styles.heading}>Journal</Text>
      {!readOnly && (
      <>
      <View style={styles.kinds}>
        {(["note", "harvest"] as const).map((k) => (
          <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: kind === k }} onPress={() => { tap(); setKind(k); }} style={[styles.kind, kind === k && styles.kindOn]}>
            <Text style={[styles.kindText, kind === k && { color: "#fff" }]}>{k === "note" ? "Note" : "Harvest"}</Text>
          </Pressable>
        ))}
      </View>
      <TextInput
        accessibilityLabel={kind === "note" ? "Journal note" : "Harvest details"}
        style={styles.input}
        value={text}
        onChangeText={setText}
        placeholder={kind === "note" ? "What did you notice or do?" : "What did you pick? e.g. 20 leaves"}
        multiline
        maxLength={1000}
      />
      <Pressable accessibilityRole="button" disabled={busy || !text.trim()} onPress={add} style={[styles.add, (busy || !text.trim()) && { opacity: 0.5 }]}>
        <Text style={styles.addText}>{kind === "note" ? "Add note" : "Log harvest"}</Text>
      </Pressable>
      </>
      )}
      {!!error && <Text style={styles.error}>{error}</Text>}
      {!items && !error && <SkeletonRows count={3} />}
      {items?.map((item) => (
        <View key={item.id} style={styles.item}>
          <MaterialCommunityIcons name={ICON[item.type]} size={22} color="#5E8C3A" />
          <View style={{ flex: 1, gap: 2 }}>
            <Text style={styles.body}>{item.body}</Text>
            <Text style={styles.meta}>
              {new Date(item.date + "T12:00:00").toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" })}
              {item.by ? ` · ${item.by}` : ""}
            </Text>
          </View>
          {item.deletable && !readOnly && (
            <Pressable accessibilityRole="button" accessibilityLabel="Delete entry" onPress={() => remove(item)} hitSlop={10}>
              <Text style={styles.remove}>✕</Text>
            </Pressable>
          )}
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  box: { gap: 10, backgroundColor: "#fff", borderRadius: 18, padding: 16 },
  heading: { fontSize: 18, fontWeight: "700", color: "#261D14" },
  kinds: { flexDirection: "row", gap: 8 },
  kind: { paddingVertical: 9, paddingHorizontal: 14, borderRadius: 18, backgroundColor: "#EBE2CC", minHeight: 40, justifyContent: "center" },
  kindOn: { backgroundColor: "#1F3A2A" },
  kindText: { fontSize: 14, fontWeight: "600", color: "#1F3A2A" },
  input: { borderWidth: 1, borderColor: "#DDD2B8", borderRadius: 14, padding: 12, fontSize: 16, minHeight: 70, textAlignVertical: "top", color: "#261D14", backgroundColor: "#fff" },
  add: { alignSelf: "flex-start", backgroundColor: "#1F3A2A", borderRadius: 14, paddingHorizontal: 18, paddingVertical: 12, minHeight: 46, justifyContent: "center" },
  addText: { color: "#fff", fontSize: 15, fontWeight: "600" },
  item: { flexDirection: "row", gap: 12, alignItems: "flex-start", paddingVertical: 8, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: "#DDD2B8" },
  body: { fontSize: 15, lineHeight: 21, color: "#261D14" },
  meta: { fontSize: 12, color: "#A39581" },
  remove: { fontSize: 16, color: "#A8412A", paddingHorizontal: 4 },
  error: { fontSize: 13, color: "#A8412A" },
});
