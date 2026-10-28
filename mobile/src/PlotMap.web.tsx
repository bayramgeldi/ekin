import React, { useEffect, useRef, useState } from "react";
import { Pressable, Text, View } from "react-native";
import { importLibrary, setOptions } from "@googlemaps/js-api-loader";
import { PlotMapProps, validPoint } from "./PlotMap.types";

let libraries: Promise<google.maps.MapsLibrary> | null = null;
function mapsLibrary(key: string) {
  if (!libraries) {
    setOptions({ key, v: "quarterly", authReferrerPolicy: "origin" });
    libraries = importLibrary("maps").catch((error) => { libraries = null; throw error; });
  }
  return libraries;
}
export default function PlotMap({ latitude, longitude, onChange }: PlotMapProps) {
  const host = useRef<HTMLDivElement>(null);
  const change = useRef(onChange); change.current = onChange;
  const clear = useRef<() => void>(() => {});
  const [error, setError] = useState("");
  const [count, setCount] = useState(0);
  const key = process.env.EXPO_PUBLIC_GOOGLE_MAPS_WEB_KEY;
  useEffect(() => {
    let disposed = false;
    let map: google.maps.Map | undefined;
    let polygon: google.maps.Polygon | undefined;
    let line: google.maps.Polyline | undefined;
    let listener: google.maps.MapsEventListener | undefined;
    let points: number[][] = [];
    const dots: google.maps.Circle[] = [];
    setError(""); setCount(0); change.current([]);
    if (!key) return;
    const authWindow = window as Window & { gm_authFailure?: () => void };
    const previous = authWindow.gm_authFailure;
    const authFailure = () => { if (!disposed) setError("Google Maps could not authenticate. Check the Maps key and authorized website settings."); };
    authWindow.gm_authFailure = authFailure;
    mapsLibrary(key).then(({ Map, Polygon, Polyline, Circle }) => {
      if (disposed || !host.current) return;
      map = new Map(host.current, { center: { lat: latitude, lng: longitude }, zoom: 18, mapTypeId: "hybrid", streetViewControl: false, fullscreenControl: false, mapTypeControl: false });
      polygon = new Polygon({ map, strokeColor: "#3F6B35", fillColor: "#3F6B35", fillOpacity: .25, clickable: false });
      line = new Polyline({ map, strokeColor: "#3F6B35", clickable: false });
      clear.current = () => {
        points = []; dots.forEach((dot) => dot.setMap(null)); dots.length = 0;
        polygon?.setPath([]); line?.setPath([]); setCount(0); change.current([]);
      };
      listener = map.addListener("click", (event: google.maps.MapMouseEvent) => {
        if (!event.latLng || points.length >= 100) return;
        const lat = event.latLng.lat(), lng = event.latLng.lng();
        if (!validPoint(lat, lng)) return;
        points = [...points, [lat, lng]];
        const path = points.map(([lat, lng]) => ({ lat, lng }));
        polygon?.setPath(points.length >= 3 ? path : []); line?.setPath(path);
        dots.push(new Circle({ map, center: { lat, lng }, radius: .6, strokeColor: "#fff", fillColor: "#3F6B35", fillOpacity: 1, clickable: false }));
        setCount(points.length); change.current(points.map((p) => [...p]));
      });
    }).catch(() => { if (!disposed) setError("Google Maps is unavailable. Check your connection and Maps configuration."); });
    return () => {
      disposed = true; listener?.remove(); polygon?.setMap(null); line?.setMap(null); dots.forEach((dot) => dot.setMap(null));
      clear.current = () => {};
      if (authWindow.gm_authFailure === authFailure) authWindow.gm_authFailure = previous;
    };
  }, [key, latitude, longitude]);
  if (!key) return <Text>Google Maps needs a configured web Maps key before you can draw a plot.</Text>;
  return <View style={{ gap: 8 }}>
    <div ref={host} role="application" aria-label="Google map: tap the corners of your growing area" style={{ width: "100%", height: 300, borderRadius: 16, overflow: "hidden" }} />
    {!!error && <Text accessibilityRole="alert">{error}</Text>}
    <Text>{count}/100 outline points · Google Maps</Text>
    <Pressable accessibilityRole="button" onPress={() => clear.current()} style={{ padding: 12, alignSelf: "flex-start", borderRadius: 10, backgroundColor: "#EBE2CC" }}><Text>Clear outline</Text></Pressable>
  </View>;
}
