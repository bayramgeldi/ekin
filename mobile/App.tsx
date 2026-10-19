import React, { useEffect, useState } from "react";
import {
  ActivityIndicator,
  Alert,
  Platform,
  Pressable,
  ScrollView,
  Share,
  StyleSheet,
  Switch,
  Text,
  TextInput,
  View,
} from "react-native";
import { StatusBar } from "expo-status-bar";
import * as Location from "expo-location";
import * as Notifications from "expo-notifications";
import {
  api,
  Catalogue,
  Garden,
  Plant,
  restoreToken,
  saveToken,
  Space,
  UserEvent,
} from "./src/api";
import { syncReminders } from "./src/notifications";
import PlotMap from "./src/PlotMap";
import { googleIdToken, signOutGoogle } from "./src/googleAuth";
import { googleConfigurationProblem } from "./src/firebaseAuth";
import PlantSuggestions, { dateInZone } from "./src/PlantSuggestions";
import PlantEvents from "./src/PlantEvents";
import Account from "./src/Account";
import PasswordReset from "./src/PasswordReset";
import EventReminders, { localDateKey } from "./src/EventReminders";
import Onboarding,{ OnboardingAuth, SpaceDraft } from "./src/Onboarding";

type Page = "garden" | "care" | "spaces" | "helper" | "suggestions" | "account";
const labels: Record<Page, string> = {
  garden: "My garden",
  care: "Care checklist",
  spaces: "Growing spaces",
  helper: "Plant helper",
  suggestions: "What can I grow?",
  account: "Account",
};
const icons: Record<string, string> = {
  basil: "🌿",
  tomato: "🍅",
  rosemary: "🌱",
  lettuce: "🥬",
  strawberry: "🍓",
  monstera: "🪴",
  aloe: "🌵",
};
// Native alert on phones, window.confirm on the web companion.
function confirmDelete(title: string, message: string, action = "Delete"): Promise<boolean> {
  if (Platform.OS === "web") return Promise.resolve(window.confirm(`${title}

${message}`));
  return new Promise((resolve) =>
    Alert.alert(
      title,
      message,
      [
        { text: "Cancel", style: "cancel", onPress: () => resolve(false) },
        { text: action, style: "destructive", onPress: () => resolve(true) },
      ],
      { cancelable: true, onDismiss: () => resolve(false) },
    ),
  );
}
const REMINDER_HOURS = [7, 8, 9, 10, 12, 18, 20];
const hourLabel = (h: number) => `${String(h).padStart(2, "0")}:00`;
const today = () => new Date().toISOString().slice(0, 10);
function Button({
  title,
  onPress,
  secondary = false,
  disabled = false,
}: {
  title: string;
  onPress: () => void;
  secondary?: boolean;
  disabled?: boolean;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      disabled={disabled}
      onPress={onPress}
      style={[s.button, secondary && s.secondary, disabled && { opacity: 0.5 }]}
    >
      <Text style={[s.buttonText, secondary && { color: "#31523d" }]}>
        {title}
      </Text>
    </Pressable>
  );
}
function Field({
  label,
  value,
  onChange,
  secure = false,
  placeholder = "",
  numeric = false,
}: {
  label: string;
  value: string;
  onChange: (v: string) => void;
  secure?: boolean;
  placeholder?: string;
  numeric?: boolean;
}) {
  return (
    <View style={{ gap: 6, marginBottom: 14 }}>
      <Text style={s.label}>{label}</Text>
      <TextInput
        accessibilityLabel={label}
        style={s.input}
        value={value}
        onChangeText={onChange}
        secureTextEntry={secure}
        placeholder={placeholder}
        autoCapitalize="none"
        keyboardType={numeric ? "numbers-and-punctuation" : "default"}
      />
    </View>
  );
}
function Choices({
  values,
  value,
  onChange,
}: {
  values: string[];
  value: string;
  onChange: (v: string) => void;
}) {
  return (
    <View style={s.wrap}>
      {values.map((v) => (
        <Pressable
          accessibilityRole="button"
          key={v}
          onPress={() => onChange(v)}
          style={[s.chip, value === v && s.chipActive]}
        >
          <Text style={{ color: value === v ? "#fff" : "#31523d" }}>{v}</Text>
        </Pressable>
      ))}
    </View>
  );
}

export default function App() {
  const [garden, setGarden] = useState<Garden | null>(null),
    [catalogue, setCatalogue] = useState<Catalogue>({}),
    [page, setPage] = useState<Page>("garden");
  const [busy, setBusy] = useState(false),
    [loading, setLoading] = useState(true),
    [error, setError] = useState(""),
    [notice, setNotice] = useState(""),
    [form, setForm] = useState<"space" | "plant" | null>(null);
  const [events, setEvents] = useState<UserEvent[]>([]);
  const [resetting, setResetting] = useState(false);
  const [editing, setEditing] = useState<{ type: "plant" | "space"; id: number } | null>(null);
  const [authView, setAuthView] = useState<"onboarding" | "signin">("onboarding"),
    [reminderOffer, setReminderOffer] = useState(""),
    [email, setEmail] = useState(""),
    [password, setPassword] = useState("");
  const [spaceName, setSpaceName] = useState(""),
    [kind, setKind] = useState("pot"),
    [exposure, setExposure] = useState("sun"),
    [indoors, setIndoors] = useState(false),
    [drainage, setDrainage] = useState(true),
    [volume, setVolume] = useState("10");
  const [lat, setLat] = useState(""),
    [lon, setLon] = useState(""),
    [timezone, setTimezone] = useState(
      Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC",
    ),
    [polygon, setPolygon] = useState<number[][]>([]);
  const [plantName, setPlantName] = useState(""),
    [species, setSpecies] = useState("basil"),
    [spaceId, setSpaceId] = useState(""),
    [planted, setPlanted] = useState(today()),
    [notes, setNotes] = useState("");
  const [suggestSpace, setSuggestSpace] = useState("");
  const [plantingContext, setPlantingContext] = useState("");
  const [plantingConfirmed, setPlantingConfirmed] = useState(true);
  function openSuggestions(id = "") { setSuggestSpace(id); setPage("suggestions"); setForm(null); }
  const [selectedPlant, setSelectedPlant] = useState(""),
    [question, setQuestion] = useState(""),
    [answer, setAnswer] = useState(""),
    [answerMode, setAnswerMode] = useState(""),
    [weatherNote, setWeatherNote] = useState("");
  const plants = (garden?.spaces || []).flatMap((space) =>
    space.plants.map((plant) => ({ ...plant, space })),
  );
  const tasks = plants
    .flatMap((plant) =>
      plant.tasks
        .filter((t) => !t.completed_at)
        .map((task) => ({ plant, task })),
    )
    .sort((a, b) => Date.parse(a.task.due_at) - Date.parse(b.task.due_at));
  const due = tasks.filter((x) => Date.parse(x.task.due_at) <= Date.now());
  // Soil checks are already listed from care tasks, so reminders here cover maintenance and weather.
  const upkeep = events.filter((e) => e.type !== "watering");
  const todayKey = localDateKey();
  const upkeepNow = upkeep.filter((e) => e.overdue || e.date <= todayKey);

  async function load() {
    const [g, c, ev] = await Promise.all([
      api<Garden>("/garden"),
      api<Catalogue>("/catalogue"),
      // Upcoming maintenance and weather events are optional extras; the garden still loads without them.
      api<{ events: UserEvent[] }>("/events").then((r) => r.events).catch(() => [] as UserEvent[]),
    ]);
    setGarden(g);
    setCatalogue(c);
    setEvents(ev);
    try {
      if (
        Platform.OS !== "web" &&
        (await Notifications.getPermissionsAsync()).granted
      )
        setNotice(await syncReminders(g, ev));
    } catch {
      setNotice(
        "Your garden is saved. Phone reminders could not be refreshed; try enabling them again from the care checklist.",
      );
    }
    return g;
  }
  async function run(action: () => Promise<void>) {
    if (busy) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await action();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  }
  // Closing the form always leaves edit mode, however it was closed.
  useEffect(() => {
    if (!form) setEditing(null);
  }, [form]);
  useEffect(() => {
    restoreToken()
      .then(async (token) => {
        if (token) await load();
      })
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, []);
  async function authenticate() {
    await run(async () => {
      const data = await api<{ token: string }>("/login", { email, password });
      await saveToken(data.token);
      await load();
      setPassword("");
    });
  }
  // Onboarding runs before an account exists: create the account, then the space and first plant it described.
  async function finishOnboarding(draft: SpaceDraft, auth: OnboardingAuth) {
    await run(async () => {
      const session =
        auth.type === "google"
          ? await api<{ token: string }>("/auth/firebase", { id_token: await googleIdToken() })
          : await api<{ token: string }>("/register", { name: auth.name, email: auth.email, password: auth.password });
      await saveToken(session.token);
      let planted = "";
      try {
        const space = await api<Space>("/spaces", {
          name: draft.name,
          kind: draft.kind,
          exposure: draft.exposure,
          indoors: draft.indoors,
          drainage: draft.drainage,
          latitude: draft.latitude.trim() ? Number(draft.latitude) : null,
          longitude: draft.longitude.trim() ? Number(draft.longitude) : null,
          timezone: draft.timezone.trim(),
          volume_litres: draft.kind === "pot" ? Number(draft.volume) : null,
          polygon: draft.kind === "plot" ? draft.polygon : null,
        });
        if (draft.species) {
          await api("/plants", { name: draft.plantName, species: draft.species, space_id: space.id, planted_at: today(), notes: "" });
          planted = draft.plantName;
        }
      } catch (e) {
        await load();
        throw new Error(`Your account is ready, but we couldn’t finish setting up your garden (${e instanceof Error ? e.message : "unknown error"}). You can add it below.`);
      }
      await load();
      if (planted && Platform.OS !== "web") setReminderOffer(planted);
    });
  }
  async function authenticateGoogle(link = false) {
    await run(async () => {
      const idToken = await googleIdToken();
      if (link) {
        await api("/auth/firebase/link", { id_token: idToken });
        await load(); setNotice("Google account linked. You can use Google to sign in next time.");
      } else {
        const data = await api<{ token: string }>("/auth/firebase", { id_token: idToken });
        await saveToken(data.token); await load(); setPassword("");
      }
    });
  }
  async function locate() {
    await run(async () => {
      const permission = await Location.requestForegroundPermissionsAsync();
      if (!permission.granted)
        throw new Error(
          "Location permission was declined. Enter coordinates manually.",
        );
      const position = await Location.getCurrentPositionAsync({
        accuracy: Location.Accuracy.Balanced,
      });
      setLat(String(position.coords.latitude));
      setLon(String(position.coords.longitude));
      setPolygon([]);
    });
  }
  const validCoords =
    lat.trim() !== "" &&
    lon.trim() !== "" &&
    Number.isFinite(Number(lat)) &&
    Number.isFinite(Number(lon)) &&
    Math.abs(Number(lat)) <= 90 &&
    Math.abs(Number(lon)) <= 180;
  async function changeReminderHour(hour: number) {
    await run(async () => {
      await api("/me", { reminder_hour: hour }, "PATCH");
      await load();
      setNotice(`Reminders will arrive at ${hourLabel(hour)}.`);
    });
  }
  // Marking an event done or snoozing it changes the schedule, so reload events and refresh phone reminders.
  async function markEventDone(event: UserEvent) {
    await run(async () => {
      await api(`/plants/${event.plant_id}/events/${event.id}/done`, { date: event.key_date });
      await load();
    });
  }
  async function snoozeEvent(event: UserEvent) {
    await run(async () => {
      await api(`/plants/${event.plant_id}/events/${event.id}/snooze`, { date: event.key_date, days: 1 });
      await load();
    });
  }
  // Indoor pots only need a timezone; outdoor spaces and plots need coordinates for weather and the map.
  const coordsRequired = !indoors || kind === "plot";
  const coordsBlank = lat.trim() === "" && lon.trim() === "";
  async function createSpace() {
    await run(async () => {
      if (!(coordsBlank && !coordsRequired) && !validCoords)
        throw new Error(
          "Enter valid latitude and longitude, or use your location.",
        );
      if (kind === "plot" && polygon.length < 3 && !editing)
        throw new Error(
          "Tap at least three points on the map to outline your plot.",
        );
      const body = {
        name: spaceName,
        kind,
        exposure,
        indoors,
        drainage,
        latitude: coordsBlank ? null : Number(lat),
        longitude: coordsBlank ? null : Number(lon),
        timezone,
        volume_litres: kind === "pot" ? Number(volume) : null,
        // When editing, an untouched map keeps the saved outline.
        ...(kind === "plot" ? (polygon.length >= 3 || !editing ? { polygon } : {}) : { polygon: null }),
      };
      if (editing?.type === "space") await api(`/spaces/${editing.id}`, body, "PATCH");
      else await api("/spaces", body);
      await load();
      setSpaceName("");
      setPolygon([]);
      setForm(null);
    });
  }
  async function createPlant() {
    await run(async () => {
      const body = {
        name: plantName,
        species,
        space_id: Number(spaceId),
        planted_at: planted,
        notes,
      };
      if (editing?.type === "plant") await api(`/plants/${editing.id}`, body, "PATCH");
      else await api("/plants", body);
      await load();
      setPlantName("");
      setNotes("");
      setForm(null);
    });
  }
  function openEditPlant(plant: Plant & { space: Space }) {
    setEditing({ type: "plant", id: plant.id });
    setPlantName(plant.name);
    setSpecies(plant.species);
    setSpaceId(String(plant.space.id));
    setPlanted(plant.planted_at.slice(0, 10));
    setNotes(plant.notes || "");
    setPlantingContext("");
    setPlantingConfirmed(true);
    setForm("plant");
  }
  function openEditSpace(space: Space) {
    setEditing({ type: "space", id: space.id });
    setSpaceName(space.name);
    setKind(space.kind);
    setExposure(space.exposure);
    setIndoors(space.indoors);
    setDrainage(space.drainage);
    setVolume(space.volume_litres != null ? String(space.volume_litres) : "10");
    setLat(space.latitude != null ? String(space.latitude) : "");
    setLon(space.longitude != null ? String(space.longitude) : "");
    setTimezone(space.timezone);
    setPolygon([]);
    setForm("space");
  }
  async function deleteEditing() {
    if (!editing) return;
    const isSpace = editing.type === "space";
    const name = isSpace ? spaceName : plantName;
    const confirmed = await confirmDelete(
      isSpace ? "Delete growing space?" : "Delete plant?",
      isSpace
        ? `“${name}” and every plant and care record in it will be removed. This cannot be undone.`
        : `“${name}” and its care history will be removed. This cannot be undone.`,
    );
    if (!confirmed) return;
    await run(async () => {
      await api(`/${isSpace ? "spaces" : "plants"}/${editing.id}`, undefined, "DELETE");
      await load();
      setForm(null);
    });
  }
  // Ends this device's session. `request` tells the server first (sign out, sign out everywhere, delete account).
  async function leave(request?: () => Promise<unknown>, message = "") {
    await run(async () => {
      if (request) await request();
      await saveToken(null);
      await signOutGoogle().catch(() => {});
      if (Platform.OS !== "web")
        await Notifications.cancelAllScheduledNotificationsAsync();
      setGarden(null);
      setEvents([]);
      setAuthView("signin");
      setReminderOffer("");
      setAnswer("");
      setQuestion("");
      setPage("garden");
      if (message) setNotice(message);
    });
  }
  const signOut = () => leave(() => api("/logout", {}, "POST"));
  async function signOutEverywhere() {
    if (!(await confirmDelete("Sign out everywhere?", "Every device signed in to your account, including this one, will need to sign in again.", "Sign out"))) return;
    await leave(() => api("/logout-everywhere", {}, "POST"));
  }
  async function deleteAccount(credential: { password: string } | { id_token: string }) {
    if (!(await confirmDelete("Delete your account?", "Your account, spaces, plants and care history will be permanently removed. This cannot be undone."))) return;
    await leave(() => api("/account", credential, "DELETE"), "Your account was deleted.");
  }
  async function deleteAccountWithGoogle() {
    let idToken: string;
    try {
      idToken = await googleIdToken();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Google confirmation failed.");
      return;
    }
    await deleteAccount({ id_token: idToken });
  }
  async function exportData() {
    await run(async () => {
      const text = JSON.stringify(await api<unknown>("/account/export"), null, 2);
      if (Platform.OS === "web") {
        const url = URL.createObjectURL(new Blob([text], { type: "application/json" }));
        const link = document.createElement("a");
        link.href = url;
        link.download = "ekin-export.json";
        link.click();
        URL.revokeObjectURL(url);
      } else {
        await Share.share({ title: "Ekin data export", message: text });
      }
      setNotice("Your data export is ready.");
    });
  }
  function openPlant() {
    setPlantingContext("");
    setPlantingConfirmed(true);
    if (!garden?.spaces.length) {
      setForm("space");
      setNotice("Create a growing space before adding your first plant.");
    } else {
      setSpaceId(String(garden.spaces[0].id));
      setForm("plant");
    }
  }
  if (loading)
    return (
      <View style={s.center}>
        <ActivityIndicator color="#31523d" />
        <Text style={s.muted}>Opening your garden…</Text>
      </View>
    );
  if (!garden && authView === "onboarding")
    return (
      <View style={s.root}>
        <StatusBar style="dark" />
        <Onboarding
          busy={busy}
          error={error}
          googleProblem={googleConfigurationProblem()}
          onSignInInstead={() => { setError(""); setAuthView("signin"); }}
          onFinish={finishOnboarding}
        />
      </View>
    );
  if (!garden)
    return (
      <View style={s.root}>
        <StatusBar style="dark" />
        <ScrollView contentContainerStyle={s.auth}>
          <Text style={s.brand}>✳ Ekin</Text>
          <View style={s.authHero}>
            <Text style={{ fontSize: 68 }}>🌱</Text>
            <Text style={s.heroTitle}>
              A little care.{"\n"}A lot of growth.
            </Text>
            <Text style={s.subtitle}>
              Your plants, your space, your local weather. Make growing a daily
              joy.
            </Text>
          </View>
          <View style={s.card}>
            <Text style={s.sectionTitle}>Welcome back</Text>
            {!!notice && <Text style={s.notice}>{notice}</Text>}
            {resetting ? (
              <PasswordReset
                initialEmail={email}
                onCancel={() => setResetting(false)}
                onDone={(message) => { setResetting(false); setPassword(""); setError(""); setNotice(message); }}
              />
            ) : (
            <>
            <Button secondary title="Continue with Google" disabled={busy || !!googleConfigurationProblem()} onPress={() => authenticateGoogle()} />
            {!!googleConfigurationProblem() && <Text style={s.small}>{googleConfigurationProblem()}</Text>}
            <Field label="Email" value={email} onChange={setEmail} />
            <Field
              label="Password"
              value={password}
              onChange={setPassword}
              secure
            />
            {!!error && (
              <Text accessibilityRole="alert" style={s.error}>
                {error}
              </Text>
            )}
            <Button
              disabled={busy}
              title={busy ? "Connecting…" : "Sign in"}
              onPress={authenticate}
            />
            <Button secondary title="Forgot your password?" onPress={() => { setResetting(true); setError(""); setNotice(""); }} />
            <Button
              secondary
              title="New to Ekin? Get started"
              onPress={() => {
                setAuthView("onboarding");
                setError("");
              }}
            />
            </>
            )}
          </View>
          <Text style={s.small}>
            Location is optional. Coordinates can be entered manually. Weather
            comes from Open-Meteo; AI advice uses LM Studio running on your computer.
          </Text>
        </ScrollView>
      </View>
    );
  return (
    <View style={s.root}>
      <StatusBar style="dark" />
      <View style={s.topbar}>
        <Text style={s.brand}>✳ Ekin</Text>
        <Pressable onPress={signOut} disabled={busy}>
          <Text style={s.muted}>Sign out</Text>
        </Pressable>
      </View>
      <View style={s.nav}>
        {(Object.keys(labels) as Page[]).map((key) => (
          <Pressable
            accessibilityRole="tab"
            accessibilityState={{ selected: page === key }}
            key={key}
            onPress={() => {
              setPage(key);
              setForm(null);
            }}
            style={[s.navItem, page === key && s.navActive]}
          >
            <Text
              style={{
                color: page === key ? "#244b34" : "#78816f",
                fontWeight: page === key ? "700" : "400",
              }}
            >
              {labels[key]}
            </Text>
          </Pressable>
        ))}
      </View>
      <ScrollView
        contentContainerStyle={s.content}
        keyboardShouldPersistTaps="handled"
      >
        {!!error && (
          <Text accessibilityRole="alert" style={s.error}>
            {error}
          </Text>
        )}
        {!!notice && <Text style={s.notice}>{notice}</Text>}
        {!!reminderOffer && (
          <View style={s.card}>
            <Text style={s.sectionTitle}>Want a nudge for {reminderOffer}?</Text>
            <Text style={s.muted}>
              Ekin can send a phone reminder when it’s time for each soil check. Reminders are scheduled on this device only.
            </Text>
            <View style={s.wrap}>
              <Button
                title="Turn on reminders"
                disabled={busy}
                onPress={() =>
                  run(async () => {
                    setReminderOffer("");
                    if (garden) setNotice(await syncReminders(garden, events));
                  })
                }
              />
              <Button secondary title="Not now" onPress={() => setReminderOffer("")} />
            </View>
          </View>
        )}
        {busy && <ActivityIndicator color="#31523d" />}
        {form ? (
          <View style={s.card}>
            <View style={s.row}>
              <Text style={s.sectionTitle}>
                {form === "space"
                  ? editing ? "Edit growing space" : "A place to grow"
                  : editing ? "Edit plant" : "Meet your new plant"}
              </Text>
              <Button secondary title="Close" onPress={() => setForm(null)} />
            </View>
            {form === "space" ? (
              <>
                <Field
                  label="Space name"
                  placeholder="Kitchen windowsill, terrace pot…"
                  value={spaceName}
                  onChange={setSpaceName}
                />
                <Text style={s.label}>Growing type</Text>
                <Choices
                  values={["pot", "plot"]}
                  value={kind}
                  onChange={(v) => {
                    setKind(v);
                    setPolygon([]);
                  }}
                />
                <Text style={s.label}>Light exposure</Text>
                <Choices
                  values={["sun", "partial", "shade"]}
                  value={exposure}
                  onChange={setExposure}
                />
                <View style={s.row}>
                  <Text>Indoors or sheltered from outdoor weather</Text>
                  <Switch value={indoors} onValueChange={setIndoors} />
                </View>
                <View style={s.row}>
                  <Text>Has good drainage</Text>
                  <Switch value={drainage} onValueChange={setDrainage} />
                </View>
                {kind === "pot" && (
                  <Field
                    label="Pot volume (litres)"
                    value={volume}
                    onChange={setVolume}
                    numeric
                  />
                )}
                <Button
                  secondary
                  disabled={busy}
                  title="Use my current location"
                  onPress={locate}
                />
                <Text style={s.small}>
                  Your coordinates are stored with this space and sent to
                  Open-Meteo for outdoor forecasts. Map tiles load from
                  Google Maps when drawing a plot.
                </Text>
                <Field
                  label="Latitude"
                  value={lat}
                  onChange={(v) => {
                    setLat(v);
                    setPolygon([]);
                  }}
                  numeric
                />
                <Field
                  label="Longitude"
                  value={lon}
                  onChange={(v) => {
                    setLon(v);
                    setPolygon([]);
                  }}
                  numeric
                />
                <Field
                  label="Timezone (IANA name)"
                  value={timezone}
                  onChange={setTimezone}
                />
                {kind === "plot" && validCoords && (
                  <>
                    <Text style={s.label}>
                      Tap the corners of your growing area ({polygon.length}
                      /100)
                    </Text>
                    <PlotMap
                      latitude={Number(lat)}
                      longitude={Number(lon)}
                      onChange={setPolygon}
                    />
                    <Text style={s.small}>
                      Outline is approximate. Tap Clear outline on the map to
                      start again.
                    </Text>
                  </>
                )}
                <Button
                  disabled={busy || !spaceName.trim()}
                  title={editing ? "Save changes" : "Save growing space"}
                  onPress={createSpace}
                />
                {editing?.type === "space" && (
                  <>
                    <Text style={s.small}>
                      Changing light, size, drainage or location replans this space’s open soil checks. To redraw a plot, tap new corners on the map; leave it untouched to keep the saved outline.
                    </Text>
                    <Button secondary disabled={busy} title="Delete this space" onPress={deleteEditing} />
                  </>
                )}
              </>
            ) : (
              <>
                <Field
                  label="Plant nickname"
                  placeholder="My balcony basil"
                  value={plantName}
                  onChange={setPlantName}
                />
                <Text style={s.label}>Plant type</Text>
                <Choices
                  values={Object.keys(catalogue)}
                  value={species}
                  onChange={setSpecies}
                />
                <Text style={s.label}>Growing space</Text>
                <View style={s.wrap}>
                  {garden.spaces.map((space) => (
                    <Button
                      key={space.id}
                      secondary={spaceId !== String(space.id)}
                      title={space.name}
                      onPress={() => setSpaceId(String(space.id))}
                    />
                  ))}
                </View>
                <Field
                  label="Planted on (YYYY-MM-DD)"
                  value={planted}
                  onChange={(value) => { setPlanted(value); if (plantingContext) setPlantingConfirmed(false); }}
                />
                <Field
                  label="Notes"
                  placeholder="Recent repotting, soil mix, symptoms…"
                  value={notes}
                  onChange={setNotes}
                />
                {!!plantingContext && <View><Text style={s.notice}>{plantingContext}</Text><View style={s.row}><Text>I planted this on the date shown above</Text><Switch accessibilityLabel="Confirm actual planting date" value={plantingConfirmed} onValueChange={setPlantingConfirmed} /></View></View>}
                <Text style={s.small}>{catalogue[species]?.tip}</Text>
                <Button
                  disabled={busy || !plantName.trim() || !plantingConfirmed}
                  title={editing ? "Save changes" : "Add plant & plan care"}
                  onPress={createPlant}
                />
                {editing?.type === "plant" && (
                  <>
                    <Text style={s.small}>
                      Changing the plant type or growing space replans its next soil check.
                    </Text>
                    <Button secondary disabled={busy} title="Delete this plant" onPress={deleteEditing} />
                  </>
                )}
              </>
            )}
          </View>
        ) : (
          <>
            {page === "garden" && (
              <>
                <View style={s.hero}>
                  <Text style={s.eyebrow}>YOUR EVERYDAY GROWING COMPANION</Text>
                  <Text style={s.heroTitle}>
                    Hello, {garden.user.name.split(" ")[0]}.{"\n"}Let’s grow
                    something good.
                  </Text>
                  <Text style={s.subtitle}>
                    {plants.length
                      ? `${plants.length} plants putting down roots. ${due.length ? `${due.length} checks need your attention.` : "A little observation goes a long way."}`
                      : "From your first windowsill pot to a thriving kitchen garden."}
                  </Text>
                  <View style={s.wrap}>
                    {!garden.user.google_linked && <Button secondary title="Link Google account" disabled={busy || !!googleConfigurationProblem()} onPress={() => authenticateGoogle(true)} />}
                    <Button title="+ Add a plant" onPress={openPlant} />
                    <Button secondary title="What can I grow?" onPress={() => openSuggestions()} />
                    <Button
                      secondary
                      title="+ Add a growing space"
                      onPress={() => setForm("space")}
                    />
                  </View>
                </View>
                {!!upkeepNow.length && (
                  <View style={s.card}>
                    <Text style={s.sectionTitle}>Today’s reminders</Text>
                    <EventReminders events={upkeepNow} disabled={busy} onDone={markEventDone} onSnooze={snoozeEvent} />
                  </View>
                )}
                <View style={s.stats}>
                  {[
                    [plants.length, "plants growing"],
                    [garden.spaces.length, "growing spaces"],
                    [due.length, "checks due"],
                  ].map(([value, label]) => (
                    <View key={label} style={s.stat}>
                      <Text style={s.statValue}>{value}</Text>
                      <Text style={s.muted}>{label}</Text>
                    </View>
                  ))}
                </View>
                <View style={s.row}>
                  <Text style={s.sectionTitle}>Your little green world</Text>
                  <Button
                    secondary
                    title="Refresh"
                    disabled={busy}
                    onPress={() =>
                      run(async () => {
                        await load();
                      })
                    }
                  />
                </View>
                {!plants.length ? (
                  <View style={s.empty}>
                    <Text style={{ fontSize: 48 }}>🪴</Text>
                    <Text style={s.sectionTitle}>
                      Every garden starts with one plant.
                    </Text>
                    <Text style={s.muted}>
                      Add a pot or draw a plot, then choose what you’re growing.
                    </Text>
                    <Button title="Plant the first seed" onPress={openPlant} />
                  </View>
                ) : (
                  <View style={s.grid}>
                    {plants.map((plant) => (
                      <View style={s.plantCard} key={plant.id}>
                        <View style={s.plantArt}>
                          <Text style={{ fontSize: 64 }}>
                            {icons[plant.species] || "🌱"}
                          </Text>
                        </View>
                        <Text style={s.sectionTitle}>{plant.name}</Text>
                        <Text style={s.muted}>
                          {catalogue[plant.species]?.label} · {plant.space.name}
                        </Text>
                        <Text style={s.small}>
                          {plant.space.indoors ? "Indoor" : "Outdoor"} ·{" "}
                          {plant.space.exposure} · {plant.space.kind}
                        </Text>
                        <Button
                          secondary
                          title="Care & advice ↗"
                          onPress={() => {
                            setSelectedPlant(String(plant.id));
                            setAnswer("");
                            setPage("helper");
                          }}
                        />
                        <Button secondary title="Edit or delete" onPress={() => openEditPlant(plant)} />
                        <PlantEvents plantId={plant.id} />
                      </View>
                    ))}
                  </View>
                )}
              </>
            )}
            {page === "care" && (
              <>
                <Text style={s.heroTitle}>A moment of care.</Text>
                <Text style={s.subtitle}>
                  Check your plant before reaching for the watering can. These
                  are observation reminders.
                </Text>
                <Button
                  secondary
                  disabled={busy}
                  title="Enable / refresh phone reminders"
                  onPress={() =>
                    run(async () => {
                      setNotice(await syncReminders(garden, events));
                    })
                  }
                />
                <Text style={s.label}>Reminder time</Text>
                <Choices
                  values={REMINDER_HOURS.map(hourLabel)}
                  value={hourLabel(garden.user.reminder_hour ?? 9)}
                  onChange={(v) => changeReminderHour(parseInt(v, 10))}
                />
                <Text style={s.small}>
                  Reminders are scheduled on this device. Refresh them after
                  changing care on another device. Up to 60 upcoming checks are
                  scheduled; overdue checks stay in this list.
                </Text>
                {!tasks.length && !upkeep.length && (
                  <Text style={s.empty}>
                    Add a plant to get your first care reminder.
                  </Text>
                )}
                {!!upkeep.length && (
                  <>
                    <Text style={s.sectionTitle}>Maintenance and weather</Text>
                    <Text style={s.small}>
                      Coming up in the next two weeks. Each one is also a phone
                      reminder at {hourLabel(garden.user.reminder_hour ?? 9)} on its day.
                    </Text>
                    <EventReminders events={upkeep} disabled={busy} onDone={markEventDone} onSnooze={snoozeEvent} />
                    <Text style={s.sectionTitle}>Soil checks</Text>
                  </>
                )}
                {tasks.map(({ task, plant }) => (
                  <View style={s.card} key={task.id}>
                    <View style={s.row}>
                      <Text style={s.sectionTitle}>
                        {icons[plant.species]} {plant.name}
                      </Text>
                      <Text
                        style={
                          Date.parse(task.due_at) <= Date.now()
                            ? s.due
                            : s.muted
                        }
                      >
                        {Date.parse(task.due_at) <= Date.now()
                          ? "Due now"
                          : new Date(task.due_at).toLocaleDateString()}
                      </Text>
                    </View>
                    <Text style={s.muted}>
                      {plant.space.name} ·{" "}
                      {new Date(task.due_at).toLocaleString(undefined, {
                        timeZone: plant.space.timezone,
                      })}{" "}
                      ({plant.space.timezone})
                    </Text>
                    <Text style={s.body}>{task.instruction}</Text>
                    <Button
                      disabled={busy}
                      title="Checked — schedule next"
                      onPress={() =>
                        run(async () => {
                          await api(`/tasks/${task.id}/complete`, {});
                          await load();
                        })
                      }
                    />
                  </View>
                ))}
              </>
            )}
            {page === "spaces" && (
              <>
                <Text style={s.heroTitle}>Room to grow.</Text>
                <Text style={s.subtitle}>
                  One windowsill or an entire garden. Give every plant a place.
                </Text>
                <Button
                  title="+ Add a growing space"
                  onPress={() => setForm("space")}
                />
                {garden.spaces.map((space) => (
                  <View key={space.id} style={s.card}>
                    <Text style={s.sectionTitle}>
                      {space.kind === "pot" ? "🪴" : "🌾"} {space.name}
                    </Text>
                    <Text style={s.body}>
                      {space.kind} · {space.exposure} ·{" "}
                      {space.indoors ? "indoors" : "outdoors"}
                      {space.volume_litres ? ` · ${space.volume_litres} L` : ""}
                    </Text>
                    <Text style={s.muted}>
                      {space.latitude != null && space.longitude != null
                        ? `${space.latitude.toFixed(4)}, ${space.longitude.toFixed(4)} · `
                        : ""}
                      {space.timezone}
                    </Text>
                    <Text style={s.small}>
                      {space.plants.length} plants
                      {space.polygon
                        ? ` · ${space.polygon.length} outline points`
                        : ""}{" "}
                      · {space.drainage ? "Good drainage" : "Check drainage"}
                    </Text>
                    <View style={s.wrap}>
                      <Button secondary title="Suggest plants" onPress={() => openSuggestions(String(space.id))} />
                      <Button secondary title="Edit" onPress={() => openEditSpace(space)} />
                    </View>
                  </View>
                ))}
              </>
            )}
            {page === "account" && (
              <Account
                user={garden.user}
                busy={busy}
                googleProblem={googleConfigurationProblem()}
                onLinkGoogle={() => authenticateGoogle(true)}
                onSignOutEverywhere={signOutEverywhere}
                onExport={exportData}
                onDeleteWithPassword={(password) => deleteAccount({ password })}
                onDeleteWithGoogle={deleteAccountWithGoogle}
              />
            )}
            {page === "suggestions" && <PlantSuggestions key={suggestSpace} spaces={garden.spaces} initialSpace={suggestSpace} onCreate={() => setForm("space")} onChoose={(item, space, intendedDate) => {
              setSpaceId(String(space.id)); setSpecies(item.species); setPlantName(item.label);
              setPlanted(dateInZone(space.timezone)); setNotes(""); setPlantingConfirmed(false);
              setPlantingContext(intendedDate > dateInZone(space.timezone) ? "Suggested for " + intendedDate + ". This is a future plan. Confirm the date you actually planted before adding it; care starts when you save." : "Confirm the actual planting date before starting care.");
              setForm("plant");
            }} />}
            {page === "helper" && (
              <>
                <Text style={s.heroTitle}>Grow your know-how.</Text>
                <Text style={s.subtitle}>
                  Advice grounded in your plant, its growing space, and local
                  weather.
                </Text>
                {!plants.length ? (
                  <View style={s.empty}>
                    <Text>Add your first plant to get contextual advice.</Text>
                    <Button title="Add a plant" onPress={openPlant} />
                  </View>
                ) : (
                  <View style={s.card}>
                    <Text style={s.label}>Choose a plant</Text>
                    <View style={s.wrap}>
                      {plants.map((p) => (
                        <Button
                          key={p.id}
                          secondary={selectedPlant !== String(p.id)}
                          title={`${icons[p.species]} ${p.name}`}
                          onPress={() => {
                            setSelectedPlant(String(p.id));
                            setAnswer("");
                          }}
                        />
                      ))}
                    </View>
                    <Field
                      label="What would you like to know?"
                      placeholder="Why are the lower leaves turning yellow?"
                      value={question}
                      onChange={setQuestion}
                    />
                    <Text style={s.small}>
                      Your question, plant notes, space conditions, and forecast
                      are processed by LM Studio on your computer. Keep LM Studio
                      running with a chat model loaded. Exact coordinates and
                      account details are excluded.
                    </Text>
                    <Button
                      title="Ask my plant helper"
                      disabled={busy || !selectedPlant || !question.trim()}
                      onPress={() =>
                        run(async () => {
                          const response = await api<{
                            answer: string;
                            mode: string;
                            care: {
                              weather: { status: string; fetched_at?: string };
                            };
                          }>("/helper", {
                            plant_id: Number(selectedPlant),
                            question,
                          });
                          setAnswer(response.answer);
                          setAnswerMode(response.mode);
                          const weather = response.care.weather;
                          setWeatherNote(
                            weather.status === "live"
                              ? `Open-Meteo forecast · updated ${new Date(weather.fetched_at!).toLocaleString()}`
                              : weather.status === "indoors"
                                ? "Indoor plant · outdoor weather does not affect this plan."
                                : "Weather unavailable · using the plant baseline.",
                          );
                        })
                      }
                    />
                    {!!answer && (
                      <View style={s.advice}>
                        <Text style={s.eyebrow}>
                          {answerMode === "ai"
                            ? "EKIN AI · LOCAL LM STUDIO"
                            : "BASELINE CARE RULES · AI UNAVAILABLE"}
                        </Text>
                        <Text style={s.body}>{answer}</Text>
                        <Text style={s.small}>{weatherNote}</Text>
                      </View>
                    )}
                  </View>
                )}
              </>
            )}
          </>
        )}
        <Text style={s.footer}>
          GROW AT YOUR OWN PACE. WE’LL HELP WITH THE LITTLE THINGS.
        </Text>
      </ScrollView>
    </View>
  );
}

const s = StyleSheet.create({
  root: { flex: 1, backgroundColor: "#f8f8f1" },
  center: {
    flex: 1,
    alignItems: "center",
    justifyContent: "center",
    gap: 18,
    backgroundColor: "#f8f8f1",
  },
  auth: {
    maxWidth: 540,
    width: "100%",
    alignSelf: "center",
    padding: 24,
    paddingTop: 64,
    gap: 24,
  },
  authHero: { gap: 15, alignItems: "flex-start" },
  topbar: {
    paddingHorizontal: 24,
    paddingTop: Platform.OS === "ios" ? 58 : 38,
    paddingBottom: 20,
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
    borderBottomWidth: 1,
    borderBottomColor: "#e4e8dc",
  },
  brand: {
    fontSize: 26,
    fontWeight: "800",
    letterSpacing: -1,
    color: "#31523d",
  },
  nav: {
    flexDirection: "row",
    flexWrap: "wrap",
    justifyContent: "center",
    padding: 8,
    gap: 5,
    backgroundColor: "#fff",
  },
  navItem: { paddingVertical: 13, paddingHorizontal: 15, borderRadius: 12 },
  navActive: { backgroundColor: "#eaf0e2" },
  content: {
    maxWidth: 1100,
    width: "100%",
    alignSelf: "center",
    padding: 22,
    paddingBottom: 48,
    gap: 22,
  },
  hero: { backgroundColor: "#eaf0e2", borderRadius: 24, padding: 28, gap: 20 },
  eyebrow: {
    fontSize: 11,
    fontWeight: "700",
    letterSpacing: 1.5,
    color: "#55734e",
  },
  heroTitle: {
    fontSize: 36,
    fontWeight: "600",
    letterSpacing: -1.2,
    color: "#263e2c",
    lineHeight: 43,
  },
  subtitle: { fontSize: 16, lineHeight: 25, color: "#6b7565", maxWidth: 640 },
  card: {
    padding: 22,
    borderWidth: 1,
    borderColor: "#e0e5d8",
    borderRadius: 20,
    backgroundColor: "#fff",
    gap: 12,
  },
  sectionTitle: { fontSize: 20, fontWeight: "600", color: "#2c4432" },
  body: { fontSize: 15, lineHeight: 24, color: "#41513d" },
  muted: { fontSize: 13, color: "#727d6e", lineHeight: 21 },
  small: { fontSize: 12, lineHeight: 19, color: "#77806f", marginVertical: 6 },
  label: { fontSize: 13, fontWeight: "600", color: "#40513b", marginBottom: 5 },
  input: {
    borderWidth: 1,
    borderColor: "#dbe1d4",
    borderRadius: 12,
    padding: 14,
    fontSize: 16,
    backgroundColor: "#fafbf6",
    color: "#2c4432",
  },
  button: {
    backgroundColor: "#35573d",
    paddingHorizontal: 20,
    paddingVertical: 14,
    borderRadius: 12,
    alignSelf: "flex-start",
    marginVertical: 3,
  },
  secondary: { backgroundColor: "#edf1e7" },
  buttonText: { color: "#fff", fontSize: 13, fontWeight: "600" },
  wrap: { flexDirection: "row", flexWrap: "wrap", gap: 8, marginVertical: 8 },
  chip: { padding: 12, borderRadius: 20, backgroundColor: "#edf1e7" },
  chipActive: { backgroundColor: "#35573d" },
  row: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
    flexWrap: "wrap",
    gap: 12,
    marginVertical: 5,
  },
  stats: { flexDirection: "row", gap: 10 },
  stat: {
    flex: 1,
    borderWidth: 1,
    borderColor: "#e1e6d9",
    backgroundColor: "#fff",
    borderRadius: 18,
    padding: 18,
    gap: 7,
  },
  statValue: { fontSize: 30, color: "#35573d", fontWeight: "500" },
  grid: { flexDirection: "row", gap: 18, flexWrap: "wrap" },
  plantCard: {
    backgroundColor: "#fff",
    padding: 18,
    borderRadius: 20,
    borderWidth: 1,
    borderColor: "#e1e6d9",
    gap: 10,
    flexGrow: 1,
    flexBasis: 260,
    maxWidth: 510,
  },
  plantArt: {
    height: 145,
    borderRadius: 14,
    backgroundColor: "#edf1e6",
    alignItems: "center",
    justifyContent: "center",
    marginBottom: 8,
  },
  empty: {
    padding: 30,
    backgroundColor: "#eef2e7",
    borderRadius: 20,
    gap: 15,
    alignItems: "center",
  },
  advice: {
    backgroundColor: "#edf2e7",
    padding: 20,
    borderRadius: 14,
    gap: 12,
  },
  error: {
    backgroundColor: "#fcebe5",
    color: "#983e30",
    padding: 15,
    borderRadius: 12,
    lineHeight: 22,
  },
  notice: {
    backgroundColor: "#e9f0df",
    color: "#385a35",
    padding: 15,
    borderRadius: 12,
    lineHeight: 22,
  },
  due: { color: "#a15c33", fontWeight: "700" },
  footer: {
    fontSize: 10,
    color: "#89917f",
    textAlign: "center",
    letterSpacing: 1.4,
    marginTop: 22,
    lineHeight: 18,
  },
});
