import * as AppleAuthentication from "expo-apple-authentication";
import * as Crypto from "expo-crypto";
import { OAuthProvider, revokeAccessToken, signInWithCredential, signOut, updateProfile } from "firebase/auth";
import { firebaseAuth, firebaseConfigurationProblem } from "./firebaseAuth";

export type AppleCredential = { idToken: string; authorizationCode: string | null };

export const appleAvailable = async (): Promise<boolean> => !firebaseConfigurationProblem() && (await AppleAuthentication.isAvailableAsync().catch(() => false));

/**
 * Asks Apple for the person's identity, signs in to Firebase with it, and returns a Firebase ID token for Ekin's server (the same kind
 * Google sign-in produces) plus Apple's authorization code, which is needed to revoke the connection when an account is deleted.
 * A random nonce is hashed for Apple and sent raw to Firebase, so a stolen Apple token cannot be replayed.
 */
export async function appleSignIn(): Promise<AppleCredential> {
  const problem = firebaseConfigurationProblem();
  if (problem) throw new Error(problem);
  const rawNonce = Crypto.randomUUID();
  const hashedNonce = await Crypto.digestStringAsync(Crypto.CryptoDigestAlgorithm.SHA256, rawNonce);
  try {
    const apple = await AppleAuthentication.signInAsync({
      requestedScopes: [AppleAuthentication.AppleAuthenticationScope.FULL_NAME, AppleAuthentication.AppleAuthenticationScope.EMAIL],
      nonce: hashedNonce,
    });
    if (!apple.identityToken) throw new Error("Apple did not return an identity token. Please try again.");
    const credential = new OAuthProvider("apple.com").credential({ idToken: apple.identityToken, rawNonce });
    const result = await signInWithCredential(firebaseAuth(), credential);
    // Apple shares the name only the first time, so hand it to Firebase now; the ID token then carries it to the server.
    const name = [apple.fullName?.givenName, apple.fullName?.familyName].filter(Boolean).join(" ").trim();
    if (name && !result.user.displayName) {
      await updateProfile(result.user, { displayName: name });
      return { idToken: await result.user.getIdToken(true), authorizationCode: apple.authorizationCode };
    }
    return { idToken: await result.user.getIdToken(), authorizationCode: apple.authorizationCode };
  } catch (error) {
    if ((error as { code?: string }).code === "ERR_REQUEST_CANCELED") throw new Error("Sign in with Apple was cancelled.");
    throw new Error(error instanceof Error && !("code" in error) ? error.message : "Sign in with Apple failed. Please try again.");
  }
}

export async function revokeApple(authorizationCode: string | null): Promise<void> {
  if (authorizationCode) await revokeAccessToken(firebaseAuth(), authorizationCode);
}

export async function signOutApple(): Promise<void> {
  if (!firebaseConfigurationProblem()) await signOut(firebaseAuth());
}
