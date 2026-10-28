import React, { useEffect, useRef, useState } from "react";
import { StyleSheet, Text, View } from "react-native";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import { AiUsage, api } from "./api";
import { AiBlock, onAiBlock } from "./aiBlock";
import { Button } from "./components";
import { Sheet, success } from "./ui";

const PERKS = [
  "A much larger monthly allowance for the plant helper, photo checks and plant identification",
  "AI planting ideas for your area and AI-written care advice",
  "Everything else in Ekin stays free: reminders, care rules, the guided checker and your journal",
];

/**
 * The prompt shown when AI is refused. "verify": the account needs a confirmed email or Google sign-in first (this is what keeps one
 * person from collecting many free allowances). "limit": the free allowance is used up, so the paywall appears. Real purchases need a
 * development build (Expo Go cannot make them), so the subscribe button is a placeholder; a test switch grants Pro on a dev server.
 */
export default function AiGate({ goToAccount, onPlanChanged }: { goToAccount: () => void; onPlanChanged: () => void }) {
  const [reason, setReason] = useState<AiBlock | null>(null);
  const [usage, setUsage] = useState<AiUsage | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  // Keeps the title steady while the sheet slides away.
  const lastReason = useRef<AiBlock>("limit");
  if (reason) lastReason.current = reason;

  useEffect(
    () =>
      onAiBlock((r) => {
        setReason(r);
        setError("");
        api<AiUsage>("/ai/usage").then(setUsage).catch(() => setUsage(null));
      }),
    [],
  );

  const close = () => setReason(null);
  async function setPlan(plan: "free" | "pro") {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      setUsage(await api<AiUsage>("/dev/plan", { plan }));
      success();
      onPlanChanged();
      if (plan === "pro") close();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not change the plan.");
    } finally {
      setBusy(false);
    }
  }

  const isPro = usage?.plan === "pro";
  return (
    <Sheet visible={reason !== null} title={(reason ?? lastReason.current) === "verify" ? "Confirm your account" : "Ekin Pro"} closeLabel="Not now" onClose={close}>
      {reason === "verify" && (
        <View style={styles.stack}>
          <MaterialCommunityIcons name="email-check-outline" size={48} color="#5E8C3A" />
          <Text style={styles.title}>Confirm your email to use AI</Text>
          <Text style={styles.body}>
            AI features (the plant helper, photo checks, plant identification and AI planting ideas) are free to try once your account is confirmed. Confirm your email address, or sign in with Google, and they unlock straight away.
          </Text>
          <Text style={styles.small}>Everything else works without it: reminders, care rules, the guided checker and your journal.</Text>
          <Button
            title="Confirm my email"
            onPress={() => {
              close();
              goToAccount();
            }}
          />
        </View>
      )}
      {reason === "limit" && (
        <View style={styles.stack}>
          <MaterialCommunityIcons name="star-circle-outline" size={48} color="#5E8C3A" />
          <Text style={styles.title}>{isPro ? "You are on Pro" : usage && usage.used >= usage.limit ? "You have used your free AI for this month" : "Get more with Ekin Pro"}</Text>
          {!!usage && (
            <Text style={styles.body}>
              {usage.used} of {usage.limit} AI uses this month on the {isPro ? "Pro" : "free"} plan. It resets on {new Date(usage.resets_at).toLocaleDateString()}.
            </Text>
          )}
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Ekin Pro{usage ? ` · ${usage.pro_limit} AI uses a month` : ""}</Text>
            {PERKS.map((perk) => (
              <View key={perk} style={styles.perk}>
                <MaterialCommunityIcons name="check-circle" size={18} color="#5E8C3A" style={{ marginTop: 2 }} />
                <Text style={[styles.body, { flex: 1 }]}>{perk}</Text>
              </View>
            ))}
            <Text style={styles.small}>Prices appear here when subscriptions launch. Until then everything except AI stays free.</Text>
          </View>
          <Button secondary disabled title="Subscribe (not available yet)" onPress={() => undefined} />
          {!!usage?.dev_unlock && (isPro ? (
            <Button secondary disabled={busy} title="Test: switch back to the free plan" onPress={() => setPlan("free")} />
          ) : (
            <Button disabled={busy} title="Test: unlock Pro without paying" onPress={() => setPlan("pro")} />
          ))}
          {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
          <Text style={styles.small}>Until you upgrade or the month resets, the app uses its built-in care rules instead of AI.</Text>
        </View>
      )}
    </Sheet>
  );
}

const styles = StyleSheet.create({
  stack: { gap: 14, alignItems: "stretch" },
  title: { fontSize: 22, fontWeight: "800", color: "#261D14" },
  body: { fontSize: 15, lineHeight: 22, color: "#4E4234" },
  small: { fontSize: 13, lineHeight: 19, color: "#7C6D58" },
  card: { backgroundColor: "#EBE2CC", borderRadius: 16, padding: 16, gap: 10 },
  cardTitle: { fontSize: 17, fontWeight: "700", color: "#261D14" },
  perk: { flexDirection: "row", gap: 8, alignItems: "flex-start" },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 14, borderRadius: 12, lineHeight: 22 },
});
