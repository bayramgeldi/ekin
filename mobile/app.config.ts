import type { ConfigContext, ExpoConfig } from "expo/config";

export default ({ config }: ConfigContext): ExpoConfig => {
  const plugins = [...(config.plugins || [])];
  const iosClientId = process.env.EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID;
  const iosScheme = process.env.GOOGLE_IOS_URL_SCHEME || (iosClientId?.endsWith(".apps.googleusercontent.com")
    ? "com.googleusercontent.apps." + iosClientId.slice(0, -".apps.googleusercontent.com".length) : undefined);
  if (iosScheme) plugins.push(["@react-native-google-signin/google-signin", { iosUrlScheme: iosScheme }]);
  const androidKey = process.env.EXPO_PUBLIC_GOOGLE_MAPS_ANDROID_KEY;
  const iosKey = process.env.EXPO_PUBLIC_GOOGLE_MAPS_IOS_KEY;
  if (androidKey || iosKey) plugins.push(["react-native-maps", { androidGoogleMapsApiKey: androidKey, iosGoogleMapsApiKey: iosKey }]);
  return { ...config, name: "Ekin", slug: "ekin", scheme: "ekin", plugins };
};
