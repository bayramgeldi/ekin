import { GoogleAuthProvider, signInWithCredential, signOut } from "firebase/auth";
import { firebaseAuth, googleConfigurationProblem } from "./firebaseAuth";

export async function googleIdToken(): Promise<string> {
  const problem = googleConfigurationProblem();
  if (problem) throw new Error(problem);
  // Import on demand so the app and password login still open in Expo Go.
  const { GoogleSignin, isSuccessResponse, statusCodes } = await import("@react-native-google-signin/google-signin");
  GoogleSignin.configure({ webClientId: process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID, iosClientId: process.env.EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID });
  try {
    await GoogleSignin.hasPlayServices({ showPlayServicesUpdateDialog: true });
    const response = await GoogleSignin.signIn();
    if (!isSuccessResponse(response)) throw new Error("Google sign-in was cancelled.");
    if (!response.data.idToken) throw new Error("Google did not return an identity token. Check the OAuth client configuration.");
    const result = await signInWithCredential(firebaseAuth(), GoogleAuthProvider.credential(response.data.idToken));
    return await result.user.getIdToken();
  } catch (error) {
    if ((error as { code?: string }).code === statusCodes.SIGN_IN_CANCELLED) throw new Error("Google sign-in was cancelled.");
    throw new Error(error instanceof Error && !('code' in error) ? error.message : "Google sign-in failed. Check the native OAuth configuration and try again.");
  }
}
export async function signOutGoogle(): Promise<void> {
  if (!googleConfigurationProblem()) {
    await signOut(firebaseAuth());
    const { GoogleSignin } = await import("@react-native-google-signin/google-signin");
    await GoogleSignin.signOut();
  }
}
