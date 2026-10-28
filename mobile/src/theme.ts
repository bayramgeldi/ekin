import { Platform } from "react-native";

// Ekin's look: a field journal. Warm paper, soil-brown ink, forest green for actions and marigold for what needs you today.
export const palette = {
  paper: "#F4EEE1",
  surface: "#FFFCF4",
  sunk: "#EBE2CC",
  line: "#DDD2B8",
  ink: "#261D14",
  ink2: "#4E4234",
  muted: "#7C6D58",
  faint: "#A39581",
  forest: "#1F3A2A",
  forestLift: "#2E5239",
  leaf: "#5E8C3A",
  marigold: "#E9A23B",
  marigoldSoft: "#F6E3B8",
  clay: "#A8412A",
  claySoft: "#F8E1D6",
};

/** Serif for titles and numbers (system serif on every platform, so no font download), system sans for everything else. */
export const serif = Platform.select({ ios: "Georgia", android: "serif", default: "Georgia, 'Times New Roman', serif" }) as string;

export const radius = { sm: 12, md: 18, lg: 26, pill: 999 };
