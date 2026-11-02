import React, { useEffect, useRef, useState } from "react";
import { StyleSheet, Text, View } from "react-native";
import { MaterialCommunityIcons } from "@expo/vector-icons";
import { AiUsage, api } from "./api";
import { AiBlock, onAiBlock } from "./aiBlock";
import { Button } from "./components";
import PaywallContent from "./Paywall";
import { Sheet } from "./ui";

/**
 * The prompt shown when AI is refused. "verify": the account needs a confirmed email or a Google or Apple sign-in first (this is what
 * keeps one person from collecting many free allowances). "limit": the monthly allowance is used up, which opens the Ekin Pro screen
 * (Paywall.tsx); the same screen opens from Account.
 */
export default function AiGate({ goToAccount, onPlanChanged }: { goToAccount: () => void; onPlanChanged: () => void }) {
  const [reason, setReason] = useState<AiBlock | null>(null);
  const [usage, setUsage] = useState<AiUsage | null>(null);
  // Keeps the title steady while the sheet slides away.
  const lastReason = useRef<AiBlock>("limit");
  if (reason) lastReason.current = reason;

  useEffect(
    () =>
      onAiBlock((r) => {
        setReason(r);
        api<AiUsage>("/ai/usage").then(setUsage).catch(() => setUsage(null));
      }),
    [],
  );

  const close = () => setReason(null);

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
      {reason === "limit" && <PaywallContent usage={usage} onUsage={setUsage} onPlanChanged={onPlanChanged} onClose={close} />}
    </Sheet>
  );
}

const styles = StyleSheet.create({
  stack: { gap: 14, alignItems: "stretch" },
  title: { fontSize: 22, fontWeight: "800", color: "#261D14" },
  body: { fontSize: 15, lineHeight: 22, color: "#4E4234" },
  small: { fontSize: 13, lineHeight: 19, color: "#7C6D58" },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 14, borderRadius: 12, lineHeight: 22 },
});
