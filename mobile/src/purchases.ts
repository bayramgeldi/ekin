import { Platform } from "react-native";
import Purchases, { LOG_LEVEL, PurchasesPackage } from "react-native-purchases";

/**
 * Buying Ekin Pro. The store and RevenueCat handle the payment; after a purchase the app asks Ekin's server to check with RevenueCat
 * what was bought (POST /billing/sync), so the server, not the phone, decides who is Pro. RevenueCat's public SDK key is set per
 * platform at build time (EXPO_PUBLIC_REVENUECAT_IOS_KEY / _ANDROID_KEY); without it, or on the web, nothing here is available.
 */
const apiKey = Platform.OS === "ios" ? process.env.EXPO_PUBLIC_REVENUECAT_IOS_KEY : Platform.OS === "android" ? process.env.EXPO_PUBLIC_REVENUECAT_ANDROID_KEY : undefined;

/** The id RevenueCat knows a person by. It must match the server (App\Services\RevenueCat::appUserId). */
export const appUserId = (userId: number) => `ekin_${userId}`;

export const purchasesAvailable = () => Platform.OS !== "web" && !!apiKey;

let sdkConfigured = false;
let currentId: string | null = null;

/** Tell RevenueCat who is signed in. Safe to call on every garden load: it only does work when the person changes. */
export async function startPurchases(userId: number): Promise<void> {
  if (!purchasesAvailable()) return;
  const id = appUserId(userId);
  if (currentId === id) return;
  try {
    if (!sdkConfigured) {
      Purchases.setLogLevel(LOG_LEVEL.WARN);
      Purchases.configure({ apiKey: apiKey as string, appUserID: id });
      sdkConfigured = true;
    } else {
      await Purchases.logIn(id);
    }
    currentId = id;
  } catch {
    // Purchases stay unavailable until the next try; nothing else in the app depends on them.
  }
}

/** Forget the signed-in person (sign out), so the next person on this phone never sees their subscription. */
export async function stopPurchases(): Promise<void> {
  if (!sdkConfigured || currentId === null) return;
  currentId = null;
  try {
    await Purchases.logOut();
  } catch {
    // Already anonymous.
  }
}

/** The subscriptions currently offered, as set up in RevenueCat. Empty when none are available. */
export async function loadPackages(): Promise<PurchasesPackage[]> {
  if (!sdkConfigured) throw new Error("Subscriptions are not ready yet. Please try again in a moment.");
  const offerings = await Purchases.getOfferings();

  return offerings.current?.availablePackages ?? [];
}

/** Buy one. Resolves "cancelled" if the person backed out, which is not an error. */
export async function buyPackage(pkg: PurchasesPackage): Promise<"purchased" | "cancelled"> {
  try {
    await Purchases.purchasePackage(pkg);

    return "purchased";
  } catch (e) {
    if ((e as { userCancelled?: boolean }).userCancelled) return "cancelled";
    throw new Error(e instanceof Error && e.message ? e.message : "The purchase could not be completed.");
  }
}

/** Re-attach purchases made earlier with the same store account (required on every subscription screen). */
export async function restorePurchases(): Promise<void> {
  if (!sdkConfigured) throw new Error("Subscriptions are not ready yet. Please try again in a moment.");
  await Purchases.restorePurchases();
}
