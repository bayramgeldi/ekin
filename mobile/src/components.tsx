import React from "react";
import { Alert, Platform, Pressable, Text, TextInput, View } from "react-native";
import { s } from "./styles";
import { tap } from "./ui";

export const icons: Record<string, string> = {
  basil: "🌿", tomato: "🍅", rosemary: "🌱", lettuce: "🥬", strawberry: "🍓", monstera: "🪴", aloe: "🌵",
  radish: "🌱", spinach: "🥬", chard: "🥬", kale: "🥬", peas: "🫛", bush_beans: "🫘", carrot: "🥕",
  beetroot: "🫜", cucumber: "🥒", zucchini: "🥒", pepper: "🫑", eggplant: "🍆", parsley: "🌿",
  apple: "🍎", pear: "🍐", cherry: "🍒", plum: "🌳", peach: "🍑", apricot: "🍑", fig: "🌳", olive: "🫒", lemon: "🍋", orange: "🍊",
  pomegranate: "🌳", grapevine: "🍇", blueberry: "🫐", raspberry: "🌿", hazelnut: "🌰",
};

// Native alert on phones, window.confirm on the web companion.
export function confirmDelete(title: string, message: string, action = "Delete"): Promise<boolean> {
  if (Platform.OS === "web") return Promise.resolve(window.confirm(`${title}

${message}`));
  return new Promise((resolve) =>
    Alert.alert(
      title,
      message,
      [
        { text: "Cancel", style: "cancel", onPress: () => resolve(false) },
        { text: action, style: "destructive", onPress: () => resolve(true) },
      ],
      { cancelable: true, onDismiss: () => resolve(false) },
    ),
  );
}
export const REMINDER_HOURS = [7, 8, 9, 10, 12, 18, 20];
export const hourLabel = (h: number) => `${String(h).padStart(2, "0")}:00`;
export const today = () => new Date().toISOString().slice(0, 10);
export function Button({
  title,
  onPress,
  secondary = false,
  disabled = false,
}: {
  title: string;
  onPress: () => void;
  secondary?: boolean;
  disabled?: boolean;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      disabled={disabled}
      onPress={() => {
        tap();
        onPress();
      }}
      style={({ pressed }) => [
        s.button,
        secondary && s.secondary,
        disabled && { opacity: 0.5 },
        pressed && { opacity: 0.8 },
      ]}
    >
      <Text style={[s.buttonText, secondary && { color: "#31523d" }]}>
        {title}
      </Text>
    </Pressable>
  );
}
export function Field({
  label,
  value,
  onChange,
  secure = false,
  placeholder = "",
  numeric = false,
}: {
  label: string;
  value: string;
  onChange: (v: string) => void;
  secure?: boolean;
  placeholder?: string;
  numeric?: boolean;
}) {
  return (
    <View style={{ gap: 6, marginBottom: 14 }}>
      <Text style={s.label}>{label}</Text>
      <TextInput
        accessibilityLabel={label}
        style={s.input}
        value={value}
        onChangeText={onChange}
        secureTextEntry={secure}
        placeholder={placeholder}
        autoCapitalize="none"
        keyboardType={numeric ? "numbers-and-punctuation" : "default"}
      />
    </View>
  );
}
export function Choices({
  values,
  labels,
  value,
  onChange,
}: {
  values: string[];
  labels?: Record<string, string>;
  value: string;
  onChange: (v: string) => void;
}) {
  return (
    <View style={s.wrap}>
      {values.map((v) => (
        <Pressable
          accessibilityRole="button"
          key={v}
          onPress={() => {
            tap();
            onChange(v);
          }}
          style={[s.chip, value === v && s.chipActive]}
        >
          <Text style={{ color: value === v ? "#fff" : "#31523d", fontSize: 15, fontWeight: "600" }}>
            {labels?.[v] ?? v}
          </Text>
        </Pressable>
      ))}
    </View>
  );
}

