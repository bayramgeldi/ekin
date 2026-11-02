# Deploying the Ekin API on Hetzner with Coolify

This guide takes you from an empty Hetzner account to the API running at `https://api.myekin.com`, with the scheduler, PostgreSQL, backups and the first checks. It was written against the production image in this repository, which was built and run locally (migrations, streaming, preflight checks, icon drawing) before this guide was written. The Coolify screens were not available to test, so menu names may differ slightly between Coolify versions; the settings themselves are what matter.

## What gets deployed

```
Phone app  ──HTTPS──►  Cloudflare DNS  ──►  Hetzner server
                                              └─ Coolify proxy (Caddy/Traefik, HTTPS certificates)
                                                    ├─ api        FrankenPHP serving Laravel on port 8080
                                                    ├─ scheduler  same image, `php artisan schedule:work` (push reminders)
                                                    └─ PostgreSQL 17 (Coolify database resource, scheduled backups to S3)
Outside services: Gemini (AI), Open-Meteo (weather), Firebase (Google sign-in), Expo (push), your mail provider
```

Files in this repository that matter:

| File | What it is |
| --- | --- |
| `api/Dockerfile.prod` | The production image: FrankenPHP, no dev packages, runs as a normal user, health check on `/up` |
| `api/docker/Caddyfile`, `php-prod.ini` | Web server and PHP settings (no response compression and no output buffering, so streamed AI answers arrive word by word) |
| `api/docker/entrypoint-prod.sh` | Caches config and routes, optionally migrates, runs `php artisan ekin:check`, then starts the process |
| `.env.production.example` | Every setting, with comments |
| `compose.prod.yaml` | The same layout as one Docker Compose file (quick staging, or a local production test) |
| `php artisan ekin:check` | A preflight that lists what is missing or unsafe; run after every deploy |

## 0. Before you start

- [ ] Domain `myekin.com` registered and on Cloudflare DNS.
- [ ] A Hetzner Cloud account.
- [ ] A Resend account with `myekin.com` added and verified (its SPF and DKIM records in Cloudflare, set to DNS only) and an API key with sending access. Set `MAIL_MAILER=resend` and `RESEND_API_KEY`; any SMTP provider also works (`MAIL_MAILER=smtp` plus host and credentials). Confirmation codes need this: AI is locked behind a confirmed email.
- [ ] Firebase service-account JSON (Google sign-in and account deletion), kept out of the repository.
- [ ] A paid-tier Google AI (Gemini) key and a Google Cloud budget alert.
- [ ] An S3-compatible bucket for database backups (Hetzner Object Storage or Backblaze B2) and its access keys.
- [ ] An Expo account and access token (push notifications).
- [ ] The repository on GitHub, with this code on `main`.

## 1. The server

1. Hetzner Cloud: new project `ekin`, new server `ekin-prod`.
   - Type **CPX22** (2 vCPU, 4 GB RAM) while Coolify runs on the same machine. A 2 GB machine is tight because Coolify itself needs about 1 GB.
   - Location Falkenstein, Nuremberg or Helsinki. Image Ubuntu 24.04. Add your SSH public key. Turn on **Backups**.
2. Hetzner **Firewall**: inbound TCP 22 (restrict to your own IP if it is stable), 80 and 443. Nothing else. Attach it to the server.
3. Note the server's public IPv4 address.
4. Log in once as root and secure the box:
   ```bash
   apt update && apt -y upgrade
   adduser deploy && usermod -aG sudo deploy
   rsync --archive --chown=deploy:deploy ~/.ssh /home/deploy
   # /etc/ssh/sshd_config: PermitRootLogin no, PasswordAuthentication no  (then: systemctl restart ssh)
   apt -y install unattended-upgrades fail2ban
   ```
   Leave `ufw` off: Docker manages its own rules and the Hetzner firewall already limits the ports.

## 2. Cloudflare DNS

Add these records for `myekin.com`:

| Type | Name | Content | Proxy status |
| --- | --- | --- | --- |
| A | `coolify` | server IPv4 | **DNS only** (grey cloud) |
| A | `api` | server IPv4 | **DNS only** (grey cloud) at first |

Keep both grey until everything works: Coolify obtains Let's Encrypt certificates over plain HTTP validation, and the orange proxy interferes with that. Turning the proxy on later is covered in section 8.

## 3. Install Coolify

1. As the `deploy` user, run the install command from the official Coolify docs (it installs Docker and Coolify). Do not copy install commands from anywhere else.
2. Open `http://<server-ip>:8000` **once**, create the admin account with a strong, unique password and turn on two-factor authentication. (Port 8000 is not in the Hetzner firewall, so reach it with an SSH tunnel: `ssh -L 8000:localhost:8000 deploy@<ip>` and open `http://localhost:8000`.)
3. Settings → set the instance domain to `https://coolify.myekin.com`. Coolify then gets HTTPS for its own panel. After that works, use only the domain.
4. Add your S3-compatible storage (Storages → Add) for backups.
5. Connect GitHub (Sources) so Coolify can pull the repository and redeploy on push.

## 4. Create the resources

Create one project `Ekin` with a `production` environment, then:

### 4a. PostgreSQL

New resource → Database → **PostgreSQL 17**. Name it `ekin-db`. Database `ekin`, user `ekin`, a long random password. Keep it internal (no public port). Turn on **scheduled backups** to your S3 storage (daily, keep about 14), and run one backup manually. Copy the database's **internal hostname** from its page: that is your `DB_HOST`.

### 4b. The API (web)

New resource → Application → your GitHub repository, branch `main`.
- Build pack: **Dockerfile**. Base directory `/api`. Dockerfile location `/Dockerfile.prod`.
- Port: **8080**. Domain: `https://api.myekin.com`.
- Health check: path `/up`.
- Environment variables: everything in `.env.production.example`, filled in. Mark secrets as secret. `RUN_MIGRATIONS=true` on this app only. Generate `APP_KEY` once:
  ```bash
  docker compose exec api php artisan key:generate --show   # from your development stack; it only prints a value
  ```

  Keep that value forever and back it up. Losing it signs everyone out.
- Firebase file: Storages / Persistent storage → add a **file mount**: destination `/run/secrets/firebase-admin`, content = the service-account JSON. Then `FIREBASE_CREDENTIALS=/run/secrets/firebase-admin`.

### 4c. The scheduler

Same repository, base directory and Dockerfile as the API, but:
- **No domain, no exposed port.**
- Start command: `php artisan schedule:work`
- **Same** environment variables, but `RUN_MIGRATIONS=false`.
- Same Firebase file mount.
- Turn the health check **off**: the image's check probes the web port, which the scheduler does not serve.

The scheduler sends push reminders every five minutes and prunes old tokens daily. If it is not running, nobody gets reminders.

### The compose alternative

For a quick staging copy, create one **Docker Compose** resource from `compose.prod.yaml` instead (it contains the API, scheduler and PostgreSQL). Give the `api` service the domain on port 8080. Its database has no managed backups, so for production use 4a to 4c.

### 4d. The website (privacy policy and support pages)

The same API app also serves Ekin's public pages, so the App Store and Play Store listings can use `https://myekin.com/privacy` and `https://myekin.com/support`.
- In the API application's **Domains**, list all three, comma separated: `https://api.myekin.com,https://myekin.com,https://www.myekin.com`.
- Cloudflare DNS: an **A** record for `@` (the apex) and for `www`, both pointing to the server IPv4, **DNS only** until certificates are issued (as in section 2).
- `SITE_HOSTS` (default `myekin.com,www.myekin.com`) decides which hosts show the landing page at `/`; `api.myekin.com` keeps its JSON note. `SUPPORT_EMAIL` is the contact address printed on both pages.
- Check: `curl -s https://myekin.com/privacy | head` shows the policy, and `curl -s https://myekin.com/` the landing page.
- The pages are part of the API app. If you ever want them to stay up while the API is down, host the same text as a static site (for example on Cloudflare Pages) and point the store listings there instead.

## 5. First deploy and checks

1. Deploy the database, then the API, then the scheduler.
2. Open the API's deployment log. You should see config, routes and events cached, migrations running, and the **preflight table**. Every line should say `ok`; a `warn` tells you exactly what to set. Set `PREFLIGHT_STRICT=true` later to make a critical problem stop the start.
3. From your computer:
   ```bash
   curl https://api.myekin.com/up                     # 200
   curl https://api.myekin.com/                       # {"application":"Ekin",...}
   curl -i https://api.myekin.com/api/catalogue       # 401 (needs sign-in): proves routing and HTTPS work
   ```
4. In the app (a build pointing at the production URL, section 9): register, confirm the email (the code arrives by email), add a plant, ask the helper something and watch the answer stream in, open the plant list and see pictures appear.
5. In Coolify, open the scheduler's logs. Every five minutes it should run `ekin:send-reminders`.
6. Run the preflight by hand any time: `docker exec <api container> php artisan ekin:check`.

## 6. Backups and restoring

- **Daily:** the scheduled Coolify backup to S3 (4a). **Weekly:** a Hetzner server backup is already on.
- **Test a restore before you need one.** Download a backup and restore it into a throwaway database:
  ```bash
  createdb ekin_restore_test
  pg_restore --no-owner -d ekin_restore_test ekin-backup.dump
  psql ekin_restore_test -c "select count(*) from users"
  dropdb ekin_restore_test
  ```
- **Restore for real:** stop the API and scheduler in Coolify, restore into the production database (`pg_restore --clean --if-exists --no-owner -d ekin <file>`), start the API (migrations bring it up to date), then the scheduler.
- **Before any deploy that includes a migration:** take a manual backup first. Migrations only move forward.

## 7. Updating and rolling back

- Push to `main` and redeploy in Coolify (or turn on auto-deploy). Migrations run on the API's start; the scheduler picks up the new image when it restarts.
- A bad code deploy: in Coolify, redeploy the previous successful deployment of both the API and the scheduler.
- A bad migration: restore the backup you took before deploying, then redeploy the old code.

## 8. Cloudflare proxy (optional, later)

Turn the `api` record orange once all checks pass if you want Cloudflare's DDoS protection and caching of static assets (the API itself should not be cached).
- SSL/TLS mode: **Full (strict)**.
- Streaming answers work through the proxy, but Cloudflare closes a connection that sends nothing for about 100 seconds. Our AI limit is 40 seconds, so this is fine. Re-run the streaming check from section 5 after switching.
- Keep `coolify.myekin.com` grey, or restrict it with Cloudflare Access.
- Rate limits: with the proxy on, the real client address arrives in the `CF-Connecting-IP` header and Laravel's forwarded headers; `TRUSTED_PROXIES=*` handles the usual case. Check the limits still count per client, not per Cloudflare address.

## 9. Pointing the app at production

`mobile/eas.json` already sets `EXPO_PUBLIC_API_URL=https://api.myekin.com/api` for the `preview` and `production` profiles. For each build you also need:
- Apple and Google developer accounts and the app identifiers (iOS bundle ID `com.myekin.app`, Android package `com.ekin.app`; `com.ekin.app` was already taken by another developer on Apple's side).
- Firebase files (`google-services.json`, `GoogleService-Info.plist`) and the Google sign-in client ids as EAS secrets or local files that are not committed.
- Expo push credentials created through EAS (`eas credentials`).
- The Google Maps keys for the map screens.
Then `eas build --profile preview --platform all` for a test build.

## 10. Security checklist

- [ ] `APP_DEBUG=false`, `APP_ENV=production` (the preflight checks both).
- [ ] `ENTITLEMENT_DEV_UNLOCK=false` (the app also ignores it in production).
- [ ] Hetzner firewall allows only 22, 80, 443; SSH is key-only; root login is off.
- [ ] Coolify admin has two-factor authentication; its panel is only on its HTTPS domain.
- [ ] No secrets in the repository: the `.env` files and the Firebase JSON are ignored by git (check with `git status` before every push).
- [ ] Database not exposed publicly; strong password.
- [ ] Google Cloud budget alert and `AI_DAILY_CALL_CAP` set.
- [ ] An uptime monitor on `https://api.myekin.com/up` (Coolify has a one-click Uptime Kuma), and an alert on the log line `ai.daily_cap_reached`.
- [ ] Backups restored successfully at least once.

## 11. The admin panel (Filament)

A back office for you: who is using Ekin, plans, AI use and cost, plant pictures and an audit log. It is off until you turn it on, it needs a confirmed email plus an authenticator app for every admin, and it should live on its own host.

**What you can do in it**
- **Dashboard:** people, sign-ups, confirmed accounts, Pro plans, plants, spaces; today's AI calls against the daily cap, whether AI is on, this month's uses and tokens; charts of sign-ups, AI use per day and AI use by feature.
- **Users:** search and filter (plan, unconfirmed, Google, admins); see plan, AI use this month, counts; grant Pro for 30, 90 or 365 days, end Pro, confirm an email by hand, delete an account (needs a typed reason; removes everything, including the Google identity).
- **Plants and spaces:** read only. Notes, coordinates, passwords and photos are never shown.
- **AI use:** every charged AI call (feature, uses, tokens; never the question or the answer), with filters and totals.
- **Plant pictures:** see every AI-drawn picture, redraw one or delete it so it is drawn again.
- **Audit log:** every admin action, with who, what, to whom and when (also written to the server log as `admin.action`).
- It cannot make anyone an admin: that is only possible on the server with `php artisan ekin:make-admin`.

**Turn it on**
1. Cloudflare DNS: add an `A` record `admin` for `myekin.com` pointing to the server (DNS only at first).
2. Coolify: on the **API application**, add `https://admin.myekin.com` as a second domain (domains are comma separated; both go to port 8080).
3. API application variables (and the same on the scheduler, which ignores them):
   ```
   ADMIN_ENABLED=true
   ADMIN_DOMAIN=admin.myekin.com
   SESSION_DRIVER=database
   SESSION_LIFETIME=120
   SESSION_SECURE_COOKIE=true
   ```
   With `ADMIN_DOMAIN` set the panel answers only on that host; `https://api.myekin.com/admin` returns 404.
4. Redeploy the API. In the log the preflight table must show "Admin sessions are lasting", "Admin panel has its own host" and "Session cookie is secure" as `ok`.
5. Make yourself an admin. Register in the app with the email you want and confirm it, then run in Coolify's **Terminal** for the API application:
   ```bash
   php artisan ekin:make-admin you@myekin.com
   ```
   (No account yet? `php artisan ekin:make-admin you@myekin.com --create` asks for a password of at least 12 characters and creates a confirmed admin.) To remove admin access later add `--revoke`.
6. Open `https://admin.myekin.com`, sign in with that email and password, and set up the authenticator app when asked (scan the QR code, save the recovery codes somewhere safe). Every later sign-in asks for the six-digit code.

**Lock it down further (recommended)**
- Put `admin.myekin.com` behind **Cloudflare Access** (free for small teams): only your Google account or email may even reach the sign-in page.
- Turn the orange proxy on for it and keep SSL mode **Full (strict)**.
- Admin cookies last `SESSION_LIFETIME` minutes (120 by default); lower it if you like.
- If you lose your authenticator and recovery codes: on the server clear the secret with `php artisan tinker` (`User::where('email','you@myekin.com')->first()->forceFill(['app_authentication_secret'=>null,'app_authentication_recovery_codes'=>null])->save();`) and set it up again at the next sign-in.

## Gemini (AI)

1. **Create the key** in Google AI Studio (aistudio.google.com/apikey). Choose or create a Google Cloud project for Ekin and **enable billing on it**: the paid tier is what keeps your users' text and photos out of Google's product improvement. Free-tier content may be used by Google.
2. **Limit the key** (Google Cloud console → APIs and services → Credentials → the key): under API restrictions allow only **Generative Language API**. Set a **budget alert** (Billing → Budgets and alerts) at a low amount; it only notifies, so keep `AI_DAILY_CALL_CAP` set too.
3. **Variables** on the API application (and the scheduler, which does not call the AI itself):
   ```
   AI_API_KEY=<the key, as a secret>
   AI_BASE_URL=https://generativelanguage.googleapis.com/v1beta/openai
   AI_MODEL=gemini-3.1-flash-lite
   AI_ICON_MODEL=gemini-3.6-flash
   AI_REASONING=minimal
   AI_ENABLED=true
   AI_DAILY_CALL_CAP=3000
   AI_REQUIRE_VERIFIED=true
   AI_FREE_MONTHLY_ALLOWANCE=20
   AI_MONTHLY_ALLOWANCE=200
   ```
4. **Redeploy**, then in the API application's Terminal run:
   ```bash
   php artisan ekin:ai-test --image
   ```
   It shows the settings (key masked), makes one tiny real call to the text model and, with `--image`, to the icon model, and prints the provider's error with a hint if one fails (a rejected key, a retired model name, a quota limit). A call costs a fraction of a cent.
5. In the app: confirm an email, ask the helper something (the answer streams in), and watch the plant pictures appear.
6. Model names change: Google retires older models. If `ekin:ai-test` says "model name was not found", set `AI_MODEL` / `AI_ICON_MODEL` to a current model name and redeploy. The admin dashboard shows today's calls against the cap and whether AI is on.

## Subscriptions (RevenueCat, App Store and Google Play)

Ekin Pro is sold through the stores, because Apple and Google require their own in-app purchase for digital subscriptions in a phone app. RevenueCat sits between the stores and the server: the app buys through it, and the server asks RevenueCat what a person has bought. The server never trusts the app or the webhook body.

**1. App Store Connect** (do this first, Apple takes time)
- Accept the **Paid Apps Agreement** and add your bank and tax details (Business). Without it, products cannot be sold even in TestFlight.
- App → Monetization → Subscriptions: create a **subscription group** (for example "Ekin Pro") and two subscriptions in it, for example `ekin_pro_monthly` and `ekin_pro_yearly`, with prices, a localised display name and description, and a review screenshot of the Ekin Pro screen. Decide on an optional free trial (introductory offer) here; the app shows exactly what the store returns.
- Developer portal → Identifiers → your app id: check **In-App Purchase** is enabled.
- Users and Access → Sandbox: create a **sandbox tester** to try purchases in TestFlight without paying.

**2. RevenueCat** (app.revenuecat.com)
- Create a project, add an **App Store** app with bundle id `com.myekin.app`, and connect it to App Store Connect (an in-app purchase key from App Store Connect: Users and Access → Integrations → In-App Purchase).
- Products: import the two subscriptions. Entitlements: create **`pro`** and attach both products to it.
- Offerings: in the default offering add a **Monthly** and an **Annual** package (use RevenueCat's standard package types so the app recognises them), and make that offering current.
- API keys: copy the **public iOS SDK key** (starts with `appl_`) and create a **secret API key (v1)** with read and write access to customer information.
- Integrations → Webhooks: URL `https://api.myekin.com/api/webhooks/revenuecat`, Authorization header value `Bearer <a long random secret you choose>`, all environments.

**3. Server variables** (API application in Coolify, redeploy afterwards)
```
REVENUECAT_SECRET_KEY=<the secret v1 key, as a secret>
REVENUECAT_WEBHOOK_SECRET=<the same random secret as in the webhook header, without the word Bearer>
REVENUECAT_ENTITLEMENT=pro
```
`php artisan ekin:check` then shows "Subscriptions are set up" and "RevenueCat webhook is protected" as `ok`. Send a TEST event from the RevenueCat webhook page: the server answers 200.

**4. App build** (EAS)
- Set the public SDK key as an EAS environment variable and rebuild: `eas env:create --name EXPO_PUBLIC_REVENUECAT_IOS_KEY --value appl_xxxxx --environment production --visibility plaintext` (and `preview`). Without it the Ekin Pro screen says subscriptions are not available in this build.
- Purchases do not work in Expo Go on a phone with real products; use a TestFlight (or development) build.

**5. Try it in TestFlight**
1. Sign in with a test account, use up the free AI allowance (or tap Account, then Ekin Pro), choose Monthly and subscribe with the **sandbox tester**. Sandbox renewals run on a fast clock (a month lasts about five minutes).
2. The screen should change to "You are on Ekin Pro" and the AI allowance should rise; the admin panel shows `pro (store)` for that person.
3. Cancel in Settings, Subscriptions and wait for the period to end: the next sync (the webhook, or opening Ekin Pro) returns them to the free plan.
4. Delete the app, reinstall, sign in and tap **Restore purchases**: Pro comes back.

**6. App Review notes** (App Store Connect → App Review Information): give a demo account, say the Ekin Pro screen is reachable from Account, and mention the sandbox purchase. Apple requires on the subscription screen: the price and period, that it renews automatically and how to cancel, a Terms of Use link and a Privacy link, and a Restore button; the app already shows all of them.

**Stripe and the web.** Stripe is not used for the phone apps. If you later sell Pro on a website, use RevenueCat's web billing (it can run on Stripe) so a web purchase reaches the same webhook and entitlement; nothing on the server needs to change.

## Firebase (Google sign-in and account deletion)

The backend uses Firebase in two places: it **verifies the Google sign-in token** the app sends, and it **deletes the Google identity** when someone deletes their account. Both need a service-account key.

1. **Create a key for production.** Firebase console → Project settings → Service accounts → **Generate new private key**. Use a new key rather than the development one, and delete the development key later (Google Cloud console → IAM and admin → Service accounts → Keys). Never commit the file.
2. **Mount it in Coolify** on the API application (and the scheduler, which ignores it): Persistent storage → add a **file mount**, destination `/run/secrets/firebase-admin`, content = the whole JSON.
3. **Variables** on the API application:
   ```
   FIREBASE_PROJECT_ID=ekin-6480a
   FIREBASE_CREDENTIALS=/run/secrets/firebase-admin
   ```
   `FIREBASE_PROJECT_ID` must equal the `project_id` inside the JSON. Redeploy, then check the preflight lines "Firebase credentials file is readable" and "Firebase file matches the project".
4. **Firebase console settings** (not in the server):
   - Authentication → Sign-in method: **Google** enabled, with a support email.
   - Authentication → Settings → Authorized domains: add `myekin.com` (and the API host if the web companion signs in).
   - Project settings → your Android app: package `com.ekin.app` with the **SHA-1 and SHA-256** fingerprints of every key that signs a build (the EAS keystore for store builds; Expo's development key for development builds).
   - Project settings → your iOS app: bundle id `com.myekin.app`; then download `GoogleService-Info.plist` again if you changed anything.
5. **App side** (EAS secrets or local files, never committed): `google-services.json`, `GoogleService-Info.plist`, `EXPO_PUBLIC_FIREBASE_*`, `EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID`, and the web client id used for sign-in. Google sign-in does not work in Expo Go on a phone; use a development build.
6. **Least privilege:** the service account can read and manage all Firebase users. Keep the file only on the server, and rotate it if it was ever shared.

## Troubleshooting email

1. **Run the built-in test** in Coolify's Terminal for the API application:
   ```bash
   php artisan ekin:mail-test your-real-address@example.com
   ```
   It prints the mailer, the from address and whether a Resend key is present (only its first characters and length), sends one email and, if it fails, shows the provider's own error with a hint. Success only means the provider accepted the message.
2. **Check the preflight** in the deployment log (or `php artisan ekin:check`): "Mail is configured" must be `ok`.
3. **Variables changed? Redeploy.** The configuration is cached when the container starts, so a new `RESEND_API_KEY` or `MAIL_MAILER` only applies after a redeploy.
4. **Typical causes**
   - The domain is not "Verified" in Resend (its DNS records must be in Cloudflare, set to DNS only), or `MAIL_FROM_ADDRESS` is not an address on that verified domain.
   - The API key was created without sending access, was copied with a space, or was removed.
   - The free plan's limit (100 a day) was reached.
   - The message was accepted but filtered as spam: look in the spam folder and at Resend's Emails page, which shows delivered, bounced or complained.
5. **Where errors appear.** A failed confirmation email now answers the app with "We could not send the email right now" (HTTP 503), and every failed send writes a `mail.failed` line with the provider's message (never the code or the address) to the application log in Coolify. A failed password-reset email still answers the same as any other request, so it cannot reveal which emails have accounts, and is only visible in the log.
6. Confirmation requests are limited to 3 a minute per account, so repeated taps will show a rate-limit message.

## 12. What this does not cover yet


- **No staging environment.** Create a second Coolify environment with its own `api-staging` subdomain and database before risky changes.
- **No error tracking.** Add Sentry (or similar) before real users arrive.
- **One server.** The cache is now in the database so a second API container would work, but there is no load balancer, no replica database and no automatic failover.
- **Slow work runs inside requests.** AI and climate calls hold a web worker for their duration; a queue is on the roadmap.
- **Payments** (Stripe or in-app purchase) are not built; the paywall's plan fields are ready for a webhook to set.

## Rough cost

CPX22 about €20 a month (or CPX12 about €12 with Coolify elsewhere), plus about 20% for server backups, plus S3 storage for database backups (cents), plus Gemini usage (cents per active user), plus your mail provider's free tier. The domain is separate.
