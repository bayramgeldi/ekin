import React, { useEffect, useState } from "react";
import { StyleSheet, Switch, Text, TextInput, View } from "react-native";
import { AiUsage, api, User } from "./api";
import { openPaywall } from "./aiBlock";
import { purchasesAvailable } from "./purchases";
import { Button } from "./components";

/** Notification choices and email verification, shown on the Account screen. */
export default function Preferences({ user, onChanged }: { user: User; onChanged: (message?: string) => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [codeSent, setCodeSent] = useState(false);
  const [code, setCode] = useState("");
  const [usage, setUsage] = useState<AiUsage | null>(null);

  useEffect(() => {
    api<AiUsage>("/ai/usage").then(setUsage).catch(() => setUsage(null));
  }, []);

  async function attempt(action: () => Promise<void>) {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      await action();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  }
  const setPreference = (field: "weekly_digest" | "planting_reminders" | "ai_explanations", value: boolean) =>
    attempt(async () => {
      await api("/me/preferences", { [field]: value }, "PATCH");
      onChanged();
    });
  const sendCode = () =>
    attempt(async () => {
      await api("/email/verification", {});
      setCodeSent(true);
    });
  const verify = () =>
    attempt(async () => {
      await api("/email/verify", { code: code.trim() });
      setCode("");
      setCodeSent(false);
      onChanged("Your email address is verified.");
    });

  return (
    <View style={{ gap: 16 }}>
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      <View style={styles.card}>
        <Text style={styles.heading}>Notifications</Text>
        <View style={styles.switchRow}>
          <View style={{ flex: 1 }}>
            <Text style={styles.switchText}>Weekly summary</Text>
            <Text style={styles.muted}>Sunday evening: what you did and what’s coming.</Text>
          </View>
          <Switch accessibilityLabel="Weekly summary" disabled={busy} value={user.weekly_digest ?? true} onValueChange={(v) => setPreference("weekly_digest", v)} />
        </View>
        <View style={styles.switchRow}>
          <View style={{ flex: 1 }}>
            <Text style={styles.switchText}>Monthly planting ideas</Text>
            <Text style={styles.muted}>On the 1st: crops that suit your first space this month.</Text>
          </View>
          <Switch accessibilityLabel="Monthly planting ideas" disabled={busy} value={user.planting_reminders ?? false} onValueChange={(v) => setPreference("planting_reminders", v)} />
        </View>
        <Text style={styles.muted}>Push notifications reach this phone even when the app is closed once notifications are allowed on this device.</Text>
      </View>
      <View style={styles.card}>
        <Text style={styles.heading}>AI help</Text>
        <View style={styles.switchRow}>
          <View style={{ flex: 1 }}>
            <Text style={styles.switchText}>Explain planting ideas with AI</Text>
            <Text style={styles.muted}>Adds a written tip to each suggestion. Turn off to save AI use; the suggestions themselves do not change.</Text>
          </View>
          <Switch accessibilityLabel="Explain planting ideas with AI" disabled={busy} value={user.ai_explanations ?? true} onValueChange={(v) => setPreference("ai_explanations", v)} />
        </View>
        {usage && (
          <Text style={styles.muted}>
            {usage.plan === "pro" ? (usage.plan_source === "store" ? "Ekin Pro (subscription)" : "Ekin Pro (included)") : "Free plan"}: {usage.used} of {usage.limit} AI uses this month; resets {new Date(usage.resets_at).toLocaleDateString()}. A photo check counts as three. After the limit, everything still works with care rules instead of AI text.
          </Text>
        )}
        {usage?.blocked === "verify" && <Text style={styles.muted}>AI unlocks once your email is confirmed (or you sign in with Google or Apple).</Text>}
        {!!usage && (purchasesAvailable() || usage.plan === "pro" || usage.dev_unlock) && (
          <Button secondary title={usage.plan === "pro" ? "Ekin Pro: manage or restore" : "See Ekin Pro"} onPress={openPaywall} />
        )}
      </View>
      {user.email_verified === false && !user.google_linked && (
        <View style={styles.card}>
          <Text style={styles.heading}>Verify your email</Text>
          <Text style={styles.muted}>Confirming {user.email} makes sure you can always recover your account.</Text>
          {!codeSent ? (
            <Button disabled={busy} title="Email me a code" onPress={sendCode} />
          ) : (
            <>
              <TextInput accessibilityLabel="Verification code" style={styles.input} value={code} onChangeText={(v) => setCode(v.replace(/\D/g, "").slice(0, 6))} placeholder="Six-digit code" keyboardType="number-pad" />
              <Button disabled={busy || code.length !== 6} title="Verify" onPress={verify} />
              <Button secondary disabled={busy} title="Send a new code" onPress={sendCode} />
            </>
          )}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: "#fff", borderRadius: 18, padding: 18, gap: 12 },
  heading: { fontSize: 18, fontWeight: "700", color: "#261D14" },
  switchRow: { flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 14 },
  switchText: { fontSize: 15, fontWeight: "600", color: "#261D14" },
  muted: { fontSize: 13, color: "#7C6D58", lineHeight: 19 },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 14, borderRadius: 12, lineHeight: 22 },
  input: { borderWidth: 1, borderColor: "#DDD2B8", borderRadius: 14, paddingHorizontal: 15, paddingVertical: 13, minHeight: 50, fontSize: 18, letterSpacing: 4, color: "#261D14", backgroundColor: "#fff" },
});
