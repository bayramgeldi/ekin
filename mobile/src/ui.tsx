import React from "react";
import { Animated, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Text, View } from "react-native";
import { useEffect, useRef } from "react";
import { Ionicons } from "@expo/vector-icons";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import * as Haptics from "expo-haptics";

export const colors = {
  ink: "#233b2a",
  green: "#35573d",
  greenSoft: "#e7eedc",
  muted: "#6f7a69",
  line: "#e3e8da",
  bg: "#f6f7f0",
  card: "#ffffff",
  danger: "#a33126",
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

/** Bottom tab bar that respects the home indicator, like a native app. */
export function TabBar<K extends string>({ tabs, active, onChange }: { tabs: TabItem<K>[]; active: K | null; onChange: (key: K) => void }) {
  const insets = useSafeAreaInsets();
  return (
    <View style={[styles.tabBar, { paddingBottom: Math.max(insets.bottom, 8) }]} accessibilityRole="tablist">
      {tabs.map((tab) => {
        const selected = tab.key === active;
        return (
          <Pressable
            key={tab.key}
            accessibilityRole="tab"
            accessibilityLabel={tab.label}
            accessibilityState={{ selected }}
            onPress={() => { tap(); onChange(tab.key); }}
            style={styles.tab}
          >
            <View>
              <Ionicons name={selected ? tab.iconActive : tab.icon} size={25} color={selected ? colors.green : "#8b9484"} />
              {!!tab.badge && (
                <View style={styles.badge}><Text style={styles.badgeText}>{tab.badge > 9 ? "9+" : tab.badge}</Text></View>
              )}
            </View>
            <Text style={[styles.tabLabel, selected && { color: colors.green, fontWeight: "700" }]}>{tab.label}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

/** Large-title header below the status bar, with an optional back control and one action on the right. */
export function ScreenHeader({ title, subtitle, onBack, backLabel = "Back", right }: {
  title: string;
  subtitle?: string;
  onBack?: () => void;
  backLabel?: string;
  right?: React.ReactNode;
}) {
  const insets = useSafeAreaInsets();
  return (
    <View style={[styles.header, { paddingTop: insets.top + 10 }]}>
      <View style={styles.headerRow}>
        {onBack ? (
          <Pressable accessibilityRole="button" onPress={() => { tap(); onBack(); }} hitSlop={12} style={styles.back}>
            <Ionicons name="chevron-back" size={22} color={colors.green} />
            <Text style={styles.backText}>{backLabel}</Text>
          </Pressable>
        ) : (
          <Text style={styles.brand}>Ekin</Text>
        )}
        <View>{right}</View>
      </View>
      <Text style={styles.largeTitle}>{title}</Text>
      {!!subtitle && <Text style={styles.subtitle}>{subtitle}</Text>}
    </View>
  );
}

export function RoundButton({ icon, label, onPress }: { icon: IconName; label: string; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={() => { tap(); onPress(); }} hitSlop={8}
      style={({ pressed }) => [styles.round, pressed && { opacity: 0.7 }]}>
      <Ionicons name={icon} size={24} color="#fff" />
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

/** Tappable list row with a leading emoji badge and a chevron. */
export function ListRow({ icon, title, subtitle, meta, onPress }: { icon: string; title: string; subtitle?: string; meta?: string; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" onPress={() => { tap(); onPress(); }} style={({ pressed }) => [styles.row, pressed && { backgroundColor: "#f2f5ea" }]}>
      <View style={styles.rowIcon}><Text style={{ fontSize: 26 }}>{icon}</Text></View>
      <View style={{ flex: 1, gap: 2 }}>
        <Text style={styles.rowTitle} numberOfLines={1}>{title}</Text>
        {!!subtitle && <Text style={styles.rowSub} numberOfLines={1}>{subtitle}</Text>}
        {!!meta && <Text style={styles.rowMeta} numberOfLines={1}>{meta}</Text>}
      </View>
      <Ionicons name="chevron-forward" size={18} color="#b4bbab" />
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
  return <Animated.View style={{ height, width, borderRadius: radius, backgroundColor: "#e3e9d8", opacity }} />;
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
  tabBar: { flexDirection: "row", backgroundColor: "#fdfdf9", borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: "#d9dfcf", paddingTop: 8 },
  tab: { flex: 1, alignItems: "center", gap: 3, minHeight: 48, justifyContent: "center" },
  tabLabel: { fontSize: 11, color: "#8b9484", fontWeight: "500" },
  badge: { position: "absolute", top: -4, right: -10, minWidth: 17, height: 17, borderRadius: 9, backgroundColor: "#c2542f", alignItems: "center", justifyContent: "center", paddingHorizontal: 4 },
  badgeText: { color: "#fff", fontSize: 10, fontWeight: "700" },
  header: { paddingHorizontal: 20, paddingBottom: 10, backgroundColor: colors.bg, gap: 2 },
  headerRow: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", minHeight: 40 },
  brand: { fontSize: 15, fontWeight: "800", color: colors.green, letterSpacing: 0.4 },
  back: { flexDirection: "row", alignItems: "center", marginLeft: -6 },
  backText: { fontSize: 16, color: colors.green },
  largeTitle: { fontSize: 32, fontWeight: "800", letterSpacing: -0.8, color: colors.ink },
  subtitle: { fontSize: 14, lineHeight: 20, color: colors.muted, marginTop: 2 },
  round: { width: 42, height: 42, borderRadius: 21, backgroundColor: colors.green, alignItems: "center", justifyContent: "center" },
  sheet: { flex: 1, backgroundColor: colors.bg },
  sheetHeader: { flexDirection: "row", alignItems: "center", justifyContent: "space-between", paddingHorizontal: 18, paddingVertical: 16, backgroundColor: "#fdfdf9", borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: "#d9dfcf" },
  sheetTitle: { flex: 1, textAlign: "center", fontSize: 17, fontWeight: "700", color: colors.ink },
  sheetSide: { fontSize: 16, color: colors.green },
  sheetAction: { fontWeight: "700" },
  sheetBody: { padding: 20, paddingBottom: 60, gap: 14 },
  segmented: { flexDirection: "row", backgroundColor: "#e4e9db", borderRadius: 12, padding: 3 },
  segment: { flex: 1, minHeight: 38, alignItems: "center", justifyContent: "center", borderRadius: 10 },
  segmentOn: { backgroundColor: "#fff", shadowColor: "#000", shadowOpacity: 0.08, shadowRadius: 3, shadowOffset: { width: 0, height: 1 }, elevation: 1 },
  segmentText: { fontSize: 14, fontWeight: "600", color: colors.muted },
  group: { backgroundColor: colors.card, borderRadius: 18, overflow: "hidden" },
  separated: { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: "#e1e6d7" },
  row: { flexDirection: "row", alignItems: "center", gap: 14, paddingHorizontal: 14, paddingVertical: 12, minHeight: 68 },
  rowIcon: { width: 48, height: 48, borderRadius: 14, backgroundColor: colors.greenSoft, alignItems: "center", justifyContent: "center" },
  rowTitle: { fontSize: 16, fontWeight: "700", color: colors.ink },
  rowSub: { fontSize: 13, color: colors.muted },
  rowMeta: { fontSize: 12, color: "#8b9484" },
});
