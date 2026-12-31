<?php
/* =====================================================================
 *  ZAVENTRA — Global Dating Platform (single-file PHP application)
 *  Requirements: PHP 7.4+ (8.x recommended), MySQL 5.7+ / MariaDB 10.3+,
 *                PDO MySQL, GD (recommended), mbstring (recommended)
 *  All database tables and columns are created / upgraded automatically.
 *  The FIRST account registered becomes the Administrator.
 * ===================================================================== */

/* ---------------- CONFIGURATION ---------------- */
// Credentials & moderation keys live in config.php (see config.sample.php) — never commit it.
// On the ZAVENTRA server (Contabo) the installer writes config.server.php (database, live video, real-time); it wins over config.php.
if (is_file(__DIR__ . '/config.server.php')) require __DIR__ . '/config.server.php';
if (is_file(__DIR__ . '/config.php')) { if (defined('ZV_SERVER')) @include __DIR__ . '/config.php'; else require __DIR__ . '/config.php'; }
foreach (['DB_HOST' => 'localhost', 'DB_NAME' => '', 'DB_USER' => '', 'DB_PASS' => '', 'SITE_URL' => '', 'MODERATION_PROVIDER' => 'none',
             'SIGHTENGINE_USER' => '', 'SIGHTENGINE_SECRET' => '', 'SAFETY_CONTACT_EMAIL' => '', 'MAIL_HOST' => '', 'MAIL_PORT' => 465, 'MAIL_SECURE' => 'ssl', 'MAIL_USER' => '', 'MAIL_PASS' => '', 'MAIL_FROM' => '', 'MAIL_FROM_NAME' => '', 'MAIL_REPLY_TO' => '', 'MAIL_ALLOW_SELF_SIGNED' => false, 'OPENAI_API_KEY' => '', 'MODERATION_STRICT' => true,
             'GOOGLE_SERVICE_ACCOUNT_FILE' => '', 'GP_OAUTH_URL' => 'https://oauth2.googleapis.com/token', 'FIREBASE_PROJECT_ID' => '', 'FIREBASE_SERVICE_ACCOUNT_FILE' => '',
             'FIREBASE_API_KEY' => '', 'FIREBASE_SENDER_ID' => '', 'FIREBASE_WEB_API_KEY' => '', 'FIREBASE_WEB_APP_ID' => '', 'FIREBASE_VAPID_KEY' => '',
             'FIREBASE_JS_SDK' => 'https://www.gstatic.com/firebasejs/10.12.2/',
             'FCM_API_BASE' => 'https://fcm.googleapis.com/v1', 'GOOGLE_WEB_CLIENT_ID' => '', 'GOOGLE_TOKENINFO_URL' => 'https://oauth2.googleapis.com/tokeninfo',
             'RT_WS_URL' => '', 'RT_API_URL' => '', 'RT_API_KEY' => '', 'RT_TOKEN_SECRET' => '', 'ZV_SECRETS' => ''] as $k => $v) {
    if (!defined($k)) define($k, $v);
}
define('APP_NAME', 'ZAVENTRA');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', 'uploads/');
define('MAX_PHOTOS', 9);
define('MAX_UPLOAD_MB', 8);
define('SCHEMA_REV', '2.13.0');
const AUTO_NUDITY_REASON = 'Nudity in a video call (auto-detected)';
define('CHILD_SAFETY_REASON', 'Child safety concern (abuse or exploitation of a minor)');

@ini_set('memory_limit', '256M');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('UTC');

if (!function_exists('mb_strlen')) {
    function mb_strlen($s) { return strlen($s); }
    function mb_substr($s, $a, $l = null) { return $l === null ? substr($s, $a) : substr($s, $a, $l); }
    function mb_strtoupper($s) { return strtoupper($s); }
    function mb_strtolower($s) { return strtolower($s); }
}

$IS_HTTPS = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (PHP_VERSION_ID >= 70300) {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $IS_HTTPS, 'httponly' => true, 'samesite' => 'Lax']);
}
session_name('ZAVENTRA_SID');
session_start();

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

/* ---------------- DATABASE ---------------- */
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
    ]);
    $pdo->exec("SET time_zone = '+00:00'");
} catch (PDOException $ex) {
    http_response_code(500);
    error_log('ZAVENTRA DB: ' . $ex->getMessage());
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Database error</title></head><body style="font-family:sans-serif;display:grid;place-items:center;height:100vh;background:#f8f5fb"><div style="max-width:460px;text-align:center"><h2 style="color:#e11d74">Database connection failed</h2><p>Check the database name, user and password in <b>config.php</b>, and make sure the user is assigned to the database in cPanel → MySQL Databases.</p></div></body></html>';
    exit;
}

function schema()
{
    $id = "INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY";
    $ts = "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP";
    $uid = "INT UNSIGNED NOT NULL";
    return [
        'settings' => ['cols' => ['k' => "VARCHAR(64) NOT NULL PRIMARY KEY", 'v' => "TEXT NULL"], 'idx' => []],
        'users' => ['cols' => [
            'id' => $id, 'email' => "VARCHAR(190) NOT NULL", 'password' => "VARCHAR(255) NOT NULL", 'name' => "VARCHAR(80) NOT NULL",
            'gender' => "VARCHAR(20) NOT NULL DEFAULT 'male'", 'looking_for' => "VARCHAR(20) NOT NULL DEFAULT 'female'", 'dob' => "DATE NULL",
            'country' => "VARCHAR(80) NULL", 'city' => "VARCHAR(80) NULL", 'lat' => "DECIMAL(10,7) NULL", 'lng' => "DECIMAL(10,7) NULL",
            'headline' => "VARCHAR(120) NULL", 'bio' => "TEXT NULL", 'occupation' => "VARCHAR(100) NULL", 'education' => "VARCHAR(60) NULL",
            'height_cm' => "SMALLINT UNSIGNED NULL", 'body_type' => "VARCHAR(30) NULL", 'relationship_goal' => "VARCHAR(40) NULL",
            'marital_status' => "VARCHAR(30) NULL", 'children' => "VARCHAR(40) NULL", 'religion' => "VARCHAR(40) NULL",
            'smoking' => "VARCHAR(20) NULL", 'drinking' => "VARCHAR(20) NULL", 'languages' => "VARCHAR(200) NULL", 'interests' => "VARCHAR(500) NULL",
            'photo' => "VARCHAR(120) NULL", 'pref_age_min' => "TINYINT UNSIGNED NOT NULL DEFAULT 18", 'pref_age_max' => "TINYINT UNSIGNED NOT NULL DEFAULT 60",
            'pref_country' => "VARCHAR(80) NULL", 'role' => "VARCHAR(10) NOT NULL DEFAULT 'user'", 'status' => "VARCHAR(10) NOT NULL DEFAULT 'active'",
            'is_verified' => "TINYINT(1) NOT NULL DEFAULT 0", 'premium_until' => "DATETIME NULL", 'boost_until' => "DATETIME NULL",
            'incognito' => "TINYINT(1) NOT NULL DEFAULT 0", 'hide_age' => "TINYINT(1) NOT NULL DEFAULT 0", 'show_distance' => "TINYINT(1) NOT NULL DEFAULT 1",
            'email_notify' => "TINYINT(1) NOT NULL DEFAULT 1", 'profile_views' => "INT UNSIGNED NOT NULL DEFAULT 0", 'reset_token' => "VARCHAR(64) NULL",
            'reset_expires' => "DATETIME NULL", 'last_active' => "DATETIME NULL", 'last_ip' => "VARCHAR(45) NULL", 'created_at' => $ts,
            // app features
            'tz_offset' => "SMALLINT NULL", 'vibe' => "VARCHAR(20) NULL", 'vibe_until' => "DATETIME NULL", 'soul_first' => "TINYINT(1) NOT NULL DEFAULT 0",
            'dna' => "VARCHAR(20) NULL", 'mod_strikes' => "TINYINT UNSIGNED NOT NULL DEFAULT 0", 'suspended_until' => "DATETIME NULL",
            'auto_match' => "TINYINT(1) NOT NULL DEFAULT 0", 'auto_km' => "SMALLINT UNSIGNED NOT NULL DEFAULT 25",
            'msg_privacy' => "VARCHAR(10) NOT NULL DEFAULT 'everyone'", 'public_profile' => "TINYINT(1) NOT NULL DEFAULT 1",
            'google_sub' => "VARCHAR(64) NULL", 'push_enabled' => "TINYINT(1) NOT NULL DEFAULT 1",
            'credit_boosts' => "INT NOT NULL DEFAULT 0", 'credit_supers' => "INT NOT NULL DEFAULT 0", 'credit_messages' => "INT NOT NULL DEFAULT 0", 'coins' => "INT NOT NULL DEFAULT 0", 'gift_points' => "INT NOT NULL DEFAULT 0", 'gift_points_total' => "INT NOT NULL DEFAULT 0", 'gifts_sent' => "INT NOT NULL DEFAULT 0",
            'frame_until' => "DATETIME NULL", 'spotlight_until' => "DATETIME NULL", 'highlight_until' => "DATETIME NULL", 'verify_paid' => "TINYINT(1) NOT NULL DEFAULT 0", 'lang' => "VARCHAR(12) NULL",
        ], 'idx' => ['UNIQUE KEY uq_email (email)', 'KEY k_status_active (status, last_active)', 'KEY k_gender (gender, looking_for)', 'KEY k_country (country)', 'KEY k_reset (reset_token)', 'KEY k_geo (lat, lng)', 'KEY k_created (created_at)', 'UNIQUE KEY uq_google (google_sub)']],
        'photos' => ['cols' => ['id' => $id, 'user_id' => $uid, 'filename' => "VARCHAR(120) NOT NULL", 'created_at' => $ts,
            'status' => "VARCHAR(12) NOT NULL DEFAULT 'approved'", 'mod_score' => "DECIMAL(5,3) NULL", 'mod_note' => "VARCHAR(160) NULL"],
            'idx' => ['KEY k_user (user_id)', 'KEY k_pstatus (status)']],
        'likes' => ['cols' => ['id' => $id, 'from_id' => $uid, 'to_id' => $uid, 'type' => "VARCHAR(10) NOT NULL DEFAULT 'like'", 'created_at' => $ts, 'note' => "VARCHAR(300) NULL"],
            'idx' => ['UNIQUE KEY uq_pair (from_id, to_id)', 'KEY k_to (to_id, type)', 'KEY k_from_date (from_id, created_at)']],
        'matches' => ['cols' => ['id' => $id, 'user1' => $uid, 'user2' => $uid, 'created_at' => $ts, 'source' => "VARCHAR(10) NOT NULL DEFAULT 'like'"], 'idx' => ['UNIQUE KEY uq_match (user1, user2)', 'KEY k_user2 (user2)']],
        'messages' => ['cols' => ['id' => $id, 'sender_id' => $uid, 'receiver_id' => $uid, 'body' => "TEXT NOT NULL", 'is_read' => "TINYINT(1) NOT NULL DEFAULT 0", 'created_at' => $ts, 'flag' => "VARCHAR(20) NULL",
            'kind' => "VARCHAR(12) NULL", 'ref_id' => "INT UNSIGNED NULL", 'unlock_at' => "DATETIME NULL", 'capsule_notified' => "TINYINT(1) NOT NULL DEFAULT 0",
            'reply_to' => "INT UNSIGNED NULL", 'react_s' => "VARCHAR(16) NULL", 'react_r' => "VARCHAR(16) NULL", 'deleted' => "TINYINT(1) NOT NULL DEFAULT 0"],
            'idx' => ['KEY k_conv (sender_id, receiver_id, id)', 'KEY k_recv (receiver_id, is_read)', 'KEY k_capsule (capsule_notified, unlock_at)']],
        'notifications' => ['cols' => ['id' => $id, 'user_id' => $uid, 'type' => "VARCHAR(24) NOT NULL", 'from_id' => "INT UNSIGNED NULL", 'data' => "VARCHAR(255) NULL", 'is_read' => "TINYINT(1) NOT NULL DEFAULT 0", 'created_at' => $ts],
            'idx' => ['KEY k_user (user_id, is_read)']],
        'visits' => ['cols' => ['id' => $id, 'visitor_id' => $uid, 'visited_id' => $uid, 'created_at' => $ts], 'idx' => ['UNIQUE KEY uq_visit (visitor_id, visited_id)', 'KEY k_visited (visited_id, created_at)']],
        'favorites' => ['cols' => ['id' => $id, 'user_id' => $uid, 'fav_id' => $uid, 'created_at' => $ts], 'idx' => ['UNIQUE KEY uq_fav (user_id, fav_id)']],
        'follows' => ['cols' => ['id' => $id, 'follower_id' => $uid, 'followed_id' => $uid, 'created_at' => $ts], 'idx' => ['UNIQUE KEY uq_follow (follower_id, followed_id)', 'KEY k_followed (followed_id)']],
        'lives' => ['cols' => ['id' => $id, 'host_id' => $uid, 'title' => "VARCHAR(80) NOT NULL DEFAULT ''", 'gift_coins' => "INT NOT NULL DEFAULT 0", 'status' => "VARCHAR(10) NOT NULL DEFAULT 'live'", 'started_at' => $ts,
            'beat_at' => "DATETIME NULL", 'ended_at' => "DATETIME NULL", 'end_reason' => "VARCHAR(20) NULL", 'peak' => "INT UNSIGNED NOT NULL DEFAULT 0", 'hearts' => "INT UNSIGNED NOT NULL DEFAULT 0",
            'mode' => "VARCHAR(8) NOT NULL DEFAULT 'p2p'", 'viewers' => "INT UNSIGNED NOT NULL DEFAULT 0"],
            'idx' => ['KEY k_status (status, beat_at)', 'KEY k_host (host_id)']],
        'live_viewers' => ['cols' => ['id' => $id, 'live_id' => "INT UNSIGNED NOT NULL", 'user_id' => $uid, 'joined_at' => $ts, 'seen_at' => "DATETIME NULL", 'left_at' => "DATETIME NULL"],
            'idx' => ['UNIQUE KEY uq_lv (live_id, user_id)']],
        'live_signals' => ['cols' => ['id' => $id, 'live_id' => "INT UNSIGNED NOT NULL", 'from_id' => $uid, 'to_id' => $uid, 'kind' => "VARCHAR(10) NOT NULL", 'payload' => "MEDIUMTEXT NOT NULL", 'created_at' => $ts],
            'idx' => ['KEY k_to (live_id, to_id, id)']],
        'live_comments' => ['cols' => ['id' => $id, 'live_id' => "INT UNSIGNED NOT NULL", 'user_id' => $uid, 'kind' => "VARCHAR(10) NOT NULL DEFAULT 'text'", 'body' => "VARCHAR(200) NOT NULL DEFAULT ''", 'gift' => "VARCHAR(16) NULL", 'created_at' => $ts],
            'idx' => ['KEY k_live (live_id, id)']],
        'safety_hashes' => ['cols' => ['id' => $id, 'hash' => "CHAR(16) NOT NULL", 'category' => "VARCHAR(40) NOT NULL", 'note' => "VARCHAR(160) NULL", 'added_by' => "INT UNSIGNED NULL", 'created_at' => $ts], 'idx' => ['UNIQUE KEY uq_hash (hash)']],
        'sync_events' => ['cols' => ['id' => $id, 'user_id' => $uid, 'kind' => "VARCHAR(20) NOT NULL", 'created_at' => $ts], 'idx' => ['KEY k_user (user_id, id)', 'KEY k_time (created_at)']],
        'blocks' => ['cols' => ['id' => $id, 'blocker_id' => $uid, 'blocked_id' => $uid, 'created_at' => $ts], 'idx' => ['UNIQUE KEY uq_block (blocker_id, blocked_id)', 'KEY k_blocked (blocked_id)']],
        'reports' => ['cols' => ['id' => $id, 'reporter_id' => $uid, 'reported_id' => $uid, 'reason' => "VARCHAR(60) NOT NULL", 'details' => "TEXT NULL", 'status' => "VARCHAR(12) NOT NULL DEFAULT 'open'", 'created_at' => $ts], 'idx' => ['KEY k_status (status)']],
        'plans' => ['cols' => ['id' => $id, 'name' => "VARCHAR(60) NOT NULL", 'days' => "INT UNSIGNED NOT NULL DEFAULT 30", 'price' => "DECIMAL(10,2) NOT NULL DEFAULT 0", 'currency' => "VARCHAR(8) NOT NULL DEFAULT 'USD'", 'features' => "TEXT NULL", 'active' => "TINYINT(1) NOT NULL DEFAULT 1", 'sort' => "INT NOT NULL DEFAULT 0", 'google_product_id' => "VARCHAR(100) NULL"], 'idx' => []],
        'payments' => ['cols' => ['id' => $id, 'user_id' => $uid, 'plan_id' => $uid, 'amount' => "DECIMAL(10,2) NOT NULL DEFAULT 0", 'currency' => "VARCHAR(8) NOT NULL DEFAULT 'USD'", 'method' => "VARCHAR(60) NULL", 'reference' => "VARCHAR(120) NULL", 'status' => "VARCHAR(12) NOT NULL DEFAULT 'pending'", 'created_at' => $ts, 'reviewed_at' => "DATETIME NULL", 'item' => "VARCHAR(30) NULL"],
            'idx' => ['KEY k_status (status)', 'KEY k_user (user_id)']],
        'verifications' => ['cols' => ['id' => $id, 'user_id' => $uid, 'filename' => "VARCHAR(120) NULL", 'status' => "VARCHAR(12) NOT NULL DEFAULT 'pending'", 'created_at' => $ts], 'idx' => ['KEY k_status (status)']],
        'login_attempts' => ['cols' => ['ip' => "VARCHAR(45) NOT NULL PRIMARY KEY", 'attempts' => "INT UNSIGNED NOT NULL DEFAULT 0", 'last_at' => $ts], 'idx' => []],
        // app tables
        'api_tokens' => ['cols' => ['id' => $id, 'user_id' => $uid, 'token_hash' => "CHAR(64) NOT NULL", 'device' => "VARCHAR(100) NULL", 'created_at' => $ts, 'last_used' => "DATETIME NULL"],
            'idx' => ['UNIQUE KEY uq_token (token_hash)', 'KEY k_tuser (user_id)']],
        'spark_answers' => ['cols' => ['id' => $id, 'user_id' => $uid, 'qdate' => "DATE NOT NULL", 'answer' => "VARCHAR(300) NOT NULL", 'created_at' => $ts],
            'idx' => ['UNIQUE KEY uq_spark (user_id, qdate)', 'KEY k_qdate (qdate)']],
        'safe_dates' => ['cols' => ['id' => $id, 'user_id' => $uid, 'with_id' => "INT UNSIGNED NULL", 'with_name' => "VARCHAR(80) NULL", 'place' => "VARCHAR(160) NOT NULL", 'starts_at' => "DATETIME NOT NULL",
            'contact_name' => "VARCHAR(80) NULL", 'contact_phone' => "VARCHAR(40) NULL", 'status' => "VARCHAR(12) NOT NULL DEFAULT 'planned'", 'checked_in_at' => "DATETIME NULL", 'created_at' => $ts],
            'idx' => ['KEY k_suser (user_id)']],
        'google_purchases' => ['cols' => ['id' => $id, 'user_id' => $uid, 'token_hash' => "CHAR(64) NOT NULL", 'purchase_token' => "TEXT NULL", 'product_id' => "VARCHAR(100) NOT NULL",
            'order_id' => "VARCHAR(120) NULL", 'state' => "VARCHAR(40) NULL", 'expiry' => "DATETIME NULL", 'created_at' => $ts, 'updated_at' => "DATETIME NULL"],
            'idx' => ['UNIQUE KEY uq_gp_token (token_hash)', 'KEY k_gp_user (user_id)']],
        'push_tokens' => ['cols' => ['id' => $id, 'user_id' => $uid, 'token' => "VARCHAR(255) NOT NULL", 'platform' => "VARCHAR(20) NULL", 'created_at' => $ts, 'updated_at' => "DATETIME NULL"],
            'idx' => ['UNIQUE KEY uq_push_token (token)', 'KEY k_push_user (user_id)']],
        'evidence' => ['cols' => ['id' => $id, 'report_id' => "INT UNSIGNED NULL", 'user_id' => $uid, 'reporter_id' => $uid, 'source' => "VARCHAR(10) NOT NULL DEFAULT 'call'", 'ref_id' => "INT UNSIGNED NULL",
            'kind' => "VARCHAR(40) NULL", 'score' => "DECIMAL(4,3) NULL", 'file' => "VARCHAR(40) NOT NULL", 'w' => "SMALLINT UNSIGNED NULL", 'h' => "SMALLINT UNSIGNED NULL", 'bytes' => "INT UNSIGNED NULL", 'created_at' => $ts],
            'idx' => ['KEY k_ev_report (report_id)', 'KEY k_ev_user (user_id)']],
        'calls' => ['cols' => ['id' => $id, 'caller_id' => $uid, 'callee_id' => $uid, 'type' => "VARCHAR(5) NOT NULL DEFAULT 'voice'", 'status' => "VARCHAR(12) NOT NULL DEFAULT 'ringing'",
            'created_at' => $ts, 'answered_at' => "DATETIME NULL", 'ended_at' => "DATETIME NULL", 'duration' => "INT NOT NULL DEFAULT 0", 'ended_by' => "INT UNSIGNED NULL"],
            'idx' => ['KEY k_call_callee (callee_id, status)', 'KEY k_call_caller (caller_id, status)', 'KEY k_call_created (created_at)']],
        'call_signals' => ['cols' => ['id' => $id, 'call_id' => "INT UNSIGNED NOT NULL", 'from_id' => $uid, 'kind' => "VARCHAR(10) NOT NULL", 'payload' => "MEDIUMTEXT NOT NULL", 'created_at' => $ts],
            'idx' => ['KEY k_sig (call_id, id)']],
        'app_events' => ['cols' => ['id' => $id, 'user_id' => "INT UNSIGNED NULL", 'device' => "VARCHAR(64) NULL", 'name' => "VARCHAR(60) NOT NULL", 'props' => "VARCHAR(500) NULL", 'created_at' => $ts],
            'idx' => ['KEY k_ev_name (name, created_at)', 'KEY k_ev_created (created_at)', 'KEY k_ev_user (user_id, created_at)']],
        'app_errors' => ['cols' => ['id' => $id, 'hash' => "CHAR(40) NOT NULL", 'kind' => "VARCHAR(20) NOT NULL", 'message' => "VARCHAR(500) NOT NULL", 'stack' => "TEXT NULL",
            'app_version' => "VARCHAR(20) NULL", 'os' => "VARCHAR(40) NULL", 'device' => "VARCHAR(80) NULL", 'user_id' => "INT UNSIGNED NULL", 'count' => "INT NOT NULL DEFAULT 1",
            'first_seen' => $ts, 'last_seen' => "DATETIME NULL"], 'idx' => ['UNIQUE KEY uq_err (hash)', 'KEY k_err_last (last_seen)']],
        'gifts' => ['cols' => ['id' => $id, 'from_id' => $uid, 'to_id' => "INT UNSIGNED NOT NULL", 'gift' => "VARCHAR(16) NOT NULL", 'coins' => "INT NOT NULL",
            'points' => "INT NOT NULL", 'context' => "VARCHAR(8) NOT NULL", 'ref_id' => "INT UNSIGNED NOT NULL DEFAULT 0", 'created_at' => $ts],
            'idx' => ['KEY k_gift_to (to_id, id)', 'KEY k_gift_from (from_id, id)', 'KEY k_gift_ctx (context, ref_id)', 'KEY k_gift_created (created_at)']],
        'coin_log' => ['cols' => ['id' => $id, 'user_id' => $uid, 'kind' => "VARCHAR(12) NOT NULL", 'coins' => "INT NOT NULL DEFAULT 0", 'points' => "INT NOT NULL DEFAULT 0",
            'ref' => "VARCHAR(80) NOT NULL DEFAULT ''", 'created_at' => $ts], 'idx' => ['KEY k_cl_user (user_id, id)', 'KEY k_cl_kind (kind, created_at)']],
        'call_dates' => ['cols' => ['id' => $id, 'from_id' => $uid, 'to_id' => $uid, 'type' => "VARCHAR(5) NOT NULL DEFAULT 'voice'", 'at' => "DATETIME NOT NULL", 'status' => "VARCHAR(10) NOT NULL DEFAULT 'proposed'",
            'rem_soon' => "TINYINT(1) NOT NULL DEFAULT 0", 'rem_now' => "TINYINT(1) NOT NULL DEFAULT 0", 'created_at' => $ts], 'idx' => ['KEY k_cd_pair (from_id, to_id)', 'KEY k_cd_to (to_id)', 'KEY k_cd_due (status, at)']],
        'goodbyes' => ['cols' => ['id' => $id, 'by_id' => $uid, 'to_id' => $uid, 'created_at' => $ts], 'idx' => ['KEY k_gb_by (by_id, to_id)', 'KEY k_gb_to (to_id)']],
        'shield_log' => ['cols' => ['id' => $id, 'user_id' => $uid, 'to_id' => "INT UNSIGNED NOT NULL DEFAULT 0", 'place' => "VARCHAR(10) NOT NULL DEFAULT 'chat'", 'reason' => "VARCHAR(10) NOT NULL", 'body' => "VARCHAR(300) NULL", 'created_at' => $ts],
            'idx' => ['KEY k_sl_user (user_id, created_at)', 'KEY k_sl_time (created_at)']],
        'duels' => ['cols' => ['id' => $id, 'a_id' => $uid, 'b_id' => $uid, 'qs' => "VARCHAR(60) NOT NULL", 'a_ans' => "VARCHAR(10) NULL", 'b_ans' => "VARCHAR(10) NULL",
            'created_at' => $ts, 'done_at' => "DATETIME NULL"], 'idx' => ['KEY k_duel_a (a_id, b_id)', 'KEY k_duel_b (b_id)']],
    ];
}

function migrate(PDO $pdo)
{
    foreach (schema() as $table => $def) {
        $parts = [];
        foreach ($def['cols'] as $c => $t) $parts[] = "`$c` $t";
        foreach ($def['idx'] as $i) $parts[] = $i;
        $pdo->exec("CREATE TABLE IF NOT EXISTS `$table` (" . implode(', ', $parts) . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // add any missing columns
        $have = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `$table`") as $r) $have[strtolower($r['Field'])] = true;
        $prev = null;
        foreach ($def['cols'] as $c => $t) {
            if (!isset($have[strtolower($c)])) {
                $t2 = str_ireplace([' PRIMARY KEY', ' AUTO_INCREMENT'], '', $t);
                try { $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$c` $t2" . ($prev ? " AFTER `$prev`" : " FIRST")); } catch (PDOException $e) { error_log($e->getMessage()); }
            }
            $prev = $c;
        }
        // add any missing indexes
        $idx = [];
        foreach ($pdo->query("SHOW INDEX FROM `$table`") as $r) $idx[strtolower($r['Key_name'])] = true;
        foreach ($def['idx'] as $i) {
            if (preg_match('/KEY\s+`?(\w+)`?/i', $i, $m) && !isset($idx[strtolower($m[1])])) {
                try { $pdo->exec("ALTER TABLE `$table` ADD $i"); } catch (PDOException $e) { error_log($e->getMessage()); }
            }
        }
    }
    $defaults = [
        'site_name' => APP_NAME,
        'tagline' => 'Meet someone worth meeting — anywhere in the world',
        'currency' => 'USD',
        'free_daily_likes' => '25',
        'free_daily_supers' => '1',
        'premium_daily_supers' => '5',
        'allow_registration' => '1',
        'contact_email' => '',
        'payment_methods' => 'Mobile Money, Bank Transfer, PayPal',
        'payment_instructions' => "Pay the plan amount using one of the methods below, then submit the transaction reference. Premium is activated as soon as our team confirms your payment.\n\nMobile Money: [your number & registered name]\nBank: [bank name, account name, account number]\nPayPal: [your PayPal email]\n\n(Admin: edit these details in Admin → Settings.)",
    ];
    $st = $pdo->prepare("INSERT IGNORE INTO settings (k, v) VALUES (?, ?)");
    foreach ($defaults as $k => $v) $st->execute([$k, $v]);
    if ((int)$pdo->query("SELECT COUNT(*) FROM plans")->fetchColumn() === 0) {
        $p = $pdo->prepare("INSERT INTO plans (name, days, price, currency, features, sort) VALUES (?,?,?,?,?,?)");
        $f = "Unlimited likes\nSee who liked you\nSee who viewed your profile\nMessage anyone without matching\n5 Super Likes per day\nDaily profile Boost\nIncognito mode\nPremium badge";
        $p->execute(['1 Month', 30, 9.99, 'USD', $f, 1]);
        $p->execute(['3 Months', 90, 24.99, 'USD', $f, 2]);
        $p->execute(['12 Months', 365, 59.99, 'USD', $f, 3]);
    }
    $pdo->exec("INSERT INTO plans (name, days, price, currency, features, sort, google_product_id) SELECT '1 Week', 7, 3.00, 'USD',
        COALESCE((SELECT features FROM plans p2 WHERE p2.days=30 ORDER BY p2.id LIMIT 1), 'Unlimited messages'), 0, 'zaventra_premium_1w' FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM plans p3 WHERE p3.google_product_id='zaventra_premium_1w' OR p3.days=7)");
    ensure_upload_dir();
}

function ensure_upload_dir()
{
    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0755, true);
    $ht = UPLOAD_DIR . '.htaccess';
    if (is_dir(UPLOAD_DIR) && (!is_file($ht) || strpos((string)@file_get_contents($ht), 'zv-uploads-v2') === false)) {
        @file_put_contents($ht, "# zv-uploads-v2\nOptions -Indexes -ExecCGI\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pl .py .cgi .sh\n<IfModule mod_php.c>\n  php_flag engine off\n</IfModule>\n<FilesMatch \"\\.(php|php\\d|phtml|phar|pl|py|cgi|sh|htaccess|html?|svg|js)$\">\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n</FilesMatch>\n<IfModule mod_headers.c>\n  Header set X-Content-Type-Options nosniff\n  Header set Cache-Control \"public, max-age=31536000, immutable\"\n</IfModule>\n<IfModule mod_expires.c>\n  ExpiresActive On\n  ExpiresByType image/jpeg \"access plus 1 year\"\n</IfModule>\n");
        @file_put_contents(UPLOAD_DIR . 'index.html', '');
    }
}

$schemaHash = md5(json_encode(schema()) . SCHEMA_REV);
try { $curHash = $pdo->query("SELECT v FROM settings WHERE k='schema_hash'")->fetchColumn(); } catch (PDOException $e) { $curHash = false; }
if ($curHash !== $schemaHash) {
    migrate($pdo);
    $pdo->prepare("REPLACE INTO settings (k, v) VALUES ('schema_hash', ?)")->execute([$schemaHash]);
}

/* ---------------- HELPERS ---------------- */
function db() { global $pdo; return $pdo; }
function q($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s; }
function row($sql, $p = []) { $r = q($sql, $p)->fetch(); return $r ?: null; }
function rows($sql, $p = []) { return q($sql, $p)->fetchAll(); }
function val($sql, $p = []) { return q($sql, $p)->fetchColumn(); }
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ip() { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

function setting($k, $d = '')
{
    static $c = null;
    if ($c === null) { $c = []; foreach (rows("SELECT k, v FROM settings") as $r) $c[$r['k']] = $r['v']; }
    return array_key_exists($k, $c) ? $c[$k] : $d;
}
function site() { return setting('site_name', APP_NAME); }

function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function csrf_ok() { $t = $_POST['csrf'] ?? ''; return is_string($t) && $t !== '' && hash_equals(csrf(), $t); }
/* The website's live streams and calls use api.php, the same routes as the app, so web and app users can call and
 * watch each other. Each signed-in browser gets its own API token (kept in the session, device "web"). */
function web_api_token($fresh = false)
{
    $u = me(); if (!$u) return null;
    $t = $fresh ? '' : (string)($_SESSION['zv_api'] ?? '');
    if ($t !== '' && val("SELECT 1 FROM api_tokens WHERE token_hash=? AND user_id=?", [hash('sha256', $t), $u['id']])) return $t;
    $t = bin2hex(random_bytes(32));
    q("INSERT INTO api_tokens (user_id, token_hash, device, last_used) VALUES (?,?,?,NOW())", [$u['id'], hash('sha256', $t), 'web']);
    $_SESSION['zv_api'] = $t;
    return $t;
}
/* Notifications in the browser for website members (Firebase web push). Needs a Web app + key pair in Firebase. */
function web_push_missing()
{
    $miss = [];
    if (!fcm_configured()) $miss[] = 'push notifications for the app (Firebase key)';
    if (FIREBASE_WEB_APP_ID === '') $miss[] = 'FIREBASE_WEB_APP_ID';
    if (FIREBASE_VAPID_KEY === '') $miss[] = 'FIREBASE_VAPID_KEY';
    if (FIREBASE_SENDER_ID === '') $miss[] = 'FIREBASE_SENDER_ID';
    if ((FIREBASE_WEB_API_KEY !== '' ? FIREBASE_WEB_API_KEY : FIREBASE_API_KEY) === '') $miss[] = 'FIREBASE_WEB_API_KEY';
    if (strpos(SITE_URL, 'https://') !== 0) $miss[] = 'SITE_URL starting with https://';
    return $miss;
}
function web_push_ready() { return !web_push_missing(); }
function web_fb_config()
{
    return ['apiKey' => FIREBASE_WEB_API_KEY !== '' ? FIREBASE_WEB_API_KEY : FIREBASE_API_KEY, 'authDomain' => FIREBASE_PROJECT_ID . '.firebaseapp.com',
        'projectId' => FIREBASE_PROJECT_ID, 'messagingSenderId' => FIREBASE_SENDER_ID, 'appId' => FIREBASE_WEB_APP_ID];
}
function web_push_sw()
{
    $sdk = json_encode(FIREBASE_JS_SDK);
    $cfg = json_encode(web_fb_config(), JSON_UNESCAPED_SLASHES);
    return "/* ZAVENTRA notifications (Firebase Cloud Messaging) */\n"
        . "importScripts($sdk + 'firebase-app-compat.js', $sdk + 'firebase-messaging-compat.js');\n"
        . "firebase.initializeApp($cfg);\n"
        . "firebase.messaging(); // shows new-message, match and call notifications while no ZAVENTRA tab is open; a tap opens the chat\n"
        . "self.addEventListener('install', function () { self.skipWaiting(); });\n"
        . "self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });\n";
}
function zv_icon_png($k)
{
    $png = ['192' => 'iVBORw0KGgoAAAANSUhEUgAAAMAAAADACAIAAADdvvtQAAAlAUlEQVR4Xu1dC5AdVZnu0933MXcmmUySQSCAoFDGFQpcUEuR8onuKqhbICBWKeADd3VLFh+o66pVurIiWqirVRhBxMVdWLRckEcguyG85RlCHkSSkHcyecxkXvfeubf7nK3z7HNOn77d987c5/QpKskMd+707f76//7v+//zN4Dn/cyiC9E/2F/8m4h8HbzAssh3xHflr9g35Z9RXy5+kv0a+rbix5TjCH5J7RdIB6gcvfgcxhcEn0o9XHKEygeUXyAfqfQOwVtIHyH4teL4pY8kfW7pDMgvkK+DfBGkcxg+ReEzwF4j3sF0lelRIwuIPy0L4C+B/E1AXgYQfhX/twXsWuiRcGI+dyb0CLwJcMjAkECqokc9jqTokZeM/drokZYC9uCnlFcovyUEr/mMHsuyXHGtOif2SDGvZnDqktij3j+9E3touLKNMU25MY1xu5nMxYNRL6BHDqw0jMdQW5cwFyM7QCJQotgTiuoy3SvnRc4i5LsvQd6jQUZLDxKmNfrR4N8rXxb6tgpn1p33RHC3Bg499hjPAMeVRAUquavnMGneo4bn8FWeTd4j0IMjUCL0qFmDmgvKlzmU9+gEWevUaLlGfeiRb3UDtcnZnJbk14+e4FMFqWE4tBiYKzhK7e6Tz1P4hPJfYwxOocxP/axmbTRX6LEsiyTR4pO1VXOxlTJXB2suOfbQf7sx6EmZS73BQtE3QezpReYSgl/I+Ai/R426alhWuCLsnkjEmzKXegYUUEocoNyvHc1cwjRiAJLo2ZTIpJpLTrzlBEZif+lmC5Ka8AuUIBaBnk5zC8PMRT4hsAiFmWJPylwpcxGIBPa04krTCIRdadsce1LmUjWhQVKpsWeeaC6p3IELHZZWymhlnSvVXHKyoOcNdSn2ptW5jMxFY48ISEEpQ/dH9LxHlRupW6jdbiIE9bTmEsxFEiCplKEpKlPWnGquBIpdKT/LubSIuN2tuUQ1nst4psLkaGNEz5x1aKTM1e3MJWIPbepw4/KelLlYWInJmucZc/FYC9w4vZoyV8pcBubiIt9i7RxRKWGsIZSkxq6ZAnVXSUXeYGwAkg08vQStUnOCInzC7jA5kQmXUXnI4nZiN7uFQnNJzEU/EMEQAESFGfKelLlS5jJoLpE7U/TQHCjVXPwm4iFDRJiYvGf+aS459tB/22mdi95CsegJo6yH61yxzCUKHbQjMbjldEdIZBHyCU57C+ej5mK6nTKXKJMRFSbF4sisWbwoOXqkZe7LNCbF8q2e9hYqJ5FeAzknn8veQrnORffuKBkPz5pl9PBtPcLbko/XVMpIgp5gpb2FXdVbKOBCq6T8S0Vzaegh23pqoydlLpnjU+ZiWwp5uOIyPtrvSZlLyxAZ45u+G+H3yOdQQiOP9u3uim+MufAHAaypXuHZlLm0xCtK0s8rtzDMXBQ9uKnenPekzJUyl54101MSxB4q9bkTrdmJKXOlzMW9ZqWxlTMXawxi+8IiShmp5prnda4azCUGdKiljJS5UuZKxlyipoF3ZSg1Ha4lgtQ6ws5Rc28RxfibCUmSuoVyHOtyzSWYixpFFiAdiTrdJ/CaU7fQIMhlCWuU9FHoaVNXfHK3UGguwVwiGZJLGbJVroYUI7XpNmuy2BPYH7pgTmdotKlSIcWVoM5l1lyCuSwh4xVDI0HsSZnLGHt62y2UmYuqM1H3kDsS4/OelLlS5pLRw5rqpdCZMldIDgiNYUprzF0GsVmz3nrblhp7g8xFWUyT8fGxJ2WulLlo7JHRQ4zEBOhJmStlLo25ggiU1O9JNZdETClzMTmm7cqQT5GeGPFlPnepWxib90hxXDFMZF9DVCupTZd42jf7wYgJLAl7C8N1LuFKh5mL7HEOZiRyn0f1e1LmSpkrirlIzyubkWhGj/bdcHBiJ9cYe1K3UCoP9ZLmEswlPh9r5zB7zaYYJE4NkbdSYA4ZyREvSCfuyn5A+7viG2MuZUaiwsIyV0dTWy30iPNTMzgR+Cn4q3vat/wWEvkG7xqyW+j1Cr9AeD26IzMPuuKNda5Y5hLpmuhIVLPmVHOlmktyC8PMJSIQpbBUc8mngf5bs05V7p6vmkt+JBR9HpQt0JNqrlRzJWcu8TQxVo1PNVcYPalbWIO5uOckP+og1Vwpc0XmPfJG1QA9rKleN4JCdmKqufQI3Vu9hQ0wV6gW1oBiT93CeeMWhubVy031sXo1dQtTzUWLdKzWJjW2igFT9VUqAuEfYUbLBmHqFjKLIEgj5qRKWtcMjVm6hVHoQfSRl/WhJ2WulLnwKWAzhMiEsrqyZmG5GagtrXP1VJ2rBnPxp8cDuz70pHUuYwCWnXylsqhYt73EXFTw8+fGaz59zSKoSdIrt51SJZXlrzExMr6AHIAcFo1FUP0F6fSn0PQnXvI0TFcVOjyJW8heIzGXaHnDjzqIT4r5ijCEOoy5lNK8fOgGw12rgSX1e5QzkmxPBSAqhoR+ZZsVmSfHr1A7ewvDdS59OxjPe6SGSelxT93qFuKPw8IpDl2Q/Ec/KiC1PnzFgAUR04Mt6dDA8tYG+AAQwZf40yadoPSAachkgTPm2YAdornEqBdpW0+ytKbjmMuyLIe0VVYgLFdQ1QcAWA4AWcfKkp0CVYgqVavqIR/hV+YyIOviywB5I5LgSZmBBbyMXnOowUifmQoAsAGCFqx4qEx+tW1bWRfkXOQ6FgCw7KGKj3zyTlkH5DMg4+KLAfE7SWq5xuS5udnPNUvmEnTG50R3kVtI7+CqjyZK+MH3wwuzpx+XOXWZu/wYe3iBPVQAC/vwxZipoomSv/eIt/1wdfP+6vrd/q4xNFO1Czkr5+IohaDC3bN0C0m8QTNVf7oK8hn3uMXZ04/Lvv4Y96Sl7rIhe2HezmcsAPzxkj9a9EYmZzbtL6/bM/PyQW9kCleU+nNWhjy/lqFZYjplZqohm1GoR9p0HCQupv1coiu+MeYSPy5t6+H5gJoTRVObMSmW893kWbOceEu5sd46CCx8Q5c9OD3jHDWQO/eNuff+VebNJzlHDwZJScRCk+Xqhr2le9aVVq73th8GfS7oy1o+ppakeY8UnJTORRJ1/GIFlavuiUsHPnnawPlnZE9bZi/Ih48lo37L2zc+/cT2yfs3Ta/ZUj0wZQ/kQc6FIhrx55KK9j8ZE3raFJodJiawGFJpls3MBj30JAAw+bZr5ZSQoYdf+85hLsuxkQfhRMk5bnHh4rPyF5zpHL9YgN6CJJzwff9B5kw/CE6G6N4UCx6eLt21duq3j1fX78H3fdZFHma1qPtHEZWBBc/vMse2Kp4/NZM9bdmCy97e/3dvdJYMsLciWRf7rSwGkMWJENg2271jWZUdY0fueG7stucqO8fshX2W62D6M27TUSbPSfPnImIPxVm05grnXrU0V1iISQAKsX5kWt362OPacLwMCtnC5WcXLjvbXkouEr5TEctVYxciHw8hfMktC5Uq07c8NvHz1f6hSXuwz8IYUtWU8RaSby88odTxjxTt4YHBf3zPwivOAYUsfhMfEpIVG4FrLoQQxIkTxbd3cOrQiicPr3jSn67ag3mMIU2yJZtbKO/nMikptTcjus4l3EJ6F4bRI0WgjkUP+bT+kWLunFMGvvHBzKnL2EWiGqeBRZUagZH3yqGxr99ZfnCjvbjfgjQ0yBm1egspwRlDBI5O973vDYuv+2jmNcOzPyqMJHJUpXX79n5n5eSarc6iAo4rEAUgUJ9TEZ6ZyuONofhlvPyzRA+GFaYwgR7jbcduTeXMtsgttAGq+qgKB7743v4vvAsjxoeNQ0deiIQKFz+saPzaeyd+sgoUcpZDoxpnM6PmwhkvvqhwembwqnOHvnkePioPYkQ2hGf1qDiMEBq54ZF9P1wDMlhUWj45FGX6E6eeNjGXSL3B5Fuv7dCs2bFRuWrl3IU//Gj+/acyDuKpzNwsSO9tMH37U6NX346vlmMTGyki9lD0+BBV/CU3XDLwsbc09aiO3LNp51V3w7IH8hmE41DMxN1WMpfgVrtD0WMDVK6CgdzQrZ/C6PFIYjG36MEeADH0PNh/8ZuX3PgJVPGxLgOAUJkcjYXbB3AwqPjDKz6J0YMzp+YcFQDIg4s++PrX/tfH7QV5WPaw/JQT3jZoLtUv4A9SVXZlRGguucgk7QZkCYNcuEpAbTiZVQq4hjoXYS6rLzt08+WZM07A18mljnITFrDwm3t+4bzTF//0Y6hUCSVBUn4ILFSsLP3ZpYUPnWF5Pv7B2dNWxAIuVp39Zy47+bZLQH8WVn16/0TlPfhqEI6LyJppDlSrt9BYqdC+qXpO+P+SCyPOWWd0aOArVvEHb7jEPf345qJHLNexPL//wrMWXvO3cHSK4VXVXFgJHp5e9PUP9F/0JoIepwlwVhbFUOGNx570i4/ACkQoJu8hPxyl2On35yBr5rGH/SI2I7GDFLtj+0eKA1/5m9w7X9ci9NDlOJYPB69+X+H8M+BYkQqiQJs6NhwrFj58xuCX34+zb6fp6KGLYmjw3a9d9o13ekdK+MtQ1kxe1zy3MMxcuLQoVD2fE63HHlr9C26IQJI0j7nwVbTheCn/gdP6P/cOppJatrhzs/j6i5xjFuGiFb2lcWUWoBnPOXbRkh9dzK5W05grvIBjIx8e84W3Dp3/+up4GX+phpmWM5cS5EgS3SHMBSxU9e3F/Qu+db64q1q6iMJyXrVw6NsfgsUZ/CW9hWwAi5Wh73zYedVC5iO0cnFkn/Dd97pL+mEV6wmuyMxzC9U6V1OYS4pANdvHTEZ+nVlzwjqXZSHbRhPlwpXvcJYNteE6MSKzLR/2X3hm37uWo/EyxpAN4ES5793LBy48k5BX09L56IUr/D7MHTd47D+8xZusUEXWXuYSnoJ0OmhDQTuYiyoIq1R1Xnd04RNvxU7MnCv2uhYAg1edK3gKAWsR/rKFvBVauHAG0asu/+u+5cN+ycNBqNWaK5Se8+EKjOlZwmPMe9iqP/Yo3YEmxS5eAAAszvRdfBYukmPvvn1Xi3iJ+XNOyZ19CixWYLGSP/uU/DmniAJIexbuZkR2IXPUpafBYpUHwlZrLqV5ktR6mYxX6jwUUa3cz2UBq4Kz1L4LzqQ5R3suklgEwQsue5sFIYII/wP3Fkr3VjsWIKdl+KOnZo8bhBWfyLFw5XyWHRoxmitww3mXkpgT3QbNxfUcmVZdnMmefbK9ZICUF9oNIJxkWIVz32AfM+Qcs6hw7hsIrNuQ/SgL4MbFzNLC4Dkn+MWqZdMqgtxb2Ay30MxciPwuHIFiYg8NRgHTqMGJ0572gjqYS9zVyMq9aznruGj7wp2vCAzkcmeemDvzRHsgx6pmbV+kKWXoPa8hjUbSpVV8oLl3C8PMRc4E/pPvygjSHDkJagg9sZWK4JfRw0BWFYIlA5mzTiQ9h+0OP5zCLQT63n4yuzfwaWn/geHOIWAteNOyzHDBL/k4E8KHSe9YtcvHtI89SX+PVC2RccPruLzHTW+q5ydNqSDWHXsa288FcN3UXX6McyzpTG07f9FFLlXuzSexO61DjorcXbllC/InDU0+P2L3O7zCpWJoDtATyVwCYRRDAa8rWXOLmIuHIM93X70E3+I+70xt+yKXKrv86Ozyo/GxdEhctCzappg/cRH0SGtUUD1tEXPJm8Is8aiDlmouyTBgmxAgco4fajtmwgvvBOq4hck0f8Ig7TFrUo1dSc+DwS4s7xGNR7itt0W9hWFDSJV99tIFHXelOnhlhvubg5545mIRCNuYJIluF3MFuTpWFIB1pKcr2XIKGckHqjW/J7yXVE6lpdRbfN+suQRz0QRR/KBSyqg7a05c56I5nvhL2/CF/0/zWsZ6cpHTFfDXHGTNMZqLKgtCm4rZyDm+AcXemOYyP98OoWKlJy90k5ZfrFIriFzRRFMQavYW1s1coqVEdCS2wC1U7Ua5rxVZcKLcpHPdk8ubwPcbm/hhqIjVxVzx6BHFf9Vtoi2tzIoONmcmSavrdgu1nkcVPVi/7xntySvdhIXRMbN70ryhxzSBJbavObnm0h1LMiOxztgzh8zFy/PAAf4OAqCOsVs6dtGSanHnBG5vVRJeHShRe0klrzk+9miaS4p2dO8irYXJ1Ys4M7r+Olct5sILIivjeq8cwmkQHaiTrqhFCip+sVraPgGyLoL0bBl2ncahhz6wMjL2RGkufvWDH2cUxgRSLHrqrXPVZi6KRoRA1vX2jFU37SPf6BgzuvMWPf3Tmw6X90yCrCN5iXNc5yIf3aC5+KYiuaWVrxj0JNnPRfAiBRzS4xjU22Udz19LWyBtgErVypPbpPiWLtMi53Dsz3txJZVtNZx75qJ9GiHFLmfQQehiPlB87EneW6jhhAc39rfMmEH+joBrl1dvwq9J06DohRtbLevw6l1Wxglm47VQc9H5fDJvUhnPowS/ylpi1BzmksINhKCQra7b7b08gkme7E5Pl7bwGDzLmn55bGLdQaeQIROR2sZcHEN4TrRMLSEzunnMFYQ04i2SHWHTtz+NVWq7m0c7dJEMet8dL3njFTblqI7Yw0RTlGIXHYYJmUtUSHgpIyr2NJW55OAHkVXIle5aC8dLZENWGoTUhbtHgTc+M3L3Vrs/i4d11IGeudBcEcNl5D7fljOXhBI8XinveK8cmr7tSSzmUxbT8EMm0ez53abi9gk7TydbKvOam+oWGgQ/Hw9CZDxJedT0NsEMjcY0l8xcZJFfRb7tI9Cfm77pETg63Qm7IDpokRll1dHyrl+vd0j4qQc9MX5PXZor6CHhXdhsELeeNbeMubhIw3/jIORWd4xO3riGTgHroEvY1oUg5q8dK9aVdk6CPH5Su9IWqKbSaofGrN1CA3NRQmS/CM8HarXmkplL/G4qynxoD/ZNrVhTXb9HDAub54vMTgSTGw7tuulFZ1EODyln7f01xx6qMzQCypO64smJTeQWyowpo4dv6xG3eluYi4c7hiUHoGJl7J//gPujqUCbz4sarT7a/C+PeSWfj+aIrVQ0Q3ORCyXFHrqvSClltIe5ZEMIIcuHYLAw8+iWyRUPkyA0rysbCELggF03vTj6xD53MAd9ejPVjj1N0lwKcxHZj2OY3JGoG0KyylZ0tewqy9GLglSGoQYOkfJozCXSabo8Hwz2jV97b2XtToyhztmq0dqFfDz4d+KFg1t++LQ7iMkrAXqU6U/NYy7aIYSAkPEJ0NNInauG5pKZS3XDMbzwmETv8Odvm7+2EELY+JmYWX/ValjFD22JKp2qcwubq7l47szQwyNQMvRoDBckJ3qVNHilHlrYCuKS/gIxU86HoD9XfWn/6NW3M1toXiVD9FEwwNr41YenNo85A3jMb4cwl4g9FEx40rbESJyCQsSko6cZzKU9O8mD9uL+6d8/e+T798w3IkM+Tn22XPf0vj9uzSzOQy8WPa1mrkDGx6Kndcyls5qFPDzxbvz6+6dufZwO421tEtKehTwIXHvPbZu23fBcZnFfMvS0mrl4a6I05tfY/GWAl5oJq1kzS3kaZ64gaeL2OEL2wr7RL99RvGstGcbb46KMomfknm0bv/GoszCXIO9pkebSmItfqEDGt09zGZ8NKNJqOq0slzn497eWHtpM4lDPYoii5/Aju9d/cbWdc3H7s3ggplQ6DU/75mqLF8jm2i00oUfMiY7Ie9rJXLw8xg4NIsvFh3vwspvKT2ztVQxR9Bx5av+6K1fhm8a1oWh5jkRPW5hLaq0nMt4Qe9rMXAFLUgiROmvWRTPegUt/yTHUU/mQQM/zl9/vV6CddXhreI2dyE2vc9FERzOgg40ZpExGdsi2XXPxA1CwLNBDlw/xQ2vK1RGGod7Jhyh6xv687/nLV/pljJ4EsafBncjhrvjAbFQrFUnQQ7b1qOjpIOaisUdOq31o5TNoxtt/yS+LKzf0BpdR9BxctfP5y+73Z3w7j9FDVlTsaUWdKyF6+JRWHoU6jrk0UUbHK2UzqAr3X/brqT+u7XYM4WKFa4/8adsLVz4APYSZS1S7zHlPGzWX2IqvBC21qV6tpjbdLYxlLvkFvAEFe7JZ13Kdkc/8dvzmxzCGaN2+uxapseNC6a0b133+f4Hr2JluYi56upkTTWHD/uJpa/x+rsbqXGG3UNNcYebixxoUYvBDTx1QyB740p2j1z/Ipm53EYaoveOAbT95btPXHnH6MpaNNVcXMZdoTdTmA+m+YFPqXCFiYkvOmo2xh89Jxf/Aj9QG9qL+Q9+7b+RLv2fTpbuhiZF0N+OJz5u+9siWf3vKXZTDbMU+b6drLtFKy7QYrcYrscckyrTgFI49ShIlJ77SjjND7JF/WVL0kDYUapSRvm178cDYisd2f+I3cLqCa/id3fuBacsG/nT1hU+v3HnLhsziPnyG8JPk2tYVL7fA1lbs+lA90lwmD1dIthO5bcyl26wMQz50j1owde/GXRf+qrp3nD5dqzPTIVoindk39ezH7zmwckd2aQH6OJDGoaf9bqEk9fWxnqIjUYoyUmBQvmsMLSr9GIJTVKVCrAZiT2CG4pMLPegs6S8+s3PH+TeWntuFMdR55Q7kke6wtQeevuCu8WcPkCop6dioFXs6TnMJ5hJj0diujG5iLtlK50kDxtBgX3XvxI4Lb568dyNg0qwzIhEVXC44uHL7s5feU95XxM2pBD1xsadT3MKQjlFG3NVGT/AEMe4SBX/HdKYaY0/dmsvEXPqpx6+BHgKFLKrCnVf87vCKJ8hjAOThIG1aeOs4kes3v/jCZ4nZU8h0cIeGXqngWbOEIXUkI50TLYiIg0MSSh3JXHLKKUkDbDNiQ2XvNXfPbB879l8/gP9n+x5fh3fk2Pj5Fpu//fiOFevcwRy2/nFrc+3Y0+DEXX7RIn68oUpFqF9WHlJGamEd6hYGW58E3aqHroR3bhEB3AmKLOAs7j/080d3fPI/4RR+9Glb0moquLwpLLh23PhCZiiPcRPfmdq23kKtSqprruBhLgz9NHsTY3612BMS3RJzMWOPA16jtkjmmpusOSL2yDhDluUjZ3jgyN0bK/snX/2ri7LHLyIKqHUP/KK/rrx7ct2VDx55/kBmaYHQVuyOnPg6l3Dk1XnNcpqitQeRCyXt50pe5xI8JJ1e9c2BWsroVubSoxRJ3DzkLO0vrt275SO/nn52dyulGRVc488deOaCu8bXHeJtqbHo6QLNxfU82VVISIBkmiKkiH9GKPZGsuZZuoUJmUt7WhaFlAftwXx1/9TWi/5j/P7NeKxp8y0iJrge2P7cpX+aOVByB7NEcMWip2uYi2JIND3yEXeBIa32UHSq5goQw9s31aEC/EsizaCHtl1x58FbnsFxCDZtuzTei4MF1+5bN6z77APQR3bBhR7bAhyn2DvVLYwYgy/OtlbK6CrNZWAuchlIaA1Cl49AxgF9mZ1fuXfv9Q+TRuMmyHvylsAG2378zKZrHgb5DK6ud9JO5NjewnCdq8ZDFMTp1UsZnVLnmgVzSeihVEy0D7CcocKe7z+08+sr8eyYuR2kRwZmANt66ZuPbvnBU+5QHx70KKrrtbzm7mMu5ebEz0ytmfcomw6NiVGUW9gyzSUHGyX2qLqUSDN3eGD/L5+ujpVf87PzQMaZE4uImj2wCjdetXrvnX/JLC3UM4Elvq+ZORrKM3Laprk09AgZb857hL1Yn2KXLd9Z1bkSKPZI9Eh6Qe6g86C7tP/Qf6/3i9WTV3zEzrmzxBBDz4y/7soHDty3PTuM9wFKJlaNGns3uYWGxIB/NLIroyc0l4G58PfUpnELIA+6w/2j9738l8v+4E+SDpBGu4goerypygtX3H9wZV3o6XrmEpCSntYjF+HF3MJ63UKpAYj8qIxNxpay5GaJm6KkNMGiJne1NZfmlirj2cSGBIKhpYWxB7f+5dN/hMUqTqsbwBBBj1/y1n3mgYOrdnKrUBr71SVd8YrjHKe5wlXI4MF3oZbQLmUuY+83l/3ckEVVnA+N/d8rL33qf2CpWvdgYYQsip5Przz80O7sUQVYxYm67LN1S1d8uEMj/CkiNI14Wo9SUO0ytzAhc6l2Pj5HqAozS/rHVm3bfOWfYMXnbeEJFgnPsOK/+LkHD63amVnSR9HTk25hOGuWqpC0qX7eMJd+G1kW9GBmuP/wfVu2XP0AS4YUCWBa1C20wcYvrTlw/yuZ4YLSFxaj2LvVLTT2z9B7JihldLnmSsRcysBs/NwQC1ZhZmn/yO0bXvnuI8CJT6ip1/zy957ce8fmLEHP/GMuJSsNCtTdVedqmLnE4z9FQIIedJcUdv306X23vIAxFF0vozu5dv9mw/Z/fz6zNLli7x3NxdOjoH9GPO5JkVtJOzS6QXOFmQsRdRa0v2Cr2nKH8lu+tebIY6Slmo2zVBaNPaOP7938rcfcRXn8tIqkeU8PMpeoI4nhCr2suXTmovVkWTTh1jrbcpyXrlpVGZk2CHuIAAAzI8UN/7Qa74W1AX3YSYLewnivucYzkcPP5wpEkzAmEszQaKzOpaZ0Rj+FDVeoHz3tiD20AUU6cfz6hdzCsOYKM5cmVhFEdp9b3j25+aurVVUayIxN1zxc2j1l99FndcWip5eZS8RvNh+ovjpXO9CDjBai4jVT69KMHrJ9L8RcTDTRIAGQh9yh/MH7tu255UWSDHEmp5vYb1mPZdcQHXmZBD09ylxB5MMngcp48Yfy9MJQXFJFbjvrXA1prjBzhaev+5a7MLftR0+Vdk0wIiOivbRrcuuPn3UXJpz23WW9hXoDjGJGhJiL32+Uvs2ljJi5hQHmWlGpaCpzqZkE6cvIOpXR8rbrniK+PvmEwNpy3dOV0TLIRD4oWd29IMUncQFaOLfQXMMJdcXTY1NPb5K8hzfJiAg07zSXwlwqhoAFfZQZzI3ctfXIM/vxphwbHHlmZOTureRRFbE7cuK74mf5fC4hKo2t8qH6ceR+LhFmDMAy7nhRc3aRQYo50dyCbe5O5Fl2aDSDucLdsZiAkAd3/GItTZW3/2ItznvknIadYjmjp82Qvau5VOYSooRs64lFTzuy5pYyV9AdS+4t33IGsoce2l3aPo4scGjNbmcgi0i5rGaNfR4xF49/wI1Bjzy1qW1Zc9yet2DTk6GPTPF7gqxZZy7FV8TTn2xvtHRw1U5kgepkNTecYfxljj3xzCUooGN7C+tiLhGPxcbCTtZc9fk9NA9IornYRTU2wViWnXcPrt6F64U5/JTJ6NjTI72F0p0Wc2ZkNqcUFoGe+cZcsgaBlt2Xmdw4ijdK92XwjunI2DO/mEvJBWlTvcHvma/MpYQZ2/KKZGOOrT+sT3Usta3E2mb+Tu+Kr5e5tAogfQK5wc5hq215jyGbUb0WQ5V0DphLCjPCI6ECNbz5VT313HBTHfOadS5T6JrVPvZIF75GV3y9zEVzAyHjXQN65jNzcVUfVyXt+TqX4hYSzIQdCvxNlgPRlTLXXHVo9J7m0s8Mq0JiGS+TVcpcsbEnZS7hd9OWVkbwip2oKTOeJc39jpx2uoWmMWEpc4nkRmqA0VSCYmWREXdtQk+tnchBJKjVoSGqho25hZq1kwA98ZWKDt+JPEvNJZhLcDRRYe3Ims0tBAzdaguBIkwUdTZbt1DVXDUrFSlzGdATPCtD0vI916Gh1blS5jLUj+tmriACtdvvaUOdK2Uus62llIx0v0ct4Yn9rLQWNr/dwpS5QpsOkqCHOWGiIzFlLtXpZq7uvK5zMWApo4k0TUMiUMtmaKh7KsLdYVLFoAkdGilzzSFzicZItx3o6Yg6V8pcs2GuoKU1cAmbNr8ndQtDm42ST/uOqONKjvksu+Jr1LlC9WMxsDwAn17KaMb0p5S5Zldj5xiKmP5UcwKLCQTarlye4mgBKaL7QG/dZDI+3LHA3IJZzw4zfLzULdT7LoxehtZ1pF+55nVoRGTNYT2BXxlMKJvz2JMyVw8zV1CNb0nsSd3CoP0t2X4uiRM6krmEnU1lvNS/QlkzZa5QZ2rP9xbWxVwCM/acoydlrh5nLqlp0+JGorCu5zb2pMzVi8xFwCIaFF2pVXFu0ZO6hQ2gpw1d8Y0xF22kIdM5RPPN7PKelLnmCXPp23qakDWnzNVA7Olot5B7Tjp6EKAUNrvYk/YWziL2dIdbGFJaFFK0qX526EmZaxbo6fQ6F6+4aS5PgB5k8SRaqY8opjX/4YinnKR1rh6uc9VgLqWldS7Qk2quBvKe7tNcgrk0IzHhZDzpHJEoJbnYcvda/J4K3kIQVSAMbUSPtvMT7yVNewujFDu9jqbzY8qatdIFVWFyt556+VPmMqKcpi9B22Ty/h5xtciPdGydS3ULOUI09ODv02JqxH6zePSkzDVPmYsFLdLOUQd6Uuaa55pL4S8yuN1NNRdNyCSrQx4IFNoWnjIXI192ZqQcqA7FnjLXfGYuIA8yp3Oiw7OSZR2UMlfKXBIelEcZswhkdgvpM5HMVnXivubI0QiJJ+5Kzb9BEThsSARyKUKxs44wPXxKPxhoq9DYQ5W52Jkx0ZnpzGiSjb05LWObTy/7CFrOYXA9+DHUmsCinpnQm0hN9aLGHnl6VfSoTnQzNZe+EyD0lBPOrJGt4ya/J2QXJZ6hER5TYlKjUmxuXLHPxi2U73vTmSG3sXJLRMzQIDgzd8XXqHPpGzNC6LEs6/8By0tcIc3TqjQAAAAASUVORK5CYII=', 'badge' => 'iVBORw0KGgoAAAANSUhEUgAAAGAAAABgCAYAAADimHc4AAAHeUlEQVR4Xu2dTahVVRTH/zstI7BJqYiaJSJo0peT0ExRaRJKgmMnITpVbOggAgkEEZwI4SC1eekskooUGvUhmSGFIRFEBmFRfv/jf1zLlld99+x7z73nvvv2Dy7e9+67++z1X3uvvc7+OAKFQqFQKBQKhUKhUCgUCoVCYSikJq9C8iGVl1K6pX9JPglgjb2eA/AMgCcAPAzgGoBLAH4E8BWAkwBOpZT+se9OA3ArpcR+6khSNj6UUrpp5T4G4BUA6wG8BGAxANXzEQDXAfwB4AKAMwA+1yulpHreY99IQVaCVZBcSfI9kr8wjx9IvkNyUSjrTrm5dNRpkZWta+QgG2TLyibq1Dhq9dbK9H4FyRMd1t0ieYPkTbJ6H9HP+r0+j59dJvkuycdDb8jCxVcZVpbKdHqpk5BtK6xOyXt8a3gFzAlvk7xqFsrA6/cRvBtyhr7nnCWpEHZXa+5GEH8NWZXhqGxdI4dOW2SjbK3CbWtOCEbOIflxsEituV/caKHy3jRjp9cQv/obfce+K3ppDPcj2iab5+Q2jkYI3l8QWti1Hlp8N2Jo2tXNCeQd8XeFnthEg4iocchWod61YKg9IYg/m+T3VhGv0CDweC22PajFhR65zSrROa40jdssDWYPxQkabGUoyRkkT5tFMWYPCneCrqUUsjPDqTIlfWbhZtDiO267tJAm0qbR1P4uQivbN0TxHR88fyI507MvaxTKxPQ7fSZyB9p+cCfsG+h4EMRfZQY2NbDl4MYecGNDvQ600CiEJwxy+qpcJ9TuLiHdOg3gZQC6s+z5JqlHdFes1w0AL6SUzpnBSwF8A0AZkGyqbVdDuBZfAqic4LMB3ahy2TpYgRtMfE01DFv8yi5NT9i0wVuh3nqvqQR9NmzxRTVtYtpsqCu+G1Qbkh8C2GQXa8MBVYO3Cv9lc0tCczcz7fdtOECoF6hBH08pvVFX1K43Ng7JpwCssxZWu+cMAAksYzVNoQk1ofdthMSINFHd1kmrlNLFOrbnCPmatbK2unnEx4LXgerlP7eJh0f1RGlVixwHVINLCAFtovAng1+1l963FRI7G4ZwrbpSOwQBWG6ltRVjI14HrS84o1Qv16orOT2gut1uKcuYLHgjcK26kuOAR7uWVnBqa5XjgMIAyHFAtVZbqEVtrXIc8Ktduq9F8jHHtXGtupLjgLPFAV1xB7hWXclxgCbhxCike6OKa+NadSXHAZ8C1fyLvlPC0L1IE2kjjaRVLWo7wOY2Tpn41carwl1IEzlBm8tqzQOJ2g4w3i8haEIUgqRRbWrHc1vr1A2GBpinzdu5DhxXfILyZwDPArhSd0tljoDTUkr/AthvvaCMA/8jLdSY95tGtScGc3uAmAHgWwBLbGEmx4njiFq/NDgP4HkAV2Vk4z3ACtQu4ysAdpuSZTC+vRQpdps20qh2dMhqvdrirV0IKaUTAI7aIrgWyKcqsl1T+keliWlTbYOvS+0Q5NhgrO9pGfBrG5C9G04l3GYNvC8CuKzEJKf1i6weEGJbSin9CWCrdcFRWBIcJm6vnLDVtJAmtUOPk+0Ac4JC0fSU0hcAdtpyYFbXm+T4BoCd0sC0GL79YTfywSFs0h0VfFPuQTUi16BXsseAiJ+/sjDke4Z8YBpH3LbjALT3p7K9l9Dj9OUAawEexnR/oIpp99w4OsFt+sQ2p3m+31cq3tMYEPFteHYHuNlOOyo1G6f01MXXSc7NZmvt/Z8T0XcPCOmpbkC0U1jHQNUTtGtNxz51JHUy4zZI/E06RquNyjn7Pyei7x5wJ5bdFl8V03qo9o9+ZOJP5p6guqsByZbGxReNOcDS0+iELQA+CHfL2Tlyi/gWeIVS2bCl6ZY/UDrODh8a0pmtpohn0g5ZotH+meBc/DyZGbDH1PGD2aNKPEy+x+o+2HNfg6TDCVvD8c6mj442gddJN1qaYqmOZQ300N2wCHfM60n+3tJZronws2eqW3XmoN873JEjOGEZyXMj5AQXX3VaNpbih3sFf4zALJKfjYATXHzVZdZYix+c4AOzDjYfaSlDipmO6qBplKwHgkxq4hNGSO4NGVLn42wGga7h19kbGkaj90QjT0eGtCOcbh/kKXcvW//uGKtMp1fC4LyR5N8hJDWNp5m6xsYpEe/rEpywmuRvA3CCi6+yVxfx70NwwlKSFxrMkDzTUZl6pMH45fhNEZywuKF7hZjj6+mIRfxuhKefzCV5po9w5GFHZcydUmlmvwQnzCP5XQ9OcPH13XlF/B4ITphP8qI5oU6K6n+j78wv4vdBcMJykpdqOMHF199Wp9Xjw1sLPRAG5rX2XNIHPQ/Opxf0XM+1ZcBtEJLVwj7J7ROkp57xbLe/neybAUaL0BMO32dQ9kH3cGn5A8LWmf3piOfDeOBxX7/zpylOrYm1YREGZU1Z+Pqyr+P6FEPt40GFHgih6FiYrTtWQs+Q8IVykktskV+L6HpfPdV3SNWY2oRQdJKktgxO2nw/55Flo0T1yGIAR0z8Nh7WOnUJ/2PHQpILgxMKhUKhUCgUCoVCoVAoFAqFQqEwkvwHyEelmsO9wV0AAAAASUVORK5CYII='];
    return base64_decode($png[$k] ?? $png['192']);
}
/* The member's live stream right now (host checked in within 30 seconds), or null. */
function live_now($uid) { return row("SELECT * FROM lives WHERE host_id=? AND status='live' AND beat_at > NOW() - INTERVAL 30 SECOND ORDER BY id DESC LIMIT 1", [(int)$uid]); }
function lives_now($me, $limit = 30)
{
    $mid = (int)$me['id'];
    return rows("SELECT l.*, u.name, u.photo, u.soul_first, u.is_verified,
        (SELECT COUNT(*) FROM live_viewers v WHERE v.live_id=l.id AND v.left_at IS NULL) AS watching,
        (l.host_id IN (SELECT followed_id FROM follows WHERE follower_id=$mid)) AS followed
        FROM lives l JOIN users u ON u.id=l.host_id AND u.status='active'
        WHERE l.status='live' AND l.beat_at > NOW() - INTERVAL 30 SECOND
          AND l.host_id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$mid) AND l.host_id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$mid)
        ORDER BY followed DESC, (u.spotlight_until > NOW()) DESC, watching DESC, l.id DESC LIMIT " . (int)$limit);
}

function redirect($u) { header('Location: ' . $u); exit; }
function back($fallback = '?page=discover')
{
    $r = $_SERVER['HTTP_REFERER'] ?? '';
    $host = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    if ($r && parse_url($r, PHP_URL_HOST) === $host) redirect($r);
    redirect($fallback);
}
function flash($m, $t = 'success') { $_SESSION['flash'][] = [$t, $m]; }
function old($k, $d = '') { return $_SESSION['old'][$k] ?? $d; }

function me($refresh = false)
{
    static $u = false;
    if ($u === false || $refresh) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = row("SELECT * FROM users WHERE id = ?", [(int)$_SESSION['uid']]);
            lift_suspension($u);
            if (!$u || $u['status'] !== 'active') {
                if ($u && in_array($u['status'], ['banned', 'suspended'], true)) flash(suspended_text($u) . ' Contact support if you think this is a mistake.', 'error');
                $u = null;
                unset($_SESSION['uid']);
            }
        }
    }
    return $u;
}
function require_login() { if (!me()) { flash('Please log in to continue.', 'info'); redirect('?page=login'); } }
function is_admin() { $u = me(); return $u && $u['role'] === 'admin'; }
function premium($u) { return $u && !empty($u['premium_until']) && strtotime($u['premium_until']) > time(); }
// Free members can send a limited number of messages in total (same rule as the app); -1 = unlimited.
function messages_left($u)
{
    if (!$u || premium($u)) return -1;
    $lim = (int)setting('free_message_limit', 4);
    return $lim > 0 ? max(0, $lim + (int)($u['credit_messages'] ?? 0) - (int)val("SELECT COUNT(*) FROM messages WHERE sender_id=? AND (kind IS NULL OR kind<>'call')", [$u['id']])) : -1;
}
function age($dob) { if (!$dob) return null; try { return (new DateTime($dob))->diff(new DateTime('today'))->y; } catch (Exception $e) { return null; } }
function online($u) { return !empty($u['last_active']) && strtotime($u['last_active']) > time() - 300; }
function ago($dt)
{
    if (!$dt) return '';
    $d = time() - strtotime($dt);
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    if ($d < 604800) return floor($d / 86400) . 'd ago';
    return date('M j, Y', strtotime($dt));
}
function last_seen($u) { return online($u) ? 'Online now' : ($u['last_active'] ? 'Active ' . ago($u['last_active']) : 'Offline'); }

function avatar($u)
{
    if (!empty($u['photo']) && is_file(UPLOAD_DIR . $u['photo'])) {
        if (!empty($u['soul_first']) && isset($u['id'])) return photo_src($u, $u['photo']);
        return UPLOAD_URL . rawurlencode($u['photo']);
    }
    $pal = [['#ff3d8b', '#7c3aed'], ['#f97316', '#e11d74'], ['#06b6d4', '#7c3aed'], ['#10b981', '#0ea5e9'], ['#8b5cf6', '#ec4899']];
    $c = $pal[((int)($u['id'] ?? 0)) % count($pal)];
    $i = mb_strtoupper(mb_substr(trim($u['name'] ?? '?'), 0, 1));
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 250"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $c[0] . '"/><stop offset="1" stop-color="' . $c[1] . '"/></linearGradient></defs><rect width="200" height="250" fill="url(#g)"/><text x="100" y="155" font-size="100" text-anchor="middle" fill="#fff" fill-opacity=".92" font-family="Arial,Helvetica,sans-serif" font-weight="700">' . htmlspecialchars($i, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</text></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

function blocked($a, $b) { return (bool)val("SELECT 1 FROM blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?) LIMIT 1", [$a, $b, $b, $a]); }
function matched($a, $b) { return (bool)val("SELECT 1 FROM matches WHERE user1=? AND user2=?", [min($a, $b), max($a, $b)]); }
function can_message($me, $oid)
{
    if (!$me || (int)$me['id'] === (int)$oid || blocked($me['id'], $oid)) return false;
    if (matched($me['id'], $oid)) return true;
    if (goodbye_state($me['id'], $oid) === 'them') return false; // they ended the chat kindly
    if (val("SELECT 1 FROM messages WHERE sender_id=? AND receiver_id=? LIMIT 1", [$oid, $me['id']])) return true;
    $t = row("SELECT msg_privacy, status FROM users WHERE id=?", [$oid]);
    return $t && $t['status'] === 'active' && $t['msg_privacy'] !== 'matches';
}
function new_chats_today($uid)
{
    return (int)val("SELECT COUNT(DISTINCT m.receiver_id) FROM messages m WHERE m.sender_id=? AND m.created_at>=CURDATE()
        AND NOT EXISTS (SELECT 1 FROM messages p WHERE p.id<m.id AND ((p.sender_id=m.sender_id AND p.receiver_id=m.receiver_id) OR (p.sender_id=m.receiver_id AND p.receiver_id=m.sender_id)))", [$uid]);
}

function base_url()
{
    global $IS_HTTPS;
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    return ($IS_HTTPS ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $path;
}

/* ---------------- GOLDEN HOUR CALLS + KIND GOODBYE (No-Ghost Promise) ----------------
 * Golden Hour: two members book a voice/video call at a time when both are awake (08:00-23:00 where each one lives).
 * Both get a reminder 10 minutes before and at the time. Reminders go out on normal traffic (no cron needed).
 * Kind goodbye: end a chat with one of 3 kind messages instead of silence. It counts as a reply for the Kind Replier badge.
 * Same code in api.php and index.php. */
function goodbye_texts()
{
    return ["It was lovely chatting with you, but I don't feel we're a match. I wish you all the best!",
        "I've met someone and want to give it a real chance. Thank you for your kindness, take care!",
        "I'm taking a break from dating. Thank you for the nice talks, and good luck!"];
}
function date_awake($ts, $tz) { $l = ((intdiv($ts, 60) + (int)$tz) % 1440 + 1440) % 1440; return $l >= 480 && $l < 1380; }
function date_tzs($me, $o)
{
    $a = $me['tz_offset'] ?? null; $b = $o['tz_offset'] ?? null;
    if ($a === null) $a = $b; if ($b === null) $b = $a;
    return [(int)$a, (int)$b];
}
/* Up to 8 suggested times over the next days: 2 a day, evenings first, never when one of the two is asleep. */
function date_slots($me, $o)
{
    list($ta, $tb) = date_tzs($me, $o);
    $evening = function ($ts, $tz) { return abs((((intdiv($ts, 60) + $tz) % 1440 + 1440) % 1440) - 1170); }; // distance from 19:30
    $from = (intdiv(time() + 1800, 1800) + 1) * 1800; $days = [];
    for ($ts = $from; $ts < $from + 5 * 86400; $ts += 1800)
        if (date_awake($ts, $ta) && date_awake($ts, $tb)) $days[gmdate('Y-m-d', $ts + $ta * 60)][$ts] = $evening($ts, $ta) + $evening($ts, $tb);
    $out = [];
    foreach ($days as $c) {
        asort($c); $pick = [];
        foreach (array_keys($c) as $ts) { if (!$pick || abs($pick[0] - $ts) >= 7200) $pick[] = $ts; if (count($pick) === 2) break; }
        $out = array_merge($out, $pick);
        if (count($out) >= 8) break;
    }
    sort($out);
    return array_slice($out, 0, 8);
}
function date_text($ts, $tz) { return gmdate('D j M, H:i', $ts + (int)$tz * 60); }
function date_row_status($d)
{
    $at = strtotime($d['at'] . ' UTC');
    if ($d['status'] === 'proposed' && $at < time()) return 'passed';
    if ($d['status'] === 'accepted' && $at < time() - 1800) return 'passed';
    return $d['status'];
}
function date_json($d, $meId)
{
    return ['id' => (int)$d['id'], 'at' => gmdate('Y-m-d\TH:i:s\Z', strtotime($d['at'] . ' UTC')), 'type' => $d['type'], 'status' => date_row_status($d), 'mine' => (int)$d['from_id'] === (int)$meId];
}
/* Book a call. Returns ['error' => text] or ['id' => message id]. */
function date_propose($me, $o, $ts, $type)
{
    $to = (int)$o['id']; $type = $type === 'video' ? 'video' : 'voice';
    if (!can_message($me, $to)) return ['error' => 'You cannot message this member.'];
    if (!matched($me['id'], $to) && !premium($me)) return ['error' => 'Calls are free with your matches. Go Premium to call anyone you can message.', 'limit' => true];
    list($ta, $tb) = date_tzs($me, $o);
    if ($ts < time() + 600 || $ts > time() + 14 * 86400) return ['error' => 'Choose a time in the next 14 days.'];
    if (!date_awake($ts, $ta) || !date_awake($ts, $tb)) return ['error' => 'One of you is asleep at that time. Choose another one.'];
    if (val("SELECT 1 FROM call_dates WHERE ((from_id=? AND to_id=?) OR (from_id=? AND to_id=?)) AND status IN ('proposed','accepted') AND at > NOW() LIMIT 1", [$me['id'], $to, $to, $me['id']]))
        return ['error' => 'You already have a call booked with ' . $o['name'] . '.'];
    q("INSERT INTO call_dates (from_id, to_id, type, at) VALUES (?,?,?,?)", [$me['id'], $to, $type, gmdate('Y-m-d H:i:s', $ts)]);
    $did = (int)db()->lastInsertId();
    q("INSERT INTO messages (sender_id, receiver_id, body, kind, ref_id) VALUES (?,?,?,?,?)", [$me['id'], $to, '☀️ Golden Hour call: ' . gmdate('D j M, H:i', $ts) . ' UTC. Update ZAVENTRA to answer.', 'date', $did]);
    $mid = (int)db()->lastInsertId();
    goodbye_undo($me['id'], $to);
    sync_bump([(int)$me['id'], $to], 'message');
    notify($to, 'date', $me['id'], 'new|' . $type . '|' . $ts);
    return ['id' => $mid];
}
/* op: accept / decline (the invited person), cancel (either one). Returns '' or an error text. */
function date_answer($me, $id, $op)
{
    $d = row("SELECT * FROM call_dates WHERE id=? AND (from_id=? OR to_id=?)", [$id, $me['id'], $me['id']]);
    if (!$d) return 'This call is no longer available.';
    $other = (int)$d['from_id'] === (int)$me['id'] ? (int)$d['to_id'] : (int)$d['from_id'];
    if (blocked($me['id'], $other)) return 'This call is no longer available.';
    $st = date_row_status($d); $ts = strtotime($d['at'] . ' UTC');
    if ($op === 'cancel') {
        if (!in_array($st, ['proposed', 'accepted'], true)) return 'This call is no longer available.';
        $n = q("UPDATE call_dates SET status='cancelled' WHERE id=? AND status IN ('proposed','accepted')", [$id])->rowCount();
        if ($n) notify($other, 'date', $me['id'], 'cancel|' . $d['type'] . '|' . $ts);
    } else {
        if ((int)$d['to_id'] !== (int)$me['id'] || $st !== 'proposed') return 'This call is no longer available.';
        $new = $op === 'accept' ? 'accepted' : 'declined';
        // booked for less than 10 minutes from now: skip the "in 10 minutes" reminder
        $n = q("UPDATE call_dates SET status=?, rem_soon=? WHERE id=? AND status='proposed'", [$new, $ts < time() + 600 ? 1 : 0, $id])->rowCount();
        if ($n) notify($other, 'date', $me['id'], ($op === 'accept' ? 'yes|' : 'no|') . $d['type'] . '|' . $ts);
    }
    sync_bump([(int)$me['id'], $other], 'msgedit');
    return '';
}
/* Texts of a 'date' notification, in the reader's own time. */
function date_note($data, $n, $tz)
{
    $p = explode('|', (string)$data) + ['', 'voice', 0]; $when = date_text((int)$p[2], $tz); $k = $p[1] === 'video' ? 'video call' : 'voice call';
    $m = ['new' => ['☀️ ' . $n . ' wants to call you', "A $k on $when, when you are both awake. Tap to answer."],
        'yes' => ["💚 It's a date!", "$n said yes to your $k on $when."],
        'no' => ['☀️ Golden Hour call', "$n can't make $when. Suggest another time."],
        'cancel' => ['☀️ Golden Hour call cancelled', "$n cancelled the $k on $when."],
        'soon' => ['☀️ Your call starts soon', "Your $k with $n is at " . substr($when, -5) . '.'],
        'now' => ['📞 It\'s time!', "Your $k with $n is now. Tap to call."]];
    return $m[$p[0]] ?? ['☀️ Golden Hour call', $when];
}
function date_tick()
{
    foreach ([['soon', 'rem_soon', 'at <= NOW() + INTERVAL 10 MINUTE AND at > NOW()'], ['now', 'rem_now', 'at <= NOW() AND at > NOW() - INTERVAL 15 MINUTE']] as $s)
        foreach (rows("SELECT * FROM call_dates WHERE status='accepted' AND {$s[1]}=0 AND {$s[2]} LIMIT 30") as $d) {
            if (q("UPDATE call_dates SET {$s[1]}=1 WHERE id=? AND {$s[1]}=0", [$d['id']])->rowCount() !== 1 || blocked($d['from_id'], $d['to_id'])) continue;
            $x = $s[0] . '|' . $d['type'] . '|' . strtotime($d['at'] . ' UTC');
            notify((int)$d['from_id'], 'date', (int)$d['to_id'], $x); notify((int)$d['to_id'], 'date', (int)$d['from_id'], $x);
        }
}
/* 'me' = I said goodbye, 'them' = they did, '' = nobody. A new match always reopens the chat. */
function goodbye_state($meId, $oid)
{
    if (matched($meId, $oid)) return '';
    $by = (int)val("SELECT by_id FROM goodbyes WHERE (by_id=? AND to_id=?) OR (by_id=? AND to_id=?) ORDER BY id DESC LIMIT 1", [$meId, $oid, $oid, $meId]);
    return !$by ? '' : ($by === (int)$meId ? 'me' : 'them');
}
/* The one who said goodbye can change their mind by writing again. */
function goodbye_undo($meId, $oid) { q("DELETE FROM goodbyes WHERE by_id=? AND to_id=?", [$meId, $oid]); }
function goodbye_say($me, $oid, $i)
{
    $t = goodbye_texts(); $o = row("SELECT * FROM users WHERE id=? AND status='active'", [$oid]);
    if (!isset($t[$i])) return ['error' => 'Choose one of the messages.'];
    if (!$o || (int)$oid === (int)$me['id'] || blocked($me['id'], $oid)) return ['error' => 'You cannot message this member.'];
    if (goodbye_state($me['id'], $oid) !== '') return ['error' => 'This chat has already ended.'];
    if (!matched($me['id'], $oid) && !val("SELECT 1 FROM messages WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?) LIMIT 1", [$me['id'], $oid, $oid, $me['id']])) return ['error' => 'You have not chatted with this member yet.'];
    q("DELETE FROM matches WHERE user1=? AND user2=?", [min($me['id'], $oid), max($me['id'], $oid)]);
    q("INSERT INTO likes (from_id, to_id, type) VALUES (?,?,'pass') ON DUPLICATE KEY UPDATE type='pass'", [$me['id'], $oid]); // auto-match won't pair them again
    q("UPDATE call_dates SET status='cancelled' WHERE ((from_id=? AND to_id=?) OR (from_id=? AND to_id=?)) AND status IN ('proposed','accepted') AND at > NOW()", [$me['id'], $oid, $oid, $me['id']]);
    q("INSERT INTO messages (sender_id, receiver_id, body, kind) VALUES (?,?,?,'goodbye')", [$me['id'], $oid, $t[$i]]);
    $mid = (int)db()->lastInsertId();
    q("INSERT INTO goodbyes (by_id, to_id) VALUES (?,?)", [$me['id'], $oid]);
    sync_bump([(int)$me['id'], (int)$oid], 'message'); sync_bump([(int)$me['id'], (int)$oid], 'matches');
    notify($oid, 'goodbye', $me['id'], mb_substr($t[$i], 0, 200));
    return ['id' => $mid];
}
/* ---------------- CONTACT SHIELD ----------------
 * Stops phone numbers, WhatsApp/Telegram/social contacts, links, emails and spam before they are delivered.
 * Runs on this server: no outside service, nothing is sent anywhere, no cost per message.
 *  1. undo disguises: full-width / Arabic / Hindi / Bengali digits, emoji digits, look-alike letters, "s e v e n", "s3ven"
 *  2. read numbers written in words in 19 languages, also mixed ("zero saba five 4 ...")
 *  3. remember numbers sent in pieces over several messages in the last 24 hours (deleting a piece does not help)
 *  4. contact apps, requests for a number, links, emails, promotions, the same text sent to many people
 * Same code in api.php and index.php. */
function shield_messages()
{
    return ['phone' => "Blocked: phone numbers can't be shared on ZAVENTRA, not even written in words.",
        'split' => 'Blocked: it looks like you are sending a phone number in parts.',
        'app' => "Blocked: WhatsApp, Telegram and other contact details can't be shared on ZAVENTRA.",
        'request' => "Blocked: asking for or offering a phone number isn't allowed on ZAVENTRA.",
        'link' => "Blocked: links, websites and email addresses can't be shared on ZAVENTRA.",
        'spam' => 'Blocked: it looks like spam or advertising.',
        'repeat' => 'Blocked: you are sending the same message too many times.',
        'pause' => 'Sending is paused for a while because several of your messages were blocked. Please try again later.'];
}
function shield_norm($s)
{
    $s = (string)$s;
    $s = preg_replace('/([0-9])\x{FE0F}?\x{20E3}/u', '$1 ', $s) ?? $s;                     // 7️⃣
    $s = str_replace(['🔟', '⓪', '🅾️', '🅾', '⭕'], [' 10 ', '0', '0', '0', '0'], $s);
    $s = preg_replace('/[\x{00AD}\x{034F}\x{061C}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FE00}-\x{FE0F}\x{FEFF}\x{0640}]/u', '', $s) ?? $s; // invisible characters
    $out = '';
    foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
        if (strlen($c) === 1) { $out .= $c; continue; }
        $o = mb_ord($c, 'UTF-8'); $d = null;
        foreach ([0x660, 0x6F0, 0x7C0, 0x966, 0x9E6, 0xA66, 0xAE6, 0xB66, 0xBE6, 0xC66, 0xCE6, 0xD66, 0xE50, 0xED0, 0xF20, 0x1040, 0x17E0, 0xFF10] as $z) if ($o >= $z && $o <= $z + 9) { $d = $o - $z; break; }
        if ($d === null && $o >= 0x1D7CE && $o <= 0x1D7FF) $d = ($o - 0x1D7CE) % 10;           // mathematical digits
        if ($d === null) foreach ([0x2460, 0x2474, 0x2488, 0x2776, 0x2780, 0x278A, 0x24F5] as $z) if ($o >= $z && $o <= $z + 8) { $d = $o - $z + 1; break; }
        if ($d === null && $o === 0x24FF) $d = 0;
        if ($d !== null) { $out .= $d . ($o >= 0x2400 && $o <= 0x27FF ? ' ' : ''); continue; }
        if ($o >= 0xFF01 && $o <= 0xFF5E) { $out .= chr($o - 0xFEE0); continue; }             // full-width letters
        if ($o >= 0x24B6 && $o <= 0x24E9) { $out .= chr(97 + ($o - 0x24B6) % 26); continue; }  // circled letters
        if ($o >= 0x1F130 && $o <= 0x1F189) { $out .= chr(97 + ($o - 0x1F130) % 32 % 26); continue; } // boxed letters
        if ($o >= 0x1F1E6 && $o <= 0x1F1FF) { $out .= chr(97 + $o - 0x1F1E6); continue; }      // flag letters
        if ($o >= 0x1D400 && $o <= 0x1D6A3) { $out .= chr(97 + ($o - 0x1D400) % 26); continue; } // bold / italic / script letters
        $out .= $c;
    }
    $s = mb_strtolower($out, 'UTF-8');
    if (class_exists('Normalizer')) { $x = Normalizer::normalize($s, Normalizer::FORM_D); if ($x !== false) { $x = preg_replace('/(?<=[a-z])[\x{0300}-\x{036F}]+/u', '', $x) ?? $x; $s = Normalizer::normalize($x, Normalizer::FORM_C) ?: $s; } }
    $s = strtr($s, ['à'=>'a','á'=>'a','â'=>'a','ã'=>'a','ä'=>'a','å'=>'a','ă'=>'a','ạ'=>'a','ả'=>'a','ấ'=>'a','ầ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ắ'=>'a','ằ'=>'a','ặ'=>'a','ç'=>'c','è'=>'e','é'=>'e','ê'=>'e','ë'=>'e','ế'=>'e','ề'=>'e','ệ'=>'e','ể'=>'e','ẹ'=>'e',
        'ì'=>'i','í'=>'i','î'=>'i','ï'=>'i','ị'=>'i','ı'=>'i','ñ'=>'n','ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ø'=>'o','ố'=>'o','ồ'=>'o','ộ'=>'o','ơ'=>'o','ớ'=>'o','ờ'=>'o','ợ'=>'o','ù'=>'u','ú'=>'u','û'=>'u','ü'=>'u','ư'=>'u','ứ'=>'u','ừ'=>'u','ụ'=>'u','ý'=>'y','ỳ'=>'y','ş'=>'s','ğ'=>'g','đ'=>'d','ß'=>'ss','ё'=>'е','أ'=>'ا','إ'=>'ا','آ'=>'ا','ة'=>'ه','ى'=>'ي','’'=>"'",'‘'=>"'",'`'=>"'",'´'=>"'"]);
    // Cyrillic / Greek look-alikes inside a word that also has Latin letters
    return preg_replace_callback('/[\p{L}\p{M}\d]+/u', function ($m) {
        return preg_match('/[a-z]/', $m[0]) ? strtr($m[0], ['а'=>'a','е'=>'e','о'=>'o','р'=>'p','с'=>'c','у'=>'y','х'=>'x','і'=>'i','ѕ'=>'s','т'=>'t','к'=>'k','м'=>'m','н'=>'h','в'=>'b','ո'=>'n','ο'=>'o','α'=>'a','ρ'=>'p','τ'=>'t','ν'=>'v','ε'=>'e','ι'=>'i','κ'=>'k','η'=>'n']) : $m[0];
    }, $s) ?? $s;
}
/* word => how many digits it stands for, per language. Tens are negative (seventy = 7_, the next unit fills it). */
function shield_numbers()
{
    static $L = null;
    if ($L !== null) return $L;
    $src = [
        'en' => ['zero oh nought naught nil null one two three four five six seven eight nine', 'ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen', 'twenty thirty forty fourty fifty sixty seventy eighty ninety'],
        'sw' => ['sifuri ziro moja mbili mbil tatu nne tano sita saba nane tisa', 'kumi', 'ishirini thelathini arobaini arubaini hamsini sitini sabini themanini tisini'],
        'es' => ['cero uno una dos tres cuatro cinco seis siete ocho nueve', 'diez once doce trece catorce quince dieciseis diecisiete dieciocho diecinueve veintiuno veintidos veintitres veinticuatro veinticinco veintiseis veintisiete veintiocho veintinueve', 'veinte treinta cuarenta cincuenta sesenta setenta ochenta noventa'],
        'fr' => ['zero un une deux trois quatre cinq six sept huit neuf', 'dix onze douze treize quatorze quinze seize', 'vingt trente quarante cinquante soixante septante huitante nonante'],
        'de' => ['null eins ein zwei zwo drei vier funf fuenf sechs sieben acht neun', 'zehn elf zwolf zwoelf dreizehn vierzehn funfzehn sechzehn siebzehn achtzehn neunzehn', 'zwanzig dreissig vierzig funfzig sechzig siebzig achtzig neunzig'],
        'it' => ['zero uno due tre quattro cinque sei sette otto nove', 'dieci undici dodici tredici quattordici quindici sedici diciassette diciotto diciannove', 'venti trenta quaranta cinquanta sessanta settanta ottanta novanta'],
        'pt' => ['zero um uma dois duas tres quatro cinco seis meia sete oito nove', 'dez onze doze treze quatorze catorze quinze dezesseis dezessete dezoito dezenove', 'vinte trinta quarenta cinquenta sessenta setenta oitenta noventa'],
        'ru' => ['ноль нуль один одна раз два две три четыре пять шесть семь восемь девять', 'десять одиннадцать двенадцать тринадцать четырнадцать пятнадцать шестнадцать семнадцать восемнадцать девятнадцать', 'двадцать тридцать сорок пятьдесят шестьдесят семьдесят восемьдесят девяносто'],
        'tr' => ['sifir bir iki uc dort bes alti yedi sekiz dokuz', '', 'on yirmi otuz kirk elli altmis yetmis seksen doksan'],
        'id' => ['nol kosong satu dua tiga empat lima enam tujuh delapan sembilan', 'sepuluh sebelas', ''],
        'vi' => ['khong mot hai ba bon tu nam lam sau bay tam chin linh le', 'muoi', ''],
        'hi' => ['शून्य ज़ीरो जीरो एक दो तीन चार पांच पाँच छह छः छे छ सात आठ नौ shunya zero jiro ek do teen tin char chaar panch paanch chhe chah che saat sat aath ath nau nao', 'दस das', ''],
        'ur' => ['صفر زیرو ایک دو تین چار پانچ چھ چھے سات آٹھ نو', 'دس', ''],
        'ar' => ['صفر زيرو واحد واحده اثنان اثنين اتنين تنين ثلاثه تلاته ثلاث اربعه اربع خمسه خمس سته ست سبعه سبع ثمانيه تمانيه تمنيه ثمان تسعه تسع sifr wahid wahed itnen etnen talata thalatha arbaa arba3a khamsa sitta setta sabaa sab3a tamanya thamaniya tisaa tes3a', 'عشره عشر', 'عشرين عشرون ثلاثين اربعين خمسين ستين سبعين ثمانين تسعين'],
        'bn' => ['শূন্য জিরো এক দুই তিন চার পাঁচ ছয় ছয় সাত আট নয় নয় shunno ek dui tin char pach choy shat at noy', 'দশ', ''],
        'am' => ['ዜሮ አንድ ሁለት ሶስት ሦስት አራት አምስት ስድስት ሰባት ስምንት ዘጠኝ hulet sost arat amist sidist sebat simint zetegn', 'አስር', 'ሃያ ሰላሳ አርባ ሃምሳ ስልሳ ሰባ ሰማንያ ዘጠና'],
        'ko' => ['영 공 하나 둘 셋 넷 다섯 여섯 일곱 여덟 아홉', '열', ''],
    ];
    $L = [];
    foreach ($src as $k => $v) foreach ([1, 2, -2] as $i => $n) foreach (preg_split('/ /', shield_norm($v[$i]), -1, PREG_SPLIT_NO_EMPTY) as $w) $L[$k][$w] = $n;
    // every language together, without short words that mean something else in another one
    $weak = array_flip(explode(' ', 'do on to das sat at un una une um uma ein einer sei tu ba nam lam tam sau bay hai mot le che char tin six bir once dos oh null nil ate due tre seize elf or sept acht meia раз один'));
    $all = [];
    foreach ($L as $m) foreach ($m as $w => $n) if (!isset($weak[$w]) || isset($L['en'][$w])) $all[$w] = $n;
    $L['*'] = $all;
    return $L;
}
function shield_deleet($w) { return strtr($w, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b', '@' => 'a', '$' => 's', '!' => 'i']); }
/* Digits hidden in one word: glued ("zeroseven"), stretched ("sevennn"), leet ("s3ven"). */
function shield_word($w, $map)
{
    if (isset($map[$w])) return $map[$w];
    static $re = [], $sq = []; $id = md5(implode('|', array_keys($map)));
    if (!isset($re[$id])) {
        $ws = array_map('strval', array_keys($map)); usort($ws, function ($a, $b) { return strlen($b) - strlen($a); });
        $long = array_filter($ws, function ($x) { return mb_strlen($x) >= 3; });
        $re[$id] = $long ? '(?:' . implode('|', array_map(function ($x) { return preg_quote($x, '/'); }, $long)) . ')' : '';
        $sq[$id] = []; foreach ($long as $x) $sq[$id][preg_replace('/(.)\1+/u', '$1', $x)] = $map[$x];
    }
    if ($re[$id] !== '' && mb_strlen($w) >= 6 && preg_match('/^' . $re[$id] . '{2,}$/u', $w)) { $n = 0; $t = 0; preg_match_all('/' . $re[$id] . '/u', $w, $m); foreach ($m[0] as $x) { $v = $map[$x]; if ($t && $v === 1) $t = 0; else { $n += abs($v); $t = $v < 0; } } return $n; }
    $c = preg_replace('/(.)\1+/u', '$1', $w);
    return $c !== $w && isset($sq[$id][$c]) ? $sq[$id][$c] : 0;
}
/* The text as a list of [type, digits, word]: 'd' digits, 'w' word, '|' a break (time, date, price, year range). */
function shield_tokens($t)
{
    // single letters written apart: "s e v e n", "w.h.a.t.s"
    $t = preg_replace_callback('/(?<![\p{L}\p{M}\d])(?:[a-z][\s.\-_*,\/|~]{1,3}){2,}[a-z](?![\p{L}\p{M}\d])/u', function ($m) { return ' ' . preg_replace('/[^a-z]/', '', $m[0]) . ' '; }, $t) ?? $t;
    $cur = '(?:usd|eur|gbp|tsh|tzs|kes|ksh|ugx|ngn|inr|rs|dollars?|euros?|pounds?|shillings?|shilingi|naira|cedis|rand|rupees?|km|likes|views|followers|people|watu|years?|[$€£₦₹¥])';
    $t = preg_replace('/\b(?:19|20)\d\d(?:\s*(?:-|–|\/|,|to|and|or|na|hadi)\s*(?:19|20)\d\d)+\b/u', ' ¦ ', $t, 1) ?? $t;                       // 1990-2005
    $t = preg_replace('/(?<!\d)(?:\d{1,2}[\/.\-]\d{1,2}[\/.\-](?:19|20)\d\d|(?:19|20)\d\d-\d{2}-\d{2})(?!\d)/u', ' ¦ ', $t, 2) ?? $t;          // dates
    $t = preg_replace('/(?<![\d:])(?:[01]?\d|2[0-3]):[0-5]\d(?![\d:])/u', ' ¦ ', $t, 2) ?? $t;                                                    // times
    $t = preg_replace('/(?<![\d+])[1-9]\d{0,2}(?:[,.\s]?000)+(?!\d)/u', ' ¦ ', $t) ?? $t;                                                         // 5,000,000
    $t = preg_replace('/(?<![\d+])[1-9]\d{0,2}(?:,\d{3}){1,2}(?=\s*' . $cur . ')|' . $cur . '\s*[1-9]\d{0,2}(?:,\d{3}){1,2}(?![\d,])/u', ' ¦ ', $t) ?? $t;
    // digits written without spaces in Chinese, Japanese and Korean
    $t = preg_replace_callback('/[〇零一二三四五六七八九两兩幺壹贰叁肆伍陆柒捌玖][〇零一二三四五六七八九两兩幺壹贰叁肆伍陆柒捌玖\s\-,、]{2,}/u', function ($m) { return ' ' . str_repeat('0', mb_strlen(preg_replace('/[\s\-,、]/u', '', $m[0]))) . ' '; }, $t) ?? $t;
    $ja = '(?:ゼロ|れい|まる|いち|に|さん|よん|し|ご|ろく|なな|しち|はち|きゅう|きゅ|く)';
    $t = preg_replace_callback('/(?:' . $ja . '[\s、・\-]*){6,}/u', function ($m) use ($ja) { return ' ' . str_repeat('0', preg_match_all('/' . $ja . '/u', $m[0])) . ' '; }, $t) ?? $t;
    $t = preg_replace_callback('/(?:[영공일이삼사오육륙칠팔구][\s\-,.]*){4,}/u', function ($m) { return ' ' . str_repeat('0', preg_match_all('/[영공일이삼사오육륙칠팔구]/u', $m[0])) . ' '; }, $t) ?? $t;
    preg_match_all('/¦|(?:[\p{L}\p{M}\d]|(?<=[a-z\d])[@$](?=[a-z\d]))+/u', $t, $m);
    $out = [];
    foreach ($m[0] as $w) {
        if ($w === '¦') { $out[] = ['|', 0, '']; continue; }
        if (preg_match('/^\d+$/', $w)) { $out[] = ['d', strlen($w), $w]; continue; }
        if (!preg_match('/\d/', $w)) { $out[] = ['w', 0, $w]; continue; }
        if (preg_match('/^\d{1,3}(st|nd|rd|th|am|pm|km|kg|cm|m|k|yrs?|years?|hrs?|h|min|mins|gb|x)$/', $w)) { $out[] = ['|', 0, '']; continue; }
        $l = shield_deleet($w);
        if (shield_word($l, shield_numbers()['*'])) { $out[] = ['w', 0, $l]; continue; }
        $o = strtr($w, ['o' => '0', 'l' => '1', 'i' => '1']);                                                          // O7l2...
        if (preg_match('/^\d+$/', $o) && preg_match_all('/\d/', $w) >= 2) { $out[] = ['d', strlen($o), $o]; continue; }
        if (preg_match_all('/\d/', $w) >= 6) { $out[] = ['d', preg_match_all('/\d/', $w), $w]; continue; }           // 0a7b5c4d...
        preg_match_all('/\d+|\D+/u', $w, $p);
        foreach ($p[0] as $x) $out[] = ctype_digit($x) ? ['d', strlen($x), $x] : ['w', 0, $x];
    }
    return $out;
}
/* [longest run of digits, longest run when one other word may stand between digits, all digits, number of other words] */
function shield_digits($text)
{
    $tok = shield_tokens($text); $best = 0; $loose = 0; $sum = 0; $words = count($tok);
    static $link = null;
    if ($link === null) $link = array_flip(explode(' ', 'and then plus dash space dot point comma hyphen minus again also na kisha halafu tena pia y et und e luego puis dann poi depois lalu dan va ve и плюс потом hundred mia cent cien ciento cento hundert sto puluh belas muoi or'));
    foreach (shield_numbers() as $map) {
        $run = 0; $lr = 0; $gap = 0; $ten = false; $mul = 1; $tot = 0; $other = 0; $units = 0;
        foreach ($tok as $x) {
            $n = $x[1]; $isTen = false;
            if ($x[0] === 'w') {
                if ($x[2] === 'double') { $mul = 2; continue; }
                if ($x[2] === 'triple' || $x[2] === 'treble') { $mul = 3; continue; }
                $n = shield_word($x[2], $map); $isTen = $n < 0; $n = abs($n);
                if (!$n && $run && isset($link[$x[2]])) continue;
            }
            if ($n > 0) {
                if ($ten && $n === 1 && $x[0] === 'w') $n = 0; else $n *= $mul;
                $run += $n; $lr += $n; $tot += $n; $units++; $gap = 0; $ten = $isTen; $mul = 1;
                $best = max($best, $run); if ($units >= 6) $loose = max($loose, $lr);
            } else {
                $run = 0; $ten = false; $mul = 1; $other++;
                if ($x[0] === '|' || ++$gap > 1) { $lr = 0; $units = 0; }
            }
        }
        if ($tot > $sum || ($tot === $sum && $other < $words)) { $sum = $tot; $words = $other; }
    }
    return [$best, $loose, $sum, $words];
}
/* Reason code for one text on its own, or null. $place: chat, profile, live, spark. */
function shield_scan($text, $place = 'chat')
{
    $t = shield_norm($text);
    if (trim($t) === '') return null;
    $flat = preg_replace_callback('/(?<![\p{L}\p{M}\d])(?:[a-z][\s.\-_*,\/|~]{1,3}){2,}[a-z](?![\p{L}\p{M}\d])/u', function ($m) { return preg_replace('/[^a-z]/', '', $m[0]); }, $t) ?? $t;
    $flat = preg_replace_callback('/[a-z\d@$!]+/', function ($m) { return preg_match('/[a-z]/', $m[0]) && preg_match('/[\d@$!]/', $m[0]) && !preg_match('/^@|@.*\d{3}/', $m[0]) ? rtrim(shield_deleet(rtrim($m[0], '!'))) : $m[0]; }, $flat) ?? $flat;
    // ---- links and emails
    $mail = 'g\s?mail|yahoo|ymail|hotmail|outlook|icloud|proton\s?mail|aol|gmx|yandex|qq';
    if (preg_match('~\bhttps?\b\s*:?|\bhxxp|\bwww\s?[.\s]\s?[a-z0-9]|\b(?:wa|t|m|fb|ig|vm|bit|goo|tinyurl|linktr)\s?\.\s?(?:me|ly|gl|ee|com|tiktok)\b~u', $t)
        || preg_match('~[a-z0-9][a-z0-9\-]*(?:\s?\.|\s?[(\[{]\s?(?:dot|\.)\s?[)\]}]\s?|\s\.\s)(?:com|net|org|info|biz|xyz|io|ai|tv|co\.[a-z]{2}|or\.tz|go\.tz|tz|ke|ug|rw|ng|gh|za|uk|eu|fr|ru|cn|jp|kr|br|mx|ca|au|nl|pl|tr|vn|pk|bd|eg|ae|sa)(?![a-z0-9])~u', $t)
        || preg_match('~\b[a-z0-9\-]{2,}\.[a-z]{2,10}/[a-z0-9]~u', $t)
        || preg_match('~(?:dot|\b(?:punto|ponto|point|punkt|nukta|titik|nokta))\s?(?:com|net|org|co|info|tz|ke)\b|точка\s?(?:ком|ру)~u', $t)
        || preg_match('~[a-z0-9._%+\-]+\s?(?:@|[(\[]\s?at\s?[)\]])\s?[a-z0-9\-]+\s?(?:\.|dot)\s?[a-z]{2,}~u', $t)
        || preg_match('~\b(?:' . $mail . ')\b~u', str_replace('qq', '', $flat)) && preg_match('~(?:@|\bat\b|\bmy\b|\byour\b|\bemail|\be-?mail|yangu|yako|\bmi\b|\bmon\b|\bmein|\bmeu\b|\d|\bg\s?mail\b)~u', $flat)) return 'link';
    // ---- phone numbers
    list($best, $loose, $sum, ) = shield_digits($t);
    $app = '\bwh?[aou]t+\'?[sz]*[\s._\-*\']?a+p+(?:u|a|s|z)?\b|\bwhatsupp\b|\bwh?ats?[\s._\-]?ap+[s]?\b|\bwass?ap+u?\b|\bw(?:sp|zp|apps?)\b|\bzap+\b(?=.{0,12}\b(?:numero|meu|seu|chama)\b)|\bgreen (?:chat )?app\b|\b(?:my|your|ur|via|nomor|chat) wa\b'
        . '|\bt[ei]le?[\s\-]?gr?a?m+e?\b|\btelegra\w*\b|\bwe\s?chat\b|\bwei\s?xin\b|\bviber\b|\bbotim\b|\bzangi\b|\bimo\b|\bkakao\s?(?:talk)?\b|\bzalo\b|\bskype\b|\bdiscord\b|\bsignal app\b|\bline id\b|\bkik\b(?= (?:me|id|is|name|user))'
        . '|واتس|واتساب|وتساب|وٹس|واٹس|تيليجرام|تلجرام|تلغرام|ٹیلیگرام|في واتس|в[ао]тс\s?ап|ватсапп|телеграм|телег[ауе]\b|вайбер|व्हाट्स|व्हाट्सएप|वाट्सएप|वॉट्स|टेलीग्राम|হোয়াটস|হোয়াটস|টেলিগ্রাম|微\s*信|微讯|加v|电报|ライン交換|カカオ|ラインid|카톡|카카오|텔레그램|왓츠|ዋትስ|ቴሌግራም';
    $hasApp = (bool)preg_match('~' . $app . '~u', $flat);
    $num = '\b(?:my|your|ur|u r|me your) (?:phone |cell |cellphone |mobile |contact |real |personal |private |direct |tel )*(?:number|numbers|num|numba|digits|nambari)\b(?! (?:one|1|two|of)\b)|\b(?:phone|mobile|cell|contact|telephone) ?(?:number|num|no|nos)\b|\b(?:text|call|ring|sms|beep|reach) me (?:on|at|via) (?:my )?(?:phone|cell|mobile|number|line|\+?\d)|\b(?:give me|got|have) (?:a |any )?(?:number|contacts?) ?(?:i can|to|for|please|pls|$)|\bgive me (?:a )?(?:number|contacts?)\b|\b(?:exchange|swap|share) (?:numbers|contacts?|digits)\b|\byour contacts?\b'
        . '|\b(?:namba|nambari|no) (?:ya |za |yako ya |yangu ya )?(?:simu|yako|yangu|zako|zangu)\b|\b(?:nipe|nitumie|naomba|tuma|chukua|nakupa) (?:namba|nambari|mawasiliano)\b|\bnipigie (?:kwa|kwenye|hii|hapa|namba)\b'
        . '|\b(?:tu|mi|su|el) (?:numero|cel|celular|movil|telefono)\b|\bnumero de (?:telefono|celular|movil|telephone|telefone)\b|\b(?:ton|mon|votre) (?:numero|num|06|07|tel)\b|\b(?:deine|meine|ihre) (?:handy|telefon)?nummer\b|\b(?:handy|telefon)nummer\b|\b(?:tuo|mio) numero\b|\b(?:seu|meu|teu) (?:numero|zap|celular|contato)\b|\b(?:telefon|cep) (?:numara\w*|no\b)|\bnumaran\w*\b|\b(?:nomor|nomer|no) (?:hp|wa|telepon|telpon|kamu|ku|aku)\b|\bso dien thoai\b|\bso (?:dt|zalo)\b'
        . '|номер (?:телефона|твой|мой)|(?:твой|мой|свой|ваш) номер|رقم (?:هاتف|تلفون|جوال|موبايل|الهاتف|التلفون|الجوال)|رقمك|رقمي|فون نمبر|آپ کا نمبر|اپکا نمبر|اپنا نمبر|नंबर दो|(?:फ़ोन|फोन|मोबाइल|अपना|आपका|मेरा) (?:नंबर|नम्बर)|(?:ফোন|মোবাইল|আপনার|তোমার|আমার) (?:নম্বর|নাম্বার)|电话号|手机号|你的电话|我的电话|電話番号|携帯番号|전화\s?번호|폰\s?번호|번호 (?:알려|줘|교환)|ስልክ ቁጥር|ስልክህ|ስልክሽ|ቁጥርህ|ቁጥርሽ';
    $hasNum = (bool)preg_match('~' . $num . '~u', $flat);
    if ($sum >= 9 && preg_match('/^\D*(?:\+\s?|0)\d/u', $t)) return 'phone'; // digits scattered through a sentence, starting like a number
    if ($best >= 7 || $loose >= 9 || ($best >= 6 && ($hasNum || $hasApp))) return 'phone';
    if ($hasApp) return 'app';
    // ---- social accounts: only when someone is being sent there
    $soc = '(?:instagram|insta(?:gram)?|\big\b|snap\s?chat|\bsnap\b|facebook|\bfb\b|messenger|tik\s?tok|twitter|only\s?fans|\bvk\b|инстаграм\w*|инст[ауе]|фейсбук\w*|انستا\w*|انستقرام|سناب|فيسبوك|इंस्टा\w*|फेसबुक|ইনস্টা\S*|ফেসবুক|인스타\S*|インスタ|抖音|小红书|ኢንስታ\S*|ፌስቡክ)';
    $go = '(?:\badd\b|\bfollow\b|\bfind me\b|\bfind you\b|\bdm\b|\binbox\b|\bmessage me\b|\btext me\b|\bwrite me\b|\bchat (?:on|in|me)\b|\btalk on\b|\bsearch\b|\bhit me\b|\breach\b|\bcontact\b|\bmy\b|\byour\b|\bur\b|\bmoved? to\b|\bgo to\b|\busername\b|\bhandle\b|\baccount\b|\bid\b|@|\bnitafute\b|\bnifuate\b|\bni?add\b|\btafuta\b|\byangu\b|\byako\b|\btwende\b|\btuongee\b|\bagregame\b|\bsigueme\b|\bescribeme\b|\bmi\b|\btu\b|\bmon\b|\bton\b|\bajoute\b|\bmein\w*\b|\bdein\w*\b|\bmio\b|\btuo\b|\bmeu\b|\bseu\b|\bme (?:chama|segue|adiciona)\b|\bbenim\b|\bekle\b|\bku\b|\bkamu\b|\bfollow\w*\b|\bcua\b|мой|мою|твой|напиши|добавь|حساب|ضيف|تابع|मेरा|मेरी|आपका|আমার|তোমার|내\s|제\s|加我|交換|教えて)';
    if (preg_match('~' . $go . '.{0,28}' . $soc . '|' . $soc . '.{0,22}' . $go . '~u', $flat)) return 'app';
    if ($place !== 'live' && preg_match('~(?<![\p{L}\d.])@[a-z0-9_.]{3,30}~u', $t)) return 'app';
    if ($hasNum) return 'request';
    // ---- promotions
    if (preg_match('~\b(?:crypto|bitcoin|btc|usdt|forex|binance|investment|invest|trading|betting tips|loan)\b.{0,80}\b(?:profits?|earn\w*|guarantee\w*|returns?|daily|weekly|double\w*|join|platform|sign ?up|expert|manager|apply)\b~u', $flat)
        || preg_match('~\b(?:earn|make|win) (?:up to )?(?:[$€£]\s?\d|\d[\d,.]*\s?(?:usd|dollars|tsh|ksh|euros|per|a day|daily))|\bclick (?:here|the link|on the link|below)\b|\blink in (?:my )?bio\b|\bpromo ?code\b|\buse (?:my )?(?:code|referral)\b|\breferral (?:code|link)\b|\bbuy (?:followers|likes|now)\b|\bsubscribe to my\b|\bwork from home\b.{0,60}\b(?:earn|pay|income|salary)\b|\blimited (?:time )?offer\b|\b100% (?:free|guaranteed)\b~u', $flat)) return 'spam';
    return null;
}
function shield_log($uid, $to, $place, $reason, $body) { q("INSERT INTO shield_log (user_id, to_id, place, reason, body) VALUES (?,?,?,?,?)", [(int)$uid, (int)$to, $place, $reason, mb_substr((string)$body, 0, 300)]); }
/* Check a text before it is saved. null = fine, otherwise ['reason' => code, 'msg' => text for the member]. */
function shield_check($me, $text, $place = 'chat', $to = 0)
{
    if (setting('shield_on', '1') !== '1') return null;
    $id = (int)$me['id']; $to = (int)$to; $msg = shield_messages(); $r = null;
    $max = (int)setting('shield_pause', 8);
    if ($id && $place !== 'profile' && $max > 0 && (int)val("SELECT COUNT(*) FROM shield_log WHERE user_id=? AND reason<>'part' AND created_at > NOW() - INTERVAL 1 HOUR", [$id]) >= $max) return ['reason' => 'pause', 'msg' => $msg['pause']];
    $r = shield_scan($text, $place);
    if (!$r && $id && $place === 'chat') {
        // a number sent in pieces: this message is (almost) only digits, and so were earlier ones
        list($b, , $sum, $words) = shield_digits(shield_norm($text));
        if ($sum > 0 && $words <= 1) {
            $n = $sum; $c = 1; $quick = 1; $lead = preg_match('/^\s*(?:\+|0)/', shield_norm($text));
            foreach (rows("SELECT body, created_at > NOW() - INTERVAL 30 MINUTE AS fresh FROM shield_log WHERE user_id=? AND to_id=? AND reason='part' AND created_at > NOW() - INTERVAL 24 HOUR ORDER BY id DESC LIMIT 15", [$id, $to]) as $p) {
                $n += (int)$p['body']; $c++; $quick += (int)$p['fresh'];
                if (strpos($p['body'], '+') !== false) $lead = true;
            }
            $hint = val("SELECT 1 FROM shield_log WHERE user_id IN (?,?) AND to_id IN (?,?) AND reason IN ('request','app','phone','split') AND created_at > NOW() - INTERVAL 24 HOUR LIMIT 1", [$id, $to, $id, $to]);
            if (($c > 1 && $n >= ($hint || $lead ? 7 : 9)) || $quick >= 5) $r = 'split'; // 5 number-only messages in half an hour: one digit at a time
            else shield_log($id, $to, $place, 'part', $sum . (preg_match('/^\s*(?:\+|0)/', shield_norm($text)) ? '+' : ''));
        }
    }
    if (!$r && $id && $place === 'chat') {
        $len = mb_strlen(trim($text));
        if ($len > 6 && (int)val("SELECT COUNT(*) FROM messages WHERE sender_id=? AND receiver_id=? AND body=? AND created_at > NOW() - INTERVAL 10 MINUTE", [$id, $to, $text]) >= 3) $r = 'repeat';
        elseif ($len >= 25 && !($len <= 120 && preg_match('/[?？؟፧]\s*\p{So}*\s*$/u', $text)) && (int)val("SELECT COUNT(DISTINCT receiver_id) FROM messages WHERE sender_id=? AND receiver_id<>? AND body=? AND created_at > NOW() - INTERVAL 1 HOUR", [$id, $to, $text]) >= 5) $r = 'repeat';
        elseif ((int)val("SELECT COUNT(*) FROM messages WHERE sender_id=? AND created_at > NOW() - INTERVAL 30 SECOND", [$id]) >= 20) $r = 'repeat';
    }
    if (!$r) return null;
    if ($id) { shield_log($id, $to, $place, $r, $text); if (mt_rand(1, 50) === 1) q("DELETE FROM shield_log WHERE created_at < NOW() - INTERVAL 60 DAY"); }
    return ['reason' => $r, 'msg' => $msg[$r]];
}
/* Several profile fields at once; only the ones that changed. Returns the same as shield_check. */
function shield_profile($me, $new)
{
    $all = [];
    foreach (['name', 'headline', 'bio', 'city', 'occupation', 'interests', 'languages'] as $k) {
        if (!isset($new[$k]) || (string)$new[$k] === '' || (string)$new[$k] === (string)($me[$k] ?? '')) continue;
        $all[] = $new[$k];
        if ($r = shield_check($me, $new[$k], 'profile')) return $r;
    }
    return count($all) > 1 && shield_scan(implode(' ', $all), 'profile') === 'phone' ? shield_check($me, implode(' ', $all), 'profile') : null; // a number spread over fields
}
/* ---------------- EMAIL (PHPMailer through your own email account, no Composer) ----------------
 * Upload the PHPMailer folder (PHPMailer.php, SMTP.php, Exception.php) next to this file and fill MAIL_* in config.php.
 * Until then, emails fall back to PHP mail(), which often ends up in spam. Same code in api.php and index.php. */
function mail_lib_dir()
{
    foreach ([__DIR__ . '/PHPMailer', __DIR__ . '/PHPMailer/src', __DIR__ . '/phpmailer'] as $d)
        if (is_file($d . '/PHPMailer.php') && is_file($d . '/SMTP.php') && is_file($d . '/Exception.php')) return $d;
    return '';
}
function mail_missing()
{
    $miss = [];
    if (mail_lib_dir() === '') $miss[] = 'the PHPMailer folder next to index.php';
    foreach (['MAIL_HOST', 'MAIL_USER', 'MAIL_PASS'] as $k) if (constant($k) === '') $miss[] = $k;
    return $miss;
}
function mail_smtp_ready() { return !mail_missing(); }
function mail_host() { return preg_replace('/^www\./', '', preg_replace('/:\d+$/', '', parse_url(SITE_URL, PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? 'localhost'))); }
function mail_base() { return SITE_URL !== '' ? rtrim(SITE_URL, '/') . '/' : ''; }
function mail_secret() { return hash('sha256', DB_PASS . '|' . DB_NAME . '|zaventra-mail'); }
function mail_unsub_link($uid)
{
    $b = mail_base();
    return $b === '' || !$uid ? '' : $b . 'index.php?unsub=' . (int)$uid . '.' . substr(hash_hmac('sha256', 'unsub|' . (int)$uid, mail_secret()), 0, 24);
}
function mail_unsub_check($v)
{
    if (!preg_match('/^(\d+)\.([0-9a-f]{24})$/', (string)$v, $m)) return 0;
    return hash_equals(substr(hash_hmac('sha256', 'unsub|' . $m[1], mail_secret()), 0, 24), $m[2]) ? (int)$m[1] : 0;
}
function mail_from()
{
    if (MAIL_FROM !== '') return MAIL_FROM;
    if (strpos(MAIL_USER, '@') !== false) return MAIL_USER;
    return 'no-reply@' . mail_host();
}
function mail_button($label, $url)
{
    return '<p style="margin:24px 0"><a href="' . htmlspecialchars($url) . '" style="background:#e11d74;color:#ffffff;padding:13px 22px;border-radius:12px;text-decoration:none;display:inline-block;font-weight:bold">' . htmlspecialchars($label) . '</a></p>';
}
/* The ZAVENTRA look for every email: brand header, content, footer with unsubscribe. */
function mail_layout($html, $uid = 0)
{
    $s = htmlspecialchars(site()); $b = mail_base(); $un = mail_unsub_link($uid);
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $s . '</title></head>'
        . '<body style="margin:0;padding:24px 12px;background:#f6f3fa;font-family:Arial,Helvetica,sans-serif;color:#1c1330">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#ffffff;border-radius:18px;overflow:hidden">'
        . '<tr><td style="background-color:#e11d74;background-image:linear-gradient(135deg,#ff4d94,#e11d74 45%,#7c3aed);padding:18px 24px">'
        . ($b !== '' ? '<img src="' . htmlspecialchars($b) . 'index.php?icon=192" width="36" height="36" alt="" style="vertical-align:middle;border-radius:10px;margin-right:10px;border:0">' : '')
        . '<span style="color:#ffffff;font-size:20px;font-weight:bold;vertical-align:middle;letter-spacing:.5px">' . $s . '</span></td></tr>'
        . '<tr><td style="padding:26px 24px;font-size:15px;line-height:1.6;color:#1c1330">' . $html . '</td></tr>'
        . '<tr><td style="padding:16px 24px 22px;border-top:1px solid #eeeaf3;color:#8a8199;font-size:12px;line-height:1.5">'
        . 'You received this email because you have an account on ' . ($b !== '' ? '<a href="' . htmlspecialchars($b) . '" style="color:#8a8199">' . $s . '</a>' : $s) . '.'
        . ($un !== '' ? ' <a href="' . htmlspecialchars($un) . '" style="color:#8a8199">Unsubscribe</a>' : '')
        . '</td></tr></table></td></tr></table></body></html>';
}
/* Plain-text copy for email programs that do not show HTML (also helps keep mail out of spam). */
function mail_text($html)
{
    $t = preg_replace('#<(style|title|head)[^>]*>.*?</\1>#si', '', $html);
    $t = preg_replace_callback('#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#si', function ($m) {
        $label = trim(strip_tags($m[2])); $url = html_entity_decode($m[1]);
        return $label === '' || $label === $url ? $url : "$label ($url)";
    }, $t);
    $t = preg_replace('#<br\s*/?>#i', "\n", $t);
    $t = preg_replace('#</(p|div|h[1-6]|tr|li)>#i', "\n\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
    $t = preg_replace("/[ \t]+/", ' ', $t);
    $t = preg_replace("/\n[ \t]+/", "\n", $t);
    return trim(preg_replace("/\n{3,}/", "\n\n", $t));
}
/* Never show the mailbox password or its encoded form in a test transcript. */
function mail_mask($log)
{
    if ($log === '') return '';
    $out = [];
    $hide = false;
    foreach (preg_split('/\r?\n/', $log) as $l) {
        if (preg_match('/CLIENT -> SERVER:\s*AUTH (PLAIN|LOGIN)\s+\S+/i', $l)) { $out[] = preg_replace('/(AUTH (PLAIN|LOGIN))\s+\S+/i', '$1 [hidden]', $l); $hide = true; continue; }
        if (preg_match('/CLIENT -> SERVER:\s*AUTH (LOGIN|CRAM-MD5|XOAUTH2)\s*$/i', $l)) { $out[] = $l; $hide = true; continue; }
        if ($hide && preg_match('/CLIENT -> SERVER:\s*\S+\s*$/', $l)) { $out[] = preg_replace('/(CLIENT -> SERVER:\s*)\S+/', '$1[hidden]', $l); continue; }
        if (preg_match('/SERVER -> CLIENT:\s*(235|535|5\d\d)/', $l)) $hide = false;
        $out[] = $l;
    }
    $s = implode("\n", $out);
    if (MAIL_PASS !== '') $s = str_replace([MAIL_PASS, base64_encode(MAIL_PASS)], '[hidden]', $s);
    return $s;
}
/* One configured PHPMailer; kept open between emails when sending many in a row. */
function mail_mailer($keep, &$log)
{
    static $open = null;
    if ($keep && $open) return $open;
    $d = mail_lib_dir();
    require_once $d . '/Exception.php';
    require_once $d . '/PHPMailer.php';
    require_once $d . '/SMTP.php';
    $m = new \PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP();
    $m->Host = MAIL_HOST;
    $m->Port = (int)MAIL_PORT;
    $m->SMTPAuth = true;
    $m->Username = MAIL_USER;
    $m->Password = MAIL_PASS;
    $sec = strtolower((string)MAIL_SECURE);
    if ($sec === 'ssl') $m->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    elseif ($sec === 'tls') $m->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    else { $m->SMTPSecure = ''; $m->SMTPAutoTLS = false; }
    if (MAIL_ALLOW_SELF_SIGNED) $m->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
    $m->Timeout = 20;
    $m->CharSet = \PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
    $m->Encoding = \PHPMailer\PHPMailer\PHPMailer::ENCODING_BASE64;
    $m->XMailer = ' ';
    $m->SMTPKeepAlive = (bool)$keep;
    $m->Debugoutput = function ($str) use (&$log) { $log .= rtrim($str) . "\n"; };
    if ($keep) $open = $m;
    return $m;
}
function mail_close()
{
    $log = '';
    if (mail_lib_dir() === '' || !class_exists('\PHPMailer\PHPMailer\PHPMailer', false)) return;
    try { mail_mailer(true, $log)->smtpClose(); } catch (Throwable $e) {}
}
/* Send one email now. Returns ['ok' => bool, 'error' => text, 'log' => SMTP transcript when debug is on]. */
function mail_send_raw($to, $subject, $html, $opt = [])
{
    $to = trim((string)$to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Not a valid email address: ' . $to, 'log' => ''];
    $un = (string)($opt['unsub'] ?? '');
    $reply = MAIL_REPLY_TO !== '' ? MAIL_REPLY_TO : (string)(setting('contact_email') ?: '');
    $fromName = MAIL_FROM_NAME !== '' ? MAIL_FROM_NAME : site();
    if (mail_smtp_ready()) {
        $log = '';
        $keep = !empty($opt['keep']);
        $m = null;
        try {
            $m = mail_mailer($keep, $log);
            $m->SMTPDebug = !empty($opt['debug']) ? 2 : 0;
            $m->clearAllRecipients(); $m->clearReplyTos(); $m->clearCustomHeaders(); $m->clearAttachments();
            $m->setFrom(mail_from(), $fromName);
            if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL)) $m->addReplyTo($reply, $fromName);
            $m->addAddress($to, (string)($opt['name'] ?? ''));
            $m->Subject = $subject;
            $m->isHTML(true);
            $m->Body = $html;
            $m->AltBody = mail_text($html);
            if ($un !== '') { $m->addCustomHeader('List-Unsubscribe', '<' . $un . '>'); $m->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click'); }
            $m->send();
            return ['ok' => true, 'error' => '', 'log' => mail_mask($log)];
        } catch (Throwable $e) {
            $err = ($m && $m->ErrorInfo) ? $m->ErrorInfo : $e->getMessage();
            if ($keep && $m) { try { $m->smtpClose(); } catch (Throwable $x) {} }
            return ['ok' => false, 'error' => mail_mask($err), 'log' => mail_mask($log)];
        }
    }
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: =?UTF-8?B?" . base64_encode($fromName) . "?= <" . mail_from() . ">\r\n"
        . ($reply !== '' ? "Reply-To: $reply\r\n" : '') . ($un !== '' ? "List-Unsubscribe: <$un>\r\nList-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n" : '');
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    return ['ok' => (bool)$ok, 'error' => $ok ? '' : 'PHP mail() could not send it. Fill MAIL_* in config.php to send through your email account.', 'log' => ''];
}
function mail_note_error($err) { try { q("REPLACE INTO settings (k, v) VALUES ('mail_last_error', ?)", [json_encode(['at' => gmdate('c'), 'error' => mb_substr((string)$err, 0, 400)])]); } catch (Throwable $e) {} }
function mail_note_ok() { static $done = false; if ($done) return; $done = true; try { q("REPLACE INTO settings (k, v) VALUES ('mail_last_ok', ?)", [gmdate('c')]); } catch (Throwable $e) {} }
/* Queue an email; it is sent after the page or app has its answer, so nobody waits for the mail server.
 * $uid adds an unsubscribe link (leave 0 for password resets and other emails members must always get). */
function send_mail($to, $subject, $html, $uid = 0)
{
    global $ZMAIL;
    if (!is_array($ZMAIL)) { $ZMAIL = []; register_shutdown_function('mail_flush'); }
    $ZMAIL[] = [$to, $subject, $html, (int)$uid];
    return true;
}
function mail_flush()
{
    global $ZMAIL;
    if (!$ZMAIL) return;
    $jobs = $ZMAIL; $ZMAIL = [];
    ignore_user_abort(true);
    @set_time_limit(90);
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    $keep = count($jobs) > 1;
    foreach ($jobs as $j) {
        $r = mail_send_raw($j[0], $j[1], mail_layout($j[2], $j[3]), ['keep' => $keep, 'unsub' => mail_unsub_link($j[3])]);
        if ($r['ok']) mail_note_ok(); else { mail_note_error($r['error']); error_log('ZAVENTRA mail: ' . $r['error']); }
    }
    if ($keep) mail_close();
}

/* ---------------- NUDITY SNAPSHOTS (evidence for admin review) ----------------
 * When the on-device guard ends a video call or a live for nudity, the phone or browser that saw it sends up to
 * 3 of the frames it flagged. Each one is re-saved as a small JPEG (anything else is dropped), encrypted with
 * AES-256-GCM (the key is kept in the database) and stored OUTSIDE the website folder, so no web link can reach it.
 * Only admins can open them, in admin.php (blurred until clicked; every view is logged). They are kept until an
 * admin deletes them, or the member's account is deleted. Nothing is stored for calls or lives without a violation. */
const EVIDENCE_MAX_SHOTS = 3;
function evidence_dir($create = true)
{
    static $d = null;
    if ($d !== null) return $d;
    $c = [];
    if (defined('EVIDENCE_DIR') && EVIDENCE_DIR !== '') $c[] = rtrim(EVIDENCE_DIR, '/') . '/';
    $c[] = dirname(__DIR__) . '/zaventra_private/evidence/'; // e.g. /home/<user>/zaventra_private/evidence (not on the web)
    $c[] = __DIR__ . '/zv_private/evidence/';                // fallback inside the site, blocked from the web
    foreach ($c as $x) {
        if (!@is_dir($x) && $create) @mkdir($x, 0700, true);
        if (@is_dir($x) && @is_writable($x)) {
            $deny = "# zv-private\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\nOptions -Indexes\n";
            foreach ([rtrim($x, '/'), dirname(rtrim($x, '/'))] as $p) if (!@is_file($p . '/.htaccess')) @file_put_contents($p . '/.htaccess', $deny);
            if (!@is_file($x . 'index.html')) @file_put_contents($x . 'index.html', '');
            return $d = $x;
        }
    }
    return $d = '';
}
/* True when the snapshot folder is outside the website folder (the safest place). */
function evidence_outside_web() { $d = evidence_dir(false); return $d !== '' && strpos(realpath($d) ?: $d, realpath(__DIR__) ?: __DIR__) !== 0; }
function evidence_key()
{
    static $k = null;
    if ($k !== null) return $k;
    $v = (string)val("SELECT v FROM settings WHERE k='evidence_key'");
    if ($v === '') {
        q("INSERT IGNORE INTO settings (k, v) VALUES ('evidence_key', ?)", [base64_encode(random_bytes(32))]);
        $v = (string)val("SELECT v FROM settings WHERE k='evidence_key'");
    }
    return $k = base64_decode($v);
}
/* A picture someone sent → a clean JPEG of at most 640 px, or null when it is not a real picture. */
function evidence_clean($raw)
{
    $info = @getimagesizefromstring($raw);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < 16 || $info[1] < 16 || $info[0] * $info[1] > 40000000) return null;
    if (!function_exists('imagecreatefromstring')) return $info[2] === IMAGETYPE_JPEG ? $raw : null;
    $im = @imagecreatefromstring($raw);
    if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im); $s = min(1, 640 / max($w, $h));
    if ($s < 1) { $nw = max(1, (int)round($w * $s)); $nh = max(1, (int)round($h * $s)); $t = imagecreatetruecolor($nw, $nh); imagecopyresampled($t, $im, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($im); $im = $t; }
    ob_start(); imagejpeg($im, null, 78); $out = ob_get_clean(); imagedestroy($im);
    return $out !== '' ? $out : null;
}
/* Save the snapshots sent with a violation. $shots: list of base64 JPEG/PNG (data: URLs are fine). Returns how many were kept. */
function evidence_save($shots, $reportId, $userId, $reporterId, $source, $refId, $kind, $score)
{
    if (!is_array($shots) || !$shots || !$reportId) return 0;
    $have = (int)val("SELECT COUNT(*) FROM evidence WHERE report_id=?", [$reportId]);
    $room = max(0, EVIDENCE_MAX_SHOTS * 2 - $have); // a live seen by many viewers: up to 6 per report
    $dir = evidence_dir();
    if ($dir === '' || $room === 0) return 0;
    $n = 0;
    foreach (array_slice(array_values($shots), 0, min(EVIDENCE_MAX_SHOTS, $room)) as $b64) {
        if (!is_string($b64) || strlen($b64) > 1500000) continue;
        $raw = base64_decode(preg_replace('#^data:image/[a-z]+;base64,#i', '', trim($b64)), true);
        if ($raw === false || strlen($raw) < 100) continue;
        $jpg = evidence_clean($raw);
        if ($jpg === null) continue;
        $sz = @getimagesizefromstring($jpg);
        $iv = random_bytes(12); $tag = '';
        $ct = function_exists('openssl_encrypt') ? openssl_encrypt($jpg, 'aes-256-gcm', evidence_key(), OPENSSL_RAW_DATA, $iv, $tag) : false;
        $blob = $ct !== false ? 'ZV1' . $iv . $tag . $ct : 'ZV0' . $jpg;
        $file = bin2hex(random_bytes(16)) . '.bin';
        if (@file_put_contents($dir . $file, $blob) === false) continue;
        @chmod($dir . $file, 0600);
        q("INSERT INTO evidence (report_id, user_id, reporter_id, source, ref_id, kind, score, file, w, h, bytes) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
            [$reportId, $userId, $reporterId, $source, $refId, mb_substr((string)$kind, 0, 40), round((float)$score, 3), $file, (int)($sz[0] ?? 0), (int)($sz[1] ?? 0), strlen($jpg)]);
        $n++;
    }
    return $n;
}
/* The JPEG of one snapshot, or null. */
function evidence_read($e)
{
    $dir = evidence_dir(false);
    $b = $dir !== '' && preg_match('/^[a-f0-9]{32}\.bin$/', (string)$e['file']) ? @file_get_contents($dir . $e['file']) : false;
    if ($b === false || strlen($b) < 4) return null;
    if (substr($b, 0, 3) === 'ZV0') return substr($b, 3);
    if (substr($b, 0, 3) !== 'ZV1' || strlen($b) < 32) return null;
    $p = openssl_decrypt(substr($b, 31), 'aes-256-gcm', evidence_key(), OPENSSL_RAW_DATA, substr($b, 3, 12), substr($b, 15, 16));
    return $p === false ? null : $p;
}
/* Delete snapshots (rows + files). $where like 'report_id=?' */
function evidence_delete($where, $params)
{
    $dir = evidence_dir(false); $n = 0;
    foreach (rows("SELECT id, file FROM evidence WHERE $where", $params) as $e) {
        if ($dir !== '' && preg_match('/^[a-f0-9]{32}\.bin$/', (string)$e['file'])) @unlink($dir . $e['file']);
        q("DELETE FROM evidence WHERE id=?", [$e['id']]); $n++;
    }
    return $n;
}
/* A member's account is deleted: their own snapshots go; reports they made about others stay (shown as "deleted member"). */
function evidence_forget_user($id)
{
    evidence_delete('user_id=?', [(int)$id]);
    q("UPDATE evidence SET reporter_id=0 WHERE reporter_id=?", [(int)$id]);
}

/* ---------------- SAFETY (free, on-device + image fingerprints) ----------------
 * Video calls: the app checks frames on the phone with two free open-source models
 * (open_nsfw + NudeNet body-part detector). Admins tune them in Admin → Safety.
 * Example images that admins add are turned into a 64-bit fingerprint (dHash) and
 * deleted at once — the pictures themselves are never stored. Any profile photo that
 * matches a fingerprint is refused, and the app also compares video frames with them. */
function safety_settings()
{
    $sens = setting('safety_sensitivity', 'normal');
    $t = ['relaxed' => [0.75, 0.95], 'normal' => [0.6, 0.9], 'strict' => [0.45, 0.8]][$sens] ?? [0.6, 0.9];
    return ['sensitivity' => $sens, 'parts' => $t[0], 'nsfw' => $t[1], 'belly' => setting('safety_belly', 'suspend') === 'blur' ? 'blur' : 'suspend',
        'face_required' => setting('safety_face', '1') === '1', 'first' => setting('safety_first', 'suspend') === 'ban' ? 'ban' : 'suspend',
        'suspend_days' => max(1, min(365, (int)setting('safety_suspend_days', 7)))];
}
function dhash_image($path)
{
    if (!function_exists('imagecreatefromstring')) return null;
    $data = @file_get_contents($path); if ($data === false) return null;
    $im = @imagecreatefromstring($data); if (!$im) return null;
    $s = imagecreatetruecolor(9, 8);
    imagecopyresampled($s, $im, 0, 0, 0, 0, 9, 8, imagesx($im), imagesy($im));
    imagedestroy($im);
    $bits = '';
    for ($y = 0; $y < 8; $y++) {
        $prev = null;
        for ($x = 0; $x < 9; $x++) {
            $c = imagecolorat($s, $x, $y);
            $g = (($c >> 16) & 255) * 299 + (($c >> 8) & 255) * 587 + ($c & 255) * 114;
            if ($prev !== null) $bits .= $g > $prev ? '1' : '0';
            $prev = $g;
        }
    }
    imagedestroy($s);
    $hex = '';
    foreach (str_split($bits, 4) as $n) $hex .= dechex(bindec($n));
    return $hex;
}
function hash_distance($a, $b)
{
    $d = 0;
    for ($i = 0; $i < 16; $i++) { $x = hexdec($a[$i]) ^ hexdec($b[$i]); $d += ($x & 1) + (($x >> 1) & 1) + (($x >> 2) & 1) + (($x >> 3) & 1); }
    return $d;
}
/* Returns the matching example (category) when the photo looks like a known nudity example. */
function known_bad_image($path)
{
    $h = dhash_image($path);
    if (!$h) return null;
    foreach (rows("SELECT hash, category FROM safety_hashes") as $r) if (hash_distance($h, $r['hash']) <= 8) return $r['category'];
    return null;
}
/* A temporary suspension ends by itself. */
function lift_suspension(&$u)
{
    if ($u && $u['status'] === 'suspended' && !empty($u['suspended_until']) && strtotime($u['suspended_until']) <= time()) {
        q("UPDATE users SET status='active', suspended_until=NULL WHERE id=? AND status='suspended'", [$u['id']]);
        $u['status'] = 'active'; $u['suspended_until'] = null;
    }
}
function suspended_text($u)
{
    if ($u['status'] === 'suspended' && !empty($u['suspended_until'])) return 'Your account is suspended until ' . date('j M Y, H:i', strtotime($u['suspended_until'])) . ' for breaking the video call rules.';
    if ($u['status'] === 'suspended' && val("SELECT 1 FROM reports WHERE reported_id=? AND reason=? AND status<>'dismissed' LIMIT 1", [$u['id'], AUTO_NUDITY_REASON]))
        return 'Your account is suspended for showing nudity or sexual content in a video call or live stream. It stays suspended until an administrator reviews it.';
    return 'Your account has been suspended.';
}

/* ---------------- REAL-TIME SYNC ----------------
 * Every change that another screen should show at once (new message, read receipt, notification,
 * like, match, follow, call) adds a tiny event for that member. The app asks "anything new since
 * event N?" every few seconds (api.php?r=sync) and refreshes only what changed. Events older than
 * an hour are pruned. */
function sync_bump($uids, $kind)
{
    static $seen = [];
    foreach ((array)$uids as $uid) {
        $uid = (int)$uid;
        if ($uid <= 0 || isset($seen[$uid . $kind])) continue;
        $seen[$uid . $kind] = true;
        try { q("INSERT INTO sync_events (user_id, kind) VALUES (?,?)", [$uid, substr($kind, 0, 20)]); } catch (Throwable $e) {}
        rt_queue($uid, $kind);
    }
}
/* Also tell the member's app over its WebSocket (Centrifugo), in one batch after the page has been sent. */
function rt_on() { return RT_WS_URL !== '' && RT_API_URL !== '' && RT_API_KEY !== '' && RT_TOKEN_SECRET !== ''; }
function rt_queue($uid, $kind)
{
    global $ZRT;
    if (!rt_on()) return;
    if (!is_array($ZRT)) {
        $ZRT = [];
        register_shutdown_function(function () {
            global $ZRT;
            if (!$ZRT) return;
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            $cmds = [];
            foreach ($ZRT as $u => $kinds) $cmds[] = ['publish' => ['channel' => 'user' . (int)$u, 'data' => ['kinds' => array_keys($kinds)]]];
            $ZRT = [];
            foreach (array_chunk($cmds, 500) as $chunk) {
                $ch = curl_init(rtrim(RT_API_URL, '/') . '/batch');
                curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['commands' => $chunk, 'parallel' => true]), CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-API-Key: ' . RT_API_KEY], CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 5]);
                curl_exec($ch); curl_close($ch);
            }
        });
    }
    $ZRT[(int)$uid][$kind] = true;
}
function notify($uid, $type, $from = null, $data = '')
{
    $sk = ['like' => 'likes', 'superlike' => 'likes', 'match' => 'matches', 'automatch' => 'matches', 'follow' => 'follow', 'visit' => 'likes',
        'premium' => 'me', 'verified' => 'me', 'photo_approved' => 'me', 'photo_rejected' => 'me', 'purchase' => 'me', 'gift' => 'me', 'missed_call' => 'message', 'capsule' => 'message', 'date' => 'message', 'goodbye' => 'message'];
    sync_bump($uid, 'notify'); if (isset($sk[$type])) sync_bump($uid, $sk[$type]);

    q("INSERT INTO notifications (user_id, type, from_id, data) VALUES (?,?,?,?)", [$uid, $type, $from, mb_substr((string)$data, 0, 255)]);
    push_for_notify($uid, $type, $from, (string)$data);
}

/* ---------------- PUSH NOTIFICATIONS (Firebase Cloud Messaging, HTTP v1) ---------------- */
function sa_path($p) { if ($p === '' || is_file($p) || ZV_SECRETS === '') return $p; $alt = rtrim(ZV_SECRETS, '/') . '/' . basename($p); return is_file($alt) ? $alt : $p; }
function fcm_sa_file() { $f = sa_path(FIREBASE_SERVICE_ACCOUNT_FILE !== '' ? FIREBASE_SERVICE_ACCOUNT_FILE : GOOGLE_SERVICE_ACCOUNT_FILE); return ($f !== '' && is_file($f)) ? $f : ''; }
function fcm_configured() { return FIREBASE_PROJECT_ID !== '' && fcm_sa_file() !== '' && function_exists('curl_init'); }
function fcm_http($method, $url, $headers = [], $body = null)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, json_decode((string)$res, true)];
}
function fcm_b64($d) { return rtrim(strtr(base64_encode($d), '+/', '-_'), '='); }
function fcm_access_token()
{
    $tok = val("SELECT v FROM settings WHERE k='fcm_token'");
    $exp = (int)val("SELECT v FROM settings WHERE k='fcm_token_exp'");
    if ($tok && $exp > time() + 120) return $tok;
    $sa = json_decode((string)file_get_contents(fcm_sa_file()), true);
    if (!is_array($sa) || empty($sa['private_key']) || empty($sa['client_email'])) throw new Exception('Invalid Firebase service account file');
    $now = time();
    $jwt = fcm_b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . fcm_b64(json_encode(['iss' => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => GP_OAUTH_URL, 'iat' => $now, 'exp' => $now + 3600]));
    if (!openssl_sign($jwt, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) throw new Exception('Could not sign Firebase JWT');
    list($code, $r) = fcm_http('POST', GP_OAUTH_URL, ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . fcm_b64($sig)]));
    if ($code !== 200 || empty($r['access_token'])) throw new Exception('Firebase OAuth failed: ' . json_encode($r));
    q("REPLACE INTO settings (k, v) VALUES ('fcm_token', ?), ('fcm_token_exp', ?)", [$r['access_token'], (string)($now + (int)($r['expires_in'] ?? 3600))]);
    return $r['access_token'];
}
/* Website (browser) notifications: where a tap opens, plus icon and urgency. Phones ignore this part. */
function push_web_link($data)
{
    $base = SITE_URL !== '' ? rtrim(SITE_URL, '/') . '/' : '';
    if (strpos($base, 'https://') !== 0) return '';
    $t = (string)($data['type'] ?? ''); $f = (int)($data['from'] ?? 0);
    if ($t === 'live' && !empty($data['live'])) return $base . '?page=live&id=' . (int)$data['live'];
    if ($f && in_array($t, ['message', 'match', 'automatch', 'capsule', 'duel', 'duel_done', 'missed_call', 'call', 'spark', 'date', 'goodbye'], true)) return $base . '?page=chat&id=' . $f;
    if ($f && in_array($t, ['follow', 'visit', 'super'], true)) return $base . '?page=profile&id=' . $f;
    if (in_array($t, ['like', 'superlike'], true)) return $base . '?page=likes'; // who liked you (blurred without Premium)
    return $base . '?page=notifications';
}
function push_web_part($data, $title, $body, $isCall)
{
    $link = push_web_link($data);
    if ($link === '') return null;
    $base = rtrim(SITE_URL, '/') . '/';
    return ['headers' => ['Urgency' => 'high', 'TTL' => $isCall ? '40' : '86400'],
        'notification' => ['title' => $title, 'body' => $body, 'icon' => $base . 'index.php?icon=192', 'badge' => $base . 'index.php?icon=badge',
            'tag' => (string)($data['type'] ?? 'zaventra') . (string)($data['from'] ?? ''), 'renotify' => true, 'requireInteraction' => (bool)$isCall],
        'fcm_options' => ['link' => $link]];
}
/* The last push Google refused (shown in admin.php → System), so a wrong key or permission is never silent. */
function push_note_error($code, $status, $message)
{
    try { q("REPLACE INTO settings (k, v) VALUES ('push_last_error', ?)", [json_encode(['at' => gmdate('c'), 'code' => (int)$code, 'status' => (string)$status, 'message' => mb_substr((string)$message, 0, 300)])]); } catch (Throwable $e) {}
}
function push_note_ok()
{
    static $done = false;
    if ($done) return;
    $done = true;
    try { q("REPLACE INTO settings (k, v) VALUES ('push_last_ok', ?)", [gmdate('c')]); } catch (Throwable $e) {}
}
/* Queue a push to every device of a member; sent after the response has gone back to the phone. */
function push_user($uid, $title, $body, $data = [])
{
    global $ZPUSH;
    if (!fcm_configured()) return;
    if (!is_array($ZPUSH)) { $ZPUSH = []; register_shutdown_function('push_flush'); }
    $ZPUSH[] = [(int)$uid, $title, $body, $data];
}
function push_flush()
{
    global $ZPUSH;
    if (!$ZPUSH) return;
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    try { $tok = fcm_access_token(); } catch (Throwable $e) { error_log('ZAVENTRA push: ' . $e->getMessage()); push_note_error(0, 'SIGN_IN', $e->getMessage()); return; }
    foreach ($ZPUSH as $p) {
        list($uid, $title, $body, $data) = $p;
        $devices = rows("SELECT t.id, t.token, t.platform, u.lang FROM push_tokens t JOIN users u ON u.id=t.user_id WHERE t.user_id=? AND u.push_enabled=1 AND u.status='active' ORDER BY t.id DESC LIMIT 5", [$uid]);
        $isCall = ($data['type'] ?? '') === 'call';
        foreach ($devices as $d) {
            $lt = $title; $lb = $body;
            $an = ['priority' => 'high', 'notification' => ['channel_id' => $isCall ? 'zaventra_calls' : 'zaventra_main', 'sound' => 'default', 'tag' => (string)($data['type'] ?? 'zaventra') . (string)($data['from'] ?? '')]];
            if ($isCall) $an['ttl'] = '40s';
            $msg = ['message' => ['token' => $d['token'], 'notification' => ['title' => $lt, 'body' => $lb],
                'data' => array_map('strval', $data + ['title' => $lt, 'body' => $lb]), 'android' => $an]];
            if ($d['platform'] === 'web' && ($wp = push_web_part($data, $lt, $lb, $isCall))) $msg['message']['webpush'] = $wp;
            try {
                list($code, $r) = fcm_http('POST', FCM_API_BASE . '/projects/' . FIREBASE_PROJECT_ID . '/messages:send', ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], json_encode($msg));
                $st = $r['error']['status'] ?? '';
                if ($code === 404 || $st === 'UNREGISTERED' || ($code === 400 && $st === 'INVALID_ARGUMENT')) q("DELETE FROM push_tokens WHERE id=?", [$d['id']]);
                elseif ($code !== 200) push_note_error($code, $st, (string)($r['error']['message'] ?? ''));
                else push_note_ok();
            } catch (Throwable $e) { error_log('ZAVENTRA push: ' . $e->getMessage()); }
        }
    }
    $ZPUSH = [];
}
/* ---------------- FOLLOWS (same rules as the app API) ---------------- */
function follow_counts($uid)
{
    $uid = (int)$uid;
    $r = row("SELECT (SELECT COUNT(*) FROM follows f JOIN users u ON u.id=f.follower_id AND u.status='active' WHERE f.followed_id=?) AS followers,
                     (SELECT COUNT(*) FROM follows f JOIN users u ON u.id=f.followed_id AND u.status='active' WHERE f.follower_id=?) AS following", [$uid, $uid]);
    return ['followers_count' => (int)($r['followers'] ?? 0), 'following_count' => (int)($r['following'] ?? 0)];
}
function is_following($a, $b) { return (bool)val("SELECT 1 FROM follows WHERE follower_id=? AND followed_id=?", [(int)$a, (int)$b]); }
function follow_set($me, $id, $on)
{
    $id = (int)$id;
    if (!$id || $id === (int)$me['id']) return null;
    $t = row("SELECT id, status FROM users WHERE id=?", [$id]);
    if (!$t || $t['status'] !== 'active' || blocked($me['id'], $id)) return null;
    if ($on) {
        $added = q("INSERT IGNORE INTO follows (follower_id, followed_id) VALUES (?,?)", [$me['id'], $id])->rowCount() > 0;
        if ($added && !val("SELECT 1 FROM notifications WHERE user_id=? AND from_id=? AND type='follow' AND created_at > NOW() - INTERVAL 1 DAY", [$id, $me['id']])) notify($id, 'follow', $me['id']);
    } else {
        q("DELETE FROM follows WHERE follower_id=? AND followed_id=?", [$me['id'], $id]);
    }
    sync_bump([$me['id'], $id], 'follow');
    return ['following' => is_following($me['id'], $id), 'follows_me' => is_following($id, $me['id'])] + follow_counts($id);
}
const APP_PLAY_URL = 'https://play.google.com/store/apps/details?id=tz.co.salesmaster.zaventra';

/* Text of the push sent for each kind of notification (likes stay anonymous: who liked you is a Premium feature). */
function push_for_notify($uid, $type, $from, $data)
{
    if (!fcm_configured()) return;
    $n = $from ? (string)val("SELECT name FROM users WHERE id=?", [$from]) : '';
    $t = ['match' => ["It's a match! 💞", "You and $n like each other. Say hi!"],
        'automatch' => ['📍 New match near you', "You matched with $n" . ($data !== '' ? ", $data away" : '') . '.'],
        'like' => ['Someone likes you 💗', 'Open ZAVENTRA to see who.'],
        'superlike' => ['⭐ You got a Super Like!', 'Someone really likes you. Open ZAVENTRA to see who.'],
        'spark' => ['💬 A note from ' . $n, $data !== '' ? mb_substr($data, 0, 120) : 'They replied to your Daily Spark.'],
        'premium' => ['👑 Premium is active', 'Enjoy unlimited messages, likes and more.'],
        'photo_approved' => ['✅ Photo approved', 'Your new photo is now on your profile.'],
        'photo_rejected' => ['Photo not approved', 'It did not meet our community guidelines.'],
        'goodbye' => ['💚 A kind goodbye from ' . $n, $data],
        'date' => $type === 'date' ? date_note($data, $n, val("SELECT tz_offset FROM users WHERE id=?", [$uid])) : null,
        'capsule' => ['⏳ A time capsule just opened', "Your message from $n is ready to read."],
        'duel' => ['⚔️ This or That challenge', "$n challenged you. Play now!"],
        'duel_done' => ['⚔️ Duel results are in', "See how in sync you are with $n."],
        'purchase' => ['✅ Your purchase is ready', ($data !== '' ? $data : 'Your extra') . ' has been added to your account.'],
        'follow' => ['👋 New follower', "$n started following you."],
        'missed_call' => ['📞 Missed ' . ($data === 'video' ? 'video' : 'voice') . ' call', "You missed a call from $n. Call back?"]][$type] ?? null;
    if ($t) push_user($uid, $t[0], $t[1], ['type' => $type, 'from' => (string)(int)$from]);
}

/* ---------------- EXTRAS SHOP (one-time purchases) ----------------
 * In the app these are Google Play in-app products; on the website they use the same manual payment as Premium.
 * Prices here are shown on the website and as a fallback in the app; Google Play prices are set in Play Console. */
function shop_items()
{
    $list = [
        'verified' => ['zaventra_verified', 'Verified badge', 4.99, false, 'verified',
            'Get the blue ✔ Verified badge after a quick selfie check, reviewed within 24 hours. Verified profiles show members you are real. One-time payment — included free with Premium.'],
        'boost' => ['zaventra_boost_1', 'Profile Boost', 1.99, true, 'bolt', 'Be shown first in People, Discover and Nearby for 30 minutes, so more people see you.'],
        'boost5' => ['zaventra_boost_5', '5 Profile Boosts', 6.99, true, 'bolt', 'Five 30-minute Boosts to use whenever you like. Never expire.'],
        'supers' => ['zaventra_superlikes_5', '5 Super Likes', 2.99, true, 'star', 'Super Likes are shown first and marked with a star, so you stand out. Used after your daily free ones. Never expire.'],
        'messages' => ['zaventra_messages_20', '20 extra messages', 1.99, true, 'chat', 'Keep chatting without a subscription. Added on top of your free messages. Never expire.'],
    ];
    $out = [];
    foreach ($list as $k => $v) $out[$k] = ['key' => $k, 'product_id' => $v[0], 'name' => $v[1], 'price' => (float)setting('shop_price_' . $k, (string)$v[2]),
        'currency' => setting('shop_currency', 'USD'), 'consumable' => $v[3], 'icon' => $v[4], 'desc' => $v[5]];
    return $out;
}
function shop_item_by_product($pid) { foreach (shop_items() as $it) if ($it['product_id'] === $pid) return $it; return null; }
function shop_grant($uid, $key)
{
    if (strpos((string)$key, 'coins_') === 0) return coins_grant($uid, $key);
    $add = ['boost' => ['credit_boosts', 1], 'boost5' => ['credit_boosts', 5], 'supers' => ['credit_supers', 5], 'messages' => ['credit_messages', 20]];
    if ($key === 'verified') q("UPDATE users SET verify_paid=1 WHERE id=?", [$uid]);
    elseif (isset($add[$key])) q("UPDATE users SET {$add[$key][0]}={$add[$key][0]}+{$add[$key][1]} WHERE id=?", [$uid]);
    else return false;
    $items = shop_items();
    notify($uid, 'purchase', null, $items[$key]['name']);
    return true;
}
/* ---------------- GIFTS ----------------
 * Members buy coins in the app (Google Play) and send gifts during video calls and live streams.
 * The receiver collects gift points (gift_share % of the coins, set in admin.php) and spends them on
 * boosts, super likes, messages, Premium days and gift-only perks. Same code in api.php and index.php. */
function gift_types()
{
    $def = ['rose' => ['🌹', 'Rose', 10], 'heart' => ['💖', 'Heart', 20], 'kiss' => ['💋', 'Kiss', 50], 'teddy' => ['🧸', 'Teddy bear', 100],
        'ring' => ['💍', 'Ring', 300], 'crown' => ['👑', 'Crown', 500], 'diamond' => ['💎', 'Diamond', 1000], 'rocket' => ['🚀', 'Rocket', 2000]];
    $cfg = json_decode((string)setting('gift_types', ''), true);
    $out = [];
    foreach ($def as $k => $v) {
        $c = is_array($cfg) && isset($cfg[$k]) && is_array($cfg[$k]) ? $cfg[$k] : [];
        $out[$k] = ['key' => $k, 'emoji' => $v[0], 'name' => (string)($c['name'] ?? $v[1]), 'coins' => max(1, (int)($c['coins'] ?? $v[2])), 'active' => !isset($c['active']) || (bool)$c['active']];
    }
    return $out;
}
/* Coin packs = consumable Google Play products (create them in Play Console with these product IDs). */
function coin_packs()
{
    $def = ['coins_100' => ['zaventra_coins_100', 100, 0.99], 'coins_550' => ['zaventra_coins_550', 550, 4.99], 'coins_1200' => ['zaventra_coins_1200', 1200, 9.99], 'coins_3000' => ['zaventra_coins_3000', 3000, 19.99]];
    $out = [];
    foreach ($def as $k => $v) {
        $coins = max(1, (int)setting('coin_amount_' . $k, (string)$v[1]));
        $out[$k] = ['key' => $k, 'product_id' => (string)setting('coin_product_' . $k, $v[0]), 'coins' => $coins, 'name' => number_format($coins) . ' coins',
            'price' => (float)setting('coin_price_' . $k, (string)$v[2]), 'currency' => setting('shop_currency', 'USD'), 'consumable' => true, 'icon' => 'coin', 'desc' => 'Coins to send gifts in video calls and live streams.'];
    }
    return $out;
}
function coin_pack_by_product($pid) { foreach (coin_packs() as $p) if ($p['product_id'] === $pid) return $p; return null; }
function gift_rewards()
{
    $def = [
        'boost' => ['⚡', '1 Profile Boost', 150, 'Be shown first for 30 minutes.'],
        'supers' => ['⭐', '5 Super Likes', 200, 'Stand out with a star.'],
        'messages' => ['💬', '20 extra messages', 150, 'Keep chatting without a subscription.'],
        'premium7' => ['👑', '7 days of Premium', 1000, 'Everything in Premium for a week.'],
        'premium30' => ['👑', '30 days of Premium', 3000, 'Everything in Premium for a month.'],
        'frame' => ['🖼️', 'Gift frame · 30 days', 500, 'A glowing golden frame around your photos.'],
        'spotlight' => ['🔦', 'Top gifted spotlight · 24 hours', 400, 'Shown first in People, Discover and Live, marked “Top gifted”.'],
        'highlight' => ['✨', 'Highlighted live comments · 7 days', 200, 'Your comments shine gold in every live stream.'],
    ];
    $out = [];
    foreach ($def as $k => $v) $out[$k] = ['key' => $k, 'emoji' => $v[0], 'name' => $v[1], 'points' => max(1, (int)setting('gift_reward_' . $k, (string)$v[2])), 'desc' => $v[3],
        'active' => setting('gift_reward_off_' . $k, '0') !== '1'];
    return $out;
}
function gift_share() { return max(1, min(100, (int)setting('gift_share', '70'))); }
/* Earned automatically from all gift points ever received. */
function gift_badge($total)
{
    $t = (int)$total;
    if ($t >= (int)setting('gift_badge_gold', '50000')) return 'gold';
    if ($t >= (int)setting('gift_badge_silver', '10000')) return 'silver';
    if ($t >= (int)setting('gift_badge_bronze', '1000')) return 'bronze';
    return null;
}
function gift_until($v) { return !empty($v) && strtotime($v) > time(); }
function gift_iso($v) { return $v ? (function_exists('iso') ? iso($v) : date('c', strtotime($v))) : null; }
function wallet_json($u)
{
    return ['coins' => (int)($u['coins'] ?? 0), 'points' => (int)($u['gift_points'] ?? 0), 'points_total' => (int)($u['gift_points_total'] ?? 0),
        'badge' => gift_badge($u['gift_points_total'] ?? 0), 'frame_until' => gift_until($u['frame_until'] ?? null) ? gift_iso($u['frame_until']) : null,
        'spotlight_until' => gift_until($u['spotlight_until'] ?? null) ? gift_iso($u['spotlight_until']) : null, 'highlight_until' => gift_until($u['highlight_until'] ?? null) ? gift_iso($u['highlight_until']) : null];
}
function coin_log($uid, $kind, $coins, $points, $ref = '')
{
    q("INSERT INTO coin_log (user_id, kind, coins, points, ref) VALUES (?,?,?,?,?)", [(int)$uid, $kind, (int)$coins, (int)$points, mb_substr((string)$ref, 0, 80)]);
}
/* Spend gift points on a reward. Returns [ok, message]. */
function gift_redeem($uid, $key)
{
    $all = gift_rewards();
    $r = $all[$key] ?? null;
    if (!$r || !$r['active']) return [false, 'This reward is not available.'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (!q("UPDATE users SET gift_points=gift_points-? WHERE id=? AND gift_points>=?", [$r['points'], $uid, $r['points']])->rowCount()) {
            $pdo->rollBack();
            return [false, 'You need ' . number_format($r['points']) . ' gift points for this.'];
        }
        $ext = function ($col, $interval) use ($uid) { q("UPDATE users SET $col=DATE_ADD(GREATEST(COALESCE($col, NOW()), NOW()), INTERVAL $interval) WHERE id=?", [$uid]); };
        switch ($key) {
            case 'boost': q("UPDATE users SET credit_boosts=credit_boosts+1 WHERE id=?", [$uid]); break;
            case 'supers': q("UPDATE users SET credit_supers=credit_supers+5 WHERE id=?", [$uid]); break;
            case 'messages': q("UPDATE users SET credit_messages=credit_messages+20 WHERE id=?", [$uid]); break;
            case 'premium7': $ext('premium_until', '7 DAY'); break;
            case 'premium30': $ext('premium_until', '30 DAY'); break;
            case 'frame': $ext('frame_until', '30 DAY'); break;
            case 'spotlight': $ext('spotlight_until', '24 HOUR'); break;
            case 'highlight': $ext('highlight_until', '7 DAY'); break;
        }
        coin_log($uid, 'redeem', 0, -$r['points'], $key);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    notify($uid, 'purchase', null, $r['name']);
    return [true, $r['emoji'] . ' ' . $r['name'] . ' is yours!'];
}
/* Coins bought on Google Play (or approved by an admin). */
function coins_grant($uid, $packKey, $ref = '')
{
    $p = coin_packs()[$packKey] ?? null;
    if (!$p) return false;
    q("UPDATE users SET coins=coins+? WHERE id=?", [$p['coins'], $uid]);
    coin_log($uid, 'buy', $p['coins'], 0, $ref ?: $p['product_id']);
    notify($uid, 'purchase', null, $p['name']);
    return true;
}
// Verification needs the Verified badge purchase (or Premium) unless the admin turns that off.
function verify_allowed($u) { return setting('verify_requires_payment', '1') !== '1' || premium($u) || !empty($u['verify_paid']); }
function verify_price_text() { $it = shop_items()['verified']; return $it['currency'] . ' ' . number_format($it['price'], 2); }
// Daily Boost for Premium; otherwise a Boost credit. Returns [ok, message].
function use_boost($u)
{
    $daily = premium($u) && !($u['boost_until'] && strtotime($u['boost_until']) > time() - 86400 + 1800);
    if (!$daily && (int)$u['credit_boosts'] < 1)
        return [false, premium($u) ? 'You have used today’s free Boost. Get extra Boosts in Extras.' : 'Get a Profile Boost in Extras, or go Premium for a free Boost every day.'];
    if ($u['boost_until'] && strtotime($u['boost_until']) > time()) return [false, 'Your Boost is already running.'];
    q("UPDATE users SET boost_until=DATE_ADD(NOW(), INTERVAL 30 MINUTE)" . ($daily ? '' : ', credit_boosts=credit_boosts-1') . " WHERE id=?", [$u['id']]);
    return [true, 'Boost activated! You are shown first for 30 minutes ⚡'];
}

/* ---------------- THIS OR THAT DUEL ---------------- */
function this_or_that()
{
    return [['Beach', 'Mountains'], ['Coffee', 'Tea'], ['Sunrise', 'Sunset'], ['Night in', 'Night out'], ['Dogs', 'Cats'], ['Call', 'Text'],
        ['Road trip', 'Flight'], ['Sweet', 'Savoury'], ['Movies', 'Series'], ['City', 'Countryside'], ['Plan everything', 'Go with the flow'],
        ['Cook together', 'Eat out'], ['Early bird', 'Night owl'], ['Books', 'Podcasts'], ['Dance', 'Sing'], ['Summer', 'Winter'],
        ['Adventure', 'Relaxation'], ['Big party', 'Small dinner'], ['Rain', 'Sunshine'], ['Chocolate', 'Vanilla'], ['Love letters', 'Surprise gifts'],
        ['Romantic comedy', 'Action movie'], ['Pizza', 'Burger'], ['Museum', 'Theme park'], ['Save', 'Spend'], ['Gym', 'Yoga'],
        ['Football', 'Basketball'], ['Lake', 'Ocean'], ['Old songs', 'New hits'], ['Hug', 'Kiss on the cheek'], ['Picnic', 'Candlelight dinner'],
        ['Camping', 'Hotel'], ['Spicy', 'Mild'], ['Morning workout', 'Evening walk'], ['Talk it out', 'Sleep on it'], ['Texting all day', 'One long call'],
        ['Fireworks', 'Stargazing'], ['Live music', 'Karaoke'], ['Shoes off at home', 'Slippers'], ['Breakfast in bed', 'Brunch out']];
}
function duel_json($d, $meId)
{
    $all = this_or_that(); $pairs = [];
    foreach (explode(',', $d['qs']) as $i) if (isset($all[(int)$i])) $pairs[] = $all[(int)$i];
    $iamA = (int)$d['a_id'] === (int)$meId;
    $mine = $iamA ? $d['a_ans'] : $d['b_ans']; $theirs = $iamA ? $d['b_ans'] : $d['a_ans'];
    $done = $d['a_ans'] !== null && $d['b_ans'] !== null;
    $same = 0;
    if ($done) for ($i = 0; $i < strlen($d['a_ans']); $i++) if ($d['a_ans'][$i] === ($d['b_ans'][$i] ?? '')) $same++;
    return ['id' => (int)$d['id'], 'pairs' => $pairs, 'mine' => $mine, 'theirs' => $done ? $theirs : null, 'they_answered' => $theirs !== null,
        'done' => $done, 'sync' => $done && $pairs ? (int)round($same / count($pairs) * 100) : null, 'other_id' => (int)($iamA ? $d['b_id'] : $d['a_id'])];
}

/* ---------------- TIME CAPSULE ---------------- */
// A capsule message stays sealed for the receiver until unlock_at.
function msg_sealed($m, $meId) { return !empty($m['unlock_at']) && strtotime($m['unlock_at']) > time() && (int)$m['sender_id'] !== (int)$meId; }
function msg_preview($m, $meId)
{
    if (($m['kind'] ?? '') === 'duel') return '⚔️ This or That duel';
    if (($m['kind'] ?? '') === 'date') return '☀️ Golden Hour call';
    if (!empty($m['unlock_at']) && strtotime($m['unlock_at']) > time()) return '⏳ Time capsule';
    return (string)$m['body'];
}
// Opens capsules whose time has come and tells the receivers (runs on normal traffic, no cron needed).
function capsule_tick()
{
    foreach (rows("SELECT id, sender_id, receiver_id FROM messages WHERE capsule_notified=0 AND unlock_at IS NOT NULL AND unlock_at <= NOW() LIMIT 30") as $m) {
        if (q("UPDATE messages SET capsule_notified=1 WHERE id=? AND capsule_notified=0", [$m['id']])->rowCount() === 1) notify($m['receiver_id'], 'capsule', $m['sender_id']);
    }
}


function dist_km($a, $b)
{
    if ($a['lat'] === null || $a['lng'] === null || $b['lat'] === null || $b['lng'] === null || empty($b['show_distance'])) return null;
    $r = 6371; $la1 = deg2rad((float)$a['lat']); $la2 = deg2rad((float)$b['lat']);
    $dla = $la2 - $la1; $dlo = deg2rad((float)$b['lng'] - (float)$a['lng']);
    $h = sin($dla / 2) ** 2 + cos($la1) * cos($la2) * sin($dlo / 2) ** 2;
    $km = 2 * $r * asin(min(1, sqrt($h)));
    return $km < 1 ? 1 : (int)round($km);
}

/* SQL fragments for listing other members */
function excl_sql($meId)
{
    $meId = (int)$meId;
    return " AND u.status='active' AND u.id<>$meId AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$meId) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$meId) ";
}
function incog_sql($meId)
{
    $meId = (int)$meId;
    return " AND (u.incognito=0 OR u.premium_until IS NULL OR u.premium_until<NOW() OR u.id IN (SELECT from_id FROM likes WHERE to_id=$meId AND type<>'pass')) ";
}
function gender_sql($me)
{
    $s = $me['looking_for'] === 'everyone' ? '' : " AND u.gender=" . db()->quote($me['looking_for']);
    return $s . " AND (u.looking_for='everyone' OR u.looking_for=" . db()->quote($me['gender']) . ") ";
}

function opts($k)
{
    static $o = [
        'gender' => ['male' => 'Man', 'female' => 'Woman', 'other' => 'Non-binary'],
        'looking_for' => ['female' => 'Women', 'male' => 'Men', 'everyone' => 'Everyone'],
        'relationship_goal' => ['Long-term relationship', 'Marriage', 'Something casual', 'New friends', 'Still figuring it out'],
        'education' => ['High school', 'College / Diploma', "Bachelor's degree", "Master's degree", 'Doctorate', 'Trade school', 'Other'],
        'body_type' => ['Slim', 'Athletic', 'Average', 'Curvy', 'Muscular', 'A few extra pounds'],
        'marital_status' => ['Never married', 'Divorced', 'Separated', 'Widowed'],
        'children' => ['No children', 'Have children', 'Want children someday', "Don't want children", 'Open to children'],
        'religion' => ['Christian', 'Muslim', 'Hindu', 'Buddhist', 'Jewish', 'Spiritual', 'Agnostic', 'Atheist', 'Other', 'Prefer not to say'],
        'smoking' => ['Never', 'Socially', 'Regularly', 'Trying to quit'],
        'drinking' => ['Never', 'Socially', 'Regularly'],
        'report_reason' => ['Fake profile or scam', 'Asking for money', 'Inappropriate photos', 'Harassment or abusive messages', 'Appears to be under 18', 'Child safety concern (abuse or exploitation of a minor)', 'Spam or advertising', 'Other'],
    ];
    return $o[$k];
}
function is_assoc($a) { return array_keys($a) !== range(0, count($a) - 1); }
function pick($k, $v)
{
    $o = opts($k); $v = (string)$v;
    if (is_assoc($o)) return isset($o[$v]) ? $v : null;
    return in_array($v, $o, true) ? $v : null;
}
function options($key, $cur, $ph = null)
{
    $o = opts($key); $h = $ph !== null ? '<option value="">' . e($ph) . '</option>' : '';
    $assoc = is_assoc($o);
    foreach ($o as $k => $v) { $val = $assoc ? $k : $v; $h .= '<option value="' . e($val) . '"' . ((string)$cur === (string)$val ? ' selected' : '') . '>' . e($v) . '</option>'; }
    return $h;
}
function countries()
{
    static $c = null;
    if ($c === null) {
        $c = explode('|', <<<'TXT'
Afghanistan|Albania|Algeria|Andorra|Angola|Antigua and Barbuda|Argentina|Armenia|Australia|Austria|Azerbaijan|Bahamas|Bahrain|Bangladesh|Barbados|Belarus|Belgium|Belize|Benin|Bhutan|Bolivia|Bosnia and Herzegovina|Botswana|Brazil|Brunei|Bulgaria|Burkina Faso|Burundi|Cabo Verde|Cambodia|Cameroon|Canada|Central African Republic|Chad|Chile|China|Colombia|Comoros|Congo|Costa Rica|Cote d'Ivoire|Croatia|Cuba|Cyprus|Czechia|Democratic Republic of the Congo|Denmark|Djibouti|Dominica|Dominican Republic|Ecuador|Egypt|El Salvador|Equatorial Guinea|Eritrea|Estonia|Eswatini|Ethiopia|Fiji|Finland|France|Gabon|Gambia|Georgia|Germany|Ghana|Greece|Grenada|Guatemala|Guinea|Guinea-Bissau|Guyana|Haiti|Honduras|Hong Kong|Hungary|Iceland|India|Indonesia|Iran|Iraq|Ireland|Israel|Italy|Jamaica|Japan|Jordan|Kazakhstan|Kenya|Kiribati|Kosovo|Kuwait|Kyrgyzstan|Laos|Latvia|Lebanon|Lesotho|Liberia|Libya|Liechtenstein|Lithuania|Luxembourg|Madagascar|Malawi|Malaysia|Maldives|Mali|Malta|Marshall Islands|Mauritania|Mauritius|Mexico|Micronesia|Moldova|Monaco|Mongolia|Montenegro|Morocco|Mozambique|Myanmar|Namibia|Nauru|Nepal|Netherlands|New Zealand|Nicaragua|Niger|Nigeria|North Korea|North Macedonia|Norway|Oman|Pakistan|Palau|Palestine|Panama|Papua New Guinea|Paraguay|Peru|Philippines|Poland|Portugal|Puerto Rico|Qatar|Romania|Russia|Rwanda|Saint Kitts and Nevis|Saint Lucia|Saint Vincent and the Grenadines|Samoa|San Marino|Sao Tome and Principe|Saudi Arabia|Senegal|Serbia|Seychelles|Sierra Leone|Singapore|Slovakia|Slovenia|Solomon Islands|Somalia|South Africa|South Korea|South Sudan|Spain|Sri Lanka|Sudan|Suriname|Sweden|Switzerland|Syria|Taiwan|Tajikistan|Tanzania|Thailand|Timor-Leste|Togo|Tonga|Trinidad and Tobago|Tunisia|Turkey|Turkmenistan|Tuvalu|Uganda|Ukraine|United Arab Emirates|United Kingdom|United States|Uruguay|Uzbekistan|Vanuatu|Vatican City|Venezuela|Vietnam|Yemen|Zambia|Zimbabwe
TXT
        );
    }
    return $c;
}
function country_options($cur, $ph = 'Select country')
{
    $h = '<option value="">' . e($ph) . '</option>';
    foreach (countries() as $c) $h .= '<option' . ($cur === $c ? ' selected' : '') . '>' . e($c) . '</option>';
    return $h;
}
function tags($s, $max = 15)
{
    $out = [];
    foreach (explode(',', (string)$s) as $t) {
        $t = trim(preg_replace('/\s+/u', ' ', strip_tags($t)));
        if ($t !== '') $out[mb_strtolower($t)] = mb_substr($t, 0, 30);
    }
    return implode(', ', array_slice(array_values($out), 0, $max));
}
function split_tags($s) { return array_filter(array_map('trim', explode(',', (string)$s)), 'strlen'); }

/* On-device checks sent by the app (and the website's browser check) with each photo:
 *   face  = number of human faces found (-1 / missing = not checked)
 *   nsfw  = nudity score 0..1 from the on-device model (missing = not checked)
 * A photo must show a real person. Without a check it waits for a moderator. */
function apply_device_checks($m, $face, $nsfw)
{
    if ($face === 0) return ['status' => 'rejected', 'score' => $m['score'], 'note' => 'No human face found', 'code' => 'no_face'];
    if ($nsfw !== null && $nsfw >= 0.85) return ['status' => 'rejected', 'score' => $nsfw, 'note' => 'Nudity detected on the device', 'code' => 'nsfw'];
    if ($m['status'] === 'rejected') return $m;
    if ($face < 0) return $m['status'] === 'approved' ? ['status' => 'pending', 'score' => $m['score'], 'note' => 'No face check — a moderator will review this photo'] : $m;
    // face found: with no paid AI check, the free on-device check decides
    if (strtolower((string)MODERATION_PROVIDER) === 'none' && $nsfw !== null && $m['status'] === 'pending' && strpos((string)$m['note'], 'Awaiting human review') === 0) {
        return $nsfw < 0.5 ? ['status' => 'approved', 'score' => $nsfw, 'note' => 'On-device check passed: face found, no nudity'] : ['status' => 'pending', 'score' => $nsfw, 'note' => 'Borderline on-device score — needs human review'];
    }
    return $m;
}
function device_face() { $v = $_POST['face'] ?? null; return ($v === null || $v === '') ? -1 : max(0, (int)$v); }
function device_nsfw() { $v = $_POST['nsfw'] ?? null; return ($v === null || $v === '' || !is_numeric($v)) ? null : max(0.0, min(1.0, (float)$v)); }

function save_image($tmp, $prefix)
{
    if (!is_uploaded_file($tmp) || filesize($tmp) > MAX_UPLOAD_MB * 1048576) return null;
    $info = @getimagesize($tmp);
    if (!$info) return null;
    $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
    if (defined('IMAGETYPE_WEBP')) $map[IMAGETYPE_WEBP] = 'webp';
    if (!isset($map[$info[2]])) return null;
    ensure_upload_dir();
    $name = $prefix . '_' . bin2hex(random_bytes(12));
    if (function_exists('imagecreatetruecolor')) {
        $src = null;
        switch ($info[2]) {
            case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($tmp); break;
            case IMAGETYPE_PNG: $src = @imagecreatefrompng($tmp); break;
            case IMAGETYPE_GIF: $src = @imagecreatefromgif($tmp); break;
            default: if (function_exists('imagecreatefromwebp')) $src = @imagecreatefromwebp($tmp);
        }
        if ($src) {
            if ($info[2] == IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $ex = @exif_read_data($tmp);
                $o = $ex['Orientation'] ?? 1;
                if ($o == 3) $src = imagerotate($src, 180, 0); elseif ($o == 6) $src = imagerotate($src, -90, 0); elseif ($o == 8) $src = imagerotate($src, 90, 0);
            }
            $w = imagesx($src); $h = imagesy($src); $max = 1280;
            $s = min(1, $max / max($w, $h)); $nw = (int)round($w * $s); $nh = (int)round($h * $s);
            $dst = imagecreatetruecolor($nw, $nh);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $ok = imagejpeg($dst, UPLOAD_DIR . $name . '.jpg', 86);
            imagedestroy($src); imagedestroy($dst);
            return $ok ? $name . '.jpg' : null;
        }
    }
    $file = $name . '.' . $map[$info[2]];
    return move_uploaded_file($tmp, UPLOAD_DIR . $file) ? $file : null;
}
function unlink_upload($f) { if ($f && strpos($f, '/') === false && strpos($f, '..') === false) { @unlink(UPLOAD_DIR . $f); foreach (['b_', 't_'] as $pre) { $b = $pre . preg_replace('/\.\w+$/', '', $f) . '.jpg'; if (is_file(UPLOAD_DIR . $b)) @unlink(UPLOAD_DIR . $b); } } }

function moderate_image($path)
{
    $prov = strtolower((string)MODERATION_PROVIDER);
    try {
        if ($prov === 'sightengine' && SIGHTENGINE_USER && SIGHTENGINE_SECRET) {
            $ch = curl_init('https://api.sightengine.com/1.0/check.json');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_POSTFIELDS => [
                'media' => new CURLFile($path, 'image/jpeg', 'photo.jpg'), 'models' => 'nudity-2.1,gore-2.0', 'api_user' => SIGHTENGINE_USER, 'api_secret' => SIGHTENGINE_SECRET]]);
            $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
            if (!is_array($r) || ($r['status'] ?? '') !== 'success') throw new Exception('Sightengine: ' . json_encode($r['error'] ?? $r));
            $n = $r['nudity'] ?? [];
            $explicit = max((float)($n['sexual_activity'] ?? 0), (float)($n['sexual_display'] ?? 0), (float)($n['erotica'] ?? 0), (float)($n['sextoys'] ?? 0));
            $very = (float)($n['very_suggestive'] ?? 0);
            $gore = (float)($r['gore']['prob'] ?? 0);
            $score = max($explicit, $very, $gore);
            if ($explicit >= 0.5 || $very >= 0.85 || $gore >= 0.6) return ['status' => 'rejected', 'score' => $score, 'note' => 'Nudity, sexual or graphic content detected'];
            if ($explicit >= 0.15 || $very >= 0.5 || $gore >= 0.3) return ['status' => 'pending', 'score' => $score, 'note' => 'Borderline — needs human review'];
            return ['status' => 'approved', 'score' => $score, 'note' => 'AI check passed'];
        }
        if ($prov === 'openai' && OPENAI_API_KEY) {
            $data = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($path));
            $ch = curl_init('https://api.openai.com/v1/moderations');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . OPENAI_API_KEY],
                CURLOPT_POSTFIELDS => json_encode(['model' => 'omni-moderation-latest', 'input' => [['type' => 'image_url', 'image_url' => ['url' => $data]]]])]);
            $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
            $res = $r['results'][0] ?? null;
            if (!$res) throw new Exception('OpenAI: ' . json_encode($r['error'] ?? $r));
            $s = (float)($res['category_scores']['sexual'] ?? 0); $vg = (float)($res['category_scores']['violence/graphic'] ?? 0);
            $score = max($s, $vg);
            if ($s >= 0.5 || $vg >= 0.7 || !empty($res['categories']['sexual'])) return ['status' => 'rejected', 'score' => $score, 'note' => 'Nudity, sexual or graphic content detected'];
            if ($s >= 0.15 || $vg >= 0.35) return ['status' => 'pending', 'score' => $score, 'note' => 'Borderline — needs human review'];
            return ['status' => 'approved', 'score' => $score, 'note' => 'AI check passed'];
        }
    } catch (Throwable $e) {
        error_log('ZAVENTRA moderation: ' . $e->getMessage());
        return ['status' => 'pending', 'score' => null, 'note' => 'AI check unavailable — sent for human review'];
    }
    return MODERATION_STRICT ? ['status' => 'pending', 'score' => null, 'note' => 'Awaiting human review'] : ['status' => 'approved', 'score' => null, 'note' => 'No AI check configured'];
}

function scan_message($body)
{
    $b = mb_strtolower($body);
    if (preg_match('/\b(send (me )?nudes?|nude pics?|dick pics?|sexting|sex chat|blow ?job|porn|pussy|horny)\b/u', $b)) return 'blocked';
    if (preg_match('/\b(western union|money ?gram|gift ?cards?|itunes card|steam card|bitcoin|btc|usdt|crypto|binance|forex|investment|invest with me)\b/u', $b)
        || preg_match('/\b(send|transfer|wire|lend|loan|borrow|need)\b.{0,40}\b(money|cash|dollars?|usd|euros?|pounds?|tsh|ksh|naira|cedis|rand|m-?pesa|airtime|fees?)\b/u', $b)
        || preg_match('/\b(bank account|account number|card number|cvv|pin code)\b/u', $b)) return 'money';
    if (preg_match('/\b(whats ?app|telegram|snap ?chat|wechat|signal app|kik|viber|instagram|insta)\b/u', $b)
        || preg_match('/(\+?\d[\d\s\-().]{7,}\d)/', $b) || preg_match('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/', $b) || preg_match('/https?:\/\//', $b)) return 'offplatform';
    return null;
}

function revealed($a, $b)
{
    static $c = [];
    $k = min($a, $b) . '-' . max($a, $b);
    if (!isset($c[$k])) $c[$k] = (int)val("SELECT COUNT(*) FROM messages WHERE sender_id=? AND receiver_id=?", [$a, $b]) >= 3 && (int)val("SELECT COUNT(*) FROM messages WHERE sender_id=? AND receiver_id=?", [$b, $a]) >= 3;
    return $c[$k];
}

function blurred_file($f)
{
    if (!$f || strpos($f, '/') !== false) return null;
    $b = 'b_' . preg_replace('/\.\w+$/', '', $f) . '.jpg';
    if (is_file(UPLOAD_DIR . $b)) return $b;
    if (!function_exists('imagecreatefromstring') || !is_file(UPLOAD_DIR . $f)) return null;
    $src = @imagecreatefromstring(file_get_contents(UPLOAD_DIR . $f));
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src);
    $tw = 18; $th = max(1, (int)round($h * $tw / $w));
    $tiny = imagecreatetruecolor($tw, $th); imagecopyresampled($tiny, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
    $ow = 480; $oh = (int)round($h * $ow / $w);
    $big = imagecreatetruecolor($ow, $oh); imagecopyresampled($big, $tiny, 0, 0, 0, 0, $ow, $oh, $tw, $th);
    for ($i = 0; $i < 6; $i++) imagefilter($big, IMG_FILTER_GAUSSIAN_BLUR);
    imagejpeg($big, UPLOAD_DIR . $b, 70);
    imagedestroy($src); imagedestroy($tiny); imagedestroy($big);
    return $b;
}

function refresh_primary($uid)
{
    $cur = val("SELECT photo FROM users WHERE id=?", [$uid]);
    if ($cur && val("SELECT 1 FROM photos WHERE user_id=? AND filename=? AND status='approved'", [$uid, $cur])) return;
    $next = val("SELECT filename FROM photos WHERE user_id=? AND status='approved' ORDER BY id ASC LIMIT 1", [$uid]);
    q("UPDATE users SET photo=? WHERE id=?", [$next ?: null, $uid]);
}

/* ---------------- CHILD SAFETY (CSAE) ESCALATION ----------------
 * Child-safety reports are urgent: the reported member's photos are hidden at once,
 * every admin is alerted and the designated child-safety contact is emailed. */
function child_safety_escalate($reportedId, $reporterId, $reason, $details)
{
    $csae = $reason === CHILD_SAFETY_REASON;
    if ($csae) {
        q("UPDATE photos SET status='pending', mod_note='Hidden pending child-safety review' WHERE user_id=? AND status='approved'", [$reportedId]);
        q("UPDATE users SET photo=NULL WHERE id=?", [$reportedId]);
    }
    $msg = ($csae ? 'URGENT child-safety report' : 'Possible under-18 member reported') . ' about member #' . (int)$reportedId . ' (reported by #' . (int)$reporterId . ')';
    foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'system', $reportedId, $msg);
    $to = SAFETY_CONTACT_EMAIL !== '' ? SAFETY_CONTACT_EMAIL : setting('contact_email');
    if ($to) {
        send_mail($to, '[ZAVENTRA] ' . $msg, nl2br(htmlspecialchars($msg . "\n\nReason: " . $reason . "\nDetails: " . $details . "\n\nReview now in Admin → Reports. Confirmed child sexual abuse material must be removed and reported to NCMEC (report.cybertip.org) and the relevant national authorities.")));
    }
}

function photo_src($owner, $file)
{
    $me = me();
    if (!empty($owner['soul_first']) && $me && (int)$me['id'] !== (int)$owner['id'] && !revealed($me['id'], $owner['id'])) {
        $b = blurred_file($file);
        return $b ? UPLOAD_URL . rawurlencode($b) : avatar(['id' => $owner['id'], 'name' => $owner['name']]);
    }
    return UPLOAD_URL . rawurlencode($file);
}


function delete_user($id)
{
    $id = (int)$id;
    foreach (rows("SELECT filename FROM photos WHERE user_id=?", [$id]) as $p) unlink_upload($p['filename']);
    foreach (rows("SELECT filename FROM verifications WHERE user_id=?", [$id]) as $p) unlink_upload($p['filename']);
    q("DELETE FROM photos WHERE user_id=?", [$id]);
    q("DELETE FROM verifications WHERE user_id=?", [$id]);
    q("DELETE FROM likes WHERE from_id=? OR to_id=?", [$id, $id]);
    q("DELETE FROM matches WHERE user1=? OR user2=?", [$id, $id]);
    q("DELETE FROM call_dates WHERE from_id=? OR to_id=?", [$id, $id]); q("DELETE FROM goodbyes WHERE by_id=? OR to_id=?", [$id, $id]); q("DELETE FROM shield_log WHERE user_id=?", [$id]);
    q("DELETE FROM follows WHERE follower_id=? OR followed_id=?", [$id, $id]);
    q("DELETE FROM messages WHERE sender_id=? OR receiver_id=?", [$id, $id]);
    q("DELETE FROM notifications WHERE user_id=? OR from_id=?", [$id, $id]);
    q("DELETE FROM visits WHERE visitor_id=? OR visited_id=?", [$id, $id]);
    q("DELETE FROM favorites WHERE user_id=? OR fav_id=?", [$id, $id]);
    q("DELETE FROM blocks WHERE blocker_id=? OR blocked_id=?", [$id, $id]);
    evidence_forget_user($id);
    q("UPDATE reports SET reporter_id=0 WHERE reporter_id=? AND reported_id<>?", [$id, $id]); // reports about other members stay
    q("DELETE FROM reports WHERE reported_id=?", [$id]);
    q("DELETE FROM api_tokens WHERE user_id=?", [$id]);
    q("DELETE FROM spark_answers WHERE user_id=?", [$id]);
    q("DELETE FROM safe_dates WHERE user_id=?", [$id]);
    q("DELETE FROM users WHERE id=?", [$id]);
}

function likes_today($uid, $super = false)
{
    return (int)val("SELECT COUNT(*) FROM likes WHERE from_id=? AND created_at>=CURDATE() AND " . ($super ? "type='super'" : "type<>'pass'"), [$uid]);
}

/* ---------------- ROUTING STATE ---------------- */
// admin.php loads this file for its database, helpers and admin actions, then handles the request itself.
if (defined('ZV_LIB')) return;
// Unsubscribe link from emails (signed per member, works without logging in; Gmail/Outlook one-click uses POST).
if (isset($_GET['unsub'])) {
    $uid = mail_unsub_check((string)$_GET['unsub']);
    $done = false;
    if ($uid && $_SERVER['REQUEST_METHOD'] === 'POST') {
        q("UPDATE users SET email_notify=0 WHERE id=?", [$uid]);
        $done = true;
        if (($_POST['List-Unsubscribe'] ?? '') === 'One-Click') { header('Content-Type: text/plain'); echo 'Unsubscribed'; exit; }
    }
    $who = $uid ? row("SELECT email, email_notify FROM users WHERE id=?", [$uid]) : null;
    header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex');
    $title = !$who ? 'This link is not valid' : ($done || !(int)$who['email_notify'] ? 'You are unsubscribed' : 'Unsubscribe from emails?');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . e($title) . ' · ' . e(site()) . '</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f6f3fa;font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1c1330;padding:20px}'
        . '.c{background:#fff;border-radius:20px;max-width:420px;width:100%;padding:30px;text-align:center;box-shadow:0 10px 40px rgba(28,19,48,.08)}.m{width:56px;height:56px;border-radius:16px;margin:0 auto 14px;display:block}'
        . 'h1{font-size:21px;margin:0 0 8px}p{color:#6e6585;line-height:1.55;margin:8px 0}button,a.b{display:inline-block;margin-top:14px;border:0;border-radius:12px;padding:12px 20px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none}'
        . 'button{background:#e11d74;color:#fff}a.b{background:#f1eff5;color:#1c1330}</style></head><body><div class="c"><img class="m" src="index.php?icon=192" alt=""><h1>' . e($title) . '</h1>';
    if (!$who) echo '<p>The link may be incomplete. You can turn emails off in ' . e(site()) . ' → Settings → Email notifications.</p>';
    elseif ($done || !(int)$who['email_notify']) echo '<p><b>' . e($who['email']) . '</b> will no longer get emails from ' . e(site()) . '. Password-reset emails you ask for still arrive.</p><p>Changed your mind? Turn emails on again in Settings.</p>';
    else echo '<p><b>' . e($who['email']) . '</b> will stop getting emails about new messages, matches and news from ' . e(site()) . '.</p><form method="post"><button>Unsubscribe</button></form>';
    echo '<a class="b" href="./">Open ' . e(site()) . '</a></div></body></html>';
    exit;
}
if (isset($_GET['icon'])) { header('Content-Type: image/png'); header('Cache-Control: public, max-age=604800'); echo zv_icon_png((string)$_GET['icon']); exit; }
if (isset($_GET['sw'])) {
    header('Content-Type: application/javascript; charset=utf-8'); header('Cache-Control: no-cache');
    echo web_push_ready() ? web_push_sw() : "/* notifications are not set up */\nself.addEventListener('install', function () { self.skipWaiting(); });\n";
    exit;
}
$page = preg_replace('/[^a-z_]/', '', strtolower($_GET['page'] ?? ''));

if (($u0 = me()) && (empty($u0['last_active']) || strtotime($u0['last_active']) < time() - 60)) {
    q("UPDATE users SET last_active=NOW(), last_ip=? WHERE id=?", [ip(), $u0['id']]);
}

/* ---------------- AJAX ---------------- */
function json_out($d) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($d); exit; }
function msg_json($m, $meId)
{
    if (!empty($m['deleted'])) $html = '<i class="muted">🚫 This message was deleted</i>';
    elseif (msg_sealed($m, $meId)) $html = '<b>⏳ Time capsule</b><br>Sealed until ' . e(date('M j, Y H:i', strtotime($m['unlock_at']))) . '. No peeking!';
    elseif (($m['kind'] ?? '') === 'call') $html = '<span class="call-line">' . e($m['body']) . '</span>';
    elseif (($m['kind'] ?? '') === 'date' && ($d = row("SELECT * FROM call_dates WHERE id=?", [(int)$m['ref_id']]))) {
        // times are shown in the reader's own time by the page's script (data-ts)
        $j = date_json($d, $meId); $st = $j['status']; $btn = function ($op, $t, $c = '') use ($j) { return '<button type="button" class="btn btn-sm ' . $c . '" data-date-op="' . $op . '" data-id="' . $j['id'] . '">' . $t . '</button>'; };
        $txt = ['proposed' => $j['mine'] ? 'Waiting for an answer' : 'You are both awake then. Can you make it?', 'accepted' => "It's a date! We'll remind you both. 💚", 'declined' => 'Declined', 'cancelled' => 'Cancelled', 'passed' => 'This time has passed'][$st];
        $html = '<div class="duel-card date-card"><b>☀️ Golden Hour call</b><b class="date-at" data-ts="' . strtotime($j['at']) * 1000 . '"></b><span>' . ($j['type'] === 'video' ? '📹 Video call' : '📞 Voice call') . ' · ' . e($txt) . '</span><div class="date-btns">'
            . ($st === 'proposed' && !$j['mine'] ? $btn('accept', 'Accept', 'duel-btn') . $btn('decline', 'Decline', 'btn-ghost') : '')
            . (($st === 'proposed' && $j['mine']) || $st === 'accepted' ? $btn('cancel', 'Cancel', 'btn-ghost') : '') . '</div></div>';
    }
    elseif (($m['kind'] ?? '') === 'goodbye') $html = '<small>💚 Kind goodbye</small><br>' . e($m['body']);
    elseif (($m['kind'] ?? '') === 'duel') {
        $d = row("SELECT * FROM duels WHERE id=?", [(int)$m['ref_id']]);
        $on = $d ? (string)val("SELECT name FROM users WHERE id=?", [(int)$d['a_id'] === (int)$meId ? $d['b_id'] : $d['a_id']]) : '';
        list($st, $btn) = $d ? duel_state($d, $meId, $on) : ['Duel no longer available', ''];
        $html = '<div class="duel-card"><b>⚔️ This or That</b><span>' . $st . '</span>' . ($btn ? '<a class="btn btn-sm duel-btn" href="?page=duel&id=' . (int)$m['ref_id'] . '">' . $btn . '</a>' : '') . '</div>';
    }
    else $html = (!empty($m['unlock_at']) ? '<small>⏳ Time capsule' . (strtotime($m['unlock_at']) > time() ? ' · opens ' . e(date('M j', strtotime($m['unlock_at']))) : '') . '</small><br>' : '') . nl2br(e($m['body']));
    if (empty($m['deleted'])) {
        // replied-to message (quote) and emoji reactions from the app
        if (!empty($m['reply_to']) && ($q = row("SELECT sender_id, body, deleted FROM messages WHERE id=?", [(int)$m['reply_to']])))
            $html = '<div class="quote">' . ((int)$q['sender_id'] === (int)$meId ? 'You' : 'Them') . ': ' . ($q['deleted'] ? '<i>deleted</i>' : e(mb_substr((string)$q['body'], 0, 90))) . '</div>' . $html;
        $rx = trim(($m['react_s'] ?? '') . ' ' . ($m['react_r'] ?? ''));
        if ($rx !== '') $html .= '<span class="reacts">' . e($rx) . '</span>';
    }
    return ['id' => (int)$m['id'], 'mine' => (int)$m['sender_id'] === (int)$meId, 'html' => $html, 'ts' => strtotime($m['created_at']) * 1000, 'flag' => $m['flag'] ?? null];
}

if (isset($_GET['ajax'])) {
    $u = me();
    if (!$u) json_out(['ok' => false, 'error' => 'Please log in again.']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) json_out(['ok' => false, 'error' => 'Session expired. Refresh the page.']);
    $a = $_GET['ajax'];

    if ($a === 'api_token') json_out(['ok' => true, 'token' => web_api_token(true)]);

    // Notifications in this browser: save its push ID (sent by Firebase), forget it, or send a test.
    if ($a === 'push_token') {
        $t = trim((string)($_POST['token'] ?? ''));
        if ($t === '' || strlen($t) > 255 || !web_push_ready()) json_out(['ok' => false]);
        q("INSERT INTO push_tokens (user_id, token, platform, updated_at) VALUES (?,?,'web',NOW()) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), platform='web', updated_at=NOW()", [$u['id'], $t]);
        q("DELETE FROM push_tokens WHERE user_id=? AND id NOT IN (SELECT id FROM (SELECT id FROM push_tokens WHERE user_id=? ORDER BY updated_at DESC, id DESC LIMIT 5) x)", [$u['id'], $u['id']]);
        $_SESSION['zv_push_tok'] = $t;
        if (!empty($_POST['ask'])) q("UPDATE users SET push_enabled=1 WHERE id=?", [$u['id']]); // the member just chose to turn them on
        json_out(['ok' => true]);
    }
    if ($a === 'push_forget') {
        $t = (string)($_SESSION['zv_push_tok'] ?? ($_POST['token'] ?? ''));
        if ($t !== '') q("DELETE FROM push_tokens WHERE token=? AND user_id=?", [$t, $u['id']]);
        unset($_SESSION['zv_push_tok']);
        json_out(['ok' => true]);
    }
    if ($a === 'push_test_me') {
        if (time() - (int)($_SESSION['zv_push_test'] ?? 0) < 30) json_out(['ok' => false, 'error' => 'Wait a few seconds and try again.']);
        $_SESSION['zv_push_test'] = time();
        if (!(int)$u['push_enabled']) json_out(['ok' => false, 'error' => 'Notifications are turned off for your account. Use “Turn on” first.']);
        push_user($u['id'], site(), 'Notifications are working 🎉', ['type' => 'system']);
        json_out(['ok' => true, 'msg' => 'Sent! Close or hide this tab — it arrives in a few seconds.']);
    }

    if ($a === 'counts') {
        json_out(['ok' => true,
            'msgs' => (int)val("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0", [$u['id']]),
            'notifs' => (int)val("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0", [$u['id']])]);
    }

    if ($a === 'like') {
        $to = (int)($_POST['to'] ?? 0);
        $type = in_array($_POST['type'] ?? '', ['like', 'pass', 'super'], true) ? $_POST['type'] : 'like';
        $t = row("SELECT * FROM users WHERE id=? AND status='active'", [$to]);
        if (!$t || $to === (int)$u['id'] || blocked($u['id'], $to)) json_out(['ok' => false, 'error' => 'This member is no longer available.']);
        $prem = premium($u);
        $useCredit = false;
        if ($type === 'super') {
            $lim = (int)setting($prem ? 'premium_daily_supers' : 'free_daily_supers', $prem ? 5 : 1);
            if (likes_today($u['id'], true) >= $lim) {
                if ((int)$u['credit_supers'] > 0) $useCredit = true;
                else json_out(['ok' => false, 'limit' => true, 'error' => $prem ? 'You have used all your Super Likes for today. Get more in Extras.' : 'You have used your free Super Like for today. Get a 5-pack in Extras, or Premium for 5 every day.']);
            }
        }
        if ($type !== 'pass' && !$prem) {
            $lim = (int)setting('free_daily_likes', 25);
            if ($lim > 0 && likes_today($u['id']) >= $lim) json_out(['ok' => false, 'limit' => true, 'error' => "You've reached today's free like limit. Upgrade to Premium for unlimited likes."]);
        }
        q("INSERT INTO likes (from_id, to_id, type) VALUES (?,?,?) ON DUPLICATE KEY UPDATE type=VALUES(type), created_at=NOW()", [$u['id'], $to, $type]);
        if ($useCredit) q("UPDATE users SET credit_supers=GREATEST(0, credit_supers-1) WHERE id=?", [$u['id']]);
        $isMatch = false;
        if ($type !== 'pass') {
            $back = val("SELECT 1 FROM likes WHERE from_id=? AND to_id=? AND type<>'pass'", [$to, $u['id']]);
            if ($back) {
                $ins = q("INSERT IGNORE INTO matches (user1, user2) VALUES (?,?)", [min($u['id'], $to), max($u['id'], $to)]);
                $isMatch = true;
                if ($ins->rowCount() > 0) {
                    notify($to, 'match', $u['id']);
                    notify($u['id'], 'match', $to);
                    if ($t['email_notify'] && !online($t)) send_mail($t['email'], "You have a new match on " . site() . "!", '<p>Hi ' . e($t['name']) . ',</p><p><b>' . e($u['name']) . '</b> liked you back — it\'s a match! Say hello now.</p><p><a href="' . e(base_url()) . '?page=chat&id=' . (int)$u['id'] . '" style="background:#e11d74;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;display:inline-block">Send a message</a></p>', $t['id']);
                }
            } else {
                notify($to, $type === 'super' ? 'superlike' : 'like', $u['id']);
            }
        }
        $left = $prem ? -1 : max(0, (int)setting('free_daily_likes', 25) - likes_today($u['id']));
        json_out(['ok' => true, 'match' => $isMatch, 'left' => $left, 'user' => ['id' => $to, 'name' => $t['name'], 'photo' => avatar($t)], 'me' => avatar($u)]);
    }

    if ($a === 'follow') {
        $r = follow_set($u, (int)($_POST['id'] ?? 0), ($_POST['on'] ?? '1') !== '0');
        json_out($r ? ['ok' => true] + $r : ['ok' => false, 'error' => 'This member is no longer available.']);
    }

    if ($a === 'fav') {
        $id = (int)($_POST['id'] ?? 0);
        if (!$id || $id === (int)$u['id']) json_out(['ok' => false]);
        if (val("SELECT 1 FROM favorites WHERE user_id=? AND fav_id=?", [$u['id'], $id])) {
            q("DELETE FROM favorites WHERE user_id=? AND fav_id=?", [$u['id'], $id]);
            json_out(['ok' => true, 'fav' => false]);
        }
        q("INSERT IGNORE INTO favorites (user_id, fav_id) VALUES (?,?)", [$u['id'], $id]);
        json_out(['ok' => true, 'fav' => true]);
    }

    if ($a === 'send') {
        $to = (int)($_POST['to'] ?? 0);
        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '') json_out(['ok' => false, 'error' => 'Write a message first.']);
        if (mb_strlen($body) > 2000) $body = mb_substr($body, 0, 2000);
        $t = row("SELECT * FROM users WHERE id=? AND status='active'", [$to]);
        if ($t && goodbye_state($u['id'], $to) === 'them') json_out(['ok' => false, 'error' => $t['name'] . ' said a kind goodbye, so this chat has ended.']);
        if (!$t || !can_message($u, $to)) json_out(['ok' => false, 'error' => ($t && $t['msg_privacy'] === 'matches') ? $t['name'] . ' only accepts messages from matches.' : 'You cannot message this member.']);
        if (messages_left($u) === 0) { $fl = (int)setting('free_message_limit', 4); json_out(['ok' => false, 'limit' => true, 'error' => "You've used your $fl free message" . ($fl === 1 ? '' : 's') . ". Go Premium for unlimited chats and full matching."]); }
        $hasConv = val("SELECT 1 FROM messages WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?) LIMIT 1", [$u['id'], $to, $to, $u['id']]);
        $lim = (int)setting('free_daily_new_chats', 20);
        if (!$hasConv && !premium($u) && !matched($u['id'], $to) && $lim > 0 && new_chats_today($u['id']) >= $lim) json_out(['ok' => false, 'error' => "You've started $lim new chats today. Go Premium for unlimited new chats."]);
        $firstUnread = !val("SELECT 1 FROM messages WHERE sender_id=? AND receiver_id=? AND is_read=0", [$u['id'], $to]);
        $flag = scan_message($body);
        if ($flag === 'blocked') json_out(['ok' => false, 'error' => 'Keep it respectful — explicit messages are not allowed on ' . site() . '.']);
        if ($sh = shield_check($u, $body, 'chat', $to)) json_out(['ok' => false, 'shield' => $sh['reason'], 'error' => $sh['msg']]);
        $days = (int)($_POST['capsule_days'] ?? 0);
        $unlock = in_array($days, [1, 3, 7, 30, 365], true) ? date('Y-m-d H:i:s', time() + $days * 86400) : null;
        q("INSERT INTO messages (sender_id, receiver_id, body, flag, kind, unlock_at) VALUES (?,?,?,?,?,?)", [$u['id'], $to, $body, $flag, $unlock ? 'capsule' : null, $unlock]);
        $newId = (int)db()->lastInsertId(); // read before sync_bump inserts its own row
        sync_bump([$u['id'], $to], 'message');
        $m = row("SELECT * FROM messages WHERE id=?", [$newId]);
        push_user($to, $unlock ? '⏳ ' . $u['name'] . ' sent you a time capsule' : $u['name'], $unlock ? 'It opens in ' . $days . ' day' . ($days === 1 ? '' : 's') . '. No peeking!' : ($flag ? 'New message' : mb_substr($body, 0, 140)),
            ['type' => 'message', 'from' => (string)$u['id']]);
        if ($firstUnread && $t['email_notify'] && !online($t)) {
            send_mail($t['email'], $u['name'] . ' sent you a message on ' . site(), '<p>Hi ' . e($t['name']) . ',</p><p>You have a new message from <b>' . e($u['name']) . '</b>.</p><p><a href="' . e(base_url()) . '?page=chat&id=' . (int)$u['id'] . '" style="background:#e11d74;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;display:inline-block">Read message</a></p>', $t['id']);
        }
        goodbye_undo($u['id'], $to);
        json_out(['ok' => true, 'msg' => msg_json($m, $u['id'])]);
    }

    if ($a === 'duel_start') {
        $to = (int)($_POST['to'] ?? 0);
        $t = row("SELECT * FROM users WHERE id=? AND status='active'", [$to]);
        if (!$t || $to === (int)$u['id'] || !can_message($u, $to)) json_out(['ok' => false, 'error' => 'You cannot challenge this member.']);
        if (messages_left($u) === 0) { $fl = (int)setting('free_message_limit', 4); json_out(['ok' => false, 'limit' => true, 'error' => "You've used your $fl free messages. Go Premium for unlimited chats, duels and full matching."]); }
        $open = val("SELECT id FROM duels WHERE ((a_id=? AND b_id=?) OR (a_id=? AND b_id=?)) AND done_at IS NULL AND created_at > NOW() - INTERVAL 7 DAY ORDER BY id DESC LIMIT 1", [$u['id'], $to, $to, $u['id']]);
        if ($open) json_out(['ok' => false, 'error' => 'You already have a duel in progress with ' . $t['name'] . '. Finish it first!', 'duel' => (int)$open]);
        $idx = range(0, count(this_or_that()) - 1); shuffle($idx);
        q("INSERT INTO duels (a_id, b_id, qs) VALUES (?,?,?)", [$u['id'], $to, implode(',', array_slice($idx, 0, 5))]);
        $did = (int)db()->lastInsertId();
        q("INSERT INTO messages (sender_id, receiver_id, body, kind, ref_id) VALUES (?,?,?,?,?)", [$u['id'], $to, '⚔️ This or That — I challenged you to a duel!', 'duel', $did]);
        sync_bump([$u['id'], $to], 'message');
        notify($to, 'duel', $u['id']);
        json_out(['ok' => true, 'duel' => $did]);
    }

    if ($a === 'location') {
        $lat = (float)($_POST['lat'] ?? 0); $lng = (float)($_POST['lng'] ?? 0);
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0 && $lng == 0)) json_out(['ok' => false, 'error' => 'Location not available.']);
        q("UPDATE users SET lat=?, lng=? WHERE id=?", [round($lat, 4), round($lng, 4), $u['id']]);
        json_out(['ok' => true]);
    }

    if ($a === 'poll') {
        try { date_tick(); } catch (Throwable $e) {}
        $w = (int)($_POST['with'] ?? 0);
        $after = (int)($_POST['after'] ?? 0);
        if (q("UPDATE messages SET is_read=1 WHERE sender_id=? AND receiver_id=? AND is_read=0", [$w, $u['id']])->rowCount()) { sync_bump($w, 'read'); sync_bump($u['id'], 'counts'); }
        $ms = rows("SELECT * FROM messages WHERE id>? AND ((sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?)) ORDER BY id ASC LIMIT 200", [$after, $u['id'], $w, $w, $u['id']]);
        $other = row("SELECT last_active FROM users WHERE id=?", [$w]);
        json_out(['ok' => true,
            'msgs' => array_map(function ($m) use ($u) { return msg_json($m, $u['id']); }, $ms),
            'seen' => (int)val("SELECT COALESCE(MAX(id),0) FROM messages WHERE sender_id=? AND receiver_id=? AND is_read=1", [$u['id'], $w]),
            'edits' => array_map(function ($m) use ($u) { $x = msg_json($m, $u['id']); return ['id' => $x['id'], 'html' => $x['html']]; },
                rows("SELECT * FROM messages WHERE kind='date' AND id<=? AND created_at > NOW() - INTERVAL 15 DAY AND ((sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?)) ORDER BY id DESC LIMIT 10", [$after, $u['id'], $w, $w, $u['id']])),
            'status' => $other ? last_seen($other) : '']);
    }

    if ($a === 'date_slots' || $a === 'date_propose') {
        $o = row("SELECT * FROM users WHERE id=? AND status='active'", [(int)($_POST['to'] ?? 0)]);
        if (!$o || !can_message($u, $o['id'])) json_out(['ok' => false, 'error' => 'You cannot message this member.']);
        if (isset($_POST['tz']) && is_numeric($_POST['tz'])) { $tz = max(-720, min(840, (int)$_POST['tz'])); if ((string)$tz !== (string)$u['tz_offset']) q("UPDATE users SET tz_offset=? WHERE id=?", [$tz, $u['id']]); $u['tz_offset'] = $tz; }
        if ($a === 'date_slots') { list(, $tb) = date_tzs($u, $o); json_out(['ok' => true, 'their_tz' => $tb, 'slots' => array_map(function ($t) { return $t * 1000; }, date_slots($u, $o))]); }
        if (messages_left($u) === 0) json_out(['ok' => false, 'limit' => true, 'error' => "You've used your free messages. Go Premium for unlimited chats and full matching."]);
        $r = date_propose($u, $o, (int)(($_POST['at'] ?? 0) / 1000), (string)($_POST['type'] ?? 'voice'));
        json_out(isset($r['error']) ? ['ok' => false] + $r : ['ok' => true, 'msg' => msg_json(row("SELECT * FROM messages WHERE id=?", [$r['id']]), $u['id'])]);
    }
    if ($a === 'date_answer') {
        $op = (string)($_POST['op'] ?? ''); $err = in_array($op, ['accept', 'decline', 'cancel'], true) ? date_answer($u, (int)($_POST['id'] ?? 0), $op) : 'Unknown action.';
        json_out(['ok' => $err === '', 'error' => $err]);
    }
    if ($a === 'goodbye') {
        $r = goodbye_say($u, (int)($_POST['to'] ?? 0), (int)($_POST['text'] ?? -1));
        json_out(isset($r['error']) ? ['ok' => false] + $r : ['ok' => true]);
    }

    if ($a === 'geo') {
        $lat = (float)($_POST['lat'] ?? 0); $lng = (float)($_POST['lng'] ?? 0);
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0 && $lng == 0)) json_out(['ok' => false, 'error' => 'Invalid location.']);
        q("UPDATE users SET lat=?, lng=? WHERE id=?", [round($lat, 4), round($lng, 4), $u['id']]);
        json_out(['ok' => true]);
    }
    json_out(['ok' => false, 'error' => 'Unknown request']);
}

/* ---------------- FORM ACTIONS (POST) ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $a = (string)$_POST['action'];
    if (!csrf_ok()) { flash('Your session expired. Please try again.', 'error'); back(); }
    $guest = ['register', 'login', 'forgot', 'reset', 'google', 'google_finish'];
    $u = me();
    if (!in_array($a, $guest, true) && !$u) redirect('?page=login');
    if (strpos($a, 'admin_') === 0 && !is_admin()) redirect('?page=people');
    $fn = 'act_' . preg_replace('/[^a-z_]/', '', $a);
    if (function_exists($fn)) $fn($u);
    back();
}

function act_register($u)
{
    $_SESSION['old'] = $_POST; unset($_SESSION['old']['password'], $_SESSION['old']['csrf']);
    if (setting('allow_registration', '1') !== '1') { flash('New registrations are temporarily closed.', 'error'); redirect('?page=register'); }
    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    $gender = pick('gender', $_POST['gender'] ?? '');
    $lf = pick('looking_for', $_POST['looking_for'] ?? '');
    $dob = (string)($_POST['dob'] ?? '');
    $country = (string)($_POST['country'] ?? '');
    $city = trim(strip_tags((string)($_POST['city'] ?? '')));
    $err = [];
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) $err[] = 'Please enter your first name (2–60 characters).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'Please enter a valid email address.';
    if (strlen($pass) < 8) $err[] = 'Your password must be at least 8 characters.';
    if (!$gender || !$lf) $err[] = 'Please tell us your gender and who you would like to meet.';
    $d = DateTime::createFromFormat('Y-m-d', $dob);
    $ag = ($d && $d->format('Y-m-d') === $dob) ? age($dob) : null;
    if ($ag === null || $ag < 18 || $ag > 100) $err[] = 'You must be at least 18 years old to join.';
    if (!in_array($country, countries(), true)) $err[] = 'Please select your country.';
    if ($sh = shield_profile(['id' => 0], ['name' => $name, 'city' => $city])) $err[] = $sh['msg'];
    if (empty($_POST['agree'])) $err[] = 'Please confirm that you are 18+ and accept the Terms.';
    if (!$err && val("SELECT id FROM users WHERE email=?", [$email])) $err[] = 'An account with this email already exists. Try logging in.';
    if ($err) { foreach ($err as $m) flash($m, 'error'); redirect('?page=register'); }
    $role = ((int)val("SELECT COUNT(*) FROM users")) === 0 ? 'admin' : 'user';
    $min = max(18, $ag - 8); $max = min(99, $ag + 10);
    q("INSERT INTO users (email, password, name, gender, looking_for, dob, country, city, role, pref_age_min, pref_age_max, last_active, last_ip) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?)",
        [$email, password_hash($pass, PASSWORD_DEFAULT), strip_tags($name), $gender, $lf, $dob, $country, mb_substr($city, 0, 80), $role, $min, $max, ip()]);
    $id = (int)db()->lastInsertId();
    unset($_SESSION['old']);
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    flash('Welcome to ' . site() . ', ' . $name . '! Add a few great photos so people can find you.' . ($role === 'admin' ? ' You are the site Administrator.' : ''));
    redirect('?page=edit&welcome=1');
}

function act_login($u)
{
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    $_SESSION['old'] = ['email' => $email];
    $la = row("SELECT * FROM login_attempts WHERE ip=?", [ip()]);
    if ($la && $la['attempts'] >= 6 && strtotime($la['last_at']) > time() - 900) { flash('Too many failed attempts. Please wait 15 minutes and try again.', 'error'); redirect('?page=login'); }
    $usr = row("SELECT * FROM users WHERE email=?", [$email]);
    if ($usr && password_verify($pass, $usr['password'])) {
        lift_suspension($usr);
        if (in_array($usr['status'], ['banned', 'suspended'], true)) { flash(suspended_text($usr), 'error'); redirect('?page=login'); }
        q("DELETE FROM login_attempts WHERE ip=?", [ip()]);
        if (password_needs_rehash($usr['password'], PASSWORD_DEFAULT)) q("UPDATE users SET password=? WHERE id=?", [password_hash($pass, PASSWORD_DEFAULT), $usr['id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$usr['id'];
        unset($_SESSION['old']);
        q("UPDATE users SET last_active=NOW(), last_ip=? WHERE id=?", [ip(), $usr['id']]);
        redirect('?page=people');
    }
    q("INSERT INTO login_attempts (ip, attempts, last_at) VALUES (?, 1, NOW()) ON DUPLICATE KEY UPDATE attempts=IF(last_at < NOW() - INTERVAL 15 MINUTE, 1, attempts+1), last_at=NOW()", [ip()]);
    flash('Incorrect email or password.', 'error');
    redirect('?page=login');
}


function act_google($u)
{
    if (GOOGLE_WEB_CLIENT_ID === '') { flash('Google sign-in is not set up yet.', 'error'); redirect('?page=login'); }
    $g = google_verify((string)($_POST['credential'] ?? ''));
    if (!$g) { flash('Google sign-in could not be verified. Please try again.', 'error'); redirect('?page=login'); }
    $email = strtolower(trim($g['email'])); $sub = (string)$g['sub'];
    $usr = row("SELECT * FROM users WHERE google_sub=?", [$sub]) ?: row("SELECT * FROM users WHERE email=?", [$email]);
    if ($usr) {
        lift_suspension($usr);
        if (in_array($usr['status'], ['banned', 'suspended'], true)) { flash(suspended_text($usr), 'error'); redirect('?page=login'); }
        if (empty($usr['google_sub'])) q("UPDATE users SET google_sub=? WHERE id=?", [$sub, $usr['id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$usr['id'];
        q("UPDATE users SET last_active=NOW(), last_ip=? WHERE id=?", [ip(), $usr['id']]);
        redirect('?page=people');
    }
    if (setting('allow_registration', '1') !== '1') { flash('New registrations are temporarily closed.', 'error'); redirect('?page=login'); }
    $_SESSION['gpending'] = ['sub' => $sub, 'email' => $email, 'name' => (string)($g['given_name'] ?? ($g['name'] ?? '')), 'exp' => time() + 1800];
    redirect('?page=google_finish');
}

function act_google_finish($u)
{
    $gp = $_SESSION['gpending'] ?? null;
    if (!$gp || $gp['exp'] < time()) { unset($_SESSION['gpending']); flash('Please continue with Google again.', 'error'); redirect('?page=login'); }
    $_SESSION['old'] = $_POST; unset($_SESSION['old']['csrf']);
    $name = trim(strip_tags((string)($_POST['name'] ?? '')));
    $gender = pick('gender', $_POST['gender'] ?? ''); $lf = pick('looking_for', $_POST['looking_for'] ?? '');
    $dob = (string)($_POST['dob'] ?? ''); $country = (string)($_POST['country'] ?? ''); $city = trim(strip_tags((string)($_POST['city'] ?? '')));
    $err = [];
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) $err[] = 'Please enter your first name (2–60 characters).';
    if (!$gender || !$lf) $err[] = 'Please tell us your gender and who you would like to meet.';
    $d = DateTime::createFromFormat('Y-m-d', $dob); $ag = ($d && $d->format('Y-m-d') === $dob) ? age($dob) : null;
    if ($ag === null || $ag < 18 || $ag > 100) $err[] = 'You must be at least 18 years old to join.';
    if (!in_array($country, countries(), true)) $err[] = 'Please select your country.';
    if ($sh = shield_profile(['id' => 0], ['name' => $name, 'city' => $city])) $err[] = $sh['msg'];
    if (empty($_POST['agree'])) $err[] = 'Please confirm that you are 18+ and accept the Terms.';
    if (!$err && val("SELECT id FROM users WHERE email=? OR google_sub=?", [$gp['email'], $gp['sub']])) $err[] = 'This Google account already has a profile. Please continue with Google again.';
    if ($err) { foreach ($err as $m) flash($m, 'error'); redirect('?page=google_finish'); }
    $role = ((int)val("SELECT COUNT(*) FROM users")) === 0 ? 'admin' : 'user';
    q("INSERT INTO users (email, password, name, gender, looking_for, dob, country, city, role, pref_age_min, pref_age_max, last_active, last_ip, google_sub) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)",
        [$gp['email'], password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $name, $gender, $lf, $dob, $country, mb_substr($city, 0, 80), $role, max(18, $ag - 8), min(99, $ag + 10), ip(), $gp['sub']]);
    $id = (int)db()->lastInsertId();
    unset($_SESSION['gpending'], $_SESSION['old']);
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    flash('Welcome to ' . site() . ', ' . $name . '! Add a few great photos so people can find you.');
    redirect('?page=edit&welcome=1');
}

function act_duel_answer($u)
{
    $d = row("SELECT * FROM duels WHERE id=? AND (a_id=? OR b_id=?)", [(int)($_POST['id'] ?? 0), $u['id'], $u['id']]);
    if (!$d) { flash('Duel not found.', 'error'); redirect('?page=messages'); }
    $n = count(explode(',', $d['qs'])); $ans = '';
    for ($i = 0; $i < $n; $i++) $ans .= (($_POST['q' . $i] ?? '') === 'B') ? 'B' : ((($_POST['q' . $i] ?? '') === 'A') ? 'A' : '?');
    if (strpos($ans, '?') !== false) { flash('Pick one side for every question.', 'error'); redirect('?page=duel&id=' . (int)$d['id']); }
    $col = (int)$d['a_id'] === (int)$u['id'] ? 'a_ans' : 'b_ans';
    if ($d[$col] === null) {
        q("UPDATE duels SET $col=? WHERE id=?", [$ans, $d['id']]);
        $d = row("SELECT * FROM duels WHERE id=?", [$d['id']]);
        if ($d['a_ans'] !== null && $d['b_ans'] !== null && !$d['done_at']) {
            q("UPDATE duels SET done_at=NOW() WHERE id=?", [$d['id']]);
            notify((int)$d['a_id'] === (int)$u['id'] ? $d['b_id'] : $d['a_id'], 'duel_done', $u['id']);
        }
    }
    redirect('?page=duel&id=' . (int)$d['id']);
}

function act_forgot($u)
{
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $usr = row("SELECT * FROM users WHERE email=? AND status='active'", [$email]);
    if ($usr) {
        $tok = bin2hex(random_bytes(32));
        q("UPDATE users SET reset_token=?, reset_expires=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id=?", [hash('sha256', $tok), $usr['id']]);
        $link = base_url() . '?page=reset&token=' . $tok;
        send_mail($usr['email'], 'Reset your ' . site() . ' password', '<p>Hi ' . e($usr['name']) . ',</p><p>We received a request to reset your password. This link is valid for 1 hour:</p><p><a href="' . e($link) . '" style="background:#e11d74;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;display:inline-block">Choose a new password</a></p><p>If you did not request this, you can ignore this email.</p>');
    }
    flash('If that email is registered, a reset link is on its way. Check your inbox and spam folder.', 'info');
    redirect('?page=login');
}

function act_reset($u)
{
    $tok = (string)($_POST['token'] ?? '');
    $pass = (string)($_POST['password'] ?? '');
    $usr = $tok ? row("SELECT * FROM users WHERE reset_token=? AND reset_expires>NOW()", [hash('sha256', $tok)]) : null;
    if (!$usr) { flash('This reset link is invalid or has expired.', 'error'); redirect('?page=forgot'); }
    if (strlen($pass) < 8 || $pass !== ($_POST['password2'] ?? '')) { flash('Passwords must match and be at least 8 characters.', 'error'); redirect('?page=reset&token=' . urlencode($tok)); }
    q("UPDATE users SET password=?, reset_token=NULL, reset_expires=NULL WHERE id=?", [password_hash($pass, PASSWORD_DEFAULT), $usr['id']]);
    flash('Password updated. You can now log in.');
    redirect('?page=login');
}

function act_save_profile($u)
{
    $f = [];
    $name = trim(strip_tags((string)($_POST['name'] ?? '')));
    if (mb_strlen($name) >= 2 && mb_strlen($name) <= 60) $f['name'] = $name; else flash('Name must be 2–60 characters.', 'error');
    $f['headline'] = mb_substr(trim(strip_tags((string)($_POST['headline'] ?? ''))), 0, 120);
    $f['bio'] = mb_substr(trim(strip_tags((string)($_POST['bio'] ?? ''))), 0, 2000);
    if ($g = pick('gender', $_POST['gender'] ?? '')) $f['gender'] = $g;
    if ($l = pick('looking_for', $_POST['looking_for'] ?? '')) $f['looking_for'] = $l;
    $dob = (string)($_POST['dob'] ?? '');
    $d = DateTime::createFromFormat('Y-m-d', $dob);
    if ($d && $d->format('Y-m-d') === $dob && ($ag = age($dob)) >= 18 && $ag <= 100) $f['dob'] = $dob; elseif ($dob !== (string)$u['dob']) flash('You must be 18 or older — date of birth not changed.', 'error');
    $c = (string)($_POST['country'] ?? '');
    if (in_array($c, countries(), true)) $f['country'] = $c;
    $f['city'] = mb_substr(trim(strip_tags((string)($_POST['city'] ?? ''))), 0, 80);
    $f['occupation'] = mb_substr(trim(strip_tags((string)($_POST['occupation'] ?? ''))), 0, 100);
    foreach (['education', 'body_type', 'relationship_goal', 'marital_status', 'children', 'religion', 'smoking', 'drinking'] as $k) $f[$k] = pick($k, $_POST[$k] ?? '');
    $h = (int)($_POST['height_cm'] ?? 0);
    $f['height_cm'] = ($h >= 120 && $h <= 230) ? $h : null;
    $f['languages'] = tags($_POST['languages'] ?? '', 8);
    $f['interests'] = tags($_POST['interests'] ?? '', 15);
    $mn = max(18, min(99, (int)($_POST['pref_age_min'] ?? 18)));
    $mx = max(18, min(99, (int)($_POST['pref_age_max'] ?? 60)));
    if ($mn > $mx) { $t = $mn; $mn = $mx; $mx = $t; }
    $f['pref_age_min'] = $mn; $f['pref_age_max'] = $mx;
    $pc = (string)($_POST['pref_country'] ?? '');
    $f['pref_country'] = in_array($pc, countries(), true) ? $pc : null;
    foreach (['name', 'headline', 'bio', 'city', 'occupation', 'interests', 'languages'] as $k) // keep the rest of the form, refuse only the field with contact details
        if (isset($f[$k]) && ($sh = shield_profile($u, [$k => $f[$k]]))) { unset($f[$k]); flash($sh['msg'] . ' (' . ucfirst($k) . ' was not changed.)', 'error'); }
    if ($sh = shield_profile($u, $f)) { unset($f['name'], $f['headline'], $f['bio'], $f['city'], $f['occupation'], $f['interests'], $f['languages']); flash($sh['msg'], 'error'); }
    $sets = []; $vals = [];
    foreach ($f as $k => $v) { $sets[] = "`$k`=?"; $vals[] = ($v === '' ? null : $v); }
    $vals[] = $u['id'];
    q("UPDATE users SET " . implode(', ', $sets) . " WHERE id=?", $vals);
    flash('Your profile has been saved.');
    redirect('?page=edit');
}

function act_upload_photos($u)
{
    $count = (int)val("SELECT COUNT(*) FROM photos WHERE user_id=?", [$u['id']]);
    $files = $_FILES['photos'] ?? null;
    if (!$files || !is_array($files['name'])) { flash('Choose at least one photo.', 'error'); redirect('?page=edit#photos'); }
    $added = 0; $failed = 0; $pending = 0; $rejected = 0; $noface = 0;
    // faces per file from the browser's free face check ("1,0,2"); missing = not checked -> moderator review
    $faces = array_map(function ($v) { return $v === '' || !is_numeric($v) ? -1 : max(-1, (int)$v); }, explode(',', (string)($_POST['faces'] ?? '')));
    foreach ($files['name'] as $i => $n) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($count >= MAX_PHOTOS) { flash('You can have up to ' . MAX_PHOTOS . ' photos.', 'info'); break; }
        if ($files['error'][$i] !== UPLOAD_ERR_OK) { $failed++; continue; }
        $fn = save_image($files['tmp_name'][$i], 'p' . $u['id']);
        if (!$fn) { $failed++; continue; }
        $m = apply_device_checks(moderate_image(UPLOAD_DIR . $fn), $faces[$i] ?? -1, null);
        if (known_bad_image(UPLOAD_DIR . $fn)) $m = ['status' => 'rejected', 'score' => 1.0, 'note' => 'Matches a known nudity example'];
        if (($m['code'] ?? '') === 'no_face') { unlink_upload($fn); $noface++; continue; }
        if ((int)$u['mod_strikes'] >= 3 && $m['status'] === 'approved') { $m['status'] = 'pending'; $m['note'] = 'Account under review'; }
        if ($m['status'] === 'rejected') { unlink_upload($fn); q("UPDATE users SET mod_strikes=mod_strikes+1 WHERE id=?", [$u['id']]); $rejected++; continue; }
        q("INSERT INTO photos (user_id, filename, status, mod_score, mod_note) VALUES (?,?,?,?,?)", [$u['id'], $fn, $m['status'], $m['score'], $m['note']]);
        if ($m['status'] === 'approved') { refresh_primary($u['id']); $added++; } else $pending++;
        $count++;
    }
    if ($added) flash($added . ' photo' . ($added > 1 ? 's' : '') . ' uploaded.');
    if ($pending) flash($pending . ' photo' . ($pending > 1 ? 's are' : ' is') . ' being reviewed and will appear once approved.', 'info');
    if ($rejected) flash($rejected . ' photo' . ($rejected > 1 ? 's were' : ' was') . ' not accepted. Nudity, sexual or graphic content is not allowed on ' . site() . '.', 'error');
    if ($noface) flash($noface . ' photo' . ($noface > 1 ? 's were' : ' was') . ' not added: profile photos must clearly show your face.', 'error');
    if ($failed) flash($failed . ' file(s) could not be uploaded. Use JPG, PNG or WEBP images under ' . MAX_UPLOAD_MB . ' MB.', 'error');
    redirect('?page=edit#photos');
}

function act_set_primary($u)
{
    $p = row("SELECT * FROM photos WHERE id=? AND user_id=? AND status='approved'", [(int)($_POST['photo_id'] ?? 0), $u['id']]);
    if ($p) { q("UPDATE users SET photo=? WHERE id=?", [$p['filename'], $u['id']]); flash('Main photo updated.'); }
    redirect('?page=edit#photos');
}

function remove_photo($p)
{
    unlink_upload($p['filename']);
    q("DELETE FROM photos WHERE id=?", [$p['id']]);
    refresh_primary($p['user_id']);
}
function act_delete_photo($u)
{
    $p = row("SELECT * FROM photos WHERE id=? AND user_id=?", [(int)($_POST['photo_id'] ?? 0), $u['id']]);
    if ($p) { remove_photo($p); flash('Photo deleted.'); }
    redirect('?page=edit#photos');
}

function act_request_verification($u)
{
    if ($u['is_verified']) redirect('?page=edit');
    if (!verify_allowed($u)) { flash('Get the Verified badge (' . verify_price_text() . ', one-time — free with Premium), then send your selfie.', 'info'); redirect('?page=premium#extras'); }
    if (empty($_FILES['selfie']['tmp_name']) || $_FILES['selfie']['error'] !== UPLOAD_ERR_OK) { flash('Please take or choose a selfie.', 'error'); redirect('?page=edit#verify'); }
    $fn = save_image($_FILES['selfie']['tmp_name'], 'v' . $u['id']);
    if (!$fn) { flash('That image could not be used. Try a clear JPG or PNG selfie.', 'error'); redirect('?page=edit#verify'); }
    foreach (rows("SELECT * FROM verifications WHERE user_id=? AND status='pending'", [$u['id']]) as $old) { unlink_upload($old['filename']); q("DELETE FROM verifications WHERE id=?", [$old['id']]); }
    q("INSERT INTO verifications (user_id, filename) VALUES (?,?)", [$u['id'], $fn]);
    flash('Thanks! Your verification selfie was sent for review.');
    redirect('?page=edit#verify');
}

function act_block($u)
{
    $id = (int)($_POST['id'] ?? 0);
    if ($id && $id !== (int)$u['id']) {
        q("INSERT IGNORE INTO blocks (blocker_id, blocked_id) VALUES (?,?)", [$u['id'], $id]);
        q("DELETE FROM matches WHERE user1=? AND user2=?", [min($u['id'], $id), max($u['id'], $id)]);
        q("DELETE FROM favorites WHERE (user_id=? AND fav_id=?) OR (user_id=? AND fav_id=?)", [$u['id'], $id, $id, $u['id']]);
        q("DELETE FROM follows WHERE (follower_id=? AND followed_id=?) OR (follower_id=? AND followed_id=?)", [$u['id'], $id, $id, $u['id']]);
        sync_bump([$u['id'], $id], 'matches');
        flash('Member blocked. They can no longer see your profile or contact you.');
    }
    redirect('?page=discover');
}
function act_unblock($u) { q("DELETE FROM blocks WHERE blocker_id=? AND blocked_id=?", [$u['id'], (int)($_POST['id'] ?? 0)]); flash('Member unblocked.'); redirect('?page=settings#blocked'); }

function act_report($u)
{
    $id = (int)($_POST['id'] ?? 0);
    $reason = pick('report_reason', $_POST['reason'] ?? '');
    if (!$id || !$reason || $id === (int)$u['id']) { flash('Please choose a reason for your report.', 'error'); back(); }
    q("INSERT INTO reports (reporter_id, reported_id, reason, details) VALUES (?,?,?,?)", [$u['id'], $id, $reason, mb_substr(trim(strip_tags((string)($_POST['details'] ?? ''))), 0, 2000)]);
    if ($reason === CHILD_SAFETY_REASON || $reason === 'Appears to be under 18') child_safety_escalate($id, $u['id'], $reason, mb_substr(trim(strip_tags((string)($_POST['details'] ?? ''))), 0, 2000));
    if (!empty($_POST['also_block'])) act_block($u);
    flash('Thank you. Our safety team will review this report.');
    back();
}

function act_unmatch($u)
{
    $id = (int)($_POST['id'] ?? 0);
    q("DELETE FROM matches WHERE user1=? AND user2=?", [min($u['id'], $id), max($u['id'], $id)]);
    q("UPDATE likes SET type='pass' WHERE from_id=? AND to_id=?", [$u['id'], $id]);
    flash('You have unmatched.');
    redirect('?page=matches');
}

function act_change_password($u)
{
    if (!password_verify((string)($_POST['current'] ?? ''), $u['password'])) { flash('Your current password is incorrect.', 'error'); redirect('?page=settings'); }
    $n = (string)($_POST['new'] ?? '');
    if (strlen($n) < 8 || $n !== ($_POST['new2'] ?? '')) { flash('New passwords must match and be at least 8 characters.', 'error'); redirect('?page=settings'); }
    q("UPDATE users SET password=? WHERE id=?", [password_hash($n, PASSWORD_DEFAULT), $u['id']]);
    session_regenerate_id(true);
    flash('Password changed.');
    redirect('?page=settings');
}

function act_change_email($u)
{
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!password_verify((string)($_POST['password'] ?? ''), $u['password'])) { flash('Password is incorrect.', 'error'); redirect('?page=settings'); }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Enter a valid email.', 'error'); redirect('?page=settings'); }
    if (val("SELECT id FROM users WHERE email=? AND id<>?", [$email, $u['id']])) { flash('That email is already in use.', 'error'); redirect('?page=settings'); }
    q("UPDATE users SET email=? WHERE id=?", [$email, $u['id']]);
    flash('Email updated.');
    redirect('?page=settings');
}

function act_save_privacy($u)
{
    $inc = (!empty($_POST['incognito']) && premium($u)) ? 1 : 0;
    if (!empty($_POST['incognito']) && !premium($u)) flash('Incognito mode is a Premium feature.', 'info');
    q("UPDATE users SET hide_age=?, show_distance=?, email_notify=?, incognito=?, soul_first=?, public_profile=?, msg_privacy=? WHERE id=?", [empty($_POST['hide_age']) ? 0 : 1, empty($_POST['show_distance']) ? 0 : 1, empty($_POST['email_notify']) ? 0 : 1, $inc,
        empty($_POST['soul_first']) ? 0 : 1, empty($_POST['public_profile']) ? 0 : 1, ($_POST['msg_privacy'] ?? '') === 'matches' ? 'matches' : 'everyone', $u['id']]);
    flash('Privacy settings saved.');
    redirect('?page=settings');
}

function act_delete_account($u)
{
    if (!password_verify((string)($_POST['password'] ?? ''), $u['password'])) { flash('Password is incorrect.', 'error'); redirect('?page=settings#danger'); }
    if ($u['role'] === 'admin' && (int)val("SELECT COUNT(*) FROM users WHERE role='admin'") <= 1) { flash('You are the only administrator. Make another member admin before deleting your account.', 'error'); redirect('?page=settings#danger'); }
    delete_user($u['id']);
    $_SESSION = [];
    session_regenerate_id(true);
    flash('Your account and all your data have been deleted. We wish you the best.', 'info');
    redirect('?page=home');
}

function act_buy_plan($u)
{
    $p = row("SELECT * FROM plans WHERE id=? AND active=1", [(int)($_POST['plan_id'] ?? 0)]);
    $method = mb_substr(trim(strip_tags((string)($_POST['method'] ?? ''))), 0, 60);
    $ref = mb_substr(trim(strip_tags((string)($_POST['reference'] ?? ''))), 0, 120);
    if (!$p || $method === '' || mb_strlen($ref) < 4) { flash('Choose a plan, a payment method and enter your transaction reference.', 'error'); redirect('?page=premium'); }
    if (val("SELECT 1 FROM payments WHERE reference=? AND status<>'rejected'", [$ref])) { flash('This transaction reference has already been submitted.', 'error'); redirect('?page=premium'); }
    q("INSERT INTO payments (user_id, plan_id, amount, currency, method, reference) VALUES (?,?,?,?,?,?)", [$u['id'], $p['id'], $p['price'], $p['currency'], $method, $ref]);
    foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'admin_payment', $u['id'], $p['name'] . ' — ' . $p['currency'] . ' ' . $p['price']);
    flash('Payment submitted! Premium will be activated as soon as it is confirmed.');
    redirect('?page=premium');
}

function act_gift_redeem($u)
{
    list($ok, $msg) = gift_redeem((int)$u['id'], preg_replace('/[^a-z0-9]/', '', (string)($_POST['reward'] ?? '')));
    flash($msg, $ok ? 'success' : 'error');
    redirect('?page=gifts');
}
function act_buy_item($u)
{
    $items = shop_items(); $it = $items[(string)($_POST['item'] ?? '')] ?? null;
    $method = mb_substr(trim(strip_tags((string)($_POST['method'] ?? ''))), 0, 60);
    $ref = mb_substr(trim(strip_tags((string)($_POST['reference'] ?? ''))), 0, 120);
    if (!$it || $method === '' || mb_strlen($ref) < 4) { flash('Choose an extra, a payment method and enter your transaction reference.', 'error'); redirect('?page=premium#extras'); }
    if (val("SELECT 1 FROM payments WHERE reference=? AND status<>'rejected'", [$ref])) { flash('This transaction reference has already been submitted.', 'error'); redirect('?page=premium#extras'); }
    q("INSERT INTO payments (user_id, plan_id, amount, currency, method, reference, item) VALUES (?,0,?,?,?,?,?)", [$u['id'], $it['price'], $it['currency'], $method, $ref, $it['key']]);
    foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'admin_payment', $u['id'], $it['name'] . ' — ' . $it['currency'] . ' ' . number_format($it['price'], 2));
    flash('Payment submitted! ' . $it['name'] . ' will be added as soon as it is confirmed.');
    redirect('?page=premium#extras');
}

function act_boost($u)
{
    list($bok, $bmsg) = use_boost($u);
    if (!$bok) { flash($bmsg, 'info'); redirect('?page=premium#extras'); }
    flash($bmsg);
    back();
}

function act_read_notifications($u) { q("UPDATE notifications SET is_read=1 WHERE user_id=?", [$u['id']]); redirect('?page=notifications'); }

/* ---- admin actions ---- */
function act_admin_user($u)
{
    $id = (int)($_POST['id'] ?? 0); $op = (string)($_POST['op'] ?? '');
    $t = row("SELECT * FROM users WHERE id=?", [$id]);
    if (!$t) back();
    if ($id === (int)$u['id'] && in_array($op, ['ban', 'delete', 'remove_admin'], true)) { flash('You cannot do that to your own account.', 'error'); back(); }
    switch ($op) {
        case 'ban': q("UPDATE users SET status='banned' WHERE id=?", [$id]); flash($t['name'] . ' has been banned.'); break;
        case 'unban':
            q("UPDATE users SET status='active', suspended_until=NULL WHERE id=?", [$id]);
            if ($t['status'] === 'suspended') q("UPDATE reports SET status='resolved' WHERE reported_id=? AND reason=? AND status='open'", [$id, AUTO_NUDITY_REASON]);
            flash($t['name'] . ' is active again.'); break;
        case 'verify': q("UPDATE users SET is_verified=1 WHERE id=?", [$id]); notify($id, 'verified'); flash('Member verified.'); break;
        case 'unverify': q("UPDATE users SET is_verified=0 WHERE id=?", [$id]); flash('Verification removed.'); break;
        case 'premium':
            $days = max(1, min(3650, (int)($_POST['days'] ?? 30)));
            q("UPDATE users SET premium_until=DATE_ADD(GREATEST(COALESCE(premium_until, NOW()), NOW()), INTERVAL $days DAY) WHERE id=?", [$id]);
            notify($id, 'premium', null, "$days days");
            flash("Granted $days days of Premium to " . $t['name'] . '.'); break;
        case 'revoke_premium': q("UPDATE users SET premium_until=NULL, incognito=0 WHERE id=?", [$id]); flash('Premium revoked.'); break;
        case 'make_admin': q("UPDATE users SET role='admin' WHERE id=?", [$id]); flash($t['name'] . ' is now an administrator.'); break;
        case 'remove_admin': q("UPDATE users SET role='user' WHERE id=?", [$id]); flash('Admin rights removed.'); break;
        case 'delete': delete_user($id); flash('Member deleted.'); break;
    }
    back('?page=admin&tab=users');
}
function act_admin_report($u)
{
    $r = row("SELECT * FROM reports WHERE id=?", [(int)($_POST['id'] ?? 0)]);
    if (!$r) back();
    $op = $_POST['op'] ?? '';
    if ($op === 'ban') { q("UPDATE users SET status='banned' WHERE id=?", [$r['reported_id']]); q("UPDATE reports SET status='resolved' WHERE reported_id=? AND status='open'", [$r['reported_id']]); flash('Member banned and reports resolved.'); }
    elseif ($op === 'resolve') { q("UPDATE reports SET status='resolved' WHERE id=?", [$r['id']]); flash('Report resolved.'); }
    elseif ($op === 'dismiss') { q("UPDATE reports SET status='dismissed' WHERE id=?", [$r['id']]); flash('Report dismissed.'); }
    elseif ($op === 'unban') { q("UPDATE users SET status='active', suspended_until=NULL WHERE id=?", [$r['reported_id']]); q("UPDATE reports SET status='dismissed' WHERE id=?", [$r['id']]); flash('Member unbanned — marked as a false alarm.'); }
    back('?page=admin&tab=reports');
}
function act_admin_payment($u)
{
    $p = row("SELECT p.*, pl.days, pl.name AS plan_name FROM payments p LEFT JOIN plans pl ON pl.id=p.plan_id WHERE p.id=? AND p.status='pending'", [(int)($_POST['id'] ?? 0)]);
    if (!$p) back();
    if (($_POST['op'] ?? '') === 'approve' && !empty($p['item'])) {
        q("UPDATE payments SET status='approved', reviewed_at=NOW() WHERE id=?", [$p['id']]);
        shop_grant($p['user_id'], $p['item']);
        flash('Payment approved and the extra added.');
    } elseif (($_POST['op'] ?? '') === 'approve') {
        $days = max(1, (int)($p['days'] ?: 30));
        q("UPDATE users SET premium_until=DATE_ADD(GREATEST(COALESCE(premium_until, NOW()), NOW()), INTERVAL $days DAY) WHERE id=?", [$p['user_id']]);
        q("UPDATE payments SET status='approved', reviewed_at=NOW() WHERE id=?", [$p['id']]);
        notify($p['user_id'], 'premium', null, "$days days");
        flash('Payment approved and Premium activated.');
    } else {
        q("UPDATE payments SET status='rejected', reviewed_at=NOW() WHERE id=?", [$p['id']]);
        notify($p['user_id'], 'payment_rejected', null, $p['reference']);
        flash('Payment rejected.');
    }
    back('?page=admin&tab=payments');
}
function act_admin_verification($u)
{
    $v = row("SELECT * FROM verifications WHERE id=? AND status='pending'", [(int)($_POST['id'] ?? 0)]);
    if (!$v) back();
    if (($_POST['op'] ?? '') === 'approve') {
        q("UPDATE users SET is_verified=1 WHERE id=?", [$v['user_id']]);
        q("UPDATE verifications SET status='approved', filename=NULL WHERE id=?", [$v['id']]);
        notify($v['user_id'], 'verified');
        flash('Member verified.');
    } else {
        q("UPDATE verifications SET status='rejected', filename=NULL WHERE id=?", [$v['id']]);
        notify($v['user_id'], 'verification_rejected');
        flash('Verification rejected.');
    }
    unlink_upload($v['filename']);
    back('?page=admin&tab=verifications');
}
function act_admin_photo_review($u)
{
    $p = row("SELECT * FROM photos WHERE id=? AND status='pending'", [(int)($_POST['id'] ?? 0)]);
    if (!$p) back('?page=admin&tab=photos');
    if (($_POST['op'] ?? '') === 'approve') {
        q("UPDATE photos SET status='approved', mod_note='Approved by moderator' WHERE id=?", [$p['id']]);
        refresh_primary($p['user_id']);
        notify($p['user_id'], 'photo_approved');
        flash('Photo approved and published.');
    } else {
        unlink_upload($p['filename']);
        q("DELETE FROM photos WHERE id=?", [$p['id']]);
        q("UPDATE users SET mod_strikes=mod_strikes+1 WHERE id=?", [$p['user_id']]);
        refresh_primary($p['user_id']);
        notify($p['user_id'], 'photo_rejected');
        flash('Photo rejected and deleted.');
    }
    back('?page=admin&tab=photos');
}
function act_admin_photo_delete($u)
{
    $p = row("SELECT * FROM photos WHERE id=?", [(int)($_POST['id'] ?? 0)]);
    if ($p) { remove_photo($p); flash('Photo removed.'); }
    back('?page=admin&tab=photos');
}
function act_admin_plan_save($u)
{
    $id = (int)($_POST['id'] ?? 0);
    $d = [mb_substr(trim(strip_tags((string)($_POST['name'] ?? 'Plan'))), 0, 60), max(1, (int)($_POST['days'] ?? 30)), max(0, round((float)($_POST['price'] ?? 0), 2)),
        strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', (string)($_POST['currency'] ?? 'USD')), 0, 8)) ?: 'USD', mb_substr(trim(strip_tags((string)($_POST['features'] ?? ''))), 0, 2000), empty($_POST['active']) ? 0 : 1, (int)($_POST['sort'] ?? 0), (preg_replace('/[^a-z0-9._]/', '', strtolower((string)($_POST['google_product_id'] ?? ''))) ?: null)];
    if ($id) { $d[] = $id; q("UPDATE plans SET name=?, days=?, price=?, currency=?, features=?, active=?, sort=?, google_product_id=? WHERE id=?", $d); }
    else q("INSERT INTO plans (name, days, price, currency, features, active, sort, google_product_id) VALUES (?,?,?,?,?,?,?,?)", $d);
    flash('Plan saved.');
    back('?page=admin&tab=plans');
}
function act_admin_plan_delete($u) { q("DELETE FROM plans WHERE id=?", [(int)($_POST['id'] ?? 0)]); flash('Plan deleted.'); back('?page=admin&tab=plans'); }
function act_admin_errors($u)
{
    if (($_POST['op'] ?? '') === 'clear') q("DELETE FROM app_errors");
    else q("DELETE FROM app_errors WHERE id=?", [(int)($_POST['id'] ?? 0)]);
    q("DELETE FROM app_events WHERE created_at < NOW() - INTERVAL 180 DAY");
    flash('Done.');
    back('?page=admin&tab=insights');
}
function act_admin_safety($u)
{
    $sens = in_array($_POST['safety_sensitivity'] ?? '', ['relaxed', 'normal', 'strict'], true) ? $_POST['safety_sensitivity'] : 'normal';
    $vals = ['safety_sensitivity' => $sens, 'safety_belly' => ($_POST['safety_belly'] ?? '') === 'blur' ? 'blur' : 'suspend',
        'safety_face' => empty($_POST['safety_face']) ? '0' : '1', 'safety_first' => ($_POST['safety_first'] ?? '') === 'ban' ? 'ban' : 'suspend',
        'safety_suspend_days' => (string)max(1, min(365, (int)($_POST['safety_suspend_days'] ?? 7)))];
    foreach ($vals as $k => $v) q("REPLACE INTO settings (k, v) VALUES (?,?)", [$k, $v]);
    flash('Safety settings saved. The app uses them from the next video call.');
    back('?page=admin&tab=safety');
}
/* Example nudity images: only a 64-bit fingerprint is kept; the uploaded file is discarded at once. */
function act_admin_safety_add($u)
{
    $cats = ['nudity', 'sexual_act', 'genitals', 'breasts', 'buttocks', 'stomach', 'other'];
    $cat = in_array($_POST['category'] ?? '', $cats, true) ? $_POST['category'] : 'nudity';
    $note = mb_substr(trim(strip_tags((string)($_POST['note'] ?? ''))), 0, 160);
    $f = $_FILES['examples'] ?? null; $added = $dup = $bad = 0;
    if ($f && is_array($f['name'])) {
        foreach ($f['name'] as $i => $n) {
            $tmp = $f['tmp_name'][$i] ?? '';
            if (($f['error'][$i] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || $f['size'][$i] > 15 * 1024 * 1024 || !@getimagesize($tmp)) { $bad++; continue; }
            $h = dhash_image($tmp);
            @unlink($tmp); // never stored
            if (!$h) { $bad++; continue; }
            if (q("INSERT IGNORE INTO safety_hashes (hash, category, note, added_by) VALUES (?,?,?,?)", [$h, $cat, $note ?: null, $u['id']])->rowCount()) $added++; else $dup++;
        }
    }
    flash($added . ' example' . ($added === 1 ? '' : 's') . ' added' . ($dup ? ", $dup already known" : '') . ($bad ? ", $bad could not be read" : '') . '. The images were not stored — only their fingerprints.', $added ? 'success' : 'error');
    back('?page=admin&tab=safety');
}
function act_admin_safety_delete($u)
{
    if (($_POST['op'] ?? '') === 'clear') q("DELETE FROM safety_hashes"); else q("DELETE FROM safety_hashes WHERE id=?", [(int)($_POST['id'] ?? 0)]);
    flash('Removed.');
    back('?page=admin&tab=safety');
}
function act_admin_settings($u)
{
    $keys = ['site_name', 'tagline', 'currency', 'free_daily_likes', 'free_daily_supers', 'premium_daily_supers', 'free_daily_new_chats', 'free_message_limit', 'auto_match_daily_limit', 'contact_email', 'payment_methods', 'payment_instructions',
        'verify_requires_payment', 'shop_price_verified', 'shop_price_boost', 'shop_price_boost5', 'shop_price_supers', 'shop_price_messages'];
    foreach ($keys as $k) if (isset($_POST[$k])) q("REPLACE INTO settings (k, v) VALUES (?,?)", [$k, mb_substr(trim(strip_tags((string)$_POST[$k])), 0, 5000)]);
    q("REPLACE INTO settings (k, v) VALUES ('allow_registration', ?)", [empty($_POST['allow_registration']) ? '0' : '1']);
    flash('Settings saved.');
    back('?page=admin&tab=settings');
}
function act_admin_broadcast($u)
{
    $msg = mb_substr(trim(strip_tags((string)($_POST['message'] ?? ''))), 0, 250);
    if ($msg === '') back();
    q("INSERT INTO notifications (user_id, type, data) SELECT id, 'system', ? FROM users WHERE status='active'", [$msg]);
    flash('Announcement sent to all active members.');
    back('?page=admin&tab=settings');
}

/* ---------------- PAGE ROUTER ---------------- */
if ($page === 'logout') {
    if (hash_equals(csrf(), (string)($_GET['t'] ?? ''))) {
        if (!empty($_SESSION['zv_api'])) q("DELETE FROM api_tokens WHERE token_hash=?", [hash('sha256', (string)$_SESSION['zv_api'])]);
        if (!empty($_SESSION['zv_push_tok'])) q("DELETE FROM push_tokens WHERE token=?", [(string)$_SESSION['zv_push_tok']]); // no notifications in this browser after logging out
        $_SESSION = []; session_regenerate_id(true); flash('You have been logged out. See you soon!', 'info');
    }
    redirect('?page=home');
}
$PUBLIC = ['home', 'login', 'register', 'forgot', 'reset', 'terms', 'privacy', 'safety', 'child_safety', 'google_finish'];
$PRIVATE = ['people', 'discover', 'search', 'profile', 'follows', 'edit', 'matches', 'messages', 'chat', 'likes', 'notifications', 'premium', 'settings', 'admin', 'duel', 'live', 'golive', 'gifts'];
if ($page === '') $page = me() ? 'people' : 'home';
if (me() && in_array($page, ['home', 'login', 'register', 'forgot', 'google_finish'], true)) redirect('?page=people');
if (in_array($page, $PRIVATE, true)) { require_login(); if ($page === 'admin' && !is_admin()) redirect('?page=people'); }
if (!in_array($page, array_merge($PUBLIC, $PRIVATE), true)) { http_response_code(404); $page = '404'; }
$fn = 'page_' . ($page === '404' ? 'notfound' : $page);
$fn();
unset($_SESSION['old']);
exit;

/* =====================================================================
 *  LAYOUT
 * ===================================================================== */
function layout_top($title, $active = '')
{
    $u = me();
    $um = $u ? (int)val("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0", [$u['id']]) : 0;
    $un = $u ? (int)val("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0", [$u['id']]) : 0;
    $badge = function ($k, $n) { return '<span class="badge" data-badge="' . $k . '"' . ($n ? '' : ' style="display:none"') . '>' . ($n > 99 ? '99+' : $n) . '</span>'; };
    $nav = function ($p, $icon, $label, $extra = '') use ($active) { return '<a href="?page=' . $p . '" class="' . ($active === $p ? 'active' : '') . '"><i class="fa-solid ' . $icon . '"></i><span>' . $label . '</span>' . $extra . '</a>'; };
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?> · <?= e(site()) ?></title>
<meta name="description" content="<?= e(site()) ?> — <?= e(setting('tagline')) ?>. Join free and connect with real singles around the world.">
<meta name="theme-color" content="#e11d74">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='26' fill='%23e11d74'/><text x='50' y='70' font-size='60' text-anchor='middle' fill='white' font-family='Arial' font-weight='bold'>Z</text></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script>(function(){try{var t=localStorage.getItem('zv-theme')||'light';var d=t==='dark'||t==='glow'||(t==='system'&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.setAttribute('data-theme',d?'dark':'light');if(t==='glow')document.documentElement.setAttribute('data-glow','1');}catch(e){}})();</script>
<style><?php css(); ?></style>
</head>
<body class="<?= $u ? 'app' : 'public' ?>">
<header class="topnav">
  <div class="container">
    <a class="logo" href="./"><span class="mark"><i class="fa-solid fa-heart"></i></span><?= e(site()) ?></a>
    <?php if ($u): ?>
      <nav class="navlinks">
        <?= $nav('people', 'fa-users', 'People') ?>
        <?= $nav('discover', 'fa-fire', 'Discover') ?>
        <?= $nav('matches', 'fa-heart', 'Matches') ?>
        <?= $nav('messages', 'fa-comment-dots', 'Messages', $badge('msgs', $um)) ?>
        <?= $nav('likes', 'fa-star', 'Likes') ?>
        <?= $nav('live', 'fa-tower-broadcast', 'Live') ?>
      </nav>
      <div class="nav-right">
        <?php if (!premium($u)): ?><a class="btn btn-gold btn-sm hide-sm" href="?page=premium"><i class="fa-solid fa-crown"></i> Go Premium</a><?php endif; ?>
        <button type="button" class="nav-ico theme-btn" title="Light / dark mode" aria-label="Light or dark mode"><i class="fa-solid fa-moon"></i></button>
        <a class="nav-ico" href="?page=notifications" title="Notifications"><i class="fa-solid fa-bell"></i><?= $badge('notifs', $un) ?></a>
        <details class="dropdown">
          <summary><img class="av" src="<?= e(avatar($u)) ?>" alt=""></summary>
          <div class="menu">
            <div class="menu-head"><b><?= e($u['name']) ?></b><small><?= premium($u) ? '<span class="premium-badge">PREMIUM</span>' : 'Free member' ?></small></div>
            <a href="?page=profile&id=<?= (int)$u['id'] ?>"><i class="fa-regular fa-user"></i> View my profile</a>
            <a href="?page=edit"><i class="fa-regular fa-pen-to-square"></i> Edit profile & photos</a>
            <a href="?page=likes&tab=visitors"><i class="fa-regular fa-eye"></i> Profile visitors</a>
            <a href="?page=likes&tab=favorites"><i class="fa-regular fa-bookmark"></i> Favorites</a>
            <a href="?page=premium"><i class="fa-solid fa-crown"></i> Premium</a>
            <a href="?page=gifts"><i class="fa-solid fa-gift"></i> Gifts<?php $gp = (int)($u['gift_points'] ?? 0); echo $gp ? ' <small class="muted">🎁 ' . number_format($gp) . '</small>' : ''; ?></a>
            <a href="?page=settings"><i class="fa-solid fa-gear"></i> Settings & privacy</a>
            <a href="?page=safety"><i class="fa-solid fa-shield-heart"></i> Safety tips</a>
            <?php if ($u['role'] === 'admin'): ?><hr><a href="?page=admin"><i class="fa-solid fa-gauge-high"></i> Admin panel</a><?php endif; ?>
            <hr><a href="?page=logout&t=<?= csrf() ?>"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log out</a>
          </div>
        </details>
      </div>
    <?php else: ?>
      <nav class="navlinks public-links">
        <a href="./#features">Features</a><a href="./#how">How it works</a><a href="?page=safety">Safety</a>
      </nav>
      <div class="nav-right">
        <button type="button" class="nav-ico theme-btn" title="Light / dark mode" aria-label="Light or dark mode"><i class="fa-solid fa-moon"></i></button>
        <a class="btn btn-ghost btn-sm" href="?page=login">Log in</a>
        <a class="btn btn-primary btn-sm" href="?page=register">Join free</a>
      </div>
    <?php endif; ?>
  </div>
</header>
<?php if (!empty($_SESSION['flash'])): ?>
<div class="flashes"><?php foreach ($_SESSION['flash'] as $f): ?><div class="flash <?= e($f[0]) ?>"><i class="fa-solid <?= $f[0] === 'error' ? 'fa-circle-exclamation' : ($f[0] === 'info' ? 'fa-circle-info' : 'fa-circle-check') ?>"></i><span><?= e($f[1]) ?></span><button class="flash-x" onclick="this.parentNode.remove()">&times;</button></div><?php endforeach; ?></div>
<?php $_SESSION['flash'] = []; endif; ?>
<?php
}

function layout_bottom($active = '')
{
    $u = me();
    if ($u):
        $um = (int)val("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0", [$u['id']]); ?>
<nav class="bottomnav">
  <a href="?page=people" class="<?= $active === 'people' ? 'active' : '' ?>"><i class="fa-solid fa-users"></i><span>People</span></a>
  <a href="?page=discover" class="<?= $active === 'discover' ? 'active' : '' ?>"><i class="fa-solid fa-fire"></i><span>Discover</span></a>
  <a href="?page=likes" class="<?= $active === 'likes' ? 'active' : '' ?>"><i class="fa-solid fa-star"></i><span>Likes</span></a>
  <a href="?page=messages" class="<?= $active === 'messages' ? 'active' : '' ?>"><i class="fa-solid fa-comment-dots"></i><span>Chats</span><span class="badge" data-badge="msgs"<?= $um ? '' : ' style="display:none"' ?>><?= $um ?></span></a>
  <a href="?page=profile&id=<?= (int)$u['id'] ?>" class="<?= $active === 'me' ? 'active' : '' ?>"><i class="fa-solid fa-user"></i><span>Me</span></a>
</nav>
    <?php else: ?>
<footer class="footer">
  <div class="container footer-grid">
    <div><a class="logo" href="./"><span class="mark"><i class="fa-solid fa-heart"></i></span><?= e(site()) ?></a><p class="muted mt-sm"><?= e(setting('tagline')) ?>.</p></div>
    <div><h4>Company</h4><a href="./#features">Features</a><a href="?page=register">Join free</a><a href="?page=login">Log in</a></div>
    <div><h4>Trust & Safety</h4><a href="?page=safety">Safety tips</a><a href="?page=child_safety">Child Safety Standards</a><a href="?page=terms">Terms of Service</a><a href="?page=privacy">Privacy Policy</a></div>
    <div><h4>Contact</h4><?php if (setting('contact_email')): ?><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a><?php endif; ?><span class="muted small">Members must be 18+.</span></div>
  </div>
  <div class="container footer-bottom">© <?= date('Y') ?> <?= e(site()) ?>. All rights reserved.</div>
</footer>
    <?php endif; ?>
<div class="toast" id="toast"></div>
<?php if ($u): ?>
<div class="zcall" id="zCall" hidden>
  <video class="zc-remote" id="zcRemote" playsinline autoplay></video>
  <div class="zc-blur" hidden><i class="fa-solid fa-eye-slash"></i><span></span></div>
  <video class="zc-local" id="zcLocal" playsinline autoplay muted></video>
  <div class="zc-info"><img class="zc-av" alt=""><h3 class="zc-name"></h3><p class="zc-status"></p></div>
  <div class="zc-warn" hidden><i class="fa-solid fa-triangle-exclamation"></i> Stay dressed. Nudity ends the call and suspends the account.</div>
  <div class="zc-ctrls">
    <button type="button" class="zc-btn zc-red" data-zc="decline" title="Decline"><i class="fa-solid fa-phone-slash"></i></button>
    <button type="button" class="zc-btn zc-green" data-zc="accept" title="Answer"><i class="fa-solid fa-phone"></i></button>
    <button type="button" class="zc-btn" data-zc="mic" title="Microphone"><i class="fa-solid fa-microphone"></i></button>
    <button type="button" class="zc-btn" data-zc="cam" title="Camera"><i class="fa-solid fa-video"></i></button>
    <button type="button" class="zc-btn zc-red" data-zc="end" title="End call"><i class="fa-solid fa-phone-slash"></i></button>
  </div>
</div>
<?php endif; ?>
<script>window.Z = {csrf: <?= json_encode(csrf()) ?>, logged: <?= $u ? 'true' : 'false' ?>, premium: <?= premium($u) ? 'true' : 'false' ?><?php if ($u): ?>, me: <?= (int)$u['id'] ?>, api: {url: 'api.php?r=', token: <?= json_encode(web_api_token()) ?>}<?php endif; ?>};</script>
<script><?php js(); ?></script>
<?php if ($u): ?><script><?php js_rtc(); ?></script><?php endif; ?>
<?php if ($u && web_push_ready()): ?><script>window.Z.push = <?= json_encode(['cfg' => web_fb_config(), 'vapid' => FIREBASE_VAPID_KEY, 'sdk' => FIREBASE_JS_SDK, 'sw' => 'index.php?sw=1', 'on' => (bool)$u['push_enabled']], JSON_UNESCAPED_SLASHES) ?>;</script><script><?php js_push(); ?></script><?php endif; ?>
</body>
</html>
<?php
}

function country_code($c)
{
    static $m = null;
    if ($m === null) $m = array_combine(countries(), explode('|', 'AF|AL|DZ|AD|AO|AG|AR|AM|AU|AT|AZ|BS|BH|BD|BB|BY|BE|BZ|BJ|BT|BO|BA|BW|BR|BN|BG|BF|BI|CV|KH|CM|CA|CF|TD|CL|CN|CO|KM|CG|CR|CI|HR|CU|CY|CZ|CD|DK|DJ|DM|DO|EC|EG|SV|GQ|ER|EE|SZ|ET|FJ|FI|FR|GA|GM|GE|DE|GH|GR|GD|GT|GN|GW|GY|HT|HN|HK|HU|IS|IN|ID|IR|IQ|IE|IL|IT|JM|JP|JO|KZ|KE|KI|XK|KW|KG|LA|LV|LB|LS|LR|LY|LI|LT|LU|MG|MW|MY|MV|ML|MT|MH|MR|MU|MX|FM|MD|MC|MN|ME|MA|MZ|MM|NA|NR|NP|NL|NZ|NI|NE|NG|KP|MK|NO|OM|PK|PW|PS|PA|PG|PY|PE|PH|PL|PT|PR|QA|RO|RU|RW|KN|LC|VC|WS|SM|ST|SA|SN|RS|SC|SL|SG|SK|SI|SB|SO|ZA|KR|SS|ES|LK|SD|SR|SE|CH|SY|TW|TJ|TZ|TH|TL|TG|TO|TT|TN|TR|TM|TV|UG|UA|AE|GB|US|UY|UZ|VU|VA|VE|VN|YE|ZM|ZW'));
    return $c && isset($m[$c]) ? $m[$c] : null;
}
function thumb_file($f)
{
    static $made = 0;
    if (!$f || strpos($f, '/') !== false || strpos($f, '..') !== false) return null;
    $t = 't_' . preg_replace('/\.\w+$/', '', $f) . '.jpg';
    if (is_file(UPLOAD_DIR . $t)) return $t;
    if ($made >= 12 || !function_exists('imagecreatefromstring') || !is_file(UPLOAD_DIR . $f)) return null;
    $made++;
    $src = @imagecreatefromstring(file_get_contents(UPLOAD_DIR . $f));
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src); $sc = min(1, 480 / max(1, $w));
    $nw = max(1, (int)round($w * $sc)); $nh = max(1, (int)round($h * $sc));
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = imagejpeg($dst, UPLOAD_DIR . $t, 78);
    imagedestroy($src); imagedestroy($dst);
    return $ok ? $t : null;
}
function compat($me, $u, $km = null)
{
    $s = 30.0;
    if ((int)($me['id'] ?? 0) > 0) {
        $lf = $me['looking_for'] ?? 'everyone';
        if ($lf === 'everyone' || $lf === $u['gender']) $s += 8;
        if ($u['looking_for'] === 'everyone' || $u['looking_for'] === ($me['gender'] ?? '')) $s += 8;
        $a = age($u['dob']);
        if ($a !== null && $a >= (int)($me['pref_age_min'] ?? 18) && $a <= (int)($me['pref_age_max'] ?? 99)) $s += 6;
        $ma = age($me['dob'] ?? null);
        if ($ma !== null && $ma >= (int)$u['pref_age_min'] && $ma <= (int)$u['pref_age_max']) $s += 6;
        $mine = array_map('mb_strtolower', split_tags($me['interests'] ?? ''));
        if ($mine) $s += min(12, 4 * count(array_intersect($mine, array_map('mb_strtolower', split_tags($u['interests'])))));
        if (!empty($me['relationship_goal']) && $me['relationship_goal'] === $u['relationship_goal']) $s += 6;
        $dna = dna_match($me, $u);
        if ($dna !== null) $s += ($dna - 40) / 60 * 10;
        if (!empty($me['country']) && $me['country'] === $u['country']) $s += 3;
    }
    if ($km !== null) $s += $km <= 10 ? 10 : ($km <= 50 ? 8 : ($km <= 200 ? 5 : ($km <= 1000 ? 2 : 0)));
    $la = !empty($u['last_active']) ? strtotime($u['last_active']) : 0;
    $s += $la > time() - 300 ? 5 : ($la > time() - 86400 ? 3 : ($la > time() - 604800 ? 1 : 0));
    if (!empty($u['photo'])) $s += 2;
    if (!empty($u['is_verified'])) $s += 2;
    return (int)max(35, min(99, round($s)));
}
function dna_match($a, $b)
{
    $x = (string)($a['dna'] ?? ''); $y = (string)($b['dna'] ?? '');
    $both = 0; $same = 0;
    for ($i = 0, $n = min(strlen($x), strlen($y)); $i < $n; $i++) {
        if ($x[$i] !== '0' && $y[$i] !== '0') { $both++; if ($x[$i] === $y[$i]) $same++; }
    }
    return $both >= 4 ? (int)round(40 + 60 * $same / $both) : null;
}

function flag_emoji($cc)
{
    if (!$cc || strlen($cc) !== 2) return '🌍';
    $cc = strtoupper($cc);
    return mb_chr(0x1F1E6 + ord($cc[0]) - 65) . mb_chr(0x1F1E6 + ord($cc[1]) - 65);
}
function thumb_url($u) { $t = $u['photo'] ? thumb_file($u['photo']) : null; return $t ? UPLOAD_URL . rawurlencode($t) : avatar($u); }
// Status line and button for a This or That duel shown inside a chat.
function duel_state($d, $meId, $otherName)
{
    $j = duel_json($d, $meId);
    if ($j['done']) return [$j['sync'] . '% in sync', 'See results'];
    if ($j['mine'] === null) return [(int)$d['a_id'] === (int)$meId ? 'Your turn to play' : e($otherName) . ' challenged you!', 'Play now'];
    return ['Waiting for ' . e($otherName) . ' to play…', 'View'];
}
function google_verify($idToken)
{
    if (GOOGLE_WEB_CLIENT_ID === '' || $idToken === '' || !function_exists('curl_init')) return null;
    list($code, $g) = fcm_http('GET', GOOGLE_TOKENINFO_URL . '?id_token=' . urlencode($idToken));
    $auds = array_map('trim', explode(',', GOOGLE_WEB_CLIENT_ID));
    if ($code !== 200 || !is_array($g) || !in_array($g['aud'] ?? '', $auds, true) || !in_array($g['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
        || (int)($g['exp'] ?? 0) < time() || empty($g['sub']) || empty($g['email']) || !in_array((string)($g['email_verified'] ?? ''), ['true', '1'], true)) return null;
    return $g;
}

function user_card($c, $me, $extra = '', $blur = false, $actions = false)
{
    $a = age($c['dob']);
    $d = $me ? dist_km($me, $c) : null;
    $href = $blur ? '?page=premium' : '?page=profile&id=' . (int)$c['id'];
    $img = (!$blur && empty($c['soul_first'])) ? thumb_url($c) : avatar($c);
    $place = $c['city'] ?: $c['country'];
    $liked = ($actions && $me) ? (bool)val("SELECT 1 FROM likes WHERE from_id=? AND to_id=? AND type<>'pass'", [$me['id'], $c['id']]) : false;
    ?>
    <div class="ucard<?= $blur ? ' blur' : '' ?><?= $actions ? ' has-actions' : '' ?>">
      <a href="<?= $href ?>" class="ucard-img" style="background-image:url('<?= e($img) ?>')">
        <?php if (!$blur && online($c)): ?><span class="dot-on" title="Online now"></span><?php endif; ?>
        <?php if (!$blur && gift_until($c['spotlight_until'] ?? null)): ?><span class="ucard-tag gift" title="Top gifted">🎁</span><?php elseif (!$blur && !empty($c['boost_until']) && strtotime($c['boost_until']) > time()): ?><span class="ucard-tag"><i class="fa-solid fa-bolt"></i></span><?php endif; ?>
        <div class="ucard-meta">
          <?php if ($blur): ?><b>Someone special</b><small><i class="fa-solid fa-lock"></i> Premium to reveal</small>
          <?php else: ?>
            <b><?= e($c['name']) ?><?= ($a && !$c['hide_age']) ? ', ' . $a : '' ?> <?= $c['is_verified'] ? '<i class="fa-solid fa-circle-check verified"></i>' : '' ?></b>
            <small><?= flag_emoji(country_code($c['country'])) ?> <?= e($place ?: 'Somewhere on Earth') ?></small>
            <?php if ($d !== null): ?><span class="dist-pill"><i class="fa-solid fa-location-arrow"></i> <?= number_format($d) ?> km away</span><?php endif; ?>
          <?php endif; ?>
        </div>
      </a>
      <?php if ($actions && !$blur): ?>
      <div class="ucard-actions">
        <button type="button" class="ua-like<?= $liked ? ' on' : '' ?>" data-like="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>"<?= $liked ? ' disabled' : '' ?>><i class="fa-<?= $liked ? 'solid' : 'regular' ?> fa-heart"></i> <span><?= $liked ? 'Liked' : 'Like' ?></span></button>
        <a class="ua-chat" href="?page=chat&id=<?= (int)$c['id'] ?>"><i class="fa-regular fa-comment"></i> Chat</a>
      </div>
      <?php endif; ?>
      <?= $extra ?>
    </div>
    <?php
}

function empty_state($icon, $title, $text, $btn = '')
{
    echo '<div class="empty"><div class="empty-ico"><i class="fa-solid ' . $icon . '"></i></div><h3>' . e($title) . '</h3><p class="muted">' . e($text) . '</p>' . $btn . '</div>';
}

/* =====================================================================
 *  PUBLIC PAGES
 * ===================================================================== */
function page_home()
{
    $members = (int)val("SELECT COUNT(*) FROM users WHERE status='active'");
    $countries = (int)val("SELECT COUNT(DISTINCT country) FROM users WHERE status='active'");
    $matches = (int)val("SELECT COUNT(*) FROM matches");
    $plans = rows("SELECT * FROM plans WHERE active=1 ORDER BY sort, price LIMIT 3");
    layout_top(setting('tagline'));
    ?>
<section class="hero">
  <div class="container hero-grid">
    <div class="hero-copy">
      <span class="eyebrow"><i class="fa-solid fa-earth-africa"></i> Dating without borders</span>
      <h1>Meet someone <span class="grad-text">worth meeting</span> — anywhere in the world.</h1>
      <p class="lead"><?= e(site()) ?> connects real, verified singles across every continent. Smart matching, private chat and serious safety tools — so you can focus on the connection.</p>
      <div class="hero-cta">
        <a href="?page=register" class="btn btn-primary btn-lg"><i class="fa-solid fa-heart"></i> Create free account</a>
        <a href="?page=login" class="btn btn-ghost btn-lg">I have an account</a>
      </div>
      <div class="hero-points"><span><i class="fa-solid fa-check"></i> Free to join</span><span><i class="fa-solid fa-check"></i> Verified profiles</span><span><i class="fa-solid fa-check"></i> 18+ only</span></div>
    </div>
    <div class="hero-art" aria-hidden="true">
      <div class="phone">
        <div class="pcard pc3"></div><div class="pcard pc2"></div>
        <div class="pcard pc1">
          <div class="pc-photo"><i class="fa-solid fa-user"></i></div>
          <div class="pc-info"><b>Your next match</b><small><i class="fa-solid fa-location-dot"></i> Somewhere amazing</small><div class="pc-chips"><span>Travel</span><span>Music</span><span>Coffee</span></div></div>
        </div>
        <div class="pc-actions"><span class="pa no"><i class="fa-solid fa-xmark"></i></span><span class="pa star"><i class="fa-solid fa-star"></i></span><span class="pa yes"><i class="fa-solid fa-heart"></i></span></div>
      </div>
      <div class="float-bubble fb1"><i class="fa-solid fa-heart"></i> It's a match!</div>
      <div class="float-bubble fb2"><i class="fa-solid fa-comment"></i> Hello from Nairobi 👋</div>
    </div>
  </div>
</section>

<?php if ($members >= 50): ?>
<section class="stats container">
  <div><b><?= number_format($members) ?></b><span>Members</span></div>
  <div><b><?= number_format($countries) ?></b><span>Countries</span></div>
  <div><b><?= number_format($matches) ?></b><span>Matches made</span></div>
</section>
<?php endif; ?>

<section class="section container" id="features">
  <div class="section-head"><span class="eyebrow">Why <?= e(site()) ?></span><h2>Everything you need to find your person</h2><p class="muted">Designed for meaningful connections, built with privacy and safety at the core.</p></div>
  <div class="features">
    <?php foreach ([
        ['fa-wand-magic-sparkles', 'Smart matching', 'Set who you want to meet, age range and country. We only show people whose preferences match yours too.'],
        ['fa-fire', 'Swipe & discover', 'Like, pass or Super Like. When the feeling is mutual, it\'s a match and chat opens instantly.'],
        ['fa-comments', 'Real-time chat', 'Private messaging with read receipts and online status — talk across time zones with ease.'],
        ['fa-circle-check', 'Verified profiles', 'Members can verify with a selfie. Look for the blue badge to know they are who they say.'],
        ['fa-shield-heart', 'Safety first', 'Block and report anyone in one tap. Our moderators review every report.'],
        ['fa-earth-americas', 'Truly global', 'Members from every corner of the world. Search by country, city and distance.'],
    ] as $f): ?>
      <div class="feature"><div class="f-ico"><i class="fa-solid <?= $f[0] ?>"></i></div><h3><?= e($f[1]) ?></h3><p class="muted"><?= e($f[2]) ?></p></div>
    <?php endforeach; ?>
  </div>
</section>

<section class="section how" id="how">
  <div class="container">
    <div class="section-head"><span class="eyebrow">How it works</span><h2>From hello to happily ever after in three steps</h2></div>
    <div class="steps">
      <div class="step"><span>1</span><h3>Create your profile</h3><p class="muted">Sign up free, add your best photos and tell people what makes you, you.</p></div>
      <div class="step"><span>2</span><h3>Discover & match</h3><p class="muted">Browse members worldwide. Like someone — if they like you back, it's a match.</p></div>
      <div class="step"><span>3</span><h3>Start talking</h3><p class="muted">Chat privately, get to know each other and meet when you're both ready.</p></div>
    </div>
  </div>
</section>

<?php if ($plans): ?>
<section class="section container">
  <div class="section-head"><span class="eyebrow">Premium</span><h2>Go further with Premium</h2><p class="muted">Joining is free. Upgrade any time for unlimited likes, see who likes you, and more.</p></div>
  <div class="plans"><?php foreach ($plans as $i => $p): ?>
    <div class="plan<?= $i === 1 ? ' popular' : '' ?>"><?= $i === 1 ? '<span class="pop-tag">Most popular</span>' : '' ?><h3><?= e($p['name']) ?></h3><div class="price"><small><?= e($p['currency']) ?></small> <?= e(number_format((float)$p['price'], 2)) ?></div><p class="muted small"><?= (int)$p['days'] ?> days of Premium</p>
      <ul><?php foreach (array_slice(array_filter(array_map('trim', explode("\n", (string)$p['features']))), 0, 5) as $ft): ?><li><i class="fa-solid fa-check"></i> <?= e($ft) ?></li><?php endforeach; ?></ul>
      <a class="btn <?= $i === 1 ? 'btn-primary' : 'btn-ghost' ?> btn-block" href="?page=register">Get started</a></div>
  <?php endforeach; ?></div>
</section>
<?php endif; ?>

<section class="container"><div class="cta-band"><div><h2>Your story could start today.</h2><p>Join <?= e(site()) ?> free and meet people who share your values, wherever they are.</p></div><a href="?page=register" class="btn btn-white btn-lg">Join free now</a></div></section>
    <?php
    layout_bottom();
}

function auth_shell($title, $sub, $content)
{
    layout_top($title);
    echo '<section class="auth"><div class="auth-card"><div class="auth-side"><div><span class="mark big"><i class="fa-solid fa-heart"></i></span><h2>' . e(site()) . '</h2><p>' . e(setting('tagline')) . '.</p></div><ul><li><i class="fa-solid fa-circle-check"></i> Verified, real members</li><li><i class="fa-solid fa-lock"></i> Private & secure messaging</li><li><i class="fa-solid fa-earth-africa"></i> Singles from around the world</li></ul></div><div class="auth-form"><h1>' . e($title) . '</h1><p class="muted mb">' . $sub . '</p>';
    echo $content;
    echo '</div></div></section>';
    layout_bottom();
}

function google_button()
{
    if (GOOGLE_WEB_CLIENT_ID === '') return '';
    $cid = e(explode(',', GOOGLE_WEB_CLIENT_ID)[0]);
    return '<form id="gForm" method="post" style="display:none">' . csrf_field() . '<input type="hidden" name="action" value="google"><input type="hidden" name="credential" id="gCred"></form>'
        . '<div class="gsi-wrap"><div id="g_id_onload" data-client_id="' . $cid . '" data-callback="zGoogle" data-auto_prompt="false" data-ux_mode="popup"></div>'
        . '<div class="g_id_signin" data-type="standard" data-size="large" data-theme="outline" data-text="continue_with" data-shape="pill" data-logo_alignment="left" data-width="320"></div></div>'
        . '<div class="or-sep"><span>or</span></div>'
        . '<script>function zGoogle(r){document.getElementById("gCred").value=r.credential;document.getElementById("gForm").submit();}</script>'
        . '<script src="https://accounts.google.com/gsi/client" async defer></script>';
}

function page_login()
{
    ob_start(); ?>
    <?= google_button() ?>
    <form method="post" autocomplete="on">
      <?= csrf_field() ?><input type="hidden" name="action" value="login">
      <div class="field"><label>Email</label><input type="email" name="email" required value="<?= e(old('email')) ?>" autofocus></div>
      <div class="field"><label>Password <a class="float-r small" href="?page=forgot">Forgot password?</a></label><div class="pw"><input type="password" name="password" required><button type="button" class="pw-eye" tabindex="-1"><i class="fa-regular fa-eye"></i></button></div></div>
      <button class="btn btn-primary btn-block btn-lg">Log in</button>
      <p class="center muted mt">New here? <a href="?page=register"><b>Create a free account</b></a></p>
    </form>
    <?php auth_shell('Welcome back', 'Log in to see your matches and messages.', ob_get_clean());
}

function page_register()
{
    $maxDob = date('Y-m-d', strtotime('-18 years'));
    ob_start(); ?>
    <?= google_button() ?>
    <form method="post" autocomplete="on">
      <?= csrf_field() ?><input type="hidden" name="action" value="register">
      <div class="grid g2">
        <div class="field"><label>First name</label><input type="text" name="name" maxlength="60" required value="<?= e(old('name')) ?>"></div>
        <div class="field"><label>Date of birth</label><input type="date" name="dob" required max="<?= $maxDob ?>" value="<?= e(old('dob')) ?>"></div>
      </div>
      <div class="grid g2">
        <div class="field"><label>I am a</label><select name="gender" required><?= options('gender', old('gender'), 'Select') ?></select></div>
        <div class="field"><label>Looking for</label><select name="looking_for" required><?= options('looking_for', old('looking_for'), 'Select') ?></select></div>
      </div>
      <div class="grid g2">
        <div class="field"><label>Country</label><select name="country" required><?= country_options(old('country')) ?></select></div>
        <div class="field"><label>City</label><input type="text" name="city" maxlength="80" value="<?= e(old('city')) ?>"></div>
      </div>
      <div class="field"><label>Email</label><input type="email" name="email" required value="<?= e(old('email')) ?>"></div>
      <div class="field"><label>Password</label><div class="pw"><input type="password" name="password" minlength="8" required placeholder="At least 8 characters"><button type="button" class="pw-eye" tabindex="-1"><i class="fa-regular fa-eye"></i></button></div></div>
      <label class="check mb"><input type="checkbox" name="agree" value="1" required> <span>I confirm I am 18 or older and agree to the <a href="?page=terms" target="_blank">Terms</a> and <a href="?page=privacy" target="_blank">Privacy Policy</a>.</span></label>
      <button class="btn btn-primary btn-block btn-lg">Create my account</button>
      <p class="center muted mt">Already a member? <a href="?page=login"><b>Log in</b></a></p>
    </form>
    <?php auth_shell('Join ' . site(), 'It only takes a minute. Free forever.', ob_get_clean());
}

function page_google_finish()
{
    $gp = $_SESSION['gpending'] ?? null;
    if (!$gp || $gp['exp'] < time()) redirect('?page=login');
    $maxDob = date('Y-m-d', strtotime('-18 years'));
    ob_start(); ?>
    <p class="muted center mb">Signed in with Google as <b><?= e($gp['email']) ?></b></p>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="google_finish">
      <div class="grid g2">
        <div class="field"><label>First name</label><input type="text" name="name" maxlength="60" required value="<?= e(old('name', $gp['name'])) ?>"></div>
        <div class="field"><label>Date of birth</label><input type="date" name="dob" required max="<?= $maxDob ?>" value="<?= e(old('dob')) ?>"></div>
      </div>
      <div class="grid g2">
        <div class="field"><label>I am a</label><select name="gender" required><?= options('gender', old('gender'), 'Select') ?></select></div>
        <div class="field"><label>Looking for</label><select name="looking_for" required><?= options('looking_for', old('looking_for'), 'Select') ?></select></div>
      </div>
      <div class="grid g2">
        <div class="field"><label>Country</label><select name="country" required><?= country_options(old('country')) ?></select></div>
        <div class="field"><label>City</label><input type="text" name="city" maxlength="80" value="<?= e(old('city')) ?>"></div>
      </div>
      <label class="check mb"><input type="checkbox" name="agree" value="1" required> <span>I confirm I am 18 or older and agree to the <a href="?page=terms" target="_blank">Terms</a> and <a href="?page=privacy" target="_blank">Privacy Policy</a>.</span></label>
      <button class="btn btn-primary btn-block btn-lg">Create my account</button>
    </form>
    <?php auth_shell('Almost there!', 'A few details every ' . site() . ' profile needs.', ob_get_clean());
}

/* People: everyone, as a grid with flags, distance and Smart Match — same as the app's People tab. */
function page_people()
{
    $me = me(); $id = (int)$me['id'];
    $tab = in_array($_GET['tab'] ?? '', ['foryou', 'nearby', 'online', 'new', 'verified'], true) ? $_GET['tab'] : 'foryou';
    $g = pick('looking_for', $_GET['gender'] ?? 'everyone') ?: 'everyone';
    $mn = max(18, min(99, (int)($_GET['min'] ?? 18))); $mx = max(18, min(99, (int)($_GET['max'] ?? 99)));
    if ($mn > $mx) { $t = $mn; $mn = $mx; $mx = $t; }
    $country = in_array($_GET['country'] ?? '', countries(), true) ? $_GET['country'] : '';
    $kw = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
    $radius = max(5, min(20000, (int)($_GET['radius'] ?? 100)));
    $hasLoc = $me['lat'] !== null && $me['lng'] !== null;
    $w = "u.dob IS NOT NULL" . excl_sql($id) . incog_sql($id) . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN $mn AND $mx"; $p = [];
    if ($g !== 'everyone') { $w .= " AND u.gender=?"; $p[] = $g; }
    if ($country) { $w .= " AND u.country=?"; $p[] = $country; }
    if ($kw !== '') { $w .= " AND (u.name LIKE ? OR u.city LIKE ? OR u.country LIKE ? OR u.interests LIKE ? OR u.occupation LIKE ?)"; $l = "%$kw%"; array_push($p, $l, $l, $l, $l, $l); }
    if ($tab === 'online') $w .= " AND u.last_active > NOW() - INTERVAL 5 MINUTE";
    if ($tab === 'verified') $w .= " AND u.is_verified=1";
    if ($tab === 'new') $w .= " AND u.created_at > NOW() - INTERVAL 30 DAY";
    $dsql = $hasLoc ? "(6371*ACOS(LEAST(1, COS(RADIANS(" . sprintf('%.6F', $me['lat']) . "))*COS(RADIANS(u.lat))*COS(RADIANS(u.lng)-RADIANS(" . sprintf('%.6F', $me['lng']) . "))+SIN(RADIANS(" . sprintf('%.6F', $me['lat']) . "))*SIN(RADIANS(u.lat)))))" : null;
    if ($tab === 'nearby' && $hasLoc) $w .= " AND u.lat IS NOT NULL AND $dsql <= $radius";
    $per = 24; $pg = max(1, (int)($_GET['p'] ?? 1)); $off = ($pg - 1) * $per;
    $list = []; $total = 0;
    if ($tab !== 'nearby' || $hasLoc) {
        if ($tab === 'foryou') {
            $pool = rows("SELECT u.* FROM users u WHERE $w ORDER BY u.last_active DESC LIMIT 600", $p);
            foreach ($pool as $k => $r) $pool[$k]['_rank'] = compat($me, $r, dist_km($me, $r)) + (gift_until($r['boost_until'] ?? null) || gift_until($r['spotlight_until'] ?? null) ? 25 : 0) + ($r['photo'] ? 0 : -15);
            usort($pool, function ($a, $b) { return $b['_rank'] <=> $a['_rank'] ?: strcmp((string)$b['last_active'], (string)$a['last_active']); });
            $total = count($pool); $list = array_slice($pool, $off, $per);
        } else {
            $total = (int)val("SELECT COUNT(*) FROM users u WHERE $w", $p);
            $order = $tab === 'nearby' ? "$dsql ASC" : ($tab === 'new' ? "u.created_at DESC" : "(u.boost_until > NOW() OR u.spotlight_until > NOW()) DESC, (u.photo IS NOT NULL) DESC, u.last_active DESC");
            $list = rows("SELECT u.* FROM users u WHERE $w ORDER BY $order LIMIT $per OFFSET $off", $p);
        }
    }
    $more = $off + count($list) < $total;
    $qs = ['page' => 'people', 'tab' => $tab, 'gender' => $g, 'min' => $mn, 'max' => $mx, 'country' => $country, 'q' => $kw, 'radius' => $radius];
    if (!empty($_GET['frag'])) {   // next page of cards for infinite scroll
        ob_start(); foreach ($list as $c) user_card($c, $me, '', false, true);
        json_out(['ok' => true, 'html' => ob_get_clean(), 'more' => $more]);
    }
    $tabs = ['foryou' => '✨ For you', 'nearby' => '📍 Nearby', 'online' => '🟢 Online now', 'new' => '👋 New', 'verified' => '✔ Verified'];
    $filtered = $g !== 'everyone' || $country !== '' || $mn !== 18 || $mx !== 99 || $kw !== '';
    layout_top('People', 'people');
    ?>
<main class="container page">
  <div class="page-head"><div><h1>People</h1><p>Everyone on <?= e(site()) ?>, worldwide</p></div></div>
  <?php live_strip($me); ?>
  <form class="people-bar" method="get" id="peopleForm">
    <input type="hidden" name="page" value="people"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="people-search"><i class="fa-solid fa-magnifying-glass"></i><input type="search" name="q" value="<?= e($kw) ?>" placeholder="Search name, country, city, interest…"></div>
    <div class="people-filters">
      <label><span>Sex</span><select name="gender" data-auto><?= options('looking_for', $g) ?></select></label>
      <label><span>Age</span><select name="min" data-auto><?php for ($i = 18; $i <= 99; $i++): ?><option value="<?= $i ?>"<?= $i === $mn ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?></select><em>to</em><select name="max" data-auto><?php for ($i = 18; $i <= 99; $i++): ?><option value="<?= $i ?>"<?= $i === $mx ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></label>
      <label><span>Country</span><select name="country" data-auto><?= country_options($country, 'All countries') ?></select></label>
      <?php if ($tab === 'nearby'): ?><label><span>Within</span><select name="radius" data-auto><?php foreach ([10, 25, 50, 100, 250, 500, 1000, 5000] as $r): ?><option value="<?= $r ?>"<?= $r === $radius ? ' selected' : '' ?>><?= $r ?> km</option><?php endforeach; ?></select></label><?php endif; ?>
      <?php if ($filtered): ?><a class="btn btn-ghost btn-sm" href="?page=people&tab=<?= e($tab) ?>"><i class="fa-solid fa-rotate-left"></i> Show everyone</a><?php endif; ?>
    </div>
  </form>
  <div class="people-tabs"><?php foreach ($tabs as $k => $lbl): $q2 = $qs; $q2['tab'] = $k; ?><a href="?<?= e(http_build_query($q2)) ?>" class="<?= $k === $tab ? 'active' : '' ?>"><?= $lbl ?></a><?php endforeach; ?></div>
  <?php if (!$hasLoc): ?>
  <div class="loc-banner"><i class="fa-solid fa-location-arrow"></i><span>Turn on location to see how far away people are and who is near you.</span><button type="button" class="btn btn-primary btn-sm" id="useLoc">Turn on</button></div>
  <?php endif; ?>
  <?php if ($tab === 'nearby' && !$hasLoc): empty_state('fa-location-arrow', 'See who is near you', 'Turn on location to find members close to you, sorted by distance.');
  elseif (!$list): empty_state('fa-user-group', 'No one here yet', $tab === 'online' ? 'Nobody matching your filters is online right now. Check back soon.' : 'Try fewer filters, another country or a wider age range.');
  else: ?>
  <p class="muted small mt"><?= $tab === 'foryou' ? 'Best matches for you first · ' : '' ?><?= number_format($total) ?> member<?= $total === 1 ? '' : 's' ?></p>
  <div class="ugrid" id="peopleGrid" data-next="<?= e(http_build_query($qs + ['p' => $pg + 1, 'frag' => 1])) ?>" data-more="<?= $more ? 1 : 0 ?>"><?php foreach ($list as $c) user_card($c, $me, '', false, true); ?></div>
  <div class="ugrid skel-grid" id="peopleSkel"<?= $more ? '' : ' hidden' ?>><?php for ($i = 0; $i < 4; $i++): ?><div class="skel-card"></div><?php endfor; ?></div>
  <p class="center muted mt" id="peopleEnd"<?= $more ? ' hidden' : '' ?>>You’ve seen everyone here ✨</p>
  <?php endif; ?>
</main>
    <?php
    layout_bottom('people');
}

/* This or That duel — play, wait, or see results (same as the app). */
function page_duel()
{
    $me = me();
    $d = row("SELECT * FROM duels WHERE id=? AND (a_id=? OR b_id=?)", [(int)($_GET['id'] ?? 0), $me['id'], $me['id']]);
    if (!$d) { flash('Duel not found.', 'error'); redirect('?page=messages'); }
    $oid = (int)$d['a_id'] === (int)$me['id'] ? (int)$d['b_id'] : (int)$d['a_id'];
    $o = row("SELECT * FROM users WHERE id=?", [$oid]);
    $j = duel_json($d, $me['id']); $on = $o ? $o['name'] : 'them';
    layout_top('This or That', 'messages');
    ?>
<main class="container page narrow">
  <div class="page-head"><div><h1>⚔️ This or That</h1><p>with <a href="?page=chat&id=<?= $oid ?>"><?= e($on) ?></a></p></div><a class="btn btn-ghost btn-sm" href="?page=chat&id=<?= $oid ?>"><i class="fa-solid fa-arrow-left"></i> Back to chat</a></div>
  <?php if ($j['done']): $s = (int)$j['sync'];
    $verdict = $s >= 80 ? 'Soulmates in the making 💞' : ($s >= 60 ? 'Great chemistry ✨' : ($s >= 40 ? 'Opposites attract 😉' : 'Plenty to talk about 😄')); ?>
    <div class="duel-hero"><b><?= $s ?>%</b><span>in sync</span><p><?= $verdict ?></p></div>
    <div class="duel-cols"><span>You</span><span><?= e($on) ?></span></div>
    <?php foreach ($j['pairs'] as $i => $pr): $a = $j['mine'][$i] ?? ''; $b = $j['theirs'][$i] ?? ''; ?>
      <div class="duel-row<?= $a === $b ? ' same' : '' ?>"><span><?= e($a === 'A' ? $pr[0] : $pr[1]) ?></span><span><?= e($b === 'A' ? $pr[0] : $pr[1]) ?></span><i class="fa-solid <?= $a === $b ? 'fa-heart' : 'fa-right-left' ?>"></i></div>
    <?php endforeach; ?>
    <p class="center muted mt">Talk about the ones you disagreed on — it’s the best conversation starter.</p>
  <?php elseif ($j['mine'] !== null): ?>
    <div class="card center"><div style="font-size:52px">⏳</div><h3>Your answers are locked in!</h3><p class="muted">We’ll let you know when <?= e($on) ?> has played. Then you’ll both see how in sync you are.</p></div>
    <?php foreach ($j['pairs'] as $i => $pr): $a = $j['mine'][$i] ?? ''; ?><div class="duel-row"><span><?= e($a === 'A' ? $pr[0] : $pr[1]) ?></span></div><?php endforeach; ?>
  <?php else: ?>
    <p class="muted">Answer honestly — <?= e($on) ?> can’t see your picks until you have both played.</p>
    <form method="post" class="duel-form"><?= csrf_field() ?><input type="hidden" name="action" value="duel_answer"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <?php foreach ($j['pairs'] as $i => $pr): ?>
        <div class="duel-q"><small><?= $i + 1 ?> of <?= count($j['pairs']) ?></small>
          <div class="duel-opts"><label><input type="radio" name="q<?= $i ?>" value="A" required><span><?= e($pr[0]) ?></span></label><em>or</em><label><input type="radio" name="q<?= $i ?>" value="B"><span><?= e($pr[1]) ?></span></label></div>
        </div>
      <?php endforeach; ?>
      <button class="btn btn-primary btn-block btn-lg"><i class="fa-solid fa-bolt"></i> Lock in my answers</button>
    </form>
  <?php endif; ?>
</main>
    <?php
    layout_bottom('messages');
}

function page_forgot()
{
    ob_start(); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="forgot">
      <div class="field"><label>Email</label><input type="email" name="email" required autofocus></div>
      <button class="btn btn-primary btn-block btn-lg">Send reset link</button>
      <p class="center mt"><a href="?page=login">Back to login</a></p></form>
    <?php auth_shell('Reset password', 'Enter your account email and we will send you a secure reset link.', ob_get_clean());
}

function page_reset()
{
    $tok = (string)($_GET['token'] ?? '');
    $ok = $tok && row("SELECT id FROM users WHERE reset_token=? AND reset_expires>NOW()", [hash('sha256', $tok)]);
    ob_start();
    if (!$ok) { echo '<p class="flash error">This reset link is invalid or has expired.</p><a class="btn btn-primary btn-block" href="?page=forgot">Request a new link</a>'; }
    else { ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="token" value="<?= e($tok) ?>">
      <div class="field"><label>New password</label><input type="password" name="password" minlength="8" required></div>
      <div class="field"><label>Confirm new password</label><input type="password" name="password2" minlength="8" required></div>
      <button class="btn btn-primary btn-block btn-lg">Save new password</button></form>
    <?php }
    auth_shell('Choose a new password', 'Pick a strong password you have not used before.', ob_get_clean());
}

function static_page($title, $html)
{
    layout_top($title);
    echo '<main class="container page narrow"><div class="card prose"><h1>' . e($title) . '</h1>' . $html . '</div></main>';
    layout_bottom();
}
function page_child_safety()
{
    $contact = SAFETY_CONTACT_EMAIL !== '' ? SAFETY_CONTACT_EMAIL : setting('contact_email');
    static_page('Child Safety Standards', '<p class="lead"><b>' . e(site()) . '</b> (listed on Google Play as <b>ZAVENTRA – Global Dating</b>), developed and operated by <b>TRUMPET DEVELOPERS</b>, has <b>zero tolerance for child sexual abuse and exploitation (CSAE)</b>. These standards apply to our Android app and our website.</p>
<p class="muted">Last updated: ' . date('F j, Y') . '</p>
<h3 id="prohibited"><i class="fa-solid fa-ban"></i> What is prohibited</h3>
<p>The following are strictly prohibited on ' . e(site()) . ' and lead to immediate, permanent removal:</p>
<ul class="tips">
<li>Child sexual abuse material (CSAM) of any kind — photos, videos, drawings, AI-generated or computer-generated images, or text — that sexualises anyone under 18.</li>
<li>Grooming: contacting, befriending or manipulating a minor for sexual purposes, or asking anyone to introduce or connect you with a minor.</li>
<li>Sextortion, trafficking, or any sexual exploitation, solicitation or endangerment of a child.</li>
<li>Sharing, requesting, linking to or advertising any content described above, including on other platforms.</li>
<li>Minors using the service: ' . e(site()) . ' is strictly for adults aged 18 and over.</li>
</ul>
<h3 id="prevention"><i class="fa-solid fa-shield-halved"></i> How we prevent harm</h3>
<ul class="tips">
<li><b>18+ only:</b> every member must give a date of birth showing they are at least 18 and confirm they are an adult when registering. Accounts reported or found to belong to a minor are removed.</li>
<li><b>Photo screening:</b> every photo is checked before anyone else can see it; nudity and sexual content are rejected, and members who repeatedly upload rejected photos are flagged for review.</li>
<li><b>Message protection:</b> explicit sexual messages are blocked automatically and risky messages are flagged to the reader.</li>
<li><b>Verification and moderation:</b> optional selfie verification, human moderators, and block and report tools on every profile and chat.</li>
</ul>
<h3 id="report"><i class="fa-solid fa-flag"></i> How to report a child-safety concern</h3>
<ul class="tips">
<li><b>In the app or website:</b> open the member’s profile or your chat with them, tap <b>Report</b> and choose <b>“' . e(CHILD_SAFETY_REASON) . '”</b> (or “Appears to be under 18”).</li>
<li><b>By email:</b> ' . ($contact ? '<a href="mailto:' . e($contact) . '">' . e($contact) . '</a>' : 'use the contact address in the app') . ' — include the member’s name or profile link and what you saw. Do not send or forward images of abuse; describe them instead.</li>
<li><b>If a child is in immediate danger,</b> contact your local police or emergency services first. You can also report directly to the <a href="https://report.cybertip.org/" target="_blank" rel="noopener">NCMEC CyberTipline</a> or the <a href="https://report.iwf.org.uk/" target="_blank" rel="noopener">Internet Watch Foundation</a>.</li>
</ul>
<h3 id="response"><i class="fa-solid fa-gavel"></i> How we respond</h3>
<ul class="tips">
<li>Child-safety reports are treated as urgent: the reported member’s photos are hidden immediately and our moderators are alerted.</li>
<li>When we obtain knowledge of CSAM or CSAE, we remove the content, permanently ban the accounts involved and prevent them from returning.</li>
<li>We report confirmed child sexual abuse material to the National Center for Missing &amp; Exploited Children (NCMEC) and to the relevant regional and national authorities, including law enforcement in Tanzania and in the country concerned, and we preserve the information required by law.</li>
<li>We cooperate fully with law-enforcement requests made through proper legal channels.</li>
</ul>
<h3 id="compliance"><i class="fa-solid fa-scale-balanced"></i> Legal compliance</h3>
<p>' . e(site()) . ' complies with applicable child-safety laws and regulations, and with the Google Play Child Safety Standards policy. These standards form part of our <a href="?page=terms">Terms of Service</a>.</p>
<h3 id="contact"><i class="fa-solid fa-envelope"></i> Child-safety point of contact</h3>
<p>Our designated contact for child-safety and CSAM-prevention matters is ' . ($contact ? '<a href="mailto:' . e($contact) . '">' . e($contact) . '</a>' : 'available through the contact address in the app') . ' (TRUMPET DEVELOPERS, Dar es Salaam, Tanzania).</p>');
}
function page_safety()
{
    static_page('Safety tips', '<p class="lead">Your safety matters. Most members are here for the right reasons, but please keep these tips in mind.</p>
<h3><i class="fa-solid fa-hand-holding-dollar"></i> Never send money</h3><p>Never send money, gift cards, crypto or bank details to someone you met online — no matter how convincing the story. Report anyone who asks.</p>
<h3><i class="fa-solid fa-user-shield"></i> Protect your personal information</h3><p>Keep your home address, workplace, financial details and ID documents private until you truly trust someone.</p>
<h3><i class="fa-solid fa-mug-hot"></i> Meet in public</h3><p>For first dates, meet in a busy public place, arrange your own transport and tell a friend where you are going.</p>
<h3><i class="fa-solid fa-circle-check"></i> Look for verified members</h3><p>The blue badge means a member passed our selfie check. Video-chat before meeting if you can.</p>
<h3><i class="fa-solid fa-flag"></i> Block & report</h3><p>If anyone makes you uncomfortable, use Block or Report on their profile or in the chat. Reports are confidential.</p>
<h3><i class="fa-solid fa-phone"></i> In an emergency</h3><p>If you are in danger, contact your local emergency services immediately.</p>');
}
function page_terms()
{
    static_page('Terms of Service', '<p class="muted">Last updated ' . date('F j, Y') . '. Site owners: review and adapt these terms to your local laws.</p>
<h3>1. Eligibility</h3><p>You must be at least 18 years old (or the age of majority where you live) to use ' . e(site()) . '. Accounts of minors will be removed.</p>
<h3>2. Your account</h3><p>You are responsible for the information you provide and for keeping your password secure. One account per person. Profiles must represent a real person and use your own photos.</p>
<h3>3. Acceptable use</h3><p><b>Child sexual abuse and exploitation is strictly prohibited</b> and is reported to the authorities — see our <a href="?page=child_safety">Child Safety Standards</a>. You agree not to harass, threaten, defraud or impersonate others; not to post nudity, hate speech or illegal content; not to solicit money; and not to use the service for commercial advertising or spam.</p>
<h3>4. Premium</h3><p>Premium memberships grant extra features for the period purchased. Premium is activated after payment is confirmed.</p>
<h3>5. Moderation</h3><p>We may remove content or suspend accounts that break these terms, with or without notice.</p>
<h3>6. Disclaimer</h3><p>We do not conduct criminal background checks and are not responsible for the conduct of members on or off the platform. Use good judgment and follow our Safety tips.</p>
<h3>7. Termination</h3><p>You may delete your account at any time from Settings. Deleting your account permanently removes your profile, photos, matches and messages.</p>');
}
function page_privacy()
{
    static_page('Privacy Policy', '<p class="muted">Last updated ' . date('F j, Y') . '. Site owners: review and adapt this policy to the data-protection laws that apply to you.</p>
<h3>What we collect</h3><p>Account details (name, email, date of birth, gender), profile information and photos you choose to share, messages you send, approximate location if you allow it, and basic technical data such as IP address and activity times.</p>
<h3>How we use it</h3><p>To show your profile to other members, suggest matches, deliver messages, keep the service safe, process Premium payments and send account emails.</p>
<h3>What others see</h3><p>Other members see your public profile: name, age (unless hidden), city, country, photos and profile details. Your email, exact location and date of birth are never shown. Distance is shown only if you allow it.</p>
<h3>Photos</h3><p>Uploaded photos are re-processed, which removes hidden metadata such as GPS location.</p><h3>Messages</h3><p>To protect members from scams, messages, profiles and live comments are checked automatically for phone numbers, contact details, links and spam. Blocked texts are kept for up to 60 days so our moderators can review them.</p><h3>Video calls and live streams</h3><p>To keep members safe, your device checks video calls and live streams for nudity while they happen. The video is not recorded and does not leave your device. If nudity is detected, the call or live ends, and up to 3 still images of that moment are sent to us so a moderator can check whether the account was suspended correctly. These images are encrypted, only our moderators can see them, and they are deleted once the review no longer needs them.</p>
<h3>Your choices</h3><p>You can edit your profile, hide your age, hide distance, turn off email notifications, block members, and permanently delete your account and data at any time from Settings.</p>
<h3>Contact</h3><p>' . (setting('contact_email') ? 'Questions? Email <a href="mailto:' . e(setting('contact_email')) . '">' . e(setting('contact_email')) . '</a>.' : 'Questions? Contact the site administrator.') . '</p>');
}
function page_notfound()
{
    layout_top('Page not found');
    echo '<main class="container page">';
    empty_state('fa-heart-crack', 'Page not found', "The page you're looking for doesn't exist.", '<a class="btn btn-primary" href="./">Go home</a>');
    echo '</main>';
    layout_bottom();
}

/* =====================================================================
 *  MEMBER PAGES
 * ===================================================================== */
function page_discover()
{
    $me = me(); $id = (int)$me['id'];
    $sql = "SELECT u.* FROM users u WHERE u.dob IS NOT NULL" . excl_sql($id) . gender_sql($me) . incog_sql($id)
        . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN " . (int)$me['pref_age_min'] . " AND " . (int)$me['pref_age_max']
        . " AND u.id NOT IN (SELECT to_id FROM likes WHERE from_id=$id)"
        . ($me['pref_country'] ? " AND u.country=" . db()->quote($me['pref_country']) : '')
        . " ORDER BY (u.boost_until > NOW() OR u.spotlight_until > NOW()) DESC, (u.id IN (SELECT from_id FROM likes WHERE to_id=$id AND type='super')) DESC, (u.photo IS NOT NULL) DESC, u.last_active DESC LIMIT 30";
    $cands = rows($sql);
    $prem = premium($me);
    $left = $prem ? -1 : max(0, (int)setting('free_daily_likes', 25) - likes_today($id));
    layout_top('Discover', 'discover');
    ?>
<main class="container page discover-page">
  <div class="discover-wrap">
    <aside class="discover-side">
      <div class="card">
        <h3><i class="fa-solid fa-sliders"></i> Showing</h3>
        <p><b><?= e(opts('looking_for')[$me['looking_for']]) ?></b>, ages <b><?= (int)$me['pref_age_min'] ?>–<?= (int)$me['pref_age_max'] ?></b>, <?= $me['pref_country'] ? 'in <b>' . e($me['pref_country']) . '</b>' : '<b>worldwide</b>' ?></p>
        <a href="?page=edit#prefs" class="btn btn-soft btn-sm mt-sm"><i class="fa-solid fa-pen"></i> Change preferences</a>
      </div>
      <div class="card">
        <?php if ($prem): ?>
          <h3><i class="fa-solid fa-crown gold"></i> Premium active</h3>
          <p class="muted small">Unlimited likes until <?= e(date('M j, Y', strtotime($me['premium_until']))) ?>.</p>
          <?php if ($me['boost_until'] && strtotime($me['boost_until']) > time()): ?>
            <p class="boost-on"><i class="fa-solid fa-bolt"></i> Boost active — ends in <?= max(1, (int)ceil((strtotime($me['boost_until']) - time()) / 60)) ?> min</p>
          <?php else: ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="boost"><button class="btn btn-gold btn-block"><i class="fa-solid fa-bolt"></i> Boost my profile</button></form>
          <?php endif; ?>
        <?php else: ?>
          <h3><i class="fa-solid fa-heart"></i> Likes today</h3>
          <p><b id="likesLeft"><?= $left ?></b> free likes left today</p>
          <a href="?page=premium" class="btn btn-gold btn-block mt-sm"><i class="fa-solid fa-crown"></i> Get unlimited likes</a>
        <?php endif; ?>
      </div>
      <?php if (!$me['photo']): ?><div class="card warn-card"><h3><i class="fa-solid fa-camera"></i> Add a photo</h3><p class="small">Profiles with photos get up to 10× more matches.</p><a href="?page=edit#photos" class="btn btn-primary btn-sm mt-sm">Upload photos</a></div><?php endif; ?>
    </aside>
    <section class="deck-col">
      <div class="deck" id="deck">
        <div class="deck-empty">
          <div class="empty-ico"><i class="fa-solid fa-earth-africa"></i></div>
          <h3>You've seen everyone for now</h3>
          <p class="muted">Widen your age range or country, or check back later — new members join every day.</p>
          <div class="row-gap"><a class="btn btn-primary" href="?page=edit#prefs">Adjust preferences</a><a class="btn btn-ghost" href="?page=search">Browse search</a></div>
        </div>
        <?php foreach (array_reverse($cands) as $c): $a = age($c['dob']); $d = dist_km($me, $c); ?>
        <div class="scard" data-id="<?= (int)$c['id'] ?>" style="background-image:url('<?= e(avatar($c)) ?>')">
          <div class="stamp like">LIKE</div><div class="stamp nope">NOPE</div><div class="stamp super">SUPER</div>
          <a class="sinfo" href="?page=profile&id=<?= (int)$c['id'] ?>" title="View profile"><i class="fa-solid fa-circle-info"></i></a>
          <div class="scard-info">
            <h3><?= e($c['name']) ?><?= ($a && !$c['hide_age']) ? ' <span>' . $a . '</span>' : '' ?> <?= $c['is_verified'] ? '<i class="fa-solid fa-circle-check verified"></i>' : '' ?></h3>
            <p><i class="fa-solid fa-location-dot"></i> <?= e(trim(($c['city'] ? $c['city'] . ', ' : '') . $c['country'])) ?><?= $d !== null ? ' · ' . $d . ' km away' : '' ?><?= online($c) ? ' · <span class="on-txt">Online</span>' : '' ?></p>
            <?php if ($c['relationship_goal'] || $c['occupation']): ?><div class="schips"><?= $c['relationship_goal'] ? '<span><i class="fa-solid fa-heart"></i> ' . e($c['relationship_goal']) . '</span>' : '' ?><?= $c['occupation'] ? '<span><i class="fa-solid fa-briefcase"></i> ' . e($c['occupation']) . '</span>' : '' ?></div><?php endif; ?>
            <?php $bl = $c['headline'] ?: $c['bio']; if ($bl): ?><p class="sbio"><?= e(mb_substr($bl, 0, 140)) ?><?= mb_strlen($bl) > 140 ? '…' : '' ?></p><?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="deck-actions">
        <button class="act act-no" data-swipe="pass" title="Pass (←)"><i class="fa-solid fa-xmark"></i></button>
        <button class="act act-super" data-swipe="super" title="Super Like (↑)"><i class="fa-solid fa-star"></i></button>
        <button class="act act-yes" data-swipe="like" title="Like (→)"><i class="fa-solid fa-heart"></i></button>
      </div>
      <p class="center muted small hide-sm">Tip: drag the card, or use ← → ↑ keys</p>
    </section>
  </div>
</main>
<div class="modal" id="matchModal"><div class="modal-box match-box">
  <h2 class="match-title">It's a Match!</h2>
  <p>You and <b id="mName"></b> like each other.</p>
  <div class="match-avs"><img id="mMe" alt=""><i class="fa-solid fa-heart"></i><img id="mThem" alt=""></div>
  <a id="mChat" class="btn btn-white btn-lg btn-block"><i class="fa-solid fa-comment"></i> Send a message</a>
  <button class="btn btn-link-white btn-block" data-close>Keep swiping</button>
</div></div>
<div class="modal" id="limitModal"><div class="modal-box center">
  <div class="empty-ico gold-bg"><i class="fa-solid fa-crown"></i></div>
  <h2>Want more?</h2><p class="muted mb" id="limitMsg"></p>
  <a href="?page=premium" class="btn btn-gold btn-lg btn-block">See Premium plans</a>
  <button class="btn btn-ghost btn-block mt-sm" data-close>Maybe later</button>
</div></div>
    <?php
    layout_bottom('discover');
}

function page_search()
{
    $me = me(); $id = (int)$me['id'];
    $f = [
        'gender' => pick('looking_for', $_GET['gender'] ?? $me['looking_for']) ?: 'everyone',
        'min' => max(18, min(99, (int)($_GET['min'] ?? $me['pref_age_min']))),
        'max' => max(18, min(99, (int)($_GET['max'] ?? $me['pref_age_max']))),
        'country' => in_array($_GET['country'] ?? '', countries(), true) ? $_GET['country'] : '',
        'city' => mb_substr(trim((string)($_GET['city'] ?? '')), 0, 80),
        'goal' => pick('relationship_goal', $_GET['goal'] ?? '') ?: '',
        'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60),
        'online' => !empty($_GET['online']), 'photo' => !empty($_GET['photo']), 'verified' => !empty($_GET['verified']),
        'sort' => in_array($_GET['sort'] ?? '', ['active', 'new', 'distance'], true) ? $_GET['sort'] : 'active',
    ];
    if ($f['min'] > $f['max']) { $t = $f['min']; $f['min'] = $f['max']; $f['max'] = $t; }
    $w = "u.dob IS NOT NULL" . excl_sql($id) . incog_sql($id) . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN {$f['min']} AND {$f['max']}";
    $p = [];
    if ($f['gender'] !== 'everyone') { $w .= " AND u.gender=?"; $p[] = $f['gender']; }
    if ($f['country']) { $w .= " AND u.country=?"; $p[] = $f['country']; }
    if ($f['city'] !== '') { $w .= " AND u.city LIKE ?"; $p[] = '%' . $f['city'] . '%'; }
    if ($f['goal']) { $w .= " AND u.relationship_goal=?"; $p[] = $f['goal']; }
    if ($f['q'] !== '') { $w .= " AND (u.name LIKE ? OR u.interests LIKE ? OR u.occupation LIKE ? OR u.headline LIKE ?)"; $lk = '%' . $f['q'] . '%'; array_push($p, $lk, $lk, $lk, $lk); }
    if ($f['online']) $w .= " AND u.last_active > NOW() - INTERVAL 5 MINUTE";
    if ($f['photo']) $w .= " AND u.photo IS NOT NULL";
    if ($f['verified']) $w .= " AND u.is_verified=1";
    $order = "(u.boost_until > NOW() OR u.spotlight_until > NOW()) DESC, u.last_active DESC";
    if ($f['sort'] === 'new') $order = "u.created_at DESC";
    if ($f['sort'] === 'distance' && $me['lat'] !== null) $order = "(u.lat IS NULL), POW(u.lat-" . (float)$me['lat'] . ",2)+POW((u.lng-" . (float)$me['lng'] . ")*COS(RADIANS(" . (float)$me['lat'] . ")),2) ASC";
    $total = (int)val("SELECT COUNT(*) FROM users u WHERE $w", $p);
    $per = 24; $pg = max(1, (int)($_GET['p'] ?? 1)); $off = ($pg - 1) * $per;
    $list = rows("SELECT u.* FROM users u WHERE $w ORDER BY $order LIMIT $per OFFSET $off", $p);
    layout_top('Search', 'search');
    ?>
<main class="container page">
  <div class="page-head"><div><h1>Search members</h1><p><?= number_format($total) ?> member<?= $total === 1 ? '' : 's' ?> found</p></div></div>
  <form class="card filters" method="get">
    <input type="hidden" name="page" value="search">
    <div class="filter-grid">
      <div><label>Show me</label><select name="gender"><?= options('looking_for', $f['gender']) ?></select></div>
      <div><label>Age</label><div class="range2"><input type="number" name="min" min="18" max="99" value="<?= $f['min'] ?>"><span>to</span><input type="number" name="max" min="18" max="99" value="<?= $f['max'] ?>"></div></div>
      <div><label>Country</label><select name="country"><?= country_options($f['country'], 'Anywhere') ?></select></div>
      <div><label>City</label><input type="text" name="city" value="<?= e($f['city']) ?>" placeholder="Any city"></div>
      <div><label>Looking for</label><select name="goal"><?= options('relationship_goal', $f['goal'], 'Any') ?></select></div>
      <div><label>Keyword</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Name, interest, job…"></div>
      <div><label>Sort by</label><select name="sort"><option value="active">Recently active</option><option value="new"<?= $f['sort'] === 'new' ? ' selected' : '' ?>>Newest members</option><option value="distance"<?= $f['sort'] === 'distance' ? ' selected' : '' ?>>Nearest first</option></select></div>
    </div>
    <div class="filter-foot">
      <label class="check"><input type="checkbox" name="online" value="1" <?= $f['online'] ? 'checked' : '' ?>> Online now</label>
      <label class="check"><input type="checkbox" name="photo" value="1" <?= $f['photo'] ? 'checked' : '' ?>> With photo</label>
      <label class="check"><input type="checkbox" name="verified" value="1" <?= $f['verified'] ? 'checked' : '' ?>> Verified only</label>
      <div class="ml-auto row-gap"><a href="?page=search" class="btn btn-ghost">Reset</a><button class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Search</button></div>
    </div>
  </form>
  <?php if (!$list): empty_state('fa-user-group', 'No members match these filters', 'Try a wider age range, another country, or remove some filters.'); else: ?>
  <div class="ugrid mt"><?php foreach ($list as $c) user_card($c, $me); ?></div>
  <?php $pages = (int)ceil($total / $per); if ($pages > 1): $qs = $_GET; ?>
  <div class="pager"><?php for ($i = max(1, $pg - 3); $i <= min($pages, $pg + 3); $i++): $qs['p'] = $i; ?><a href="?<?= e(http_build_query($qs)) ?>" class="<?= $i === $pg ? 'active' : '' ?>"><?= $i ?></a><?php endfor; ?></div>
  <?php endif; endif; ?>
</main>
    <?php
    layout_bottom('search');
}

/* Gift star badge and "Top gifted" tag for a member (profile pages). */
function gift_tags_html($u)
{
    $b = gift_badge($u['gift_points_total'] ?? 0);
    $out = '';
    if ($b) $out .= '<span class="gift-badge ' . $b . '">' . ['gold' => '🥇 Gold', 'silver' => '🥈 Silver', 'bronze' => '🥉 Bronze'][$b] . ' gift star</span>';
    if (gift_until($u['spotlight_until'] ?? null)) $out .= '<span class="gift-badge spot">🎁 Top gifted</span>';
    return $out === '' ? '' : '<p class="gift-tags">' . $out . '</p>';
}
function page_gifts()
{
    $u = me();
    $w = wallet_json($u);
    $rewards = array_filter(gift_rewards(), function ($r) { return $r['active']; });
    $hist = rows("SELECT * FROM coin_log WHERE user_id=? ORDER BY id DESC LIMIT 40", [$u['id']]);
    $types = gift_types(); $ids = [];
    foreach ($hist as $h) if (preg_match('/^[a-z]+:(\d+)$/', $h['ref'], $m)) $ids[] = (int)$m[1];
    $names = $ids ? array_column(rows("SELECT id, name FROM users WHERE id IN (" . implode(',', array_unique($ids)) . ")"), 'name', 'id') : [];
    $recv = rows("SELECT g.gift, COUNT(*) n FROM gifts g WHERE g.to_id=? GROUP BY g.gift ORDER BY n DESC", [$u['id']]);
    $bz = ['bronze' => (int)setting('gift_badge_bronze', '1000'), 'silver' => (int)setting('gift_badge_silver', '10000'), 'gold' => (int)setting('gift_badge_gold', '50000')];
    $next = null; foreach ($bz as $k => $v) if ($w['points_total'] < $v) { $next = [$k, $v]; break; }
    $until = function ($v) { return $v ? date('j M, H:i', strtotime($v)) : ''; };
    layout_top('Gifts'); ?>
<main class="container page gifts-page">
  <div class="page-head"><div><h1><i class="fa-solid fa-gift"></i> Gifts</h1><p class="muted">Gifts you receive in video calls and live streams give you points. Use them for boosts, Premium days and more.</p></div></div>
  <div class="gift-wallet">
    <div><b>🎁 <?= number_format($w['points']) ?></b><span>Gift points to use</span></div>
    <div><b>🪙 <?= number_format($w['coins']) ?></b><span>Coins to send gifts</span></div>
    <div class="gw-badge"><?php if ($w['badge']): ?><span class="gift-badge <?= e($w['badge']) ?>"><?= ['gold' => '🥇 Gold', 'silver' => '🥈 Silver', 'bronze' => '🥉 Bronze'][$w['badge']] ?> gift star</span><?php endif; ?>
      <?php if ($next): ?><small><?= number_format($next[1] - $w['points_total']) ?> more points for the <?= ucfirst($next[0]) ?> gift star</small><i class="gw-bar"><em style="width:<?= min(100, round(100 * $w['points_total'] / max(1, $next[1]))) ?>%"></em></i><?php endif; ?></div>
  </div>
  <?php if ($w['frame_until'] || $w['spotlight_until'] || $w['highlight_until']): ?><p class="gift-tags">
    <?= $w['frame_until'] ? '<span class="gift-badge">🖼️ Gift frame · until ' . e($until($w['frame_until'])) . '</span>' : '' ?>
    <?= $w['spotlight_until'] ? '<span class="gift-badge spot">🔦 Top gifted · until ' . e($until($w['spotlight_until'])) . '</span>' : '' ?>
    <?= $w['highlight_until'] ? '<span class="gift-badge">✨ Highlighted comments · until ' . e($until($w['highlight_until'])) . '</span>' : '' ?></p><?php endif; ?>
  <h2 class="gift-h">Use your gift points</h2>
  <div class="gift-rewards">
    <?php foreach ($rewards as $r): $can = $w['points'] >= $r['points']; ?>
      <form method="post" class="gift-reward card" onsubmit="return confirm('Use <?= (int)$r['points'] ?> gift points for <?= e(addslashes($r['name'])) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="gift_redeem"><input type="hidden" name="reward" value="<?= e($r['key']) ?>">
        <span class="gr-e"><?= $r['emoji'] ?></span><div><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['desc']) ?></small></div>
        <button class="btn <?= $can ? 'btn-primary' : 'btn-ghost' ?>"<?= $can ? '' : ' disabled title="Not enough gift points yet"' ?>>🎁 <?= number_format($r['points']) ?></button></form>
    <?php endforeach; ?>
  </div>
  <div class="card gift-app"><i class="fa-brands fa-google-play"></i><div><b>Sending gifts happens in the ZAVENTRA app</b><p class="muted">Buy coins with Google Play in the app, then tap the gift button during a video call or a live stream. Your coins and points are the same on the app and the website.</p></div></div>
  <div class="g2x">
    <div class="card"><h3>Gifts you received</h3>
      <?php if (!$recv) echo '<p class="muted">None yet. Go live or call your matches!</p>'; ?>
      <div class="gift-recv"><?php foreach ($recv as $r): $t = $types[$r['gift']] ?? null; if (!$t) continue; ?><span title="<?= e($t['name']) ?>"><?= $t['emoji'] ?><b>×<?= (int)$r['n'] ?></b></span><?php endforeach; ?></div>
    </div>
    <div class="card"><h3>History</h3>
      <?php if (!$hist) echo '<p class="muted">Nothing yet. Gifts you send and receive appear here.</p>';
      foreach ($hist as $h):
        $who = ''; $gt = null;
        if (preg_match('/^([a-z]+):(\d+)$/', $h['ref'], $m)) { $gt = $types[$m[1]] ?? null; $who = $names[(int)$m[2]] ?? 'a member'; }
        $txt = $h['kind'] === 'buy' ? 'Bought ' . number_format($h['coins']) . ' coins' : ($h['kind'] === 'gift_sent' ? 'Sent ' . ($gt ? $gt['emoji'] . ' ' . $gt['name'] : 'a gift') . ' to ' . $who
            : ($h['kind'] === 'gift_recv' ? $who . ' sent you ' . ($gt ? $gt['emoji'] . ' ' . $gt['name'] : 'a gift') : ($h['kind'] === 'redeem' ? (($rw = gift_rewards()[$h['ref']] ?? null) ? $rw['emoji'] . ' ' . $rw['name'] : 'Reward') : 'Adjusted by ' . site())));
        $amt = trim(($h['coins'] ? ($h['coins'] > 0 ? '+' : '') . number_format($h['coins']) . ' 🪙 ' : '') . ($h['points'] ? ($h['points'] > 0 ? '+' : '') . number_format($h['points']) . ' 🎁' : '')); ?>
        <div class="gift-line"><span><?= e($txt) ?><small class="muted"><?= e(ago($h['created_at'])) ?></small></span><b class="<?= $h['coins'] + $h['points'] >= 0 ? 'pos' : '' ?>"><?= e($amt) ?></b></div>
      <?php endforeach; ?>
    </div>
  </div>
  <p class="muted small center">Coins and gift points have no cash value and cannot be exchanged for money.</p>
</main>
<?php layout_bottom();
}
function page_profile()
{
    $me = me(); $uid = (int)($_GET['id'] ?? $me['id']);
    $u = row("SELECT * FROM users WHERE id=?", [$uid]);
    $self = $uid === (int)$me['id'];
    if (!$u || ($u['status'] !== 'active' && !is_admin()) || (!$self && blocked($me['id'], $uid))) {
        layout_top('Profile unavailable');
        echo '<main class="container page">'; empty_state('fa-user-slash', 'Profile unavailable', 'This member is no longer available.', '<a class="btn btn-primary" href="?page=discover">Back to Discover</a>'); echo '</main>';
        layout_bottom(); return;
    }
    if (!$self && !(premium($me) && $me['incognito'])) {
        $prev = val("SELECT created_at FROM visits WHERE visitor_id=? AND visited_id=?", [$me['id'], $uid]);
        q("INSERT INTO visits (visitor_id, visited_id) VALUES (?,?) ON DUPLICATE KEY UPDATE created_at=NOW()", [$me['id'], $uid]);
        q("UPDATE users SET profile_views=profile_views+1 WHERE id=?", [$uid]);
        if (!$prev || strtotime($prev) < time() - 86400) notify($uid, 'visit', $me['id']);
    }
    $photos = rows("SELECT * FROM photos WHERE user_id=? AND status='approved' ORDER BY (filename=?) DESC, id ASC", [$uid, (string)$u['photo']]);
    $a = age($u['dob']); $d = dist_km($me, $u);
    $myLike = $self ? null : val("SELECT type FROM likes WHERE from_id=? AND to_id=?", [$me['id'], $uid]);
    $isMatch = !$self && matched($me['id'], $uid);
    $isFav = !$self && val("SELECT 1 FROM favorites WHERE user_id=? AND fav_id=?", [$me['id'], $uid]);
    $canMsg = !$self && can_message($me, $uid);
    $fc = follow_counts($uid);
    $iFollow = !$self && is_following($me['id'], $uid);
    $followsMe = !$self && is_following($uid, $me['id']);
    $canCall = $canMsg && ($isMatch || premium($me));
    $g = opts('gender'); $lf = opts('looking_for');
    $details = array_filter([
        ['fa-venus-mars', 'Gender', $g[$u['gender']] ?? ''],
        ['fa-magnifying-glass-heart', 'Interested in', $lf[$u['looking_for']] ?? ''],
        ['fa-heart', 'Looking for', $u['relationship_goal']],
        ['fa-briefcase', 'Work', $u['occupation']],
        ['fa-graduation-cap', 'Education', $u['education']],
        ['fa-ruler-vertical', 'Height', $u['height_cm'] ? $u['height_cm'] . ' cm (' . floor($u['height_cm'] / 30.48) . "'" . round(fmod($u['height_cm'] / 2.54, 12)) . '")' : ''],
        ['fa-person', 'Body type', $u['body_type']],
        ['fa-ring', 'Relationship status', $u['marital_status']],
        ['fa-baby', 'Children', $u['children']],
        ['fa-hands-praying', 'Religion', $u['religion']],
        ['fa-smoking', 'Smoking', $u['smoking']],
        ['fa-wine-glass', 'Drinking', $u['drinking']],
        ['fa-language', 'Languages', $u['languages']],
    ], function ($x) { return (string)$x[2] !== ''; });
    layout_top($u['name']);
    ?>
<main class="container page">
  <div class="profile-grid">
    <section class="gallery card nopad">
      <div class="g-main<?= gift_until($u['frame_until'] ?? null) ? ' gift-frame' : '' ?>" id="gMain" style="background-image:url('<?= e(avatar($u)) ?>')">
        <?php if (online($u)): ?><span class="g-online"><i class="fa-solid fa-circle"></i> Online now</span><?php endif; ?>
      </div>
      <?php if (count($photos) > 1): ?><div class="g-thumbs"><?php foreach ($photos as $i => $ph): ?><button class="g-thumb<?= $i === 0 ? ' active' : '' ?>" data-src="<?= e(photo_src($u, $ph['filename'])) ?>" style="background-image:url('<?= e(photo_src($u, $ph['filename'])) ?>')"></button><?php endforeach; ?></div><?php endif; ?>
    </section>
    <section>
      <div class="card">
        <div class="p-head">
          <div>
            <h1><?= e($u['name']) ?><?= ($a && (!$u['hide_age'] || $self)) ? ', ' . $a : '' ?> <?= $u['is_verified'] ? '<i class="fa-solid fa-circle-check verified" title="Verified"></i>' : '' ?> <?= premium($u) ? '<span class="premium-badge">PREMIUM</span>' : '' ?></h1>
            <?= gift_tags_html($u) ?>
            <p class="muted"><i class="fa-solid fa-location-dot"></i> <?= e(trim(($u['city'] ? $u['city'] . ', ' : '') . $u['country'])) ?><?= $d !== null && !$self ? ' · ' . $d . ' km away' : '' ?> · <?= e(last_seen($u)) ?></p>
            <?php if ($u['headline']): ?><p class="p-headline">“<?= e($u['headline']) ?>”</p><?php endif; ?>
            <div class="p-stats">
              <a href="?page=follows&id=<?= $uid ?>&tab=followers"><b id="followersCount"><?= $fc['followers_count'] ?></b> <?= $fc['followers_count'] === 1 ? 'Follower' : 'Followers' ?></a>
              <a href="?page=follows&id=<?= $uid ?>&tab=following"><b><?= $fc['following_count'] ?></b> Following</a>
              <?php if ($followsMe): ?><span class="chip chip-soft"><i class="fa-solid fa-user-check"></i> Follows you</span><?php endif; ?>
            </div>
          </div>
        </div>
        <?php if (!$self && ($lvNow = live_now($uid))): ?>
          <a class="live-bar" href="?page=live&id=<?= (int)$lvNow['id'] ?>"><i class="fa-solid fa-tower-broadcast"></i><b><?= e($u['name']) ?> is live now</b><span>Watch <i class="fa-solid fa-chevron-right"></i></span></a>
        <?php endif; ?>
        <?php if ($self): ?>
          <div class="p-actions"><a href="?page=edit" class="btn btn-primary"><i class="fa-solid fa-pen"></i> Edit profile</a><span class="muted small"><i class="fa-regular fa-eye"></i> <?= (int)$u['profile_views'] ?> profile views</span></div>
        <?php else: ?>
          <div class="p-actions">
            <?php if ($isMatch): ?><span class="chip chip-match"><i class="fa-solid fa-heart"></i> You matched</span>
            <?php elseif ($myLike && $myLike !== 'pass'): ?><span class="chip"><i class="fa-solid fa-check"></i> You liked <?= e($u['name']) ?></span>
            <?php else: ?>
              <button class="btn btn-primary" data-like="<?= $uid ?>" data-type="like"><i class="fa-solid fa-heart"></i> Like</button>
              <button class="btn btn-soft" data-like="<?= $uid ?>" data-type="super"><i class="fa-solid fa-star"></i> Super Like</button>
            <?php endif; ?>
            <button class="btn <?= $iFollow ? 'btn-soft following' : 'btn-primary' ?>" data-follow="<?= $uid ?>" data-on="<?= $iFollow ? '1' : '0' ?>"><?= $iFollow ? '<i class="fa-solid fa-user-check"></i> Following' : '<i class="fa-solid fa-user-plus"></i> ' . ($followsMe ? 'Follow back' : 'Follow') ?></button>
            <?php if ($canMsg): ?><a class="btn btn-ghost" href="?page=chat&id=<?= $uid ?>"><i class="fa-solid fa-comment"></i> Message</a>
            <?php else: ?><a class="btn btn-ghost" href="?page=premium" title="Match first, or message anyone with Premium"><i class="fa-solid fa-lock"></i> Message</a><?php endif; ?>
            <?php if ($canCall): ?>
              <button class="btn btn-ghost icon-btn" data-call="voice" data-to="<?= $uid ?>" title="Voice call"><i class="fa-solid fa-phone"></i></button>
              <button class="btn btn-ghost icon-btn" data-call="video" data-to="<?= $uid ?>" title="Video call"><i class="fa-solid fa-video"></i></button>
            <?php elseif ($canMsg): ?>
              <a class="btn btn-ghost icon-btn" href="?page=premium" title="Calls are free with your matches. Go Premium to call anyone you can message."><i class="fa-solid fa-phone"></i></a>
              <a class="btn btn-ghost icon-btn" href="?page=premium" title="Calls are free with your matches. Go Premium to call anyone you can message."><i class="fa-solid fa-video"></i></a>
            <?php endif; ?>
            <button class="btn btn-ghost icon-btn<?= $isFav ? ' faved' : '' ?>" data-fav="<?= $uid ?>" title="Favorite"><i class="fa-<?= $isFav ? 'solid' : 'regular' ?> fa-bookmark"></i></button>
            <details class="dropdown">
              <summary class="btn btn-ghost icon-btn"><i class="fa-solid fa-ellipsis"></i></summary>
              <div class="menu">
                <button data-open="reportModal"><i class="fa-solid fa-flag"></i> Report</button>
                <form method="post" data-confirm="Block <?= e($u['name']) ?>? They won't be able to see you or message you."><?= csrf_field() ?><input type="hidden" name="action" value="block"><input type="hidden" name="id" value="<?= $uid ?>"><button><i class="fa-solid fa-ban"></i> Block</button></form>
                <?php if ($isMatch): ?><form method="post" data-confirm="Unmatch from <?= e($u['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="unmatch"><input type="hidden" name="id" value="<?= $uid ?>"><button><i class="fa-solid fa-heart-crack"></i> Unmatch</button></form><?php endif; ?>
              </div>
            </details>
          </div>
        <?php endif; ?>
      </div>
      <?php if ($u['bio']): ?><div class="card about-card"><small class="about-k">About <?= $self ? 'me' : e($u['name']) ?></small><p class="bio"><?= nl2br(e($u['bio'])) ?></p></div><?php endif; ?>
      <?php if ($details): ?><div class="card"><h3 class="sec-h"><span><i class="fa-solid fa-wand-magic-sparkles"></i></span> The basics</h3><div class="details"><?php foreach ($details as $k => $dt): ?><div class="tile t<?= $k % 8 ?><?= mb_strlen((string)$dt[2]) > 24 ? ' wide' : '' ?>"><i class="fa-solid <?= $dt[0] ?>"></i><span><small><?= e($dt[1]) ?></small><?= e($dt[2]) ?></span></div><?php endforeach; ?></div></div><?php endif; ?>
      <?php if ($u['interests']): ?><div class="card"><h3 class="sec-h"><span><i class="fa-solid fa-icons"></i></span> Interests</h3><div class="tag-wrap"><?php foreach (split_tags($u['interests']) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?></div></div><?php endif; ?>
      <?php if (is_admin() && !$self): ?><div class="card admin-inline"><h3><i class="fa-solid fa-gauge-high"></i> Admin</h3><p class="small muted"><?= e($u['email']) ?> · joined <?= e(date('M j, Y', strtotime($u['created_at']))) ?> · status <b><?= e($u['status']) ?></b> · IP <?= e($u['last_ip']) ?></p><a class="btn btn-soft btn-sm" href="?page=admin&tab=users&q=<?= urlencode($u['email']) ?>">Manage in admin</a></div><?php endif; ?>
    </section>
  </div>
</main>
<?php if (!$self): ?>
<div class="modal" id="reportModal"><div class="modal-box">
  <h2>Report <?= e($u['name']) ?></h2><p class="muted mb">Reports are confidential. <?= e($u['name']) ?> won't know who reported them.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="report"><input type="hidden" name="id" value="<?= $uid ?>">
    <div class="field"><label>Reason</label><select name="reason" required><?= options('report_reason', '', 'Choose a reason') ?></select></div>
    <div class="field"><label>Details (optional)</label><textarea name="details" maxlength="2000" placeholder="Tell us what happened"></textarea></div>
    <label class="check mb"><input type="checkbox" name="also_block" value="1" checked> Also block this member</label>
    <div class="row-gap"><button class="btn btn-danger"><i class="fa-solid fa-flag"></i> Submit report</button><button type="button" class="btn btn-ghost" data-close>Cancel</button></div>
  </form>
</div></div>
<div class="modal" id="matchModal"><div class="modal-box match-box">
  <h2 class="match-title">It's a Match!</h2><p>You and <b id="mName"></b> like each other.</p>
  <div class="match-avs"><img id="mMe" alt=""><i class="fa-solid fa-heart"></i><img id="mThem" alt=""></div>
  <a id="mChat" class="btn btn-white btn-lg btn-block"><i class="fa-solid fa-comment"></i> Send a message</a>
  <button class="btn btn-link-white btn-block" data-close>Close</button>
</div></div>
<div class="modal" id="limitModal"><div class="modal-box center"><div class="empty-ico gold-bg"><i class="fa-solid fa-crown"></i></div><h2>Want more?</h2><p class="muted mb" id="limitMsg"></p><a href="?page=premium" class="btn btn-gold btn-lg btn-block">See Premium plans</a><button class="btn btn-ghost btn-block mt-sm" data-close>Maybe later</button></div></div>
<?php endif; ?>
    <?php
    layout_bottom();
}

function page_follows()
{
    $me = me(); $mid = (int)$me['id'];
    $uid = (int)($_GET['id'] ?? $mid);
    $tab = ($_GET['tab'] ?? '') === 'following' ? 'following' : 'followers';
    $pg = max(1, (int)($_GET['p'] ?? 1)); $per = 60;
    $u = row("SELECT * FROM users WHERE id=?", [$uid]);
    $self = $uid === $mid;
    if (!$u || $u['status'] !== 'active' || (!$self && blocked($mid, $uid))) {
        layout_top('Not available');
        echo '<main class="container page">'; empty_state('fa-user-slash', 'Profile unavailable', 'This member is no longer available.', '<a class="btn btn-primary" href="?page=people">Back to People</a>'); echo '</main>';
        layout_bottom(); return;
    }
    $fc = follow_counts($uid);
    $join = $tab === 'followers' ? 'f.follower_id' : 'f.followed_id';
    $where = $tab === 'followers' ? 'f.followed_id=?' : 'f.follower_id=?';
    $list = rows("SELECT u.* FROM follows f JOIN users u ON u.id=$join WHERE $where AND u.status='active'
        AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$mid) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$mid)
        ORDER BY f.id DESC LIMIT " . ($per + 1) . " OFFSET " . (($pg - 1) * $per), [$uid]);
    $more = count($list) > $per; $list = array_slice($list, 0, $per);
    $mine = [];
    if ($list) { $in = implode(',', array_map(function ($c) { return (int)$c['id']; }, $list)); foreach (rows("SELECT followed_id FROM follows WHERE follower_id=? AND followed_id IN ($in)", [$mid]) as $r) $mine[(int)$r['followed_id']] = true; }
    $who = $self ? 'You' : $u['name'];
    layout_top(($tab === 'followers' ? 'Followers' : 'Following') . ' · ' . $u['name']);
    ?>
<main class="container page">
  <div class="page-head"><div><h1><?= e($self ? 'Your connections' : $u['name']) ?></h1><p><?= $tab === 'followers' ? e($self ? 'People who follow you.' : 'People who follow ' . $u['name'] . '.') : e($who . ($self ? ' follow' : ' follows') . ' these people.') ?></p></div>
    <a class="btn btn-ghost" href="?page=profile&id=<?= $uid ?>"><i class="fa-regular fa-user"></i> <?= $self ? 'My profile' : 'View profile' ?></a></div>
  <div class="tabs">
    <a href="?page=follows&id=<?= $uid ?>&tab=followers" class="<?= $tab === 'followers' ? 'active' : '' ?>"><i class="fa-solid fa-users"></i> Followers <span class="badge"><?= $fc['followers_count'] ?></span></a>
    <a href="?page=follows&id=<?= $uid ?>&tab=following" class="<?= $tab === 'following' ? 'active' : '' ?>"><i class="fa-solid fa-user-check"></i> Following <span class="badge"><?= $fc['following_count'] ?></span></a>
  </div>
  <?php if (!$list):
      if ($tab === 'followers') empty_state('fa-users', 'No followers yet', $self ? 'When people follow you, they show up here. A great photo and bio help.' : $u['name'] . ' has no followers yet.', $self ? '<a class="btn btn-primary" href="?page=edit">Improve my profile</a>' : '');
      else empty_state('fa-user-plus', 'Not following anyone yet', $self ? 'Tap Follow on any profile to keep up with them.' : $u['name'] . " isn't following anyone yet.", $self ? '<a class="btn btn-primary" href="?page=people">Find people</a>' : '');
  else: ?>
  <div class="ugrid mt"><?php foreach ($list as $c) {
      $cid = (int)$c['id']; $extra = '';
      if ($cid !== $mid) { $f = isset($mine[$cid]); $extra = '<div class="ucard-actions"><button class="btn ' . ($f ? 'btn-soft following' : 'btn-primary') . ' btn-sm btn-block" data-follow="' . $cid . '" data-on="' . ($f ? '1' : '0') . '">' . ($f ? '<i class="fa-solid fa-user-check"></i> Following' : '<i class="fa-solid fa-user-plus"></i> Follow') . '</button></div>'; }
      user_card($c, $me, $extra);
  } ?></div>
  <div class="row-gap mt center-row">
    <?php if ($pg > 1): ?><a class="btn btn-ghost" href="?page=follows&id=<?= $uid ?>&tab=<?= $tab ?>&p=<?= $pg - 1 ?>"><i class="fa-solid fa-arrow-left"></i> Newer</a><?php endif; ?>
    <?php if ($more): ?><a class="btn btn-ghost" href="?page=follows&id=<?= $uid ?>&tab=<?= $tab ?>&p=<?= $pg + 1 ?>">Older <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
  </div>
  <?php endif; ?>
</main>
    <?php
    layout_bottom();
}

function page_edit()
{
    $u = me();
    $photos = rows("SELECT * FROM photos WHERE user_id=? ORDER BY id ASC", [$u['id']]);
    $ver = row("SELECT * FROM verifications WHERE user_id=? ORDER BY id DESC LIMIT 1", [$u['id']]);
    $fields = ['photo' => 20, 'bio' => 15, 'headline' => 10, 'interests' => 10, 'occupation' => 8, 'relationship_goal' => 8, 'education' => 5, 'height_cm' => 5, 'languages' => 5, 'city' => 4, 'lat' => 5, 'is_verified' => 5];
    $score = 0; foreach ($fields as $k => $w) if (!empty($u[$k])) $score += $w;
    $score = min(100, $score);
    layout_top('Edit profile');
    $maxDob = date('Y-m-d', strtotime('-18 years'));
    ?>
<main class="container page">
  <div class="page-head"><div><h1>Edit your profile</h1><p>A complete profile gets far more matches.</p></div><a class="btn btn-ghost" href="?page=profile&id=<?= (int)$u['id'] ?>"><i class="fa-regular fa-eye"></i> Preview profile</a></div>
  <div class="edit-grid">
    <div>
      <div class="card" id="photos">
        <h3><i class="fa-solid fa-camera"></i> Photos <span class="muted small">(<?= count($photos) ?>/<?= MAX_PHOTOS ?>)</span></h3>
        <div class="photo-grid">
          <?php foreach ($photos as $ph): $main = $ph['filename'] === $u['photo']; ?>
          <div class="ph<?= $main ? ' main' : '' ?>" style="background-image:url('<?= e(UPLOAD_URL . rawurlencode($ph['filename'])) ?>')">
            <?php if ($main): ?><span class="ph-tag">Main</span><?php endif; ?><?php if ($ph['status'] !== 'approved'): ?><span class="ph-tag ph-pending" title="<?= e($ph['mod_note']) ?>">Under review</span><?php endif; ?>
            <div class="ph-acts">
              <?php if (!$main && $ph['status'] === 'approved'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_primary"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>"><button title="Make main photo"><i class="fa-solid fa-star"></i></button></form><?php endif; ?>
              <form method="post" data-confirm="Delete this photo?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_photo"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>"><button title="Delete"><i class="fa-solid fa-trash"></i></button></form>
            </div>
          </div>
          <?php endforeach; ?>
          <?php if (count($photos) < MAX_PHOTOS): ?>
          <form method="post" enctype="multipart/form-data" class="ph ph-add" id="uploadForm">
            <?= csrf_field() ?><input type="hidden" name="action" value="upload_photos"><input type="hidden" name="faces" id="facesField" value="">
            <label><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple id="photoInput"><i class="fa-solid fa-plus"></i><span>Add photos</span></label>
          </form>
          <?php endif; ?>
        </div>
        <p class="muted small mt-sm">Use clear photos of yourself. JPG, PNG or WEBP, up to <?= MAX_UPLOAD_MB ?> MB each. Hidden photo data like GPS location is removed automatically.</p><p class="small mt-sm shield-note"><i class="fa-solid fa-shield-halved"></i> Every photo must clearly show your face, and is screened before anyone can see it. Nudity, sexual or graphic photos are never allowed.</p>
      </div>

      <form method="post" class="card" id="basics">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_profile">
        <h3><i class="fa-regular fa-id-card"></i> The basics</h3>
        <div class="grid g2">
          <div class="field"><label>First name</label><input type="text" name="name" value="<?= e($u['name']) ?>" maxlength="60" required></div>
          <div class="field"><label>Date of birth</label><input type="date" name="dob" value="<?= e($u['dob']) ?>" max="<?= $maxDob ?>" required></div>
          <div class="field"><label>I am a</label><select name="gender"><?= options('gender', $u['gender']) ?></select></div>
          <div class="field"><label>Interested in</label><select name="looking_for"><?= options('looking_for', $u['looking_for']) ?></select></div>
          <div class="field"><label>Country</label><select name="country" required><?= country_options($u['country']) ?></select></div>
          <div class="field"><label>City</label><input type="text" name="city" value="<?= e($u['city']) ?>" maxlength="80"></div>
        </div>
        <div class="loc-row"><button type="button" class="btn btn-soft btn-sm" id="geoBtn"><i class="fa-solid fa-location-crosshairs"></i> <?= $u['lat'] !== null ? 'Update my location' : 'Use my location' ?></button><span class="muted small">Used only to show distance. Your exact location is never shown.</span></div>

        <h3 class="mt"><i class="fa-regular fa-comment"></i> About you</h3>
        <div class="field"><label>Headline</label><input type="text" name="headline" value="<?= e($u['headline']) ?>" maxlength="120" placeholder="e.g. Coffee lover, weekend hiker, looking for my partner in crime"></div>
        <div class="field"><label>Bio</label><textarea name="bio" maxlength="2000" rows="5" placeholder="Share what you love, what you're looking for, and a fun fact about you."><?= e($u['bio']) ?></textarea></div>
        <div class="field"><label>Interests <span class="muted">(comma separated)</span></label><input type="text" name="interests" id="interestsInput" value="<?= e($u['interests']) ?>" placeholder="Travel, Music, Cooking">
          <div class="suggest"><?php foreach (['Travel', 'Music', 'Movies', 'Cooking', 'Fitness', 'Reading', 'Football', 'Dancing', 'Photography', 'Art', 'Gaming', 'Nature', 'Fashion', 'Tech', 'Faith', 'Business', 'Coffee', 'Beach', 'Yoga', 'Pets'] as $s): ?><button type="button" data-tag="<?= $s ?>">+ <?= $s ?></button><?php endforeach; ?></div></div>
        <div class="field"><label>Languages <span class="muted">(comma separated)</span></label><input type="text" name="languages" value="<?= e($u['languages']) ?>" placeholder="English, Swahili, French"></div>

        <h3 class="mt"><i class="fa-solid fa-list"></i> Details</h3>
        <div class="grid g3">
          <div class="field"><label>Looking for</label><select name="relationship_goal"><?= options('relationship_goal', $u['relationship_goal'], '—') ?></select></div>
          <div class="field"><label>Work / occupation</label><input type="text" name="occupation" value="<?= e($u['occupation']) ?>" maxlength="100"></div>
          <div class="field"><label>Education</label><select name="education"><?= options('education', $u['education'], '—') ?></select></div>
          <div class="field"><label>Height (cm)</label><input type="number" name="height_cm" min="120" max="230" value="<?= e($u['height_cm']) ?>"></div>
          <div class="field"><label>Body type</label><select name="body_type"><?= options('body_type', $u['body_type'], '—') ?></select></div>
          <div class="field"><label>Relationship status</label><select name="marital_status"><?= options('marital_status', $u['marital_status'], '—') ?></select></div>
          <div class="field"><label>Children</label><select name="children"><?= options('children', $u['children'], '—') ?></select></div>
          <div class="field"><label>Religion</label><select name="religion"><?= options('religion', $u['religion'], '—') ?></select></div>
          <div class="field"><label>Smoking</label><select name="smoking"><?= options('smoking', $u['smoking'], '—') ?></select></div>
          <div class="field"><label>Drinking</label><select name="drinking"><?= options('drinking', $u['drinking'], '—') ?></select></div>
        </div>

        <h3 class="mt" id="prefs"><i class="fa-solid fa-sliders"></i> Match preferences</h3>
        <div class="grid g3">
          <div class="field"><label>Minimum age</label><input type="number" name="pref_age_min" min="18" max="99" value="<?= (int)$u['pref_age_min'] ?>"></div>
          <div class="field"><label>Maximum age</label><input type="number" name="pref_age_max" min="18" max="99" value="<?= (int)$u['pref_age_max'] ?>"></div>
          <div class="field"><label>Country</label><select name="pref_country"><?= country_options((string)$u['pref_country'], 'Worldwide') ?></select></div>
        </div>
        <button class="btn btn-primary btn-lg"><i class="fa-solid fa-floppy-disk"></i> Save profile</button>
      </form>
    </div>
    <aside>
      <div class="card">
        <h3><i class="fa-solid fa-chart-simple"></i> Profile strength</h3>
        <div class="meter"><span style="width:<?= $score ?>%"></span></div>
        <p class="muted small mt-sm"><b><?= $score ?>%</b> complete<?= $score < 100 ? ' — add more details to stand out.' : ' — looking great!' ?></p>
      </div>
      <div class="card" id="verify">
        <h3><i class="fa-solid fa-circle-check verified"></i> Get verified</h3>
        <?php if ($u['is_verified']): ?><p class="ok-txt"><i class="fa-solid fa-check"></i> Your profile is verified.</p>
        <?php elseif ($ver && $ver['status'] === 'pending'): ?><p class="muted">Your selfie is being reviewed. This usually takes less than 24 hours.</p>
        <?php else: ?>
          <?php if ($ver && $ver['status'] === 'rejected'): ?><p class="err-txt small">Your last verification was not approved. Please try again with a clear selfie.</p><?php endif; ?>
          <p class="muted small mb">Take a selfie holding up your hand with <b>two fingers (✌️)</b>. Our team compares it with your photos. The selfie is never shown on your profile and is deleted after review.</p>
          <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="request_verification">
            <input type="file" name="selfie" accept="image/*" capture="user" required class="mb">
            <button class="btn btn-soft btn-block"><i class="fa-solid fa-paper-plane"></i> Submit selfie</button></form>
        <?php endif; ?>
      </div>
      <div class="card"><h3><i class="fa-solid fa-lightbulb"></i> Profile tips</h3><ul class="tips"><li>Use a smiling, well-lit main photo.</li><li>Add 4–6 photos showing your hobbies.</li><li>Write a bio that invites a conversation.</li><li>Be honest — authenticity attracts.</li></ul></div>
    </aside>
  </div>
</main>
    <?php
    layout_bottom();
}

function page_matches()
{
    $me = me(); $id = (int)$me['id'];
    $list = rows("SELECT u.*, m.created_at AS matched_at, (SELECT COUNT(*) FROM messages x WHERE (x.sender_id=u.id AND x.receiver_id=?) OR (x.sender_id=? AND x.receiver_id=u.id)) AS msg_count
        FROM matches m JOIN users u ON u.id = IF(m.user1=?, m.user2, m.user1) WHERE (m.user1=? OR m.user2=?) AND u.status='active' ORDER BY m.id DESC", [$id, $id, $id, $id, $id]);
    layout_top('Matches', 'matches');
    ?>
<main class="container page">
  <div class="page-head"><div><h1>Your matches</h1><p><?= count($list) ?> mutual like<?= count($list) === 1 ? '' : 's' ?></p></div></div>
  <?php if (!$list): empty_state('fa-heart', 'No matches yet', 'Keep liking people you are interested in. When they like you back, they will appear here.', '<a class="btn btn-primary" href="?page=discover">Start discovering</a>');
  else: ?>
  <div class="ugrid"><?php foreach ($list as $c) {
      $extra = '<div class="ucard-actions"><a class="btn btn-primary btn-sm btn-block" href="?page=chat&id=' . (int)$c['id'] . '"><i class="fa-solid fa-comment"></i> ' . ($c['msg_count'] ? 'Chat' : 'Say hi') . '</a></div>';
      if (!$c['msg_count'] && strtotime($c['matched_at']) > time() - 172800) $extra = '<span class="new-tag">NEW</span>' . $extra;
      user_card($c, $me, $extra);
  } ?></div>
  <?php endif; ?>
</main>
    <?php
    layout_bottom('matches');
}

function page_messages()
{
    $me = me(); $id = (int)$me['id'];
    $convs = rows("SELECT u.id, u.name, u.photo, u.last_active, u.is_verified, m.body, m.kind, m.unlock_at, m.created_at AS mtime, m.sender_id, m.is_read,
        (SELECT COUNT(*) FROM messages x WHERE x.sender_id=u.id AND x.receiver_id=? AND x.is_read=0) AS unread
        FROM (SELECT IF(sender_id=?, receiver_id, sender_id) AS other, MAX(id) AS last_id FROM messages WHERE sender_id=? OR receiver_id=? GROUP BY other) c
        JOIN messages m ON m.id=c.last_id JOIN users u ON u.id=c.other
        WHERE u.status='active' AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=?) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=?)
        ORDER BY m.id DESC LIMIT 200", [$id, $id, $id, $id, $id, $id]);
    $newMatches = rows("SELECT u.* FROM matches m JOIN users u ON u.id = IF(m.user1=?, m.user2, m.user1)
        WHERE (m.user1=? OR m.user2=?) AND u.status='active' AND NOT EXISTS (SELECT 1 FROM messages x WHERE (x.sender_id=u.id AND x.receiver_id=?) OR (x.sender_id=? AND x.receiver_id=u.id))
        ORDER BY m.id DESC LIMIT 20", [$id, $id, $id, $id, $id]);
    layout_top('Messages', 'messages');
    ?>
<main class="container page narrow">
  <div class="page-head"><div><h1>Messages</h1></div></div>
  <?php if ($newMatches): ?>
  <div class="card"><h3><i class="fa-solid fa-heart"></i> New matches — say hello!</h3>
    <div class="match-strip"><?php foreach ($newMatches as $c): ?><a href="?page=chat&id=<?= (int)$c['id'] ?>"><img class="av av-lg" src="<?= e(avatar($c)) ?>" alt=""><span><?= e($c['name']) ?></span></a><?php endforeach; ?></div></div>
  <?php endif; ?>
  <?php if (!$convs): echo '<div class="card">'; empty_state('fa-comments', 'No conversations yet', 'Match with someone and send the first message — a question about their profile works wonders.', '<a class="btn btn-primary" href="?page=matches">See matches</a>'); echo '</div>';
  else: ?>
  <div class="card nopad conv-list">
    <?php foreach ($convs as $c): ?>
    <a class="conv<?= $c['unread'] ? ' unread' : '' ?>" href="?page=chat&id=<?= (int)$c['id'] ?>">
      <div class="av-wrap"><img class="av av-lg" src="<?= e(avatar($c)) ?>" alt=""><?= online($c) ? '<span class="dot-on sm"></span>' : '' ?></div>
      <div class="conv-body"><div class="conv-top"><b><?= e($c['name']) ?> <?= $c['is_verified'] ? '<i class="fa-solid fa-circle-check verified"></i>' : '' ?></b><small><?= e(ago($c['mtime'])) ?></small></div>
        <p><?= (int)$c['sender_id'] === $id ? '<span class="muted">You: </span>' : '' ?><?= e(mb_substr(msg_preview($c, $id), 0, 80)) ?></p></div>
      <?php if ($c['unread']): ?><span class="badge"><?= (int)$c['unread'] ?></span><?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
    <?php
    layout_bottom('messages');
}

/* ---------------- LIVE STREAMS ---------------- */
function live_strip($me)
{
    $lives = lives_now($me, 20); ?>
  <div class="live-strip">
    <a class="ls-item ls-go" href="<?= premium($me) ? '?page=golive' : '?page=premium' ?>"><span class="ls-ring"><i class="fa-solid fa-video"></i></span><b>Go live</b></a>
    <?php foreach ($lives as $l): ?>
      <a class="ls-item" href="?page=live&id=<?= (int)$l['id'] ?>"><span class="ls-ring on"><img src="<?= e(avatar($l)) ?>" alt=""><em>LIVE</em></span><b><?= e($l['name']) ?></b><small><i class="fa-solid fa-eye"></i> <?= (int)$l['watching'] ?></small></a>
    <?php endforeach; ?>
    <?php if (!$lives): ?><span class="ls-empty muted small">No one is live right now. Be the first!</span><?php endif; ?>
  </div>
<?php }

function page_live()
{
    $me = me(); $id = (int)($_GET['id'] ?? 0);
    if (!$id) {
        $lives = lives_now($me, 60);
        layout_top('Live', 'live'); ?>
<main class="container page">
  <div class="page-head"><div><h1>Live</h1><p>Watch, comment and send hearts — free for everyone</p></div>
    <a class="btn btn-primary" href="<?= premium($me) ? '?page=golive' : '?page=premium' ?>"><i class="fa-solid fa-video"></i> Go live</a></div>
  <?php if (!premium($me)): ?><p class="muted small mb">Going live is for members with an active subscription. Watching lives is free.</p><?php endif; ?>
  <?php if ($lives): ?>
  <div class="live-grid">
    <?php foreach ($lives as $l): ?>
      <a class="live-card" href="?page=live&id=<?= (int)$l['id'] ?>">
        <img src="<?= e(avatar($l)) ?>" alt="">
        <span class="lc-badge">LIVE</span><span class="lc-eye"><i class="fa-solid fa-eye"></i> <?= (int)$l['watching'] ?></span>
        <div class="lc-info"><b><?= e($l['name']) ?><?= $l['is_verified'] ? ' <i class="fa-solid fa-circle-check verified"></i>' : '' ?></b><?php if ($l['title'] !== ''): ?><small><?= e($l['title']) ?></small><?php endif; ?></div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php else: empty_state('fa-tower-broadcast', 'No one is live right now', 'Be the first! When someone you follow goes live, you will get a notification.', '<a class="btn btn-primary" href="' . (premium($me) ? '?page=golive' : '?page=premium') . '"><i class="fa-solid fa-video"></i> Go live</a>'); endif; ?>
</main>
<?php   layout_bottom('live'); return;
    }
    $l = row("SELECT * FROM lives WHERE id=?", [$id]);
    $h = $l ? row("SELECT * FROM users WHERE id=?", [$l['host_id']]) : null;
    if (!$l || !$h || $h['status'] !== 'active' || blocked($me['id'], $h['id'])) { flash('This live is not available.', 'error'); redirect('?page=live'); }
    if ((int)$h['id'] === (int)$me['id'] && $l['status'] === 'live') redirect('?page=golive');
    $on = $l['status'] === 'live';
    $iFollow = is_following($me['id'], $h['id']);
    layout_top($h['name'] . ' · Live', 'live'); ?>
<main class="live-page">
  <div class="live-stage" id="liveStage" data-live="<?= (int)$l['id'] ?>" data-host="<?= (int)$h['id'] ?>" data-on="<?= $on ? '1' : '0' ?>">
    <video id="lvVideo" playsinline autoplay muted></video>
    <div class="lv-blur" hidden><i class="fa-solid fa-eye-slash"></i><span>Video hidden for safety</span></div>
    <div class="lv-wait"><span class="spinner"></span><span>Connecting…</span></div>
    <div class="lv-top">
      <a class="lv-host" href="?page=profile&id=<?= (int)$h['id'] ?>"><img src="<?= e(avatar($h)) ?>" alt=""><b><?= e($h['name']) ?></b></a>
      <button class="lv-follow<?= $iFollow ? ' following' : '' ?>" data-follow="<?= (int)$h['id'] ?>" data-on="<?= $iFollow ? '1' : '0' ?>"><?= $iFollow ? '<i class="fa-solid fa-user-check"></i> Following' : '<i class="fa-solid fa-user-plus"></i> Follow' ?></button>
      <span class="lv-badge">LIVE</span><span class="lv-pill"><i class="fa-solid fa-eye"></i> <b data-lv="viewers">0</b></span><span class="lv-pill"><i class="fa-solid fa-heart"></i> <b data-lv="hearts"><?= (int)$l['hearts'] ?></b></span>
      <a class="lv-close" href="?page=live" title="Close"><i class="fa-solid fa-xmark"></i></a>
    </div>
    <?php if ($l['title'] !== ''): ?><div class="lv-title"><?= e($l['title']) ?></div><?php endif; ?>
    <button type="button" class="lv-sound" hidden><i class="fa-solid fa-volume-high"></i> Tap for sound</button>
    <div class="lv-feed" id="lvFeed"></div>
    <div class="lv-hearts" id="lvHearts"></div>
    <form class="lv-box" id="lvBox" autocomplete="off"><input maxlength="200" placeholder="Say something…"><button class="lv-send" title="Send"><i class="fa-solid fa-paper-plane"></i></button><button type="button" class="lv-gift" title="Send a gift"><i class="fa-solid fa-gift"></i></button><button type="button" class="lv-heart" title="Send a heart"><i class="fa-solid fa-heart"></i></button></form>
    <div class="lv-end"<?= $on ? ' hidden' : '' ?>><i class="fa-solid fa-tower-broadcast"></i><h3><?= $on ? '' : 'This live has ended.' ?></h3>
      <a class="btn btn-primary" href="?page=profile&id=<?= (int)$h['id'] ?>">See <?= e($h['name']) ?>’s profile</a><a class="btn btn-ghost" href="?page=live">More lives</a></div>
  </div>
</main>
<?php
    layout_bottom('live');
}

function page_golive()
{
    $me = me();
    if (!premium($me)) { flash('Going live is for members with an active subscription. Watching lives is free.', 'info'); redirect('?page=premium'); }
    layout_top('Go live', 'live'); ?>
<main class="live-page">
  <div class="live-stage studio" id="liveStudio">
    <video id="lsVideo" class="mirror" playsinline autoplay muted></video>
    <div class="lv-wait"><span class="spinner"></span><span>Starting your camera…</span></div>
    <div class="lv-top">
      <span class="lv-host"><img src="<?= e(avatar($me)) ?>" alt=""><b><?= e($me['name']) ?></b></span>
      <span class="lv-badge" hidden>LIVE</span><span class="lv-pill" hidden><i class="fa-solid fa-clock"></i> <b data-lv="clock">0:00</b></span><span class="lv-pill" hidden><i class="fa-solid fa-eye"></i> <b data-lv="viewers">0</b></span><span class="lv-pill" hidden><i class="fa-solid fa-heart"></i> <b data-lv="hearts">0</b></span>
      <a class="lv-close" href="?page=live" title="Close"><i class="fa-solid fa-xmark"></i></a>
    </div>
    <div class="lv-warn" hidden><i class="fa-solid fa-triangle-exclamation"></i> Stay dressed. Nudity stops the live and suspends your account.</div>
    <div class="ls-setup">
      <input id="lsTitle" maxlength="80" placeholder="Add a title (optional)">
      <button type="button" class="btn btn-primary btn-lg" id="lsStart" disabled><i class="fa-solid fa-tower-broadcast"></i> Start live</button>
      <p class="small">Stay dressed. Nudity stops the live and suspends the account.</p>
    </div>
    <div class="lv-feed" id="lvFeed"></div>
    <div class="lv-hearts" id="lvHearts"></div>
    <div class="ls-ctrls" hidden>
      <button type="button" class="zc-btn" data-ls="mic" title="Microphone"><i class="fa-solid fa-microphone"></i></button>
      <button type="button" class="zc-btn" data-ls="cam" title="Camera"><i class="fa-solid fa-video"></i></button>
      <button type="button" class="zc-btn zc-red" data-ls="end" title="End live"><i class="fa-solid fa-stop"></i></button>
    </div>
    <div class="lv-end" hidden><i class="fa-solid fa-tower-broadcast"></i><h3></h3><p class="lv-sum"></p><a class="btn btn-primary" href="?page=live">Back to lives</a></div>
  </div>
</main>
<?php
    layout_bottom('live');
}

function page_chat()
{
    $me = me(); $oid = (int)($_GET['id'] ?? 0);
    $o = row("SELECT * FROM users WHERE id=? AND status='active'", [$oid]);
    if (!$o || $oid === (int)$me['id'] || blocked($me['id'], $oid)) { flash('This conversation is not available.', 'error'); redirect('?page=messages'); }
    if (q("UPDATE messages SET is_read=1 WHERE sender_id=? AND receiver_id=? AND is_read=0", [$oid, $me['id']])->rowCount()) { sync_bump($oid, 'read'); sync_bump($me['id'], 'counts'); }
    $msgs = rows("SELECT * FROM (SELECT * FROM messages WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?) ORDER BY id DESC LIMIT 300) t ORDER BY id ASC", [$me['id'], $oid, $oid, $me['id']]);
    $can = can_message($me, $oid);
    $isMatch = matched($me['id'], $oid);
    $bye = goodbye_state($me['id'], $oid);
    $seen = (int)val("SELECT COALESCE(MAX(id),0) FROM messages WHERE sender_id=? AND receiver_id=? AND is_read=1", [$me['id'], $oid]);
    layout_top('Chat with ' . $o['name'], 'messages');
    ?>
<main class="chat-page">
  <div class="chat-shell">
    <header class="chat-head">
      <a href="?page=messages" class="nav-ico"><i class="fa-solid fa-arrow-left"></i></a>
      <a href="?page=profile&id=<?= $oid ?>" class="chat-user"><img class="av" src="<?= e(avatar($o)) ?>" alt=""><div><b><?= e($o['name']) ?> <?= $o['is_verified'] ? '<i class="fa-solid fa-circle-check verified"></i>' : '' ?></b><small id="chatStatus" class="<?= online($o) ? 'on-txt' : '' ?>"><?= e(last_seen($o)) ?></small></div></a>
      <?php if ($can && ($isMatch || premium($me))): ?>
      <button type="button" class="nav-ico ml-auto" data-call="voice" data-to="<?= $oid ?>" title="Voice call"><i class="fa-solid fa-phone"></i></button>
      <button type="button" class="nav-ico" data-call="video" data-to="<?= $oid ?>" title="Video call"><i class="fa-solid fa-video"></i></button>
      <?php endif; ?>
      <details class="dropdown<?= ($can && ($isMatch || premium($me))) ? '' : ' ml-auto' ?>">
        <summary class="nav-ico"><i class="fa-solid fa-ellipsis-vertical"></i></summary>
        <div class="menu">
          <a href="?page=profile&id=<?= $oid ?>"><i class="fa-regular fa-user"></i> View profile</a>
          <a href="?page=profile&id=<?= $oid ?>#report" onclick="location.href='?page=profile&id=<?= $oid ?>';return false;"><i class="fa-solid fa-flag"></i> Report</a>
          <?php if (($msgs || $isMatch) && $bye === ''): ?><button type="button" id="byeOpen"><span>💚</span> Say a kind goodbye</button><?php endif; ?>
          <?php if ($isMatch): ?><form method="post" data-confirm="Unmatch from <?= e($o['name']) ?>? Your chat will move out of matches."><?= csrf_field() ?><input type="hidden" name="action" value="unmatch"><input type="hidden" name="id" value="<?= $oid ?>"><button><i class="fa-solid fa-heart-crack"></i> Unmatch</button></form><?php endif; ?>
          <form method="post" data-confirm="Block <?= e($o['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="block"><input type="hidden" name="id" value="<?= $oid ?>"><button><i class="fa-solid fa-ban"></i> Block</button></form>
        </div>
      </details>
    </header>
    <div class="chat-box" id="chatBox" data-with="<?= $oid ?>" data-seen="<?= $seen ?>">
      <div class="chat-intro"><img class="av av-lg" src="<?= e(avatar($o)) ?>" alt=""><p><?= $isMatch ? 'You matched with <b>' . e($o['name']) . '</b>. Break the ice!' : 'Start your conversation with <b>' . e($o['name']) . '</b>.' ?></p><p class="muted small"><i class="fa-solid fa-shield-heart"></i> Never send money or share financial details.</p></div>
    </div>
    <script type="application/json" id="chatData"><?= json_encode(array_map(function ($m) use ($me) { return msg_json($m, $me['id']); }, $msgs), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <?php $left = messages_left($me); if ($can && $left === 0): ?>
    <div class="chat-locked"><i class="fa-solid fa-crown"></i> <span>You've used your free messages. Go Premium for unlimited chats and full matching.</span><a class="btn btn-primary btn-sm" href="?page=premium">Go Premium</a></div>
    <?php elseif ($can): ?>
    <?php if ($left > 0): ?><div class="muted small" style="text-align:center;padding:6px 0"><i class="fa-regular fa-envelope"></i> <?= $left ?> free message<?= $left === 1 ? '' : 's' ?> left · <a href="?page=premium">Go Premium</a> for unlimited chats</div><?php endif; ?>
    <?php if (!$msgs): ?><div class="icebreakers"><?php foreach (['Hi ' . $o['name'] . '! How is your day going? 😊', 'What is the best place you have ever travelled to?', 'Your profile made me smile — what are you passionate about?'] as $ib): ?><button type="button" data-ice="<?= e($ib) ?>"><?= e($ib) ?></button><?php endforeach; ?></div><?php endif; ?>
    <div class="capsule-chip" id="capsuleChip" hidden>⏳ <span></span> <button type="button" id="capsuleClear" aria-label="Cancel time capsule">&times;</button></div>
    <form class="chat-form" id="chatForm">
      <details class="dropdown up chat-extras"><summary class="nav-ico" title="Time capsule & duel"><i class="fa-solid fa-circle-plus"></i></summary>
        <div class="menu">
          <div class="menu-head"><b>⏳ Time capsule</b><small>Seal your message until…</small></div>
          <?php foreach ([1 => '1 day', 3 => '3 days', 7 => '1 week', 30 => '1 month', 365 => '1 year'] as $dd => $lbl): ?><button type="button" data-capsule="<?= $dd ?>" data-label="<?= $lbl ?>"><i class="fa-solid fa-lock"></i> In <?= $lbl ?></button><?php endforeach; ?>
          <hr><button type="button" id="dateStart"><span>☀️</span> Golden Hour call</button>
          <button type="button" id="duelStart" data-to="<?= $oid ?>"><span>⚔️</span> This or That duel</button>
        </div>
      </details>
      <textarea id="chatInput" rows="1" maxlength="2000" placeholder="Type a message…" required></textarea><button class="send-btn" title="Send"><i class="fa-solid fa-paper-plane"></i></button>
    </form>
    <?php elseif ($bye === 'them'): ?>
    <div class="chat-locked"><span>💚 <?= e($o['name']) ?> said a kind goodbye. We hope your next match is the one.</span><a class="btn btn-primary btn-sm" href="?page=discover">Discover</a></div>
    <?php else: ?>
    <div class="chat-locked"><i class="fa-solid fa-lock"></i> <span><?= e($o['name']) ?> only accepts messages from matches. Like their profile — if they like you back, you can chat.</span><a class="btn btn-primary btn-sm" href="?page=profile&id=<?= $oid ?>">View profile</a></div>
    <?php endif; ?>
  </div>
  <dialog class="zdlg" id="dateDlg"><h3>☀️ Golden Hour call</h3><p class="muted small">Book a call at a time when you are both awake.</p>
    <div class="date-type"><label><input type="radio" name="dtype" value="voice" checked> 📞 Voice call</label><label><input type="radio" name="dtype" value="video"> 📹 Video call</label></div>
    <div id="dateSlots" class="date-slots" data-name="<?= e($o['name']) ?>"></div><button type="button" class="btn btn-ghost btn-block" data-close>Not now</button></dialog>
  <dialog class="zdlg" id="byeDlg"><h3>💚 Say a kind goodbye</h3><p class="muted small">No ghosting: choose a message. It ends the chat kindly for both of you.</p>
    <div class="date-slots"><?php foreach (goodbye_texts() as $i => $t): ?><button type="button" data-bye="<?= $i ?>"><?= e($t) ?></button><?php endforeach; ?></div><button type="button" class="btn btn-ghost btn-block" data-close>Not now</button></dialog>
</main>
    <?php
    layout_bottom('messages');
}

function page_likes()
{
    $me = me(); $id = (int)$me['id']; $prem = premium($me);
    $tab = in_array($_GET['tab'] ?? '', ['likes', 'visitors', 'favorites', 'sent'], true) ? $_GET['tab'] : 'likes';
    $ex = " AND u.status='active' AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$id) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$id)";
    $likes = rows("SELECT u.*, l.type AS ltype FROM likes l JOIN users u ON u.id=l.from_id WHERE l.to_id=? AND l.type<>'pass' AND l.from_id NOT IN (SELECT to_id FROM likes WHERE from_id=?) $ex ORDER BY l.created_at DESC LIMIT 120", [$id, $id]);
    $counts = ['likes' => count($likes)];
    $list = [];
    if ($tab === 'likes') $list = $likes;
    elseif ($tab === 'visitors') $list = rows("SELECT u.*, v.created_at AS vtime FROM visits v JOIN users u ON u.id=v.visitor_id WHERE v.visited_id=? $ex ORDER BY v.created_at DESC LIMIT 120", [$id]);
    elseif ($tab === 'favorites') $list = rows("SELECT u.* FROM favorites f JOIN users u ON u.id=f.fav_id WHERE f.user_id=? $ex ORDER BY f.id DESC LIMIT 120", [$id]);
    else $list = rows("SELECT u.*, l.type AS ltype FROM likes l JOIN users u ON u.id=l.to_id WHERE l.from_id=? AND l.type<>'pass' $ex ORDER BY l.created_at DESC LIMIT 120", [$id]);
    $gated = !$prem && in_array($tab, ['likes', 'visitors'], true);
    layout_top('Likes', 'likes');
    ?>
<main class="container page">
  <div class="page-head"><div><h1>Likes & interest</h1><p>See who's into you.</p></div></div>
  <div class="tabs">
    <a href="?page=likes&tab=likes" class="<?= $tab === 'likes' ? 'active' : '' ?>"><i class="fa-solid fa-heart"></i> Liked me <?= $counts['likes'] ? '<span class="badge">' . $counts['likes'] . '</span>' : '' ?></a>
    <a href="?page=likes&tab=visitors" class="<?= $tab === 'visitors' ? 'active' : '' ?>"><i class="fa-regular fa-eye"></i> Visitors</a>
    <a href="?page=likes&tab=favorites" class="<?= $tab === 'favorites' ? 'active' : '' ?>"><i class="fa-regular fa-bookmark"></i> Favorites</a>
    <a href="?page=likes&tab=sent" class="<?= $tab === 'sent' ? 'active' : '' ?>"><i class="fa-regular fa-paper-plane"></i> I liked</a>
  </div>
  <?php if ($gated && $list): ?>
    <div class="upsell"><div><i class="fa-solid fa-crown"></i><div><b><?= count($list) ?> <?= $tab === 'likes' ? (count($list) === 1 ? 'person likes' : 'people like') . ' you' : (count($list) === 1 ? 'person viewed' : 'people viewed') . ' your profile' ?></b><p>Upgrade to Premium to see exactly who — and match instantly.</p></div></div><a class="btn btn-white" href="?page=premium">Reveal with Premium</a></div>
  <?php endif; ?>
  <?php if (!$list):
      $em = ['likes' => ['fa-heart', 'No new likes yet', 'Complete your profile and add great photos to attract more likes.'], 'visitors' => ['fa-eye', 'No visitors yet', 'People who view your profile will show up here.'], 'favorites' => ['fa-bookmark', 'No favorites yet', 'Tap the bookmark on any profile to save it here.'], 'sent' => ['fa-paper-plane', "You haven't liked anyone yet", 'Head to Discover and start liking profiles.']][$tab];
      empty_state($em[0], $em[1], $em[2], '<a class="btn btn-primary" href="?page=discover">Discover people</a>');
  else: ?>
  <div class="ugrid mt"><?php foreach ($list as $c) {
      $extra = '';
      if ($tab === 'likes' && !$gated) $extra = '<div class="ucard-actions"><button class="btn btn-ghost btn-sm" data-like="' . (int)$c['id'] . '" data-type="pass" data-remove="1"><i class="fa-solid fa-xmark"></i></button><button class="btn btn-primary btn-sm btn-block" data-like="' . (int)$c['id'] . '" data-type="like" data-remove="1"><i class="fa-solid fa-heart"></i> Like back</button></div>';
      if (($c['ltype'] ?? '') === 'super' && !$gated) $extra = '<span class="new-tag super-tag"><i class="fa-solid fa-star"></i> SUPER</span>' . $extra;
      if ($tab === 'visitors' && !$gated) $extra = '<div class="ucard-sub muted small"><i class="fa-regular fa-clock"></i> ' . e(ago($c['vtime'])) . '</div>';
      user_card($c, $me, $extra, $gated);
  } ?></div>
  <?php endif; ?>
</main>
<div class="modal" id="matchModal"><div class="modal-box match-box"><h2 class="match-title">It's a Match!</h2><p>You and <b id="mName"></b> like each other.</p><div class="match-avs"><img id="mMe" alt=""><i class="fa-solid fa-heart"></i><img id="mThem" alt=""></div><a id="mChat" class="btn btn-white btn-lg btn-block"><i class="fa-solid fa-comment"></i> Send a message</a><button class="btn btn-link-white btn-block" data-close>Close</button></div></div>
<div class="modal" id="limitModal"><div class="modal-box center"><div class="empty-ico gold-bg"><i class="fa-solid fa-crown"></i></div><h2>Want more?</h2><p class="muted mb" id="limitMsg"></p><a href="?page=premium" class="btn btn-gold btn-lg btn-block">See Premium plans</a><button class="btn btn-ghost btn-block mt-sm" data-close>Maybe later</button></div></div>
    <?php
    layout_bottom('likes');
}

function page_notifications()
{
    $me = me(); $prem = premium($me);
    $list = rows("SELECT n.*, u.name, u.photo, u.id AS uid, u.status AS ustatus FROM notifications n LEFT JOIN users u ON u.id=n.from_id WHERE n.user_id=? ORDER BY n.id DESC LIMIT 100", [$me['id']]);
    if (q("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0", [$me['id']])->rowCount()) sync_bump($me['id'], 'counts');
    layout_top('Notifications');
    ?>
<main class="container page narrow">
  <div class="page-head"><div><h1>Notifications</h1></div></div>
  <?php if (!$list): echo '<div class="card">'; empty_state('fa-bell', "You're all caught up", 'Likes, matches and visitors will appear here.'); echo '</div>'; else: ?>
  <div class="card nopad">
    <?php foreach ($list as $n):
        $hidden = !$prem && in_array($n['type'], ['like', 'superlike', 'visit', 'spark'], true);
        $who = $hidden ? 'Someone' : e($n['name'] ?: 'A member');
        $map = [
            'like' => ['fa-heart', 'pink', "$who liked you", $hidden ? '?page=premium' : '?page=likes'],
            'superlike' => ['fa-star', 'blue', "$who Super Liked you!", $hidden ? '?page=premium' : '?page=likes'],
            'match' => ['fa-heart', 'pink', "You matched with $who! Say hello.", '?page=chat&id=' . (int)$n['from_id']],
            'visit' => ['fa-eye', 'violet', "$who viewed your profile", $hidden ? '?page=premium' : '?page=profile&id=' . (int)$n['from_id']],
            'premium' => ['fa-crown', 'gold', 'Your Premium membership is active (' . e($n['data']) . ' added). Enjoy!', '?page=premium'],
            'payment_rejected' => ['fa-circle-xmark', 'red', 'Your payment (ref ' . e($n['data']) . ') could not be confirmed. Please contact support or try again.', '?page=premium'],
            'verified' => ['fa-circle-check', 'blue', 'Congratulations — your profile is now verified!', '?page=profile&id=' . (int)$me['id']],
            'verification_rejected' => ['fa-circle-xmark', 'red', 'Your verification selfie was not approved. Please try again.', '?page=edit#verify'],
            'admin_payment' => ['fa-money-bill-wave', 'green', "New payment from $who: " . e($n['data']), '?page=admin&tab=payments'],
            'system' => ['fa-bullhorn', 'violet', e($n['data']), '#'],
            'automatch' => ['fa-location-dot', 'pink', "📍 Auto-match! You and $who are " . e($n['data']) . " apart. Say hello!", '?page=chat&id=' . (int)$n['from_id']],
            'spark' => ['fa-bolt', 'pink', "$who replied to your Daily Spark: “" . e($n['data']) . "”", $hidden ? '?page=premium' : '?page=likes'],
            'photo_approved' => ['fa-circle-check', 'green', 'Your photo was approved and is now visible.', '?page=edit#photos'],
            'photo_rejected' => ['fa-shield-halved', 'red', 'A photo you uploaded was removed because it broke our photo rules.', '?page=edit#photos'],
            'date' => ['fa-sun', 'gold', $n['type'] === 'date' ? e(implode(' · ', date_note($n['data'], $n['name'] ?: 'A member', $me['tz_offset']))) : '', '?page=chat&id=' . (int)$n['from_id']],
            'goodbye' => ['fa-hand-holding-heart', 'pink', "💚 $who said a kind goodbye", '?page=chat&id=' . (int)$n['from_id']],
            'capsule' => ['fa-hourglass-half', 'violet', "⏳ A time capsule from $who just opened. Read it now!", '?page=chat&id=' . (int)$n['from_id']],
            'duel' => ['fa-bolt', 'pink', "⚔️ $who challenged you to This or That. Play it in the ZAVENTRA app!", '?page=chat&id=' . (int)$n['from_id']],
            'duel_done' => ['fa-bolt', 'pink', "⚔️ Your This or That results with $who are ready in the ZAVENTRA app.", '?page=chat&id=' . (int)$n['from_id']],
            'purchase' => ['fa-bag-shopping', 'gold', '✅ Your purchase is ready: ' . e($n['data']) . '.', '?page=premium#extras'],
            'gift' => ['fa-gift', 'pink', '🎁 ' . $who . ' sent you ' . e($n['data']) . '!', '?page=gifts'],
            'follow' => ['fa-user-plus', 'pink', "$who started following you 👋", '?page=profile&id=' . (int)$n['from_id']],
        ];
        $m = $map[$n['type']] ?? ['fa-bell', 'violet', e($n['data'] ?: 'Notification'), '#'];
        $showAv = $n['from_id'] && !$hidden && $n['name'];
    ?>
    <a class="notif<?= $n['is_read'] ? '' : ' unread' ?>" href="<?= $m[3] ?>">
      <?php if ($showAv): ?><img class="av av-lg" src="<?= e(avatar(['id' => $n['uid'], 'name' => $n['name'], 'photo' => $n['photo']])) ?>" alt=""><?php else: ?><span class="n-ico <?= $m[1] ?>"><i class="fa-solid <?= $hidden ? 'fa-lock' : $m[0] ?>"></i></span><?php endif; ?>
      <div><p><?= $m[2] ?></p><small class="muted"><?= e(ago($n['created_at'])) ?></small></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
    <?php
    layout_bottom();
}

function page_premium()
{
    $me = me(); $prem = premium($me);
    $plans = rows("SELECT * FROM plans WHERE active=1 ORDER BY sort, price");
    $pays = rows("SELECT p.*, COALESCE(pl.name, CONCAT('Extra: ', p.item)) AS plan_name FROM payments p LEFT JOIN plans pl ON pl.id=p.plan_id WHERE p.user_id=? ORDER BY p.id DESC LIMIT 20", [$me['id']]);
    $shop = shop_items();
    $methods = array_filter(array_map('trim', explode(',', setting('payment_methods', 'Mobile Money'))));
    layout_top('Premium');
    ?>
<main class="container page">
  <div class="premium-hero">
    <i class="fa-solid fa-crown"></i>
    <h1><?= e(site()) ?> Premium</h1>
    <p><?= $prem ? 'Your Premium is active until <b>' . e(date('F j, Y', strtotime($me['premium_until']))) . '</b>. Extending adds time to your current membership.' : 'Get noticed, see who likes you, and connect without limits.' ?></p>
  </div>
  <div class="perks">
    <?php foreach ([['fa-infinity', 'Unlimited likes'], ['fa-eye', 'See who liked you'], ['fa-user-clock', 'See your visitors'], ['fa-comment-dots', 'Message without matching'], ['fa-star', '5 Super Likes a day'], ['fa-bolt', 'Daily profile Boost'], ['fa-user-secret', 'Incognito browsing'], ['fa-crown', 'Premium badge']] as $pk): ?>
      <div class="perk"><i class="fa-solid <?= $pk[0] ?>"></i><span><?= e($pk[1]) ?></span></div>
    <?php endforeach; ?>
  </div>
  <div class="plans mt">
    <?php foreach ($plans as $i => $p): $pop = count($plans) > 1 && $i === 1; ?>
    <div class="plan<?= $pop ? ' popular' : '' ?>"><?= $pop ? '<span class="pop-tag">Best value</span>' : '' ?>
      <h3><?= e($p['name']) ?></h3>
      <div class="price"><small><?= e($p['currency']) ?></small> <?= e(number_format((float)$p['price'], 2)) ?></div>
      <p class="muted small"><?= (int)$p['days'] ?> days · <?= e($p['currency']) ?> <?= number_format($p['price'] / max(1, $p['days']) * 30, 2) ?>/month</p>
      <ul><?php foreach (array_filter(array_map('trim', explode("\n", (string)$p['features']))) as $ft): ?><li><i class="fa-solid fa-check"></i> <?= e($ft) ?></li><?php endforeach; ?></ul>
      <button class="btn <?= $pop ? 'btn-primary' : 'btn-ghost' ?> btn-block" data-open="payModal" data-plan="<?= (int)$p['id'] ?>" data-plan-label="<?= e($p['name'] . ' — ' . $p['currency'] . ' ' . number_format((float)$p['price'], 2)) ?>"><?= $prem ? 'Extend' : 'Choose' ?> <?= e($p['name']) ?></button>
    </div>
    <?php endforeach; ?>
  </div>
  <h2 class="mt" id="extras">Extras</h2>
  <p class="muted">One-time purchases — no subscription needed.
    You have <b><?= (int)$me['credit_boosts'] ?></b> Boost<?= (int)$me['credit_boosts'] === 1 ? '' : 's' ?>, <b><?= (int)$me['credit_supers'] ?></b> extra Super Like<?= (int)$me['credit_supers'] === 1 ? '' : 's' ?> and <b><?= (int)$me['credit_messages'] ?></b> extra messages.</p>
  <div class="shop-grid">
    <?php $icons = ['verified' => 'fa-circle-check', 'bolt' => 'fa-bolt', 'star' => 'fa-star', 'chat' => 'fa-comment-dots'];
    foreach ($shop as $it): $own = $it['key'] === 'verified' && ($me['is_verified'] || $me['verify_paid'] || $prem); ?>
    <div class="shop-item">
      <div class="shop-ico"><i class="fa-solid <?= $icons[$it['icon']] ?? 'fa-gift' ?>"></i></div>
      <h3><?= e($it['name']) ?></h3>
      <div class="price"><small><?= e($it['currency']) ?></small> <?= number_format($it['price'], 2) ?></div>
      <p class="muted small"><?= e($it['desc']) ?></p>
      <?php if ($own): ?>
        <?= $me['is_verified'] ? '<span class="status s-approved">You are verified</span>' : '<a class="btn btn-primary btn-block" href="?page=edit#verify"><i class="fa-solid fa-camera"></i> Send your selfie</a>' ?>
      <?php else: ?>
        <button class="btn btn-ghost btn-block" data-open="itemModal" data-item="<?= e($it['key']) ?>" data-item-label="<?= e($it['name'] . ' — ' . $it['currency'] . ' ' . number_format($it['price'], 2)) ?>">Buy</button>
      <?php endif; ?>
      <?php if (in_array($it['key'], ['boost', 'boost5'], true) && $it['key'] === 'boost' && ((int)$me['credit_boosts'] > 0 || $prem)): ?>
        <form method="post" class="mt-sm"><?= csrf_field() ?><input type="hidden" name="action" value="boost"><button class="btn btn-primary btn-block btn-sm"><i class="fa-solid fa-bolt"></i> Use a Boost now</button></form>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php if ($pays): ?>
  <div class="card mt"><h3><i class="fa-solid fa-receipt"></i> Your payments</h3>
    <div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Plan</th><th>Amount</th><th>Method</th><th>Reference</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($pays as $p): ?><tr><td><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td><td><?= e($p['plan_name'] ?: '—') ?></td><td><?= e($p['currency'] . ' ' . number_format((float)$p['amount'], 2)) ?></td><td><?= e($p['method']) ?></td><td><code><?= e($p['reference']) ?></code></td><td><span class="status s-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
  <?php endif; ?>
</main>
<div class="modal" id="payModal"><div class="modal-box">
  <h2><i class="fa-solid fa-crown gold"></i> Complete your upgrade</h2>
  <p class="muted" id="payPlanLabel"></p>
  <div class="pay-instr"><?= nl2br(e(setting('payment_instructions'))) ?></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="buy_plan"><input type="hidden" name="plan_id" id="payPlanId">
    <div class="field"><label>Payment method</label><select name="method" required><?php foreach ($methods as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Transaction reference / ID</label><input type="text" name="reference" required minlength="4" maxlength="120" placeholder="e.g. QK72HD91XZ"></div>
    <div class="row-gap"><button class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Submit payment</button><button type="button" class="btn btn-ghost" data-close>Cancel</button></div>
  </form>
</div></div>
<div class="modal" id="itemModal"><div class="modal-box">
  <h2><i class="fa-solid fa-bag-shopping gold"></i> Buy an extra</h2>
  <p class="muted" id="itemLabel"></p>
  <div class="pay-instr"><?= nl2br(e(setting('payment_instructions'))) ?></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="buy_item"><input type="hidden" name="item" id="itemKey">
    <div class="field"><label>Payment method</label><select name="method" required><?php foreach ($methods as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Transaction reference / ID</label><input type="text" name="reference" required minlength="4" maxlength="120" placeholder="e.g. QK72HD91XZ"></div>
    <div class="row-gap"><button class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Submit payment</button><button type="button" class="btn btn-ghost" data-close>Cancel</button></div>
  </form>
</div></div>
<script>document.querySelectorAll('[data-item]').forEach(function(b){b.addEventListener('click',function(){document.getElementById('itemKey').value=b.dataset.item;document.getElementById('itemLabel').textContent=b.dataset.itemLabel;});});</script>
    <?php
    layout_bottom();
}

function page_settings()
{
    $u = me(); $prem = premium($u);
    $blocked = rows("SELECT u.id, u.name, u.photo FROM blocks b JOIN users u ON u.id=b.blocked_id WHERE b.blocker_id=? ORDER BY b.id DESC", [$u['id']]);
    $tog = function ($name, $label, $help, $on, $dis = false) { return '<div class="switch-row"><div><b>' . $label . '</b><small>' . $help . '</small></div><label class="toggle"><input type="checkbox" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . ($dis ? ' disabled' : '') . '><span></span></label></div>'; };
    layout_top('Settings');
    ?>
<main class="container page narrow">
  <div class="card mb"><h3><i class="fa-solid fa-circle-half-stroke"></i> Appearance</h3><p class="muted small">Light, dark, ✨ Glow, or follow your device.</p>
    <div class="row-gap"><label class="check"><input type="radio" name="zv-theme" value="system"> System</label><label class="check"><input type="radio" name="zv-theme" value="light"> Light</label><label class="check"><input type="radio" name="zv-theme" value="dark"> Dark</label><label class="check"><input type="radio" name="zv-theme" value="glow"> ✨ Glow</label></div></div>
  <?php if (web_push_ready()): ?><div class="card mb" id="pushCard"><h3><i class="fa-solid fa-bell"></i> Notifications in this browser</h3>
    <p class="muted small" data-push-state>Checking…</p>
    <div class="row-gap"><button type="button" class="btn btn-primary btn-sm" data-push-on hidden><i class="fa-solid fa-bell"></i> Turn on</button><button type="button" class="btn btn-sm" data-push-test hidden>Send me a test</button><button type="button" class="btn btn-sm" data-push-off hidden>Turn off in this browser</button></div></div><?php endif; ?>
  <div class="page-head"><div><h1>Settings & privacy</h1></div></div>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save_privacy">
    <h3><i class="fa-solid fa-user-shield"></i> Privacy</h3>
    <?= $tog('hide_age', 'Hide my age', 'Your age will not be shown on your profile.', $u['hide_age']) ?>
    <?= $tog('show_distance', 'Show distance', 'Let others see roughly how far away you are.', $u['show_distance']) ?>
    <?= $tog('incognito', 'Incognito mode <span class="premium-badge">PREMIUM</span>', 'Only people you like can see you. Browse profiles without appearing in their visitors.', $u['incognito'] && $prem, !$prem) ?>
    <?= $tog('soul_first', 'Soul First mode', 'Your photos stay blurred until you and the other person have each sent 3 messages.', $u['soul_first']) ?>
    <?= $tog('public_profile', 'Visible to visitors', 'Let people browsing the app before signing up see your profile.', $u['public_profile']) ?>
    <div class="switch-row"><div><b>Who can message me</b><small>Everyone, or only people you have matched with.</small></div>
      <select name="msg_privacy" style="width:auto"><option value="everyone">Everyone</option><option value="matches"<?= $u['msg_privacy'] === 'matches' ? ' selected' : '' ?>>Only matches</option></select></div>
    <h3 class="mt"><i class="fa-solid fa-envelope"></i> Notifications</h3>
    <?= $tog('email_notify', 'Email notifications', 'Get an email for new matches and messages while you are away.', $u['email_notify']) ?>
    <button class="btn btn-primary mt">Save privacy settings</button>
  </form>

  <div class="grid g2 mt">
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="change_password">
      <h3><i class="fa-solid fa-key"></i> Change password</h3>
      <div class="field"><label>Current password</label><input type="password" name="current" required></div>
      <div class="field"><label>New password</label><input type="password" name="new" minlength="8" required></div>
      <div class="field"><label>Confirm new password</label><input type="password" name="new2" minlength="8" required></div>
      <button class="btn btn-soft">Update password</button>
    </form>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="change_email">
      <h3><i class="fa-solid fa-at"></i> Email address</h3>
      <div class="field"><label>Email</label><input type="email" name="email" value="<?= e($u['email']) ?>" required></div>
      <div class="field"><label>Confirm with password</label><input type="password" name="password" required></div>
      <button class="btn btn-soft">Update email</button>
    </form>
  </div>

  <div class="card mt" id="blocked">
    <h3><i class="fa-solid fa-ban"></i> Blocked members</h3>
    <?php if (!$blocked): ?><p class="muted">You haven't blocked anyone.</p><?php else: foreach ($blocked as $b): ?>
      <div class="list-row"><img class="av" src="<?= e(avatar($b)) ?>" alt=""><b><?= e($b['name']) ?></b><form method="post" class="ml-auto"><?= csrf_field() ?><input type="hidden" name="action" value="unblock"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="btn btn-ghost btn-sm">Unblock</button></form></div>
    <?php endforeach; endif; ?>
  </div>

  <form method="post" class="card mt danger-zone" id="danger" data-confirm="This permanently deletes your profile, photos, matches and messages. This cannot be undone. Continue?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_account">
    <h3><i class="fa-solid fa-triangle-exclamation"></i> Delete account</h3>
    <p class="muted small mb">Permanently delete your account and all your data.</p>
    <div class="row-gap"><input type="password" name="password" placeholder="Enter your password" required style="max-width:260px"><button class="btn btn-danger">Delete my account</button></div>
  </form>
</main>
    <?php
    layout_bottom();
}

/* =====================================================================
 *  ADMIN
 * ===================================================================== */
function page_admin()
{
    $tab = in_array($_GET['tab'] ?? '', ['dashboard', 'users', 'reports', 'verifications', 'payments', 'photos', 'plans', 'insights', 'safety', 'settings'], true) ? $_GET['tab'] : 'dashboard';
    $cnt = [
        'reports' => (int)val("SELECT COUNT(*) FROM reports WHERE status='open'"),
        'verifications' => (int)val("SELECT COUNT(*) FROM verifications WHERE status='pending'"),
        'payments' => (int)val("SELECT COUNT(*) FROM payments WHERE status='pending'"),
        'photos' => (int)val("SELECT COUNT(*) FROM photos WHERE status='pending'"),
    ];
    $tabs = ['dashboard' => ['fa-gauge-high', 'Dashboard'], 'users' => ['fa-users', 'Members'], 'reports' => ['fa-flag', 'Reports'], 'verifications' => ['fa-circle-check', 'Verifications'], 'payments' => ['fa-money-bill-wave', 'Payments'], 'photos' => ['fa-images', 'Photos'], 'plans' => ['fa-crown', 'Plans'], 'insights' => ['fa-chart-line', 'Insights'], 'safety' => ['fa-shield-halved', 'Safety'], 'settings' => ['fa-gear', 'Settings']];
    $cnt['insights'] = (int)val("SELECT COUNT(*) FROM app_errors WHERE last_seen > NOW() - INTERVAL 1 DAY");
    layout_top('Admin');
    $btn = function ($action, $id, $op, $label, $cls = 'btn-ghost', $confirm = '', $extra = '') {
        return '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . (int)$id . '"><input type="hidden" name="op" value="' . $op . '">' . $extra . '<button class="btn btn-sm ' . $cls . '">' . $label . '</button></form>';
    };
    ?>
<main class="container page admin">
  <div class="page-head"><div><h1><i class="fa-solid fa-gauge-high"></i> Admin panel</h1><p><?= e(site()) ?> control center</p></div><?php if (is_file(__DIR__ . '/admin.php')): ?><a class="btn btn-primary" href="admin.php"><i class="fa-solid fa-up-right-from-square"></i> Open full admin panel</a><?php endif; ?></div>
  <div class="tabs admin-tabs"><?php foreach ($tabs as $k => $t): ?><a href="?page=admin&tab=<?= $k ?>" class="<?= $tab === $k ? 'active' : '' ?>"><i class="fa-solid <?= $t[0] ?>"></i> <?= $t[1] ?><?= !empty($cnt[$k]) ? ' <span class="badge">' . $cnt[$k] . '</span>' : '' ?></a><?php endforeach; ?></div>
<?php
    if ($tab === 'dashboard') {
        $s = [
            ['fa-users', 'Total members', (int)val("SELECT COUNT(*) FROM users")],
            ['fa-user-plus', 'New today', (int)val("SELECT COUNT(*) FROM users WHERE created_at>=CURDATE()")],
            ['fa-signal', 'Online now', (int)val("SELECT COUNT(*) FROM users WHERE last_active > NOW() - INTERVAL 5 MINUTE")],
            ['fa-crown', 'Premium members', (int)val("SELECT COUNT(*) FROM users WHERE premium_until>NOW()")],
            ['fa-heart', 'Matches', (int)val("SELECT COUNT(*) FROM matches")],
            ['fa-comment', 'Messages', (int)val("SELECT COUNT(*) FROM messages")],
            ['fa-thumbs-up', 'Likes sent', (int)val("SELECT COUNT(*) FROM likes WHERE type<>'pass'")],
            ['fa-circle-check', 'Verified', (int)val("SELECT COUNT(*) FROM users WHERE is_verified=1")],
        ];
        $rev = rows("SELECT currency, SUM(amount) t FROM payments WHERE status='approved' GROUP BY currency");
        $recent = rows("SELECT * FROM users ORDER BY id DESC LIMIT 8");
        $byCountry = rows("SELECT country, COUNT(*) c FROM users WHERE country IS NOT NULL GROUP BY country ORDER BY c DESC LIMIT 8");
        $gender = rows("SELECT gender, COUNT(*) c FROM users GROUP BY gender");
        ?>
  <div class="stat-grid"><?php foreach ($s as $x): ?><div class="stat"><i class="fa-solid <?= $x[0] ?>"></i><div><b><?= number_format($x[2]) ?></b><span><?= $x[1] ?></span></div></div><?php endforeach; ?></div>
  <div class="grid g3 mt">
    <div class="card"><h3><i class="fa-solid fa-sack-dollar"></i> Revenue (approved)</h3><?php if (!$rev) echo '<p class="muted">No approved payments yet.</p>'; foreach ($rev as $r): ?><p class="big-num"><?= e($r['currency']) ?> <?= number_format((float)$r['t'], 2) ?></p><?php endforeach; ?>
      <p class="small mt-sm"><a href="?page=admin&tab=payments"><?= $cnt['payments'] ?> pending payment(s)</a> · <a href="?page=admin&tab=reports"><?= $cnt['reports'] ?> open report(s)</a> · <a href="?page=admin&tab=verifications"><?= $cnt['verifications'] ?> verification(s)</a></p></div>
    <div class="card"><h3><i class="fa-solid fa-earth-africa"></i> Top countries</h3><?php foreach ($byCountry as $c): ?><div class="bar-row"><span><?= e($c['country']) ?></span><b><?= (int)$c['c'] ?></b></div><?php endforeach; ?></div>
    <div class="card"><h3><i class="fa-solid fa-venus-mars"></i> Gender split</h3><?php foreach ($gender as $g): ?><div class="bar-row"><span><?= e(opts('gender')[$g['gender']] ?? $g['gender']) ?></span><b><?= (int)$g['c'] ?></b></div><?php endforeach; ?></div>
  </div>
  <div class="card mt"><h3><i class="fa-solid fa-user-plus"></i> Newest members</h3><div class="table-wrap"><table class="table"><tbody><?php foreach ($recent as $r): ?><tr><td><img class="av av-sm" src="<?= e(avatar($r)) ?>" alt=""></td><td><a href="?page=profile&id=<?= (int)$r['id'] ?>"><b><?= e($r['name']) ?></b></a><br><small class="muted"><?= e($r['email']) ?></small></td><td><?= e($r['country']) ?></td><td><?= e(ago($r['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php
    } elseif ($tab === 'users') {
        $qq = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
        $fl = in_array($_GET['f'] ?? '', ['banned', 'suspended', 'premium', 'verified', 'admin', 'online'], true) ? $_GET['f'] : '';
        $w = "1"; $p = [];
        if ($qq !== '') { $w .= " AND (name LIKE ? OR email LIKE ? OR country LIKE ? OR city LIKE ?)"; $l = "%$qq%"; $p = [$l, $l, $l, $l]; if (ctype_digit($qq)) { $w = "id=?"; $p = [(int)$qq]; } }
        if ($fl === 'banned') $w .= " AND status='banned'";
        if ($fl === 'suspended') $w .= " AND status='suspended'";
        if ($fl === 'premium') $w .= " AND premium_until>NOW()";
        if ($fl === 'verified') $w .= " AND is_verified=1";
        if ($fl === 'admin') $w .= " AND role='admin'";
        if ($fl === 'online') $w .= " AND last_active > NOW() - INTERVAL 5 MINUTE";
        $total = (int)val("SELECT COUNT(*) FROM users WHERE $w", $p);
        $per = 30; $pg = max(1, (int)($_GET['p'] ?? 1));
        $list = rows("SELECT * FROM users WHERE $w ORDER BY id DESC LIMIT $per OFFSET " . (($pg - 1) * $per), $p);
        ?>
  <form class="card filters-inline" method="get"><input type="hidden" name="page" value="admin"><input type="hidden" name="tab" value="users">
    <input type="search" name="q" value="<?= e($qq) ?>" placeholder="Search by name, email, country, city or ID">
    <select name="f"><option value="">All members</option><?php foreach (['online' => 'Online now', 'premium' => 'Premium', 'verified' => 'Verified', 'suspended' => 'Suspended', 'banned' => 'Banned', 'admin' => 'Admins'] as $k => $v): ?><option value="<?= $k ?>"<?= $fl === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary">Filter</button><span class="muted small"><?= number_format($total) ?> found</span></form>
  <div class="card nopad mt"><div class="table-wrap"><table class="table">
    <thead><tr><th></th><th>Member</th><th>Info</th><th>Status</th><th>Joined / active</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($list as $r): $prem = premium($r); ?>
    <tr>
      <td><img class="av" src="<?= e(avatar($r)) ?>" alt=""></td>
      <td><a href="?page=profile&id=<?= (int)$r['id'] ?>"><b><?= e($r['name']) ?></b></a> <?= $r['is_verified'] ? '<i class="fa-solid fa-circle-check verified"></i>' : '' ?><br><small class="muted">#<?= (int)$r['id'] ?> · <?= e($r['email']) ?></small></td>
      <td><small><?= e(opts('gender')[$r['gender']] ?? '') ?>, <?= (int)age($r['dob']) ?><br><?= e($r['country']) ?></small></td>
      <td><span class="status s-<?= e($r['status']) ?>"><?= e($r['status']) ?></span><?= $r['role'] === 'admin' ? ' <span class="status s-admin">admin</span>' : '' ?><?= $prem ? '<br><small class="gold">Premium → ' . e(date('M j, Y', strtotime($r['premium_until']))) . '</small>' : '' ?></td>
      <td><small><?= e(date('M j, Y', strtotime($r['created_at']))) ?><br><?= e(last_seen($r)) ?></small></td>
      <td class="acts">
        <?= $r['status'] === 'active' ? $btn('admin_user', $r['id'], 'ban', '<i class="fa-solid fa-ban"></i> Ban', 'btn-danger', 'Ban ' . $r['name'] . '?')
            : ($r['status'] === 'suspended' ? $btn('admin_user', $r['id'], 'unban', '<i class="fa-solid fa-rotate-left"></i> Restore', 'btn-ok', 'Restore ' . $r['name'] . '\'s account?') : $btn('admin_user', $r['id'], 'unban', 'Unban', 'btn-ok')) ?>
        <?= $r['is_verified'] ? $btn('admin_user', $r['id'], 'unverify', 'Unverify') : $btn('admin_user', $r['id'], 'verify', '<i class="fa-solid fa-circle-check"></i> Verify') ?>
        <?= $btn('admin_user', $r['id'], 'premium', '<i class="fa-solid fa-crown"></i> +Premium', 'btn-soft', '', '<input type="number" name="days" value="30" min="1" max="3650" class="mini-input" title="Days">') ?>
        <?= $prem ? $btn('admin_user', $r['id'], 'revoke_premium', 'Revoke', 'btn-ghost', 'Revoke Premium?') : '' ?>
        <?= $r['role'] === 'admin' ? $btn('admin_user', $r['id'], 'remove_admin', 'Remove admin', 'btn-ghost', 'Remove admin rights?') : $btn('admin_user', $r['id'], 'make_admin', 'Make admin', 'btn-ghost', 'Give ' . $r['name'] . ' full admin rights?') ?>
        <?= $btn('admin_user', $r['id'], 'delete', '<i class="fa-solid fa-trash"></i>', 'btn-danger', 'Permanently delete ' . $r['name'] . ' and all their data?') ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
  <?php $pages = (int)ceil($total / $per); if ($pages > 1): $qs = $_GET; ?><div class="pager"><?php for ($i = max(1, $pg - 4); $i <= min($pages, $pg + 4); $i++): $qs['p'] = $i; ?><a href="?<?= e(http_build_query($qs)) ?>" class="<?= $i === $pg ? 'active' : '' ?>"><?= $i ?></a><?php endfor; ?></div><?php endif; ?>
<?php
    } elseif ($tab === 'reports') {
        $st = ($_GET['s'] ?? 'open') === 'all' ? '' : "WHERE r.status='open'";
        $list = rows("SELECT r.*, a.name AS rname, b.name AS dname, b.status AS dstatus, b.photo AS dphoto, b.id AS did FROM reports r LEFT JOIN users a ON a.id=r.reporter_id LEFT JOIN users b ON b.id=r.reported_id $st ORDER BY (r.reason IN (" . db()->quote(CHILD_SAFETY_REASON) . ", 'Appears to be under 18')) DESC, r.id DESC LIMIT 200");
        ?>
  <p class="mb"><a href="?page=admin&tab=reports" class="<?= $st ? 'b' : '' ?>">Open</a> · <a href="?page=admin&tab=reports&s=all">All reports</a></p>
  <?php if (!$list) { empty_state('fa-flag', 'No open reports', 'Great — the community is behaving.'); } else { ?>
  <div class="card nopad"><div class="table-wrap"><table class="table"><thead><tr><th>Reported member</th><th>Reason</th><th>Reported by</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($list as $r): ?>
    <tr><td><?php if ($r['did']): ?><a href="?page=profile&id=<?= (int)$r['did'] ?>"><img class="av av-sm" src="<?= e(avatar(['id' => $r['did'], 'name' => $r['dname'], 'photo' => $r['dphoto']])) ?>" alt=""> <b><?= e($r['dname']) ?></b></a> <small class="muted">(<?= e($r['dstatus']) ?>)</small><?php else: ?><span class="muted">Deleted</span><?php endif; ?></td>
      <td><?= in_array($r['reason'], [CHILD_SAFETY_REASON, 'Appears to be under 18'], true) ? '<span class="status s-banned">URGENT</span> ' : '' ?><b><?= e($r['reason'] === AUTO_NUDITY_REASON && strpos((string)$r['details'], 'in a live stream') !== false ? 'Nudity in a live stream (auto-detected)' : $r['reason']) ?></b><?= $r['details'] ? '<br><small class="muted">' . nl2br(e($r['details'])) . '</small>' : '' ?><?php $evc = (int)val("SELECT COUNT(*) FROM evidence WHERE report_id=?", [$r['id']]); if ($evc): ?><br><a class="btn btn-sm btn-ghost" href="admin.php?tab=reports&amp;f=all" target="_blank"><i class="fa-solid fa-camera"></i> <?= $evc ?> snapshot<?= $evc === 1 ? '' : 's' ?> — view in admin.php</a><?php endif; ?></td>
      <td><?= e($r['rname'] ?: '—') ?></td><td><small><?= e(date('M j, Y H:i', strtotime($r['created_at']))) ?></small></td>
      <td><span class="status s-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
      <td class="acts"><?php if ($r['status'] === 'open'): ?><?= $btn('admin_report', $r['id'], 'ban', 'Ban member', 'btn-danger', 'Ban this member?') ?><?= $btn('admin_report', $r['id'], 'resolve', 'Resolve', 'btn-ok') ?><?= $btn('admin_report', $r['id'], 'dismiss', 'Dismiss') ?><?php if ($r['reason'] === AUTO_NUDITY_REASON && in_array($r['dstatus'], ['banned', 'suspended'], true)): ?><?= $btn('admin_report', $r['id'], 'unban', 'Unban (false alarm)', 'btn-soft', 'Restore this member\'s account?') ?><?php endif; ?><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
  <?php }
    } elseif ($tab === 'verifications') {
        $list = rows("SELECT v.*, u.name, u.photo, u.id AS uid, u.verify_paid FROM verifications v JOIN users u ON u.id=v.user_id WHERE v.status='pending' ORDER BY u.verify_paid DESC, v.id ASC");
        if (!$list) { empty_state('fa-circle-check', 'No pending verifications', 'New selfie submissions will appear here.'); }
        else { ?>
  <div class="verif-grid"><?php foreach ($list as $v): $ph = rows("SELECT filename FROM photos WHERE user_id=? LIMIT 4", [$v['uid']]); ?>
    <div class="card"><h3><a href="?page=profile&id=<?= (int)$v['uid'] ?>"><?= e($v['name']) ?></a> <?= $v['verify_paid'] ? '<span class="premium-badge">PAID · FAST TRACK</span>' : '' ?> <small class="muted"><?= e(ago($v['created_at'])) ?></small></h3>
      <div class="verif-imgs"><div><small>Selfie</small><img src="<?= e(UPLOAD_URL . rawurlencode((string)$v['filename'])) ?>" alt="selfie"></div><div><small>Profile photos</small><div class="mini-ph"><?php if (!$ph) echo '<span class="muted small">No photos</span>'; foreach ($ph as $p): ?><img src="<?= e(UPLOAD_URL . rawurlencode($p['filename'])) ?>" alt=""><?php endforeach; ?></div></div></div>
      <div class="row-gap mt-sm"><?= $btn('admin_verification', $v['id'], 'approve', '<i class="fa-solid fa-check"></i> Approve', 'btn-ok') ?><?= $btn('admin_verification', $v['id'], 'reject', 'Reject', 'btn-danger') ?></div></div>
  <?php endforeach; ?></div>
  <?php }
    } elseif ($tab === 'payments') {
        $st = ($_GET['s'] ?? 'pending') === 'all' ? '' : "WHERE p.status='pending'";
        $list = rows("SELECT p.*, u.name, u.email, COALESCE(pl.name, CONCAT('Extra: ', p.item)) AS plan_name, pl.days FROM payments p LEFT JOIN users u ON u.id=p.user_id LEFT JOIN plans pl ON pl.id=p.plan_id $st ORDER BY p.id DESC LIMIT 300");
        ?>
  <p class="mb"><a href="?page=admin&tab=payments">Pending</a> · <a href="?page=admin&tab=payments&s=all">All payments</a></p>
  <?php if (!$list) { empty_state('fa-money-bill-wave', 'No pending payments', 'Payment submissions from members appear here for confirmation.'); } else { ?>
  <div class="card nopad"><div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Member</th><th>Plan</th><th>Amount</th><th>Method</th><th>Reference</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($list as $p): ?>
    <tr><td><small><?= e(date('M j, Y H:i', strtotime($p['created_at']))) ?></small></td><td><?= $p['name'] ? '<a href="?page=profile&id=' . (int)$p['user_id'] . '">' . e($p['name']) . '</a><br><small class="muted">' . e($p['email']) . '</small>' : '<span class="muted">Deleted user</span>' ?></td>
      <td><?= e($p['plan_name'] ?: '—') ?><br><small class="muted"><?= (int)$p['days'] ?> days</small></td><td><b><?= e($p['currency'] . ' ' . number_format((float)$p['amount'], 2)) ?></b></td><td><?= e($p['method']) ?></td><td><code><?= e($p['reference']) ?></code></td>
      <td><span class="status s-<?= e($p['status']) ?>"><?= e($p['status']) ?></span></td>
      <td class="acts"><?php if ($p['status'] === 'pending' && $p['name']): ?><?= $btn('admin_payment', $p['id'], 'approve', '<i class="fa-solid fa-check"></i> Approve', 'btn-ok', 'Confirm you received ' . $p['currency'] . ' ' . $p['amount'] . ' (ref ' . $p['reference'] . ')?') ?><?= $btn('admin_payment', $p['id'], 'reject', 'Reject', 'btn-danger', 'Reject this payment?') ?><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
  <?php }
    } elseif ($tab === 'photos') {
        $pg = max(1, (int)($_GET['p'] ?? 1));
        $list = rows("SELECT p.*, u.name FROM photos p JOIN users u ON u.id=p.user_id WHERE p.status='approved' ORDER BY p.id DESC LIMIT 48 OFFSET " . (($pg - 1) * 48));
        $queue = rows("SELECT p.*, u.name, u.mod_strikes FROM photos p JOIN users u ON u.id=p.user_id WHERE p.status='pending' ORDER BY p.id ASC LIMIT 60");
        ?>
  <div class="card mb"><h3><i class="fa-solid fa-shield-halved"></i> Photo review queue <span class="badge"><?= count($queue) ?></span></h3>
    <p class="muted small mb">AI moderation: <b><?= e(MODERATION_PROVIDER) ?></b>. Photos here are hidden from everyone until you approve them. Reject anything with nudity, sexual or graphic content.</p>
    <?php if (!$queue): ?><p class="ok-txt"><i class="fa-solid fa-check"></i> Nothing waiting for review.</p><?php else: ?>
    <div class="admin-photos"><?php foreach ($queue as $p): ?><div class="aph aph-pending" style="background-image:url('<?= e(UPLOAD_URL . rawurlencode($p['filename'])) ?>')"><div class="aph-bar" style="flex-wrap:wrap;gap:4px"><a href="?page=profile&id=<?= (int)$p['user_id'] ?>"><?= e($p['name']) ?><?= $p['mod_strikes'] ? ' ⚠' . (int)$p['mod_strikes'] : '' ?></a><span><?= $btn('admin_photo_review', $p['id'], 'approve', '<i class="fa-solid fa-check"></i>', 'btn-ok') ?><?= $btn('admin_photo_review', $p['id'], 'reject', '<i class="fa-solid fa-xmark"></i>', 'btn-danger', 'Reject and delete this photo?') ?></span></div></div><?php endforeach; ?></div>
    <?php endif; ?></div>
  <p class="muted mb">Published photos, newest first. Remove anything that breaks the rules.</p>
  <div class="admin-photos"><?php foreach ($list as $p): ?><div class="aph" style="background-image:url('<?= e(UPLOAD_URL . rawurlencode($p['filename'])) ?>')"><div class="aph-bar"><a href="?page=profile&id=<?= (int)$p['user_id'] ?>"><?= e($p['name']) ?></a><?= $btn('admin_photo_delete', $p['id'], 'x', '<i class="fa-solid fa-trash"></i>', 'btn-danger', 'Delete this photo?') ?></div></div><?php endforeach; ?></div>
  <div class="pager"><?php if ($pg > 1): ?><a href="?page=admin&tab=photos&p=<?= $pg - 1 ?>">← Newer</a><?php endif; ?><?php if (count($list) === 48): ?><a href="?page=admin&tab=photos&p=<?= $pg + 1 ?>">Older →</a><?php endif; ?></div>
<?php
    } elseif ($tab === 'plans') {
        $plans = rows("SELECT * FROM plans ORDER BY sort, price");
        $plans[] = ['id' => 0, 'google_product_id' => '', 'name' => '', 'days' => 30, 'price' => '0.00', 'currency' => setting('currency', 'USD'), 'features' => '', 'active' => 1, 'sort' => count($plans) + 1];
        ?>
  <div class="grid g3"><?php foreach ($plans as $p): ?>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="admin_plan_save"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <h3><?= $p['id'] ? '<i class="fa-solid fa-crown gold"></i> ' . e($p['name']) : '<i class="fa-solid fa-plus"></i> New plan' ?></h3>
      <div class="field"><label>Name</label><input type="text" name="name" value="<?= e($p['name']) ?>" required></div>
      <div class="grid g3"><div class="field"><label>Days</label><input type="number" name="days" min="1" value="<?= (int)$p['days'] ?>"></div><div class="field"><label>Price</label><input type="number" step="0.01" min="0" name="price" value="<?= e($p['price']) ?>"></div><div class="field"><label>Currency</label><input type="text" name="currency" maxlength="8" value="<?= e($p['currency']) ?>"></div></div>
      <div class="field"><label>Google Play product ID (app subscription)</label><input type="text" name="google_product_id" value="<?= e($p['google_product_id'] ?? '') ?>" placeholder="zaventra_premium_1m"></div>
      <div class="field"><label>Features (one per line)</label><textarea name="features" rows="5"><?= e($p['features']) ?></textarea></div>
      <div class="grid g2"><div class="field"><label>Sort order</label><input type="number" name="sort" value="<?= (int)$p['sort'] ?>"></div><div class="field"><label>&nbsp;</label><label class="check"><input type="checkbox" name="active" value="1" <?= $p['active'] ? 'checked' : '' ?>> Active</label></div></div>
      <div class="row-gap"><button class="btn btn-primary btn-sm">Save</button></div>
    </form>
  <?php endforeach; ?></div>
  <?php foreach ($plans as $p) if ($p['id']) echo ''; ?>
  <div class="card mt"><h3>Delete a plan</h3><div class="row-gap"><?php foreach ($plans as $p) if ($p['id']) echo $btn('admin_plan_delete', $p['id'], 'x', '<i class="fa-solid fa-trash"></i> ' . e($p['name']), 'btn-danger', 'Delete plan ' . $p['name'] . '?'); ?></div></div>
<?php
    } elseif ($tab === 'insights') {
        $d = max(1, min(90, (int)($_GET['days'] ?? 7)));
        $since = "NOW() - INTERVAL $d DAY";
        $calls = row("SELECT COUNT(*) total, SUM(status='ended' AND duration>0) answered, SUM(status IN ('missed','cancelled')) missed, SUM(status='rejected') rejected,
            SUM(type='video') video, COALESCE(SUM(duration),0) secs, COALESCE(AVG(NULLIF(duration,0)),0) avgsecs FROM calls WHERE status<>'busy' AND created_at > $since");
        $dau = (int)val("SELECT COUNT(DISTINCT COALESCE(user_id, device)) FROM app_events WHERE created_at > NOW() - INTERVAL 1 DAY");
        $active = (int)val("SELECT COUNT(DISTINCT COALESCE(user_id, device)) FROM app_events WHERE created_at > $since");
        $evs = rows("SELECT name, COUNT(*) c, COUNT(DISTINCT COALESCE(user_id, device)) u FROM app_events WHERE created_at > $since GROUP BY name ORDER BY c DESC LIMIT 25");
        $daily = rows("SELECT DATE(created_at) d, COUNT(DISTINCT COALESCE(user_id, device)) u FROM app_events WHERE created_at > $since GROUP BY DATE(created_at) ORDER BY d");
        $errs = rows("SELECT * FROM app_errors ORDER BY last_seen DESC LIMIT 40");
        $langs = rows("SELECT lang, COUNT(*) c FROM users WHERE lang IS NOT NULL GROUP BY lang ORDER BY c DESC LIMIT 12");
        $trCount = (int)val("SELECT COUNT(DISTINCT lang) FROM users WHERE lang IS NOT NULL");
        $maxU = max(1, max(array_merge([1], array_map(function ($x) { return (int)$x['u']; }, $daily))));
        $fmt = function ($s) { $s = (int)$s; return $s >= 3600 ? floor($s / 3600) . 'h ' . floor($s % 3600 / 60) . 'm' : floor($s / 60) . 'm ' . ($s % 60) . 's'; };
        ?>
  <p class="mb">Period: <?php foreach ([1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days'] as $k => $l): ?><a href="?page=admin&tab=insights&days=<?= $k ?>" class="<?= $d === $k ? 'btn btn-sm' : '' ?>"><?= $l ?></a> · <?php endforeach; ?></p>
  <div class="stat-grid">
    <div class="stat"><i class="fa-solid fa-mobile-screen"></i><div><b><?= number_format($dau) ?></b><span>App users today</span></div></div>
    <div class="stat"><i class="fa-solid fa-users"></i><div><b><?= number_format($active) ?></b><span>App users (<?= $d ?> d)</span></div></div>
    <div class="stat"><i class="fa-solid fa-phone"></i><div><b><?= number_format((int)$calls['total']) ?></b><span>Calls · <?= (int)$calls['video'] ?> video</span></div></div>
    <div class="stat"><i class="fa-solid fa-phone-volume"></i><div><b><?= (int)$calls['total'] ? round(100 * (int)$calls['answered'] / (int)$calls['total']) : 0 ?>%</b><span>Answered · <?= (int)$calls['missed'] ?> missed · <?= (int)$calls['rejected'] ?> declined</span></div></div>
    <div class="stat"><i class="fa-solid fa-stopwatch"></i><div><b><?= $fmt($calls['secs']) ?></b><span>Talk time · avg <?= $fmt($calls['avgsecs']) ?></span></div></div>
    <div class="stat"><i class="fa-solid fa-bug"></i><div><b><?= (int)val("SELECT COALESCE(SUM(count),0) FROM app_errors WHERE last_seen > $since") ?></b><span>Errors (<?= $d ?> d)</span></div></div>
    <div class="stat"><i class="fa-solid fa-language"></i><div><b><?= $trCount ?></b><span>Languages in use</span></div></div>
  </div>
  <div class="grid g2 mt">
    <div class="card"><h3><i class="fa-solid fa-chart-column"></i> Daily app users</h3><?php if (!$daily) echo '<p class="muted">No app activity yet.</p>'; foreach ($daily as $x): ?>
      <div class="bar-row"><span><?= e(date('D j M', strtotime($x['d']))) ?></span><span style="flex:1;margin:0 10px;height:8px;border-radius:8px;background:var(--line);overflow:hidden"><i style="display:block;height:100%;width:<?= round(100 * (int)$x['u'] / $maxU) ?>%;background:var(--grad)"></i></span><b><?= (int)$x['u'] ?></b></div><?php endforeach; ?></div>
    <div class="card"><h3><i class="fa-solid fa-hand-pointer"></i> Top actions & screens</h3><?php if (!$evs) echo '<p class="muted">No events yet.</p>'; foreach ($evs as $x): ?>
      <div class="bar-row"><span><?= e(str_replace('_', ' ', $x['name'])) ?></span><b><?= number_format((int)$x['c']) ?> <span class="muted small">· <?= (int)$x['u'] ?> users</span></b></div><?php endforeach; ?></div>
  </div>
  <div class="card mt"><h3><i class="fa-solid fa-language"></i> Member languages</h3><?php if (!$langs) echo '<p class="muted">Everyone uses English so far.</p>'; foreach ($langs as $x): ?><div class="bar-row"><span><?= e(strtoupper($x['lang'])) ?></span><b><?= (int)$x['c'] ?></b></div><?php endforeach; ?>
    <p class="small muted mt-sm">The app's translations are built into the app — no translation service or extra cost.</p></div>
  <div class="card mt"><div class="row-between"><h3><i class="fa-solid fa-bug"></i> Crashes & errors</h3><?php if ($errs): ?><?= $btn('admin_errors', 0, 'clear', '<i class="fa-solid fa-broom"></i> Clear all', 'btn-ghost', 'Clear all error reports?') ?><?php endif; ?></div>
    <?php if (!$errs) echo '<p class="muted">No errors reported. 🎉</p>'; foreach ($errs as $x): ?>
    <details class="mt-sm"><summary><b><?= e($x['message']) ?></b> <span class="badge"><?= (int)$x['count'] ?>×</span> <span class="small muted"><?= e($x['kind']) ?> · v<?= e($x['app_version'] ?: '?') ?> · <?= e($x['os'] ?: '') ?> <?= e($x['device'] ?: '') ?> · last <?= e(ago($x['last_seen'] ?: $x['first_seen'])) ?></span></summary>
      <pre style="white-space:pre-wrap;font-size:12px;max-height:260px;overflow:auto;background:var(--bg);padding:10px;border-radius:12px"><?= e($x['stack']) ?></pre>
      <?= $btn('admin_errors', $x['id'], 'resolve', 'Mark fixed', 'btn-ghost') ?></details>
    <?php endforeach; ?></div>
<?php
    } elseif ($tab === 'safety') {
        $S = safety_settings();
        $exCount = (int)val("SELECT COUNT(*) FROM safety_hashes");
        $auto30 = (int)val("SELECT COUNT(*) FROM reports WHERE reason=? AND created_at > NOW() - INTERVAL 30 DAY", [AUTO_NUDITY_REASON]);
        $suspNow = (int)val("SELECT COUNT(*) FROM users WHERE status='suspended'");
        $ex = rows("SELECT s.*, u.name AS admin FROM safety_hashes s LEFT JOIN users u ON u.id=s.added_by ORDER BY s.id DESC LIMIT 60");
        $catName = ['nudity' => 'Nudity', 'sexual_act' => 'Sexual act', 'genitals' => 'Genitals', 'breasts' => 'Breasts', 'buttocks' => 'Buttocks', 'stomach' => 'Stomach', 'other' => 'Other'];
        $sel = function ($k, $v) use ($S) { return (string)$S[$k] === (string)$v ? ' selected' : ''; }; ?>
  <div class="stat-grid"><?php foreach ([['fa-fingerprint', 'Example fingerprints', $exCount], ['fa-video-slash', 'Automatic actions (30 days)', $auto30], ['fa-user-clock', 'Suspended now', $suspNow]] as $x): ?><div class="stat"><i class="fa-solid <?= $x[0] ?>"></i><div><b><?= number_format($x[2]) ?></b><span><?= $x[1] ?></span></div></div><?php endforeach; ?></div>
  <div class="grid g2 mt">
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="admin_safety">
      <h3><i class="fa-solid fa-video"></i> Video call rules</h3>
      <p class="muted small mb">Checked on each phone by two free, open-source AI models (open_nsfw and NudeNet). Video stays on the phone. Only when nudity ends a call or live, up to 3 flagged frames are sent for review — see them in admin.php → Reports.</p>
      <div class="field"><label>How strict</label><select name="safety_sensitivity">
        <option value="relaxed"<?= $sel('sensitivity', 'relaxed') ?>>Relaxed — fewer false alarms</option>
        <option value="normal"<?= $sel('sensitivity', 'normal') ?>>Normal (recommended)</option>
        <option value="strict"<?= $sel('sensitivity', 'strict') ?>>Strict — catches more, more false alarms</option></select></div>
      <div class="field"><label>Bare stomach or bare chest on camera</label><select name="safety_belly">
        <option value="suspend"<?= $sel('belly', 'suspend') ?>>End the call and suspend the account</option>
        <option value="blur"<?= $sel('belly', 'blur') ?>>Blur that video until covered (no suspension)</option></select></div>
      <p class="small mb"><i class="fa-solid fa-user-lock"></i> <b>Nudity in a video call or live stream suspends the account with no end date.</b> It stays suspended until you restore it: <a href="?page=admin&tab=users&f=suspended">Members → Suspended → Restore</a>, or <i>Unban (false alarm)</i> on its report.</p>
      <p class="muted small mb">Always treated as nudity: exposed breasts, genitals, buttocks and anus, and sexual content. Exposed or covered, a face and clothed upper body are fine.</p>
      <button class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save rules</button>
    </form>
    <form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="admin_safety_add">
      <h3><i class="fa-solid fa-fingerprint"></i> Teach the system with examples</h3>
      <p class="muted small mb">Upload nudity or sexual images that should never appear on <?= e(site()) ?>. Each picture is turned into a fingerprint and <b>deleted immediately — it is never stored</b>. From then on, profile photos that match are refused everywhere, and the app checks video-call frames against them too.</p>
      <div class="flash error mb"><i class="fa-solid fa-triangle-exclamation"></i> <b>Never upload images of anyone under 18.</b> Child sexual abuse material must not be copied or shared — report it to the police or the Internet Watch Foundation (report.iwf.org.uk), then delete it.</div>
      <div class="field"><label>Images (JPG, PNG or WEBP, many at once)</label><input type="file" name="examples[]" accept="image/*" multiple required></div>
      <div class="field"><label>What they show</label><select name="category"><?php foreach ($catName as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Note (optional)</label><input type="text" name="note" maxlength="160" placeholder="e.g. images sent by a reported member"></div>
      <button class="btn btn-primary"><i class="fa-solid fa-upload"></i> Add examples</button>
    </form>
  </div>
  <div class="card mt">
    <div class="page-head" style="margin-bottom:10px"><h3><i class="fa-solid fa-list"></i> Example fingerprints (latest 60 of <?= $exCount ?>)</h3>
      <?php if ($exCount): ?><?= $btn('admin_safety_delete', 0, 'clear', 'Remove all', 'btn-danger', 'Remove every example fingerprint?') ?><?php endif; ?></div>
    <?php if (!$ex): ?><p class="muted">No examples yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><tr><th>Fingerprint</th><th>Shows</th><th>Note</th><th>Added</th><th></th></tr>
    <?php foreach ($ex as $x): ?><tr><td><code><?= e($x['hash']) ?></code></td><td><?= e($catName[$x['category']] ?? $x['category']) ?></td><td><?= e($x['note'] ?? '') ?></td><td><?= e(($x['admin'] ?? '') . ' · ' . date('j M Y', strtotime($x['created_at']))) ?></td>
      <td class="acts"><?= $btn('admin_safety_delete', $x['id'], 'delete', 'Remove') ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
  </div>
<?php
    } elseif ($tab === 'settings') { ?>
  <div class="grid g2">
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="admin_settings">
      <h3><i class="fa-solid fa-gear"></i> General</h3>
      <div class="field"><label>Site name</label><input type="text" name="site_name" value="<?= e(setting('site_name')) ?>"></div>
      <div class="field"><label>Tagline</label><input type="text" name="tagline" value="<?= e(setting('tagline')) ?>"></div>
      <div class="field"><label>Contact / support email</label><input type="email" name="contact_email" value="<?= e(setting('contact_email')) ?>"></div>
      <div class="grid g3">
        <div class="field"><label>Free likes / day</label><input type="number" min="0" name="free_daily_likes" value="<?= e(setting('free_daily_likes')) ?>"></div>
        <div class="field"><label>Free Super Likes / day</label><input type="number" min="0" name="free_daily_supers" value="<?= e(setting('free_daily_supers')) ?>"></div>
        <div class="field"><label>Premium Super Likes / day</label><input type="number" min="0" name="premium_daily_supers" value="<?= e(setting('premium_daily_supers')) ?>"></div>
      </div>
      <div class="grid g2">
        <div class="field"><label>Free new chats / day</label><input type="number" min="0" name="free_daily_new_chats" value="<?= e(setting('free_daily_new_chats', '20')) ?>"></div>
        <div class="field"><label>Free messages before Premium (0 = unlimited)</label><input type="number" min="0" name="free_message_limit" value="<?= e(setting('free_message_limit', '4')) ?>"></div>
        <div class="field"><label>Verification needs the paid badge (or Premium)</label><select name="verify_requires_payment"><option value="1"<?= setting('verify_requires_payment', '1') === '1' ? ' selected' : '' ?>>Yes</option><option value="0"<?= setting('verify_requires_payment', '1') === '1' ? '' : ' selected' ?>>No — verification is free</option></select></div>
        <?php foreach (shop_items() as $it): ?><div class="field"><label>Website price: <?= e($it['name']) ?> (USD; app prices are set in Play Console)</label><input type="number" step="0.01" min="0" name="shop_price_<?= e($it['key']) ?>" value="<?= e(number_format($it['price'], 2, '.', '')) ?>"></div><?php endforeach; ?>
        <div class="field"><label>Auto-matches nearby / day</label><input type="number" min="0" name="auto_match_daily_limit" value="<?= e(setting('auto_match_daily_limit', '5')) ?>"></div>
      </div>
      <p class="muted small mb">Set any limit to 0 for unlimited. App Premium is sold through Google Play; the payment details below are for the website only.</p>
      <div class="field"><label>Default currency (new plans)</label><input type="text" name="currency" maxlength="8" value="<?= e(setting('currency')) ?>"></div>
      <h3 class="mt"><i class="fa-solid fa-credit-card"></i> Payments</h3>
      <div class="field"><label>Payment methods (comma separated)</label><input type="text" name="payment_methods" value="<?= e(setting('payment_methods')) ?>"></div>
      <div class="field"><label>Payment instructions shown to members</label><textarea name="payment_instructions" rows="8"><?= e(setting('payment_instructions')) ?></textarea></div>
      <label class="check mb"><input type="checkbox" name="allow_registration" value="1" <?= setting('allow_registration', '1') === '1' ? 'checked' : '' ?>> Allow new registrations</label>
      <button class="btn btn-primary">Save settings</button>
    </form>
    <div>
      <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="admin_broadcast">
        <h3><i class="fa-solid fa-bullhorn"></i> Send announcement</h3>
        <p class="muted small mb">Delivers a notification to every active member.</p>
        <div class="field"><textarea name="message" maxlength="250" rows="3" required placeholder="e.g. Happy Valentine's week! Enjoy 20% off Premium."></textarea></div>
        <button class="btn btn-soft" onclick="return confirm('Send to all members?')">Send to all</button>
      </form>
      <div class="card"><h3><i class="fa-solid fa-server"></i> System</h3>
        <div class="bar-row"><span>PHP version</span><b><?= e(PHP_VERSION) ?></b></div>
        <div class="bar-row"><span>GD image library</span><b><?= function_exists('imagecreatetruecolor') ? 'Yes' : 'No' ?></b></div>
        <div class="bar-row"><span>Uploads folder writable</span><b><?= is_writable(UPLOAD_DIR) ? 'Yes' : 'No — set uploads/ to 755' ?></b></div>
        <div class="bar-row"><span>Database schema</span><b>v<?= e(SCHEMA_REV) ?> (auto)</b></div>
        <div class="bar-row"><span>HTTPS</span><b><?= $GLOBALS['IS_HTTPS'] ? 'Yes' : 'No — enable SSL in cPanel' ?></b></div>
      </div>
    </div>
  </div>
<?php } ?>
</main>
    <?php
    layout_bottom();
}

/* =====================================================================
 *  STYLES
 * ===================================================================== */
/* Colours for dark mode are derived from the light theme: light tints become deep tints of the
   same hue, dark text colours get lighter. One stylesheet, both appearances. */
function zv_hex_rgb($h) { $h = ltrim($h, '#'); if (strlen($h) === 3) $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2]; return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))]; }
function zv_lum($rgb) { return (0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2]) / 255; }
function zv_dark_color($hex, $isText)
{
    $c = zv_hex_rgb($hex); $l = zv_lum($c);
    if (!$isText && $l > 0.72) { $base = [24, 26, 34]; $a = 0.16; return sprintf('#%02x%02x%02x', $base[0] + ($c[0] - $base[0]) * $a, $base[1] + ($c[1] - $base[1]) * $a, $base[2] + ($c[2] - $base[2]) * $a); }
    if ($isText && $l < 0.4) { $a = 0.62; return sprintf('#%02x%02x%02x', $c[0] + (255 - $c[0]) * $a, $c[1] + (255 - $c[1]) * $a, $c[2] + (255 - $c[2]) * $a); }
    return null;
}
function zv_dark_css($css)
{
    $out = '';
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
    foreach ($rules as $r) {
        $sel = trim($r[1]);
        if ($sel === '' || $sel[0] === '@' || strpos($sel, ':root') !== false || strpos($sel, '%') !== false || strpos($sel, 'from') === 0 || strpos($sel, 'to') === 0) continue;
        $decls = [];
        foreach (explode(';', $r[2]) as $d) {
            if (!preg_match('/^\s*(color|background|background-color|border|border-color|border-top|border-bottom|border-left|border-right|outline)\s*:(.*)$/i', $d, $m)) continue;
            $isText = strtolower($m[1]) === 'color';
            $changed = false;
            $val = preg_replace_callback('/#([0-9a-f]{6}|[0-9a-f]{3})\b/i', function ($h) use ($isText, &$changed) { $n = zv_dark_color($h[0], $isText); if ($n) { $changed = true; return $n; } return $h[0]; }, $m[2]);
            if ($changed) $decls[] = $m[1] . ':' . trim($val);
        }
        if (!$decls) continue;
        $sels = implode(',', array_map(function ($x) { return 'html[data-theme="dark"] ' . trim($x); }, explode(',', $sel)));
        $out .= $sels . '{' . implode(';', $decls) . '}';
    }
    return $out;
}
function css()
{
    ob_start(); css_base(); $c = ob_get_clean();
    $c = preg_replace('/background(-color)?:\s*(#fff|#ffffff|white)(?![0-9a-f])/i', 'background$1:var(--card)', $c);
    $extra = <<<'CSS'
html[data-theme="dark"]{--ink:#f2f3f7;--muted:#9ca3b4;--line:#2a2d39;--bg:#0d0e13;--card:#181a22;--sh:0 18px 40px -18px rgba(0,0,0,.7);color-scheme:dark}
html[data-theme="dark"] input,html[data-theme="dark"] select,html[data-theme="dark"] textarea{background:var(--card);color:var(--ink);border-color:var(--line)}
html[data-theme="dark"] .topnav,html[data-theme="dark"] .bottomnav{background:rgba(24,26,34,.94)}
html[data-theme="dark"] .muted{color:var(--muted)}
.theme-btn{background:none;border:0;cursor:pointer;color:inherit}
/* ✨ GLOW THEME — purple gradient with frosted-glass cards */
html[data-glow]{--ink:#fff;--muted:rgba(255,255,255,.74);--line:rgba(255,255,255,.16);--bg:transparent;--card:rgba(255,255,255,.10);--grad:linear-gradient(135deg,#ff5fa2 0%,#c026d3 50%,#7c3aed 100%);--sh:0 20px 45px -20px rgba(20,0,40,.65)}
html[data-glow] body{background:radial-gradient(1200px 700px at 15% -10%,#d946ef55,transparent 60%),radial-gradient(900px 600px at 110% 20%,#ec489955,transparent 60%),linear-gradient(160deg,#1e0638 0%,#4a0e78 45%,#86198f 100%) fixed;color:#fff}
html[data-glow] .card,html[data-glow] .ucard,html[data-glow] .modal-box,html[data-glow] .chat-shell,html[data-glow] .plan,html[data-glow] .perk,html[data-glow] .stat,html[data-glow] .auth-card,html[data-glow] .dropdown .menu,html[data-glow] .pager a,html[data-glow] .deck-empty,html[data-glow] .feature,html[data-glow] .how,html[data-glow] .act{background:rgba(255,255,255,.10)!important;border:1px solid rgba(255,255,255,.18)!important;-webkit-backdrop-filter:blur(18px) saturate(140%);backdrop-filter:blur(18px) saturate(140%);color:#fff}
html[data-glow] .topnav,html[data-glow] .bottomnav{background:rgba(40,8,70,.55)!important;-webkit-backdrop-filter:blur(20px);backdrop-filter:blur(20px);border-color:rgba(255,255,255,.12)!important}
html[data-glow] input,html[data-glow] select,html[data-glow] textarea{background:rgba(255,255,255,.12)!important;color:#fff!important;border:1px solid rgba(255,255,255,.22)!important;border-radius:999px}
html[data-glow] textarea{border-radius:18px}
html[data-glow] select option{background:#4a0e78;color:#fff}
html[data-glow] input::placeholder,html[data-glow] textarea::placeholder{color:rgba(255,255,255,.6)}
html[data-glow] .btn-ghost,html[data-glow] .btn-white{background:rgba(255,255,255,.14)!important;color:#fff!important;border:1px solid rgba(255,255,255,.24)!important;border-radius:999px}
html[data-glow] .btn{border-radius:999px}
html[data-glow] .msg.them .bubble{background:rgba(255,255,255,.16)!important;color:#fff;border:1px solid rgba(255,255,255,.14)}
html[data-glow] .msg.me .bubble{background:linear-gradient(135deg,#ec4899,#a855f7)!important;color:#fff}
html[data-glow] .muted,html[data-glow] .small{color:rgba(255,255,255,.74)}
html[data-glow] a{color:#ffd1ec}
html[data-glow] .btn,html[data-glow] .nav-ico,html[data-glow] .tabs a{color:#fff}
html[data-glow] .tabs a.active{background:rgba(255,255,255,.18);border-radius:999px}
.call-line{display:inline-flex;gap:6px;align-items:center;font-weight:700;opacity:.9}
html[data-glow] .people-tabs a{background:rgba(255,255,255,.12)!important;color:#fff!important;border:1px solid rgba(255,255,255,.2)!important}
html[data-glow] .people-tabs a.active{background:#fff!important;color:#4e1580!important}
html[data-glow] .conv{background:rgba(255,255,255,.08)!important;color:#fff;border-color:rgba(255,255,255,.12)!important}
html[data-glow] .conv:hover{background:rgba(255,255,255,.16)!important}
html[data-glow] .chip{background:rgba(255,255,255,.16)!important;color:#fff!important}
html[data-glow] .ucard .act,html[data-glow] .ucard a{color:#ffd1ec}

.dist-pill{display:inline-flex;align-items:center;gap:5px;margin-top:6px;background:rgba(255,255,255,.2);color:#fff;font-weight:700;font-size:11.5px;padding:4px 9px;border-radius:20px}
.ucard-actions{display:flex;gap:8px;padding:8px}
.ucard-actions button,.ucard-actions a{flex:1;display:flex;align-items:center;justify-content:center;gap:6px;height:38px;border-radius:12px;font-weight:700;font-size:13.5px;border:0;cursor:pointer;text-decoration:none}
.ua-like{background:rgba(225,29,116,.09);color:var(--brand)}.ua-like.on{background:var(--brand);color:#fff}
.ua-chat{background:rgba(124,58,237,.09);color:var(--brand2)}
.people-bar{display:flex;flex-direction:column;gap:10px;margin-bottom:12px}
.people-search{position:relative}.people-search i{position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--muted)}
.people-search input{width:100%;padding:13px 16px 13px 42px;border-radius:30px;border:1px solid var(--line);background:var(--card);color:var(--ink);font:inherit}
.people-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.people-filters label{display:flex;align-items:center;gap:6px;background:var(--card);border:1px solid var(--line);border-radius:30px;padding:4px 6px 4px 12px;font-weight:700;font-size:13px}
.people-filters label span{color:var(--muted)}.people-filters em{font-style:normal;color:var(--muted)}
.people-filters select{border:0;background:transparent;font:inherit;font-weight:700;color:var(--ink);padding:4px 2px}
.people-tabs{display:flex;gap:8px;overflow-x:auto;padding:4px 0 10px;position:sticky;top:64px;background:var(--bg);z-index:5}
.people-tabs a{white-space:nowrap;padding:8px 14px;border-radius:30px;border:1px solid var(--line);background:var(--card);color:var(--ink);font-weight:700;font-size:13.5px;text-decoration:none}
.people-tabs a.active{background:var(--ink);color:var(--bg);border-color:var(--ink)}
.loc-banner{display:flex;align-items:center;gap:12px;padding:12px 14px;margin:6px 0;border:1px solid var(--line);border-radius:16px;background:var(--card);font-weight:600;font-size:14px}
.loc-banner i{color:var(--brand)}.loc-banner span{flex:1}
.push-bar{position:fixed;left:50%;transform:translateX(-50%);bottom:18px;z-index:60;width:min(560px,calc(100% - 24px));display:flex;align-items:center;gap:12px;padding:12px 14px;border:1px solid var(--line);border-radius:18px;background:var(--card);box-shadow:0 12px 40px rgba(28,19,48,.18);font-weight:600;font-size:14px;animation:pushIn .3s ease}
.push-bar>i{font-size:20px;color:var(--brand)}.push-bar span{flex:1}.push-bar .x{background:none;border:0;color:var(--muted);font-size:18px;cursor:pointer;padding:4px}
@keyframes pushIn{from{opacity:0;transform:translate(-50%,12px)}}@media(max-width:760px){.push-bar{bottom:84px}}
[hidden]{display:none!important}.skel-grid{margin-top:14px}.skel-card{aspect-ratio:.62;border-radius:20px;background:var(--line);animation:skel 1s ease-in-out infinite alternate}
@keyframes skel{from{opacity:.45}to{opacity:1}}
.gsi-wrap{display:flex;justify-content:center;min-height:44px}
.or-sep{display:flex;align-items:center;gap:12px;color:var(--muted);font-weight:600;margin:14px 0}.or-sep:before,.or-sep:after{content:"";flex:1;height:1px;background:var(--line)}
.chat-form{align-items:flex-end}.chat-extras summary{font-size:22px;color:var(--brand);list-style:none;cursor:pointer}
.chat-extras summary::-webkit-details-marker{display:none}
.dropdown.up .menu{bottom:110%;top:auto;left:0;right:auto;min-width:240px}
.chat-extras .menu button{width:100%;text-align:left}
.capsule-chip{display:flex;align-items:center;gap:8px;margin:0 12px 6px;padding:7px 12px;border-radius:14px;background:rgba(124,58,237,.1);color:var(--brand2);font-weight:700;font-size:13px}
.capsule-chip span{flex:1}.capsule-chip button{border:0;background:none;font-size:20px;line-height:1;color:inherit;cursor:pointer}
.duel-card{display:flex;flex-direction:column;gap:6px;padding:4px 2px;min-width:200px}.duel-card span{opacity:.85}
.shield-note{align-self:center;max-width:460px;margin:12px auto;padding:12px 16px;border-radius:16px;background:#fff1f2;border:1px solid #fda4af;color:#9f1239;font-size:14px;display:flex;flex-direction:column;gap:4px;text-align:center}
.date-at{font-size:17px}.date-btns{display:flex;gap:8px}.msg.them .date-card .duel-btn{background:var(--brand);color:#fff}.zdlg{margin:auto;border:0;border-radius:22px;padding:20px;width:min(420px,92vw);max-height:86vh;overflow:auto;background:var(--card,#fff);color:inherit}.zdlg::backdrop{background:rgba(20,8,40,.55)}.zdlg h3{margin:0 0 4px}.date-type{display:flex;gap:16px;margin:12px 0}.date-slots{display:grid;gap:8px;margin:12px 0}.date-slots button{text-align:left;padding:12px 14px;border-radius:14px;border:1px solid var(--line);background:none;color:inherit;font:inherit;cursor:pointer}.date-slots button:hover{border-color:var(--brand)}.date-slots small{display:block;opacity:.7}
.duel-btn{background:#fff;color:var(--brand);align-self:flex-start;margin-top:4px}
.duel-hero{background:linear-gradient(135deg,#1e1033,#4c1d6b,#a3165a);color:#fff;border-radius:26px;padding:28px 18px;text-align:center;margin-bottom:18px}
.duel-hero b{display:block;font-size:56px;line-height:1}.duel-hero span{opacity:.8;font-weight:700}.duel-hero p{font-weight:800;font-size:18px;margin:10px 0 0}
.duel-cols{display:grid;grid-template-columns:1fr 1fr 24px;gap:8px;font-weight:800;color:var(--muted);text-align:center;margin-bottom:8px}
.duel-row{display:grid;grid-template-columns:1fr 1fr 24px;gap:8px;align-items:center;margin-bottom:10px}
.duel-row span{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:12px 8px;text-align:center;font-weight:700}
.duel-row.same span{border-color:var(--brand)}.duel-row i{color:var(--muted)}.duel-row.same i{color:var(--brand)}
.duel-q{margin:16px 0}.duel-q small{color:var(--muted);font-weight:700}
.duel-opts{display:flex;align-items:center;gap:10px;margin-top:8px}.duel-opts em{font-style:normal;color:var(--muted);font-weight:700}
.duel-opts label{flex:1;cursor:pointer}.duel-opts input{position:absolute;opacity:0;pointer-events:none}
.duel-opts span{display:flex;align-items:center;justify-content:center;min-height:66px;padding:10px;border-radius:18px;border:1.5px solid var(--line);background:var(--card);font-weight:800;text-align:center}
.duel-opts input:checked+span{background:var(--grad);color:#fff;border-color:transparent}
.narrow{max-width:720px}
.shop-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:14px;margin-top:12px}
.shop-item{background:var(--card);border:1px solid var(--line);border-radius:20px;padding:18px;display:flex;flex-direction:column;gap:6px}
.shop-item h3{margin:4px 0 0}.shop-item .price{font-size:26px;font-weight:800}.shop-item .price small{font-size:13px;color:var(--muted)}
.shop-item p{flex:1}.shop-ico{width:44px;height:44px;border-radius:14px;display:grid;place-items:center;background:rgba(245,158,11,.14);color:#f59e0b;font-size:20px}
CSS;
    echo $c . $extra . zv_dark_css($c);
}

function css_base()
{
    echo <<<'CSS'
:root{--brand:#e11d74;--brand2:#7c3aed;--grad:linear-gradient(135deg,#ff4d94 0%,#e11d74 45%,#7c3aed 100%);--ink:#1c1330;--muted:#6e6585;--line:#ece5f3;--bg:#f8f5fb;--card:#fff;--ok:#16a34a;--err:#dc2626;--gold:#f59e0b;--r:20px;--sh:0 18px 40px -18px rgba(70,20,110,.35)}
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:'Plus Jakarta Sans',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.55;-webkit-font-smoothing:antialiased;min-height:100vh}
a{color:var(--brand);text-decoration:none}
img{max-width:100%;display:block}
button{font-family:inherit}
h1,h2,h3,h4{line-height:1.2;letter-spacing:-.015em}
code{background:#f4effa;padding:2px 6px;border-radius:6px;font-size:13px}
.container{max-width:1180px;margin:0 auto;padding:0 20px}
.page{padding:30px 20px 70px}
.narrow{max-width:820px}
.muted{color:var(--muted)}.small{font-size:13px}.center{text-align:center}.b{font-weight:700}
.mt{margin-top:20px}.mt-sm{margin-top:10px}.mb{margin-bottom:16px}.ml-auto{margin-left:auto}.float-r{float:right;font-weight:600}
.row-gap{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.gold{color:var(--gold)}.verified{color:#1d9bf0}.on-txt{color:#16a34a!important;font-weight:600}.ok-txt{color:var(--ok);font-weight:600}.err-txt{color:var(--err)}
.grad-text{background:var(--grad);-webkit-background-clip:text;background-clip:text;color:transparent}
/* NAV */
.topnav{position:sticky;top:0;z-index:50;background:rgba(255,255,255,.9);backdrop-filter:saturate(180%) blur(14px);-webkit-backdrop-filter:saturate(180%) blur(14px);border-bottom:1px solid var(--line)}
.topnav .container{display:flex;align-items:center;gap:16px;height:68px}
.logo{display:flex;align-items:center;gap:10px;font-weight:800;font-size:21px;letter-spacing:.06em;color:var(--ink)}
.mark{width:38px;height:38px;border-radius:12px;background:var(--grad);display:grid;place-items:center;color:#fff;font-size:17px;box-shadow:0 8px 18px -8px #e11d74}
.mark.big{width:58px;height:58px;font-size:26px;border-radius:18px;margin-bottom:16px;background:rgba(255,255,255,.2);box-shadow:none}
.navlinks{display:flex;gap:2px;margin-left:24px;align-items:center}
.navlinks a{position:relative;color:var(--muted);font-weight:600;font-size:14.5px;padding:9px 14px;border-radius:12px;display:flex;align-items:center;gap:8px;transition:.15s}
.navlinks a:hover,.navlinks a.active{background:#f5edfb;color:var(--brand)}
.nav-right{margin-left:auto;display:flex;align-items:center;gap:10px}
.nav-ico{position:relative;width:42px;height:42px;border-radius:12px;display:grid;place-items:center;color:var(--muted);font-size:18px;cursor:pointer;flex:none}
.nav-ico:hover{background:#f5edfb;color:var(--brand)}
.nav-ico .badge{position:absolute;top:2px;right:0}
.badge{background:var(--brand);color:#fff;font-size:11px;font-weight:800;min-width:19px;height:19px;border-radius:10px;display:inline-grid;place-items:center;padding:0 5px;line-height:1}
.dropdown{position:relative}
.dropdown summary{list-style:none;cursor:pointer}
.dropdown summary::-webkit-details-marker{display:none}
.dropdown .menu{position:absolute;right:0;top:calc(100% + 8px);background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:var(--sh);min-width:240px;padding:8px;z-index:70;animation:pop .15s ease}
.dropdown .menu a,.dropdown .menu button{display:flex;gap:12px;align-items:center;width:100%;padding:10px 12px;border-radius:10px;color:var(--ink);font-size:14px;background:none;border:0;cursor:pointer;text-align:left;font-weight:500}
.dropdown .menu a:hover,.dropdown .menu button:hover{background:#f7f1fc}
.dropdown .menu i{width:18px;color:var(--muted)}
.dropdown .menu hr{border:0;border-top:1px solid var(--line);margin:6px 0}
.menu-head{padding:8px 12px 10px;border-bottom:1px solid var(--line);margin-bottom:6px}
.menu-head b{display:block}.menu-head small{color:var(--muted)}
@keyframes pop{from{opacity:0;transform:translateY(-4px) scale(.98)}to{opacity:1;transform:none}}
.av{width:40px;height:40px;border-radius:50%;object-fit:cover;background:#eee;flex:none}
.av-sm{width:32px;height:32px;display:inline-block;vertical-align:middle}.av-lg{width:56px;height:56px}
/* BUTTONS */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 20px;border-radius:12px;border:0;font-weight:700;font-size:14.5px;cursor:pointer;transition:.18s;line-height:1.2;white-space:nowrap;text-decoration:none}
.btn-primary{background:var(--grad);color:#fff;box-shadow:0 10px 22px -10px rgba(225,29,116,.8)}
.btn-primary:hover{transform:translateY(-1px);filter:brightness(1.05)}
.btn-ghost{background:#fff;color:var(--ink);border:1.5px solid var(--line)}
.btn-ghost:hover{border-color:var(--brand);color:var(--brand)}
.btn-soft{background:#f4ecfc;color:#6d28d9}.btn-soft:hover{background:#ebdffa}
.btn-gold{background:linear-gradient(135deg,#fbbf24,#f97316);color:#fff;box-shadow:0 10px 22px -10px rgba(249,115,22,.8)}
.btn-gold:hover{filter:brightness(1.05)}
.btn-danger{background:#fdecec;color:var(--err)}.btn-danger:hover{background:#fbd5d5}
.btn-ok{background:#e6f7ec;color:var(--ok)}.btn-ok:hover{background:#d1f0dc}
.btn-white{background:#fff;color:var(--brand)}.btn-white:hover{transform:translateY(-1px)}
.btn-link-white{background:none;color:#fff;opacity:.85}
.btn-sm{padding:7px 12px;font-size:13px;border-radius:10px}
.btn-lg{padding:15px 28px;font-size:16px;border-radius:14px}
.btn-block{width:100%}
.icon-btn{padding:10px 13px}
.faved{color:var(--brand);border-color:var(--brand)}
/* CARDS & FORMS */
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:24px;box-shadow:0 1px 2px rgba(30,10,60,.03)}
.card+.card{margin-top:18px}
.card.nopad{padding:0;overflow:hidden}
.card h3{font-size:16.5px;margin-bottom:14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.card h3 i{color:var(--brand)}
.grid{display:grid;gap:16px}.g2{grid-template-columns:repeat(2,1fr)}.g3{grid-template-columns:repeat(3,1fr)}
.grid>.card+.card{margin-top:0}
label{display:block;font-size:13px;font-weight:700;color:#4b4263;margin-bottom:6px}
.field{margin-bottom:16px}
input[type=text],input[type=email],input[type=password],input[type=number],input[type=date],input[type=search],input[type=file],select,textarea{width:100%;padding:12px 14px;border:1.5px solid var(--line);border-radius:12px;font:inherit;font-size:15px;background:#fff;color:var(--ink);transition:.15s}
input[type=file]{padding:10px}
input:focus,select:focus,textarea:focus{outline:0;border-color:var(--brand);box-shadow:0 0 0 4px rgba(225,29,116,.1)}
textarea{min-height:100px;resize:vertical}
.check{display:flex;gap:10px;align-items:flex-start;font-weight:500;color:var(--ink);font-size:14px;cursor:pointer;margin:0}
.check input{margin-top:2px;accent-color:var(--brand);width:17px;height:17px;flex:none}
.pw{position:relative}.pw input{padding-right:46px}
.pw-eye{position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:0;color:var(--muted);cursor:pointer;padding:8px;font-size:15px}
.switch-row{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:14px 0;border-bottom:1px solid var(--line)}
.switch-row small{display:block;color:var(--muted);font-weight:500;font-size:13px}
.toggle{position:relative;width:50px;height:28px;flex:none;margin:0}
.toggle input{opacity:0;width:0;height:0}
.toggle span{position:absolute;inset:0;background:#dcd3e6;border-radius:20px;cursor:pointer;transition:.2s}
.toggle span:before{content:"";position:absolute;width:22px;height:22px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.25)}
.toggle input:checked+span{background:var(--brand)}
.toggle input:checked+span:before{transform:translateX(22px)}
.toggle input:disabled+span{opacity:.5;cursor:not-allowed}
.flashes{max-width:1180px;margin:16px auto 0;padding:0 20px}
.flash{padding:13px 16px;border-radius:14px;margin-bottom:10px;font-weight:600;font-size:14px;display:flex;gap:10px;align-items:center;animation:pop .2s}
.flash span{flex:1}
.flash.success{background:#e7f8ee;color:#166534}.flash.error{background:#fdecec;color:#991b1b}.flash.info{background:#eef0ff;color:#3730a3}
.flash-x{background:none;border:0;font-size:20px;cursor:pointer;color:inherit;opacity:.6;line-height:1}
.chip{display:inline-flex;align-items:center;gap:6px;padding:7px 13px;border-radius:30px;background:#f4ecfb;color:#5b2a86;font-size:13px;font-weight:600;margin:0 6px 8px 0}
.chip-match{background:#fde7f1;color:var(--brand)}
.premium-badge{background:linear-gradient(135deg,#fbbf24,#f97316);color:#fff;font-size:10.5px;font-weight:800;padding:3px 8px;border-radius:20px;letter-spacing:.05em;vertical-align:middle}
.page-head{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;margin-bottom:22px;flex-wrap:wrap}
.page-head h1{font-size:28px}.page-head p{color:var(--muted)}
.empty{text-align:center;padding:50px 20px}
.empty h3{font-size:20px;margin:16px 0 6px}
.empty p{max-width:420px;margin:0 auto 18px}
.empty-ico{width:76px;height:76px;border-radius:24px;background:#fbeaf3;color:var(--brand);display:grid;place-items:center;font-size:30px;margin:0 auto}
.gold-bg{background:#fff3dc;color:var(--gold);margin-bottom:14px}
/* TABS */
.tabs{display:flex;gap:6px;border-bottom:1px solid var(--line);margin-bottom:22px;overflow-x:auto;scrollbar-width:none}
.tabs a{padding:12px 16px;color:var(--muted);font-weight:700;font-size:14.5px;border-bottom:3px solid transparent;display:flex;gap:8px;align-items:center;white-space:nowrap}
.tabs a.active,.tabs a:hover{color:var(--brand);border-color:var(--brand)}
/* USER CARDS */
.ugrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(205px,1fr));gap:18px}
.ucard{background:#fff;border-radius:var(--r);overflow:hidden;border:1px solid var(--line);transition:.25s;position:relative}
.ucard:hover{transform:translateY(-4px);box-shadow:var(--sh)}
.ucard-img{display:block;aspect-ratio:4/5;background-size:cover;background-position:center;position:relative;color:#fff}
.ucard-img:after{content:"";position:absolute;inset:auto 0 0 0;height:55%;background:linear-gradient(transparent,rgba(18,6,30,.82))}
.ucard-meta{position:absolute;left:14px;right:14px;bottom:12px;z-index:2}
.ucard-meta b{font-size:16px;display:block;line-height:1.3}
.ucard-meta small{opacity:.92;font-size:12.5px;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dot-on{position:absolute;top:12px;right:12px;width:13px;height:13px;border-radius:50%;background:#22c55e;border:2.5px solid #fff;z-index:2}
.dot-on.sm{top:auto;bottom:0;right:0;width:13px;height:13px}
.ucard-tag{position:absolute;top:10px;left:10px;z-index:2;background:#fbbf24;color:#fff;width:28px;height:28px;border-radius:50%;display:grid;place-items:center;font-size:13px}
.ucard-actions{display:flex;gap:8px;padding:10px}
.ucard-sub{padding:8px 14px}
.new-tag{position:absolute;top:10px;left:10px;z-index:3;background:var(--brand);color:#fff;font-size:11px;font-weight:800;padding:4px 9px;border-radius:20px;letter-spacing:.05em}
.super-tag{background:#1d9bf0}
.blur .ucard-img{filter:blur(16px) saturate(1.2);transform:scale(1.08)}
.blur .ucard-meta{filter:none}
.blur{overflow:hidden}
.pager{display:flex;gap:6px;justify-content:center;margin-top:26px;flex-wrap:wrap}
.pager a{min-width:40px;height:40px;padding:0 12px;display:grid;place-items:center;border-radius:12px;background:#fff;border:1px solid var(--line);font-weight:700;color:var(--ink)}
.pager a.active,.pager a:hover{background:var(--brand);color:#fff;border-color:var(--brand)}
/* DISCOVER */
.discover-wrap{display:grid;grid-template-columns:300px 1fr;gap:30px;align-items:start}
.discover-side{position:sticky;top:90px}
.discover-side .card p{font-size:14px}
.warn-card{background:#fff8eb;border-color:#fde7bd}
.boost-on{background:#fff3dc;color:#b45309;padding:10px 14px;border-radius:12px;font-weight:700;font-size:14px}
.deck-col{display:flex;flex-direction:column;align-items:center}
.deck{position:relative;width:100%;max-width:420px;aspect-ratio:3/4.1;user-select:none;-webkit-user-select:none}
.deck-empty{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:30px;background:#fff;border:2px dashed #e7dcf2;border-radius:28px}
.deck-empty h3{margin:16px 0 6px}.deck-empty p{margin-bottom:18px;font-size:14px}
.scard{position:absolute;inset:0;border-radius:28px;background-size:cover;background-position:center;box-shadow:0 24px 50px -22px rgba(40,10,70,.55);overflow:hidden;touch-action:none;cursor:grab;transition:transform .3s ease,opacity .3s;will-change:transform}
.scard:active{cursor:grabbing}
.scard:after{content:"";position:absolute;inset:auto 0 0 0;height:60%;background:linear-gradient(transparent,rgba(15,5,28,.92));pointer-events:none}
.scard-info{position:absolute;left:22px;right:22px;bottom:22px;color:#fff;z-index:2;pointer-events:none}
.scard-info h3{font-size:28px;font-weight:800}
.scard-info h3 span{font-weight:500;opacity:.95}
.scard-info p{font-size:14.5px;opacity:.95;margin-top:4px}
.schips{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}
.schips span{background:rgba(255,255,255,.2);backdrop-filter:blur(6px);padding:5px 11px;border-radius:20px;font-size:12.5px;font-weight:600}
.sbio{font-size:13.5px!important;opacity:.88!important;margin-top:10px!important;line-height:1.45}
.sinfo{position:absolute;top:16px;right:16px;z-index:3;width:40px;height:40px;border-radius:50%;background:rgba(0,0,0,.35);backdrop-filter:blur(6px);color:#fff;display:grid;place-items:center;font-size:18px}
.stamp{position:absolute;top:40px;z-index:4;font-size:34px;font-weight:900;padding:4px 14px;border:5px solid;border-radius:12px;opacity:0;letter-spacing:.05em;pointer-events:none}
.stamp.like{left:24px;color:#22c55e;border-color:#22c55e;transform:rotate(-16deg)}
.stamp.nope{right:24px;color:#ef4444;border-color:#ef4444;transform:rotate(16deg)}
.stamp.super{left:50%;top:auto;bottom:180px;transform:translateX(-50%);color:#1d9bf0;border-color:#1d9bf0}
.deck-actions{display:flex;gap:22px;justify-content:center;margin:24px 0 10px;align-items:center}
.act{border:0;background:#fff;border-radius:50%;display:grid;place-items:center;cursor:pointer;box-shadow:0 12px 28px -12px rgba(40,10,70,.4);transition:.18s}
.act:hover{transform:scale(1.08)}
.act:active{transform:scale(.94)}
.act-no{width:66px;height:66px;color:#ef4444;font-size:28px}
.act-super{width:52px;height:52px;color:#1d9bf0;font-size:20px}
.act-yes{width:66px;height:66px;font-size:26px;color:#fff;background:var(--grad)}
/* MATCH MODAL */
.modal{position:fixed;inset:0;background:rgba(20,8,35,.6);backdrop-filter:blur(6px);z-index:200;display:none;align-items:center;justify-content:center;padding:20px}
.modal.show{display:flex;animation:pop .2s}
.modal-box{background:#fff;border-radius:26px;padding:30px;max-width:480px;width:100%;max-height:90vh;overflow:auto;box-shadow:0 30px 70px -20px rgba(0,0,0,.5)}
.modal-box h2{margin-bottom:6px}
.match-box{background:var(--grad);color:#fff;text-align:center}
.match-title{font-size:40px;font-weight:800;font-style:italic;margin-bottom:6px}
.match-avs{display:flex;align-items:center;justify-content:center;gap:4px;margin:26px 0}
.match-avs img{width:110px;height:110px;border-radius:50%;object-fit:cover;border:4px solid #fff}
.match-avs i{font-size:30px;margin:0 -10px;z-index:2;background:#fff;color:var(--brand);width:52px;height:52px;border-radius:50%;display:grid;place-items:center}
/* PROFILE */
.profile-grid{display:grid;grid-template-columns:minmax(300px,440px) 1fr;gap:26px;align-items:start}
.gallery{position:sticky;top:90px}
.g-main{aspect-ratio:4/5;background-size:cover;background-position:center;position:relative;transition:background-image .2s}
.g-online{position:absolute;left:14px;top:14px;background:rgba(255,255,255,.95);color:#16a34a;font-weight:700;font-size:13px;padding:5px 12px;border-radius:20px}
.g-online i{font-size:9px;vertical-align:middle}
.g-thumbs{display:flex;gap:8px;padding:12px;overflow-x:auto}
.g-thumb{width:64px;height:64px;border-radius:12px;background-size:cover;background-position:center;border:3px solid transparent;cursor:pointer;flex:none}
.g-thumb.active{border-color:var(--brand)}
.p-head h1{font-size:28px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.p-head p{margin-top:6px}
.p-headline{font-size:16px;font-style:italic;color:#4b4263;margin-top:12px}
.p-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px;align-items:center}
.p-stats{display:flex;gap:18px;flex-wrap:wrap;align-items:center;margin-top:12px;font-size:15px}
.p-stats a{color:inherit;text-decoration:none}.p-stats a:hover{text-decoration:underline}.p-stats b{font-size:17px}
.chip-soft{background:rgba(225,29,116,.1);color:#e11d74}
.center-row{justify-content:center}
.bio{white-space:normal;font-size:15px;color:#3a3150}
.details{display:grid;grid-template-columns:repeat(2,1fr);gap:10px}
.details>div{display:flex;gap:11px;align-items:center;padding:12px;border-radius:16px;background:rgba(139,92,246,.07)}
.details>div.wide{grid-column:1/-1}
.details>div>i{width:36px;height:36px;border-radius:11px;background:#8b5cf6;color:#fff;display:grid;place-items:center;flex:none;font-size:15px}
.details small{display:block;color:var(--muted);font-size:11.5px;font-weight:700}
.details span{font-weight:800;font-size:14.5px}
.details .t1{background:rgba(236,72,153,.08)}.details .t1 i{background:#ec4899}
.details .t2{background:rgba(59,130,246,.08)}.details .t2 i{background:#3b82f6}
.details .t3{background:rgba(245,158,11,.09)}.details .t3 i{background:#f59e0b}
.details .t4{background:rgba(16,185,129,.08)}.details .t4 i{background:#10b981}
.details .t5{background:rgba(6,182,212,.08)}.details .t5 i{background:#06b6d4}
.details .t6{background:rgba(239,68,68,.08)}.details .t6 i{background:#ef4444}
.details .t7{background:rgba(99,102,241,.08)}.details .t7 i{background:#6366f1}
.sec-h{display:flex;align-items:center;gap:10px;font-weight:900}
.sec-h>span{width:30px;height:30px;border-radius:10px;background:var(--grad);color:#fff;display:grid;place-items:center;font-size:13px}
.about-card{position:relative;overflow:hidden;background:linear-gradient(135deg,rgba(225,29,116,.08),rgba(139,92,246,.08));border-color:rgba(225,29,116,.18)}
.about-card::after{content:'\201D';position:absolute;right:16px;top:-14px;font-size:110px;font-weight:900;color:rgba(225,29,116,.14);line-height:1}
.about-k{display:block;text-transform:uppercase;letter-spacing:1.1px;font-weight:900;font-size:12px;color:var(--brand);margin-bottom:8px}
.about-card .bio{font-size:15.5px;line-height:1.6;position:relative}
.tag-wrap{display:flex;flex-wrap:wrap;gap:8px}
.tag{padding:8px 14px;border-radius:20px;background:#fdecf4;border:1px solid rgba(225,29,116,.22);font-weight:700;font-size:13.5px}
html[data-theme=dark] .tag,html[data-glow] .tag{background:rgba(255,77,148,.14);color:inherit}
.admin-inline{border-style:dashed}
/* EDIT */
.edit-grid{display:grid;grid-template-columns:1fr 320px;gap:24px;align-items:start}
.edit-grid aside{position:sticky;top:90px}
.photo-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:12px}
.ph{aspect-ratio:4/5;border-radius:16px;background-size:cover;background-position:center;position:relative;overflow:hidden;border:2px solid transparent}
.ph.main{border-color:var(--brand)}
.ph-tag{position:absolute;left:8px;top:8px;background:var(--brand);color:#fff;font-size:11px;font-weight:800;padding:3px 8px;border-radius:12px}
.ph-pending{background:#f59e0b;top:auto;bottom:46px}
.shield-note{color:#166534;background:#e7f8ee;padding:8px 12px;border-radius:10px}
.scam-warn{margin-top:6px;max-width:320px;background:#fff7e6;border:1px solid #fde2b0;color:#92400e;font-size:12.5px;padding:8px 10px;border-radius:12px;line-height:1.4}
.aph-pending{outline:3px solid #f59e0b}
.ph-acts{position:absolute;right:6px;bottom:6px;display:flex;gap:6px}
.ph-acts button{width:32px;height:32px;border-radius:50%;border:0;background:rgba(255,255,255,.95);cursor:pointer;color:var(--ink)}
.ph-acts button:hover{color:var(--brand)}
.ph-add{border:2px dashed #dccbea;background:#fbf8fd;display:flex}
.ph-add label{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;cursor:pointer;color:var(--brand);margin:0;font-size:14px}
.ph-add label i{font-size:24px}
.ph-add input{display:none}
.loc-row{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.suggest{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.suggest button{background:#f7f1fc;border:1px solid var(--line);border-radius:20px;padding:5px 11px;font-size:12.5px;cursor:pointer;color:#5b2a86;font-weight:600}
.suggest button:hover{background:#efe3fa}
.meter{height:10px;background:#f1e9f8;border-radius:10px;overflow:hidden}
.meter span{display:block;height:100%;background:var(--grad);border-radius:10px}
.tips{padding-left:18px;font-size:14px;color:#4b4263}.tips li{margin-bottom:6px}
/* FILTERS */
.filter-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
.filter-grid label{margin-bottom:5px}
.range2{display:flex;align-items:center;gap:8px}.range2 span{color:var(--muted);font-size:13px}
.filter-foot{display:flex;gap:20px;align-items:center;flex-wrap:wrap;margin-top:16px;padding-top:16px;border-top:1px solid var(--line)}
.filters-inline{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.filters-inline input{flex:1;min-width:200px}.filters-inline select{width:auto}
/* MESSAGES */
.match-strip{display:flex;gap:16px;overflow-x:auto;padding-bottom:4px}
.match-strip a{display:flex;flex-direction:column;align-items:center;gap:6px;color:var(--ink);font-size:13px;font-weight:600;flex:none;width:68px;text-align:center}
.match-strip img{border:3px solid var(--brand);padding:2px;width:64px;height:64px}
.conv{display:flex;gap:14px;align-items:center;padding:16px 20px;border-bottom:1px solid var(--line);color:var(--ink);transition:.15s}
.conv:last-child{border:0}
.conv:hover{background:#faf6fd}
.conv.unread{background:#fdf3f8}
.conv.unread p{color:var(--ink);font-weight:700}
.av-wrap{position:relative;flex:none}
.conv-body{flex:1;min-width:0}
.conv-top{display:flex;justify-content:space-between;gap:10px}
.conv-top small{color:var(--muted);white-space:nowrap}
.conv p{color:var(--muted);font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
/* CHAT */
.chat-page{max-width:860px;margin:0 auto;padding:20px}
.chat-shell{background:#fff;border:1px solid var(--line);border-radius:var(--r);display:flex;flex-direction:column;height:calc(100vh - 130px);min-height:440px;overflow:hidden}
.chat-head{display:flex;align-items:center;gap:10px;padding:10px 14px;border-bottom:1px solid var(--line)}
.chat-user{display:flex;align-items:center;gap:12px;color:var(--ink);min-width:0}
.chat-user small{display:block;color:var(--muted);font-size:12.5px}
.chat-box{flex:1;overflow-y:auto;padding:20px;display:flex;flex-direction:column;gap:4px;background:linear-gradient(180deg,#fdfbff,#f9f5fc)}
.chat-intro{text-align:center;margin:10px auto 20px;max-width:340px}
.chat-intro img{margin:0 auto 10px;width:80px;height:80px}
.msg{display:flex;flex-direction:column;max-width:76%;margin-top:6px}
.msg.me{align-self:flex-end;align-items:flex-end}
.msg.them{align-self:flex-start}
.bubble{padding:10px 15px;border-radius:20px;font-size:15px;line-height:1.45;word-wrap:break-word;overflow-wrap:anywhere}
.msg.me .bubble{background:var(--grad);color:#fff;border-bottom-right-radius:6px}
.msg.them .bubble{background:#fff;border:1px solid var(--line);border-bottom-left-radius:6px}
.bubble .quote{border-left:3px solid currentColor;opacity:.75;padding:2px 8px;margin-bottom:6px;font-size:13px}
.bubble .reacts{display:block;margin-top:4px;font-size:15px}
.msg time{font-size:11px;color:var(--muted);margin:3px 6px 0}
.seen-mark{font-size:11px;color:var(--brand2);font-weight:700;margin:2px 6px 0}
.chat-form{display:flex;gap:10px;padding:12px 14px;border-top:1px solid var(--line);align-items:flex-end}
.chat-form textarea{min-height:46px;max-height:140px;border-radius:24px;padding:12px 18px;resize:none}
.send-btn{width:48px;height:48px;border-radius:50%;border:0;background:var(--grad);color:#fff;font-size:17px;cursor:pointer;flex:none}
.chat-locked{display:flex;gap:12px;align-items:center;padding:16px 18px;border-top:1px solid var(--line);background:#fffaf0;font-size:14px;flex-wrap:wrap}
.chat-locked span{flex:1}
.icebreakers{display:flex;gap:8px;padding:10px 14px 0;overflow-x:auto}
.icebreakers button{flex:none;background:#f6effc;border:1px solid var(--line);border-radius:18px;padding:8px 14px;font-size:13px;cursor:pointer;color:#5b2a86;font-weight:600}
/* NOTIFS */
.notif{display:flex;gap:14px;align-items:center;padding:15px 20px;border-bottom:1px solid var(--line);color:var(--ink)}
.notif:last-child{border:0}
.notif.unread{background:#fdf3f8}
.notif:hover{background:#faf6fd}
.notif p{font-size:14.5px}
.n-ico{width:56px;height:56px;border-radius:50%;display:grid;place-items:center;font-size:20px;flex:none}
.n-ico.pink{background:#fde7f1;color:var(--brand)}.n-ico.blue{background:#e3f2fd;color:#1d9bf0}.n-ico.violet{background:#efe7fb;color:var(--brand2)}.n-ico.gold{background:#fff3dc;color:var(--gold)}.n-ico.red{background:#fdecec;color:var(--err)}.n-ico.green{background:#e6f7ec;color:var(--ok)}
/* PREMIUM */
.premium-hero{text-align:center;background:linear-gradient(135deg,#2a0f45,#5b1a7a 50%,#b0175e);color:#fff;border-radius:28px;padding:46px 24px;margin-bottom:26px}
.premium-hero>i{font-size:42px;color:#fbbf24;margin-bottom:12px}
.premium-hero h1{font-size:34px;margin-bottom:8px}
.premium-hero p{opacity:.9;max-width:560px;margin:0 auto}
.perks{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
.perk{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;display:flex;gap:12px;align-items:center;font-weight:600;font-size:14px}
.perk i{width:38px;height:38px;border-radius:12px;background:#fff3dc;color:var(--gold);display:grid;place-items:center;flex:none}
.plans{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:20px}
.plan{background:#fff;border:1.5px solid var(--line);border-radius:24px;padding:28px;position:relative;display:flex;flex-direction:column}
.plan.popular{border-color:var(--brand);box-shadow:0 24px 50px -24px rgba(225,29,116,.6);transform:translateY(-6px)}
.plan h3{font-size:18px}
.price{font-size:38px;font-weight:800;margin:10px 0 2px}
.price small{font-size:15px;color:var(--muted);font-weight:700}
.plan ul{list-style:none;margin:18px 0 22px;flex:1}
.plan li{padding:6px 0;font-size:14px}
.plan li i{color:var(--ok);margin-right:8px}
.pop-tag{position:absolute;top:-13px;left:50%;transform:translateX(-50%);background:var(--grad);color:#fff;font-size:12px;font-weight:800;padding:5px 14px;border-radius:20px;white-space:nowrap}
.pay-instr{background:#faf6fd;border:1px solid var(--line);border-radius:14px;padding:14px 16px;font-size:14px;margin:14px 0 18px;color:#3a3150}
.upsell{display:flex;justify-content:space-between;align-items:center;gap:16px;background:linear-gradient(135deg,#f97316,#e11d74);color:#fff;border-radius:20px;padding:20px 24px;margin-bottom:20px;flex-wrap:wrap}
.upsell>div{display:flex;gap:14px;align-items:center}
.upsell>div>i{font-size:30px;color:#fde68a}
.upsell p{opacity:.92;font-size:14px}
/* TABLES */
.table-wrap{overflow-x:auto}
.table{width:100%;border-collapse:collapse;font-size:14px}
.table th{text-align:left;padding:12px 14px;color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.05em;border-bottom:1px solid var(--line);white-space:nowrap}
.table td{padding:12px 14px;border-bottom:1px solid var(--line);vertical-align:middle}
.table tr:last-child td{border-bottom:0}
.acts{white-space:normal;min-width:260px}
.acts form{display:inline-flex;gap:4px;align-items:center;margin:2px}
.inline{display:inline-flex}
.mini-input{width:64px!important;padding:6px 8px!important;font-size:13px!important}
.status{display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:700;text-transform:capitalize}
.s-active,.s-approved,.s-resolved{background:#e6f7ec;color:#15803d}
.s-banned,.s-rejected{background:#fdecec;color:#b91c1c}
.s-pending,.s-open{background:#fff3dc;color:#b45309}
.s-dismissed{background:#f1f0f4;color:#666}
.s-admin{background:#efe7fb;color:#6d28d9}
.list-row{display:flex;gap:12px;align-items:center;padding:10px 0;border-bottom:1px solid var(--line)}
.list-row:last-child{border:0}
.danger-zone{border-color:#f7caca}
.danger-zone h3 i{color:var(--err)}
/* ADMIN */
.admin-tabs a .badge{margin-left:2px}
.stat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
.stat{background:#fff;border:1px solid var(--line);border-radius:18px;padding:20px;display:flex;gap:14px;align-items:center}
.stat>i{width:48px;height:48px;border-radius:14px;background:#fbeaf3;color:var(--brand);display:grid;place-items:center;font-size:19px}
.stat b{font-size:24px;display:block;line-height:1.1}
.stat span{color:var(--muted);font-size:13px;font-weight:600}
.big-num{font-size:26px;font-weight:800}
.bar-row{display:flex;justify-content:space-between;padding:9px 0;border-bottom:1px solid var(--line);font-size:14px}
.bar-row:last-child{border:0}
.verif-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:18px}
.verif-grid .card+.card{margin-top:0}
.verif-imgs{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.verif-imgs small{display:block;color:var(--muted);font-weight:700;margin-bottom:6px}
.verif-imgs>div>img{border-radius:12px;aspect-ratio:3/4;object-fit:cover;width:100%}
.mini-ph{display:grid;grid-template-columns:1fr 1fr;gap:6px}
.mini-ph img{border-radius:8px;aspect-ratio:1;object-fit:cover;width:100%}
.admin-photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px}
.aph{aspect-ratio:4/5;border-radius:14px;background-size:cover;background-position:center;position:relative;overflow:hidden}
.aph-bar{position:absolute;left:0;right:0;bottom:0;padding:8px;background:linear-gradient(transparent,rgba(0,0,0,.8));display:flex;justify-content:space-between;align-items:center}
.aph-bar a{color:#fff;font-size:12.5px;font-weight:700}
/* LANDING */
.hero{background:radial-gradient(1200px 500px at 85% -10%,rgba(124,58,237,.16),transparent),radial-gradient(900px 500px at -10% 20%,rgba(225,29,116,.14),transparent);padding:70px 0 90px;overflow:hidden}
.hero-grid{display:grid;grid-template-columns:1.1fr .9fr;gap:50px;align-items:center}
.eyebrow{display:inline-flex;gap:8px;align-items:center;background:#fff;border:1px solid var(--line);color:var(--brand);font-weight:700;font-size:13px;padding:7px 14px;border-radius:30px;margin-bottom:18px}
.hero h1{font-size:54px;font-weight:800;letter-spacing:-.03em;line-height:1.08}
.lead{font-size:18px;color:var(--muted);margin:20px 0 30px;max-width:560px}
.hero-cta{display:flex;gap:12px;flex-wrap:wrap}
.hero-points{display:flex;gap:22px;margin-top:26px;color:var(--muted);font-weight:600;font-size:14px;flex-wrap:wrap}
.hero-points i{color:var(--ok);margin-right:4px}
.hero-art{position:relative;height:540px}
.phone{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:300px;height:520px;background:#fff;border-radius:44px;box-shadow:0 40px 80px -30px rgba(60,10,90,.5);border:10px solid #1c1330;padding:16px}
.pcard{position:absolute;left:16px;right:16px;top:16px;bottom:96px;border-radius:26px}
.pc3{background:#e9ddf6;transform:rotate(8deg) translateY(10px)}
.pc2{background:#f6cfe1;transform:rotate(-5deg) translateY(5px)}
.pc1{background:var(--grad);overflow:hidden;display:flex;flex-direction:column}
.pc-photo{flex:1;display:grid;place-items:center;font-size:110px;color:rgba(255,255,255,.35)}
.pc-info{padding:18px;color:#fff;background:linear-gradient(transparent,rgba(0,0,0,.35))}
.pc-info b{font-size:20px;display:block}.pc-info small{opacity:.9}
.pc-chips{display:flex;gap:6px;margin-top:10px}
.pc-chips span{background:rgba(255,255,255,.25);padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600}
.pc-actions{position:absolute;left:0;right:0;bottom:20px;display:flex;justify-content:center;gap:16px}
.pa{width:56px;height:56px;border-radius:50%;display:grid;place-items:center;font-size:22px;box-shadow:0 10px 20px -8px rgba(0,0,0,.3);background:#fff}
.pa.no{color:#ef4444}.pa.star{color:#1d9bf0;width:46px;height:46px;font-size:17px;margin-top:5px}.pa.yes{background:var(--grad);color:#fff}
.float-bubble{position:absolute;background:#fff;padding:12px 18px;border-radius:18px;box-shadow:var(--sh);font-weight:700;font-size:14px;animation:float 4s ease-in-out infinite}
.float-bubble i{color:var(--brand);margin-right:6px}
.fb1{top:60px;right:0}.fb2{bottom:80px;left:-10px;animation-delay:-2s}
@keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-12px)}}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:-40px;position:relative;z-index:2}
.stats div{background:#fff;border:1px solid var(--line);border-radius:20px;padding:24px;text-align:center;box-shadow:var(--sh)}
.stats b{font-size:32px;display:block}.stats span{color:var(--muted);font-weight:600}
.section{padding:80px 20px}
.section-head{text-align:center;max-width:640px;margin:0 auto 46px}
.section-head h2{font-size:36px;margin-bottom:12px}
.features{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
.feature{background:#fff;border:1px solid var(--line);border-radius:22px;padding:28px;transition:.25s}
.feature:hover{transform:translateY(-4px);box-shadow:var(--sh)}
.f-ico{width:54px;height:54px;border-radius:16px;background:var(--grad);color:#fff;display:grid;place-items:center;font-size:22px;margin-bottom:18px}
.feature h3{font-size:18px;margin-bottom:8px}
.feature p{font-size:14.5px}
.how{background:#fff;border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:24px}
.step{text-align:center;padding:10px 20px}
.step span{width:56px;height:56px;border-radius:50%;background:#fbeaf3;color:var(--brand);font-size:22px;font-weight:800;display:grid;place-items:center;margin:0 auto 16px}
.step h3{margin-bottom:8px}
.cta-band{background:var(--grad);border-radius:30px;padding:46px;color:#fff;display:flex;justify-content:space-between;align-items:center;gap:24px;margin:10px 0 80px;flex-wrap:wrap}
.cta-band h2{font-size:30px;margin-bottom:6px}.cta-band p{opacity:.92}
.footer{background:#150d24;color:#cfc6e0;padding:56px 0 24px}
.footer .logo{color:#fff}
.footer-grid{display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:30px}
.footer h4{color:#fff;margin-bottom:12px;font-size:15px}
.footer a:not(.logo){display:block;color:#cfc6e0;font-size:14px;margin-bottom:8px}
.footer a:hover{color:#fff}
.footer .muted{color:#9b91b0}
.footer-bottom{border-top:1px solid rgba(255,255,255,.1);margin-top:36px;padding-top:20px;font-size:13px;color:#8f86a6}
/* AUTH */
.auth{padding:40px 20px 70px;display:flex;justify-content:center}
.auth-card{display:grid;grid-template-columns:.9fr 1.1fr;max-width:980px;width:100%;background:#fff;border-radius:28px;overflow:hidden;box-shadow:var(--sh);border:1px solid var(--line)}
.auth-side{background:var(--grad);color:#fff;padding:44px;display:flex;flex-direction:column;justify-content:space-between;gap:30px}
.auth-side h2{font-size:30px;letter-spacing:.06em}
.auth-side p{opacity:.9;margin-top:6px}
.auth-side ul{list-style:none}
.auth-side li{padding:8px 0;font-weight:600}
.auth-side li i{margin-right:10px;opacity:.9}
.auth-form{padding:44px}
.auth-form h1{font-size:28px;margin-bottom:6px}
.prose h1{font-size:30px;margin-bottom:10px}
.prose h3{margin:24px 0 8px;font-size:18px}
.prose h3 i{color:var(--brand);width:24px}
.prose p{color:#3d3453;margin-bottom:10px}
.prose .lead{font-size:17px;margin:10px 0 0}
.toast{position:fixed;left:50%;bottom:30px;transform:translateX(-50%) translateY(120px);background:#1c1330;color:#fff;padding:13px 22px;border-radius:14px;font-weight:600;font-size:14px;z-index:300;transition:.3s;max-width:90vw;text-align:center}
.toast{opacity:0;visibility:hidden}.toast.show{transform:translateX(-50%) translateY(0);opacity:1;visibility:visible}
.scard-info .on-txt{color:#4ade80!important}
.bottomnav{display:none}
.hide-sm{}
/* RESPONSIVE */
@media(max-width:1020px){
  .navlinks a span{display:none}.navlinks a{padding:10px 12px}
  .discover-wrap{grid-template-columns:1fr}.discover-side{position:static;order:2;display:grid;grid-template-columns:1fr 1fr;gap:16px}.discover-side .card+.card{margin-top:0}
  .filter-grid{grid-template-columns:repeat(2,1fr)}
  .stat-grid,.perks{grid-template-columns:repeat(2,1fr)}
  .edit-grid{grid-template-columns:1fr}.edit-grid aside{position:static}
  .hero-grid{grid-template-columns:1fr}.hero-art{height:460px}.hero h1{font-size:42px}
  .features{grid-template-columns:repeat(2,1fr)}
}
@media(max-width:860px){
  body.app{padding-bottom:78px}
  .navlinks:not(.public-links){display:none}
  .public-links{display:none}
  .bottomnav{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:60;background:rgba(255,255,255,.97);backdrop-filter:blur(12px);border-top:1px solid var(--line);padding:6px 6px calc(6px + env(safe-area-inset-bottom))}
  .bottomnav a{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px;color:var(--muted);font-size:11px;font-weight:700;padding:6px 0;position:relative}
  .bottomnav a i{font-size:19px}
  .bottomnav a.active{color:var(--brand)}
  .bottomnav .badge{position:absolute;top:0;left:55%}
  .profile-grid{grid-template-columns:1fr}.gallery{position:static}
  .auth-card{grid-template-columns:1fr}.auth-side{display:none}
  .g3{grid-template-columns:repeat(2,1fr)}
  .chat-page{padding:0}.chat-shell{border-radius:0;border-left:0;border-right:0;height:calc(100vh - 68px - 78px);height:calc(100dvh - 68px - 78px)}
  .steps{grid-template-columns:1fr}
  .footer-grid{grid-template-columns:1fr 1fr}
  .hide-sm{display:none!important}
}
@media(max-width:560px){
  .page{padding:20px 14px 60px}
  .container{padding:0 14px}
  .g2,.g3{grid-template-columns:1fr}
  .ugrid{grid-template-columns:repeat(2,1fr);gap:10px}
  .ucard-meta b{font-size:14.5px}
  .filter-grid{grid-template-columns:1fr 1fr}
  .details{grid-template-columns:1fr}
  .discover-side{grid-template-columns:1fr}
  .deck{max-width:100%}
  .scard-info h3{font-size:24px}
  .stats,.features{grid-template-columns:1fr}.stats{margin-top:20px}
  .hero{padding:40px 0 60px}.hero h1{font-size:34px}.hero-art{height:420px;transform:scale(.88)}
  .section{padding:56px 14px}.section-head h2{font-size:28px}
  .cta-band{padding:30px}
  .auth-form{padding:28px 22px}
  .page-head h1{font-size:24px}
  .logo{font-size:18px}
  .card{padding:18px}
  .modal-box{padding:24px}
  .match-avs img{width:88px;height:88px}
}
/* ---------- live strip, live cards, profile live bar ---------- */
.live-strip{display:flex;gap:14px;overflow-x:auto;padding:4px 2px 14px;margin:0 0 10px;scrollbar-width:none}
.live-strip::-webkit-scrollbar{display:none}
.ls-item{display:flex;flex-direction:column;align-items:center;gap:4px;min-width:74px;color:var(--ink);text-decoration:none;font-size:12.5px}
.ls-item b{max-width:78px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:700}
.ls-item small{color:var(--muted);font-size:11px}
.ls-ring{position:relative;width:66px;height:66px;border-radius:50%;display:grid;place-items:center;background:var(--card);border:2px dashed var(--brand);color:var(--brand);font-size:22px}
.ls-ring.on{border:3px solid transparent;background:linear-gradient(var(--card),var(--card)) padding-box,linear-gradient(135deg,#ef4444,#ec4899) border-box}
.ls-ring img{width:56px;height:56px;border-radius:50%;object-fit:cover}
.ls-ring em{position:absolute;bottom:-6px;left:50%;transform:translateX(-50%);background:#ef4444;color:#fff;font-style:normal;font-size:9.5px;font-weight:800;letter-spacing:.06em;padding:1px 6px;border-radius:6px}
.ls-empty{align-self:center}
.live-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px}
.live-card{position:relative;display:block;aspect-ratio:3/4;border-radius:var(--r);overflow:hidden;box-shadow:var(--sh);background:#1c1330}
.live-card img{width:100%;height:100%;object-fit:cover}
.live-card::after{content:'';position:absolute;inset:0;background:linear-gradient(transparent 55%,rgba(0,0,0,.75))}
.lc-badge,.lv-badge{background:#ef4444;color:#fff;font-weight:800;font-size:11px;letter-spacing:.08em;padding:3px 8px;border-radius:8px}
.lc-badge{position:absolute;top:10px;left:10px;z-index:1}
.lc-eye{position:absolute;top:10px;right:10px;z-index:1;background:rgba(0,0,0,.45);color:#fff;font-size:12px;padding:3px 8px;border-radius:8px}
.lc-info{position:absolute;left:12px;right:12px;bottom:10px;z-index:1;color:#fff;display:flex;flex-direction:column}
.lc-info small{opacity:.85;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.live-bar{display:flex;align-items:center;gap:10px;margin:14px 0 4px;padding:12px 16px;border-radius:16px;background:linear-gradient(90deg,#ef4444,#ec4899);color:#fff;text-decoration:none}
.live-bar b{flex:1}
/* ---------- live page ---------- */
.live-page{display:flex;justify-content:center;padding:12px 12px 90px}
.live-stage{position:relative;width:100%;max-width:480px;aspect-ratio:9/16;max-height:calc(100vh - 120px);border-radius:24px;overflow:hidden;background:#0d0717;color:#fff}
.live-stage video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;background:#0d0717}
.live-stage video.mirror{transform:scaleX(-1)}
.lv-top{position:absolute;top:0;left:0;right:0;display:flex;align-items:center;gap:8px;padding:12px;background:linear-gradient(rgba(0,0,0,.55),transparent);z-index:3;flex-wrap:wrap}
.lv-host{display:flex;align-items:center;gap:8px;color:#fff;text-decoration:none;background:rgba(0,0,0,.35);padding:4px 10px 4px 4px;border-radius:24px;max-width:46%}
.lv-host img{width:32px;height:32px;border-radius:50%;object-fit:cover}
.lv-host b{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:14px}
.lv-follow{border:0;border-radius:20px;padding:6px 12px;font-weight:700;font-size:12.5px;background:var(--brand);color:#fff;cursor:pointer}
.lv-follow.following{background:rgba(255,255,255,.2)}
.lv-pill{background:rgba(0,0,0,.4);padding:3px 9px;border-radius:10px;font-size:12.5px}
.lv-close{margin-left:auto;color:#fff;width:34px;height:34px;border-radius:50%;display:grid;place-items:center;background:rgba(0,0,0,.35)}
.lv-title{position:absolute;top:64px;left:14px;right:14px;z-index:3;font-weight:700;text-shadow:0 1px 3px rgba(0,0,0,.6)}
.lv-wait{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;z-index:2;color:rgba(255,255,255,.85)}
.live-stage.playing .lv-wait{display:none}
.spinner{width:34px;height:34px;border:3px solid rgba(255,255,255,.25);border-top-color:#fff;border-radius:50%;animation:zspin 1s linear infinite}
@keyframes zspin{to{transform:rotate(360deg)}}
.lv-blur,.zc-blur{position:absolute;inset:0;z-index:2;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;text-align:center;padding:24px;background:rgba(13,7,23,.6);backdrop-filter:blur(40px);-webkit-backdrop-filter:blur(40px);font-weight:700}
.lv-blur i,.zc-blur i{font-size:34px}
.lv-sound{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);z-index:4;border:0;border-radius:24px;padding:12px 20px;background:rgba(0,0,0,.6);color:#fff;font-weight:700;cursor:pointer}
.lv-feed{position:absolute;left:12px;right:70px;bottom:72px;max-height:42%;overflow:hidden;display:flex;flex-direction:column;justify-content:flex-end;gap:6px;z-index:3;-webkit-mask-image:linear-gradient(transparent,#000 22%);mask-image:linear-gradient(transparent,#000 22%)}
.lv-c{display:flex;gap:8px;align-items:flex-start;font-size:13.5px;line-height:1.35;text-shadow:0 1px 2px rgba(0,0,0,.7)}
.lv-c img{width:26px;height:26px;border-radius:50%;object-fit:cover;flex:none}
.lv-c b{margin-right:6px;opacity:.85}
.lv-c.join{opacity:.75;font-size:12.5px}
.lv-box{position:absolute;left:10px;right:10px;bottom:12px;display:flex;gap:8px;z-index:3}
.lv-box input{flex:1;min-width:0;border:0;border-radius:24px;padding:11px 16px;background:rgba(255,255,255,.16);color:#fff;font:inherit;outline:none}
.lv-box input::placeholder{color:rgba(255,255,255,.7)}
.lv-box button{width:44px;height:44px;flex:none;border:0;border-radius:50%;background:rgba(255,255,255,.16);color:#fff;font-size:17px;cursor:pointer}
.lv-box .lv-heart{background:linear-gradient(135deg,#ff4d94,#e11d74)}
.lv-box .lv-gift{background:linear-gradient(135deg,#fbbf24,#f59e0b)}
.lv-c.gift{background:linear-gradient(90deg,rgba(255,77,148,.9),rgba(124,58,237,.9))!important;box-shadow:0 0 14px rgba(255,77,148,.45);font-weight:700}
.lv-c.hl{background:rgba(183,121,31,.45)!important;border:1px solid #ffc94d}.lv-c.hl b{color:#ffe08a!important}
.zgift{position:fixed;inset:0;z-index:9999;pointer-events:none;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px}
.zgift .zg-e{font-size:110px;filter:drop-shadow(0 0 40px rgba(255,77,148,.7));animation:zgPop 2.6s cubic-bezier(.2,1.4,.4,1) forwards}
.zgift .zg-t{background:linear-gradient(90deg,#ff4d94,#e11d74,#7c3aed);color:#fff;font-weight:800;padding:10px 18px;border-radius:30px;box-shadow:0 8px 24px rgba(0,0,0,.25);animation:zgIn 2.6s ease forwards;max-width:90vw;text-align:center}
@keyframes zgPop{0%{transform:scale(.2);opacity:0}15%{transform:scale(1.25);opacity:1}30%{transform:scale(1)}70%{transform:translateY(0);opacity:1}100%{transform:translateY(-38vh) scale(.8);opacity:0}}
@keyframes zgIn{0%{transform:translateX(-60vw);opacity:0}12%{transform:none;opacity:1}80%{opacity:1}100%{opacity:0}}
.g-main.gift-frame{box-shadow:inset 0 0 0 5px #ffc94d,0 0 26px rgba(255,176,32,.55)}
.gift-tags{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0}.gift-badge{display:inline-block;font-size:12.5px;font-weight:800;padding:4px 10px;border-radius:20px;background:#fdf2d0;color:#7a4f00}
.gift-badge.gold{background:#fde68a;color:#78350f}.gift-badge.silver{background:#e5e7eb;color:#374151}.gift-badge.bronze{background:#fed7aa;color:#7c2d12}.gift-badge.spot{background:linear-gradient(90deg,#ff4d94,#7c3aed);color:#fff}
.ucard-tag.gift{background:linear-gradient(135deg,#ff4d94,#7c3aed);font-size:13px}
.gift-wallet{display:grid;grid-template-columns:1fr 1fr 1.4fr;gap:14px;padding:20px;border-radius:22px;background:linear-gradient(135deg,#ff4d94,#e11d74 45%,#7c3aed);color:#fff;margin-bottom:14px}
.gift-wallet b{display:block;font-size:28px;font-weight:900}.gift-wallet span{opacity:.85;font-size:13px;font-weight:600}.gw-badge small{display:block;opacity:.9;margin:6px 0 5px}.gw-bar{display:block;height:7px;border-radius:7px;background:rgba(255,255,255,.3);overflow:hidden}.gw-bar em{display:block;height:100%;background:#fff}
.gift-h{font-size:19px;margin:20px 0 10px}.gift-rewards{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px}
.gift-reward{display:flex;align-items:center;gap:12px;margin:0!important}.gift-reward .gr-e{font-size:32px}.gift-reward>div{flex:1;min-width:0}.gift-reward small{display:block}.gift-reward .btn{white-space:nowrap}
.gift-app{display:flex;gap:14px;align-items:flex-start;margin:16px 0}.gift-app>i{font-size:28px;color:#16a34a}.g2x{display:grid;grid-template-columns:1fr 1.4fr;gap:14px}
.gift-recv{display:flex;flex-wrap:wrap;gap:10px}.gift-recv span{font-size:30px}.gift-recv b{font-size:13px;margin-left:2px}
.gift-line{display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px dashed var(--line)}.gift-line small{display:block}.gift-line b{white-space:nowrap}.gift-line b.pos{color:#16a34a}
@media(max-width:760px){.gift-wallet{grid-template-columns:1fr 1fr}.gw-badge{grid-column:1/-1}.g2x{grid-template-columns:1fr}}
.lv-hearts{position:absolute;right:14px;bottom:70px;width:44px;height:55%;pointer-events:none;z-index:3}
.lv-hearts i{position:absolute;bottom:0;left:10px;color:#ff4d94;font-size:22px;animation:zheart 2.2s ease-out forwards}
@keyframes zheart{0%{transform:translate(0,0) scale(.6);opacity:1}100%{transform:translate(var(--dx,-10px),-260px) scale(1.25);opacity:0}}
.lv-end{position:absolute;inset:0;z-index:5;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;text-align:center;padding:28px;background:rgba(13,7,23,.92)}
.lv-end>i{font-size:40px;color:#ff4d94}
.lv-end .btn-ghost{color:#fff;border-color:rgba(255,255,255,.3)}
.lv-warn,.zc-warn{position:absolute;left:12px;right:12px;top:64px;z-index:4;background:rgba(220,38,38,.88);color:#fff;padding:10px 12px;border-radius:12px;font-size:13px;font-weight:600}
.ls-setup{position:absolute;left:16px;right:16px;bottom:24px;z-index:3;display:flex;flex-direction:column;gap:10px;text-align:center}
.ls-setup input{border:0;border-radius:14px;padding:12px 14px;background:rgba(255,255,255,.16);color:#fff;font:inherit;outline:none}
.ls-setup input::placeholder{color:rgba(255,255,255,.75)}
.ls-setup p{opacity:.8}
.studio.on .ls-setup{display:none}
.ls-ctrls{position:absolute;right:12px;bottom:18px;z-index:3;display:flex;flex-direction:column;gap:10px}
.studio .lv-feed{right:76px;bottom:20px}
/* ---------- call screen ---------- */
.zcall{position:fixed;inset:0;z-index:9999;background:radial-gradient(circle at 50% 30%,#3b1b5e,#0d0717 70%);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center}
.zcall[hidden]{display:none}
body.in-call{overflow:hidden}
.zc-remote{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:0;pointer-events:none}
.zcall.is-video.has-remote .zc-remote{opacity:1}
.zc-local{position:absolute;right:16px;top:16px;width:120px;aspect-ratio:3/4;object-fit:cover;border-radius:16px;transform:scaleX(-1);z-index:3;background:#000;box-shadow:0 8px 24px rgba(0,0,0,.4);display:none}
.zcall.is-video:not(.phase-incoming) .zc-local{display:block}
.zc-info{position:relative;z-index:3;display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;padding:20px}
.zcall.is-video.has-remote.phase-active .zc-info{position:absolute;top:16px;left:16px;align-items:flex-start;padding:0}
.zc-av{width:120px;height:120px;border-radius:50%;object-fit:cover;border:4px solid rgba(255,255,255,.2)}
.zcall.phase-incoming .zc-av,.zcall.phase-ringing .zc-av{animation:zpulse 1.6s ease-in-out infinite}
@keyframes zpulse{50%{box-shadow:0 0 0 16px rgba(255,77,148,.15)}}
.zcall.is-video.has-remote.phase-active .zc-av{display:none}
.zc-name{font-size:24px}
.zc-status{opacity:.8;font-variant-numeric:tabular-nums}
.zc-ctrls{position:absolute;bottom:34px;left:0;right:0;display:flex;justify-content:center;gap:18px;z-index:4;flex-wrap:wrap}
.zc-btn{width:58px;height:58px;border-radius:50%;border:0;background:rgba(255,255,255,.18);color:#fff;font-size:21px;cursor:pointer;display:grid;place-items:center}
.zc-btn.off{background:#fff;color:#1c1330}
.zc-btn.zc-red{background:#ef4444}.zc-btn.zc-green{background:#16a34a}
.zcall [data-zc]{display:none}
.zcall.phase-incoming [data-zc=decline],.zcall.phase-incoming [data-zc=accept]{display:grid}
.zcall.phase-ringing [data-zc=end],.zcall.phase-connecting [data-zc=end],.zcall.phase-active [data-zc=end]{display:grid}
.zcall.phase-ringing [data-zc=mic],.zcall.phase-connecting [data-zc=mic],.zcall.phase-active [data-zc=mic]{display:grid}
.zcall.is-video.phase-ringing [data-zc=cam],.zcall.is-video.phase-connecting [data-zc=cam],.zcall.is-video.phase-active [data-zc=cam]{display:grid}
.zc-warn{top:auto;bottom:110px;z-index:5}
.zcall .zc-blur{z-index:2}
body:has(.live-page) .bottomnav{display:none}
@media(max-width:560px){.live-page{padding:0}.live-stage{border-radius:0;max-width:none;max-height:none;height:calc(100vh - 70px);height:calc(100dvh - 70px);aspect-ratio:auto}.zc-local{width:96px}}
CSS;
}

/* =====================================================================
 *  JAVASCRIPT — calls and live streams (signed-in members only)
 * ===================================================================== */
function js_push()
{ ?>
(function () {
  var P = window.Z && Z.push; if (!P) return;
  var can = 'serviceWorker' in navigator && 'Notification' in window && 'PushManager' in window && window.isSecureContext;
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } }
  function post(a, data) {
    var fd = new FormData(); fd.append('csrf', Z.csrf); for (var k in (data || {})) fd.append(k, data[k]);
    return fetch('?ajax=' + a, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.json(); });
  }
  var libs = null;
  function load() {
    if (libs) return libs;
    libs = new Promise(function (ok, bad) {
      var urls = [P.sdk + 'firebase-app-compat.js', P.sdk + 'firebase-messaging-compat.js'], i = 0;
      (function next() { if (i >= urls.length) return ok(); var s = document.createElement('script'); s.src = urls[i++]; s.onload = next; s.onerror = function () { libs = null; bad(new Error('load')); }; document.head.appendChild(s); })();
    });
    return libs;
  }
  // Gets this browser's push ID from Firebase and gives it to ZAVENTRA (again only when it changed).
  function register(ask) {
    return load().then(function () {
      if (!firebase.apps.length) firebase.initializeApp(P.cfg);
      return navigator.serviceWorker.register(P.sw);
    }).then(function (reg) {
      return firebase.messaging().getToken({vapidKey: P.vapid, serviceWorkerRegistration: reg});
    }).then(function (t) {
      if (!t) throw new Error('no token');
      var mark = Z.me + ':' + t;
      if (!ask && ls('zvPushTok') === mark) return true;
      return post('push_token', {token: t, ask: ask ? 1 : 0}).then(function (r) { if (r.ok) ls('zvPushTok', mark); return !!r.ok; });
    });
  }
  function turnOn() {
    return Notification.requestPermission().then(function (p) {
      if (p !== 'granted') { show(); return false; }
      return register(true).then(function (ok) { P.on = true; show(); if (window.toast) toast(ok ? 'Notifications are on 🔔' : 'Could not turn on notifications. Try again.'); return ok; });
    }).catch(function () { show(); if (window.toast) toast('Could not turn on notifications in this browser.'); });
  }
  // Settings card
  var card = document.getElementById('pushCard');
  function show() {
    if (!card) return;
    var st = card.querySelector('[data-push-state]'), on = card.querySelector('[data-push-on]'), test = card.querySelector('[data-push-test]'), off = card.querySelector('[data-push-off]');
    var perm = can ? Notification.permission : 'none', active = perm === 'granted' && ls('zvPushTok') && ls('zvPushTok').indexOf(Z.me + ':') === 0;
    on.hidden = !(can && perm !== 'denied' && !active); test.hidden = off.hidden = !active;
    st.textContent = !can ? 'This browser can’t show notifications. Use Chrome, Edge or Firefox on a computer or Android phone — or the ZAVENTRA app.'
      : perm === 'denied' ? 'Notifications are blocked for this site. Click the lock icon next to the web address → Notifications → Allow, then reload this page.'
      : active ? 'On — you get a notification for new messages, matches and calls, even when ZAVENTRA is closed.'
      : 'Get a notification for new messages, matches and calls, even when ZAVENTRA is closed.';
  }
  if (card) {
    card.querySelector('[data-push-on]').onclick = turnOn;
    card.querySelector('[data-push-test]').onclick = function () { post('push_test_me').then(function (r) { if (window.toast) toast(r.ok ? r.msg : (r.error || 'Could not send.')); }); };
    card.querySelector('[data-push-off]').onclick = function () { post('push_forget').then(function () { ls('zvPushTok', null); show(); if (window.toast) toast('Turned off in this browser.'); }); };
    show();
  }
  if (!can) return;
  // Already allowed: keep this browser's push ID up to date, silently.
  if (Notification.permission === 'granted') { register(false).then(show).catch(function () {}); return; }
  // Not asked yet: a friendly bar (browsers only allow the question after a click).
  var later = parseInt(ls('zvPushLater') || '0', 10);
  if (Notification.permission !== 'default' || card || document.querySelector('.live-page') || Date.now() - later < 7 * 864e5) return;
  setTimeout(function () {
    var b = document.createElement('div'); b.className = 'push-bar'; b.id = 'pushBar';
    b.innerHTML = '<i class="fa-solid fa-bell"></i><span>Get notified when someone messages you — even when ZAVENTRA is closed.</span><button type="button" class="btn btn-primary btn-sm">Turn on</button><button type="button" class="x" aria-label="Not now">✕</button>';
    b.querySelector('.btn').onclick = function () { b.remove(); turnOn(); };
    b.querySelector('.x').onclick = function () { b.remove(); ls('zvPushLater', String(Date.now())); };
    document.body.appendChild(b);
  }, 2500);
})();
<?php }

function js_rtc()
{
    echo <<<'JS'
(function(){
'use strict';
/* ZAVENTRA website: voice / video calls and live streams. Same api.php routes and the same WebRTC signalling as
 * the Android app, so website and app members call and watch each other. Live video goes through the live server
 * (LiveKit) when the server is set up, phone-to-phone otherwise. A free on-device check (nsfwjs, run in this
 * browser) hides nudity and ends calls / lives that show it. Frames stay in the browser, except up to 3 flagged
 * frames that are sent with the report when nudity ends a call or live, so an admin can check it. */
const Z = window.Z || {};
if (!Z.logged || !Z.api) return;
const $ = (s, r) => (r || document).querySelector(s);
const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
const say = m => (window.toast ? window.toast(m) : alert(m));
let TOKEN = Z.api.token;

/* ---------------- libraries (free, loaded only when needed) ---------------- */
const CDN = 'https://cdn.jsdelivr.net/npm/';
const LIBS = {
  livekit: [CDN + 'livekit-client@2.26.3/dist/livekit-client.umd.js'],
  nsfw: [CDN + 'nsfwjs@4.4.0/dist/models/mobilenet_v2/model.min.js', CDN + 'nsfwjs@4.4.0/dist/models/mobilenet_v2/group1-shard1of1.min.js', CDN + 'nsfwjs@4.4.0/dist/browser/nsfwjs.min.js']
};
const loading = {};
function script(src){
  if (!loading[src]) loading[src] = new Promise((ok, no) => {
    const s = document.createElement('script'); s.src = src; s.async = false; s.crossOrigin = 'anonymous';
    s.onload = ok; s.onerror = () => { delete loading[src]; no(new Error('Could not load ' + src)); };
    document.head.appendChild(s);
  });
  return loading[src];
}
async function lib(name){ for (const s of LIBS[name]) await script(s); }

/* ---------------- api.php ---------------- */
async function api(route, data, get, retried){
  let url = Z.api.url + route;
  if (get) url += '&' + new URLSearchParams(get).toString();
  const h = {'Accept': 'application/json', 'Authorization': 'Bearer ' + TOKEN, 'X-Auth-Token': TOKEN, 'X-App-Version': '2.2.0', 'X-Client': 'web'};
  const opt = {method: data ? 'POST' : 'GET', headers: h, credentials: 'same-origin'};
  if (data){ h['Content-Type'] = 'application/json'; opt.body = JSON.stringify(data); }
  if (data && data._keepalive){ delete data._keepalive; opt.body = JSON.stringify(data); opt.keepalive = true; }
  let r, j;
  try { r = await fetch(url, opt); j = await r.json(); }
  catch (e) { const er = new Error('No connection. Check your internet.'); er.code = 'network'; throw er; }
  if (r.status === 401 && !retried && window.zpost){
    const t = await window.zpost('api_token', {}).catch(() => null);
    if (t && t.ok && t.token){ TOKEN = t.token; return api(route, data, get, true); }
  }
  if (!r.ok || !j || j.ok === false){ const er = new Error((j && j.error) || 'Something went wrong.'); er.code = (j && j.code) || ''; er.status = r.status; er.data = j || {}; throw er; }
  return j;
}
const sig = (kind, payload, to) => { const o = {kind: kind, payload: JSON.stringify(payload)}; if (to) o.to = to; return o; };
const iceOf = c => ({candidate: c.candidate, sdpMid: c.sdpMid, sdpMLineIndex: c.sdpMLineIndex});

/* ---------------- free on-device safety check ---------------- */
const Guard = {
  _p: null, rules: null, model: null, _c: null,
  load(){
    if (!this._p) this._p = (async () => {
      const rules = api('safety').then(r => { this.rules = r.safety || {}; }).catch(() => { this.rules = {}; });
      await lib('nsfw');
      this.model = await window.nsfwjs.load('MobileNetV2');
      await rules;
      return this;
    })().catch(e => { this._p = null; throw e; });
    return this._p;
  },
  /* What one frame of a <video> shows: {nsfw, sexy}. */
  async frame(video){
    if (!video || video.readyState < 2 || !video.videoWidth) return null;
    await this.load();
    const c = this._c || (this._c = document.createElement('canvas'));
    c.width = 320; c.height = Math.max(1, Math.round(320 * video.videoHeight / video.videoWidth));
    c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
    const p = {};
    (await this.model.classify(c)).forEach(x => { p[x.className] = x.probability; });
    return {nsfw: (p.Porn || 0) + (p.Hentai || 0), sexy: p.Sexy || 0};
  },
  judge(f){
    const r = this.rules || {};
    const nm = parseFloat(r.nsfw) || 0.9;
    if (f.nsfw >= nm) return {kind: 'nsfw', score: f.nsfw, ban: true};
    if (f.sexy >= Math.max(parseFloat(r.parts) || 0.6, 0.85)) return {kind: 'SEXY', score: f.sexy, ban: false}; // underwear / swimwear: hidden, never banned
    return null;
  },
  /* Keep a small JPEG of a flagged frame (memory only, last 3) for the admin's review. */
  keep(list, video){
    try {
      if (!video || !video.videoWidth) return;
      const k = document.createElement('canvas'), sc = Math.min(1, 480 / Math.max(video.videoWidth, video.videoHeight));
      k.width = Math.max(1, Math.round(video.videoWidth * sc)); k.height = Math.max(1, Math.round(video.videoHeight * sc));
      k.getContext('2d').drawImage(video, 0, 0, k.width, k.height);
      const d = k.toDataURL('image/jpeg', 0.72);
      if (d.indexOf('data:image/jpeg') === 0){ list.push(d.split(',')[1]); if (list.length > 3) list.shift(); }
    } catch (e) {} // a cross-origin or blank video: nothing to keep
  },
  /* 2 of the last 3 checks with a banned problem */
  strike(hits, kind){ hits.push(kind || null); if (hits.length > 3) hits.shift(); const real = hits.filter(Boolean); return real.length >= 2 ? real[real.length - 1] : null; }
};
window.ZGuard = Guard;

/* ---------------- sounds (no files: a tone made by the browser) ---------------- */
let AC = null;
function ac(){ try { AC = AC || new (window.AudioContext || window.webkitAudioContext)(); if (AC.state === 'suspended') AC.resume(); } catch (e) {} return AC; }
document.addEventListener('pointerdown', ac, {once: true});
function tone(freqs, dur, vol){ const a = ac(); if (!a || a.state !== 'running') return; const g = a.createGain(); g.gain.value = vol || 0.07; g.connect(a.destination); freqs.forEach(f => { const o = a.createOscillator(); o.frequency.value = f; o.connect(g); o.start(); o.stop(a.currentTime + dur); }); }
let ringT = null, backT = null;
function ring(on){ clearInterval(ringT); ringT = null; if (on){ const b = () => { tone([440, 480], 0.9); setTimeout(() => tone([440, 480], 0.9), 1100); }; b(); ringT = setInterval(b, 3500); } }
function ringback(on){ clearInterval(backT); backT = null; if (on){ const b = () => tone([425], 1.0, 0.05); b(); backT = setInterval(b, 4000); } }

/* =====================================================================
 *  CALLS
 * ===================================================================== */
const zc = $('#zCall');
let C = null;
const ignored = new Set();
const zq = s => $(s, zc);
const fmt = ms => { const t = Math.floor(ms / 1000), h = Math.floor(t / 3600), m = Math.floor(t / 60) % 60, s2 = t % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s2).padStart(2, '0'); };

function cRender(){
  if (!C || !zc) return;
  zc.className = 'zcall phase-' + C.phase + (C.video ? ' is-video' : ' is-voice') + (C.remoteVideo && !C.peerCamOff ? ' has-remote' : '');
  zq('.zc-name').textContent = C.peer.name || '';
  const av = zq('.zc-av'), src = C.peer.photo || initialAvatar(C.peer);
  if (av.getAttribute('src') !== src) av.src = src;
  let st = C.text || ({incoming: C.video ? 'Incoming video call…' : 'Incoming voice call…', ringing: 'Ringing…', connecting: 'Connecting…', active: fmt(Date.now() - (C.since || Date.now()))}[C.phase] || '');
  if (C.phase === 'active' && C.reconnecting) st = 'Reconnecting…';
  if (C.phase === 'active' && C.peerMuted) st += ' · ' + (C.peer.name || '') + ' is muted';
  if (C.phase === 'active' && C.peerCamOff && C.video) st += ' · camera off';
  zq('.zc-status').textContent = st;
  zq('[data-zc=mic]').classList.toggle('off', !C.mic);
  zq('[data-zc=cam]').classList.toggle('off', !C.cam);
  zq('.zc-blur').hidden = !C.peerBlur; zq('.zc-blur span').textContent = C.blurWhy || '';
  zq('.zc-warn').hidden = !C.selfWarn;
}
/* members without a photo: their initial on a gradient, like the rest of the website */
function initialAvatar(u){
  const pal = [['#ff3d8b', '#7c3aed'], ['#f97316', '#e11d74'], ['#06b6d4', '#7c3aed'], ['#10b981', '#0ea5e9'], ['#8b5cf6', '#ec4899']];
  const c = pal[(parseInt(u.id, 10) || 0) % pal.length], ch = esc(((u.name || '?').trim()[0] || '?').toUpperCase());
  return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' + c[0] + '"/><stop offset="1" stop-color="' + c[1] + '"/></linearGradient></defs><rect width="200" height="200" fill="url(#g)"/><text x="100" y="135" font-size="100" text-anchor="middle" fill="#fff" font-family="Arial,Helvetica,sans-serif" font-weight="700">' + ch + '</text></svg>');
}
function cOpen(){ zc.hidden = false; document.body.classList.add('in-call'); cRender(); }
function cClose(){ zc.hidden = true; document.body.classList.remove('in-call'); zq('#zcRemote').srcObject = null; zq('#zcLocal').srcObject = null; }
function newCall(call, user, ice, outgoing){
  return {id: call.id, peer: user || {name: 'ZAVENTRA member'}, ice: ice || [], video: call.type === 'video', outgoing: outgoing, phase: outgoing ? 'ringing' : 'incoming',
    mic: true, cam: call.type === 'video', outbox: [], after: 0, pending: [], remoteSet: false, hitsPeer: [], hitsSelf: []};
}
function media(video, hd){
  return navigator.mediaDevices.getUserMedia({audio: {echoCancellation: true, noiseSuppression: true, autoGainControl: true},
    video: video ? {facingMode: 'user', width: {ideal: hd ? 1280 : 960}, height: {ideal: hd ? 720 : 540}, frameRate: {ideal: hd ? 30 : 24}} : false});
}
function showLocal(){ if (C && C.video && C.local){ const l = zq('#zcLocal'); l.srcObject = C.local; l.play().catch(() => {}); } }

function newPc(){
  const c = C;
  const pc = new RTCPeerConnection({iceServers: c.ice});
  c.local.getTracks().forEach(t => pc.addTrack(t, c.local));
  pc.onicecandidate = e => { if (e.candidate && e.candidate.candidate) c.outbox.push(sig('ice', iceOf(e.candidate))); };
  pc.ontrack = e => {
    const r = zq('#zcRemote');
    if (e.streams[0] && r.srcObject !== e.streams[0]){ r.srcObject = e.streams[0]; r.play().catch(() => {}); }
    if (e.track.kind === 'video'){ c.remoteVideo = true; cRender(); }
  };
  pc.onconnectionstatechange = () => {
    if (c !== C || c.closing) return;
    const s = pc.connectionState;
    if (s === 'connected'){ clearTimeout(c.dropT); c.reconnecting = false; onConnected(); cRender(); }
    else if (s === 'disconnected'){ c.reconnecting = true; cRender(); clearTimeout(c.dropT); c.dropT = setTimeout(() => finish('Connection lost', true), 15000); }
    else if (s === 'failed') finish('Connection lost', true);
  };
  c.pc = pc;
  c.flushT = setInterval(flush, 350);
}

async function startCall(to, type){
  if (C){ say('You are already in a call.'); return; }
  if (!window.RTCPeerConnection || !navigator.mediaDevices){ say('This browser cannot make calls. Try Chrome, Edge, Firefox or Safari.'); return; }
  const video = type === 'video';
  ac();
  let local;
  try { local = await media(video); }
  catch (e) { say(video ? 'Allow the camera and microphone to make video calls.' : 'Allow the microphone to make calls.'); return; }
  let r;
  try { r = await api('call/start', {to: to, type: video ? 'video' : 'voice'}); }
  catch (e) {
    local.getTracks().forEach(t => t.stop());
    say(e.message);
    if (e.code === 'call_premium') setTimeout(() => { location.href = '?page=premium'; }, 2200);
    return;
  }
  C = newCall(r.call, r.user, r.ice_servers, true);
  C.local = local;
  if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission().catch(() => {});
  cOpen(); showLocal(); ringback(true);
  try {
    newPc();
    const o = await C.pc.createOffer({offerToReceiveAudio: true, offerToReceiveVideo: video});
    await C.pc.setLocalDescription(o);
    await api('call/signal', {id: C.id, signals: [sig('offer', {type: o.type, sdp: o.sdp})]});
    poll(1000);
  } catch (e) { finish('Could not start the call', true); }
}

async function checkIncoming(){
  if (C) return;
  try {
    const r = await api('call/incoming');
    if (!r.call || C || ignored.has(r.call.id)) return;
    C = newCall(r.call, r.user, r.ice_servers, false);
    cOpen(); ring(true);
    if (document.hidden && 'Notification' in window && Notification.permission === 'granted'){
      try { const n = new Notification(C.video ? '📹 Incoming video call' : '📞 Incoming voice call', {body: (C.peer.name || 'Someone') + ' is calling you…', tag: 'zcall'}); n.onclick = () => { window.focus(); n.close(); }; } catch (e) {}
    }
    poll(1500);
  } catch (e) {}
}

async function accept(){
  const c = C;
  if (!c || c.phase !== 'incoming') return;
  ring(false); c.phase = 'connecting'; cRender();
  try { c.local = await media(c.video); }
  catch (e) { say(c.video ? 'Allow the camera and microphone to answer video calls.' : 'Allow the microphone to answer calls.'); return decline(); }
  try { await api('call/answer', {id: c.id}); }
  catch (e) { c.local.getTracks().forEach(t => t.stop()); return finish(e.code === 'call_over' ? 'Call ended' : e.message); }
  showLocal(); newPc(); c.after = 0; poll(100);
}
function decline(){ if (!C) return; ring(false); api('call/reject', {id: C.id}).catch(() => {}); finish('Call declined'); }
function hangUp(){ if (C) finish(C.phase === 'active' ? 'Call ended' : 'Call cancelled', true); }

function poll(ms){ const c = C; if (!c || c.closing) return; clearTimeout(c.pollT); c.pollT = setTimeout(() => pollNow(c), ms); }
async function pollNow(c){
  if (c !== C || c.closing || c.polling) return;
  c.polling = true;
  try {
    if (c.phase === 'incoming'){
      const r = await api('call', null, {id: c.id});
      const st = r.call.status;
      if (st !== 'ringing') finish(st === 'accepted' ? 'Answered on another device' : 'Missed call from ' + (c.peer.name || ''));
    } else {
      const r = await api('call/poll', null, {id: c.id, after: c.after});
      const st = r.call.status;
      // declined / no answer / cancelled first: the "bye" that comes with them would only say "cancelled"
      if (st === 'rejected') finish((c.peer.name || 'They') + ' declined the call');
      else if (st === 'missed') finish('No answer');
      else if (st === 'cancelled') finish('Call cancelled');
      for (const s of r.signals || []){ if (c.closing) break; c.after = s.id; await onSignal(c, s.kind, s.payload); }
      if (!c.closing){
        if (st === 'accepted' && c.phase === 'ringing'){ ringback(false); c.phase = 'connecting'; cRender(); }
        if (st === 'ended') finish('Call ended');
      }
    }
  } catch (e) { if (e.code === 'call_missing' || e.status === 404) finish('Call ended'); }
  c.polling = false;
  if (!c.closing && c === C) poll({incoming: 1500, ringing: 1200, connecting: 600}[c.phase] || 2500);
}
async function onSignal(c, kind, payload){
  let p = {};
  try { p = JSON.parse(payload || '{}') || {}; } catch (e) {}
  const pc = c.pc;
  try {
    if (kind === 'offer'){
      if (!pc || c.outgoing) return;
      await pc.setRemoteDescription({type: p.type || 'offer', sdp: p.sdp});
      c.remoteSet = true; await drain(c);
      const a = await pc.createAnswer();
      await pc.setLocalDescription(a);
      await api('call/signal', {id: c.id, signals: [sig('answer', {type: a.type, sdp: a.sdp})]});
    } else if (kind === 'answer'){
      if (!pc || !c.outgoing || c.remoteSet) return;
      await pc.setRemoteDescription({type: p.type || 'answer', sdp: p.sdp});
      c.remoteSet = true; await drain(c);
    } else if (kind === 'ice'){
      const cand = {candidate: p.candidate, sdpMid: p.sdpMid, sdpMLineIndex: p.sdpMLineIndex};
      if (c.remoteSet && pc){ try { await pc.addIceCandidate(cand); } catch (e) {} } else c.pending.push(cand);
    } else if (kind === 'cam'){ c.peerCamOff = p.on === false; cRender(); }
    else if (kind === 'mute'){ c.peerMuted = p.on === true; cRender(); }
    else if (kind === 'gift'){ giftBurst(p.emoji, (p.from_name || 'They') + ' sent you ' + (p.emoji || '') + ' ' + (p.name || 'a gift')); if (p.points) say('+' + p.points + ' gift points 🎁 — use them in Gifts'); }
    else if (kind === 'bye'){ finish(p.reason === 'nudity' ? 'Call ended for safety: nudity or sexual content was detected.' : (c.phase === 'active' ? 'Call ended' : 'Call cancelled')); }
  } catch (e) {}
}
async function drain(c){ for (const x of c.pending.splice(0)){ try { await c.pc.addIceCandidate(x); } catch (e) {} } }
async function flush(){
  const c = C;
  if (!c || c.closing || c.flushing || !c.outbox.length) return;
  c.flushing = true;
  const b = c.outbox.splice(0);
  try { await api('call/signal', {id: c.id, signals: b}); } catch (e) { if (!c.closing) c.outbox.unshift(...b); }
  c.flushing = false;
}
function onConnected(){
  const c = C;
  if (!c || c.phase === 'active' || c.closing) return;
  ringback(false);
  c.phase = 'active'; c.since = Date.now();
  c.clockT = setInterval(cRender, 1000);
  if (c.video) c.safetyT = setInterval(() => callSafety(c), 1500);
  cRender();
}
async function callSafety(c){
  if (c !== C || c.closing || c.phase !== 'active' || c.safetyBusy) return;
  c.safetyBusy = true;
  try {
    if (c.remoteVideo && !c.peerCamOff){
      const f = await Guard.frame(zq('#zcRemote'));
      if (f && c === C && !c.closing){
        const j = Guard.judge(f);
        c.peerBlur = !!j;
        c.blurWhy = j ? 'Video hidden for safety' : '';
        cRender();
        if (j && j.ban) Guard.keep(c.shotsPeer || (c.shotsPeer = []), zq('#zcRemote'));
        const v = Guard.strike(c.hitsPeer, j && j.ban ? j.kind : null);
        if (v && j) return await callViolation(c, 'peer', j.score, v);
      }
    }
    if (c.cam && !c.closing){
      const f = await Guard.frame(zq('#zcLocal'));
      if (f && c === C && !c.closing){
        const j = Guard.judge(f);
        c.selfWarn = !!j;
        cRender();
        if (j && j.ban) Guard.keep(c.shotsSelf || (c.shotsSelf = []), zq('#zcLocal'));
        const v = Guard.strike(c.hitsSelf, j && j.ban ? j.kind : null);
        if (v && j) return await callViolation(c, 'self', j.score, v);
      }
    }
  } catch (e) {} finally { c.safetyBusy = false; }
}
async function callViolation(c, who, score, kind){
  clearInterval(c.safetyT);
  let r = {};
  const shots = (who === 'self' ? c.shotsSelf : c.shotsPeer) || [];
  try { r = await api('call/violation', Object.assign({id: c.id, who: who, score: score.toFixed(3), kind: kind}, shots.length ? {shots: shots} : {})); } catch (e) {}
  c.shotsSelf = []; c.shotsPeer = [];
  finish(who === 'self' ? 'Call ended: nudity was detected on your camera. Nudity and sexual content are not allowed.'
    : (r.action === 'suspended' ? 'Call ended: nudity was detected. The account has been suspended.' : 'Call ended: nudity or sexual content was detected. The account has been reported and banned.'));
  if (r.banned === 'me') setTimeout(() => { alert(r.action === 'suspended' ? 'Your account has been suspended for showing nudity in a video call. It stays suspended until an administrator reviews it.' : 'Your account has been banned for showing nudity in a video call.'); location.reload(); }, 1800);
}
function finish(text, tell){
  const c = C;
  if (!c || c.closing) return;
  c.closing = true;
  ring(false); ringback(false);
  clearTimeout(c.pollT); clearTimeout(c.dropT); clearInterval(c.flushT); clearInterval(c.clockT); clearInterval(c.safetyT);
  if (tell) api('call/end', {id: c.id}).catch(() => {});
  try { if (c.pc) c.pc.close(); } catch (e) {}
  if (c.local) c.local.getTracks().forEach(t => t.stop());
  ignored.add(c.id);
  c.phase = 'ended'; c.text = text; cRender();
  setTimeout(() => { if (C === c){ C = null; cClose(); } }, 2000);
}
if (zc){
  zc.addEventListener('click', e => {
    const b = e.target.closest('[data-zc]'); if (!b || !C) return;
    const k = b.dataset.zc;
    if (k === 'accept') accept();
    else if (k === 'decline') decline();
    else if (k === 'end') hangUp();
    else if (k === 'mic'){ C.mic = !C.mic; (C.local ? C.local.getAudioTracks() : []).forEach(t => { t.enabled = C.mic; }); C.outbox.push(sig('mute', {on: !C.mic})); cRender(); }
    else if (k === 'cam'){ C.cam = !C.cam; (C.local ? C.local.getVideoTracks() : []).forEach(t => { t.enabled = C.cam; }); C.outbox.push(sig('cam', {on: C.cam})); cRender(); }
  });
  document.addEventListener('click', e => { const b = e.target.closest('[data-call]'); if (!b) return; e.preventDefault(); startCall(parseInt(b.dataset.to, 10), b.dataset.call); });
  window.addEventListener('beforeunload', () => { if (C && !C.closing) api(C.phase === 'incoming' ? 'call/reject' : 'call/end', {id: C.id, _keepalive: true}).catch(() => {}); });
  checkIncoming();
  setInterval(checkIncoming, 4000);
}
window.ZCall = {start: startCall, state: () => C};

/* =====================================================================
 *  LIVE — shared bits
 * ===================================================================== */
function feedAdd(S, c, anim){
  if (!c || (c.id && S.seen.has(c.id))) return;
  if (c.id) S.seen.add(c.id);
  if (c.kind === 'heart') return;
  const gift = c.kind === 'gift' && c.gift;
  if (gift && anim !== false) giftBurst(c.gift.emoji, c.name + ' sent ' + c.gift.emoji + ' ' + c.gift.name);
  const d = document.createElement('div');
  d.className = 'lv-c' + (c.kind === 'join' ? ' join' : '') + (gift ? ' gift' : '') + (c.highlight ? ' hl' : '');
  const text = gift ? 'sent ' + c.gift.emoji + ' ' + c.gift.name : (c.kind === 'join' ? 'joined 👋' : c.body);
  d.innerHTML = (c.photo ? '<img src="' + esc(c.photo) + '" alt="">' : '') + '<span><b>' + esc(c.name) + (BADGE[c.badge] ? ' ' + BADGE[c.badge] : '') + '</b>' + esc(text) + '</span>';
  S.feed.appendChild(d);
  while (S.feed.children.length > 40) S.feed.removeChild(S.feed.firstChild);
}
/* A big gift that pops up and floats away, with "Amina sent 🌹 Rose" (one after another). */
const giftQ = []; let giftBusy = false;
function giftBurst(emoji, text){
  giftQ.push([emoji || '🎁', text || '']); if (giftQ.length > 6) giftQ.shift();
  if (!giftBusy) giftNext();
}
function giftNext(){
  const g = giftQ.shift(); if (!g){ giftBusy = false; return; }
  giftBusy = true;
  const d = document.createElement('div'); d.className = 'zgift';
  d.innerHTML = '<div class="zg-e">' + esc(g[0]) + '</div><div class="zg-t">' + esc(g[1]) + '</div>';
  document.body.appendChild(d);
  setTimeout(() => { d.remove(); giftNext(); }, 2600);
}
const BADGE = {gold: '🥇', silver: '🥈', bronze: '🥉'};
function floatHeart(box){ if (!box) return; const i = document.createElement('i'); i.className = 'fa-solid fa-heart'; i.style.setProperty('--dx', (Math.random() * 40 - 30) + 'px'); box.appendChild(i); setTimeout(() => i.remove(), 2300); }
function setText(root, key, v){ const el = $('[data-lv=' + key + ']', root); if (el) el.textContent = v; }

/* =====================================================================
 *  LIVE — watching (free)
 * ===================================================================== */
const stage = $('#liveStage');
if (stage && stage.dataset.on === '1') liveWatch(stage);
async function liveWatch(st){
  const id = parseInt(st.dataset.live, 10), hostId = parseInt(st.dataset.host, 10);
  const v = $('#lvVideo', st);
  const S = {id: id, seen: new Set(), feed: $('#lvFeed', st), hearts: 0, viewers: 0, after: 0, cafter: 0, out: [], pending: [], hits: [], ended: false};
  const stats = () => { setText(st, 'viewers', S.viewers); setText(st, 'hearts', S.hearts); };
  const playing = on => { st.classList.toggle('playing', on); };
  const sound = need => { $('.lv-sound', st).hidden = !need; };
  function end(text){
    if (S.ended) return;
    S.ended = true;
    [S.pollT, S.flushT, S.guardT].forEach(clearInterval); clearTimeout(S.retryT);
    try { if (S.pc) S.pc.close(); } catch (e) {}
    if (S.room) S.room.disconnect().catch(() => {});
    const e = $('.lv-end', st); $('h3', e).textContent = text; e.hidden = false;
  }
  async function check(){
    if (S.ended) return;
    try {
      const r = await api('live/poll', null, {id: id, after: S.after, cafter: S.cafter});
      const l = r.live;
      (r.comments || []).forEach(c => { S.cafter = Math.max(S.cafter, c.id); feedAdd(S, c); });
      S.viewers = l.viewers; S.hearts = Math.max(S.hearts, l.hearts); stats();
      if (l.status !== 'live') return end(l.end_reason === 'safety' ? 'This live was stopped for safety.' : 'This live has ended.');
      for (const s of r.signals || []){ S.after = Math.max(S.after, s.id); await p2pSignal(s); }
    } catch (e) { if (e.code === 'live_over' || e.status === 404) end('This live has ended.'); }
  }
  let r;
  try { r = await api('live/join', {id: id}); }
  catch (e) { return end(e.code === 'live_full' ? e.message : (e.code === 'network' ? e.message : 'This live has ended.')); }
  (r.comments || []).forEach(c => { S.cafter = Math.max(S.cafter, c.id); feedAdd(S, c, false); });
  S.viewers = r.live.viewers; S.hearts = r.live.hearts; stats();
  if (r.lk){
    // live video server: picture, comments and counts all come through the room
    try { await lib('livekit'); } catch (e) { return end('Could not reach the live server. Please try again.'); }
    const LK = window.LivekitClient;
    const room = new LK.Room({adaptiveStream: true, dynacast: true});
    S.room = room;
    room.on(LK.RoomEvent.TrackSubscribed, track => {
      if (track.kind === 'video'){ track.attach(v); playing(true); }
      else if (track.kind === 'audio'){ const a = track.attach(); a.hidden = true; st.appendChild(a); }
    });
    room.on(LK.RoomEvent.TrackUnsubscribed, track => { track.detach(); if (track.kind === 'video') playing(false); });
    room.on(LK.RoomEvent.AudioPlaybackStatusChanged, () => sound(!room.canPlaybackAudio));
    room.on(LK.RoomEvent.DataReceived, payload => {
      let m; try { m = JSON.parse(new TextDecoder().decode(payload)); } catch (e) { return; }
      if (m.t === 'c') feedAdd(S, m.c);
      else if (m.t === 'h'){ if (m.user_id !== Z.me){ S.hearts = Math.max(S.hearts, m.hearts || 0); stats(); floatHeart($('#lvHearts', st)); } }
      else if (m.t === 's'){ S.viewers = m.viewers; S.hearts = Math.max(S.hearts, m.hearts || 0); stats(); }
      else if (m.t === 'end') end(m.reason === 'safety' ? 'This live was stopped for safety.' : 'This live has ended.');
    });
    room.on(LK.RoomEvent.ParticipantDisconnected, p => { if (p.identity === 'u' + hostId) setTimeout(check, 35000); });
    $('.lv-sound', st).onclick = () => { room.startAudio().then(() => sound(false)).catch(() => {}); };
    try { await room.connect(r.lk.url, r.lk.token); }
    catch (e) { return end('Could not reach the live server. Please try again.'); }
    room.on(LK.RoomEvent.Disconnected, () => { if (!S.ended) check(); });
    sound(!room.canPlaybackAudio);
  } else {
    // phone to phone: the host's device sends us an offer
    S.ice = r.ice || []; S.after = r.after || 0;
    v.muted = true; sound(true);
    $('.lv-sound', st).onclick = () => { v.muted = false; v.play().catch(() => {}); sound(false); };
    S.pollT = setInterval(check, 1000);
    S.flushT = setInterval(async () => {
      if (!S.out.length || S.ended || S.flushing) return;
      S.flushing = true; const b = S.out.splice(0);
      try { await api('live/signal', {id: id, signals: b}); } catch (e) { S.out.unshift(...b); }
      S.flushing = false;
    }, 400);
    const retry = () => { if (S.ended || st.classList.contains('playing')) return; api('live/join', {id: id}).catch(() => {}); S.retryT = setTimeout(retry, 12000); };
    S.retryT = setTimeout(retry, 12000);
  }
  async function p2pSignal(s){
    let p = {}; try { p = JSON.parse(s.payload || '{}') || {}; } catch (e) {}
    try {
      if (s.kind === 'offer'){
        if (S.pc){ try { S.pc.close(); } catch (e) {} }
        const pc = new RTCPeerConnection({iceServers: S.ice});
        S.pc = pc; S.remoteSet = false; S.pending = [];
        pc.ontrack = e => { if (e.streams[0] && v.srcObject !== e.streams[0]){ v.srcObject = e.streams[0]; v.play().catch(() => {}); } if (e.track.kind === 'video') playing(true); };
        pc.onicecandidate = e => { if (e.candidate && e.candidate.candidate) S.out.push(sig('ice', iceOf(e.candidate))); };
        pc.onconnectionstatechange = () => { if (pc.connectionState === 'failed' && pc === S.pc) playing(false); };
        await pc.setRemoteDescription({type: 'offer', sdp: p.sdp});
        S.remoteSet = true;
        for (const x of S.pending.splice(0)){ try { await pc.addIceCandidate(x); } catch (e) {} }
        const a = await pc.createAnswer();
        await pc.setLocalDescription(a);
        S.out.push(sig('answer', {type: a.type, sdp: a.sdp}));
      } else if (s.kind === 'ice'){
        const c = {candidate: p.candidate, sdpMid: p.sdpMid, sdpMLineIndex: p.sdpMLineIndex};
        if (S.pc && S.remoteSet){ try { await S.pc.addIceCandidate(c); } catch (e) {} } else S.pending.push(c);
      }
    } catch (e) {}
  }
  // the free safety check on the host's video
  S.guardT = setInterval(async () => {
    if (S.ended || S.gBusy || !st.classList.contains('playing')) return;
    S.gBusy = true;
    try {
      const f = await Guard.frame(v);
      if (f && !S.ended){
        const j = Guard.judge(f);
        $('.lv-blur', st).hidden = !j;
        if (j && j.ban) Guard.keep(S.shots || (S.shots = []), v);
        const k = Guard.strike(S.hits, j && j.ban ? j.kind : null);
        if (k && j){
          clearInterval(S.guardT);
          api('live/violation', Object.assign({id: id, who: 'host', kind: k, score: j.score.toFixed(3)}, S.shots && S.shots.length ? {shots: S.shots} : {})).catch(() => {});
          S.shots = [];
          end('This live was stopped: nudity or sexual content was detected. The host has been reported and suspended.');
        }
      }
    } catch (e) {} finally { S.gBusy = false; }
  }, 1500);
  // comments + hearts
  const box = $('#lvBox', st), inp = $('input', box);
  box.addEventListener('submit', async e => {
    e.preventDefault();
    const t = inp.value.trim(); if (!t || S.ended) return;
    inp.value = '';
    try { const x = await api('live/comment', {id: id, body: t}); feedAdd(S, x.comment); }
    catch (er) { if (er.code !== 'slow') inp.value = t; say(er.message); }
  });
  const gb = $('.lv-gift', box); if (gb) gb.addEventListener('click', () => say('Send gifts from the ZAVENTRA app — open this live there. Gifts you receive can be used here under Gifts.'));
  $('.lv-heart', box).addEventListener('click', () => {
    if (S.ended) return;
    S.hearts++; stats(); floatHeart($('#lvHearts', st));
    api('live/heart', {id: id}).then(x => { S.hearts = Math.max(S.hearts, x.hearts || 0); stats(); }).catch(() => {});
  });
  window.addEventListener('pagehide', () => { if (!S.ended) api('live/leave', {id: id, _keepalive: true}).catch(() => {}); });
  window.ZLive = S;
}

/* =====================================================================
 *  LIVE — going live (Premium)
 * ===================================================================== */
const studio = $('#liveStudio');
if (studio) liveHost(studio);
async function liveHost(st){
  const v = $('#lsVideo', st), startBtn = $('#lsStart', st);
  const S = {seen: new Set(), feed: $('#lvFeed', st), hearts: 0, viewers: 0, peak: 0, after: 0, cafter: 0, out: [], pcs: new Map(), hits: [], ended: false, mic: true, cam: true};
  try {
    S.local = await media(true, true);
    v.srcObject = S.local; await v.play().catch(() => {});
    st.classList.add('playing'); startBtn.disabled = false;
  } catch (e) {
    $('.lv-wait span:last-child', st).textContent = 'Allow the camera and microphone to go live.';
    return;
  }
  Guard.load().catch(() => {});
  const show = (sel, on) => $$(sel, st).forEach(x => { x.hidden = !on; });
  function stats(){ setText(st, 'viewers', S.viewers); setText(st, 'hearts', S.hearts); }
  async function finish(text){
    if (S.ended) return;
    S.ended = true;
    [S.pollT, S.flushT, S.clockT, S.guardT].forEach(clearInterval);
    S.pcs.forEach(x => { try { x.pc.close(); } catch (e) {} }); S.pcs.clear();
    if (S.room){ try { await S.room.disconnect(); } catch (e) {} }
    S.local.getTracks().forEach(t => t.stop());
    const e = $('.lv-end', st); $('h3', e).textContent = text;
    const mins = S.since ? Math.max(1, Math.round((Date.now() - S.since) / 60000)) : 0;
    $('.lv-sum', e).textContent = S.since ? mins + ' min live · ' + S.peak + ' viewers at most · ' + S.hearts + ' hearts' : '';
    e.hidden = false;
  }
  startBtn.addEventListener('click', async () => {
    startBtn.disabled = true;
    let r;
    try { r = await api('live/start', {title: $('#lsTitle', st).value.trim()}); }
    catch (e) { startBtn.disabled = false; say(e.message); if (e.code === 'premium') setTimeout(() => { location.href = '?page=premium'; }, 2000); return; }
    S.id = r.live.id; S.ice = r.ice || []; S.since = Date.now();
    if (r.lk){
      try {
        await lib('livekit');
        const LK = window.LivekitClient;
        const room = new LK.Room({dynacast: true});
        await room.connect(r.lk.url, r.lk.token);
        room.on(LK.RoomEvent.Disconnected, () => { if (!S.ended) finish('Your live has ended.'); }); // after connecting: a failed connect also reports "disconnected"
        await room.localParticipant.publishTrack(S.local.getVideoTracks()[0], {source: LK.Track.Source.Camera, simulcast: true, videoEncoding: {maxBitrate: 1700000, maxFramerate: 30}});
        await room.localParticipant.publishTrack(S.local.getAudioTracks()[0], {source: LK.Track.Source.Microphone});
        S.room = room;
      } catch (e) {
        api('live/end', {id: S.id}).catch(() => {});
        return finish('Could not reach the live server. Please try again.');
      }
      S.pollT = setInterval(poll, 2000);
    } else {
      S.pollT = setInterval(poll, 1000);
      S.flushT = setInterval(flush, 400);
    }
    st.classList.add('on');
    show('.lv-badge, .lv-pill, .ls-ctrls', true);
    S.clockT = setInterval(() => setText(st, 'clock', fmt(Date.now() - S.since)), 1000);
    S.guardT = setInterval(guard, 1500);
    poll();
  });
  async function flush(){
    if (!S.out.length || S.ended || S.flushing) return;
    S.flushing = true; const b = S.out.splice(0);
    try { await api('live/signal', {id: S.id, signals: b}); } catch (e) { S.out.unshift(...b); }
    S.flushing = false;
  }
  async function viewerPc(viewer){
    const old = S.pcs.get(viewer); if (old){ try { old.pc.close(); } catch (e) {} }
    const pc = new RTCPeerConnection({iceServers: S.ice});
    const x = {pc: pc, remoteSet: false, pending: []};
    S.pcs.set(viewer, x);
    S.local.getTracks().forEach(t => pc.addTrack(t, S.local));
    pc.onicecandidate = e => { if (e.candidate && e.candidate.candidate) S.out.push(sig('ice', iceOf(e.candidate), viewer)); };
    const o = await pc.createOffer();
    await pc.setLocalDescription(o);
    S.out.push(sig('offer', {type: o.type, sdp: o.sdp}, viewer));
  }
  async function poll(){
    if (S.ended || S.polling) return;
    S.polling = true;
    try {
      const r = await api('live/poll', null, {id: S.id, after: S.after, cafter: S.cafter});
      const l = r.live;
      (r.comments || []).forEach(c => {
        S.cafter = Math.max(S.cafter, c.id);
        if (c.kind === 'heart' && !S.seen.has(c.id)) floatHeart($('#lvHearts', st));
        feedAdd(S, c);
      });
      S.viewers = (r.viewer_ids || []).length || l.viewers; S.peak = Math.max(S.peak, S.viewers, l.peak || 0); S.hearts = Math.max(S.hearts, l.hearts); stats();
      if (l.status !== 'live'){ S.polling = false; return finish(l.end_reason === 'safety' ? 'Your live was stopped for safety.' : 'Your live has ended.'); }
      for (const s of r.signals || []){
        S.after = Math.max(S.after, s.id);
        let p = {}; try { p = JSON.parse(s.payload || '{}') || {}; } catch (e) {}
        try {
          if (s.kind === 'join') await viewerPc(s.from);
          else if (s.kind === 'answer'){ const x = S.pcs.get(s.from); if (x && !x.remoteSet){ await x.pc.setRemoteDescription({type: 'answer', sdp: p.sdp}); x.remoteSet = true; for (const c of x.pending.splice(0)){ try { await x.pc.addIceCandidate(c); } catch (e) {} } } }
          else if (s.kind === 'ice'){ const x = S.pcs.get(s.from); const c = {candidate: p.candidate, sdpMid: p.sdpMid, sdpMLineIndex: p.sdpMLineIndex}; if (x){ if (x.remoteSet){ try { await x.pc.addIceCandidate(c); } catch (e) {} } else x.pending.push(c); } }
          else if (s.kind === 'leave'){ const x = S.pcs.get(s.from); if (x){ try { x.pc.close(); } catch (e) {} S.pcs.delete(s.from); } }
        } catch (e) {}
      }
      if (r.viewer_ids) S.pcs.forEach((x, vid) => { if (r.viewer_ids.indexOf(vid) < 0){ try { x.pc.close(); } catch (e) {} S.pcs.delete(vid); } });
    } catch (e) { if (e.code === 'live_over') { S.polling = false; return finish('Your live has ended.'); } }
    S.polling = false;
  }
  async function guard(){
    if (S.ended || S.gBusy || !S.cam) return;
    S.gBusy = true;
    try {
      const f = await Guard.frame(v);
      if (f && !S.ended){
        const j = Guard.judge(f);
        $('.lv-warn', st).hidden = !j;
        if (j && j.ban) Guard.keep(S.shots || (S.shots = []), v);
        const k = Guard.strike(S.hits, j && j.ban ? j.kind : null);
        if (k && j){
          clearInterval(S.guardT);
          let r = {};
          try { r = await api('live/violation', Object.assign({id: S.id, who: 'self', kind: k, score: j.score.toFixed(3)}, S.shots && S.shots.length ? {shots: S.shots} : {})); } catch (e) {}
          S.shots = [];
          await finish('Your live was stopped: nudity was detected on your camera.');
          if (r.banned === 'me') setTimeout(() => { alert(r.action === 'suspended' ? 'Your account has been suspended for showing nudity in a live stream. It stays suspended until an administrator reviews it.' : 'Your account has been banned for showing nudity in a live stream.'); location.reload(); }, 1500);
        }
      }
    } catch (e) {} finally { S.gBusy = false; }
  }
  st.addEventListener('click', async e => {
    const b = e.target.closest('[data-ls]'); if (!b || S.ended) return;
    const k = b.dataset.ls;
    if (k === 'mic'){ S.mic = !S.mic; S.local.getAudioTracks().forEach(t => { t.enabled = S.mic; }); b.classList.toggle('off', !S.mic); }
    else if (k === 'cam'){ S.cam = !S.cam; S.local.getVideoTracks().forEach(t => { t.enabled = S.cam; }); b.classList.toggle('off', !S.cam); }
    else if (k === 'end'){
      if (!confirm('End your live?')) return;
      try { await api('live/end', {id: S.id}); } catch (er) {}
      finish('Your live has ended.');
    }
  });
  window.addEventListener('pagehide', () => { if (S.id && !S.ended) api('live/end', {id: S.id, _keepalive: true}).catch(() => {}); });
  window.ZStudio = S;
}
})();
JS;
}

/* =====================================================================
 *  JAVASCRIPT
 * ===================================================================== */
function js()
{
    echo <<<'JS'
(function(){
const Z = window.Z || {};
const $ = (s, r) => (r || document).querySelector(s);
const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
window.zpost = function(action, data){
  const fd = new FormData();
  Object.keys(data || {}).forEach(k => fd.append(k, data[k]));
  fd.append('csrf', Z.csrf);
  return fetch('?ajax=' + action, {method:'POST', body:fd, credentials:'same-origin'}).then(r => r.json());
};
let toastT;
window.toast = function(msg){ const t = $('#toast'); if(!t) return; t.textContent = msg; t.classList.add('show'); clearTimeout(toastT); toastT = setTimeout(() => t.classList.remove('show'), 3200); };
function setBadge(k, n){ $$('[data-badge="'+k+'"]').forEach(b => { b.textContent = n > 99 ? '99+' : n; b.style.display = n > 0 ? '' : 'none'; }); }
if (Z.logged) setInterval(() => { if (document.hidden) return; zpost('counts', {}).then(r => { if (r.ok){ setBadge('msgs', r.msgs); setBadge('notifs', r.notifs); } }).catch(()=>{}); }, 20000);

/* modals, dropdowns, confirm */
function openModal(id){ const m = document.getElementById(id); if (m) m.classList.add('show'); }
window.openModal = openModal;
document.addEventListener('click', e => {
  const o = e.target.closest('[data-open]');
  if (o){ e.preventDefault(); if (o.dataset.plan){ $('#payPlanId').value = o.dataset.plan; $('#payPlanLabel').textContent = o.dataset.planLabel; } openModal(o.dataset.open); $$('details.dropdown[open]').forEach(d => d.removeAttribute('open')); return; }
  if (e.target.closest('[data-close]') || e.target.classList.contains('modal')){ const m = e.target.closest('.modal'); if (m) m.classList.remove('show'); }
  $$('details.dropdown[open]').forEach(d => { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') $$('.modal.show').forEach(m => m.classList.remove('show')); });
document.addEventListener('submit', e => { const f = e.target; if (f.dataset.confirm && !confirm(f.dataset.confirm)) e.preventDefault(); });
$$('.pw-eye').forEach(b => b.addEventListener('click', () => { const i = b.parentNode.querySelector('input'); i.type = i.type === 'password' ? 'text' : 'password'; b.innerHTML = i.type === 'password' ? '<i class="fa-regular fa-eye"></i>' : '<i class="fa-regular fa-eye-slash"></i>'; }));
setTimeout(() => $$('.flash.success,.flash.info').forEach(f => { f.style.transition = '.4s'; f.style.opacity = 0; setTimeout(() => f.remove(), 400); }), 6000);

/* match modal + limit */
function showMatch(r){
  const m = $('#matchModal'); if (!m) return;
  $('#mName').textContent = r.user.name; $('#mThem').src = r.user.photo; $('#mMe').src = r.me; $('#mChat').href = '?page=chat&id=' + r.user.id;
  m.classList.add('show');
}
function showLimit(msg){ const l = $('#limitMsg'); if (l){ l.textContent = msg; openModal('limitModal'); } else toast(msg); }

/* like buttons (profile / likes page) */
document.addEventListener('click', e => {
  const b = e.target.closest('[data-like]'); if (!b) return;
  e.preventDefault(); b.disabled = true;
  zpost('like', {to: b.dataset.like, type: b.dataset.type}).then(r => {
    b.disabled = false;
    if (!r.ok){ r.limit ? showLimit(r.error) : toast(r.error || 'Something went wrong'); return; }
    if (r.match) showMatch(r);
    else if (b.dataset.type !== 'pass') toast(b.dataset.type === 'super' ? 'Super Like sent ⭐' : 'Like sent ❤');
    if (b.dataset.remove){ const c = b.closest('.ucard'); if (c){ c.style.transition = '.3s'; c.style.opacity = 0; setTimeout(() => c.remove(), 300); } }
    else { const wrap = b.parentNode; $$('[data-like]', wrap).forEach(x => x.remove()); const s = document.createElement('span'); s.className = 'chip' + (r.match ? ' chip-match' : ''); s.innerHTML = r.match ? '<i class="fa-solid fa-heart"></i> You matched' : '<i class="fa-solid fa-check"></i> Liked'; wrap.prepend(s); }
  }).catch(() => { b.disabled = false; toast('Network error'); });
});

/* favorites */
document.addEventListener('click', e => {
  const b = e.target.closest('[data-fav]'); if (!b) return;
  zpost('fav', {id: b.dataset.fav}).then(r => { if (!r.ok) return; b.classList.toggle('faved', r.fav); b.innerHTML = '<i class="fa-' + (r.fav ? 'solid' : 'regular') + ' fa-bookmark"></i>'; toast(r.fav ? 'Added to favorites' : 'Removed from favorites'); });
});

/* follow / unfollow */
document.addEventListener('click', e => {
  const b = e.target.closest('[data-follow]'); if (!b) return;
  const on = b.dataset.on === '1' ? '0' : '1'; b.disabled = true;
  zpost('follow', {id: b.dataset.follow, on: on}).then(r => {
    b.disabled = false; if (!r.ok) { toast(r.error || 'Please try again'); return; }
    b.dataset.on = r.following ? '1' : '0';
    b.classList.toggle('btn-primary', !r.following); b.classList.toggle('btn-soft', r.following); b.classList.toggle('following', r.following);
    b.innerHTML = r.following ? '<i class="fa-solid fa-user-check"></i> Following' : '<i class="fa-solid fa-user-plus"></i> ' + (r.follows_me ? 'Follow back' : 'Follow');
    const fc = $('#followersCount'); if (fc && b.closest('.p-actions')) { fc.textContent = r.followers_count; fc.nextSibling.textContent = r.followers_count === 1 ? ' Follower' : ' Followers'; }
    toast(r.following ? 'Following' : 'Unfollowed');
  }).catch(() => { b.disabled = false; toast('Network error'); });
});

/* gallery */
$$('.g-thumb').forEach(t => t.addEventListener('click', () => { $('#gMain').style.backgroundImage = "url('" + t.dataset.src + "')"; $$('.g-thumb').forEach(x => x.classList.remove('active')); t.classList.add('active'); }));

/* photo upload: free face check in the browser, then auto submit */
/* ZAVENTRA website: profile photos must show a real person. Runs in the browser with the free,
   open-source face detector (face-api, MIT). Nothing is sent anywhere. */
window.zvFaceCheck = (function () {
  let ready = null;
  function load(base) {
    if (ready) return ready;
    ready = new Promise((res, rej) => {
      const s = document.createElement('script');
      s.src = base + 'dist/face-api.js';
      s.onload = () => faceapi.nets.tinyFaceDetector.loadFromUri(base + 'model').then(res, rej);
      s.onerror = rej;
      document.head.appendChild(s);
    });
    return ready;
  }
  function img(file) {
    return new Promise((res, rej) => { const u = URL.createObjectURL(file); const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = u; });
  }
  // number of faces in each file, or null when the detector could not load
  async function count(files, base) {
    try { await load(base); } catch (e) { return null; }
    const out = [];
    for (const f of files) {
      try {
        const i = await img(f);
        const faces = await faceapi.detectAllFaces(i, new faceapi.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.5 }));
        // ignore tiny faces (posters, crowds in the background)
        const big = faces.filter(d => d.box.width >= i.naturalWidth * 0.06);
        out.push(big.length);
      } catch (e) { out.push(-1); }
    }
    return out;
  }
  return { count: count };
})();
const FACE_LIB = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.15/';
const pi = $('#photoInput'); if (pi) pi.addEventListener('change', async () => {
  if (!pi.files.length) return;
  const span = pi.closest('label').querySelector('span'), files = Array.from(pi.files);
  span.textContent = 'Checking ' + files.length + '…';
  const r = await zvFaceCheck.count(files, FACE_LIB);
  if (r && r.some(n => n === 0)) {
    pi.value = ''; span.textContent = 'Add photos';
    toast(files.length > 1 ? 'One of these photos has no face. Profile photos must clearly show you.' : 'Please choose a clear photo of yourself. Profile photos must show your face.');
    return;
  }
  $('#facesField').value = r ? r.join(',') : '';
  span.textContent = 'Uploading ' + files.length + '…'; $('#uploadForm').submit();
});

/* interest suggestions */
$$('[data-tag]').forEach(b => b.addEventListener('click', () => { const i = $('#interestsInput'); const cur = i.value.split(',').map(s => s.trim()).filter(Boolean); if (!cur.map(s => s.toLowerCase()).includes(b.dataset.tag.toLowerCase())) cur.push(b.dataset.tag); i.value = cur.join(', '); b.style.opacity = .4; }));

/* geolocation */
const gb = $('#geoBtn');
if (gb) gb.addEventListener('click', () => {
  if (!navigator.geolocation){ toast('Location is not supported on this device'); return; }
  gb.disabled = true; gb.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Locating…';
  navigator.geolocation.getCurrentPosition(p => {
    zpost('geo', {lat: p.coords.latitude, lng: p.coords.longitude}).then(r => { gb.disabled = false; gb.innerHTML = '<i class="fa-solid fa-location-crosshairs"></i> Update my location'; toast(r.ok ? 'Location saved — distances will now show' : (r.error || 'Could not save location')); });
  }, () => { gb.disabled = false; gb.innerHTML = '<i class="fa-solid fa-location-crosshairs"></i> Use my location'; toast('Location permission was denied'); }, {enableHighAccuracy:false, timeout:12000});
});

/* SWIPE DECK */
const deck = $('#deck');
if (deck){
  const top = () => { const c = $$('.scard', deck); return c.length ? c[c.length - 1] : null; };
  let sx = 0, sy = 0, dx = 0, dy = 0, drag = false, card = null, busy = false;
  const stamps = (c, x, y) => { $('.stamp.like', c).style.opacity = Math.max(0, Math.min(1, x / 100)); $('.stamp.nope', c).style.opacity = Math.max(0, Math.min(1, -x / 100)); $('.stamp.super', c).style.opacity = Math.max(0, Math.min(1, -y / 100 - Math.abs(x) / 200)); };
  deck.addEventListener('pointerdown', e => {
    card = top(); if (!card || !card.contains(e.target) || e.target.closest('a,button')) { card = null; return; }
    drag = true; sx = e.clientX; sy = e.clientY; dx = dy = 0; card.setPointerCapture(e.pointerId); card.style.transition = 'none';
  });
  deck.addEventListener('pointermove', e => {
    if (!drag || !card) return;
    dx = e.clientX - sx; dy = e.clientY - sy;
    card.style.transform = 'translate(' + dx + 'px,' + dy + 'px) rotate(' + (dx / 14) + 'deg)';
    stamps(card, dx, dy);
  });
  const end = () => {
    if (!drag || !card) return; drag = false; card.style.transition = '';
    if (dx > 110) decide('like'); else if (dx < -110) decide('pass'); else if (dy < -120) decide('super');
    else { card.style.transform = ''; stamps(card, 0, 0); }
  };
  deck.addEventListener('pointerup', end); deck.addEventListener('pointercancel', end);
  function decide(type){
    const c = top(); if (!c || busy) return; busy = true;
    const id = c.dataset.id;
    stamps(c, type === 'like' ? 120 : type === 'pass' ? -120 : 0, type === 'super' ? -150 : 0);
    c.style.transition = 'transform .45s ease, opacity .45s ease';
    c.style.transform = type === 'super' ? 'translateY(-130%) scale(.9)' : 'translate(' + (type === 'like' ? 150 : -150) + '%,' + (dy || 0) + 'px) rotate(' + (type === 'like' ? 28 : -28) + 'deg)';
    c.style.opacity = 0;
    const parent = c.parentNode;
    setTimeout(() => { if (c.parentNode) c.parentNode.removeChild(c); busy = false; }, 380);
    zpost('like', {to: id, type: type}).then(r => {
      if (!r.ok){
        c.style.transition = 'none'; c.style.transform = ''; c.style.opacity = 1; stamps(c, 0, 0);
        setTimeout(() => { parent.appendChild(c); c.style.transition = ''; }, 400);
        r.limit ? showLimit(r.error) : toast(r.error || 'Something went wrong');
        return;
      }
      if (r.left >= 0 && $('#likesLeft')) $('#likesLeft').textContent = r.left;
      if (r.match) showMatch(r);
    }).catch(() => toast('Network error — please try again'));
  }
  $$('[data-swipe]').forEach(b => b.addEventListener('click', () => decide(b.dataset.swipe)));
  document.addEventListener('keydown', e => {
    if ($('.modal.show') || /input|textarea|select/i.test(document.activeElement.tagName)) return;
    if (e.key === 'ArrowRight') decide('like'); else if (e.key === 'ArrowLeft') decide('pass'); else if (e.key === 'ArrowUp'){ e.preventDefault(); decide('super'); }
  });
}

/* APPEARANCE: light / dark / follow the system */
const applyTheme = () => { let t = 'light'; try { t = localStorage.getItem('zv-theme') || 'light'; } catch(e){}
  const dark = t === 'dark' || t === 'glow' || (t === 'system' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
  if (t === 'glow') document.documentElement.setAttribute('data-glow', '1'); else document.documentElement.removeAttribute('data-glow');
  $$('.theme-btn i').forEach(i => { i.className = 'fa-solid ' + (dark ? 'fa-sun' : 'fa-moon'); });
  $$('input[name="zv-theme"]').forEach(r => { r.checked = r.value === t; }); };
const setTheme = t => { try { localStorage.setItem('zv-theme', t); } catch(e){} applyTheme(); };
applyTheme();
$$('.theme-btn').forEach(b => b.addEventListener('click', () => setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark')));
$$('input[name="zv-theme"]').forEach(r => r.addEventListener('change', () => setTheme(r.value)));
if (window.matchMedia) matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyTheme);

/* PEOPLE: one-tap like, endless scrolling, location */
document.addEventListener('click', e => {
  const b = e.target.closest('[data-like]'); if (!b || b.disabled) return;
  b.disabled = true; b.classList.add('on'); b.innerHTML = '<i class="fa-solid fa-heart"></i> <span>Liked</span>';
  zpost('like', {to: b.dataset.like, type: 'like'}).then(r => {
    if (!r.ok){ b.disabled = false; b.classList.remove('on'); b.innerHTML = '<i class="fa-regular fa-heart"></i> <span>Like</span>'; toast(r.error); if (r.limit) setTimeout(() => location.href = '?page=premium', 2200); return; }
    toast(r.match ? "It's a match with " + b.dataset.name + "! 💞" : 'You liked ' + b.dataset.name + ' 💗');
  }).catch(() => { b.disabled = false; });
});
$$('#peopleForm [data-auto]').forEach(s => s.addEventListener('change', () => s.form.submit()));
const grid = $('#peopleGrid'), skel = $('#peopleSkel');
if (grid && skel && 'IntersectionObserver' in window){
  let loading = false;
  const io = new IntersectionObserver(ents => {
    if (!ents[0].isIntersecting || loading || grid.dataset.more !== '1') return;
    loading = true;
    fetch('?' + grid.dataset.next, {credentials: 'same-origin'}).then(r => r.json()).then(r => {
      grid.insertAdjacentHTML('beforeend', r.html || '');
      const u = new URLSearchParams(grid.dataset.next); u.set('p', parseInt(u.get('p'), 10) + 1); grid.dataset.next = u.toString();
      grid.dataset.more = r.more ? '1' : '0';
      if (!r.more){ skel.hidden = true; const end = $('#peopleEnd'); if (end) end.hidden = false; io.disconnect(); }
    }).catch(() => {}).finally(() => { loading = false; });
  }, {rootMargin: '900px'});
  io.observe(skel);
}
const ul = $('#useLoc');
if (ul) ul.addEventListener('click', () => {
  if (!navigator.geolocation){ toast('Location is not available in this browser.'); return; }
  ul.disabled = true;
  navigator.geolocation.getCurrentPosition(p => zpost('location', {lat: p.coords.latitude, lng: p.coords.longitude}).then(r => r.ok ? location.reload() : toast(r.error)),
    () => { ul.disabled = false; toast('Allow location for this site in your browser settings.'); }, {timeout: 15000});
});

/* CHAT */
const box = $('#chatBox');
if (box){
  const other = box.dataset.with; let last = 0, seen = parseInt(box.dataset.seen || '0', 10), sending = false;
  const fmt = ts => { const d = new Date(ts), n = new Date(); const t = d.toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'}); return d.toDateString() === n.toDateString() ? t : d.toLocaleDateString([], {month:'short', day:'numeric'}) + ', ' + t; };
  const nearBottom = () => box.scrollHeight - box.scrollTop - box.clientHeight < 140;
  const toBottom = () => { box.scrollTop = box.scrollHeight; };
  function add(m){
    if (document.getElementById('m' + m.id)) return;
    const el = document.createElement('div'); el.className = 'msg ' + (m.mine ? 'me' : 'them'); el.id = 'm' + m.id; el.dataset.id = m.id; el.dataset.mine = m.mine ? 1 : 0;
    const warn = (!m.mine && m.flag) ? '<div class="scam-warn">' + (m.flag === 'money' ? '⚠️ Scam Shield: this message mentions money or payments. Never send money to someone you have not met in person.' : '⚠️ Scam Shield: asking to move to another app or sharing contacts early is a common scam tactic. Stay here until you trust them.') + '</div>' : '';
    el.innerHTML = '<div class="bubble">' + m.html + '</div>' + warn + '<time>' + fmt(m.ts) + '</time>';
    box.appendChild(el); last = Math.max(last, m.id); dateTimes(el);
  }
  function shieldNote(t){ // message blocked: say why, right above the text box
    $$('.shield-note', box).forEach(x => x.remove());
    const n = document.createElement('div'), b = document.createElement('b'), s = document.createElement('span'); n.className = 'shield-note'; n.setAttribute('role', 'alert');
    b.textContent = '🛡 Message not sent'; s.textContent = t + ' Get to know each other here: calls and video calls with your matches are free.'; n.append(b, s); box.appendChild(n); toBottom();
  }
  function dayTime(ts){ return new Date(ts).toLocaleString([], {weekday:'short', day:'numeric', month:'short', hour:'2-digit', minute:'2-digit'}); }
  function dateTimes(el){ $$('.date-at[data-ts]', el).forEach(x => { x.textContent = dayTime(parseInt(x.dataset.ts, 10)); }); }
  const edited = {};
  function applyEdits(list){ (list || []).forEach(m => { const el = document.getElementById('m' + m.id), b = el && $('.bubble', el); if (b && edited[m.id] !== m.html){ edited[m.id] = m.html; b.innerHTML = m.html; dateTimes(b); } }); }
  const tzNow = () => -new Date().getTimezoneOffset();
  $$('.zdlg [data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
  const dOpen = $('#dateStart'), dDlg = $('#dateDlg'), dBox = $('#dateSlots');
  if (dOpen) dOpen.addEventListener('click', () => {
    dOpen.closest('details').open = false; dBox.textContent = '…'; dDlg.showModal();
    zpost('date_slots', {to: other, tz: tzNow()}).then(r => {
      dBox.textContent = ''; if (!r.ok){ dDlg.close(); toast(r.error); return; }
      r.slots.forEach(ts => {
        const b = document.createElement('button'), s = document.createElement('small'), th = new Date(ts + r.their_tz * 60000);
        b.type = 'button'; b.dataset.slot = ts; b.textContent = dayTime(ts); s.textContent = th.toLocaleString([], {weekday:'short', hour:'2-digit', minute:'2-digit', timeZone:'UTC'}) + ' for ' + dBox.dataset.name; b.appendChild(s);
        b.addEventListener('click', () => { dDlg.close(); zpost('date_propose', {to: other, at: ts, tz: tzNow(), type: $('input[name=dtype]:checked').value}).then(q => { if (!q.ok){ toast(q.error); if (q.limit) setTimeout(() => location.href = '?page=premium', 2200); return; } add(q.msg); toBottom(); }); });
        dBox.appendChild(b);
      });
    });
  });
  box.addEventListener('click', e => { const b = e.target.closest('[data-date-op]'); if (!b) return; b.disabled = true; zpost('date_answer', {id: b.dataset.id, op: b.dataset.dateOp}).then(r => { b.disabled = false; if (!r.ok) toast(r.error); poll(); }); });
  const bOpen = $('#byeOpen'), bDlg = $('#byeDlg');
  if (bOpen) bOpen.addEventListener('click', () => { bOpen.closest('details').open = false; bDlg.showModal(); });
  $$('[data-bye]').forEach(b => b.addEventListener('click', () => zpost('goodbye', {to: other, text: b.dataset.bye}).then(r => { if (r.ok) location.reload(); else { bDlg.close(); toast(r.error); } })));
  function renderSeen(){
    $$('.seen-mark', box).forEach(x => x.remove());
    const mine = $$('.msg.me', box); if (!mine.length) return;
    const lastMine = mine[mine.length - 1];
    if (parseInt(lastMine.dataset.id, 10) <= seen){ const s = document.createElement('div'); s.className = 'seen-mark'; s.innerHTML = '<i class="fa-solid fa-check-double"></i> Seen'; lastMine.appendChild(s); }
  }
  try { JSON.parse($('#chatData').textContent).forEach(add); } catch(e){}
  renderSeen(); toBottom();
  const form = $('#chatForm'), input = $('#chatInput');
  if (input){
    const grow = () => { input.style.height = 'auto'; input.style.height = Math.min(140, input.scrollHeight) + 'px'; };
    input.addEventListener('input', grow);
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && window.innerWidth > 700){ e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', {cancelable:true})); } });
    form.addEventListener('submit', e => {
      e.preventDefault(); const body = input.value.trim(); if (!body || sending) return;
      sending = true; input.value = ''; grow();
      const payload = {to: other, body: body}; if (capsule) payload.capsule_days = capsule;
      zpost('send', payload).then(r => { sending = false; if (!r.ok){ if (r.shield) shieldNote(r.error); else toast(r.error); input.value = body; grow(); if (r.limit) setTimeout(() => location.href = '?page=premium', 2200); return; } if (capsule){ toast('⏳ Time capsule sealed!'); setCapsule(0); } add(r.msg); renderSeen(); toBottom(); const ib = $('.icebreakers'); if (ib) ib.remove(); }).catch(() => { sending = false; input.value = body; toast('Message not sent — check your connection'); });
    });
    let capsule = 0; const chip = $('#capsuleChip');
    function setCapsule(d, label){ capsule = d; if (!chip) return; chip.hidden = !d; if (d) $('span', chip).textContent = 'Time capsule · opens in ' + label; input.placeholder = d ? 'Write the message to seal…' : 'Type a message…'; }
    $$('[data-capsule]').forEach(b => b.addEventListener('click', () => { setCapsule(parseInt(b.dataset.capsule, 10), b.dataset.label); b.closest('details').open = false; input.focus(); }));
    const cc = $('#capsuleClear'); if (cc) cc.addEventListener('click', () => setCapsule(0));
    const ds = $('#duelStart');
    if (ds) ds.addEventListener('click', () => { ds.closest('details').open = false; zpost('duel_start', {to: ds.dataset.to}).then(r => { if (r.ok) location.href = '?page=duel&id=' + r.duel; else { toast(r.error); if (r.duel) setTimeout(() => location.href = '?page=duel&id=' + r.duel, 1500); else if (r.limit) setTimeout(() => location.href = '?page=premium', 2200); } }); });
    $$('[data-ice]').forEach(b => b.addEventListener('click', () => { input.value = b.dataset.ice; grow(); input.focus(); }));
  }
  const poll = () => {
    if (document.hidden) return;
    zpost('poll', {with: other, after: last}).then(r => {
      if (!r.ok) return; const nb = nearBottom();
      r.msgs.forEach(add); applyEdits(r.edits); seen = r.seen; renderSeen();
      if (r.msgs.length && nb) toBottom();
      const st = $('#chatStatus'); if (st && r.status){ st.textContent = r.status; st.classList.toggle('on-txt', r.status === 'Online now'); }
    }).catch(()=>{});
  };
  setInterval(poll, 3000);
}
})();
JS;
}
