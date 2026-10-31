// Sign in with Apple exists only on iOS. Android and the web get these stand-ins, so shared code never has to check the platform.
export type AppleCredential = { idToken: string; authorizationCode: string | null };

export const appleAvailable = async (): Promise<boolean> => false;
export async function appleSignIn(): Promise<AppleCredential> {
  throw new Error("Sign in with Apple is only available on iPhone and iPad.");
}
/** Tells Apple that this app no longer has access to the person's Apple sign-in (required when an account is deleted). */
export async function revokeApple(_authorizationCode: string | null): Promise<void> {}
export async function signOutApple(): Promise<void> {}
