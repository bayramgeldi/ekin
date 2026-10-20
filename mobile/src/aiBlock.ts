/**
 * Why AI was not used: "verify" (the account has no confirmed email or Google sign-in yet) or "limit" (this month's free
 * allowance is used up, so the paywall applies). The API reports it in an X-Ai-Block header, or in the final event of a
 * streamed answer; the app listens here and shows the matching prompt instead of just a plainer answer.
 */
export type AiBlock = "verify" | "limit";
type Listener = (reason: AiBlock) => void;

const listeners = new Set<Listener>();
let lastShown = 0;

export function onAiBlock(listener: Listener) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

/** Tell the app AI was refused. Repeats within a minute are ignored so one busy screen never stacks prompts. */
export function notifyAiBlock(reason: unknown, force = false) {
  if (reason !== "verify" && reason !== "limit") return;
  if (!force && Date.now() - lastShown < 60000) return;
  lastShown = Date.now();
  listeners.forEach((l) => l(reason));
}

/** Open the paywall from a button (Account), regardless of the usage left. */
export const openPaywall = () => notifyAiBlock("limit", true);
