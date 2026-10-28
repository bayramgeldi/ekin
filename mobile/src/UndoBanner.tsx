import React, { useEffect } from "react";
import { Pressable, StyleSheet, Text, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { tap } from "./ui";

/** A short-lived "Deleted — Undo" bar that floats above the tab bar. Dismisses itself after a few seconds. */
export default function UndoBanner({ message, onUndo, onDismiss, seconds = 8 }: { message: string; onUndo: () => void; onDismiss: () => void; seconds?: number }) {
  const insets = useSafeAreaInsets();
  useEffect(() => {
    const timer = setTimeout(onDismiss, seconds * 1000);
    return () => clearTimeout(timer);
  }, [message]);
  return (
    <View pointerEvents="box-none" style={[styles.wrap, { bottom: insets.bottom + 92 }]}>
      <View style={styles.bar} accessibilityLiveRegion="polite">
        <Text style={styles.text} numberOfLines={2}>{message}</Text>
        <Pressable accessibilityRole="button" onPress={() => { tap(); onUndo(); }} hitSlop={10}>
          <Text style={styles.undo}>Undo</Text>
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel="Dismiss" onPress={onDismiss} hitSlop={10}>
          <Text style={styles.close}>✕</Text>
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { position: "absolute", left: 16, right: 16, alignItems: "center" },
  bar: { flexDirection: "row", alignItems: "center", gap: 16, backgroundColor: "#261D14", borderRadius: 16, paddingHorizontal: 18, paddingVertical: 14, maxWidth: 560, width: "100%", shadowColor: "#000", shadowOpacity: 0.25, shadowRadius: 12, shadowOffset: { width: 0, height: 4 }, elevation: 6 },
  text: { flex: 1, color: "#fff", fontSize: 14 },
  undo: { color: "#F2C66D", fontSize: 15, fontWeight: "800" },
  close: { color: "#B8A98F", fontSize: 15 },
});
