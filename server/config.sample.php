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
