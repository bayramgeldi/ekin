import React, { useEffect, useRef, useState } from "react";
import { ActivityIndicator, Platform, RefreshControl, ScrollView, Share, Text, View } from "react-native";
import { StatusBar } from "expo-status-bar";
import * as Notifications from "expo-notifications";
import { SafeAreaProvider, useSafeAreaInsets } from "react-native-safe-area-context";
import { api, ArchiveReason, Catalogue, Garden, isNetworkError, PlantWithSpace, restoreToken, saveToken, Space, UserEvent } from "./src/api";
import { AppApi, AppProvider, HelperMode, Page } from "./src/AppContext";
import { clearSnapshot, loadSnapshot, saveSnapshot } from "./src/cache";
import { Button, Field, confirmDelete, hourLabel, today } from "./src/components";
import { localDateKey } from "./src/EventReminders";
import { googleConfigurationProblem } from "./src/firebaseAuth";
import { useForms } from "./src/forms";
import { appleSignIn, revokeApple, signOutApple } from "./src/appleAuth";
import AppleButton from "./src/AppleButton";
import { googleIdToken, signOutGoogle } from "./src/googleAuth";
import { interpretResponse, NotificationAction } from "./src/notificationActions";
import { setupNotificationCategories, syncReminders, unregisterPush } from "./src/notifications";
import Onboarding, { OnboardingAuth, SpaceDraft } from "./src/Onboarding";
import Account from "./src/Account";
import PasswordReset from "./src/PasswordReset";
import Preferences from "./src/Preferences";
import { dateInZone } from "./src/PlantSuggestions";
import CareScreen from "./src/screens/CareScreen";
import FormSheets from "./src/screens/FormSheets";
import GardenScreen from "./src/screens/GardenScreen";
import GrowScreen from "./src/screens/GrowScreen";
import HelperScreen from "./src/screens/HelperScreen";
import HistoryScreen from "./src/screens/HistoryScreen";
import HistorySheet from "./src/screens/HistorySheet";
import PlantSheet from "./src/screens/PlantSheet";
import SpacesScreen from "./src/screens/SpacesScreen";
import { SharingPanel } from "./src/Sharing";
import { s } from "./src/styles";
import UndoBanner from "./src/UndoBanner";
import { RoundButton, ScreenHeader, Sheet, Skeleton, SkeletonRows, TabBar, TabItem, success } from "./src/ui";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import AiGate from "./src/AiGate";
import { startPurchases, stopPurchases } from "./src/purchases";
import { loadPlantIcons } from "./src/plantIcons";
import { palette } from "./src/theme";

const labels: Record<Page, string> = {
  garden: "My garden",
  care: "Care",
  spaces: "Growing spaces",
  helper: "Plant helper",
  suggestions: "What can I grow?",
  account: "Account",
  history: "Archive and history",
};

type Undo = { message: string; restore: () => Promise<void> };

function AppScreen() {
  const insets = useSafeAreaInsets();
  // Session and data
  const [garden, setGarden] = useState<Garden | null>(null);
  const [catalogue, setCatalogue] = useState<Catalogue>({});
  const [events, setEvents] = useState<UserEvent[]>([]);
  const [offlineSince, setOfflineSince] = useState<string | null>(null);
  const [dataVersion, setDataVersion] = useState(0);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  // Signed-out screens
  const [authView, setAuthView] = useState<"onboarding" | "signin">("onboarding");
  const [resetting, setResetting] = useState(false);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  // Navigation and sheets
  const [page, setPage] = useState<Page>("garden");
  const [detailPlant, setDetailPlant] = useState<number | null>(null);
  const [shareTarget, setShareTarget] = useState<Space | null>(null);
  const [historyPlant, setHistoryPlant] = useState<number | null>(null);
  const [helperPlantId, setHelperPlantId] = useState("");
  const [helperMode, setHelperMode] = useState<HelperMode>("guided");
  const [suggestSpace, setSuggestSpace] = useState("");
  const [reminderOffer, setReminderOffer] = useState("");
  const [undo, setUndo] = useState<Undo | null>(null);

  const plants = (garden?.spaces || []).flatMap((space) => space.plants.map((plant) => ({ ...plant, space })));
  const tasks = plants
    .flatMap((plant) => plant.tasks.filter((t) => !t.completed_at).map((task) => ({ plant, task })))
    .sort((a, b) => Date.parse(a.task.due_at) - Date.parse(b.task.due_at));
  const due = tasks.filter((x) => Date.parse(x.task.due_at) <= Date.now());
  // Soil checks are listed from care tasks, so these reminders cover maintenance and weather.
  const upkeep = events.filter((e) => e.type !== "watering");
  const todayKey = localDateKey();
  const upkeepNow = upkeep.filter((e) => e.overdue || e.date <= todayKey);

  /** Fetch everything from the server. Without a connection, fall back to the last saved copy so the app still opens. */
  async function load(): Promise<Garden> {
    let fetched: [Garden, Catalogue, UserEvent[]];
    try {
      fetched = await Promise.all([
        api<Garden>("/garden"),
        api<Catalogue>("/catalogue"),
        // Upcoming maintenance and weather events are optional extras; the garden still loads without them.
        api<{ events: UserEvent[] }>("/events").then((r) => r.events).catch(() => [] as UserEvent[]),
      ]);
    } catch (e) {
      const snapshot = isNetworkError(e) ? await loadSnapshot() : null;
      if (!snapshot) throw e;
      setGarden(snapshot.garden);
      setCatalogue(snapshot.catalogue);
      setEvents(snapshot.events);
      setOfflineSince(snapshot.savedAt);
      return snapshot.garden;
    }
    const [g, c, ev] = fetched;
    setGarden(g);
    setCatalogue(c);
    setEvents(ev);
    setOfflineSince(null);
    setDataVersion((v) => v + 1);
    loadPlantIcons(true);
    saveSnapshot(g, c, ev);
    try {
      if (Platform.OS !== "web" && (await Notifications.getPermissionsAsync()).granted) setNotice(await syncReminders(g, ev));
    } catch {
      setNotice("Your garden is saved. Phone reminders could not be refreshed; try enabling them again from the Care tab.");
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

  const forms = useForms({ garden, run, load, setNotice, offerUndo: (message, restore) => setUndo({ message, restore }) });

  // Tell RevenueCat who is signed in, so a purchase is recorded against their Ekin account (a no-op where purchases are not available).
  useEffect(() => {
    if (garden?.user.id) startPurchases(garden.user.id);
  }, [garden?.user.id]);
  // Saved plant drawings appear straight away, even before sign-in (the onboarding shows plants too).
  useEffect(() => {
    loadPlantIcons();
  }, []);
  useEffect(() => {
    setupNotificationCategories().catch(() => {});
    restoreToken()
      .then(async (token) => {
        if (token) await load();
      })
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, []);

  // Buttons and taps on notifications. The latest handler is kept in a ref so the listener never acts on stale state.
  const perform = useRef<(action: NotificationAction) => void>(() => {});
  perform.current = (action) => {
    if (action.kind === "open") {
      setPage(action.tab);
      return;
    }
    setPage("care");
    run(async () => {
      if (action.kind === "complete-task") await api(`/tasks/${action.taskId}/complete`, {});
      else if (action.kind === "event-done") await api(`/plants/${action.plantId}/events/${action.eventId}/done`, { date: action.keyDate });
      else await api(`/plants/${action.plantId}/events/${action.eventId}/snooze`, { date: action.keyDate, days: 1 });
      await load();
    });
  };
  const signedIn = !!garden;
  useEffect(() => {
    if (!signedIn || Platform.OS === "web") return;
    const handle = (response: Notifications.NotificationResponse | null) => {
      if (!response) return;
      const action = interpretResponse(response.actionIdentifier, response.notification.request.content.data);
      Notifications.clearLastNotificationResponse();
      if (action) perform.current(action);
    };
    handle(Notifications.getLastNotificationResponse());
    const subscription = Notifications.addNotificationResponseReceivedListener(handle);
    return () => subscription.remove();
  }, [signedIn]);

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
          : auth.type === "apple"
            ? await api<{ token: string }>("/auth/firebase", { id_token: (await appleSignIn()).idToken })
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
        await load();
        setNotice("Google account linked. You can use Google to sign in next time.");
      } else {
        const data = await api<{ token: string }>("/auth/firebase", { id_token: idToken });
        await saveToken(data.token);
        await load();
        setPassword("");
      }
    });
  }

  async function authenticateApple(link = false) {
    await run(async () => {
      const { idToken } = await appleSignIn();
      if (link) {
        await api("/auth/firebase/link", { id_token: idToken });
        await load();
        setNotice("Apple account linked. You can use Apple to sign in next time.");
      } else {
        const data = await api<{ token: string }>("/auth/firebase", { id_token: idToken });
        await saveToken(data.token);
        await load();
        setPassword("");
      }
    });
  }

  // Ends this device's session. `request` tells the server first (sign out, sign out everywhere, delete account).
  async function leave(request?: () => Promise<unknown>, message = "") {
    await run(async () => {
      await unregisterPush();
      if (request) await request();
      await saveToken(null);
      await stopPurchases();
      await clearSnapshot();
      await signOutGoogle().catch(() => {});
      await signOutApple().catch(() => {});
      if (Platform.OS !== "web") await Notifications.cancelAllScheduledNotificationsAsync();
      setGarden(null);
      setEvents([]);
      setOfflineSince(null);
      setAuthView("signin");
      setReminderOffer("");
      setPage("garden");
      setUndo(null);
      setHistoryPlant(null);
      if (message) setNotice(message);
    });
  }
  const signOut = () => leave(() => api("/logout", {}, "POST"));
  async function signOutEverywhere() {
    if (!(await confirmDelete("Sign out everywhere?", "Every device signed in to your account, including this one, will need to sign in again.", "Sign out"))) return;
    await leave(() => api("/logout-everywhere", {}, "POST"));
  }
  async function deleteAccount(credential: { password: string } | { id_token: string }, beforeDelete?: () => Promise<void>) {
    if (!(await confirmDelete("Delete your account?", "Your account, spaces, plants and care history will be permanently removed. This cannot be undone. It does not cancel a subscription: cancel it in your App Store or Google Play settings first so you are not charged again."))) return;
    await leave(async () => {
      await beforeDelete?.();
      await api("/account", credential, "DELETE");
    }, "Your account was deleted.");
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
  // Apple asks for a fresh sign-in to confirm, and the account's Apple connection is revoked before the account goes (an App Store rule).
  async function deleteAccountWithApple() {
    let credential: Awaited<ReturnType<typeof appleSignIn>>;
    try {
      credential = await appleSignIn();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Sign in with Apple failed.");
      return;
    }
    await deleteAccount({ id_token: credential.idToken }, () => revokeApple(credential.authorizationCode).catch(() => {}));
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

  if (loading)
    return (
      <View style={[s.root, { paddingTop: insets.top + 28, paddingHorizontal: 20, gap: 18 }]}>
        <StatusBar style="dark" />
        <Skeleton width="45%" height={34} radius={10} />
        <Skeleton height={84} radius={18} />
        <SkeletonRows count={4} />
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
          onSignInInstead={() => {
            setError("");
            setAuthView("signin");
          }}
          onFinish={finishOnboarding}
        />
      </View>
    );
  if (!garden)
    return (
      <View style={s.root}>
        <StatusBar style="dark" />
        <ScrollView contentContainerStyle={[s.auth, { paddingTop: insets.top + 24 }]} keyboardShouldPersistTaps="handled">
          <View style={[s.hero, { gap: 14 }]}>
            <Text style={[s.brand, { color: palette.marigold }]}>Ekin</Text>
            <MaterialCommunityIcons name="sprout" size={56} color={palette.marigold} />
            <Text style={[s.heroTitle, { color: "#FBF7EC" }]}>A little care.{"\n"}A lot of growth.</Text>
            <Text style={[s.subtitle, { color: "#C9D6C4" }]}>Your plants, your space, your local weather. Make growing a daily joy.</Text>
          </View>
          <View style={s.card}>
            <Text style={s.sectionTitle}>Welcome back</Text>
            {!!notice && <Text style={s.notice}>{notice}</Text>}
            {resetting ? (
              <PasswordReset
                initialEmail={email}
                onCancel={() => setResetting(false)}
                onDone={(message) => {
                  setResetting(false);
                  setPassword("");
                  setError("");
                  setNotice(message);
                }}
              />
            ) : (
              <>
                <AppleButton disabled={busy} onPress={() => authenticateApple()} />
                <Button secondary title="Continue with Google" disabled={busy || !!googleConfigurationProblem()} onPress={() => authenticateGoogle()} />
                {!!googleConfigurationProblem() && <Text style={s.small}>{googleConfigurationProblem()}</Text>}
                <Field label="Email" value={email} onChange={setEmail} />
                <Field label="Password" value={password} onChange={setPassword} secure />
                {!!error && (
                  <Text accessibilityRole="alert" style={s.error}>
                    {error}
                  </Text>
                )}
                <Button disabled={busy} title={busy ? "Connecting…" : "Sign in"} onPress={authenticate} />
                <Button secondary title="Forgot your password?" onPress={() => { setResetting(true); setError(""); setNotice(""); }} />
                <Button secondary title="New to Ekin? Get started" onPress={() => { setAuthView("onboarding"); setError(""); }} />
              </>
            )}
          </View>
          <Text style={s.small}>Location is optional. Weather comes from Open-Meteo; AI advice uses your configured AI service.</Text>
        </ScrollView>
      </View>
    );

  const app: AppApi = {
    garden,
    catalogue,
    events,
    plants,
    tasks,
    due,
    upkeep,
    upkeepNow,
    busy,
    dataVersion,
    run,
    load,
    setNotice,
    go: (target) => setPage(target),
    openPlantForm: forms.openPlantForm,
    openSpaceForm: forms.openSpaceForm,
    editPlant: forms.openEditPlant,
    editSpace: forms.openEditSpace,
    showPlant: setDetailPlant,
    askHelper: (plantId, mode = "ask") => {
      setHelperPlantId(String(plantId));
      setHelperMode(mode);
      setPage("helper");
    },
    helperPlantId,
    openSuggestions: (spaceId = "") => {
      setSuggestSpace(spaceId);
      setPage("suggestions");
      forms.setForm(null);
    },
    suggestSpace,
    startPlanting: (species, label, space, intendedDate, profile) => forms.startPlanting(species, label, space, intendedDate, dateInZone(space.timezone), profile ?? null),
    markEventDone: (event) =>
      run(async () => {
        await api(`/plants/${event.plant_id}/events/${event.id}/done`, { date: event.key_date });
        await load();
      }),
    snoozeEvent: (event) =>
      run(async () => {
        await api(`/plants/${event.plant_id}/events/${event.id}/snooze`, { date: event.key_date, days: 1 });
        await load();
      }),
    changeReminderHour: (hour) =>
      run(async () => {
        await api("/me", { reminder_hour: hour }, "PATCH");
        await load();
        setNotice(`Reminders will arrive at ${hourLabel(hour)}.`);
      }),
    completeTask: (taskId, soil) =>
      run(async () => {
        await api(`/tasks/${taskId}/complete`, soil ? { soil } : {});
        success();
        await load();
      }),
    shareSpace: setShareTarget,
    archivedCount: garden.archived_count ?? 0,
    openHistory: () => setPage("history"),
    showHistory: setHistoryPlant,
    // Archiving keeps the whole history; Undo brings the plant straight back with a fresh soil check.
    archivePlant: (plant: PlantWithSpace, reason: ArchiveReason, note: string) =>
      run(async () => {
        await api(`/plants/${plant.id}/archive`, { reason, note });
        await load();
        setUndo({
          message: `Archived “${plant.name}” — find it under Archive and history`,
          restore: async () => {
            await api(`/plants/${plant.id}/unarchive`, {});
            await load();
          },
        });
      }),
    offerUndo: (message, restore) => setUndo({ message, restore }),
  };

  const tabs: TabItem<Page>[] = [
    { key: "garden", label: "Garden", icon: "leaf-outline", iconActive: "leaf" },
    { key: "care", label: "Care", icon: "checkmark-circle-outline", iconActive: "checkmark-circle", badge: due.length + upkeepNow.length },
    { key: "suggestions", label: "Grow", icon: "sparkles-outline", iconActive: "sparkles" },
    { key: "spaces", label: "Spaces", icon: "grid-outline", iconActive: "grid" },
    { key: "account", label: "Account", icon: "person-circle-outline", iconActive: "person-circle" },
  ];
  const firstName = garden.user.name.split(" ")[0];
  const hourNow = new Date().getHours();
  const greeting = hourNow < 12 ? "Good morning" : hourNow < 18 ? "Good afternoon" : "Good evening";
  const gardenSummary = plants.length
    ? `${plants.length} ${plants.length === 1 ? "plant" : "plants"} growing${due.length ? ` · ${due.length} ${due.length === 1 ? "check needs" : "checks need"} you` : " · all caught up"}`
    : "Let’s start your garden";
  const needsVerification = garden.user.email_verified === false && !garden.user.google_linked;

  return (
    <AppProvider value={app}>
      <View style={s.root}>
        <StatusBar style="dark" />
        <ScreenHeader
          eyebrow={page === "garden" ? new Date().toLocaleDateString(undefined, { weekday: "long", day: "numeric", month: "long" }) : undefined}
          title={page === "garden" ? `${greeting}, ${firstName}` : labels[page]}
          subtitle={page === "garden" ? gardenSummary : undefined}
          onBack={page === "helper" || page === "history" ? () => setPage("garden") : undefined}
          backLabel="Garden"
          right={
            page === "garden" ? (
              <RoundButton icon="add" label="Add a plant" onPress={forms.openPlantForm} />
            ) : page === "spaces" ? (
              <RoundButton icon="add" label="Add a growing space" onPress={forms.openSpaceForm} />
            ) : undefined
          }
        />
        <ScrollView
          style={{ flex: 1 }}
          contentContainerStyle={s.content}
          keyboardShouldPersistTaps="handled"
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} tintColor={palette.forest} />}
        >
          {!!offlineSince && (
            <Text style={s.notice}>
              You’re offline. Showing your garden as it was on {new Date(offlineSince).toLocaleString()}. Pull down to try again.
            </Text>
          )}
          {!!error && !forms.form && (
            <Text accessibilityRole="alert" style={s.error}>
              {error}
            </Text>
          )}
          {!!notice && <Text style={s.notice}>{notice}</Text>}
          {needsVerification && page === "garden" && (
            <View style={s.card}>
              <Text style={s.sectionTitle}>Verify your email</Text>
              <Text style={s.muted}>Confirm {garden.user.email} so you can always recover your account.</Text>
              <Button secondary title="Verify now" onPress={() => setPage("account")} />
            </View>
          )}
          {!!reminderOffer && (
            <View style={s.card}>
              <Text style={s.sectionTitle}>Want a nudge for {reminderOffer}?</Text>
              <Text style={s.muted}>Ekin can send a phone reminder when it’s time for each soil check.</Text>
              <View style={s.wrap}>
                <Button
                  title="Turn on reminders"
                  disabled={busy}
                  onPress={() =>
                    run(async () => {
                      setReminderOffer("");
                      setNotice(await syncReminders(garden, events));
                    })
                  }
                />
                <Button secondary title="Not now" onPress={() => setReminderOffer("")} />
              </View>
            </View>
          )}
          {busy && !refreshing && <ActivityIndicator color={palette.forest} />}
          {page === "garden" && <GardenScreen onOpenPlant={setDetailPlant} />}
          {page === "care" && <CareScreen />}
          {page === "spaces" && <SpacesScreen />}
          {page === "suggestions" && <GrowScreen />}
          {page === "helper" && <HelperScreen mode={helperMode} onModeChange={setHelperMode} />}
          {page === "history" && <HistoryScreen onOpen={setHistoryPlant} />}
          {page === "account" && (
            <View style={{ gap: 16 }}>
              <Account
                user={garden.user}
                busy={busy}
                googleProblem={googleConfigurationProblem()}
                onLinkGoogle={() => authenticateGoogle(true)}
                onLinkApple={() => authenticateApple(true)}
                onSignOut={signOut}
                onSignOutEverywhere={signOutEverywhere}
                onExport={exportData}
                onDeleteWithPassword={(password) => deleteAccount({ password })}
                onDeleteWithGoogle={deleteAccountWithGoogle}
                onDeleteWithApple={deleteAccountWithApple}
              />
              <Preferences
                user={garden.user}
                onChanged={(message) => {
                  load().catch((e) => setError(e instanceof Error ? e.message : "Could not refresh."));
                  if (message) setNotice(message);
                }}
              />
            </View>
          )}
        </ScrollView>
        {undo && (
          <UndoBanner
            message={undo.message}
            onDismiss={() => setUndo(null)}
            onUndo={() => {
              const pending = undo;
              setUndo(null);
              run(pending.restore);
            }}
          />
        )}
        <TabBar tabs={tabs} active={page === "helper" || page === "history" ? "garden" : page} onChange={(key) => { setPage(key); forms.setForm(null); if (key === "suggestions") setSuggestSpace(""); }} />
        <FormSheets forms={forms} catalogue={catalogue} spaces={garden.spaces} busy={busy} error={error} notice={notice} />
        <PlantSheet plantId={detailPlant} onClose={() => setDetailPlant(null)} />
        <AiGate goToAccount={() => setPage("account")} onPlanChanged={() => { load().catch(() => {}); }} />
        <HistorySheet plantId={historyPlant} onClose={() => setHistoryPlant(null)} />
        <Sheet visible={!!shareTarget} title={shareTarget ? (shareTarget.role === "member" ? "People" : `Share ${shareTarget.name}`) : ""} closeLabel="Done" onClose={() => setShareTarget(null)}>
          {shareTarget && <SharingPanel space={shareTarget} meId={garden.user.id} onChanged={() => { load().catch(() => {}); }} />}
        </Sheet>
      </View>
    </AppProvider>
  );
}

export default function App() {
  return (
    <SafeAreaProvider>
      <AppScreen />
    </SafeAreaProvider>
  );
}
