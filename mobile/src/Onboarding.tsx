import React, { useEffect, useRef, useState } from "react";
import {
  ActivityIndicator,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  TextInput,
  View,
} from "react-native";
import * as Location from "expo-location";
import { api, PlantSuggestion, SuggestionResult } from "./api";
import PlotMap from "./PlotMap";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import { serif } from "./theme";
import AppleButton from "./AppleButton";
import { openLink, PRIVACY_URL } from "./links";
import PlantPreview from "./PlantPreview";
import { PlantIcon } from "./plantIcons";

export type SpaceDraft = {
  kind: "pot" | "plot";
  indoors: boolean;
  exposure: "sun" | "partial" | "shade";
  drainage: boolean;
  volume: string;
  latitude: string;
  longitude: string;
  timezone: string;
  polygon: number[][];
  name: string;
  species: string;
  plantName: string;
};
export type OnboardingAuth =
  | { type: "google" }
  | { type: "apple" }
  | { type: "password"; name: string; email: string; password: string };

const STEPS = 5;

const validCoords = (lat: string, lon: string) =>
  lat.trim() !== "" && lon.trim() !== "" &&
  Number.isFinite(Number(lat)) && Number.isFinite(Number(lon)) &&
  Math.abs(Number(lat)) <= 90 && Math.abs(Number(lon)) <= 180;

function Primary({ title, onPress, disabled = false, quiet = false }: { title: string; onPress: () => void; disabled?: boolean; quiet?: boolean }) {
  return (
    <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress}
      style={[o.button, quiet && o.quiet, disabled && { opacity: 0.5 }]}>
      <Text style={[o.buttonText, quiet && { color: "#1F3A2A" }]}>{title}</Text>
    </Pressable>
  );
}
function Option({ icon, title, hint, selected, onPress }: { icon: React.ComponentProps<typeof MaterialCommunityIcons>["name"]; title: string; hint: string; selected: boolean; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ selected }} onPress={onPress} style={[o.option, selected && o.optionOn]}>
      <MaterialCommunityIcons name={icon} size={30} color={selected ? "#1F3A2A" : "#7C6D58"} />
      <View style={{ flex: 1 }}>
        <Text style={o.optionTitle}>{title}</Text>
        <Text style={o.muted}>{hint}</Text>
      </View>
      <Text style={{ fontSize: 20, color: selected ? "#1F3A2A" : "#DDD2B8" }}>{selected ? "●" : "○"}</Text>
    </Pressable>
  );
}
function Input({ label, value, onChange, secure = false, placeholder = "", numeric = false }: { label: string; value: string; onChange: (v: string) => void; secure?: boolean; placeholder?: string; numeric?: boolean }) {
  return (
    <View style={{ gap: 6 }}>
      <Text style={o.label}>{label}</Text>
      <TextInput accessibilityLabel={label} style={o.input} value={value} onChangeText={onChange}
        secureTextEntry={secure} placeholder={placeholder} autoCapitalize="none"
        keyboardType={numeric ? "numbers-and-punctuation" : "default"} />
    </View>
  );
}

export default function Onboarding({ busy, error, googleProblem, onSignInInstead, onFinish }: {
  busy: boolean;
  error: string;
  googleProblem: string | null;
  onSignInInstead: () => void;
  onFinish: (draft: SpaceDraft, auth: OnboardingAuth) => Promise<void>;
}) {
  const [step, setStep] = useState(0);
  const [d, setD] = useState<SpaceDraft>({
    kind: "pot", indoors: true, exposure: "partial", drainage: true, volume: "10",
    latitude: "", longitude: "", timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC",
    polygon: [], name: "", species: "", plantName: "",
  });
  const set = (patch: Partial<SpaceDraft>) => setD((prev) => ({ ...prev, ...patch }));
  const [localError, setLocalError] = useState("");
  const [locating, setLocating] = useState(false);
  const [result, setResult] = useState<SuggestionResult | null>(null);
  const [loadingPicks, setLoadingPicks] = useState(false);
  const [pickError, setPickError] = useState("");
  const [name, setName] = useState(""), [email, setEmail] = useState(""), [password, setPassword] = useState("");
  const generation = useRef(0);

  const coordsBlank = d.latitude.trim() === "" && d.longitude.trim() === "";
  // Indoor pots only need a timezone; outdoor spaces and plots need coordinates for climate and the map.
  const coordsOptional = d.indoors && d.kind === "pot";
  const coordsOk = validCoords(d.latitude, d.longitude) || (coordsOptional && coordsBlank);
  const volumeOk = d.kind !== "pot" || (Number.isFinite(Number(d.volume)) && Number(d.volume) >= 0.1);
  const spaceName = d.name.trim() || `${d.indoors ? "Indoor" : "Outdoor"} ${d.kind}`;
  const canRegister = name.trim() !== "" && /.+@.+\..+/.test(email) && password.length >= 10;

  async function locate() {
    setLocating(true);
    setLocalError("");
    try {
      const permission = await Location.requestForegroundPermissionsAsync();
      if (!permission.granted) throw new Error("Location permission was declined. You can enter coordinates instead.");
      const position = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      set({ latitude: String(position.coords.latitude), longitude: String(position.coords.longitude), polygon: [] });
    } catch (e) {
      setLocalError(e instanceof Error ? e.message : "Could not get your location.");
    } finally {
      setLocating(false);
    }
  }

  async function loadPicks() {
    const ticket = ++generation.current;
    setLoadingPicks(true);
    setPickError("");
    setResult(null);
    try {
      const data = await api<SuggestionResult>("/plant-suggestions/preview", {
        kind: d.kind, exposure: d.exposure, indoors: d.indoors, drainage: d.drainage,
        volume_litres: d.kind === "pot" ? Number(d.volume) : null,
        latitude: coordsBlank ? null : Number(d.latitude), longitude: coordsBlank ? null : Number(d.longitude), timezone: d.timezone.trim(),
      });
      if (ticket === generation.current) setResult(data);
    } catch (e) {
      if (ticket === generation.current) setPickError(e instanceof Error ? e.message : "Could not load suggestions.");
    } finally {
      if (ticket === generation.current) setLoadingPicks(false);
    }
  }
  // Suggestions are fetched when the step is entered, so edits made after going back are always reflected.
  useEffect(() => {
    if (step === 4) {
      set({ species: "", plantName: "" });
      loadPicks();
    }
    return () => { generation.current++; };
  }, [step]);

  function next() {
    setLocalError("");
    if (step === 3) {
      if (!coordsOk) return setLocalError(coordsOptional ? "Enter both latitude and longitude, or clear them to skip." : "Enter valid coordinates, or use your location.");
      if (d.kind === "plot" && d.polygon.length < 3) return setLocalError("Tap at least three points on the map to outline your plot.");
    }
    setStep(step + 1);
  }
  const back = () => {
    setLocalError("");
    setStep(Math.max(0, step - 1));
  };
  const shownError = localError || error;
  const picks = (result?.suggestions || []).slice(0, 6);
  const choose = (item: PlantSuggestion) =>
    set(d.species === item.species ? { species: "", plantName: "" } : { species: item.species, plantName: item.label });
  const finalDraft = { ...d, name: spaceName };

  return (
    <ScrollView contentContainerStyle={o.page} keyboardShouldPersistTaps="handled">
      <Text style={o.brand}>Ekin</Text>
      {step > 0 && (
        <View style={{ gap: 8 }}>
          <View style={o.bar}><View style={[o.barFill, { width: `${(step / STEPS) * 100}%` }]} /></View>
          <View style={o.rowBetween}>
            <Pressable accessibilityRole="button" onPress={back} disabled={busy}><Text style={o.muted}>← Back</Text></Pressable>
            <Text style={o.muted}>Step {step} of {STEPS}</Text>
          </View>
        </View>
      )}
      {!!shownError && <Text accessibilityRole="alert" style={o.error}>{shownError}</Text>}

      {step === 0 && (
        <View style={o.stack}>
          <View style={o.hero}>
            <MaterialCommunityIcons name="sprout" size={64} color="#E9A23B" />
            <Text style={[o.title, { color: "#FBF7EC", fontSize: 40, lineHeight: 46 }]}>A little care.{"\n"}A lot of growth.</Text>
            <Text style={[o.body, { color: "#C9D6C4" }]}>Tell us where you’d like to grow and we’ll show what suits your space and season — before you create an account.</Text>
          </View>
          <Primary title="Get started" onPress={() => setStep(1)} />
          <Primary quiet title="I already have an account" onPress={onSignInInstead} />
          <Text style={o.small}>Takes about a minute. Nothing is saved until the last step.</Text>
        </View>
      )}

      {step === 1 && (
        <View style={o.stack}>
          <Text style={o.title}>Where will you grow?</Text>
          <Option icon="home-outline" title="Indoors" hint="Windowsill, shelf or sheltered spot" selected={d.indoors} onPress={() => set({ indoors: true })} />
          <Option icon="white-balance-sunny" title="Outdoors" hint="Balcony, terrace or garden" selected={!d.indoors} onPress={() => set({ indoors: false })} />
          <Text style={o.heading}>In what?</Text>
          <Option icon="pot-outline" title="A pot or container" hint="Planter, window box, grow bag" selected={d.kind === "pot"} onPress={() => set({ kind: "pot", polygon: [] })} />
          <Option icon="grass" title="A plot or bed" hint="You’ll outline it on a map" selected={d.kind === "plot"} onPress={() => set({ kind: "plot", polygon: [] })} />
          <Primary title="Continue" onPress={next} />
        </View>
      )}

      {step === 2 && (
        <View style={o.stack}>
          <Text style={o.title}>Light and drainage</Text>
          <Option icon="white-balance-sunny" title="Full sun" hint="6+ hours of direct light" selected={d.exposure === "sun"} onPress={() => set({ exposure: "sun" })} />
          <Option icon="weather-partly-cloudy" title="Partial light" hint="3–6 hours, or bright indirect light" selected={d.exposure === "partial"} onPress={() => set({ exposure: "partial" })} />
          <Option icon="weather-cloudy" title="Shade" hint="Little direct light" selected={d.exposure === "shade"} onPress={() => set({ exposure: "shade" })} />
          <View style={o.rowBetween}>
            <Text style={o.body}>Water drains freely</Text>
            <Switch accessibilityLabel="Water drains freely" value={d.drainage} onValueChange={(v) => set({ drainage: v })} />
          </View>
          {d.kind === "pot" && <Input label="Pot volume (litres)" value={d.volume} onChange={(v) => set({ volume: v })} numeric />}
          <Primary title="Continue" disabled={!volumeOk} onPress={next} />
        </View>
      )}

      {step === 3 && (
        <View style={o.stack}>
          <Text style={o.title}>Where in the world?</Text>
          <Text style={o.body}>
            {d.indoors
              ? "Optional for indoor pots. Ekin only needs your timezone, so you can skip coordinates entirely."
              : "Used to check your local climate and forecast. Coordinates are sent to Open-Meteo to look up weather, and saved with your space only if you create an account."}
          </Text>
          <Primary title={locating ? "Finding you…" : "Use my current location"} disabled={locating} onPress={locate} />
          <Text style={o.small}>Optional — you can enter coordinates yourself instead.</Text>
          <Input label="Latitude" value={d.latitude} onChange={(v) => set({ latitude: v, polygon: [] })} numeric />
          <Input label="Longitude" value={d.longitude} onChange={(v) => set({ longitude: v, polygon: [] })} numeric />
          <Input label="Timezone (IANA name)" value={d.timezone} onChange={(v) => set({ timezone: v })} />
          {d.kind === "plot" && coordsOk && (
            <View style={{ gap: 8 }}>
              <Text style={o.label}>Tap the corners of your growing area ({d.polygon.length}/100)</Text>
              <PlotMap latitude={Number(d.latitude)} longitude={Number(d.longitude)} onChange={(points) => set({ polygon: points })} />
              <Text style={o.small}>The outline is approximate. Use Clear outline on the map to start again.</Text>
            </View>
          )}
          <Primary title={coordsOptional && coordsBlank ? "Skip location and continue" : "See what I can grow"} disabled={!coordsOk || !d.timezone.trim()} onPress={next} />
        </View>
      )}

      {step === 4 && (
        <View style={o.stack}>
          <Text style={o.title}>What you can grow</Text>
          <Text style={o.body}>Matched to your light, container and today’s date. Pick one to start with, or skip.</Text>
          {loadingPicks && (
            <View style={o.stack}>
              <ActivityIndicator color="#1F3A2A" />
              <Text style={o.muted}>Checking growing conditions…</Text>
            </View>
          )}
          {!!pickError && !loadingPicks && (
            <View style={o.stack}>
              <Text accessibilityRole="alert" style={o.error}>{pickError}</Text>
              <Primary quiet title="Try again" onPress={loadPicks} />
            </View>
          )}
          {result && (
            <>
              {result.climate.status === "unavailable" && <Text style={o.notice}>{result.climate.note}</Text>}
              {picks.map((item) => (
                <Pressable key={item.species} accessibilityRole="button" accessibilityState={{ selected: d.species === item.species }}
                  onPress={() => choose(item)} style={[o.option, d.species === item.species && o.optionOn, { alignItems: "flex-start" }]}>
                  <PlantIcon species={item.species} size={40} />
                  <View style={{ flex: 1, gap: 3 }}>
                    <Text style={o.optionTitle}>{item.label}</Text>
                    <Text style={o.muted}>{item.difficulty} · {item.suitability === "good_fit" ? "good fit" : "conditional fit"} · harvest in about {item.harvest_days.join("–")} days</Text>
                    <PlantPreview target={{ species: item.species }} />
                    <Text style={o.small}>{item.planting_method}</Text>
                    {!!item.warnings[0] && <Text style={[o.small, { color: "#B5651D" }]}>{item.warnings[0]}</Text>}
                  </View>
                  <Text style={{ fontSize: 20, color: d.species === item.species ? "#1F3A2A" : "#DDD2B8" }}>{d.species === item.species ? "●" : "○"}</Text>
                </Pressable>
              ))}
              {!picks.length && <Text style={o.body}>{result.warnings[result.warnings.length - 1]}</Text>}
              <Text style={o.small}>Harvest times vary with variety and conditions. Suggestions are screening guidance, not guarantees.</Text>
            </>
          )}
          <Primary title={d.species ? `Continue with ${d.plantName}` : "Skip — just save my space"} disabled={loadingPicks} onPress={next} />
        </View>
      )}

      {step === 5 && (
        <View style={o.stack}>
          <Text style={o.title}>Save your garden</Text>
          <View style={o.card}>
            <Text style={o.optionTitle}>{spaceName}</Text>
            <Text style={o.muted}>{d.indoors ? "Indoors" : "Outdoors"} · {d.kind} · {d.exposure} light{d.kind === "pot" ? ` · ${d.volume} L` : ""}</Text>
            <Text style={o.muted}>
              {d.species ? `First plant: ${d.plantName}, with a first care check scheduled.` : "No plant yet — you can add one anytime."}
            </Text>
          </View>
          <Input label="Space name" value={d.name} onChange={(v) => set({ name: v })} placeholder={spaceName} />
          <Text style={o.body}>Create a free account so your garden and reminders are kept safe.</Text>
          <Text style={o.small}>
            By continuing you agree to how Ekin handles your information, described in the{" "}
            <Text style={{ textDecorationLine: "underline", color: "#1F3A2A" }} accessibilityRole="link" onPress={() => openLink(PRIVACY_URL)}>privacy policy</Text>.
          </Text>
          <AppleButton disabled={busy} onPress={() => onFinish(finalDraft, { type: "apple" })} />
          <Primary quiet title="Continue with Google" disabled={busy || !!googleProblem} onPress={() => onFinish(finalDraft, { type: "google" })} />
          {!!googleProblem && <Text style={o.small}>{googleProblem}</Text>}
          <Input label="Your name" value={name} onChange={setName} />
          <Input label="Email" value={email} onChange={setEmail} />
          <Input label="Password" value={password} onChange={setPassword} secure placeholder="At least 10 characters" />
          <Primary title={busy ? "Saving…" : "Create account & save"} disabled={busy || !canRegister}
            onPress={() => onFinish(finalDraft, { type: "password", name: name.trim(), email: email.trim(), password })} />
          <Text style={o.small}>Your answers stay on this device until you save.</Text>
        </View>
      )}
    </ScrollView>
  );
}

const o = StyleSheet.create({
  page: { padding: 22, paddingBottom: 48, gap: 18, maxWidth: 560, width: "100%", alignSelf: "center" },
  stack: { gap: 14 },
  brand: { fontSize: 26, fontFamily: serif, fontStyle: "italic", fontWeight: "700", letterSpacing: -0.4, color: "#1F3A2A" },
  hero: { backgroundColor: "#1F3A2A", borderRadius: 26, padding: 26, gap: 16 },
  title: { fontSize: 32, fontFamily: serif, fontWeight: "600", letterSpacing: -1, color: "#261D14", lineHeight: 39 },
  heading: { fontSize: 20, fontFamily: serif, fontWeight: "600", color: "#261D14", marginTop: 6 },
  body: { fontSize: 16, lineHeight: 24, color: "#4E4234" },
  muted: { fontSize: 13, lineHeight: 19, color: "#7C6D58" },
  small: { fontSize: 12, lineHeight: 18, color: "#7C6D58" },
  label: { fontSize: 12, fontWeight: "700", letterSpacing: 0.6, textTransform: "uppercase", color: "#4E4234" },
  input: { borderWidth: 1.5, borderColor: "#DDD2B8", borderRadius: 18, padding: 15, fontSize: 16, backgroundColor: "#FFFCF4", color: "#261D14" },
  button: { backgroundColor: "#1F3A2A", paddingHorizontal: 22, paddingVertical: 16, borderRadius: 999, alignItems: "center" },
  quiet: { backgroundColor: "transparent", borderWidth: 1.5, borderColor: "#DDD2B8" },
  buttonText: { color: "#fff", fontSize: 15, fontWeight: "600" },
  option: { flexDirection: "row", alignItems: "center", gap: 14, padding: 16, borderRadius: 22, borderWidth: 1.5, borderColor: "#DDD2B8", backgroundColor: "#FFFCF4" },
  optionOn: { borderColor: "#1F3A2A", backgroundColor: "#EBE2CC" },
  optionTitle: { fontSize: 17, fontFamily: serif, fontWeight: "600", color: "#261D14" },
  bar: { height: 6, borderRadius: 3, backgroundColor: "#EBE2CC", overflow: "hidden" },
  barFill: { height: 6, backgroundColor: "#E9A23B" },
  rowBetween: { flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12 },
  card: { padding: 16, borderRadius: 22, borderWidth: 1.5, borderColor: "#DDD2B8", backgroundColor: "#FFFCF4", gap: 6 },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 14, borderRadius: 12, lineHeight: 22 },
  notice: { backgroundColor: "#EBE2CC", color: "#1F3A2A", padding: 14, borderRadius: 12, lineHeight: 22 },
});
