<?php
/* =====================================================================
 *  ZAVENTRA server configuration
 *  1. Copy this file to config.php (same folder as index.php and api.php)
 *  2. Fill in your real values. config.php is never committed to GitHub.
 * ===================================================================== */

// Database (cPanel → MySQL Databases)
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');

// Public address of the folder that holds index.php, api.php and uploads/ (with trailing slash)
define('SITE_URL', 'https://zaventra.salesmaster.co.tz/');

/* ---------------------------------------------------------------------
 *  NUDITY / ADULT CONTENT SHIELD
 *  Every uploaded photo is checked before anyone can see it.
 *   'sightengine' — https://sightengine.com  (nudity-2.1 + gore models)
 *   'openai'      — OpenAI omni-moderation-latest (free endpoint, needs an API key)
 *   'none'        — no AI check: every photo waits for admin approval
 *  If the AI service is down or unsure, the photo goes to the admin review
 *  queue (Admin → Photos) instead of being published.
 * --------------------------------------------------------------------- */
define('MODERATION_PROVIDER', 'none');
define('SIGHTENGINE_USER', '');
define('SIGHTENGINE_SECRET', '');
define('OPENAI_API_KEY', '');
// true  = photos that are not clearly safe wait for a human (recommended)
// false = photos are published when no AI provider is configured (NOT recommended)
define('MODERATION_STRICT', true);

/* ---------------------------------------------------------------------
 *  GOOGLE PLAY BILLING (app subscriptions)
 *  1. Play Console → Monetize → Subscriptions: create zaventra_premium_1m,
 *     zaventra_premium_3m and zaventra_premium_12m (or edit the product IDs in Admin → Plans).
 *  2. Google Cloud: create a service account, download its JSON key, and in
 *     Play Console → Users and permissions invite its email with
 *     "View financial data" + "Manage orders and subscriptions".
 *  3. Upload the JSON key OUTSIDE public_html and put its full path below.
 *  Without the key file, Google Play payments are recorded as "pending" for you to approve.
 * --------------------------------------------------------------------- */
define('GOOGLE_PLAY_PACKAGE', 'tz.co.salesmaster.zaventra');
define('GOOGLE_SERVICE_ACCOUNT_FILE', '');   // e.g. '/home/salesma/zaventra-google-play.json'
// Optional: renewals/cancellations in real time. Pub/Sub push URL:
// https://zaventra.salesmaster.co.tz/api.php?r=google/rtdn&key=YOUR_RANDOM_KEY
define('GOOGLE_RTDN_KEY', '');

/* ---------------------------------------------------------------------
 *  SIGN IN WITH GOOGLE (app)
 *  Google Cloud Console → APIs & Services → Credentials:
 *   - an "Android" OAuth client (package tz.co.salesmaster.zaventra + your SHA-1 keys), and
 *   - a "Web application" OAuth client — put ITS client ID below.
 *  Leave empty to hide the "Continue with Google" button.
 * --------------------------------------------------------------------- */
define('GOOGLE_WEB_CLIENT_ID', '');   // e.g. '1234567890-abc.apps.googleusercontent.com'

/* ---------------------------------------------------------------------
 *  PUSH NOTIFICATIONS (Firebase Cloud Messaging)
 *  Firebase console → Project settings → General → "Your apps" → Android app.
 *  The service account must have the "Firebase Cloud Messaging API Admin" role.
 *  If empty, FIREBASE_SERVICE_ACCOUNT_FILE falls back to GOOGLE_SERVICE_ACCOUNT_FILE.
 * --------------------------------------------------------------------- */
define('FIREBASE_PROJECT_ID', '');    // e.g. 'zaventra-518015'
define('FIREBASE_API_KEY', '');       // "Web API key" / current_key
define('FIREBASE_APP_ID', '');        // e.g. '1:1234567890:android:abc123'
define('FIREBASE_SENDER_ID', '');     // project number, e.g. '1234567890'
define('FIREBASE_SERVICE_ACCOUNT_FILE', '');

// Website (browser) notifications — Firebase → Project settings → General → Your apps → Add app → Web (</>).
// From that Web app copy apiKey and appId; then Project settings → Cloud Messaging → Web Push certificates → Generate key pair.
define('FIREBASE_WEB_API_KEY', '');   // apiKey of the Web app, e.g. 'AIza…'
define('FIREBASE_WEB_APP_ID', '');    // appId of the Web app, e.g. '1:1046062738989:web:…'
define('FIREBASE_VAPID_KEY', '');     // the Web Push "Key pair" (long text starting with B…)


/* ---------------------------------------------------------------------
 *  VOICE & VIDEO CALLS — optional TURN relay (v1.6)
 *  Calls work without this on most networks (Google STUN). For callers behind strict mobile
 *  or office networks, run coturn (e.g. on your Contabo server) with use-auth-secret and set:
 * --------------------------------------------------------------------- */
define('TURN_URLS', '');      // e.g. 'turn:turn.example.com:3478?transport=udp,turn:turn.example.com:3478?transport=tcp'
define('TURN_SECRET', '');    // the same static-auth-secret as in turnserver.conf

// Email (PHPMailer — upload the PHPMailer folder next to index.php). Create the mailbox in cPanel → Email Accounts,
// then copy the "Outgoing Server" from Email Accounts → Connect Devices. Until MAIL_USER and MAIL_PASS are filled, PHP mail() is used.
define('MAIL_HOST', 'mail.salesmaster.co.tz');
define('MAIL_PORT', 465);              // 465 with 'ssl' (recommended) or 587 with 'tls'
define('MAIL_SECURE', 'ssl');
define('MAIL_USER', '');               // full address of the mailbox, e.g. 'no-reply@salesmaster.co.tz'
define('MAIL_PASS', '');               // that mailbox's password
define('MAIL_FROM', '');               // empty = send from MAIL_USER
define('MAIL_FROM_NAME', 'ZAVENTRA');
define('MAIL_REPLY_TO', '');           // where replies go; empty = Contact email in Admin → Settings
define('MAIL_ALLOW_SELF_SIGNED', false); // true only if the test email reports a certificate problem with MAIL_HOST 'localhost'

// Nudity snapshots for admin review (optional). Leave empty: they are kept, encrypted, in a folder next to your
// website folder (e.g. /home/<user>/zaventra_private/evidence), where no web link can reach them.
define('EVIDENCE_DIR', '');
