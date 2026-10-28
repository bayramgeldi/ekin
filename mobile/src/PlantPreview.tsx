import React, { useState } from "react";
import { Image, Linking, Pressable, StyleSheet, Text, View } from "react-native";
import PhotoViewer from "./PhotoViewer";
import { LookupTarget, usePlantLookup } from "./plantLookup";
import { palette, radius, serif } from "./theme";
import { Skeleton, tap } from "./ui";

const open = (url: string) => Linking.openURL(url).catch(() => {});

/**
 * A plant's photo, scientific name and a short summary from open data, sized to sit inside a suggestion card. The photo's author and
 * licence and the Wikipedia credit always stay visible beside it, as their licences require. Renders nothing if the plant is not found
 * (or the details cannot be loaded), so a card is never worse for having it. With `expandable`, "More" shows the whole summary.
 */
export default function PlantPreview({ target, expandable = false }: { target: LookupTarget; expandable?: boolean }) {
  const { data, loading } = usePlantLookup(target);
  const [more, setMore] = useState(false);
  const [zoom, setZoom] = useState(false);
  if (loading) {
    return (
      <View style={styles.row}>
        <Skeleton width={72} height={72} radius={radius.md} />
        <View style={{ flex: 1, gap: 8 }}>
          <Skeleton height={14} width="55%" />
          <Skeleton height={12} />
        </View>
      </View>
    );
  }
  if (!data?.plant) return null;
  const { plant, summary, image } = data;
  return (
    <View style={{ gap: 6 }}>
      <View style={styles.row}>
        {!!image && (
          <Pressable accessibilityRole="imagebutton" accessibilityLabel={`Enlarge photo of ${plant.common_name ?? plant.scientific_name}`} onPress={() => { tap(); setZoom(true); }}>
            <Image source={{ uri: image.url }} style={styles.thumb} resizeMode="cover" />
          </Pressable>
        )}
        <View style={{ flex: 1, gap: 3 }}>
          {/* The name opens the bigger picture too, when there is one. */}
          <Text style={styles.latin} accessibilityRole={image ? "button" : undefined} onPress={image ? () => { tap(); setZoom(true); } : undefined}>{plant.scientific_name}</Text>
          {!!summary && <Text style={styles.summary} numberOfLines={more ? undefined : 3}>{summary.text}</Text>}
          {expandable && !!summary && (
            <Pressable accessibilityRole="button" accessibilityState={{ expanded: more }} onPress={() => { tap(); setMore(!more); }} hitSlop={8}>
              <Text style={styles.more}>{more ? "Less" : "More"}</Text>
            </Pressable>
          )}
        </View>
      </View>
      {!!image && <PhotoViewer photo={image} title={plant.common_name ? `${plant.common_name} · ${plant.scientific_name}` : plant.scientific_name} visible={zoom} onClose={() => setZoom(false)} />}
      <Text style={styles.credit}>
        {!!image && (
          <>
            Photo: {image.author ?? "unknown"},{" "}
            <Text style={styles.creditLink} onPress={() => open(image.license_url ?? image.source_url)}>{image.license}</Text>
            {" · "}
          </>
        )}
        {!!summary && (
          <>
            Text: <Text style={styles.creditLink} onPress={() => open(summary.source_url)}>Wikipedia</Text> ({summary.license}){" · "}
          </>
        )}
        <Text style={styles.creditLink} onPress={() => open(`https://www.gbif.org/species/${plant.gbif_key}`)}>GBIF</Text>
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: "row", gap: 12, alignItems: "flex-start" },
  thumb: { width: 72, height: 72, borderRadius: radius.md, backgroundColor: palette.sunk },
  latin: { fontFamily: serif, fontStyle: "italic", fontSize: 16, color: palette.ink },
  summary: { fontSize: 13, lineHeight: 19, color: palette.ink2 },
  more: { fontSize: 13, fontWeight: "700", color: palette.forest },
  credit: { fontSize: 10.5, lineHeight: 15, color: palette.muted },
  creditLink: { color: palette.forest, textDecorationLine: "underline" },
});
