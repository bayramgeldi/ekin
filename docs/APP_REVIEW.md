# App Review notes (App Store Connect)

Paste the text below into App Store Connect, App Review Information, Notes. Fill in the two bracketed values first. Create a demo account in the app on a production build, confirm its email, and make sure it is **not** Pro (the reviewer should see the free plan and the purchase screen).

## Notes to paste

```
Ekin is a plant-care app: reminders for watering and feeding, a care journal, and optional AI help.

Sign-in: email and password, Sign in with Apple, or Google. Demo account for review:
  Email: [demo email]
  Password: [demo password]

Subscriptions (auto-renewing, "Ekin Pro"):
  Open the Account tab, then tap "See Ekin Pro". The screen shows the plans with prices from the App Store, the renewal and cancellation wording, links to the Terms of Use (Apple standard EULA) and Privacy Policy, and a Restore purchases button. Purchases use Apple in-app purchase through RevenueCat; the server confirms each purchase with RevenueCat before unlocking Pro.
  Free plan: 20 AI uses a month. Pro: 200 AI uses a month. Reminders, care rules, the guided plant checker and the journal are free and do not need a subscription.

AI features send plant questions and, only when the user chooses to check or identify a plant, a photo to our AI provider. Photos are analysed and not stored.

Account deletion: Account tab, "Delete account" (permanently removes the account and data). Deleting the account does not cancel a subscription; the screen tells the user to cancel it in Settings first.

Privacy policy: https://myekin.com/privacy    Support: https://myekin.com/support
```

## Before you submit

- [ ] Both subscriptions are in one subscription group, with a display name, description, price and a **review screenshot** (a screenshot of the Ekin Pro screen from the TestFlight build).
- [ ] The subscriptions are attached to the app version you submit (App Store Connect, the version page, In-App Purchases and Subscriptions: add them). Apple reviews them together with the first build that uses them.
- [ ] App Privacy answers match [the privacy policy](../api/resources/legal/privacy.md): email address and user ID (account), purchases (subscriptions, through RevenueCat), photos (only when the person sends one to the AI), and diagnostics if you add error tracking. None is used for tracking.
- [ ] Privacy Policy URL and Support URL are set on the app page.
- [ ] Terms of Use: either keep the default Apple standard EULA (what the app links to) or add your own in the app description.
- [ ] Paid Apps Agreement is Active, and the sandbox purchase worked in TestFlight ([DEVICE_TESTING.md](DEVICE_TESTING.md) section 11).
- [ ] The demo account works on the production build and is not Pro.
