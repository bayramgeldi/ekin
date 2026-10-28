import React from "react";
import { Image, Linking, Modal, Pressable, StyleSheet, Text, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { PlantLookup } from "./api";
import { palette } from "./theme";
import { tap } from "./ui";

type Photo = NonNullable<PlantLookup["image"]>;

/** Full-screen view of a plant photo with its author and licence. Tap anywhere, or Close, to dismiss. */
export default function PhotoViewer({ photo, title, visible, onClose }: { photo: Photo; title: string; visible: boolean; onClose: () => void }) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose} statusBarTranslucent>
      <Pressable accessibilityRole="button" accessibilityLabel="Close photo" onPress={() => { tap(); onClose(); }} style={[styles.backdrop, { paddingTop: insets.top + 12, paddingBottom: insets.bottom + 16 }]}>
        <Text style={styles.close}>Close ✕</Text>
        <Image accessibilityLabel={`Photo of ${title}`} source={{ uri: photo.large_url || photo.url }} style={styles.image} resizeMode="contain" />
        <View style={styles.caption}>
          <Text style={styles.title}>{title}</Text>
          <Text style={styles.credit}>
            Photo: {photo.author ?? "unknown"},{" "}
            <Text style={styles.link} onPress={() => Linking.openURL(photo.license_url ?? photo.source_url).catch(() => {})}>{photo.license}</Text>
            {" · "}
            <Text style={styles.link} onPress={() => Linking.openURL(photo.source_url).catch(() => {})}>Wikimedia Commons</Text>
          </Text>
        </View>
      </Pressable>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: "rgba(20,14,8,0.94)", paddingHorizontal: 16, gap: 14 },
  close: { alignSelf: "flex-end", color: "#FBF7EC", fontSize: 16, fontWeight: "700", paddingVertical: 8, paddingHorizontal: 6 },
  image: { flex: 1, width: "100%" },
  caption: { gap: 4, paddingHorizontal: 4 },
  title: { color: "#FBF7EC", fontSize: 17, fontWeight: "700" },
  credit: { color: "#D9CDB4", fontSize: 12, lineHeight: 17 },
  link: { color: palette.marigold, textDecorationLine: "underline" },
});
