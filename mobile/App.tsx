import React, { useEffect, useState } from "react";
import {
  ActivityIndicator,
  Alert,
  Platform,
  Pressable,
  RefreshControl,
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
import { Group, ListRow, RoundButton, ScreenHeader, Sheet, TabBar, TabItem, success, tap } from "./src/ui";
import { SafeAreaProvider, useSafeAreaInsets } from "react-native-safe-area-context";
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
  basil: "🌿", tomato: "🍅", rosemary: "🌱", lettuce: "🥬", strawberry: "🍓", monstera: "🪴", aloe: "🌵",
  radish: "🌱", spinach: "🥬", chard: "🥬", kale: "🥬", peas: "🫛", bush_beans: "🫘", carrot: "🥕",
  beetroot: "🫜", cucumber: "🥒", zucchini: "🥒", pepper: "🫑", eggplant: "🍆", parsley: "🌿",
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
      onPress={() => {
        tap();
        onPress();
      }}
      style={({ pressed }) => [
        s.button,
        secondary && s.secondary,
        disabled && { opacity: 0.5 },
        pressed && { opacity: 0.8 },
      ]}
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
  labels,
  value,
  onChange,
}: {
  values: string[];
  labels?: Record<string, string>;
  value: string;
  onChange: (v: string) => void;
}) {
  return (
    <View style={s.wrap}>
      {values.map((v) => (
        <Pressable
          accessibilityRole="button"
          key={v}
          onPress={() => {
            tap();
            onChange(v);
          }}
          style={[s.chip, value === v && s.chipActive]}
        >
          <Text style={{ color: value === v ? "#fff" : "#31523d", fontSize: 15, fontWeight: "600" }}>
            {labels?.[v] ?? v}
          </Text>
        </Pressable>
      ))}
    </View>
  );
}

function AppScreen() {
  const insets = useSafeAreaInsets();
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
  const [detailPlant, setDetailPlant] = useState<number | null>(null);
  const [refreshing, setRefreshing] = useState(false);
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
  async function refresh() {
    setRefreshing(true);
    setError("");
    try {
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not refresh.");
    } finally {
      setRefreshing(false);
    }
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
      <View style={[s.root, { paddingTop: insets.top }]}>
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
        <ScrollView contentContainerStyle={[s.auth, { paddingTop: insets.top + 24 }]} keyboardShouldPersistTaps="handled">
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
  const formTitle =
    form === "space" ? (editing ? "Edit space" : "New space") : editing ? "Edit plant" : "New plant";
  const formAction =
    form === "space"
      ? { label: editing ? "Save" : "Add", onPress: createSpace, disabled: busy || !spaceName.trim() }
      : { label: editing ? "Save" : "Add", onPress: createPlant, disabled: busy || !plantName.trim() || !plantingConfirmed };
  const detail = plants.find((p) => p.id === detailPlant) || null;
  const speciesLabels = Object.fromEntries(Object.entries(catalogue).map(([key, value]) => [key, value.label]));
  const firstName = garden.user.name.split(" ")[0];
  const hourNow = new Date().getHours();
  const greeting = hourNow < 12 ? "Good morning" : hourNow < 18 ? "Good afternoon" : "Good evening";
  const gardenSummary = plants.length
    ? `${plants.length} ${plants.length === 1 ? "plant" : "plants"} growing${due.length ? ` · ${due.length} ${due.length === 1 ? "check needs" : "checks need"} you` : " · all caught up"}`
    : "Let’s start your garden";
  const nextCheck = (plant: Plant) => {
    const open = plant.tasks
      .filter((t) => !t.completed_at)
      .sort((a, b) => Date.parse(a.due_at) - Date.parse(b.due_at))[0];
    if (!open) return undefined;
    return Date.parse(open.due_at) <= Date.now()
      ? "Check due now"
      : `Next check ${new Date(open.due_at).toLocaleDateString(undefined, { month: "short", day: "numeric" })}`;
  };
  const tabs: TabItem<Page>[] = [
    { key: "garden", label: "Garden", icon: "leaf-outline", iconActive: "leaf" },
    { key: "care", label: "Care", icon: "checkmark-circle-outline", iconActive: "checkmark-circle", badge: due.length + upkeepNow.length },
    { key: "suggestions", label: "Grow", icon: "sparkles-outline", iconActive: "sparkles" },
    { key: "spaces", label: "Spaces", icon: "grid-outline", iconActive: "grid" },
    { key: "account", label: "Account", icon: "person-circle-outline", iconActive: "person-circle" },
  ];
  return (
    <View style={s.root}>
      <StatusBar style="dark" />
      <ScreenHeader
        title={page === "garden" ? `${greeting}, ${firstName}` : labels[page]}
        subtitle={page === "garden" ? gardenSummary : undefined}
        onBack={page === "helper" ? () => setPage("garden") : undefined}
        backLabel="Garden"
        right={
          page === "garden" ? (
            <RoundButton icon="add" label="Add a plant" onPress={openPlant} />
          ) : page === "spaces" ? (
            <RoundButton icon="add" label="Add a growing space" onPress={() => setForm("space")} />
          ) : undefined
        }
      />
      <ScrollView
        style={{ flex: 1 }}
        contentContainerStyle={s.content}
        keyboardShouldPersistTaps="handled"
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} tintColor="#31523d" />}
      >
        {!!error && !form && (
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
        {busy && !refreshing && <ActivityIndicator color="#31523d" />}
        {page === "garden" && (
          <>
            {!!upkeepNow.length && (
              <View style={s.card}>
                <Text style={s.sectionTitle}>Today’s reminders</Text>
                <EventReminders events={upkeepNow} disabled={busy} onDone={markEventDone} onSnooze={snoozeEvent} />
              </View>
            )}
            <View style={s.stats}>
              {[
                [plants.length, "plants"],
                [garden.spaces.length, "spaces"],
                [due.length, "checks due"],
              ].map(([value, label]) => (
                <View key={label} style={s.stat}>
                  <Text style={s.statValue}>{value}</Text>
                  <Text style={s.statLabel}>{label}</Text>
                </View>
              ))}
            </View>
            {!plants.length ? (
              <View style={s.empty}>
                <Text style={{ fontSize: 56 }}>🪴</Text>
                <Text style={s.sectionTitle}>Every garden starts with one plant.</Text>
                <Text style={[s.muted, { textAlign: "center" }]}>
                  Add a pot or draw a plot, then choose what you’re growing.
                </Text>
                <Button title="Plant the first seed" onPress={openPlant} />
                <Button secondary title="What can I grow?" onPress={() => openSuggestions()} />
              </View>
            ) : (
              <>
                <Text style={s.sectionLabel}>Your plants</Text>
                <Group>
                  {plants.map((plant) => (
                    <ListRow
                      key={plant.id}
                      icon={icons[plant.species] || "🌱"}
                      title={plant.name}
                      subtitle={`${catalogue[plant.species]?.label ?? plant.species} · ${plant.space.name}`}
                      meta={nextCheck(plant)}
                      onPress={() => setDetailPlant(plant.id)}
                    />
                  ))}
                </Group>
              </>
            )}
          </>
        )}
        {page === "care" && (
          <>
            <View style={s.card}>
              <Text style={s.sectionTitle}>Phone reminders</Text>
              <Text style={s.label}>Remind me at</Text>
              <Choices
                values={REMINDER_HOURS.map(hourLabel)}
                value={hourLabel(garden.user.reminder_hour ?? 9)}
                onChange={(v) => changeReminderHour(parseInt(v, 10))}
              />
              <Button
                secondary
                disabled={busy}
                title="Enable or refresh reminders"
                onPress={() =>
                  run(async () => {
                    setNotice(await syncReminders(garden, events));
                  })
                }
              />
              <Text style={s.small}>
                Reminders are scheduled on this device. Up to 60 upcoming reminders are scheduled; overdue checks stay in this list.
              </Text>
            </View>
            {!tasks.length && !upkeep.length && (
              <Text style={s.empty}>Add a plant to get your first care reminder.</Text>
            )}
            {!!upkeep.length && (
              <>
                <Text style={s.sectionLabel}>Maintenance and weather</Text>
                <EventReminders events={upkeep} disabled={busy} onDone={markEventDone} onSnooze={snoozeEvent} />
              </>
            )}
            {!!tasks.length && <Text style={s.sectionLabel}>Soil checks</Text>}
            {tasks.map(({ task, plant }) => (
              <View style={s.card} key={task.id}>
                <View style={s.row}>
                  <Text style={s.sectionTitle}>
                    {icons[plant.species] || "🌱"} {plant.name}
                  </Text>
                  <Text style={Date.parse(task.due_at) <= Date.now() ? s.due : s.muted}>
                    {Date.parse(task.due_at) <= Date.now() ? "Due now" : new Date(task.due_at).toLocaleDateString()}
                  </Text>
                </View>
                <Text style={s.muted}>
                  {plant.space.name} · {new Date(task.due_at).toLocaleString(undefined, { timeZone: plant.space.timezone })}
                </Text>
                <Text style={s.body}>{task.instruction}</Text>
                <Button
                  disabled={busy}
                  title="Checked — schedule next"
                  onPress={() =>
                    run(async () => {
                      await api(`/tasks/${task.id}/complete`, {});
                      success();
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
            {!garden.spaces.length && (
              <View style={s.empty}>
                <Text style={{ fontSize: 56 }}>🌿</Text>
                <Text style={s.sectionTitle}>Give your plants a place.</Text>
                <Text style={[s.muted, { textAlign: "center" }]}>One windowsill or an entire garden.</Text>
                <Button title="Add a growing space" onPress={() => setForm("space")} />
              </View>
            )}
            {garden.spaces.map((space) => (
              <View key={space.id} style={s.card}>
                <Text style={s.sectionTitle}>
                  {space.kind === "pot" ? "🪴" : "🌾"} {space.name}
                </Text>
                <Text style={s.body}>
                  {space.kind} · {space.exposure} · {space.indoors ? "indoors" : "outdoors"}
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
                  {space.polygon ? ` · ${space.polygon.length} outline points` : ""} ·{" "}
                  {space.drainage ? "Good drainage" : "Check drainage"}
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
            onSignOut={signOut}
            onSignOutEverywhere={signOutEverywhere}
            onExport={exportData}
            onDeleteWithPassword={(password) => deleteAccount({ password })}
            onDeleteWithGoogle={deleteAccountWithGoogle}
          />
        )}
        {page === "suggestions" && (
          <PlantSuggestions
            key={suggestSpace}
            spaces={garden.spaces}
            initialSpace={suggestSpace}
            onCreate={() => setForm("space")}
            onChoose={(item, space, intendedDate) => {
              setSpaceId(String(space.id)); setSpecies(item.species); setPlantName(item.label);
              setPlanted(dateInZone(space.timezone)); setNotes(""); setPlantingConfirmed(false);
              setPlantingContext(intendedDate > dateInZone(space.timezone) ? "Suggested for " + intendedDate + ". This is a future plan. Confirm the date you actually planted before adding it; care starts when you save." : "Confirm the actual planting date before starting care.");
              setForm("plant");
            }}
          />
        )}
        {page === "helper" && (
          <>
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
                      title={`${icons[p.species] || "🌱"} ${p.name}`}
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
                  Your question, plant notes, space conditions, and forecast are processed by LM Studio on your computer. Keep LM Studio running with a chat model loaded. Exact coordinates and account details are excluded.
                </Text>
                <Button
                  title="Ask my plant helper"
                  disabled={busy || !selectedPlant || !question.trim()}
                  onPress={() =>
                    run(async () => {
                      const response = await api<{
                        answer: string;
                        mode: string;
                        care: { weather: { status: string; fetched_at?: string } };
                      }>("/helper", { plant_id: Number(selectedPlant), question });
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
                      {answerMode === "ai" ? "EKIN AI · LOCAL LM STUDIO" : "BASELINE CARE RULES · AI UNAVAILABLE"}
                    </Text>
                    <Text style={s.body}>{answer}</Text>
                    <Text style={s.small}>{weatherNote}</Text>
                  </View>
                )}
              </View>
            )}
          </>
        )}
      </ScrollView>
      <TabBar
        tabs={tabs}
        active={page === "helper" ? "garden" : page}
        onChange={(key) => {
          setPage(key);
          setForm(null);
          if (key === "suggestions") setSuggestSpace("");
        }}
      />
      <Sheet visible={!!form} title={formTitle} onClose={() => setForm(null)} action={formAction}>
        {!!error && (
          <Text accessibilityRole="alert" style={s.error}>
            {error}
          </Text>
        )}
        {!!notice && <Text style={s.notice}>{notice}</Text>}
        {busy && <ActivityIndicator color="#31523d" />}
        {form === "space" ? (
          <>
            <Field label="Space name" placeholder="Kitchen windowsill, terrace pot…" value={spaceName} onChange={setSpaceName} />
            <Text style={s.label}>Growing type</Text>
            <Choices
              values={["pot", "plot"]}
              labels={{ pot: "Pot or container", plot: "Plot or bed" }}
              value={kind}
              onChange={(v) => {
                setKind(v);
                setPolygon([]);
              }}
            />
            <Text style={s.label}>Light exposure</Text>
            <Choices
              values={["sun", "partial", "shade"]}
              labels={{ sun: "Full sun", partial: "Partial", shade: "Shade" }}
              value={exposure}
              onChange={setExposure}
            />
            <View style={s.switchRow}>
              <Text style={s.switchText}>Indoors or sheltered from outdoor weather</Text>
              <Switch value={indoors} onValueChange={setIndoors} />
            </View>
            <View style={s.switchRow}>
              <Text style={s.switchText}>Has good drainage</Text>
              <Switch value={drainage} onValueChange={setDrainage} />
            </View>
            {kind === "pot" && <Field label="Pot volume (litres)" value={volume} onChange={setVolume} numeric />}
            <Button secondary disabled={busy} title="Use my current location" onPress={locate} />
            <Text style={s.small}>
              Your coordinates are stored with this space and sent to Open-Meteo for outdoor forecasts. Map tiles load from Google Maps when drawing a plot.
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
            <Field label="Timezone (IANA name)" value={timezone} onChange={setTimezone} />
            {kind === "plot" && validCoords && (
              <>
                <Text style={s.label}>Tap the corners of your growing area ({polygon.length}/100)</Text>
                <PlotMap latitude={Number(lat)} longitude={Number(lon)} onChange={setPolygon} />
                <Text style={s.small}>
                  Outline is approximate. Tap Clear outline on the map to start again.
                </Text>
              </>
            )}
            {editing?.type === "space" && (
              <>
                <Text style={s.small}>
                  Changing light, size, drainage or location replans this space’s open soil checks. To redraw a plot, tap new corners on the map; leave it untouched to keep the saved outline.
                </Text>
                <Button secondary disabled={busy} title="Delete this space" onPress={deleteEditing} />
              </>
            )}
          </>
        ) : form === "plant" ? (
          <>
            <Field label="Plant nickname" placeholder="My balcony basil" value={plantName} onChange={setPlantName} />
            <Text style={s.label}>Plant type</Text>
            <Choices values={Object.keys(catalogue)} labels={speciesLabels} value={species} onChange={setSpecies} />
            <Text style={s.label}>Growing space</Text>
            <Choices
              values={garden.spaces.map((space) => String(space.id))}
              labels={Object.fromEntries(garden.spaces.map((space) => [String(space.id), space.name]))}
              value={spaceId}
              onChange={setSpaceId}
            />
            <Field
              label="Planted on (YYYY-MM-DD)"
              value={planted}
              onChange={(value) => { setPlanted(value); if (plantingContext) setPlantingConfirmed(false); }}
            />
            <Field label="Notes" placeholder="Recent repotting, soil mix, symptoms…" value={notes} onChange={setNotes} />
            {!!plantingContext && (
              <View style={{ gap: 8 }}>
                <Text style={s.notice}>{plantingContext}</Text>
                <View style={s.switchRow}>
                  <Text style={s.switchText}>I planted this on the date shown above</Text>
                  <Switch accessibilityLabel="Confirm actual planting date" value={plantingConfirmed} onValueChange={setPlantingConfirmed} />
                </View>
              </View>
            )}
            <Text style={s.small}>{catalogue[species]?.tip}</Text>
            {editing?.type === "plant" && (
              <>
                <Text style={s.small}>Changing the plant type or growing space replans its next soil check.</Text>
                <Button secondary disabled={busy} title="Delete this plant" onPress={deleteEditing} />
              </>
            )}
          </>
        ) : null}
      </Sheet>
      <Sheet visible={!!detail} title={detail?.name ?? ""} closeLabel="Done" onClose={() => setDetailPlant(null)}>
        {detail && (
          <>
            <View style={{ alignItems: "center", gap: 6 }}>
              <View style={s.detailArt}>
                <Text style={{ fontSize: 56 }}>{icons[detail.species] || "🌱"}</Text>
              </View>
              <Text style={s.detailName}>{detail.name}</Text>
              <Text style={s.muted}>
                {catalogue[detail.species]?.label ?? detail.species} · {detail.space.name}
              </Text>
              <Text style={s.small}>
                {detail.space.indoors ? "Indoor" : "Outdoor"} · {detail.space.exposure} light · {detail.space.kind}
              </Text>
            </View>
            {!!detail.notes && (
              <View style={s.card}>
                <Text style={s.label}>Notes</Text>
                <Text style={s.body}>{detail.notes}</Text>
              </View>
            )}
            <PlantEvents plantId={detail.id} defaultOpen />
            <Button
              title="Ask the plant helper"
              onPress={() => {
                setSelectedPlant(String(detail.id));
                setAnswer("");
                setDetailPlant(null);
                setPage("helper");
              }}
            />
            <Button
              secondary
              title="Edit or delete"
              onPress={() => {
                const plant = detail;
                setDetailPlant(null);
                // iOS cannot present one sheet while another is still dismissing.
                setTimeout(() => openEditPlant(plant), Platform.OS === "ios" ? 450 : 0);
              }}
            />
          </>
        )}
      </Sheet>
    </View>
  );
}

const s = StyleSheet.create({
  root: { flex: 1, backgroundColor: "#f6f7f0" },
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
    maxWidth: 720,
    width: "100%",
    alignSelf: "center",
    paddingHorizontal: 16,
    paddingTop: 6,
    paddingBottom: 32,
    gap: 16,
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
    padding: 18,
    borderRadius: 18,
    backgroundColor: "#fff",
    gap: 12,
    shadowColor: "#2b3d24",
    shadowOpacity: 0.07,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 3 },
    elevation: 1,
  },
  sectionTitle: { fontSize: 20, fontWeight: "600", color: "#2c4432" },
  body: { fontSize: 15, lineHeight: 24, color: "#41513d" },
  muted: { fontSize: 13, color: "#727d6e", lineHeight: 21 },
  small: { fontSize: 12, lineHeight: 19, color: "#77806f", marginVertical: 6 },
  label: { fontSize: 13, fontWeight: "600", color: "#40513b", marginBottom: 5 },
  input: {
    borderWidth: 1,
    borderColor: "#dbe1d4",
    borderRadius: 14,
    paddingHorizontal: 15,
    paddingVertical: 13,
    minHeight: 50,
    fontSize: 17,
    backgroundColor: "#fff",
    color: "#2c4432",
  },
  button: {
    backgroundColor: "#35573d",
    paddingHorizontal: 20,
    paddingVertical: 13,
    minHeight: 48,
    justifyContent: "center",
    borderRadius: 14,
    alignSelf: "flex-start",
    marginVertical: 3,
  },
  secondary: { backgroundColor: "#e9efe0" },
  buttonText: { color: "#fff", fontSize: 15, fontWeight: "600" },
  wrap: { flexDirection: "row", flexWrap: "wrap", gap: 8, marginVertical: 8 },
  chip: { paddingVertical: 10, paddingHorizontal: 16, minHeight: 44, justifyContent: "center", borderRadius: 22, backgroundColor: "#e9efe0" },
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
    backgroundColor: "#fff",
    borderRadius: 16,
    paddingVertical: 14,
    paddingHorizontal: 12,
    gap: 2,
    alignItems: "center",
    shadowColor: "#2b3d24",
    shadowOpacity: 0.06,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 2 },
    elevation: 1,
  },
  statValue: { fontSize: 28, color: "#35573d", fontWeight: "700" },
  statLabel: { fontSize: 12, color: "#727d6e" },
  sectionLabel: { fontSize: 13, fontWeight: "700", letterSpacing: 0.6, color: "#6f7a69", textTransform: "uppercase", marginTop: 4, marginLeft: 4 },
  switchRow: { flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 14, backgroundColor: "#fff", borderRadius: 14, paddingHorizontal: 15, paddingVertical: 10, minHeight: 52 },
  switchText: { flex: 1, fontSize: 15, color: "#41513d" },
  detailArt: { width: 112, height: 112, borderRadius: 32, backgroundColor: "#e7eedc", alignItems: "center", justifyContent: "center" },
  detailName: { fontSize: 24, fontWeight: "800", letterSpacing: -0.4, color: "#233b2a" },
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
    padding: 28,
    backgroundColor: "#fff",
    borderRadius: 20,
    gap: 12,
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

export default function App() {
  return (
    <SafeAreaProvider>
      <AppScreen />
    </SafeAreaProvider>
  );
}
