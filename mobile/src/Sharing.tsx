import React, { useCallback, useEffect, useState } from "react";
import { Share, StyleSheet, Text, TextInput, View } from "react-native";
import { api, Members, Space } from "./api";
import { Button, confirmDelete } from "./components";
import { SkeletonRows } from "./ui";

/** Who shares a growing space, with invitation codes for the owner and a Leave button for members. */
export function SharingPanel({ space, meId, onChanged }: { space: Space; meId?: number; onChanged: () => void }) {
  const [data, setData] = useState<Members | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [fresh, setFresh] = useState<{ code: string; expires_at: string } | null>(null);

  const load = useCallback(async () => {
    try {
      setData(await api<Members>(`/spaces/${space.id}/members`));
      setError("");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not load the people in this space.");
    }
  }, [space.id]);
  useEffect(() => {
    load();
  }, [load]);

  async function act(action: () => Promise<unknown>) {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      await action();
      await load();
      onChanged();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  }
  const invite = () =>
    act(async () => {
      const created = await api<{ code: string; expires_at: string }>(`/spaces/${space.id}/invites`, {});
      setFresh(created);
      await Share.share({ message: `Join my “${space.name}” garden on Ekin with this code: ${created.code}. It works once and expires in 7 days.` }).catch(() => {});
    });
  const revoke = (code: string) => act(() => api(`/spaces/${space.id}/invites/${code}`, undefined, "DELETE"));
  async function remove(userId: number, name: string, self: boolean) {
    const ok = await confirmDelete(self ? "Leave this space?" : `Remove ${name}?`, self ? "You will no longer see these plants or get their reminders." : `${name} will no longer see these plants.`, self ? "Leave" : "Remove");
    if (ok) await act(() => api(`/spaces/${space.id}/members/${userId}`, undefined, "DELETE"));
  }

  if (!data) return error ? <Text style={styles.error}>{error}</Text> : <SkeletonRows count={2} />;
  const owner = data.role === "owner";
  return (
    <View style={{ gap: 12 }}>
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      <Text style={styles.heading}>People in this space</Text>
      <View style={styles.person}>
        <Text style={styles.name}>{data.owner.name}</Text>
        <Text style={styles.role}>Owner</Text>
      </View>
      {data.members.map((member) => (
        <View key={member.id} style={styles.person}>
          <Text style={styles.name}>{member.name}</Text>
          {owner ? (
            <Button secondary disabled={busy} title="Remove" onPress={() => remove(member.id, member.name, false)} />
          ) : member.id === meId ? (
            <Button secondary disabled={busy} title="Leave" onPress={() => remove(member.id, member.name, true)} />
          ) : (
            <Text style={styles.role}>Member</Text>
          )}
        </View>
      ))}
      {!data.members.length && <Text style={styles.muted}>Nobody else yet.</Text>}
      {owner ? (
        <>
          <Text style={styles.muted}>Members can see this space, complete checks, add plants and write journal entries. Only you can change or delete the space.</Text>
          <Button disabled={busy} title="Invite someone" onPress={invite} />
          {fresh && (
            <View style={styles.code}>
              <Text style={styles.codeLabel}>New invitation code</Text>
              <Text accessibilityLabel={`Invitation code ${fresh.code.split("").join(" ")}`} selectable style={styles.codeText}>{fresh.code}</Text>
              <Text style={styles.muted}>Works once, valid for 7 days.</Text>
            </View>
          )}
          {data.invites.length > 0 && <Text style={styles.heading}>Open invitations</Text>}
          {data.invites.map((item) => (
            <View key={item.code} style={styles.person}>
              <View>
                <Text style={styles.name} selectable>{item.code}</Text>
                <Text style={styles.muted}>Expires {new Date(item.expires_at).toLocaleDateString()}</Text>
              </View>
              <Button secondary disabled={busy} title="Revoke" onPress={() => revoke(item.code)} />
            </View>
          ))}
        </>
      ) : (
        <Text style={styles.muted}>You joined this space with an invitation. Only {data.owner.name} can change it.</Text>
      )}
    </View>
  );
}

/** Enter an invitation code someone shared to join their growing space. */
export function JoinSpace({ onJoined }: { onJoined: (spaceName: string) => void }) {
  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function join() {
    if (busy || !code.trim()) return;
    setBusy(true);
    setError("");
    try {
      const result = await api<{ space: { id: number; name: string } }>("/invites/redeem", { code: code.trim() });
      setCode("");
      onJoined(result.space.name);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not join with that code.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <View style={{ gap: 10 }}>
      <Text style={styles.heading}>Join someone’s space</Text>
      <Text style={styles.muted}>Enter the invitation code they shared with you.</Text>
      <TextInput accessibilityLabel="Invitation code" style={styles.input} value={code} onChangeText={(v) => setCode(v.toUpperCase())} placeholder="e.g. K7MQ4XPA" autoCapitalize="characters" autoCorrect={false} maxLength={20} />
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      <Button disabled={busy || !code.trim()} title={busy ? "Joining…" : "Join space"} onPress={join} />
    </View>
  );
}

const styles = StyleSheet.create({
  heading: { fontSize: 17, fontWeight: "700", color: "#261D14" },
  person: { flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12, backgroundColor: "#FBF7EC", borderRadius: 14, paddingHorizontal: 14, paddingVertical: 10, minHeight: 56 },
  name: { fontSize: 15, fontWeight: "600", color: "#261D14" },
  role: { fontSize: 12, color: "#7C6D58", fontWeight: "600" },
  muted: { fontSize: 13, color: "#7C6D58", lineHeight: 19 },
  error: { backgroundColor: "#F8E1D6", color: "#A8412A", padding: 12, borderRadius: 12, lineHeight: 21 },
  code: { backgroundColor: "#EBE2CC", borderRadius: 16, padding: 16, alignItems: "center", gap: 4 },
  codeLabel: { fontSize: 12, fontWeight: "700", letterSpacing: 1, color: "#6B7F45", textTransform: "uppercase" },
  codeText: { fontSize: 30, fontWeight: "800", letterSpacing: 4, color: "#261D14" },
  input: { borderWidth: 1, borderColor: "#DDD2B8", borderRadius: 14, paddingHorizontal: 15, paddingVertical: 13, minHeight: 50, fontSize: 18, letterSpacing: 2, color: "#261D14", backgroundColor: "#fff" },
});
