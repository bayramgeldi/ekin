import React, { useState } from "react";
import { openLink, PRIVACY_URL, SUPPORT_URL } from "./links";
import { Platform, Pressable, StyleSheet, Text, TextInput, View } from "react-native";

type Props = {
  user: { name: string; email: string; google_linked?: boolean; sign_in_provider?: "google.com" | "apple.com" | null };
  busy: boolean;
  googleProblem: string | null;
  onLinkGoogle: () => void;
  onLinkApple: () => void;
  onSignOut: () => void;
  onSignOutEverywhere: () => void;
  onExport: () => void;
  onDeleteWithPassword: (password: string) => void;
  onDeleteWithGoogle: () => void;
  onDeleteWithApple: () => void;
};

export default function Account({ user, busy, googleProblem, onLinkGoogle, onLinkApple, onSignOut, onSignOutEverywhere, onExport, onDeleteWithPassword, onDeleteWithGoogle, onDeleteWithApple }: Props) {
  const [confirming, setConfirming] = useState(false);
  const [password, setPassword] = useState("");
  const button = (title: string, onPress: () => void, opts: { quiet?: boolean; danger?: boolean; disabled?: boolean } = {}) => (
    <Pressable accessibilityRole="button" disabled={busy || opts.disabled} onPress={onPress}
      style={[styles.button, opts.quiet && styles.quiet, opts.danger && styles.danger, (busy || opts.disabled) && { opacity: 0.5 }]}>
      <Text style={[styles.buttonText, opts.quiet && { color: "#1F3A2A" }]}>{title}</Text>
    </Pressable>
  );
  return (
    <View style={styles.stack}>
      <View style={styles.card}>
        <Text style={styles.heading}>{user.name}</Text>
        <Text style={styles.muted}>{user.email}</Text>
        <Text style={styles.small}>
          {user.sign_in_provider === "apple.com" ? "Sign in with Apple is linked." : user.google_linked ? "Google sign-in is linked." : "No Google or Apple sign-in is linked."}
        </Text>
        {!user.google_linked && button("Link Google account", onLinkGoogle, { quiet: true, disabled: !!googleProblem })}
        {!user.google_linked && Platform.OS === "ios" && button("Link Apple account", onLinkApple, { quiet: true })}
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
        <Text style={styles.small}>Weather lookups use Open-Meteo, maps use Google Maps, sign-in uses Firebase (and Apple, if you choose it), and AI advice and photo checks use Google’s Gemini service: your questions, plant notes and photos are sent to it to write an answer. For planting ideas, an approximate area (about 100 km wide, never your exact location) is shared too. Photos are not kept.</Text>
      </View>
      <View style={styles.card}>
        <Text style={styles.heading}>About Ekin</Text>
        <Text style={styles.link} accessibilityRole="link" onPress={() => openLink(PRIVACY_URL)}>Privacy policy</Text>
        <Text style={styles.link} accessibilityRole="link" onPress={() => openLink(SUPPORT_URL)}>Help and support</Text>
      </View>
      <View style={styles.card}>
        <Text style={styles.heading}>Delete account</Text>
        <Text style={styles.body}>Permanently removes your account, spaces, plants and care history. This cannot be undone. Consider downloading your data first. Deleting your account does not cancel an App Store or Google Play subscription: cancel it there first (Settings, your Apple ID, Subscriptions) so you are not charged again.</Text>
        {!confirming ? (
          button("Delete my account…", () => setConfirming(true), { danger: true })
        ) : (
          <View style={{ gap: 10 }}>
            <Text style={styles.label}>Confirm it is you</Text>
            <TextInput accessibilityLabel="Password" style={styles.input} value={password} onChangeText={setPassword} secureTextEntry placeholder="Your password" autoCapitalize="none" />
            {button("Permanently delete with password", () => onDeleteWithPassword(password), { danger: true, disabled: password.length === 0 })}
            {user.sign_in_provider === "apple.com"
              ? button("Confirm with Apple and delete", onDeleteWithApple, { danger: true })
              : !!user.google_linked && button("Confirm with Google and delete", onDeleteWithGoogle, { danger: true, disabled: !!googleProblem })}
            {button("Cancel", () => { setConfirming(false); setPassword(""); }, { quiet: true })}
          </View>
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  stack: { gap: 16 },
  heroTitle: { fontSize: 32, fontWeight: "600", letterSpacing: -1, color: "#261D14" },
  card: { padding: 20, borderWidth: 1, borderColor: "#DDD2B8", borderRadius: 18, backgroundColor: "#fff", gap: 10 },
  heading: { fontSize: 18, fontWeight: "600", color: "#261D14" },
  body: { fontSize: 15, lineHeight: 23, color: "#4E4234" },
  link: { fontSize: 16, fontWeight: "600", color: "#1F3A2A", textDecorationLine: "underline", paddingVertical: 4 },
  muted: { fontSize: 14, color: "#7C6D58" },
  small: { fontSize: 12, lineHeight: 18, color: "#7C6D58" },
  label: { fontSize: 13, fontWeight: "600", color: "#4E4234" },
  input: { borderWidth: 1, borderColor: "#DDD2B8", borderRadius: 12, padding: 14, fontSize: 16, backgroundColor: "#FBF7EC", color: "#261D14" },
  button: { backgroundColor: "#1F3A2A", paddingHorizontal: 20, paddingVertical: 14, borderRadius: 12, alignSelf: "flex-start" },
  quiet: { backgroundColor: "#EBE2CC" },
  danger: { backgroundColor: "#A8412A" },
  buttonText: { color: "#fff", fontSize: 13, fontWeight: "600" },
});
