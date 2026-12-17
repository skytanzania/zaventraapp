# ZAVENTRA — Global Dating App

Flutter Android app + PHP API + website, built for **SKY TANZANIA TECHNOLOGY**.

- **App**: Flutter (Material 3), talks to `https://zaventra.salesmaster.co.tz/api.php`
- **Server** (`server/`): `api.php` (mobile JSON API) and `index.php` (website + admin panel). They share one MySQL database and one `uploads/` folder. All tables and columns are created automatically.
- **Builds**: every push to `main` builds a release **APK** and **AAB** on GitHub Actions and publishes them under **Releases**.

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
