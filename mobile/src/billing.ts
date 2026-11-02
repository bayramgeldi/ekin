/**
 * What the Ekin Pro screen shows for the subscriptions the store offers, as plain logic so it can be tested without a phone. The prices
 * and trial lengths always come from the store (through RevenueCat); nothing here invents a price.
 */

export type StoreIntro = { price: number; priceString: string; cycles: number; periodUnit: string; periodNumberOfUnits: number };
export type StorePackage = {
  identifier: string;
  packageType: string;
  product: { title: string; priceString: string; price: number; currencyCode: string; introPrice?: StoreIntro | null };
};
export type PlanOption = {
  id: string;
  kind: "monthly" | "annual" | "other";
  title: string;
  /** The store's own formatted price, such as "€4.99". */
  price: string;
  /** "per month" or "per year" (or the store's title for anything else). */
  period: string;
  /** For a yearly plan: what it comes to each month, such as "€3.33 a month". */
  perMonth: string | null;
  /** For a yearly plan next to a monthly one: "Save 33%". */
  savings: string | null;
  /** "7-day free trial" when the store gives one. */
  trial: string | null;
};

/** Apple's standard licence agreement, which applies unless a developer supplies its own. Required to be linked on a subscription screen. */
export const TERMS_URL = "https://www.apple.com/legal/internet-services/itunes/dev/stdeula/";

export function formatMoney(amount: number, currency: string): string {
  try {
    return new Intl.NumberFormat(undefined, { style: "currency", currency }).format(amount);
  } catch {
    return `${amount.toFixed(2)} ${currency}`;
  }
}

/** A free introductory offer, in words: "7-day free trial". Paid introductory prices are not shown as trials. */
export function trialText(intro: StoreIntro | null | undefined): string | null {
  if (!intro || intro.price !== 0) return null;
  const units = Math.max(1, intro.periodNumberOfUnits) * Math.max(1, intro.cycles);
  const unit = intro.periodUnit.toLowerCase();
  if (unit === "day") return `${units}-day free trial`;
  if (unit === "week") return units === 1 ? "1-week free trial" : `${units * 7}-day free trial`;
  if (unit === "month") return `${units}-month free trial`;
  if (unit === "year") return `${units}-year free trial`;
  return null;
}

/** The plans to offer, best deal first: yearly, then monthly, then anything else the store lists. */
export function planOptions(packages: StorePackage[]): PlanOption[] {
  const monthly = packages.find((p) => p.packageType === "MONTHLY");
  const options = packages.map((p): PlanOption => {
    const kind = p.packageType === "ANNUAL" ? "annual" : p.packageType === "MONTHLY" ? "monthly" : "other";
    let perMonth: string | null = null;
    let savings: string | null = null;
    if (kind === "annual" && p.product.price > 0) {
      perMonth = `${formatMoney(p.product.price / 12, p.product.currencyCode)} a month`;
      if (monthly && monthly.product.currencyCode === p.product.currencyCode && monthly.product.price > 0) {
        const percent = Math.round((1 - p.product.price / (monthly.product.price * 12)) * 100);
        if (percent > 0) savings = `Save ${percent}%`;
      }
    }
    return {
      id: p.identifier,
      kind,
      title: kind === "annual" ? "Yearly" : kind === "monthly" ? "Monthly" : p.product.title,
      price: p.product.priceString,
      period: kind === "annual" ? "per year" : kind === "monthly" ? "per month" : "",
      perMonth,
      savings,
      trial: trialText(p.product.introPrice),
    };
  });
  const order = { annual: 0, monthly: 1, other: 2 } as const;

  return options.sort((a, b) => order[a.kind] - order[b.kind]);
}

/** The words the store requires near a subscribe button. */
export function disclosure(platform: "ios" | "android", option?: PlanOption | null): string {
  const price = option ? `${option.price} ${option.period}`.trim() : "the price shown";
  const trial = option?.trial ? `After the ${option.trial.replace(" free trial", "")} free trial, you will be charged ${price}. ` : "";
  if (platform === "android") {
    return `${trial}Your subscription renews automatically at ${price} until you cancel it. Cancel any time in the Google Play Store under Payments and subscriptions; you keep Pro until the end of the period you paid for.`;
  }
  return `${trial}Payment is charged to your Apple ID account at confirmation of purchase. Your subscription renews automatically at ${price} unless you cancel it at least 24 hours before the end of the current period. You can manage or cancel it in Settings, under your Apple ID, then Subscriptions.`;
}

/** Where a person manages or cancels their subscription. */
export const manageUrl = (platform: "ios" | "android") => (platform === "android" ? "https://play.google.com/store/account/subscriptions" : "https://apps.apple.com/account/subscriptions");
