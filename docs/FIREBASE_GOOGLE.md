# Firebase Google login and Maps

Ekin uses the Firebase JavaScript SDK on web and Expo, native Google Sign-In on Android/iOS, and Google Maps for plot outlines. Laravel verifies Firebase ID tokens and issues the existing Ekin session token. Existing password accounts must sign in first and use **Link Google account**; matching email alone never links an account.

## Server

Keep the Firebase service-account JSON outside `api/` and out of Git. Set `FIREBASE_CREDENTIALS_FILE` in the root `.env` to its local path. Compose mounts it as a read-only secret. Never put it in an `EXPO_PUBLIC_` variable. The API migration adds a nullable Firebase identity without changing garden records.

## Client configuration

Copy the settings in `mobile/.env.example` into `mobile/.env`. Firebase web API key, auth domain, project ID and app ID are public client configuration. They do not replace server authorization or key restrictions.

Enable Google in Firebase Authentication's sign-in providers. Add localhost and deployed web domains to Authentication's authorized domains. Supply the Google web OAuth client ID and an iOS OAuth client ID registered for `com.myekin.app`. Configure Android OAuth with package `com.ekin.app` and the signing certificate SHA-1 for each development/production build. The iOS URL scheme is derived from the iOS client ID.

The optional `scripts/firebase-setup.mjs <service-account-file> --register` registers Ekin web/iOS/Android apps and saves public configuration locally. It does not enable the Google provider or billing. Generated Firebase configuration files are ignored by Git.

## Google Maps

In Google Cloud, configure billing and enable Maps JavaScript API, Maps SDK for Android and Maps SDK for iOS. Provide separate keys through `EXPO_PUBLIC_GOOGLE_MAPS_WEB_KEY`, `EXPO_PUBLIC_GOOGLE_MAPS_ANDROID_KEY` and `EXPO_PUBLIC_GOOGLE_MAPS_IOS_KEY`. Restrict each key to its API and application: web referrers, Android package/signing certificate, or iOS bundle ID. These keys are bundled in the client; restrictions are essential.

Changing native keys or OAuth configuration requires rebuilding the native application. Missing configuration displays setup guidance while password login remains available.

## Native builds

Native Google login and Google Maps on iOS require an Expo development build rather than Expo Go. Configure EAS and signing credentials, then run `eas build --profile development --platform ios` (or `android`). Install that build and run `npx expo start --dev-client` in `mobile/`. Web uses `npx expo start --web` and Firebase's Google popup flow.

## Verification

Backend tests cover verified Google identities, invalid/revoked/disabled tokens, explicit linking and account isolation. Run the guarded PostgreSQL suite, `npm run typecheck`, `npx expo install --check`, and Expo exports for web/iOS/Android. UI tests are intentionally not run. A successful Google login and map rendering still require configured provider/OAuth clients, restricted Maps keys and user/device verification.
