import React, { useMemo } from "react";
import { Platform, View } from "react-native";
import { WebView } from "react-native-webview";
import { leafletCss, leafletJavaScript } from "./leafletAssets";
type Props = {
  latitude: number;
  longitude: number;
  onChange: (points: number[][]) => void;
};
export default function PlotMap({ latitude, longitude, onChange }: Props) {
  const html = useMemo(
    () => `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>${leafletCss}</style><style>html,body,#map{height:100%;margin:0}button{position:absolute;top:10px;right:10px;z-index:1000;padding:10px;background:white;border:0;border-radius:10px}#tile-error{display:none;position:absolute;bottom:28px;left:8px;right:8px;z-index:1000;padding:8px;background:#fff5d7;font:12px sans-serif}</style></head><body><div id="map"></div><button onclick="clearPlot()">Clear outline</button><div id="tile-error">Map imagery is unavailable. Check your connection before outlining your plot.</div><script>${leafletJavaScript}</script><script>
  const map=L.map('map').setView([${latitude},${longitude}],18);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'}).on('tileerror',()=>{document.getElementById('tile-error').style.display='block'}).addTo(map);
  let points=[],shape=L.polygon([],{color:'#416a45'}).addTo(map);
  function send(){const message=JSON.stringify({type:'plot',points});if(window.ReactNativeWebView)window.ReactNativeWebView.postMessage(message);else window.parent.postMessage(message,'*')}
  function clearPlot(){points=[];shape.setLatLngs(points);send()}
  map.on('click',e=>{if(points.length>=100)return;points.push([e.latlng.lat,e.latlng.lng]);shape.setLatLngs(points);send()});
  </script></body></html>`,
    [latitude, longitude],
  );
  const accept = (raw: string) => {
    try {
      const data = JSON.parse(raw);
      if (
        data.type === "plot" &&
        Array.isArray(data.points) &&
        data.points.length <= 100 &&
        data.points.every(
          (p: unknown) =>
            Array.isArray(p) && p.length === 2 && p.every(Number.isFinite),
        )
      )
        onChange(data.points);
    } catch {}
  };
  if (Platform.OS === "web") return <WebMap html={html} accept={accept} />;
  return (
    <View style={{ height: 300, borderRadius: 16, overflow: "hidden" }}>
      <WebView
        originWhitelist={["about:blank"]}
        source={{ html }}
        onMessage={(e) => accept(e.nativeEvent.data)}
      />
    </View>
  );
}
function WebMap({
  html,
  accept,
}: {
  html: string;
  accept: (raw: string) => void;
}) {
  const ref = React.useRef<HTMLIFrameElement>(null);
  React.useEffect(() => {
    const listener = (event: MessageEvent) => {
      if (
        event.source === ref.current?.contentWindow &&
        typeof event.data === "string"
      )
        accept(event.data);
    };
    window.addEventListener("message", listener);
    return () => window.removeEventListener("message", listener);
  }, [accept]);
  return (
    <iframe
      ref={ref}
      title="Draw your growing area"
      srcDoc={html}
      sandbox="allow-scripts"
      style={{ width: "100%", height: 300, border: 0, borderRadius: 16 }}
    />
  );
}
