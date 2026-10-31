import React, { useEffect, useState } from "react";
import { View } from "react-native";
import * as AppleAuthentication from "expo-apple-authentication";
import { appleAvailable } from "./appleAuth.ios";

/** Apple's own "Continue with Apple" button, which its design rules ask apps to use. Hidden where Sign in with Apple is not available. */
export default function AppleButton({ onPress, disabled = false }: { onPress: () => void; disabled?: boolean }) {
  const [available, setAvailable] = useState(false);
  useEffect(() => {
    appleAvailable().then(setAvailable);
  }, []);
  if (!available) return null;
  return (
    <View style={{ opacity: disabled ? 0.5 : 1 }} pointerEvents={disabled ? "none" : "auto"}>
      <AppleAuthentication.AppleAuthenticationButton
        buttonType={AppleAuthentication.AppleAuthenticationButtonType.CONTINUE}
        buttonStyle={AppleAuthentication.AppleAuthenticationButtonStyle.BLACK}
        cornerRadius={999}
        style={{ width: "100%", height: 50 }}
        onPress={onPress}
      />
    </View>
  );
}
