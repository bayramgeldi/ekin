import React, { useCallback, useEffect, useMemo, useState } from "react";
import { ActivityIndicator, Platform, Pressable, StyleSheet, Text, View } from "react-native";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import type { PurchasesPackage } from "react-native-purchases";
import { AiUsage, api } from "./api";
import { disclosure, manageUrl, PlanOption, planOptions, StorePackage, TERMS_URL } from "./billing";
import { Button } from "./components";
import { openLink, PRIVACY_URL } from "./links";
import { buyPackage, loadPackages, purchasesAvailable, restorePurchases } from "./purchases";
import { palette, radius, serif } from "./theme";
import { success } from "./ui";

const store = Platform.OS === "android" ? "android" : "ios";
const storeName = store === "android" ? "Google Play" : "App Store";

/**
 * The Ekin Pro screen: what Pro adds, the plans the store offers (prices come from the store), the wording the stores require,
 * links to the terms and privacy policy, and Restore purchases. A purchase is confirmed by Ekin's server with RevenueCat, so a
 * phone cannot make itself Pro.
 */
export default function PaywallContent({ usage, onUsage, onPlanChanged, onClose }: { usage: AiUsage | null; onUsage: (usage: AiUsage) => void; onPlanChanged: () => void; onClose: () => void }) {
  const [packages, setPackages] = useState<PurchasesPackage[] | null>(null);
  const [selected, setSelected] = useState<string | null>(null);
  const [loadError, setLoadError] = useState("");
  const [attempts, setAttempts] = useState(0);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const available = purchasesAvailable();
  const isPro = usage?.plan === "pro";

  useEffect(() => {
    if (!available || isPro) return;
    let cancelled = false;
    setPackages(null);
    setLoadError("");
    loadPackages()
      .then((found) => {
        if (cancelled) return;
        setPackages(found);
        const first = planOptions(found as unknown as StorePackage[])[0];
        setSelected((current) => current ?? first?.id ?? null);
      })
      .catch(() => !cancelled && setLoadError("Prices could not be loaded from the " + storeName + ". Check your connection and try again."));
    return () => {
      cancelled = true;
    };
  }, [available, isPro, attempts]);

  const options = useMemo(() => (packages ? planOptions(packages as unknown as StorePackage[]) : []), [packages]);
  const chosen: PlanOption | undefined = options.find((o) => o.id === selected) ?? options[0];

  /** Ask the server what the store says. Retried once, because a fresh purchase can take a moment to appear. */
  const confirmWithServer = useCallback(async (): Promise<AiUsage> => {
    try {
      return await api<AiUsage>("/billing/sync", {}, "POST");
    } catch {
      await new Promise((resolve) => setTimeout(resolve, 2500));
      return api<AiUsage>("/billing/sync", {}, "POST");
    }
  }, []);

  async function attempt(work: () => Promise<void>) {
    if (busy) return;
    setBusy(true);
    setError("");
    setMessage("");
    try {
      await work();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  }

  const subscribe = () =>
    attempt(async () => {
      const pkg = packages?.find((p) => p.identifier === chosen?.id);
      if (!pkg) throw new Error("Choose a plan first.");
      if ((await buyPackage(pkg)) === "cancelled") return;
      const updated = await confirmWithServer();
      onUsage(updated);
      if (updated.plan === "pro") {
        success();
        setMessage("Welcome to Ekin Pro. Your larger allowance is ready.");
        onPlanChanged();
      } else {
        setError("The store has your purchase but it has not reached your account yet. Tap Restore purchases in a moment.");
      }
    });

  const restore = () =>
    attempt(async () => {
      await restorePurchases();
      const updated = await confirmWithServer();
      onUsage(updated);
      if (updated.plan === "pro") {
        success();
        setMessage("Your subscription is back.");
        onPlanChanged();
      } else {
        setMessage(`No active subscription was found for this ${storeName} account.`);
      }
    });

  const benefits = [
    `${usage?.pro_limit ?? 200} AI uses a month, instead of ${usage?.free_limit ?? 20}`,
    "Plant helper answers, symptom explanations and AI planting ideas for your area",
    "Photo checks and adding a plant by taking its picture",
  ];

  if (isPro) {
    return (
      <View style={styles.stack}>
        <MaterialCommunityIcons name="star-circle" size={48} color={palette.leaf} />
        <Text style={styles.title}>You are on Ekin Pro</Text>
        {!!usage && (
          <Text style={styles.body}>
            {usage.used} of {usage.limit} AI uses this month. It resets on {new Date(usage.resets_at).toLocaleDateString()}.
          </Text>
        )}
        <Text style={styles.body}>
          {usage?.plan_source === "store"
            ? `Subscribed through the ${storeName}${usage.plan_expires_at ? `. Current period ends ${new Date(usage.plan_expires_at).toLocaleDateString()}` : ""}.`
            : `Included with your account${usage?.plan_expires_at ? ` until ${new Date(usage.plan_expires_at).toLocaleDateString()}` : ""}.`}
        </Text>
        {!!message && <Text style={styles.ok}>{message}</Text>}
        {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
        {usage?.plan_source === "store" && <Button secondary title="Manage subscription" onPress={() => openLink(manageUrl(store))} />}
        {available && <Button secondary disabled={busy} title={busy ? "Checking…" : "Restore purchases"} onPress={restore} />}
        <Button title="Done" onPress={onClose} />
      </View>
    );
  }

  const exhausted = !!usage && usage.used >= usage.limit;
  return (
    <View style={styles.stack}>
      <MaterialCommunityIcons name="star-circle-outline" size={48} color={palette.leaf} />
      <Text style={styles.title}>{exhausted ? "You have used your AI for this month" : "Get more from Ekin"}</Text>
      {!!usage && (
        <Text style={styles.body}>
          {usage.used} of {usage.limit} AI uses this month on the free plan. It resets on {new Date(usage.resets_at).toLocaleDateString()}.
        </Text>
      )}
      <View style={styles.card}>
        <Text style={styles.cardTitle}>Ekin Pro</Text>
        {benefits.map((benefit) => (
          <View key={benefit} style={styles.perk}>
            <MaterialCommunityIcons name="check-circle" size={18} color={palette.leaf} style={{ marginTop: 2 }} />
            <Text style={[styles.body, { flex: 1 }]}>{benefit}</Text>
          </View>
        ))}
        <Text style={styles.small}>Reminders, care rules, the guided checker and your journal stay free.</Text>
      </View>

      {!!message && <Text style={styles.ok}>{message}</Text>}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {!available ? (
        <Text style={styles.small}>Subscriptions are available in the {storeName} version of Ekin. Until the month resets, Ekin uses its built-in care rules instead of AI.</Text>
      ) : loadError ? (
        <>
          <Text accessibilityRole="alert" style={styles.error}>{loadError}</Text>
          <Button secondary title="Try again" onPress={() => setAttempts((n) => n + 1)} />
          <Button secondary title="Restore purchases" disabled={busy} onPress={restore} />
        </>
      ) : packages === null ? (
        <ActivityIndicator color={palette.leaf} />
      ) : options.length === 0 ? (
        <>
          <Text style={styles.small}>No subscriptions are available right now. Please try again in a little while.</Text>
          <Button secondary title="Try again" onPress={() => setAttempts((n) => n + 1)} />
          <Button secondary title="Restore purchases" disabled={busy} onPress={restore} />
        </>
      ) : (
        <>
          {options.map((option) => {
            const on = option.id === chosen?.id;
            return (
              <Pressable key={option.id} accessibilityRole="radio" accessibilityState={{ selected: on }} onPress={() => setSelected(option.id)} style={[styles.plan, on && styles.planOn]}>
                <View style={{ flex: 1, gap: 2 }}>
                  <Text style={styles.planTitle}>{option.title}</Text>
                  <Text style={styles.small}>
                    {option.price} {option.period}
                    {option.perMonth ? ` · ${option.perMonth}` : ""}
                  </Text>
                  {!!option.trial && <Text style={styles.trial}>{option.trial}</Text>}
                </View>
                {!!option.savings && <Text style={styles.badge}>{option.savings}</Text>}
                <MaterialCommunityIcons name={on ? "radiobox-marked" : "radiobox-blank"} size={24} color={on ? palette.leaf : palette.faint} />
              </Pressable>
            );
          })}
          <Button disabled={busy || !chosen} title={busy ? "Please wait…" : chosen?.trial ? "Start free trial" : "Subscribe"} onPress={subscribe} />
          <Text style={styles.fine}>{disclosure(store, chosen)}</Text>
          <Button secondary disabled={busy} title="Restore purchases" onPress={restore} />
          <View style={styles.links}>
            <Text style={styles.link} accessibilityRole="link" onPress={() => openLink(TERMS_URL)}>Terms of Use</Text>
            <Text style={styles.link} accessibilityRole="link" onPress={() => openLink(PRIVACY_URL)}>Privacy policy</Text>
          </View>
        </>
      )}
      {usage?.dev_unlock && <DevUnlock onUsage={onUsage} onPlanChanged={onPlanChanged} onClose={onClose} />}
    </View>
  );
}

/** Development servers only: grants Pro without paying so the Pro behaviour can be tried. The server refuses this in production. */
function DevUnlock({ onUsage, onPlanChanged, onClose }: { onUsage: (usage: AiUsage) => void; onPlanChanged: () => void; onClose: () => void }) {
  const [busy, setBusy] = useState(false);
  return (
    <Button
      secondary
      disabled={busy}
      title="Test: unlock Pro without paying"
      onPress={async () => {
        setBusy(true);
        try {
          onUsage(await api<AiUsage>("/dev/plan", { plan: "pro" }));
          onPlanChanged();
          onClose();
        } finally {
          setBusy(false);
        }
      }}
    />
  );
}

const styles = StyleSheet.create({
  stack: { gap: 14, alignItems: "stretch" },
  title: { fontSize: 24, fontWeight: "700", color: palette.ink, fontFamily: serif },
  body: { fontSize: 15, lineHeight: 22, color: palette.ink2 },
  small: { fontSize: 13, lineHeight: 19, color: palette.muted },
  fine: { fontSize: 12, lineHeight: 17, color: palette.muted },
  card: { backgroundColor: palette.sunk, borderRadius: radius.md, padding: 16, gap: 10 },
  cardTitle: { fontSize: 18, fontWeight: "700", color: palette.ink, fontFamily: serif },
  perk: { flexDirection: "row", gap: 8, alignItems: "flex-start" },
  plan: { flexDirection: "row", alignItems: "center", gap: 10, padding: 14, borderRadius: radius.md, borderWidth: 1.5, borderColor: palette.line, backgroundColor: palette.surface },
  planOn: { borderColor: palette.leaf, backgroundColor: "#EEF3E4" },
  planTitle: { fontSize: 16, fontWeight: "700", color: palette.ink },
  trial: { fontSize: 13, fontWeight: "600", color: palette.forestLift },
  badge: { fontSize: 12, fontWeight: "700", color: palette.forest, backgroundColor: palette.marigoldSoft, paddingHorizontal: 8, paddingVertical: 4, borderRadius: radius.pill, overflow: "hidden" },
  ok: { backgroundColor: "#E4EED6", color: palette.forest, padding: 14, borderRadius: radius.sm, lineHeight: 22 },
  error: { backgroundColor: palette.claySoft, color: palette.clay, padding: 14, borderRadius: radius.sm, lineHeight: 22 },
  links: { flexDirection: "row", gap: 20, justifyContent: "center" },
  link: { fontSize: 13, color: palette.forestLift, textDecorationLine: "underline" },
});
