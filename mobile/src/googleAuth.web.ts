import { GoogleAuthProvider, browserPopupRedirectResolver, signInWithPopup, signOut } from "firebase/auth";
import { firebaseAuth, googleConfigurationProblem } from "./firebaseAuth";

export async function googleIdToken(): Promise<string> {
  const problem = googleConfigurationProblem();
  if (problem) throw new Error(problem);
  const provider = new GoogleAuthProvider();
  provider.setCustomParameters({ prompt: "select_account" });
  try {
    const result = await signInWithPopup(firebaseAuth(), provider, browserPopupRedirectResolver);
    return await result.user.getIdToken();
  } catch (error) {
    const code = (error as { code?: string }).code;
    if (code === "auth/popup-closed-by-user" || code === "auth/cancelled-popup-request") throw new Error("Google sign-in was cancelled.");
    if (code === "auth/unauthorized-domain") throw new Error("This website is not yet authorized for Google sign-in.");
    throw new Error("Google sign-in failed. Please try again.");
  }
}
export async function signOutGoogle(): Promise<void> {
  if (!googleConfigurationProblem()) await signOut(firebaseAuth());
}
