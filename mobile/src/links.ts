import { Linking } from "react-native";

/** Ekin's website. The store listings and the app link to the same privacy and support pages. */
export const SITE = "https://myekin.com";
export const PRIVACY_URL = `${SITE}/privacy`;
export const SUPPORT_URL = `${SITE}/support`;
export const openLink = (url: string) => Linking.openURL(url).catch(() => undefined);
