export type PlotMapProps = {
  latitude: number;
  longitude: number;
  onChange: (points: number[][]) => void;
};

export function validPoint(lat: number, lng: number): boolean {
  return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180;
}
