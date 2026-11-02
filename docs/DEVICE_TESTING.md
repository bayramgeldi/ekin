# Real-device test checklist

Nothing in the app has been run on a phone yet except through the web companion, so this is where the surprises are. Work through it on at least one iPhone and one Android phone if you can. For each line write Pass, Fail or Skip, and for a Fail note what you saw (a screenshot helps). Send me the Fail lines and I will fix them.

## Setup (once)

1. Start the stack on your computer: `docker compose up -d`.
2. Put your computer's LAN address in `mobile/.env`: `EXPO_PUBLIC_API_URL=http://<your-computer-ip>:8000/api` (Android emulator: `http://10.0.2.2:8000/api`). The phone and the computer must be on the same Wi-Fi, and the computer's firewall must allow port 8000 and the Expo port (8081).
3. Native apps are not affected by CORS, so nothing else is needed in the root `.env` for the phone (CORS only matters for the web companion).
4. Start Expo from `mobile`: `npm run start`, scan the QR code with Expo Go (or the Camera app on iPhone).
5. For the Pro paywall test set `ENTITLEMENT_DEV_UNLOCK=true` in the root `.env` and run `docker compose up -d api`.
6. Confirmation codes are printed in the API log until email delivery is set up: `docker compose logs -f api`.

Known limits of Expo Go: remote push notifications and in-app purchases cannot be tested in it; use a development build for those. Local reminders do work.

## 1. First launch and sign-up

- [ ] The app opens without a red error screen and shows the welcome screen.
- [ ] Onboarding: answer the space questions; each option's icon shows (no emoji, no blank squares).
- [ ] The "What you can grow" step lists plants with pictures. Pictures may first show a leaf icon and then a drawing: that is expected.
- [ ] Create an account with email and password. Keyboard does not hide the fields; the Return key moves or submits sensibly.
- [ ] Sign out and sign back in. Close the app completely, reopen: you stay signed in.
- [ ] Google sign-in (if configured): completes and returns to the app.

## 2. Garden, plants and spaces

- [ ] Add a space (pot, indoor). Add a plant from the list. The plant shows a picture and a next check date.
- [ ] Pull to refresh works and does not flicker.
- [ ] Open a plant: the detail sheet scrolls fully, including near the bottom, and the keyboard never covers a field.
- [ ] Edit a plant (rename, change the planted date), then delete it; the Undo banner appears and Undo restores it.
- [ ] Add an outdoor space with your location ("Use my current location" asks for permission and fills the coordinates). Deny the permission once and check the message is clear.
- [ ] Draw a plot on the map (if a Google Maps key is set): taps add corners, Clear outline works.

## 3. Care, reminders and events

- [ ] Care tab: mark a soil check Dry, Damp and Wet on different plants; the next check moves.
- [ ] Notification permission prompt appears in context (not at launch) and works when allowed. Deny it once and check the explanation.
- [ ] "Enable or refresh reminders" schedules local reminders; one fires at the chosen hour (set it a few minutes ahead to test).
- [ ] Tapping a reminder opens the right plant or screen.
- [ ] Event list for a plant shows icons (water drop, scissors, weather) and the advice text.

## 4. Photos (camera and library)

- [ ] Plant form: "Add it from a photo". The first time, the consent text appears; accept.
- [ ] "Take a photo" asks for camera permission; "Choose a photo" asks for photo access. Denying shows a clear message and the app stays usable.
- [ ] Photo of a real houseplant: candidates appear with confidence labels; choosing one fills the name and plant type; an AI-estimated care card appears when it is not a built-in plant.
- [ ] Photo of something that is not a plant: a clear "no plant visible" message.
- [ ] A large photo (a recent one from the camera roll) uploads without timing out; a HEIC photo works.
- [ ] Helper > Photo tab: take or choose a photo, press "Check this photo": text streams in word by word; Stop works.
- [ ] Airplane mode during an upload shows a clear network message, not a crash.

## 5. AI features, streaming and limits

- [ ] Helper > Ask: the answer streams in; the text has no stray `**` or `#` marks.
- [ ] Guided check: "Explain with AI" streams a summary into the card.
- [ ] Grow > Find plants: results appear, with "More ideas for your area" when AI is allowed.
- [ ] With an unconfirmed account: AI features fall back to plain rules and a "Confirm your account" sheet appears once.
- [ ] Confirm the email (code from the API log): AI works straight away. Account shows "Free plan: x of 20".
- [ ] Use up the free allowance (lower `AI_FREE_MONTHLY_ALLOWANCE` to 3 to test quickly): the paywall sheet appears; "Test: unlock Pro without paying" works and the allowance rises; switching back works.
- [ ] Account > "See Ekin Pro" opens the paywall; "Not now" closes it without leftovers on screen.
- [ ] Sheets that open on top of other sheets (paywall over a plant sheet) show correctly on iOS and Android.

## 6. Pictures and icons

- [ ] Plant lists, plant sheets, the calendar and onboarding show drawn pictures after a few seconds; leaf icons are only a short-lived stand-in.
- [ ] Turn on airplane mode, restart the app: previously drawn pictures still show.
- [ ] An AI-estimated plant: "Correct this estimate" saves and the next check date changes; "Redraw the picture" replaces the picture.

## 7. Sharing (needs two phones or two accounts)

- [ ] Owner creates an invite code; the second person redeems it and sees the shared space.
- [ ] A member can complete checks; the owner sees who did it.
- [ ] Owner removes the member; the space disappears for them after refresh.

## 8. Offline and errors

- [ ] Airplane mode with the app closed, then open it: the last garden shows with an offline banner.
- [ ] Back online: the banner goes away after refresh.
- [ ] Stop the API (`docker compose stop api`): every screen shows a plain message, not a blank screen or a crash. Start it again.

## 9. Account

- [ ] Download my data works (or opens a share sheet).
- [ ] Preferences: weekly summary and planting ideas switches persist after restart.
- [ ] Sign out everywhere, then try an old session: it returns to the sign-in screen.
- [ ] Delete account with a disposable account: it asks for confirmation and returns to the welcome screen.

## 10. Look and feel

- [ ] No text is cut off on a small phone and on a large one; the tab bar clears the home indicator.
- [ ] Rotate the phone: nothing breaks (landscape does not have to be pretty).
- [ ] Increase the system text size: layouts still fit and buttons are still tappable.
- [ ] Dark mode on the phone: the app stays readable (it does not have a dark theme yet).
- [ ] Back gesture or button on Android closes sheets before leaving the screen.

## 11. Subscriptions (TestFlight with a sandbox tester)

- [ ] Account, "See Ekin Pro" opens the Ekin Pro screen with real prices from the store (not placeholders).
- [ ] Yearly shows its monthly equivalent and the saving; a free trial, if you set one up, is shown in words.
- [ ] The wording under the button mentions the price, automatic renewal and where to cancel; Terms of Use and Privacy open.
- [ ] Subscribing with the sandbox tester: the sheet confirms "Welcome to Ekin Pro", the allowance in Account rises, AI works past the old limit.
- [ ] Backing out of the payment sheet shows no error.
- [ ] Sign out and sign in as someone else on the same phone: they are not Pro.
- [ ] Delete the app, reinstall, sign in, Restore purchases: Pro returns. Restore with nothing bought says so plainly.
- [ ] "Manage subscription" opens the Apple subscriptions page.
- [ ] After the sandbox period ends or you cancel, the plan returns to free (the admin panel shows it too).

## Results

| Section | Device and OS | Pass | Fail | Notes |
| --- | --- | --- | --- | --- |
| 1 First launch | | | | |
| 2 Garden | | | | |
| 3 Care | | | | |
| 4 Photos | | | | |
| 5 AI and limits | | | | |
| 6 Pictures | | | | |
| 7 Sharing | | | | |
| 8 Offline | | | | |
| 9 Account | | | | |
| 10 Look and feel | | | | |
