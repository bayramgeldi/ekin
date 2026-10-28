import React from "react";
import { Animated, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Text, View } from "react-native";
import { useEffect, useRef } from "react";
import { Ionicons } from "@expo/vector-icons";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import * as Haptics from "expo-haptics";
import { palette as p, radius, serif } from "./theme";

export const colors = {
  ink: p.ink,
  green: p.forest,
  greenSoft: p.sunk,
  muted: p.muted,
  line: p.line,
  bg: p.paper,
  card: p.surface,
  danger: p.clay,
};

// Light haptics on phones; harmless no-ops on the web or when the device does not support them.
export const tap = () => {
  if (Platform.OS !== "web") Haptics.selectionAsync().catch(() => {});
};
export const success = () => {
  if (Platform.OS !== "web") Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success).catch(() => {});
};

type IconName = React.ComponentProps<typeof Ionicons>["name"];
export type TabItem<K extends string> = { key: K; label: string; icon: IconName; iconActive: IconName; badge?: number };

/** Floating pill tab bar that sits above the home indicator. The active tab grows a marigold label. */
export function TabBar<K extends string>({ tabs, active, onChange }: { tabs: TabItem<K>[]; active: K | null; onChange: (key: K) => void }) {
  const insets = useSafeAreaInsets();
  return (
    <View pointerEvents="box-none" style={[styles.tabWrap, { paddingBottom: Math.max(insets.bottom, 10) }]}>
      <View style={styles.tabBar} accessibilityRole="tablist">
        {tabs.map((tab) => {
          const selected = tab.key === active;
          return (
            <Pressable
              key={tab.key}
              accessibilityRole="tab"
              accessibilityLabel={tab.label}
              accessibilityState={{ selected }}
              onPress={() => { tap(); onChange(tab.key); }}
              style={[styles.tab, selected && styles.tabOn]}
            >
              <View>
                <Ionicons name={selected ? tab.iconActive : tab.icon} size={22} color={selected ? p.forest : "#B9C9B6"} />
                {!!tab.badge && (
                  <View style={styles.badge}><Text style={styles.badgeText}>{tab.badge > 9 ? "9+" : tab.badge}</Text></View>
                )}
              </View>
              {selected && <Text style={styles.tabLabel}>{tab.label}</Text>}
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

/** Large-title header below the status bar, with an optional back control and one action on the right. */
export function ScreenHeader({ title, subtitle, onBack, backLabel = "Back", right, eyebrow }: {
  title: string;
  subtitle?: string;
  onBack?: () => void;
  backLabel?: string;
  right?: React.ReactNode;
  eyebrow?: string;
}) {
  const insets = useSafeAreaInsets();
  return (
    <View style={[styles.header, { paddingTop: insets.top + 10 }]}>
      <View style={styles.headerRow}>
        {onBack ? (
          <Pressable accessibilityRole="button" onPress={() => { tap(); onBack(); }} hitSlop={12} style={styles.back}>
            <Ionicons name="chevron-back" size={20} color={p.forest} />
            <Text style={styles.backText}>{backLabel}</Text>
          </Pressable>
        ) : (
          <Text style={styles.brand}>Ekin</Text>
        )}
        <View>{right}</View>
      </View>
      {!!eyebrow && <Text style={styles.eyebrow}>{eyebrow}</Text>}
      <Text style={styles.largeTitle}>{title}</Text>
      {!!subtitle && <Text style={styles.subtitle}>{subtitle}</Text>}
    </View>
  );
}

export function RoundButton({ icon, label, onPress }: { icon: IconName; label: string; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={() => { tap(); onPress(); }} hitSlop={8}
      style={({ pressed }) => [styles.round, pressed && { opacity: 0.7 }]}>
      <Ionicons name={icon} size={24} color={p.forest} />
    </Pressable>
  );
}

/** Full-height sheet that slides up (page sheet on iOS) with Cancel on the left and the main action on the right. */
export function Sheet({ visible, title, onClose, action, closeLabel = "Cancel", children }: {
  visible: boolean;
  title: string;
  onClose: () => void;
  action?: { label: string; onPress: () => void; disabled?: boolean };
  closeLabel?: string;
  children: React.ReactNode;
}) {
  return (
    <Modal visible={visible} animationType="slide" presentationStyle="pageSheet" onRequestClose={onClose}>
      <View style={styles.sheet}>
        <View style={styles.sheetHeader}>
          <Pressable accessibilityRole="button" onPress={onClose} hitSlop={10} style={{ minWidth: 70 }}>
            <Text style={styles.sheetSide}>{closeLabel}</Text>
          </Pressable>
          <Text style={styles.sheetTitle} numberOfLines={1}>{title}</Text>
          <View style={{ minWidth: 70, alignItems: "flex-end" }}>
            {action && (
              <Pressable accessibilityRole="button" disabled={action.disabled} onPress={() => { tap(); action.onPress(); }} hitSlop={10}>
                <Text style={[styles.sheetSide, styles.sheetAction, action.disabled && { opacity: 0.35 }]}>{action.label}</Text>
              </Pressable>
            )}
          </View>
        </View>
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === "ios" ? "padding" : undefined}>
          <ScrollView contentContainerStyle={styles.sheetBody} keyboardShouldPersistTaps="handled" keyboardDismissMode="interactive">
            {children}
          </ScrollView>
        </KeyboardAvoidingView>
      </View>
    </Modal>
  );
}

/** Tappable list row with a leading icon badge and a chevron. */
export function ListRow({ icon, title, subtitle, meta, onPress }: { icon: React.ReactNode; title: string; subtitle?: string; meta?: string; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" onPress={() => { tap(); onPress(); }} style={({ pressed }) => [styles.row, pressed && { backgroundColor: "#FBF7EC" }]}>
      <View style={styles.rowIcon}>{icon}</View>
      <View style={{ flex: 1, gap: 2 }}>
        <Text style={styles.rowTitle} numberOfLines={1}>{title}</Text>
        {!!subtitle && <Text style={styles.rowSub} numberOfLines={1}>{subtitle}</Text>}
        {!!meta && <Text style={styles.rowMeta} numberOfLines={1}>{meta}</Text>}
      </View>
      <Ionicons name="chevron-forward" size={18} color={p.faint} />
    </Pressable>
  );
}

/** Two or three options in a rounded track, like the segmented controls in native apps. */
export function Segmented<K extends string>({ options, value, onChange }: { options: { key: K; label: string }[]; value: K; onChange: (key: K) => void }) {
  return (
    <View style={styles.segmented} accessibilityRole="tablist">
      {options.map((option) => (
        <Pressable
          key={option.key}
          accessibilityRole="tab"
          accessibilityState={{ selected: value === option.key }}
          onPress={() => { tap(); onChange(option.key); }}
          style={[styles.segment, value === option.key && styles.segmentOn]}
        >
          <Text style={[styles.segmentText, value === option.key && { color: colors.ink }]}>{option.label}</Text>
        </Pressable>
      ))}
    </View>
  );
}

/** A softly pulsing placeholder shown while content loads, so screens never sit blank. */
export function Skeleton({ height = 16, width = "100%", radius = 8 }: { height?: number; width?: number | `${number}%`; radius?: number }) {
  const opacity = useRef(new Animated.Value(0.45)).current;
  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, { toValue: 1, duration: 700, useNativeDriver: true }),
        Animated.timing(opacity, { toValue: 0.45, duration: 700, useNativeDriver: true }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [opacity]);
  return <Animated.View style={{ height, width, borderRadius: radius, backgroundColor: p.sunk, opacity }} />;
}

/** Several skeleton rows, for lists that are still loading. */
export function SkeletonRows({ count = 3 }: { count?: number }) {
  return (
    <View style={{ gap: 12 }} accessibilityLabel="Loading">
      {Array.from({ length: count }, (_, i) => (
        <View key={i} style={{ flexDirection: "row", gap: 12, alignItems: "center" }}>
          <Skeleton width={48} height={48} radius={14} />
          <View style={{ flex: 1, gap: 8 }}>
            <Skeleton height={14} width="60%" />
            <Skeleton height={12} width="85%" />
          </View>
        </View>
      ))}
    </View>
  );
}

/** Rounded group of rows separated by hairlines, like an iOS inset list. */
export function Group({ children }: { children: React.ReactNode }) {
  const items = React.Children.toArray(children);
  return (
    <View style={styles.group}>
      {items.map((child, index) => (
        <View key={index} style={index > 0 ? styles.separated : undefined}>{child}</View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  tabWrap: { position: "absolute", left: 0, right: 0, bottom: 0, alignItems: "center", paddingHorizontal: 16 },
  tabBar: { flexDirection: "row", alignItems: "center", gap: 4, backgroundColor: p.forest, borderRadius: radius.pill, padding: 6, maxWidth: 440, width: "100%", justifyContent: "space-between", shadowColor: "#1b130a", shadowOpacity: 0.28, shadowRadius: 18, shadowOffset: { width: 0, height: 8 }, elevation: 10 },
  tab: { flexDirection: "row", alignItems: "center", gap: 7, minHeight: 46, minWidth: 46, paddingHorizontal: 13, justifyContent: "center", borderRadius: radius.pill },
  tabOn: { backgroundColor: p.marigold },
  tabLabel: { fontSize: 13, color: p.forest, fontWeight: "800" },
  badge: { position: "absolute", top: -6, right: -9, minWidth: 17, height: 17, borderRadius: 9, backgroundColor: p.clay, alignItems: "center", justifyContent: "center", paddingHorizontal: 4, borderWidth: 1.5, borderColor: p.forest },
  badgeText: { color: "#fff", fontSize: 10, fontWeight: "700" },
  header: { paddingHorizontal: 22, paddingBottom: 12, backgroundColor: p.paper, gap: 2 },
  headerRow: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", minHeight: 40 },
  brand: { fontSize: 22, fontFamily: serif, fontStyle: "italic", fontWeight: "700", color: p.forest, letterSpacing: -0.3 },
  eyebrow: { fontSize: 11, fontWeight: "700", letterSpacing: 1.8, color: p.muted, textTransform: "uppercase", marginTop: 6 },
  back: { flexDirection: "row", alignItems: "center", marginLeft: -6 },
  backText: { fontSize: 15, color: p.forest, fontWeight: "600" },
  largeTitle: { fontSize: 34, fontFamily: serif, fontWeight: "600", letterSpacing: -1, color: p.ink, lineHeight: 40, marginTop: 2 },
  subtitle: { fontSize: 14, lineHeight: 20, color: p.muted, marginTop: 4 },
  round: { width: 44, height: 44, borderRadius: 22, backgroundColor: p.marigold, alignItems: "center", justifyContent: "center" },
  sheet: { flex: 1, backgroundColor: p.paper },
  sheetHeader: { flexDirection: "row", alignItems: "center", justifyContent: "space-between", paddingHorizontal: 18, paddingVertical: 16, backgroundColor: p.paper, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: p.line },
  sheetTitle: { flex: 1, textAlign: "center", fontSize: 18, fontFamily: serif, fontWeight: "600", color: p.ink },
  sheetSide: { fontSize: 16, color: p.muted },
  sheetAction: { fontWeight: "800", color: p.forest },
  sheetBody: { padding: 20, paddingBottom: 60, gap: 14 },
  segmented: { flexDirection: "row", backgroundColor: p.sunk, borderRadius: radius.pill, padding: 4 },
  segment: { flex: 1, minHeight: 38, alignItems: "center", justifyContent: "center", borderRadius: radius.pill },
  segmentOn: { backgroundColor: p.surface, shadowColor: "#3b2a14", shadowOpacity: 0.12, shadowRadius: 4, shadowOffset: { width: 0, height: 1 }, elevation: 1 },
  segmentText: { fontSize: 14, fontWeight: "700", color: p.muted },
  group: { backgroundColor: p.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: p.line, overflow: "hidden" },
  separated: { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: p.line },
  row: { flexDirection: "row", alignItems: "center", gap: 14, paddingHorizontal: 14, paddingVertical: 12, minHeight: 72 },
  rowIcon: { width: 52, height: 52, borderRadius: 26, backgroundColor: p.sunk, alignItems: "center", justifyContent: "center" },
  rowTitle: { fontSize: 17, fontFamily: serif, fontWeight: "600", color: p.ink },
  rowSub: { fontSize: 13, color: p.ink2 },
  rowMeta: { fontSize: 12, color: p.muted },
});
