import React, { useState } from "react";
import { Image, Linking, Pressable, StyleSheet, Text, View } from "react-native";
import PhotoViewer from "./PhotoViewer";
import { LookupTarget, usePlantLookup } from "./plantLookup";
import { s } from "./styles";
import { palette, radius, serif } from "./theme";
import { Skeleton, tap } from "./ui";

/**
 * "About this plant": a photo, the scientific name and a short summary from open data (GBIF, Wikipedia, Wikimedia Commons), with the
 * photo's author and licence and the sources shown, as their licences require. Shows nothing when the plant is not found.
 */
export default function PlantAbout({ target }: { target: LookupTarget }) {
  const { data, loading, notFound, failed, retry } = usePlantLookup(target);
  const [open, setOpen] = useState(false);
  const [zoom, setZoom] = useState(false);

  if (failed) {
    return (
      <View style={s.card}>
        <Text style={s.label}>About this plant</Text>
        <Text style={s.muted}>Plant details are not available right now.</Text>
        <Pressable accessibilityRole="button" onPress={() => { tap(); retry(); }} hitSlop={8}>
          <Text style={styles.link}>Try again</Text>
        </Pressable>
      </View>
    );
  }
  if (loading) {
    return (
      <View style={s.card}>
        <Skeleton height={160} radius={radius.md} />
        <Skeleton height={14} width="50%" />
        <Skeleton height={12} />
      </View>
    );
  }
  if (notFound || !data?.plant) return null;
  const { plant, summary, image, sources = [] } = data;
  const link = (url: string) => Linking.openURL(url).catch(() => {});

  return (
    <View style={[s.card, { padding: 0, overflow: "hidden" }]}>
      {!!image && (
        <Pressable accessibilityRole="imagebutton" accessibilityLabel={`Enlarge photo of ${plant.common_name ?? plant.scientific_name}`} onPress={() => { tap(); setZoom(true); }}>
          <Image
            source={{ uri: image.url }}
            style={[styles.photo, image.width && image.height ? { aspectRatio: image.width / image.height } : null]}
            resizeMode="cover"
          />
        </Pressable>
      )}
      {!!image && <PhotoViewer photo={image} title={plant.common_name ? `${plant.common_name} · ${plant.scientific_name}` : plant.scientific_name} visible={zoom} onClose={() => setZoom(false)} />}
      <View style={{ padding: 20, gap: 10 }}>
        <Text style={s.label}>About this plant</Text>
        <Text style={styles.latin} accessibilityRole={image ? "button" : undefined} onPress={image ? () => { tap(); setZoom(true); } : undefined}>{plant.scientific_name}</Text>
        <Text style={s.muted}>
          {[plant.common_name, plant.family ? `Family ${plant.family}` : null].filter(Boolean).join(" · ")}
        </Text>
        {!!summary && (
          <>
            <Text style={s.body} numberOfLines={open ? undefined : 5}>{summary.text}</Text>
            <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => { tap(); setOpen(!open); }} hitSlop={8}>
              <Text style={styles.link}>{open ? "Show less" : "Read more"}</Text>
            </Pressable>
          </>
        )}
        <View style={styles.credits}>
          {!!image && (
            <Text style={s.small}>
              Photo: {image.author ?? "Unknown author"},{" "}
              <Text style={styles.creditLink} onPress={() => link(image.license_url ?? image.source_url)}>{image.license}</Text>
              {" · "}
              <Text style={styles.creditLink} onPress={() => link(image.source_url)}>Wikimedia Commons</Text>
            </Text>
          )}
          <Text style={s.small}>
            Sources:{" "}
            {sources.map((source, index) => (
              <Text key={source.name}>
                {index > 0 ? ", " : ""}
                <Text style={styles.creditLink} onPress={() => link(source.url)}>{source.name}</Text> ({source.license})
              </Text>
            ))}
          </Text>
        </View>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  photo: { width: "100%", aspectRatio: 4 / 3, maxHeight: 320, backgroundColor: palette.sunk },
  latin: { fontFamily: serif, fontStyle: "italic", fontSize: 22, color: palette.ink, letterSpacing: -0.3 },
  link: { fontSize: 14, fontWeight: "700", color: palette.forest },
  credits: { marginTop: 4 },
  creditLink: { color: palette.forest, textDecorationLine: "underline" },
});
