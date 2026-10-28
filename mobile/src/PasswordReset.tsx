import React, { useState } from "react";
import { Pressable, StyleSheet, Text, TextInput, View } from "react-native";
import { api } from "./api";

/** Forgot-password flow: email a six-digit code, then set a new password with it. */
export default function PasswordReset({ initialEmail, onDone, onCancel }: {
  initialEmail: string;
  onDone: (message: string) => void;
  onCancel: () => void;
}) {
  const [step, setStep] = useState<"email" | "code">("email");
  const [email, setEmail] = useState(initialEmail);
  const [code, setCode] = useState("");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [info, setInfo] = useState("");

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
  const sendCode = () =>
    attempt(async () => {
      await api("/password/forgot", { email: email.trim() });
      setInfo("If that email has an account, a six-digit code is on its way. It stays valid for 30 minutes.");
      setStep("code");
    });
  const reset = () =>
    attempt(async () => {
      await api("/password/reset", { email: email.trim(), code: code.trim(), password });
      onDone("Password updated. Sign in with your new password; other devices have been signed out.");
    });

  const button = (title: string, onPress: () => void, disabled = false, quiet = false) => (
    <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={[styles.button, quiet && styles.quiet, disabled && { opacity: 0.5 }]}>
      <Text style={[styles.buttonText, quiet && { color: "#1F3A2A" }]}>{title}</Text>
    </Pressable>
  );
  const field = (label: string, value: string, onChange: (v: string) => void, extra: object = {}) => (
    <View style={{ gap: 6 }}>
      <Text style={styles.label}>{label}</Text>
      <TextInput accessibilityLabel={label} style={styles.input} value={value} onChangeText={onChange} autoCapitalize="none" {...extra} />
    </View>
  );

  return (
    <View style={styles.stack}>
      <Text style={styles.title}>Reset your password</Text>
      {!!info && <Text style={styles.notice}>{info}</Text>}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {step === "email" ? (
        <>
          {field("Email", email, setEmail, { keyboardType: "email-address" })}
          {button(busy ? "Sending…" : "Email me a code", sendCode, busy || !/.+@.+\..+/.test(email))}
          {button("I already have a code", () => setStep("code"), busy || !/.+@.+\..+/.test(email), true)}
        </>
      ) : (
        <>
          {field("Email", email, setEmail, { keyboardType: "email-address" })}
          {field("Six-digit code", code, (v: string) => setCode(v.replace(/\D/g, "").slice(0, 6)), { keyboardType: "number-pad" })}
          {field("New password", password, setPassword, { secureTextEntry: true, placeholder: "At least 10 characters" })}
          {button(busy ? "Saving…" : "Set new password", reset, busy || code.length !== 6 || password.length < 10)}
          {button("Send a new code", () => setStep("email"), busy, true)}
        </>
      )}
      {button("Back to sign in", onCancel, busy, true)}
    </View>
  );
}

const styles = StyleSheet.create({
  stack: { gap: 12 },
  title: { fontSize: 20, fontWeight: "600", color: "#261D14" },
  label: { fontSize: 13, fontWeight: "600", color: "#4E4234" },
  input: { borderWidth: 1, borderColor: "#DDD2B8", borderRadius: 12, padding: 14, fontSize: 16, backgroundColor: "#FBF7EC", color: "#261D14" },
  button: { backgroundColor: "#1F3A2A", paddingHorizontal: 20, paddingVertical: 14, borderRadius: 12, alignSelf: "flex-start" },
  quiet: { backgroundColor: "#EBE2CC" },
  buttonText: { color: "#fff", fontSize: 13, fontWeight: "600" },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 14, borderRadius: 12, lineHeight: 22 },
  notice: { backgroundColor: "#EBE2CC", color: "#1F3A2A", padding: 14, borderRadius: 12, lineHeight: 22 },
});
