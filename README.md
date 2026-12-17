# ZAVENTRA — Global Dating App

Flutter Android app + PHP API + website, built for **SKY TANZANIA TECHNOLOGY**.

- **App**: Flutter (Material 3), talks to `https://zaventra.salesmaster.co.tz/api.php`
- **Server** (`server/`): `api.php` (mobile JSON API) and `index.php` (website + admin panel). They share one MySQL database and one `uploads/` folder. All tables and columns are created automatically.
- **Builds**: every push to `main` builds a release **APK** and **AAB** on GitHub Actions and publishes them under **Releases**.

## What's new in 1.2

- **People tab**: everyone on ZAVENTRA in a fast grid, with country flags, distance ("6 km away"), online dots and one-tap **Like** and **Chat**. Tabs: For you, Nearby, Online now, New and Verified, plus filters for gender, age and country.
- **Smart Match score**: every member gets a match % from mutual preferences, shared interests, relationship goal, Values DNA, distance and activity. "For you" shows the best matches first.
- **4 free messages**: free members can send 4 messages in total; after that, chatting needs Premium. Change the number in the website's Admin → Settings ("Free messages before Premium"; 0 = unlimited). The same rule applies on the website.
- **Faster loading**: small 480px thumbnails for grids (made once on the server), gzip-compressed API responses, a reused HTTPS connection, on-device caching so lists appear instantly, and image pre-loading.
- **Cleaner design**: refreshed colours, lighter type, softer cards and a new bottom menu (Discover, People, Likes, Chats, Me). Daily Spark moved to the ⚡ button on Discover and to the Me tab.

## Signature features

| Feature | What it does |
|---|---|
| **Daily Spark** | One question for the whole world each day. Answer it to unlock everyone else's answers, then reply to an answer — your reply arrives as a like with a message. |
| **Values DNA** | A 12-question quiz on life values. Every profile shows a % values match; Discover can sort "values first". |
| **Golden Hours** | For cross-border dating: shows the other person's local time and the hours you are both awake, in your own time. |
| **Soul First** | Optional mode: your photos stay blurred (server-side) until you and the other person have each sent 3 messages. |
| **Scam Shield** | Messages that mention money, crypto, gift cards or moving to another app are flagged with a warning to the reader. Explicit messages are blocked. |
| **Vibe status** | A 24-hour status (☕ up for a chat, 📹 open to a video date…) that others can filter Discover by. |
| **Kind Replier badge** | Earned by replying to most first messages, with no recent reports. |
| **Safe Date** | Plan a date, share it with a trusted contact in one tap, check in when you're home. |
| **Auto-match nearby** | Members who switch it on are matched automatically when they are near each other and fit each other's age, gender and country preferences. Discover always shows the nearest people first, with a "Nearby" radius filter. |
| **Chat with anyone** | Message any member without waiting for a match (free accounts: 20 new chats a day, Premium unlimited). Members can choose "Only matches" in privacy settings. |
| **Browse before signing up** | The app opens straight into Discover, Spark and Search. Liking, chatting and Premium ask the visitor to create an account. Members can hide their profile from visitors. |

## Photo safety (no nudity or adult content)

Every uploaded photo goes through the server before anyone can see it:

1. The image is re-encoded (hidden data such as GPS removed).
2. If an AI provider is configured (`sightengine` or `openai` in `config.php`), it is scanned for nudity, sexual and graphic content. Clear violations are deleted immediately; borderline ones wait for review.
3. If no provider is configured, or it is unreachable, the photo is **held for human review** (Admin → Photos) and stays hidden until approved.
4. Members with 3+ rejected photos have every later photo held for review, and admins are notified.

Verification selfies are never shown publicly and are deleted after review.

## Server setup (cPanel)

1. Upload everything in `server/` to the document root of `zaventra.salesmaster.co.tz`.
2. Copy `config.sample.php` to `config.php` and fill in the database details and (optionally) the moderation keys. **Never commit `config.php`.**
3. Open the website and register — the first account becomes the administrator.
4. Check `https://zaventra.salesmaster.co.tz/api.php?r=ping` returns `{"ok":true,...}`.

## Premium with Google Play Billing

The app sells Premium only through Google Play subscriptions (required by Play policy for digital goods); the website keeps its manual payment option.

1. **Play Console → Monetize with Play → Products → Subscriptions**: create subscriptions with product IDs `zaventra_premium_1m`, `zaventra_premium_3m`, `zaventra_premium_12m`, each with an auto-renewing base plan (1 month / 3 months / 1 year), and activate them. The IDs can be changed per plan in website Admin → Plans.
2. **Server verification**: in Google Cloud create a service account and a JSON key. In Play Console → Users and permissions, invite the service-account email with *View financial data* and *Manage orders and subscriptions*. Upload the JSON outside `public_html` and set `GOOGLE_SERVICE_ACCOUNT_FILE` in `config.php`. Without it, Google Play payments are stored as *pending* for an admin to approve.
3. **Optional renewals in real time**: Play Console → Monetization setup → Real-time developer notifications → Pub/Sub topic with a push subscription to `https://zaventra.salesmaster.co.tz/api.php?r=google/rtdn&key=YOUR_KEY` and set `GOOGLE_RTDN_KEY`.
4. Billing only works in builds installed from Google Play (internal testing is fine); add your Google account as a license tester to buy without being charged.

## App signing (required for Google Play)

Add these repository secrets in **Settings → Secrets and variables → Actions**:

- `ANDROID_KEYSTORE_BASE64` — the upload keystore, base64-encoded
- `KEYSTORE_PASSWORD`, `KEY_PASSWORD`, `KEY_ALIAS`

Without them, builds are signed with a debug key: fine for installing and testing, not accepted by Google Play.

## Develop locally

```bash
flutter pub get
python3 tool/patch_android.py
flutter run
```

API base URL: `lib/core/config.dart`.
