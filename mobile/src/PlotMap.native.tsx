import React, { useEffect, useState } from "react";
import { Platform, Pressable, Text, View } from "react-native";
import Constants, { ExecutionEnvironment } from "expo-constants";
import MapView, { Marker, Polygon, Polyline, PROVIDER_GOOGLE } from "react-native-maps";
import { PlotMapProps, validPoint } from "./PlotMap.types";

export default function PlotMap({ latitude, longitude, onChange }: PlotMapProps) {
  const [points, setPoints] = useState<number[][]>([]);
  useEffect(() => { setPoints([]); onChange([]); }, [latitude, longitude]);
  const key = Platform.OS === "ios" ? process.env.EXPO_PUBLIC_GOOGLE_MAPS_IOS_KEY : process.env.EXPO_PUBLIC_GOOGLE_MAPS_ANDROID_KEY;
  if (Platform.OS === "ios" && Constants.executionEnvironment === ExecutionEnvironment.StoreClient) return <Text>Google Maps on iPhone requires the Ekin development build.</Text>;
  if (!key) return <Text>Google Maps is not configured in this build. Add the platform Maps key and rebuild Ekin to draw plots.</Text>;
  const coordinates = points.map(([latitude, longitude]) => ({ latitude, longitude }));
  return <View style={{ gap: 8 }}>
    <View style={{ height: 300, borderRadius: 16, overflow: "hidden" }}>
      <MapView key={`${latitude},${longitude}`} provider={PROVIDER_GOOGLE} style={{ flex: 1 }} mapType="hybrid"
        initialRegion={{ latitude, longitude, latitudeDelta: .002, longitudeDelta: .002 }}
        onPress={(event) => {
          const p = event.nativeEvent.coordinate;
          if (points.length >= 100 || !validPoint(p.latitude, p.longitude)) return;
          const next = [...points, [p.latitude, p.longitude]]; setPoints(next); onChange(next);
        }}>
        {coordinates.map((point, i) => <Marker key={i} coordinate={point} title={`Corner ${i + 1}`} />)}
        {coordinates.length >= 2 && <Polyline coordinates={coordinates} strokeColor="#3F6B35" />}
        {coordinates.length >= 3 && <Polygon coordinates={coordinates} strokeColor="#3F6B35" fillColor="rgba(65,106,69,0.25)" />}
      </MapView>
    </View>
    <Text>{points.length}/100 outline points · Google Maps</Text>
    <Pressable accessibilityRole="button" onPress={() => { setPoints([]); onChange([]); }} style={{ padding: 12, alignSelf: "flex-start", backgroundColor: "#EBE2CC", borderRadius: 10 }}><Text>Clear outline</Text></Pressable>
  </View>;
}
