import React, { useState } from "react";
import { Pressable, StyleSheet, Text, TextInput, View } from "react-native";

type Props = {
  user: { name: string; email: string; google_linked?: boolean };
  busy: boolean;
  googleProblem: string | null;
  onLinkGoogle: () => void;
  onSignOut: () => void;
  onSignOutEverywhere: () => void;
  onExport: () => void;
  onDeleteWithPassword: (password: string) => void;
  onDeleteWithGoogle: () => void;
};

export default function Account({ user, busy, googleProblem, onLinkGoogle, onSignOut, onSignOutEverywhere, onExport, onDeleteWithPassword, onDeleteWithGoogle }: Props) {
  const [confirming, setConfirming] = useState(false);
  const [password, setPassword] = useState("");
  const button = (title: string, onPress: () => void, opts: { quiet?: boolean; danger?: boolean; disabled?: boolean } = {}) => (
    <Pressable accessibilityRole="button" disabled={busy || opts.disabled} onPress={onPress}
      style={[styles.button, opts.quiet && styles.quiet, opts.danger && styles.danger, (busy || opts.disabled) && { opacity: 0.5 }]}>
      <Text style={[styles.buttonText, opts.quiet && { color: "#31523d" }]}>{title}</Text>
    </Pressable>
  );
  return (
    <View style={styles.stack}>
      <View style={styles.card}>
        <Text style={styles.heading}>{user.name}</Text>
        <Text style={styles.muted}>{user.email}</Text>
        <Text style={styles.small}>{user.google_linked ? "Google sign-in is linked." : "Google sign-in is not linked."}</Text>
        {!user.google_linked && button("Link Google account", onLinkGoogle, { quiet: true, disabled: !!googleProblem })}
        {!user.google_linked && !!googleProblem && <Text style={styles.small}>{googleProblem}</Text>}
      </View>
      <View style={styles.card}>
        <Text style={styles.heading}>Sessions</Text>
        {button("Sign out", onSignOut, { quiet: true })}
        <Text style={styles.body}>Signed in on a lost or shared device? Sign out of every device at once.</Text>
        {button("Sign out everywhere", onSignOutEverywhere, { quiet: true })}
      </View>
      <View style={styles.card}>
        <Text style={styles.heading}>Your data</Text>
        <Text style={styles.body}>Download your spaces, plants, care history and settings as a JSON file.</Text>
        {button("Download my data", onExport, { quiet: true })}
        <Text style={styles.small}>Weather lookups use Open-Meteo, maps use Google Maps, sign-in uses Firebase, and AI advice and photo checks use Google’s Gemini service: your questions, plant notes and photos are sent to it to write an answer. For planting ideas, an approximate area (about 100 km wide, never your exact location) is shared too. Photos are not kept.</Text>
      </View>
      <View style={styles.card}>
        <Text style={styles.heading}>Delete account</Text>
        <Text style={styles.body}>Permanently removes your account, spaces, plants and care history. This cannot be undone. Consider downloading your data first.</Text>
        {!confirming ? (
          button("Delete my account…", () => setConfirming(true), { danger: true })
        ) : (
          <View style={{ gap: 10 }}>
            <Text style={styles.label}>Confirm it is you</Text>
            <TextInput accessibilityLabel="Password" style={styles.input} value={password} onChangeText={setPassword} secureTextEntry placeholder="Your password" autoCapitalize="none" />
            {button("Permanently delete with password", () => onDeleteWithPassword(password), { danger: true, disabled: password.length === 0 })}
            {!!user.google_linked && button("Confirm with Google and delete", onDeleteWithGoogle, { danger: true, disabled: !!googleProblem })}
            {button("Cancel", () => { setConfirming(false); setPassword(""); }, { quiet: true })}
          </View>
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  stack: { gap: 16 },
  heroTitle: { fontSize: 32, fontWeight: "600", letterSpacing: -1, color: "#263e2c" },
  card: { padding: 20, borderWidth: 1, borderColor: "#e0e5d8", borderRadius: 18, backgroundColor: "#fff", gap: 10 },
  heading: { fontSize: 18, fontWeight: "600", color: "#2c4432" },
  body: { fontSize: 15, lineHeight: 23, color: "#41513d" },
  muted: { fontSize: 14, color: "#727d6e" },
  small: { fontSize: 12, lineHeight: 18, color: "#77806f" },
  label: { fontSize: 13, fontWeight: "600", color: "#40513b" },
  input: { borderWidth: 1, borderColor: "#dbe1d4", borderRadius: 12, padding: 14, fontSize: 16, backgroundColor: "#fafbf6", color: "#2c4432" },
  button: { backgroundColor: "#35573d", paddingHorizontal: 20, paddingVertical: 14, borderRadius: 12, alignSelf: "flex-start" },
  quiet: { backgroundColor: "#edf1e7" },
  danger: { backgroundColor: "#a33126" },
  buttonText: { color: "#fff", fontSize: 13, fontWeight: "600" },
});
