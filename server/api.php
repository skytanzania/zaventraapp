<?php
/* =====================================================================
 *  ZAVENTRA — Mobile API (JSON)  ·  https://zaventra.salesmaster.co.tz/api.php
 *  Shares the database, uploads/ folder and settings with the website (index.php).
 *  All tables and columns are created / upgraded automatically.
 *
 *  Auth:  Authorization: Bearer <token>   (or X-Auth-Token: <token>)
 *  Route: api.php?r=<route>               e.g. api.php?r=auth/login
 * ===================================================================== */

define('API_VERSION', '2.2.0');
const AUTO_NUDITY_REASON = 'Nudity in a video call (auto-detected)';
define('CHILD_SAFETY_REASON', 'Child safety concern (abuse or exploitation of a minor)');
define('SCHEMA_REV', '3.13.0');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('MAX_PHOTOS', 9);
define('MAX_UPLOAD_MB', 10);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
@ini_set('memory_limit', '256M');
date_default_timezone_set('UTC');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, X-Auth-Token, Content-Type, X-App-Version');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
if (extension_loaded('zlib') && !ini_get('zlib.output_compression') && stripos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false) ob_start('ob_gzhandler');

// On the ZAVENTRA server (Contabo) the installer writes config.server.php with the database, live video and
// real-time settings. It is read first, so its values win over the same names in config.php.
if (is_file(__DIR__ . '/config.server.php')) require __DIR__ . '/config.server.php';
if (is_file(__DIR__ . '/config.php')) { if (defined('ZV_SERVER')) @include __DIR__ . '/config.php'; else require __DIR__ . '/config.php'; }
foreach (['DB_HOST' => 'localhost', 'DB_NAME' => '', 'DB_USER' => '', 'DB_PASS' => '', 'SITE_URL' => '', 'MODERATION_PROVIDER' => 'none',
             'SIGHTENGINE_USER' => '', 'SIGHTENGINE_SECRET' => '', 'SAFETY_CONTACT_EMAIL' => '', 'MAIL_HOST' => '', 'MAIL_PORT' => 465, 'MAIL_SECURE' => 'ssl', 'MAIL_USER' => '', 'MAIL_PASS' => '', 'MAIL_FROM' => '', 'MAIL_FROM_NAME' => '', 'MAIL_REPLY_TO' => '', 'MAIL_ALLOW_SELF_SIGNED' => false, 'OPENAI_API_KEY' => '', 'MODERATION_STRICT' => true,
             'GOOGLE_PLAY_PACKAGE' => 'tz.co.salesmaster.zaventra', 'GOOGLE_SERVICE_ACCOUNT_FILE' => '', 'GOOGLE_RTDN_KEY' => '',
             'GP_API_BASE' => 'https://androidpublisher.googleapis.com/androidpublisher/v3', 'GP_OAUTH_URL' => 'https://oauth2.googleapis.com/token',
             'GOOGLE_WEB_CLIENT_ID' => '', 'GOOGLE_TOKENINFO_URL' => 'https://oauth2.googleapis.com/tokeninfo',
             'FIREBASE_PROJECT_ID' => '', 'FIREBASE_API_KEY' => '', 'FIREBASE_APP_ID' => '', 'FIREBASE_SENDER_ID' => '', 'FIREBASE_SERVICE_ACCOUNT_FILE' => '', 'FIREBASE_WEB_API_KEY' => '', 'FIREBASE_WEB_APP_ID' => '', 'FIREBASE_VAPID_KEY' => '',
             'FCM_API_BASE' => 'https://fcm.googleapis.com/v1',
             'TURN_URLS' => '', 'LIVE_MAX_VIEWERS' => 15, 'TURN_SECRET' => '', 'TURN_USERNAME' => '', 'TURN_PASSWORD' => '',
             // Live video server (LiveKit). Empty = phone-to-phone live (small audiences).
             'LIVEKIT_URL' => '', 'LIVEKIT_API_URL' => '', 'LIVEKIT_API_KEY' => '', 'LIVEKIT_API_SECRET' => '', 'LIVE_MAX_VIEWERS_SFU' => 0,
             // Real-time server (Centrifugo WebSocket). Empty = the app checks for changes every few seconds.
             'RT_WS_URL' => '', 'RT_API_URL' => '', 'RT_API_KEY' => '', 'RT_TOKEN_SECRET' => '', 'ZV_SECRETS' => ''] as $k => $v) {
    if (!defined($k)) define($k, $v);
}

function out($data, $code = 200)
{
    $j = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($code === 200 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        $tag = '"' . md5($j) . '"';
        header('ETag: ' . $tag);
        if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $tag) { http_response_code(304); exit; }
    }
    http_response_code($code); echo $j; exit;
}
function log_server_error($msg, $file, $line)
{
    try {
        $h = sha1('server|' . $msg . '|' . basename($file) . ':' . $line);
        q("INSERT INTO app_errors (hash, kind, message, stack, app_version, last_seen) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE count=count+1, last_seen=NOW()",
            [$h, 'server', mb_substr($msg, 0, 500), basename($file) . ':' . $line . ' · route ' . ($_GET['r'] ?? ''), API_VERSION]);
    } catch (Throwable $e) {}
}
function ok($data = []) { out(['ok' => true] + $data); }
function fail($msg, $code = 400, $extra = [])
{
    out(['ok' => false, 'error' => $msg] + $extra, $code);
}

set_exception_handler(function ($e) { error_log('ZAVENTRA API: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine()); log_server_error($e->getMessage(), $e->getFile(), $e->getLine()); fail('Server error. Please try again.', 500); });
register_shutdown_function(function () { $e = error_get_last(); if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) log_server_error($e['message'], $e['file'], $e['line']); });

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => true]);
    $pdo->exec("SET time_zone = '+00:00'");
} catch (PDOException $e) {
    error_log('ZAVENTRA API DB: ' . $e->getMessage());
    fail('Service temporarily unavailable.', 503);
}

/* ---------------- SCHEMA (shared with website) ---------------- */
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
        $idx = [];
        foreach ($pdo->query("SHOW INDEX FROM `$table`") as $r) $idx[strtolower($r['Key_name'])] = true;
        foreach ($def['idx'] as $i) {
            if (preg_match('/KEY\s+`?(\w+)`?/i', $i, $m) && !isset($idx[strtolower($m[1])])) {
                try { $pdo->exec("ALTER TABLE `$table` ADD $i"); } catch (PDOException $e) { error_log($e->getMessage()); }
            }
        }
    }
    $defaults = ['site_name' => 'ZAVENTRA', 'tagline' => 'Meet someone worth meeting — anywhere in the world', 'currency' => 'USD',
        'free_daily_likes' => '25', 'free_daily_supers' => '1', 'premium_daily_supers' => '5', 'allow_registration' => '1', 'contact_email' => '',
        'free_daily_new_chats' => '20', 'auto_match_daily_limit' => '5', 'free_message_limit' => '4',
        'payment_methods' => 'Mobile Money, Bank Transfer, PayPal',
        'payment_instructions' => "Pay the plan amount using one of the methods below, then submit the transaction reference. Premium is activated as soon as our team confirms your payment.\n\nMobile Money: [your number & registered name]\nBank: [bank name, account name, account number]\nPayPal: [your PayPal email]"];
    $st = $pdo->prepare("INSERT IGNORE INTO settings (k, v) VALUES (?, ?)");
    foreach ($defaults as $k => $v) $st->execute([$k, $v]);
    if ((int)$pdo->query("SELECT COUNT(*) FROM plans")->fetchColumn() === 0) {
        $p = $pdo->prepare("INSERT INTO plans (name, days, price, currency, features, sort) VALUES (?,?,?,?,?,?)");
        $f = "Unlimited likes\nSee who liked you\nSee who viewed your profile\nMessage anyone without matching\n5 Super Likes per day\nDaily profile Boost\nIncognito mode\nPremium badge";
        $p->execute(['1 Month', 30, 9.99, 'USD', $f, 1]); $p->execute(['3 Months', 90, 24.99, 'USD', $f, 2]); $p->execute(['12 Months', 365, 59.99, 'USD', $f, 3]);
    }
    $pdo->exec("UPDATE plans SET google_product_id = CASE days WHEN 7 THEN 'zaventra_premium_1w' WHEN 30 THEN 'zaventra_premium_1m' WHEN 90 THEN 'zaventra_premium_3m' WHEN 365 THEN 'zaventra_premium_12m' ELSE NULL END WHERE google_product_id IS NULL");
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
try { $cur = $pdo->query("SELECT v FROM settings WHERE k='api_schema_hash'")->fetchColumn(); } catch (PDOException $e) { $cur = false; }
if ($cur !== $schemaHash) { migrate($pdo); $pdo->prepare("REPLACE INTO settings (k, v) VALUES ('api_schema_hash', ?)")->execute([$schemaHash]); }

/* ---------------- HELPERS ---------------- */
function db() { global $pdo; return $pdo; }
function q($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s; }
function row($sql, $p = []) { $r = q($sql, $p)->fetch(); return $r ?: null; }
function rows($sql, $p = []) { return q($sql, $p)->fetchAll(); }
function val($sql, $p = []) { return q($sql, $p)->fetchColumn(); }
function ip() { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }
function setting($k, $d = '') { static $c = null; if ($c === null) { $c = []; foreach (rows("SELECT k, v FROM settings") as $r) $c[$r['k']] = $r['v']; } return array_key_exists($k, $c) ? $c[$k] : $d; }
function site() { return setting('site_name', 'ZAVENTRA'); }
function clean($s, $max) { return mb_substr(trim(strip_tags((string)$s)), 0, $max); }

$IN = $_POST;
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
    $j = json_decode(file_get_contents('php://input'), true);
    if (is_array($j)) $IN = $j + $IN;
}
function inp($k, $d = null) { global $IN; if (array_key_exists($k, $IN)) return $IN[$k]; return array_key_exists($k, $_GET) ? $_GET[$k] : $d; }
function inp_int($k, $d = 0) { return (int)inp($k, $d); }
function inp_bool($k) { $v = inp($k, false); return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on'; }

function age($dob) { if (!$dob) return null; try { return (new DateTime($dob))->diff(new DateTime('today'))->y; } catch (Exception $e) { return null; } }
function premium($u) { return $u && !empty($u['premium_until']) && strtotime($u['premium_until']) > time(); }
function online($u) { return !empty($u['last_active']) && strtotime($u['last_active']) > time() - 300; }
function ago($dt) { if (!$dt) return ''; $d = time() - strtotime($dt); if ($d < 60) return 'just now'; if ($d < 3600) return floor($d / 60) . 'm ago'; if ($d < 86400) return floor($d / 3600) . 'h ago'; if ($d < 604800) return floor($d / 86400) . 'd ago'; return date('M j, Y', strtotime($dt)); }
function last_seen($u) { return online($u) ? 'Online now' : (!empty($u['last_active']) ? 'Active ' . ago($u['last_active']) : 'Offline'); }
function iso($dt) { return $dt ? gmdate('Y-m-d\TH:i:s\Z', strtotime($dt)) : null; }
function img_url($f) { return $f ? rtrim(SITE_URL, '/') . '/uploads/' . rawurlencode($f) : null; }
function blocked($a, $b) { return (bool)val("SELECT 1 FROM blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?) LIMIT 1", [$a, $b, $b, $a]); }
function matched($a, $b) { return (bool)val("SELECT 1 FROM matches WHERE user1=? AND user2=?", [min($a, $b), max($a, $b)]); }
// Anyone can message anyone, unless blocked or the other member only accepts messages from matches.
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
function dist_sql($lat, $lng)
{
    $la = sprintf('%.6F', (float)$lat); $lo = sprintf('%.6F', (float)$lng);
    return "(6371*2*ASIN(LEAST(1,SQRT(POW(SIN(RADIANS(u.lat-$la)/2),2)+COS(RADIANS($la))*COS(RADIANS(u.lat))*POW(SIN(RADIANS(u.lng-$lo)/2),2)))))";
}
/* ---------------- FOLLOWS ----------------
 * Anyone can follow any active member (free). Blocking removes follows both ways. */
function follow_counts($uid)
{
    $uid = (int)$uid;
    $r = row("SELECT (SELECT COUNT(*) FROM follows f JOIN users u ON u.id=f.follower_id AND u.status='active' WHERE f.followed_id=?) AS followers,
                     (SELECT COUNT(*) FROM follows f JOIN users u ON u.id=f.followed_id AND u.status='active' WHERE f.follower_id=?) AS following", [$uid, $uid]);
    return ['followers_count' => (int)($r['followers'] ?? 0), 'following_count' => (int)($r['following'] ?? 0)];
}
function is_following($a, $b) { return (bool)val("SELECT 1 FROM follows WHERE follower_id=? AND followed_id=?", [(int)$a, (int)$b]); }
function do_follow($me, $id, $on)
{
    $id = (int)$id;
    if (!$id || $id === (int)$me['id']) fail('Invalid member.');
    $t = row("SELECT id, status FROM users WHERE id=?", [$id]);
    if (!$t || $t['status'] !== 'active' || blocked($me['id'], $id)) fail('This member is no longer available.', 404);
    if ($on) {
        $added = q("INSERT IGNORE INTO follows (follower_id, followed_id) VALUES (?,?)", [$me['id'], $id])->rowCount() > 0;
        // one notification a day per follower, so follow/unfollow taps don't spam
        if ($added &&
            !val("SELECT 1 FROM notifications WHERE user_id=? AND from_id=? AND type='follow' AND created_at > NOW() - INTERVAL 1 DAY", [$id, $me['id']])) notify($id, 'follow', $me['id']);
    } else {
        q("DELETE FROM follows WHERE follower_id=? AND followed_id=?", [$me['id'], $id]);
    }
    sync_bump([$me['id'], $id], 'follow');
    return ['following' => is_following($me['id'], $id), 'follows_me' => is_following($id, $me['id'])] + follow_counts($id);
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

/* After the on-device guard saw nudity: the account is suspended with no end date, every time. It stays
 * suspended until an administrator restores it (Admin → Members → Restore, or "Unban" on the report).
 * $where: 'video call' or 'live stream'. Returns [banned => 'me'|'peer'|null, action, days (always null)]. */
function safety_punish($me, $target, $who, $kind, $score, $tag, $where)
{
    $dup = (int)val("SELECT id FROM reports WHERE reported_id=? AND reason=? AND details LIKE ? ORDER BY id DESC LIMIT 1", [$target, AUTO_NUDITY_REASON, '%' . $tag . ' %']);
    if ($dup) return ['banned' => $who === 'self' ? 'me' : 'peer', 'action' => null, 'days' => null, 'report_id' => $dup];
    // someone reporting other people's nudity many times: send it to a moderator instead of banning
    $flood = $who !== 'self' && (int)val("SELECT COUNT(*) FROM reports WHERE reporter_id=? AND reason=? AND created_at > NOW() - INTERVAL 30 DAY", [$me['id'], AUTO_NUDITY_REASON]) >= 3;
    $t = row("SELECT * FROM users WHERE id=?", [$target]);
    $ban = $t && $t['role'] !== 'admin' && !$flood;
    $action = 'suspended';
    if ($ban) q("UPDATE users SET status='suspended', suspended_until=NULL WHERE id=? AND status<>'banned'", [$target]);
    $what = ['nsfw' => 'sexual content', 'KNOWN_IMAGE' => 'a known nudity picture', 'FEMALE_BREAST_EXPOSED' => 'exposed breasts', 'FEMALE_GENITALIA_EXPOSED' => 'exposed genitals',
        'MALE_GENITALIA_EXPOSED' => 'exposed genitals', 'BUTTOCKS_EXPOSED' => 'exposed buttocks', 'ANUS_EXPOSED' => 'exposed anus', 'BELLY_EXPOSED' => 'an exposed stomach', 'MALE_BREAST_EXPOSED' => 'a bare chest'][$kind] ?? 'nudity';
    q("INSERT INTO reports (reporter_id, reported_id, reason, details) VALUES (?,?,?,?)", [$me['id'], $target, AUTO_NUDITY_REASON,
        'Showed ' . $what . ' in a ' . $where . ' · seen on ' . ($who === 'self' ? 'their own camera by their app' : 'their video by another member\'s app') . ' · score ' . number_format($score, 2) . ' · ' . $tag . ' '
        . ($ban ? '· account suspended automatically until an administrator restores it' : ($flood ? '· not banned automatically (many reports from this member)' : '· not banned automatically (administrator account)') . ' — please review')
        . '.']);
    $rid = (int)db()->lastInsertId();
    foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'system', $target, 'Member #' . $target . ($ban ? ' was suspended automatically (until you restore them) for' : ' was reported for') . ' ' . $what . ' in a ' . $where . '. Check Admin → Reports.');
    return ['banned' => $ban ? ($who === 'self' ? 'me' : 'peer') : null, 'action' => $ban ? $action : null, 'days' => null, 'report_id' => $rid];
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
/* Write on the report what happened to its snapshots, so an admin knows why there are none. */
function evidence_note($rid, $shots, $saved)
{
    if (!$rid) return;
    $d = (string)val("SELECT details FROM reports WHERE id=?", [$rid]);
    if (strpos($d, ' Snapshots: ') !== false) return; // said already (same call or live reported again)
    $ver = (string)($_SERVER['HTTP_X_APP_VERSION'] ?? '');
    $web = ($_SERVER['HTTP_X_CLIENT'] ?? '') === 'web';
    $sent = is_array($shots) ? count($shots) : 0;
    if ($saved) $n = $saved . ' saved for review';
    elseif (!$sent) $n = $web ? 'none sent by the browser (the page may be an old copy: refresh it)'
        : (version_compare($ver !== '' ? $ver : '0', '2.3.4', '<') ? 'none — this member\'s app (v' . ($ver !== '' ? $ver : '?') . ') is too old to send them; version 2.3.4 or newer does'
        : 'none were sent by the app (v' . $ver . ')');
    elseif (evidence_dir() === '') $n = $sent . ' received but NOT saved — no folder can be written (see Admin → Safety)';
    else $n = $sent . ' received but none were usable pictures';
    q("UPDATE reports SET details = CONCAT(details, ?) WHERE id=?", [' Snapshots: ' . $n . '.', $rid]);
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

/* ---------------- LIVE STREAMS ----------------
 * Same technology as video calls: WebRTC from the host's phone straight to each viewer, with the
 * server only passing offer / answer / ICE messages (polling). No media server is needed, so the
 * host's upload limits the audience: LIVE_MAX_VIEWERS (default 15). Going live needs an active
 * subscription; watching and commenting are free for every member. */
function live_expire()
{
    $gone = array_map('intval', array_column(rows("SELECT id FROM lives WHERE status='live' AND beat_at < NOW() - INTERVAL 30 SECOND LIMIT 50"), 'id'));
    if ($gone) {
        q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='timeout' WHERE status='live' AND id IN (" . implode(',', $gone) . ")");
        foreach ($gone as $g) live_closed($g, 'timeout');
    }
    // phone-to-phone viewers send a heartbeat; on the live server, LiveKit tells us when they leave (webhook)
    q("UPDATE live_viewers v JOIN lives l ON l.id=v.live_id AND l.mode='p2p' SET v.left_at=NOW() WHERE v.left_at IS NULL AND v.seen_at < NOW() - INTERVAL 25 SECOND");
}
function live_viewer_count($lid) { return (int)val("SELECT COUNT(*) FROM live_viewers WHERE live_id=? AND left_at IS NULL", [(int)$lid]); }

/* ---- Live video server (LiveKit) ----
 * When LIVEKIT_* is set, the host's phone sends ONE stream to the live server, which copies it to every viewer
 * (in the quality each viewer's network can take). Comments, hearts and viewer counts are sent into the room
 * by this API, so viewers never need to poll. */
function lk_on() { return LIVEKIT_URL !== '' && LIVEKIT_API_KEY !== '' && LIVEKIT_API_SECRET !== ''; }
function lk_room($lid) { return 'zav-live-' . (int)$lid; }
/* Apps from v2.2.0 send X-App-Version and can use the live video server; older apps stay phone-to-phone. */
function app_has_sfu() { return version_compare((string)($_SERVER['HTTP_X_APP_VERSION'] ?? '0'), '2.2.0', '>='); }
function lk_token($identity, $name, $grant, $ttl = 21600)
{
    return jwt_hs256(['iss' => LIVEKIT_API_KEY, 'sub' => (string)$identity, 'name' => (string)$name, 'nbf' => time() - 10, 'exp' => time() + $ttl, 'video' => $grant], LIVEKIT_API_SECRET);
}
function lk_join($l, $me, $host)
{
    $g = ['room' => lk_room($l['id']), 'roomJoin' => true, 'canSubscribe' => true, 'canPublish' => $host, 'canPublishData' => false];
    if ($host) $g['canPublishSources'] = ['camera', 'microphone'];
    else $g['hidden'] = true; // viewers are invisible to each other, so huge audiences don't flood every phone with join/leave updates
    return ['url' => LIVEKIT_URL, 'token' => lk_token('u' . (int)$me['id'], $me['name'], $g), 'room' => lk_room($l['id'])];
}
function lk_api($method, $body)
{
    $base = LIVEKIT_API_URL !== '' ? LIVEKIT_API_URL : preg_replace('#^ws#', 'http', LIVEKIT_URL);
    $room = (string)($body['room'] ?? '');
    $tok = lk_token('zaventra-api', 'ZAVENTRA', ['room' => $room, 'roomAdmin' => true, 'roomCreate' => true, 'roomList' => true], 120);
    $ch = curl_init(rtrim($base, '/') . '/twirp/livekit.RoomService/' . $method);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $tok], CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 5]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200 && $method !== 'DeleteRoom') error_log('ZAVENTRA live server: ' . $method . ' HTTP ' . $code . ' ' . substr((string)$r, 0, 200));
    return $code === 200 ? (json_decode((string)$r, true) ?: []) : null;
}
/* Queue a message for everyone in a live room; sent after the reply. */
function lk_send($lid, $msg)
{
    global $ZLK;
    if (!lk_on()) return;
    if (!is_array($ZLK)) { $ZLK = []; defer_job('lk_flush'); }
    $ZLK[] = [(int)$lid, $msg];
}
function lk_flush()
{
    global $ZLK;
    $q = $ZLK ?: []; $ZLK = [];
    foreach ($q as $m) {
        list($lid, $msg) = $m;
        if (($msg['t'] ?? '') === 'delete') { lk_api('DeleteRoom', ['room' => lk_room($lid)]); continue; }
        lk_api('SendData', ['room' => lk_room($lid), 'data' => base64_encode(json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 'kind' => 'RELIABLE', 'topic' => 'zaventra']);
    }
}
/* A live just ended: tell everyone in the room, then close the room on the live server. */
function live_closed($lid, $reason)
{
    q("UPDATE live_viewers SET left_at=NOW() WHERE live_id=? AND left_at IS NULL", [(int)$lid]);
    if (!lk_on() || val("SELECT mode FROM lives WHERE id=?", [(int)$lid]) !== 'sfu') return;
    lk_send($lid, ['t' => 'end', 'reason' => $reason]);
    lk_send($lid, ['t' => 'delete']);
}
/* Show "joined 👋" lines, but not more than 12 every 10 seconds, so a big audience doesn't bury the comments. */
function live_join_line($lid, $uid)
{
    if ((int)val("SELECT COUNT(*) FROM live_comments WHERE live_id=? AND kind='join' AND created_at > NOW() - INTERVAL 10 SECOND", [(int)$lid]) >= 12) return null;
    q("INSERT INTO live_comments (live_id, user_id, kind, body) VALUES (?,?,?,?)", [(int)$lid, (int)$uid, 'join', '']);
    return live_comment_json(row("SELECT c.*, u.name, u.photo, u.highlight_until, u.gift_points_total FROM live_comments c JOIN users u ON u.id=c.user_id WHERE c.id=?", [db()->lastInsertId()]));
}
function live_json($l, $me)
{
    $h = row("SELECT * FROM users WHERE id=?", [(int)$l['host_id']]);
    return ['id' => (int)$l['id'], 'title' => $l['title'], 'status' => $l['status'], 'host' => $h ? card($h, $me) : null, 'host_id' => (int)$l['host_id'],
        'viewers' => live_viewer_count($l['id']), 'hearts' => (int)$l['hearts'], 'peak' => (int)$l['peak'], 'started_at' => iso($l['started_at']),
        'is_host' => $me && (int)$me['id'] === (int)$l['host_id'], 'end_reason' => $l['end_reason'], 'mode' => $l['mode'] ?? 'p2p', 'gift_coins' => (int)($l['gift_coins'] ?? 0)];
}
function live_for($id, $me, $mustBeLive = true)
{
    $l = row("SELECT * FROM lives WHERE id=?", [(int)$id]);
    if (!$l || blocked($me['id'], $l['host_id'])) fail('This live has ended.', 404, ['code' => 'live_over']);
    if ($mustBeLive && $l['status'] !== 'live') fail('This live has ended.', 409, ['code' => 'live_over']);
    return $l;
}
function live_comment_json($c)
{
    $g = !empty($c['gift']) ? (gift_types()[$c['gift']] ?? null) : null;
    return ['id' => (int)$c['id'], 'kind' => $c['kind'], 'body' => $c['body'], 'user_id' => (int)$c['user_id'], 'name' => $c['name'] ?? '', 'photo' => img_url($c['photo'] ?? null), 'ts' => iso($c['created_at']),
        'gift' => $g ? ['key' => $g['key'], 'emoji' => $g['emoji'], 'name' => $g['name'], 'coins' => $g['coins']] : null,
        'highlight' => gift_until($c['highlight_until'] ?? null), 'badge' => gift_badge($c['gift_points_total'] ?? 0)];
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
/* ---------------- WEBSOCKET (Centrifugo) ----------------
 * When RT_* is set, each change is also pushed down the member's open WebSocket ("something changed, sync
 * now"), so the app no longer has to ask every few seconds. Messages are sent in one batch after the reply. */
function rt_on() { return RT_WS_URL !== '' && RT_API_URL !== '' && RT_API_KEY !== '' && RT_TOKEN_SECRET !== ''; }
function rt_channel($uid) { return 'user' . (int)$uid; }
function rt_queue($uid, $kind)
{
    global $ZRT;
    if (!rt_on()) return;
    if (!is_array($ZRT)) { $ZRT = []; defer_job('rt_flush'); }
    $ZRT[(int)$uid][$kind] = true;
}
function rt_flush()
{
    global $ZRT;
    if (!$ZRT) return;
    $cmds = [];
    foreach ($ZRT as $uid => $kinds) $cmds[] = ['publish' => ['channel' => rt_channel($uid), 'data' => ['kinds' => array_keys($kinds)]]];
    $ZRT = [];
    foreach (array_chunk($cmds, 500) as $chunk) rt_api('batch', ['commands' => $chunk, 'parallel' => true]);
}
function rt_api($method, $body)
{
    $ch = curl_init(rtrim(RT_API_URL, '/') . '/' . $method);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-API-Key: ' . RT_API_KEY], CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 5]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) error_log('ZAVENTRA realtime: HTTP ' . $code . ' ' . substr((string)$r, 0, 200));
    return $code === 200 ? json_decode((string)$r, true) : null;
}
function jwt_hs256($claims, $secret)
{
    $h = b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $p = b64url(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $h . '.' . $p . '.' . b64url(hash_hmac('sha256', $h . '.' . $p, $secret, true));
}
function jwt_hs256_verify($jwt, $secret)
{
    $p = explode('.', (string)$jwt);
    if (count($p) !== 3) return null;
    if (!hash_equals(b64url(hash_hmac('sha256', $p[0] . '.' . $p[1], $secret, true)), $p[2])) return null;
    $c = json_decode(base64_decode(strtr($p[1], '-_', '+/')), true);
    if (!is_array($c) || (isset($c['exp']) && $c['exp'] < time() - 30) || (isset($c['nbf']) && $c['nbf'] > time() + 30)) return null;
    return $c;
}
/* Work that runs after the reply has gone back to the phone (WebSocket messages, live video commands). */
function defer_job($fn)
{
    global $ZJOBS;
    if (!is_array($ZJOBS)) {
        $ZJOBS = [];
        register_shutdown_function(function () {
            global $ZJOBS;
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
            foreach ($ZJOBS as $j) { try { $j(); } catch (Throwable $e) { error_log('ZAVENTRA job: ' . $e->getMessage()); } }
        });
    }
    $ZJOBS[] = $fn;
}
function notify($uid, $type, $from = null, $data = '') {
    $sk = ['like' => 'likes', 'superlike' => 'likes', 'match' => 'matches', 'automatch' => 'matches', 'follow' => 'follow', 'visit' => 'likes',
        'premium' => 'me', 'verified' => 'me', 'photo_approved' => 'me', 'photo_rejected' => 'me', 'purchase' => 'me', 'gift' => 'me', 'missed_call' => 'message', 'capsule' => 'message', 'date' => 'message', 'goodbye' => 'message'];
    sync_bump($uid, 'notify'); if (isset($sk[$type])) sync_bump($uid, $sk[$type]);
 q("INSERT INTO notifications (user_id, type, from_id, data) VALUES (?,?,?,?)", [$uid, $type, $from, mb_substr((string)$data, 0, 255)]); push_for_notify($uid, $type, $from, (string)$data); }
function likes_today($uid, $super = false) { return (int)val("SELECT COUNT(*) FROM likes WHERE from_id=? AND created_at>=CURDATE() AND " . ($super ? "type='super'" : "type<>'pass'"), [$uid]); }
function split_tags($s) { return array_values(array_filter(array_map('trim', explode(',', (string)$s)), 'strlen')); }
function tags($s, $max = 15)
{
    if (is_array($s)) $s = implode(',', $s);
    $out = [];
    foreach (explode(',', (string)$s) as $t) { $t = trim(preg_replace('/\s+/u', ' ', strip_tags($t))); if ($t !== '' && !isset($out[mb_strtolower($t)])) $out[mb_strtolower($t)] = mb_substr($t, 0, 30); }
    return implode(', ', array_slice(array_values($out), 0, $max));
}
function dist_km($a, $b)
{
    if (!$a || $a['lat'] === null || $a['lng'] === null || $b['lat'] === null || $b['lng'] === null || empty($b['show_distance'])) return null;
    $la1 = deg2rad((float)$a['lat']); $la2 = deg2rad((float)$b['lat']); $dla = $la2 - $la1; $dlo = deg2rad((float)$b['lng'] - (float)$a['lng']);
    $h = sin($dla / 2) ** 2 + cos($la1) * cos($la2) * sin($dlo / 2) ** 2;
    $km = 2 * 6371 * asin(min(1, sqrt($h)));
    return $km < 1 ? 1 : (int)round($km);
}
function country_code($c)
{
    static $m = null;
    if ($m === null) $m = array_combine(countries(), explode('|', 'AF|AL|DZ|AD|AO|AG|AR|AM|AU|AT|AZ|BS|BH|BD|BB|BY|BE|BZ|BJ|BT|BO|BA|BW|BR|BN|BG|BF|BI|CV|KH|CM|CA|CF|TD|CL|CN|CO|KM|CG|CR|CI|HR|CU|CY|CZ|CD|DK|DJ|DM|DO|EC|EG|SV|GQ|ER|EE|SZ|ET|FJ|FI|FR|GA|GM|GE|DE|GH|GR|GD|GT|GN|GW|GY|HT|HN|HK|HU|IS|IN|ID|IR|IQ|IE|IL|IT|JM|JP|JO|KZ|KE|KI|XK|KW|KG|LA|LV|LB|LS|LR|LY|LI|LT|LU|MG|MW|MY|MV|ML|MT|MH|MR|MU|MX|FM|MD|MC|MN|ME|MA|MZ|MM|NA|NR|NP|NL|NZ|NI|NE|NG|KP|MK|NO|OM|PK|PW|PS|PA|PG|PY|PE|PH|PL|PT|PR|QA|RO|RU|RW|KN|LC|VC|WS|SM|ST|SA|SN|RS|SC|SL|SG|SK|SI|SB|SO|ZA|KR|SS|ES|LK|SD|SR|SE|CH|SY|TW|TJ|TZ|TH|TL|TG|TO|TT|TN|TR|TM|TV|UG|UA|AE|GB|US|UY|UZ|VU|VA|VE|VN|YE|ZM|ZW'));
    return $c && isset($m[$c]) ? $m[$c] : null;
}
// Free members can send a limited number of messages in total; Premium is unlimited. -1 = unlimited.
function messages_sent($uid) { return (int)val("SELECT COUNT(*) FROM messages WHERE sender_id=? AND (kind IS NULL OR kind<>'call')", [$uid]); }
function messages_left($u)
{
    if (!$u || premium($u)) return -1;
    $lim = (int)setting('free_message_limit', 4);
    return $lim > 0 ? max(0, $lim + (int)($u['credit_messages'] ?? 0) - messages_sent($u['id'])) : -1;
}
// Small 480px copy of a photo for lists and grids (made once, then served from disk).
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
// Smart Match score (35–99): mutual preferences, shared interests, goals, Values DNA, distance and activity.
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

/* ---------------- PUSH NOTIFICATIONS (Firebase Cloud Messaging, HTTP v1) ---------------- */
/* On the Contabo server the Google key files live in ZV_SECRETS; the same file name as in config.php is looked up there. */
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

/* ---------------- VOICE & VIDEO CALLS (WebRTC; this server relays the signalling) ---------------- */
function ice_servers($uid)
{
    $s = [['urls' => ['stun:stun.l.google.com:19302', 'stun:stun1.l.google.com:19302']]];
    if (TURN_URLS !== '') {
        $urls = array_map('trim', explode(',', TURN_URLS));
        if (TURN_SECRET !== '') { $user = (time() + 86400) . ':' . (int)$uid; $s[] = ['urls' => $urls, 'username' => $user, 'credential' => base64_encode(hash_hmac('sha1', $user, TURN_SECRET, true))]; }
        elseif (TURN_USERNAME !== '') $s[] = ['urls' => $urls, 'username' => TURN_USERNAME, 'credential' => TURN_PASSWORD];
    }
    return $s;
}
function call_json($c, $meId)
{
    $out = (int)$c['caller_id'] === (int)$meId;
    return ['id' => (int)$c['id'], 'type' => $c['type'], 'status' => $c['status'], 'direction' => $out ? 'outgoing' : 'incoming',
        'other_id' => (int)($out ? $c['callee_id'] : $c['caller_id']), 'created_at' => iso($c['created_at']), 'answered_at' => iso($c['answered_at']),
        'ended_at' => iso($c['ended_at']), 'duration' => (int)$c['duration']];
}
function call_line($c)
{
    $kind = $c['type'] === 'video' ? 'Video call' : 'Voice call';
    if ($c['status'] === 'ended' && (int)$c['duration'] > 0) return ($c['type'] === 'video' ? '📹 ' : '📞 ') . $kind . ' · ' . gmdate((int)$c['duration'] >= 3600 ? 'G:i:s' : 'i:s', (int)$c['duration']);
    if (in_array($c['status'], ['missed', 'cancelled'], true)) return '📵 Missed ' . strtolower($kind);
    if ($c['status'] === 'rejected') return '📵 ' . $kind . ' declined';
    return ($c['type'] === 'video' ? '📹 ' : '📞 ') . $kind;
}
// Finish a call: store the outcome, show it in the chat, and tell the other person if they missed it.
function call_finish($c, $status, $by)
{
    $dur = ($status === 'ended' && $c['answered_at']) ? max(0, time() - strtotime($c['answered_at'])) : 0;
    if (!q("UPDATE calls SET status=?, ended_at=NOW(), duration=?, ended_by=? WHERE id=? AND status IN ('ringing','accepted')", [$status, $dur, $by, $c['id']])->rowCount()) return;
    $c = row("SELECT * FROM calls WHERE id=?", [$c['id']]);
    q("INSERT INTO messages (sender_id, receiver_id, body, kind, ref_id, is_read) VALUES (?,?,?,'call',?,?)", [$c['caller_id'], $c['callee_id'], call_line($c), $c['id'], $status === 'ended' ? 1 : 0]);
    sync_bump([$c['caller_id'], $c['callee_id']], 'message');
    if (in_array($status, ['missed', 'cancelled'], true)) notify($c['callee_id'], 'missed_call', $c['caller_id'], $c['type']);
}
// Calls ring for 45 seconds; after that they count as missed. Calls left open (app killed) end after 4 hours.
function call_expire()
{
    foreach (rows("SELECT * FROM calls WHERE status='ringing' AND created_at < NOW() - INTERVAL 45 SECOND LIMIT 20") as $c) call_finish($c, 'missed', null);
    foreach (rows("SELECT * FROM calls WHERE status='accepted' AND answered_at < NOW() - INTERVAL 4 HOUR LIMIT 20") as $c) call_finish($c, 'ended', null);
}
function call_for($id, $me)
{
    $c = row("SELECT * FROM calls WHERE id=? AND (caller_id=? OR callee_id=?)", [(int)$id, $me['id'], $me['id']]);
    if (!$c) fail('Call not found.', 404, ['code' => 'call_missing']);
    return $c;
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
    if (($m['kind'] ?? '') === 'call') return (string)$m['body'];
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

function excl_sql($meId) { $meId = (int)$meId; return " AND u.status='active' AND u.id<>$meId AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$meId) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$meId) "; }
function incog_sql($meId) { $meId = (int)$meId; return " AND (u.incognito=0 OR u.premium_until IS NULL OR u.premium_until<NOW() OR u.id IN (SELECT from_id FROM likes WHERE to_id=$meId AND type<>'pass')) "; }
function gender_sql($me) { $s = $me['looking_for'] === 'everyone' ? '' : " AND u.gender=" . db()->quote($me['looking_for']); return $s . " AND (u.looking_for='everyone' OR u.looking_for=" . db()->quote($me['gender']) . ") "; }

/* ---------------- OPTION LISTS & FEATURE CONTENT ---------------- */
function opts()
{
    return [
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
}
function pick($k, $v)
{
    $o = opts()[$k]; $v = (string)$v;
    if (array_keys($o) !== range(0, count($o) - 1)) return isset($o[$v]) ? $v : null;
    return in_array($v, $o, true) ? $v : null;
}
function vibes()
{
    return ['chat' => '☕ Up for a chat', 'video' => '📹 Open to a video date', 'deep' => '🌙 Deep talks tonight',
        'weekend' => '🎉 Free this weekend', 'serious' => '💍 Looking for something serious', 'travel' => '✈️ Travelling soon'];
}
function dna_questions()
{
    return [
        ['q' => 'Your ideal Friday night?', 'a' => ['Cozy night in', 'Dinner out', 'Dancing & parties', 'Spontaneous adventure']],
        ['q' => 'Long term, you want…', 'a' => ['Marriage', 'A committed partnership', 'To take it slow', 'Not sure yet']],
        ['q' => 'Children?', 'a' => ['I want kids', 'I have kids & want more', 'I have kids, that\'s enough', 'No kids for me']],
        ['q' => 'Faith in your life is…', 'a' => ['Central', 'Important', 'A small part', 'Not part of it']],
        ['q' => 'With money you are…', 'a' => ['A saver', 'Balanced', 'A spender', 'An investor']],
        ['q' => 'In a disagreement you…', 'a' => ['Talk it out right away', 'Cool off first', 'Write it down', 'Let it go']],
        ['q' => 'Your love language?', 'a' => ['Words of affirmation', 'Quality time', 'Acts of service', 'Physical touch']],
        ['q' => 'Where would you love to live?', 'a' => ['Big city', 'Small town', 'Countryside', 'Abroad / anywhere']],
        ['q' => 'Your social battery?', 'a' => ['Introvert', 'Ambivert', 'Extrovert', 'Depends on the day']],
        ['q' => 'A perfect Sunday morning?', 'a' => ['Early workout', 'Sleeping in', 'Brunch with friends', 'Worship & family time']],
        ['q' => 'Travel for you is…', 'a' => ['A lifestyle', 'A few trips a year', 'Rare', 'A dream to live abroad']],
        ['q' => 'How do you like to keep in touch?', 'a' => ['Texting all day', 'A few messages a day', 'Once a day is enough', 'I prefer calls']],
    ];
}
function spark_questions()
{
    return ['What small thing instantly makes your day better?', 'Describe your perfect first date in one sentence.', 'What is a dream you have never told anyone?',
        'Which country would you move to tomorrow, and why?', 'What song is stuck in your head lately?', 'What does home mean to you?',
        'The best advice anyone ever gave you?', 'What are you secretly really good at?', 'What would your friends say is your best quality?',
        'Pineapple on pizza: love it or crime? Defend yourself.', 'What is the most beautiful place you have ever been?', 'What are you grateful for today?',
        'If we had one day anywhere in the world, where are we going?', 'What is your love language and how do you show it?', 'What makes you laugh every time?',
        'Your go-to comfort food?', 'What is something you are proud of this year?', 'Early bird or night owl — and what do you do with those hours?',
        'What is a deal-breaker for you in a relationship?', 'Which skill would you love to learn together with a partner?', 'What book or film changed you?',
        'Describe your family in three words.', 'What is your idea of a perfect weekend?', 'What tradition from your culture do you love most?',
        'Coffee, tea or something else to start the day?', 'What does a healthy relationship look like to you?', 'What is the bravest thing you have done?',
        'What would you cook for someone you like?', 'What is on your bucket list for next year?', 'Who inspires you the most and why?',
        'Beach holiday or mountain escape?', 'What is a green flag you look for?', 'What is your hidden talent?', 'Which language would you love to speak fluently?',
        'Describe your vibe using only emojis.', 'What is the kindest thing a stranger did for you?', 'What does success look like for you in five years?',
        'Your favourite way to spend a rainy day?', 'What is a small habit that changed your life?', 'What question do you wish people asked you more often?'];
}
function spark_today() { $d = gmdate('Y-m-d'); $qs = spark_questions(); $i = (int)floor((strtotime($d) - strtotime('2024-01-01')) / 86400) % count($qs); return [$d, $qs[$i]]; }
function countries()
{
    return explode('|', "Afghanistan|Albania|Algeria|Andorra|Angola|Antigua and Barbuda|Argentina|Armenia|Australia|Austria|Azerbaijan|Bahamas|Bahrain|Bangladesh|Barbados|Belarus|Belgium|Belize|Benin|Bhutan|Bolivia|Bosnia and Herzegovina|Botswana|Brazil|Brunei|Bulgaria|Burkina Faso|Burundi|Cabo Verde|Cambodia|Cameroon|Canada|Central African Republic|Chad|Chile|China|Colombia|Comoros|Congo|Costa Rica|Cote d'Ivoire|Croatia|Cuba|Cyprus|Czechia|Democratic Republic of the Congo|Denmark|Djibouti|Dominica|Dominican Republic|Ecuador|Egypt|El Salvador|Equatorial Guinea|Eritrea|Estonia|Eswatini|Ethiopia|Fiji|Finland|France|Gabon|Gambia|Georgia|Germany|Ghana|Greece|Grenada|Guatemala|Guinea|Guinea-Bissau|Guyana|Haiti|Honduras|Hong Kong|Hungary|Iceland|India|Indonesia|Iran|Iraq|Ireland|Israel|Italy|Jamaica|Japan|Jordan|Kazakhstan|Kenya|Kiribati|Kosovo|Kuwait|Kyrgyzstan|Laos|Latvia|Lebanon|Lesotho|Liberia|Libya|Liechtenstein|Lithuania|Luxembourg|Madagascar|Malawi|Malaysia|Maldives|Mali|Malta|Marshall Islands|Mauritania|Mauritius|Mexico|Micronesia|Moldova|Monaco|Mongolia|Montenegro|Morocco|Mozambique|Myanmar|Namibia|Nauru|Nepal|Netherlands|New Zealand|Nicaragua|Niger|Nigeria|North Korea|North Macedonia|Norway|Oman|Pakistan|Palau|Palestine|Panama|Papua New Guinea|Paraguay|Peru|Philippines|Poland|Portugal|Puerto Rico|Qatar|Romania|Russia|Rwanda|Saint Kitts and Nevis|Saint Lucia|Saint Vincent and the Grenadines|Samoa|San Marino|Sao Tome and Principe|Saudi Arabia|Senegal|Serbia|Seychelles|Sierra Leone|Singapore|Slovakia|Slovenia|Solomon Islands|Somalia|South Africa|South Korea|South Sudan|Spain|Sri Lanka|Sudan|Suriname|Sweden|Switzerland|Syria|Taiwan|Tajikistan|Tanzania|Thailand|Timor-Leste|Togo|Tonga|Trinidad and Tobago|Tunisia|Turkey|Turkmenistan|Tuvalu|Uganda|Ukraine|United Arab Emirates|United Kingdom|United States|Uruguay|Uzbekistan|Vanuatu|Vatican City|Venezuela|Vietnam|Yemen|Zambia|Zimbabwe");
}

/* ---------------- UNIQUE FEATURES ---------------- */
// Values DNA: % of shared answers among questions both answered
function dna_match($a, $b)
{
    $x = (string)($a['dna'] ?? ''); $y = (string)($b['dna'] ?? '');
    $both = 0; $same = 0;
    for ($i = 0, $n = min(strlen($x), strlen($y)); $i < $n; $i++) {
        if ($x[$i] !== '0' && $y[$i] !== '0') { $both++; if ($x[$i] === $y[$i]) $same++; }
    }
    return $both >= 4 ? (int)round(40 + 60 * $same / $both) : null;
}
// Golden Hours: when both people are awake (08:00–23:00 local), expressed in the viewer's local time
function golden_hours($me, $o)
{
    if ($me['tz_offset'] === null || $o['tz_offset'] === null) return null;
    $ta = (int)$me['tz_offset']; $tb = (int)$o['tz_offset'];
    $awake = function ($utcMin, $tz) { $l = (($utcMin + $tz) % 1440 + 1440) % 1440; return $l >= 480 && $l < 1380; };
    $slots = [];
    for ($s = 0; $s < 48; $s++) { $m = $s * 30; if ($awake($m, $ta) && $awake($m, $tb)) $slots[] = ((($m + $ta) % 1440) + 1440) % 1440; }
    sort($slots);
    $ranges = []; $start = null; $prev = null;
    foreach ($slots as $l) {
        if ($start === null) { $start = $l; $prev = $l; continue; }
        if ($l !== $prev + 30) { $ranges[] = [$start, $prev + 30]; $start = $l; }
        $prev = $l;
    }
    if ($start !== null) $ranges[] = [$start, $prev + 30];
    $fmt = function ($m) { $m = $m % 1440; return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); };
    $theirNow = ((intdiv(time(), 60) + $tb) % 1440 + 1440) % 1440;
    $diff = ($tb - $ta) / 60;
    return ['hours' => count($slots) / 2, 'ranges' => array_map(function ($r) use ($fmt) { return [$fmt($r[0]), $fmt($r[1])]; }, $ranges),
        'their_time' => $fmt((int)$theirNow), 'diff_hours' => $diff];
}
// Kindness badge: replies to people who message first, and no recent reports
function kindness($uid)
{
    $r = row("SELECT COUNT(*) c, COALESCE(SUM(EXISTS(SELECT 1 FROM messages x WHERE x.sender_id=? AND x.receiver_id=f.sender_id)),0) rep
        FROM (SELECT sender_id, MIN(id) mid FROM messages WHERE receiver_id=? GROUP BY sender_id) f
        WHERE NOT EXISTS (SELECT 1 FROM messages e WHERE e.sender_id=? AND e.receiver_id=f.sender_id AND e.id < f.mid)", [$uid, $uid, $uid]);
    $c = (int)$r['c']; $rep = (int)$r['rep'];
    $reports = (int)val("SELECT COUNT(*) FROM reports WHERE reported_id=? AND status<>'dismissed' AND created_at > NOW() - INTERVAL 90 DAY", [$uid]);
    $rate = $c ? (int)round(100 * $rep / $c) : null;
    return ['reply_rate' => $rate, 'badge' => $c >= 3 && $rate >= 70 && $reports === 0];
}
// Scam Shield: flags risky messages, blocks explicit ones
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
// Soul First: photos stay blurred to others until both have sent 3+ messages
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
function photo_url_for($owner, $viewer, $file, $forceBlur = false)
{
    if (!$file) return [null, false];
    $vid = $viewer ? (int)$viewer['id'] : 0;
    $blur = $forceBlur || (!empty($owner['soul_first']) && ($vid === 0 || ($vid !== (int)$owner['id'] && !revealed($vid, $owner['id']))));
    if ($blur) return [img_url(blurred_file($file)), true];
    return [img_url($file), false];
}

/* ---------------- NUDITY / ADULT CONTENT SHIELD ---------------- */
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
    $ok = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if (defined('IMAGETYPE_WEBP')) $ok[] = IMAGETYPE_WEBP;
    if (!in_array($info[2], $ok, true) || !function_exists('imagecreatetruecolor')) return null;
    ensure_upload_dir();
    $src = @imagecreatefromstring(file_get_contents($tmp));
    if (!$src) return null;
    if ($info[2] == IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (@exif_read_data($tmp))['Orientation'] ?? 1;
        if ($o == 3) $src = imagerotate($src, 180, 0); elseif ($o == 6) $src = imagerotate($src, -90, 0); elseif ($o == 8) $src = imagerotate($src, 90, 0);
    }
    $w = imagesx($src); $h = imagesy($src); $s = min(1, 1280 / max($w, $h)); $nw = (int)round($w * $s); $nh = (int)round($h * $s);
    $dst = imagecreatetruecolor($nw, $nh); imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $name = $prefix . '_' . bin2hex(random_bytes(12)) . '.jpg';
    $ok = imagejpeg($dst, UPLOAD_DIR . $name, 86);
    imagedestroy($src); imagedestroy($dst);
    return $ok ? $name : null;
}
function unlink_upload($f) { if ($f && strpos($f, '/') === false && strpos($f, '..') === false) { @unlink(UPLOAD_DIR . $f); foreach (['b_', 't_'] as $pre) { $b = $pre . preg_replace('/\.\w+$/', '', $f) . '.jpg'; if (is_file(UPLOAD_DIR . $b)) @unlink(UPLOAD_DIR . $b); } } }
function refresh_primary($uid)
{
    $cur = val("SELECT photo FROM users WHERE id=?", [$uid]);
    if ($cur && val("SELECT 1 FROM photos WHERE user_id=? AND filename=? AND status='approved'", [$uid, $cur])) return;
    $next = val("SELECT filename FROM photos WHERE user_id=? AND status='approved' ORDER BY id ASC LIMIT 1", [$uid]);
    q("UPDATE users SET photo=? WHERE id=?", [$next ?: null, $uid]);
}

/* ---------------- USER JSON ---------------- */
/* "Today's vibe" was removed from ZAVENTRA: never shown anymore, also not in older app versions. */
function active_vibe($u) { return null; }
function card($u, $me, $forceBlur = false)
{
    list($photo, $blur) = photo_url_for($u, $me, $u['photo'], $forceBlur);
    $km = dist_km($me, $u);
    $thumb = $blur ? $photo : (img_url(thumb_file($u['photo'])) ?: $photo);
    return [
        'id' => (int)$u['id'], 'name' => $u['name'], 'age' => $u['hide_age'] ? null : age($u['dob']), 'city' => $u['city'], 'country' => $u['country'],
        'cc' => country_code($u['country']), 'score' => ($me && (int)($me['id'] ?? 0) > 0) ? compat($me, $u, $km) : null,
        'distance' => $km, 'photo' => $photo, 'thumb' => $thumb, 'blurred' => $blur, 'verified' => (bool)$u['is_verified'], 'online' => online($u),
        'premium' => premium($u), 'headline' => $u['headline'], 'msg_privacy' => $u['msg_privacy'] ?? 'everyone', 'goal' => $u['relationship_goal'], 'occupation' => $u['occupation'],
        'vibe' => active_vibe($u), 'match' => $me ? dna_match($me, $u) : null, 'interests' => array_slice(split_tags($u['interests']), 0, 6),
        'tz_offset' => $u['tz_offset'] === null ? null : (int)$u['tz_offset'], 'soul_first' => (bool)$u['soul_first'],
        'boosted' => !empty($u['boost_until']) && strtotime($u['boost_until']) > time(), 'last_seen' => last_seen($u),
        'spotlight' => gift_until($u['spotlight_until'] ?? null), 'gift_frame' => gift_until($u['frame_until'] ?? null), 'gift_badge' => gift_badge($u['gift_points_total'] ?? 0),
    ];
}
function gated_card($u) { return ['id' => 0, 'name' => 'Someone', 'photo' => img_url(blurred_file($u['photo'])), 'blurred' => true, 'age' => null, 'city' => null, 'country' => $u['country'], 'verified' => false, 'online' => false, 'gated' => true]; }
function me_json($u)
{
    $photos = array_map(function ($p) use ($u) { return ['id' => (int)$p['id'], 'url' => img_url($p['filename']), 'status' => $p['status'], 'note' => $p['status'] === 'approved' ? null : $p['mod_note'], 'primary' => $p['filename'] === $u['photo']]; },
        rows("SELECT * FROM photos WHERE user_id=? ORDER BY id ASC", [$u['id']]));
    $ver = row("SELECT status FROM verifications WHERE user_id=? ORDER BY id DESC LIMIT 1", [$u['id']]);
    $fields = ['photo' => 20, 'bio' => 15, 'headline' => 10, 'interests' => 10, 'occupation' => 6, 'relationship_goal' => 6, 'education' => 4, 'height_cm' => 4, 'languages' => 4, 'city' => 3, 'lat' => 4, 'is_verified' => 6, 'dna' => 8];
    $score = 0; foreach ($fields as $k => $w) if (!empty($u[$k])) $score += $w;
    $prem = premium($u);
    $out = [];
    foreach (['id', 'email', 'name', 'gender', 'looking_for', 'dob', 'country', 'city', 'headline', 'bio', 'occupation', 'education', 'height_cm', 'body_type', 'relationship_goal',
                 'marital_status', 'children', 'religion', 'smoking', 'drinking', 'languages', 'interests', 'pref_age_min', 'pref_age_max', 'pref_country', 'role', 'dna'] as $k) $out[$k] = $u[$k];
    foreach (['id', 'height_cm', 'pref_age_min', 'pref_age_max'] as $k) $out[$k] = $out[$k] === null ? null : (int)$out[$k];
    return $out + follow_counts($u['id']) + [
        'age' => age($u['dob']), 'photo' => img_url($u['photo']), 'photos' => $photos, 'verified' => (bool)$u['is_verified'], 'verification' => $ver['status'] ?? null,
        'premium' => $prem, 'premium_until' => iso($u['premium_until']), 'boost_until' => iso($u['boost_until']),
        'hide_age' => (bool)$u['hide_age'], 'show_distance' => (bool)$u['show_distance'], 'email_notify' => (bool)$u['email_notify'], 'incognito' => (bool)$u['incognito'] && $prem,
        'soul_first' => (bool)$u['soul_first'], 'vibe' => active_vibe($u), 'has_location' => $u['lat'] !== null, 'tz_offset' => $u['tz_offset'] === null ? null : (int)$u['tz_offset'],
        'auto_match' => (bool)$u['auto_match'], 'auto_km' => (int)$u['auto_km'], 'msg_privacy' => $u['msg_privacy'], 'public_profile' => (bool)$u['public_profile'], 'push_enabled' => (bool)$u['push_enabled'], 'google' => !empty($u['google_sub']),
        'cc' => country_code($u['country']), 'messages_left' => messages_left($u), 'free_message_limit' => (int)setting('free_message_limit', 4),
        'new_chats_left' => premium($u) ? -1 : ((int)setting('free_daily_new_chats', 20) > 0 ? max(0, (int)setting('free_daily_new_chats', 20) - new_chats_today($u['id'])) : -1),
        'profile_views' => (int)$u['profile_views'], 'completeness' => min(100, $score), 'kindness' => kindness($u['id']),
        'likes_left' => $prem ? -1 : max(0, (int)setting('free_daily_likes', 25) - likes_today($u['id'])),
        'supers_left' => max(0, (int)setting($prem ? 'premium_daily_supers' : 'free_daily_supers', $prem ? 5 : 1) - likes_today($u['id'], true)),
        'credits' => ['boosts' => (int)$u['credit_boosts'], 'supers' => (int)$u['credit_supers'], 'messages' => (int)$u['credit_messages']],
        'wallet' => wallet_json($u),
        'verify_paid' => (bool)$u['verify_paid'], 'verify_allowed' => verify_allowed($u),
    ];
}

/* ---------------- AUTH ---------------- */
/* The raw Authorization header. cPanel (Apache + PHP-FPM) often leaves it out of $_SERVER, so look in the request headers too. */
function raw_auth_header()
{
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if ($h === '' && function_exists('getallheaders')) { foreach ((array)getallheaders() as $k => $v) if (strtolower($k) === 'authorization') $h = (string)$v; }
    return $h;
}
function bearer()
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!$h && function_exists('apache_request_headers')) { foreach (apache_request_headers() as $k => $v) if (strtolower($k) === 'authorization') $h = $v; }
    if (preg_match('/Bearer\s+([a-f0-9]{64})/i', $h, $m)) return strtolower($m[1]);
    $x = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    return preg_match('/^[a-f0-9]{64}$/i', $x) ? strtolower($x) : null;
}
function auth_user($required = true)
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if ($t = bearer()) {
            $tok = row("SELECT * FROM api_tokens WHERE token_hash=?", [hash('sha256', $t)]);
            if ($tok) {
                $u = row("SELECT * FROM users WHERE id=?", [$tok['user_id']]);
                lift_suspension($u);
                if ($u && $u['status'] !== 'active') { if ($required) fail(suspended_text($u), 403, ['code' => 'banned', 'until' => $u['status'] === 'suspended' ? iso($u['suspended_until']) : null]); $u = null; }
                if ($u && (empty($tok['last_used']) || strtotime($tok['last_used']) < time() - 120)) {
                    q("UPDATE api_tokens SET last_used=NOW() WHERE id=?", [$tok['id']]);
                    q("UPDATE users SET last_active=NOW(), last_ip=? WHERE id=?", [ip(), $u['id']]);
                    $u['last_active'] = gmdate('Y-m-d H:i:s');
                }
            }
        }
    }
    if ($required && !$u) fail('Please log in again.', 401, ['code' => 'auth']);
    return $u;
}
function issue_token($uid)
{
    $t = bin2hex(random_bytes(32));
    q("INSERT INTO api_tokens (user_id, token_hash, device, last_used) VALUES (?,?,?,NOW())", [$uid, hash('sha256', $t), clean(inp('device', 'app'), 100)]);
    q("DELETE FROM api_tokens WHERE user_id=? AND id NOT IN (SELECT id FROM (SELECT id FROM api_tokens WHERE user_id=? ORDER BY id DESC LIMIT 10) x)", [$uid, $uid]);
    return $t;
}
function tz_in() { $t = inp('tz_offset', null); return ($t === null || $t === '') ? null : max(-720, min(840, (int)$t)); }

/* ---------------- LIKE / MATCH CORE ---------------- */
function do_like($me, $to, $type, $note = null)
{
    $t = row("SELECT * FROM users WHERE id=? AND status='active'", [$to]);
    if (!$t || $to === (int)$me['id'] || blocked($me['id'], $to)) fail('This member is no longer available.');
    $prem = premium($me);
    $useCredit = false;
    if ($type === 'super') {
        $lim = (int)setting($prem ? 'premium_daily_supers' : 'free_daily_supers', $prem ? 5 : 1);
        if (likes_today($me['id'], true) >= $lim) {
            if ((int)$me['credit_supers'] > 0) $useCredit = true;
            else fail($prem ? 'You have used all your Super Likes for today. Get more in Extras.' : 'You have used your free Super Like for today. Get a 5-pack in Extras, or Premium for 5 every day.', 429, ['code' => 'limit']);
        }
    }
    if ($type !== 'pass' && !$prem) {
        $lim = (int)setting('free_daily_likes', 25);
        if ($lim > 0 && likes_today($me['id']) >= $lim) fail("You've reached today's free like limit. Go Premium for unlimited likes.", 429, ['code' => 'limit']);
    }
    q("INSERT INTO likes (from_id, to_id, type, note) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE type=VALUES(type), note=VALUES(note), created_at=NOW()", [$me['id'], $to, $type, $note]);
    if ($useCredit) q("UPDATE users SET credit_supers=GREATEST(0, credit_supers-1) WHERE id=?", [$me['id']]);
    $isMatch = false;
    if ($type !== 'pass') {
        if (val("SELECT 1 FROM likes WHERE from_id=? AND to_id=? AND type<>'pass'", [$to, $me['id']])) {
            $ins = q("INSERT IGNORE INTO matches (user1, user2) VALUES (?,?)", [min($me['id'], $to), max($me['id'], $to)]);
            $isMatch = true;
            if ($ins->rowCount() > 0) {
                notify($to, 'match', $me['id']); notify($me['id'], 'match', $to);
                if ($t['email_notify'] && !online($t)) send_mail($t['email'], "You have a new match on " . site() . "!", '<p>Hi ' . htmlspecialchars($t['name']) . ',</p><p><b>' . htmlspecialchars($me['name']) . "</b> liked you back — it's a match! Open the app to say hello.</p>", $t['id']);
            }
        } else {
            notify($to, $note ? 'spark' : ($type === 'super' ? 'superlike' : 'like'), $me['id'], $note ? mb_substr($note, 0, 200) : '');
        }
    }
    return ['match' => $isMatch, 'user' => card($t, $me), 'likes_left' => $prem ? -1 : max(0, (int)setting('free_daily_likes', 25) - likes_today($me['id']))];
}
function delete_user($id)
{
    $id = (int)$id;
    foreach (rows("SELECT filename FROM photos WHERE user_id=?", [$id]) as $p) unlink_upload($p['filename']);
    foreach (rows("SELECT filename FROM verifications WHERE user_id=?", [$id]) as $p) unlink_upload($p['filename']);
    evidence_forget_user($id);
    q("UPDATE reports SET reporter_id=0 WHERE reporter_id=? AND reported_id<>?", [$id, $id]); // reports about other members stay
    foreach (['photos' => 'user_id=?', 'verifications' => 'user_id=?', 'likes' => 'from_id=? OR to_id=?', 'matches' => 'user1=? OR user2=?', 'call_dates' => 'from_id=? OR to_id=?', 'goodbyes' => 'by_id=? OR to_id=?', 'shield_log' => 'user_id=?', 'messages' => 'sender_id=? OR receiver_id=?',
                 'notifications' => 'user_id=? OR from_id=?', 'visits' => 'visitor_id=? OR visited_id=?', 'favorites' => 'user_id=? OR fav_id=?', 'follows' => 'follower_id=? OR followed_id=?', 'blocks' => 'blocker_id=? OR blocked_id=?',
                 'reports' => 'reported_id=?', 'api_tokens' => 'user_id=?', 'spark_answers' => 'user_id=?', 'safe_dates' => 'user_id=?', 'users' => 'id=?'] as $t => $w) {
        q("DELETE FROM `$t` WHERE $w", array_fill(0, substr_count($w, '?'), $id));
    }
}
/* ---------------- AUTO-MATCH NEARBY ----------------
 * Both members switched on "Auto-match nearby", fit each other's gender, age and country
 * preferences and are within both of their chosen radii -> they are matched automatically. */
function auto_match($me)
{
    if (!$me || empty($me['auto_match']) || $me['lat'] === null || $me['lng'] === null || !$me['dob']) return [];
    $id = (int)$me['id'];
    $lim = (int)setting('auto_match_daily_limit', 5);
    $today = function ($uid) { return (int)val("SELECT COUNT(*) FROM matches WHERE source='auto' AND (user1=? OR user2=?) AND created_at>=CURDATE()", [$uid, $uid]); };
    $left = $lim > 0 ? $lim - $today($id) : 20;
    if ($left <= 0) return [];
    $km = max(1, min(500, (int)$me['auto_km']));
    $box = sprintf('%.6F', $km / 111.0);
    $la = sprintf('%.6F', (float)$me['lat']);
    $d = dist_sql($me['lat'], $me['lng']);
    $myAge = (int)age($me['dob']);
    $sql = "SELECT u.*, $d AS dist FROM users u WHERE u.auto_match=1 AND u.lat IS NOT NULL AND u.lng IS NOT NULL AND u.dob IS NOT NULL" . excl_sql($id) . gender_sql($me)
        . " AND u.lat BETWEEN $la-$box AND $la+$box"
        . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN " . (int)$me['pref_age_min'] . " AND " . (int)$me['pref_age_max']
        . " AND $myAge BETWEEN u.pref_age_min AND u.pref_age_max"
        . ($me['pref_country'] ? " AND u.country=" . db()->quote($me['pref_country']) : '')
        . " AND (u.pref_country IS NULL OR u.pref_country='' OR u.pref_country=" . db()->quote((string)$me['country']) . ")"
        . " AND u.id NOT IN (SELECT to_id FROM likes WHERE from_id=$id AND type='pass') AND u.id NOT IN (SELECT from_id FROM likes WHERE to_id=$id AND type='pass')"
        . " AND u.id NOT IN (SELECT IF(user1=$id, user2, user1) FROM matches WHERE user1=$id OR user2=$id)"
        . " HAVING dist <= LEAST($km, u.auto_km) ORDER BY dist ASC LIMIT 20";
    $made = [];
    foreach (rows($sql) as $u) {
        if (count($made) >= $left) break;
        if ($lim > 0 && $today($u['id']) >= $lim) continue;
        $ins = q("INSERT IGNORE INTO matches (user1, user2, source) VALUES (?,?,'auto')", [min($id, $u['id']), max($id, $u['id'])]);
        if ($ins->rowCount() < 1) continue;
        $note = '📍 Auto-matched nearby';
        q("INSERT IGNORE INTO likes (from_id, to_id, type, note) VALUES (?,?,'like',?)", [$id, $u['id'], $note]);
        q("INSERT IGNORE INTO likes (from_id, to_id, type, note) VALUES (?,?,'like',?)", [$u['id'], $id, $note]);
        $km1 = max(1, (int)round($u['dist']));
        notify($id, 'automatch', $u['id'], $km1 . ' km');
        notify($u['id'], 'automatch', $id, $km1 . ' km');
        $made[] = card($u, $me);
    }
    return $made;
}

/* ---------------- GOOGLE PLAY BILLING ---------------- */
function http_req($method, $url, $headers = [], $body = null)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) throw new Exception('HTTP request failed: ' . $err);
    return [$code, json_decode((string)$res, true)];
}
function b64url($d) { return rtrim(strtr(base64_encode($d), '+/', '-_'), '='); }
function gp_configured() { return GOOGLE_SERVICE_ACCOUNT_FILE !== '' && is_file(sa_path(GOOGLE_SERVICE_ACCOUNT_FILE)); }
function gp_access_token()
{
    $tok = val("SELECT v FROM settings WHERE k='gp_token'");
    $exp = (int)val("SELECT v FROM settings WHERE k='gp_token_exp'");
    if ($tok && $exp > time() + 120) return $tok;
    $sa = json_decode((string)file_get_contents(sa_path(GOOGLE_SERVICE_ACCOUNT_FILE)), true);
    if (!is_array($sa) || empty($sa['private_key']) || empty($sa['client_email'])) throw new Exception('Invalid Google service account JSON file');
    $now = time();
    $jwt = b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . b64url(json_encode([
        'iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/androidpublisher',
        'aud' => GP_OAUTH_URL, 'iat' => $now, 'exp' => $now + 3600]));
    if (!openssl_sign($jwt, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) throw new Exception('Could not sign Google JWT');
    $jwt .= '.' . b64url($sig);
    list($code, $r) = http_req('POST', GP_OAUTH_URL, ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]));
    if ($code !== 200 || empty($r['access_token'])) throw new Exception('Google OAuth failed: ' . json_encode($r));
    q("REPLACE INTO settings (k, v) VALUES ('gp_token', ?), ('gp_token_exp', ?)", [$r['access_token'], (string)($now + (int)($r['expires_in'] ?? 3600))]);
    return $r['access_token'];
}
/* Verify a subscription purchase with Google and grant Premium. Returns [status, message]. */
function gp_sync($userId, $productId, $token, $orderId = '')
{
    $plan = row("SELECT * FROM plans WHERE google_product_id=?", [$productId]);
    if (!$plan) return ['invalid', 'Unknown product.'];
    $th = hash('sha256', $token);
    $gp = row("SELECT * FROM google_purchases WHERE token_hash=?", [$th]);
    if ($gp && (int)$gp['user_id'] !== (int)$userId) return ['invalid', 'This Google Play purchase is linked to another ZAVENTRA account.'];
    if (!gp_configured()) {
        if (!$gp) {
            q("INSERT INTO google_purchases (user_id, token_hash, purchase_token, product_id, order_id, state, updated_at) VALUES (?,?,?,?,?,'unverified',NOW())",
                [$userId, $th, $token, $productId, $orderId ?: null]);
            q("INSERT INTO payments (user_id, plan_id, amount, currency, method, reference) VALUES (?,?,?,?,'Google Play',?)",
                [$userId, $plan['id'], $plan['price'], $plan['currency'], $orderId ?: substr($token, 0, 40)]);
            foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'admin_payment', $userId, 'Google Play: ' . $plan['name']);
        }
        return ['pending', 'Thank you! Google Play received your payment. Premium will be switched on as soon as we confirm it.'];
    }
    $url = GP_API_BASE . '/applications/' . rawurlencode(GOOGLE_PLAY_PACKAGE) . '/purchases/subscriptionsv2/tokens/' . rawurlencode($token);
    list($code, $r) = http_req('GET', $url, ['Authorization: Bearer ' . gp_access_token()]);
    if ($code !== 200 || !is_array($r)) { error_log('ZAVENTRA GP verify ' . $code . ' ' . json_encode($r)); return ['invalid', 'Google Play could not confirm this purchase. Please try again.']; }
    $state = (string)($r['subscriptionState'] ?? '');
    $expiry = 0; $has = false;
    foreach (($r['lineItems'] ?? []) as $li) {
        if (($li['productId'] ?? '') === $productId) $has = true;
        $e = strtotime((string)($li['expiryTime'] ?? '')) ?: 0;
        if ($e > $expiry) $expiry = $e;
    }
    $order = (string)($r['latestOrderId'] ?? $orderId);
    $active = $has && $expiry > time() && in_array($state, ['SUBSCRIPTION_STATE_ACTIVE', 'SUBSCRIPTION_STATE_IN_GRACE_PERIOD'], true);
    $expSql = $expiry ? gmdate('Y-m-d H:i:s', $expiry) : null;
    if ($gp) q("UPDATE google_purchases SET state=?, expiry=?, order_id=?, updated_at=NOW() WHERE id=?", [$state, $expSql, $order ?: null, $gp['id']]);
    else q("INSERT INTO google_purchases (user_id, token_hash, purchase_token, product_id, order_id, state, expiry, updated_at) VALUES (?,?,?,?,?,?,?,NOW())",
        [$userId, $th, $token, $productId, $order ?: null, $state, $expSql]);
    if (!$active) {
        if ($gp && $gp['expiry']) q("UPDATE users SET premium_until=NOW() WHERE id=? AND premium_until=?", [$userId, $gp['expiry']]);
        return ['invalid', 'This Google Play subscription is not active.'];
    }
    q("UPDATE users SET premium_until=GREATEST(COALESCE(premium_until, NOW()), ?) WHERE id=?", [$expSql, $userId]);
    $ref = $order ?: substr($token, 0, 40);
    if (!val("SELECT 1 FROM payments WHERE reference=? AND method='Google Play' AND status='approved'", [$ref])) {
        q("UPDATE payments SET status='approved', reviewed_at=NOW() WHERE reference=? AND method='Google Play' AND status='pending'", [$ref]);
        if (!val("SELECT 1 FROM payments WHERE reference=? AND method='Google Play'", [$ref])) {
            q("INSERT INTO payments (user_id, plan_id, amount, currency, method, reference, status, reviewed_at) VALUES (?,?,?,?,'Google Play',?,'approved',NOW())",
                [$userId, $plan['id'], $plan['price'], $plan['currency'], $ref]);
            notify($userId, 'premium', null, 'Google Play — ' . $plan['name']);
        }
    }
    if (($r['acknowledgementState'] ?? '') === 'ACKNOWLEDGEMENT_STATE_PENDING') {
        try {
            http_req('POST', GP_API_BASE . '/applications/' . rawurlencode(GOOGLE_PLAY_PACKAGE) . '/purchases/subscriptions/' . rawurlencode($productId) . '/tokens/' . rawurlencode($token) . ':acknowledge',
                ['Authorization: Bearer ' . gp_access_token(), 'Content-Type: application/json'], '{}');
        } catch (Throwable $e) { error_log('ZAVENTRA GP ack: ' . $e->getMessage()); }
    }
    return ['active', 'Welcome to Premium! 👑 Active until ' . gmdate('j M Y', $expiry) . '.'];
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

function msg_json($m, $meId)
{
    $sealed = msg_sealed($m, $meId);
    $mine = (int)$m['sender_id'] === (int)$meId;
    if (!empty($m['deleted'])) return ['id' => (int)$m['id'], 'mine' => $mine, 'body' => null, 'kind' => 'deleted', 'ts' => iso($m['created_at']), 'read' => (bool)$m['is_read'], 'flag' => null, 'sealed' => false];
    $j = ['id' => (int)$m['id'], 'mine' => $mine, 'body' => $sealed ? null : $m['body'], 'ts' => iso($m['created_at']), 'flag' => $m['flag'],
        'reactions' => ['mine' => $mine ? ($m['react_s'] ?? null) : ($m['react_r'] ?? null), 'theirs' => $mine ? ($m['react_r'] ?? null) : ($m['react_s'] ?? null)],
        'read' => (bool)$m['is_read'], 'kind' => $m['kind'] ?? null, 'ref' => isset($m['ref_id']) ? (int)$m['ref_id'] : null, 'unlock_at' => !empty($m['unlock_at']) ? iso($m['unlock_at']) : null, 'sealed' => $sealed];
    if (($m['kind'] ?? '') === 'duel' && ($d = row("SELECT * FROM duels WHERE id=?", [(int)$m['ref_id']]))) $j['duel'] = duel_json($d, $meId);
    if (($m['kind'] ?? '') === 'date' && ($d = row("SELECT * FROM call_dates WHERE id=?", [(int)$m['ref_id']]))) $j['date'] = date_json($d, $meId);
    if (!empty($m['reply_to']) && ($q = row("SELECT id, sender_id, body, kind, deleted, unlock_at FROM messages WHERE id=?", [(int)$m['reply_to']]))) {
        $j['reply'] = ['id' => (int)$q['id'], 'mine' => (int)$q['sender_id'] === (int)$meId, 'deleted' => (bool)$q['deleted'],
            'body' => $q['deleted'] || msg_sealed($q, $meId) ? null : mb_substr((string)$q['body'], 0, 120)];
    }
    return $j;
}

/* =====================================================================
 *  ROUTES
 * ===================================================================== */
$route = trim(preg_replace('#[^a-z0-9/_-]#', '', strtolower((string)($_GET['r'] ?? ($_SERVER['PATH_INFO'] ?? '')))), '/');
if (!in_array($route, ['', 'ping', 'config'], true)) { try { capsule_tick(); date_tick(); } catch (Throwable $e) {} }

switch ($route) {

case '':
case 'ping':
    ok(['service' => site() . ' API', 'version' => API_VERSION, 'time' => gmdate('c')]);

case 'safety':
    // settings + fingerprints of admin-added examples, used by the app during video calls
    $s = safety_settings();
    ok(['safety' => $s, 'hashes' => array_map(function ($r) { return $r['hash']; }, rows("SELECT hash FROM safety_hashes ORDER BY id DESC LIMIT 3000"))]);

case 'config':
    list($d, $qn) = spark_today();
    ok(['site_name' => site(), 'tagline' => setting('tagline'), 'site_url' => SITE_URL, 'contact_email' => setting('contact_email'),
        'allow_registration' => setting('allow_registration', '1') === '1', 'options' => opts(), 'countries' => countries(), 'vibes' => vibes(),
        'dna_questions' => dna_questions(), 'spark' => ['date' => $d, 'question' => $qn],
        'free_daily_likes' => (int)setting('free_daily_likes', 25), 'free_message_limit' => (int)setting('free_message_limit', 4), 'moderation' => MODERATION_PROVIDER !== 'none' ? 'ai' : 'human',
        'google_client_id' => GOOGLE_WEB_CLIENT_ID !== '' ? GOOGLE_WEB_CLIENT_ID : null, 'realtime' => rt_on(), 'live_mode' => lk_on() ? 'sfu' : 'p2p',
        'firebase' => (FIREBASE_PROJECT_ID !== '' && FIREBASE_API_KEY !== '' && FIREBASE_APP_ID !== '' && FIREBASE_SENDER_ID !== '')
            ? ['project_id' => FIREBASE_PROJECT_ID, 'api_key' => FIREBASE_API_KEY, 'app_id' => FIREBASE_APP_ID, 'sender_id' => FIREBASE_SENDER_ID] : null]);

/* ---- auth ---- */
case 'auth/register':
    if (setting('allow_registration', '1') !== '1') fail('New registrations are temporarily closed.');
    $name = clean(inp('name'), 60); $email = strtolower(trim((string)inp('email'))); $pass = (string)inp('password', '');
    $gender = pick('gender', inp('gender')); $lf = pick('looking_for', inp('looking_for')); $dob = (string)inp('dob', '');
    $country = (string)inp('country', ''); $city = clean(inp('city'), 80);
    if (mb_strlen($name) < 2) fail('Please enter your first name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email address.');
    if (strlen($pass) < 8) fail('Your password must be at least 8 characters.');
    if (!$gender || !$lf) fail('Please choose your gender and who you would like to meet.');
    $dt = DateTime::createFromFormat('Y-m-d', $dob); $ag = ($dt && $dt->format('Y-m-d') === $dob) ? age($dob) : null;
    if ($ag === null || $ag < 18 || $ag > 100) fail('You must be at least 18 years old to join.');
    if (!in_array($country, countries(), true)) fail('Please select your country.');
    if (!inp_bool('agree')) fail('Please confirm you are 18+ and accept the Terms.');
    if ($sh = shield_profile(['id' => 0], ['name' => $name, 'city' => $city])) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    if (val("SELECT id FROM users WHERE email=?", [$email])) fail('An account with this email already exists. Try logging in.');
    $role = ((int)val("SELECT COUNT(*) FROM users")) === 0 ? 'admin' : 'user';
    q("INSERT INTO users (email, password, name, gender, looking_for, dob, country, city, role, pref_age_min, pref_age_max, last_active, last_ip, tz_offset) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)",
        [$email, password_hash($pass, PASSWORD_DEFAULT), $name, $gender, $lf, $dob, $country, $city, $role, max(18, $ag - 8), min(99, $ag + 10), ip(), tz_in()]);
    $id = (int)db()->lastInsertId();
    ok(['token' => issue_token($id), 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$id]))]);

case 'auth/login':
    $email = strtolower(trim((string)inp('email'))); $pass = (string)inp('password', '');
    $la = row("SELECT * FROM login_attempts WHERE ip=?", [ip()]);
    if ($la && $la['attempts'] >= 8 && strtotime($la['last_at']) > time() - 900) fail('Too many failed attempts. Please wait 15 minutes.', 429);
    $u = row("SELECT * FROM users WHERE email=?", [$email]);
    if (!$u || !password_verify($pass, $u['password'])) {
        q("INSERT INTO login_attempts (ip, attempts, last_at) VALUES (?, 1, NOW()) ON DUPLICATE KEY UPDATE attempts=IF(last_at < NOW() - INTERVAL 15 MINUTE, 1, attempts+1), last_at=NOW()", [ip()]);
        fail('Incorrect email or password.', 401, ['code' => 'credentials']);
    }
    lift_suspension($u);
    if (in_array($u['status'], ['banned', 'suspended'], true)) fail(suspended_text($u), 403, ['code' => 'banned']);
    q("DELETE FROM login_attempts WHERE ip=?", [ip()]);
    if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) q("UPDATE users SET password=? WHERE id=?", [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    if (($tz = tz_in()) !== null) q("UPDATE users SET tz_offset=? WHERE id=?", [$tz, $u['id']]);
    q("UPDATE users SET last_active=NOW(), last_ip=? WHERE id=?", [ip(), $u['id']]);
    ok(['token' => issue_token($u['id']), 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'auth/logout':
    if ($t = bearer()) q("DELETE FROM api_tokens WHERE token_hash=?", [hash('sha256', $t)]);
    if (($pt = (string)inp('push_token', '')) !== '') q("DELETE FROM push_tokens WHERE token=?", [$pt]);
    ok();

case 'auth/forgot':
    $email = strtolower(trim((string)inp('email')));
    $u = row("SELECT * FROM users WHERE email=? AND status='active'", [$email]);
    if ($u) {
        $tok = bin2hex(random_bytes(32));
        q("UPDATE users SET reset_token=?, reset_expires=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id=?", [hash('sha256', $tok), $u['id']]);
        send_mail($u['email'], 'Reset your ' . site() . ' password', '<p>Hi ' . htmlspecialchars($u['name']) . ',</p><p>Tap the link below to choose a new password (valid for 1 hour):</p><p><a href="' . htmlspecialchars(rtrim(SITE_URL, '/') . '/index.php?page=reset&token=' . $tok) . '">Reset my password</a></p><p>If you did not ask for this, ignore this email.</p>');
    }
    ok(['message' => 'If that email is registered, a reset link is on its way.']);

/* ---- me ---- */
case 'me':
    $u = auth_user();
    if (($tz = tz_in()) !== null && (string)$tz !== (string)$u['tz_offset']) { q("UPDATE users SET tz_offset=? WHERE id=?", [$tz, $u['id']]); $u['tz_offset'] = $tz; }
    ok(['user' => me_json($u)]);

case 'me/update':
    $u = auth_user(); $f = [];
    if (($v = inp('name')) !== null) { $v = clean($v, 60); if (mb_strlen($v) < 2) fail('Name must be at least 2 characters.'); $f['name'] = $v; }
    foreach (['headline' => 120, 'bio' => 2000, 'city' => 80, 'occupation' => 100] as $k => $m) if (($v = inp($k)) !== null) $f[$k] = clean($v, $m);
    foreach (['gender', 'looking_for', 'education', 'body_type', 'relationship_goal', 'marital_status', 'children', 'religion', 'smoking', 'drinking'] as $k) {
        if (($v = inp($k)) !== null) { $p = pick($k, $v); if (in_array($k, ['gender', 'looking_for'], true) && !$p) continue; $f[$k] = $p; }
    }
    if (($v = inp('dob')) !== null) { $dt = DateTime::createFromFormat('Y-m-d', (string)$v); $ag = ($dt && $dt->format('Y-m-d') === $v) ? age($v) : null; if ($ag === null || $ag < 18) fail('You must be 18 or older.'); $f['dob'] = $v; }
    if (($v = inp('country')) !== null) { if (!in_array($v, countries(), true)) fail('Please choose a valid country.'); $f['country'] = $v; }
    if (($v = inp('pref_country')) !== null) $f['pref_country'] = in_array($v, countries(), true) ? $v : null;
    if (($v = inp('height_cm')) !== null) { $h = (int)$v; $f['height_cm'] = ($h >= 120 && $h <= 230) ? $h : null; }
    if (($v = inp('languages')) !== null) $f['languages'] = tags($v, 8);
    if (($v = inp('interests')) !== null) $f['interests'] = tags($v, 15);
    if (inp('pref_age_min') !== null || inp('pref_age_max') !== null) {
        $mn = max(18, min(99, inp_int('pref_age_min', $u['pref_age_min']))); $mx = max(18, min(99, inp_int('pref_age_max', $u['pref_age_max'])));
        if ($mn > $mx) { $t = $mn; $mn = $mx; $mx = $t; }
        $f['pref_age_min'] = $mn; $f['pref_age_max'] = $mx;
    }
    if ($sh = shield_profile($u, $f)) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    if ($f) {
        $sets = []; $vals = [];
        foreach ($f as $k => $v) { $sets[] = "`$k`=?"; $vals[] = ($v === '' ? null : $v); }
        $vals[] = $u['id'];
        q("UPDATE users SET " . implode(', ', $sets) . " WHERE id=?", $vals);
    }
    ok(['user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'me/location':
    $u = auth_user(); $lat = (float)inp('lat', 0); $lng = (float)inp('lng', 0);
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0 && $lng == 0)) fail('Invalid location.');
    q("UPDATE users SET lat=?, lng=? WHERE id=?", [round($lat, 4), round($lng, 4), $u['id']]);
    $u = row("SELECT * FROM users WHERE id=?", [$u['id']]);
    ok(['auto_matches' => auto_match($u), 'user' => me_json($u)]);

case 'me/automatch':
    $u = auth_user();
    q("UPDATE users SET auto_match=?, auto_km=? WHERE id=?", [inp_bool('enabled') ? 1 : 0, max(1, min(500, inp_int('km', (int)$u['auto_km']))), $u['id']]);
    $u = row("SELECT * FROM users WHERE id=?", [$u['id']]);
    ok(['auto_matches' => auto_match($u), 'user' => me_json($u)]);

case 'me/privacy':
    $u = auth_user(); $prem = premium($u);
    $inc = inp_bool('incognito') && $prem ? 1 : 0;
    $mp = inp('msg_privacy', $u['msg_privacy']) === 'matches' ? 'matches' : 'everyone';
    $pub = inp('public_profile', null) === null ? (int)$u['public_profile'] : (inp_bool('public_profile') ? 1 : 0);
    q("UPDATE users SET hide_age=?, show_distance=?, email_notify=?, incognito=?, soul_first=?, msg_privacy=?, public_profile=? WHERE id=?",
        [inp_bool('hide_age') ? 1 : 0, inp_bool('show_distance') ? 1 : 0, inp_bool('email_notify') ? 1 : 0, $inc, inp_bool('soul_first') ? 1 : 0, $mp, $pub, $u['id']]);
    ok(['user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']])), 'message' => (inp_bool('incognito') && !$prem) ? 'Incognito mode is a Premium feature.' : 'Saved']);

case 'me/vibe':
    $u = auth_user(); $v = (string)inp('vibe', '');
    if ($v === '' || $v === 'none') q("UPDATE users SET vibe=NULL, vibe_until=NULL WHERE id=?", [$u['id']]);
    elseif (isset(vibes()[$v])) q("UPDATE users SET vibe=?, vibe_until=DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id=?", [$v, $u['id']]);
    else fail('Unknown vibe.');
    ok(['user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'me/dna':
    $u = auth_user(); $a = preg_replace('/[^0-4]/', '', (string)inp('answers', ''));
    $n = count(dna_questions());
    $a = str_pad(substr($a, 0, $n), $n, '0');
    q("UPDATE users SET dna=? WHERE id=?", [$a, $u['id']]);
    ok(['user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'me/photos':
    $u = auth_user();
    if ((int)val("SELECT COUNT(*) FROM photos WHERE user_id=?", [$u['id']]) >= MAX_PHOTOS) fail('You can have up to ' . MAX_PHOTOS . ' photos.');
    if (empty($_FILES['photo']['tmp_name']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) fail('Please choose a photo (JPG, PNG or WEBP, max ' . MAX_UPLOAD_MB . ' MB).');
    $fn = save_image($_FILES['photo']['tmp_name'], 'p' . $u['id']);
    if (!$fn) fail('That file could not be used. Please choose a JPG, PNG or WEBP photo.');
    $m = apply_device_checks(moderate_image(UPLOAD_DIR . $fn), device_face(), device_nsfw());
    if (known_bad_image(UPLOAD_DIR . $fn)) $m = ['status' => 'rejected', 'score' => 1.0, 'note' => 'Matches a known nudity example', 'code' => 'nsfw'];
    if ((int)$u['mod_strikes'] >= 3 && $m['status'] === 'approved') { $m['status'] = 'pending'; $m['note'] = 'Account under review — a moderator will check this photo'; }
    if (($m['code'] ?? '') === 'no_face') { unlink_upload($fn); fail('Please choose a clear photo of yourself. Profile photos must show your face.', 422, ['code' => 'no_face']); }
    if ($m['status'] === 'rejected') {
        unlink_upload($fn);
        q("UPDATE users SET mod_strikes=mod_strikes+1 WHERE id=?", [$u['id']]);
        if ((int)$u['mod_strikes'] + 1 >= 3) foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'system', $u['id'], 'Member #' . $u['id'] . ' had 3+ photos rejected for adult content');
        fail('This photo was not accepted. Photos with nudity, sexual or graphic content are not allowed on ' . site() . '.', 422, ['code' => 'nsfw']);
    }
    q("INSERT INTO photos (user_id, filename, status, mod_score, mod_note) VALUES (?,?,?,?,?)", [$u['id'], $fn, $m['status'], $m['score'], $m['note']]);
    if ($m['status'] === 'approved') refresh_primary($u['id']);
    ok(['status' => $m['status'], 'message' => $m['status'] === 'approved' ? 'Photo added!' : 'Thanks! Your photo is being reviewed and will appear once approved.',
        'user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'me/photos/primary':
    $u = auth_user();
    $p = row("SELECT * FROM photos WHERE id=? AND user_id=?", [inp_int('id'), $u['id']]);
    if (!$p) fail('Photo not found.');
    if ($p['status'] !== 'approved') fail('Only approved photos can be your main photo.');
    q("UPDATE users SET photo=? WHERE id=?", [$p['filename'], $u['id']]);
    ok(['user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'me/photos/delete':
    $u = auth_user();
    $p = row("SELECT * FROM photos WHERE id=? AND user_id=?", [inp_int('id'), $u['id']]);
    if ($p) { unlink_upload($p['filename']); q("DELETE FROM photos WHERE id=?", [$p['id']]); refresh_primary($u['id']); }
    ok(['user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'me/verify':
    $u = auth_user();
    if ($u['is_verified']) ok(['message' => 'You are already verified.']);
    if (!verify_allowed($u)) fail('Get the Verified badge (' . verify_price_text() . ', one-time — free with Premium) in Extras, then send your selfie.', 402, ['code' => 'verify_payment']);
    if (empty($_FILES['selfie']['tmp_name']) || $_FILES['selfie']['error'] !== UPLOAD_ERR_OK) fail('Please take a selfie.');
    $fn = save_image($_FILES['selfie']['tmp_name'], 'v' . $u['id']);
    if (!$fn) fail('That image could not be used.');
    foreach (rows("SELECT * FROM verifications WHERE user_id=? AND status='pending'", [$u['id']]) as $o) { unlink_upload($o['filename']); q("DELETE FROM verifications WHERE id=?", [$o['id']]); }
    q("INSERT INTO verifications (user_id, filename) VALUES (?,?)", [$u['id'], $fn]);
    ok(['message' => 'Selfie sent! Our team will verify you shortly.', 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']]))]);

case 'me/password':
    $u = auth_user();
    if (!password_verify((string)inp('current', ''), $u['password'])) fail('Your current password is incorrect.');
    $n = (string)inp('new', '');
    if (strlen($n) < 8) fail('New password must be at least 8 characters.');
    q("UPDATE users SET password=? WHERE id=?", [password_hash($n, PASSWORD_DEFAULT), $u['id']]);
    q("DELETE FROM api_tokens WHERE user_id=? AND token_hash<>?", [$u['id'], hash('sha256', bearer())]);
    ok(['message' => 'Password changed.']);

case 'me/delete':
    $u = auth_user();
    if (!password_verify((string)inp('password', ''), $u['password'])) fail('Password is incorrect.');
    if ($u['role'] === 'admin' && (int)val("SELECT COUNT(*) FROM users WHERE role='admin'") <= 1) fail('You are the only administrator. Make another member admin first (on the website).');
    delete_user($u['id']);
    ok(['message' => 'Your account has been deleted.']);

case 'sync':
    // ?rev=N -> {rev, kinds:[...changed since N], counts (when something changed), incoming_call}
    $u = auth_user(); $uid = (int)$u['id']; $since = max(0, inp_int('rev'));
    if (mt_rand(1, 200) === 1) q("DELETE FROM sync_events WHERE created_at < NOW() - INTERVAL 1 HOUR");
    $ev = rows("SELECT id, kind FROM sync_events WHERE user_id=? AND id>? ORDER BY id ASC LIMIT 200", [$uid, $since]);
    $rev = $ev ? (int)end($ev)['id'] : $since;
    $kinds = array_values(array_unique(array_map(function ($e) { return $e['kind']; }, $ev)));
    if ($since === 0 || !$ev) $gmax = (int)val("SELECT COALESCE(MAX(id),0) FROM sync_events");
    if ($since === 0 && $gmax === 0) { q("INSERT INTO sync_events (user_id, kind) VALUES (?, 'hello')", [$uid]); $gmax = (int)db()->lastInsertId(); }
    if ($since === 0) { $rev = $gmax; $kinds = ['all']; } // first check after opening the app: load everything once
    elseif (!$ev && $gmax > 0 && $since > $gmax) { $rev = $gmax; $kinds = ['all']; } // server data was reset
    $out = ['rev' => $rev, 'kinds' => $kinds];
    if ($kinds) {
        call_expire();
        $ic = row("SELECT c.id, c.type, c.caller_id, u.name FROM calls c JOIN users u ON u.id=c.caller_id WHERE c.callee_id=? AND c.status='ringing' AND c.created_at > NOW() - INTERVAL 45 SECOND ORDER BY c.id DESC LIMIT 1", [$uid]);
        $out += ['incoming_call' => $ic ? ['id' => (int)$ic['id'], 'type' => $ic['type'], 'from' => (int)$ic['caller_id'], 'name' => $ic['name']] : null,
            'counts' => ['messages' => (int)val("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0", [$uid]),
                'notifications' => (int)val("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0", [$uid]),
                'likes' => (int)val("SELECT COUNT(*) FROM likes l JOIN users u ON u.id=l.from_id WHERE l.to_id=? AND l.type<>'pass' AND u.status='active' AND l.from_id NOT IN (SELECT to_id FROM likes WHERE from_id=?)", [$uid, $uid])]];
    }
    ok($out);

case 'counts':
    $u = auth_user();
    call_expire();
    $ic = row("SELECT c.id, c.type, c.caller_id, u.name FROM calls c JOIN users u ON u.id=c.caller_id WHERE c.callee_id=? AND c.status='ringing' AND c.created_at > NOW() - INTERVAL 45 SECOND ORDER BY c.id DESC LIMIT 1", [$u['id']]);
    ok(['incoming_call' => $ic ? ['id' => (int)$ic['id'], 'type' => $ic['type'], 'from' => (int)$ic['caller_id'], 'name' => $ic['name']] : null,
        'messages' => (int)val("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0", [$u['id']]),
        'notifications' => (int)val("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0", [$u['id']]),
        'likes' => (int)val("SELECT COUNT(*) FROM likes l JOIN users u ON u.id=l.from_id WHERE l.to_id=? AND l.type<>'pass' AND u.status='active' AND l.from_id NOT IN (SELECT to_id FROM likes WHERE from_id=?)", [$u['id'], $u['id']])]);

/* ---- discover & search ---- */
case 'discover':
    $me = auth_user(false);
    $vibe = (string)inp('vibe', '');
    $glat = inp('lat', null); $glng = inp('lng', null);
    if (!$me) {
        // Guests can browse public profiles before signing up.
        $viewer = ['id' => 0, 'lat' => $glat !== null ? (float)$glat : null, 'lng' => $glng !== null ? (float)$glng : null, 'dna' => null, 'tz_offset' => null];
        $w = "u.status='active' AND u.dob IS NOT NULL AND u.public_profile=1 AND (u.incognito=0 OR u.premium_until IS NULL OR u.premium_until<NOW())";
        $g = pick('looking_for', inp('gender', 'everyone')) ?: 'everyone';
        if ($g !== 'everyone') $w .= " AND u.gender=" . db()->quote($g);
        if (isset(vibes()[$vibe])) $w .= " AND u.vibe=" . db()->quote($vibe) . " AND u.vibe_until>NOW()";
        $order = "(u.boost_until > NOW() OR u.spotlight_until > NOW()) DESC, (u.photo IS NOT NULL) DESC";
        if ($viewer['lat'] !== null) {
            $d = dist_sql($viewer['lat'], $viewer['lng']);
            if (inp('mode') === 'nearby') $w .= " AND u.lat IS NOT NULL AND $d <= " . max(1, min(500, inp_int('radius', 50)));
            $order .= ", (u.last_active < NOW() - INTERVAL 30 DAY), (u.lat IS NULL), $d ASC";
        }
        $order .= ", u.last_active DESC";
        $off = max(0, inp_int('offset', 0)); $wrapped = false;
        $list = rows("SELECT u.* FROM users u WHERE $w ORDER BY $order LIMIT 40 OFFSET $off");
        if (!$list && $off > 0) { $wrapped = true; $list = rows("SELECT u.* FROM users u WHERE $w ORDER BY $order LIMIT 40"); } // loop back to the start
        ok(['guest' => true, 'loop' => $wrapped, 'users' => array_map(function ($u) use ($viewer) { return card($u, $viewer); }, $list), 'likes_left' => -1, 'auto_matches' => []]);
    }
    $id = (int)$me['id'];
    $nearby = inp('mode') === 'nearby';
    if ($nearby && $me['lat'] === null) fail('Turn on your location to see people near you.', 400, ['code' => 'location']);
    $d = $me['lat'] !== null ? dist_sql($me['lat'], $me['lng']) : null;
    $sql = "SELECT u.* FROM users u WHERE u.dob IS NOT NULL" . excl_sql($id) . gender_sql($me) . incog_sql($id)
        . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN " . (int)$me['pref_age_min'] . " AND " . (int)$me['pref_age_max']
        . " AND u.id NOT IN (SELECT to_id FROM likes WHERE from_id=$id)"
        . ($me['pref_country'] && !$nearby ? " AND u.country=" . db()->quote($me['pref_country']) : '')
        . (isset(vibes()[$vibe]) ? " AND u.vibe=" . db()->quote($vibe) . " AND u.vibe_until>NOW()" : '')
        . ($nearby ? " AND u.lat IS NOT NULL AND $d <= " . max(1, min(500, inp_int('radius', max(25, (int)$me['auto_km'])))) : '')
        . " ORDER BY (u.boost_until > NOW() OR u.spotlight_until > NOW()) DESC, (u.id IN (SELECT from_id FROM likes WHERE to_id=$id AND type='super')) DESC, (u.photo IS NOT NULL) DESC"
        . ($d ? ", (u.last_active < NOW() - INTERVAL 30 DAY), (u.lat IS NULL), $d ASC" : '')
        . ", u.last_active DESC LIMIT 40";
    $round = max(0, inp_int('round'));
    $list = $round === 0 ? rows($sql) : [];
    $loop = false; $nextRound = $round; $nextOffset = 0;
    if (!$list) {
        // Seen everyone: start again from the beginning, round after round, in a new shuffled order.
        // Same filters, but people already liked or passed come back (matches stay in Chats).
        $loop = true;
        $round = max(1, $round); $off = max(0, inp_int('offset'));
        $base = "SELECT u.* FROM users u WHERE u.dob IS NOT NULL" . excl_sql($id) . gender_sql($me) . incog_sql($id)
            . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN " . (int)$me['pref_age_min'] . " AND " . (int)$me['pref_age_max']
            . " AND u.id NOT IN (SELECT IF(user1=$id, user2, user1) FROM matches WHERE user1=$id OR user2=$id)"
            . ($me['pref_country'] && !$nearby ? " AND u.country=" . db()->quote($me['pref_country']) : '')
            . (isset(vibes()[$vibe]) ? " AND u.vibe=" . db()->quote($vibe) . " AND u.vibe_until>NOW()" : '')
            . ($nearby ? " AND u.lat IS NOT NULL AND $d <= " . max(1, min(500, inp_int('radius', max(25, (int)$me['auto_km'])))) : '');
        $page = function ($r, $o) use ($base, $id) { return rows($base . " ORDER BY MD5(CONCAT(u.id, '-', $id, '-', " . (int)$r . ")) LIMIT 41 OFFSET " . (int)$o); };
        $list = $page($round, $off);
        if (!$list && $off > 0) { $round++; $off = 0; $list = $page($round, 0); } // end of a round: next round
        $more = count($list) > 40; $list = array_slice($list, 0, 40);
        if ($more) { $nextRound = $round; $nextOffset = $off + 40; } else { $nextRound = $round + 1; $nextOffset = 0; }
    }
    $cards = array_map(function ($u) use ($me) { return card($u, $me); }, $list);
    if (inp('sort') === 'dna') usort($cards, function ($a, $b) { return ($b['match'] ?? 0) <=> ($a['match'] ?? 0); });
    ok(['users' => $cards, 'loop' => $loop, 'round' => $loop ? $round : 0, 'next_round' => $loop ? $nextRound : 0, 'next_offset' => $nextOffset,
        'auto_matches' => auto_match($me), 'likes_left' => premium($me) ? -1 : max(0, (int)setting('free_daily_likes', 25) - likes_today($id))]);

case 'people':
    // Everyone available, as a grid: For you (Smart Match), Nearby, Online, New, Verified.
    $me = auth_user(false);
    $guest = !$me;
    if ($guest) $me = ['id' => 0, 'lat' => inp('lat', null) !== null ? (float)inp('lat') : null, 'lng' => inp('lng', null) !== null ? (float)inp('lng') : null,
        'dna' => null, 'tz_offset' => null, 'looking_for' => 'everyone', 'gender' => null, 'pref_age_min' => 18, 'pref_age_max' => 99, 'show_distance' => 1];
    $id = (int)$me['id'];
    $tab = in_array(inp('tab'), ['foryou', 'nearby', 'online', 'new', 'verified'], true) ? inp('tab') : 'foryou';
    $g = pick('looking_for', inp('gender', 'everyone')) ?: 'everyone';
    $mn = max(18, min(99, inp_int('min', 18))); $mx = max(18, min(99, inp_int('max', 99)));
    if ($mn > $mx) { $t = $mn; $mn = $mx; $mx = $t; }
    $w = "u.dob IS NOT NULL" . ($guest ? " AND u.status='active' AND u.public_profile=1 AND (u.incognito=0 OR u.premium_until IS NULL OR u.premium_until<NOW())" : excl_sql($id) . incog_sql($id))
        . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN $mn AND $mx"; $p = [];
    if ($g !== 'everyone') { $w .= " AND u.gender=?"; $p[] = $g; }
    if (in_array(inp('country'), countries(), true)) { $w .= " AND u.country=?"; $p[] = inp('country'); }
    if (($kw = clean(inp('q', ''), 60)) !== '') { $w .= " AND (u.name LIKE ? OR u.city LIKE ? OR u.country LIKE ? OR u.interests LIKE ? OR u.occupation LIKE ?)"; $l = "%$kw%"; array_push($p, $l, $l, $l, $l, $l); }
    if ($tab === 'online') $w .= " AND u.last_active > NOW() - INTERVAL 5 MINUTE";
    if ($tab === 'verified') $w .= " AND u.is_verified=1";
    if ($tab === 'new') $w .= " AND u.created_at > NOW() - INTERVAL 30 DAY";
    $hasLoc = $me['lat'] !== null && $me['lng'] !== null;
    $d = $hasLoc ? dist_sql($me['lat'], $me['lng']) : null;
    if ($tab === 'nearby') {
        if (!$hasLoc) fail('Turn on your location to see people near you.', 400, ['code' => 'location']);
        $w .= " AND u.lat IS NOT NULL AND $d <= " . max(1, min(20000, inp_int('radius', 100)));
    }
    $per = max(10, min(40, inp_int('limit', 30))); $off = max(0, inp_int('offset', 0));
    if ($tab === 'foryou') {
        // Rank a pool of active members by Smart Match score, then page through it.
        $pool = rows("SELECT u.* FROM users u WHERE $w ORDER BY u.last_active DESC LIMIT 600", $p);
        foreach ($pool as $k => $r) {
            $km = dist_km($me, $r);
            $pool[$k]['_rank'] = compat($me, $r, $km) + (gift_until($r['boost_until'] ?? null) || gift_until($r['spotlight_until'] ?? null) ? 25 : 0) + ($r['photo'] ? 0 : -15);
        }
        usort($pool, function ($a, $b) { return $b['_rank'] <=> $a['_rank'] ?: strcmp((string)$b['last_active'], (string)$a['last_active']); });
        $total = count($pool);
        $list = array_slice($pool, $off, $per);
    } else {
        $total = (int)val("SELECT COUNT(*) FROM users u WHERE $w", $p);
        $order = $tab === 'nearby' ? "$d ASC" : ($tab === 'new' ? "u.created_at DESC" : "(u.boost_until > NOW() OR u.spotlight_until > NOW()) DESC, (u.photo IS NOT NULL) DESC, u.last_active DESC");
        $list = rows("SELECT u.* FROM users u WHERE $w ORDER BY $order LIMIT $per OFFSET $off", $p);
    }
    $liked = [];
    if (!$guest && $list) {
        $ids = implode(',', array_map(function ($r) { return (int)$r['id']; }, $list));
        foreach (rows("SELECT to_id FROM likes WHERE from_id=? AND type<>'pass' AND to_id IN ($ids)", [$id]) as $r) $liked[(int)$r['to_id']] = true;
    }
    ok(['tab' => $tab, 'total' => $total, 'offset' => $off, 'has_more' => $off + count($list) < $total, 'has_location' => $hasLoc,
        'users' => array_map(function ($u) use ($me, $liked) { return card($u, $me) + ['liked' => isset($liked[(int)$u['id']])]; }, $list)]);

case 'auth/google':
    // Sign in with Google: the app sends the Google ID token; we check it with Google, then log in or create the account.
    if (GOOGLE_WEB_CLIENT_ID === '') fail('Google sign-in is not set up yet. Please use email for now.', 400, ['code' => 'not_configured']);
    $idt = (string)inp('id_token', '');
    if ($idt === '') fail('Google sign-in failed. Please try again.');
    try { list($code, $g) = http_req('GET', GOOGLE_TOKENINFO_URL . '?id_token=' . urlencode($idt)); } catch (Throwable $e) { fail('Could not reach Google. Check your connection and try again.', 502); }
    $auds = array_map('trim', explode(',', GOOGLE_WEB_CLIENT_ID));
    if ($code !== 200 || !is_array($g) || !in_array($g['aud'] ?? '', $auds, true) || !in_array($g['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
        || (int)($g['exp'] ?? 0) < time() || empty($g['sub'])) fail('Google sign-in could not be verified. Please try again.', 401, ['code' => 'google_invalid']);
    $email = strtolower(trim((string)($g['email'] ?? '')));
    if ($email === '' || !in_array((string)($g['email_verified'] ?? ''), ['true', '1'], true)) fail('Your Google account email is not verified.', 401);
    $sub = (string)$g['sub'];
    $u = row("SELECT * FROM users WHERE google_sub=?", [$sub]) ?: row("SELECT * FROM users WHERE email=?", [$email]);
    if ($u) {
        lift_suspension($u);
    if (in_array($u['status'], ['banned', 'suspended'], true)) fail(suspended_text($u), 403, ['code' => 'banned']);
        if (empty($u['google_sub'])) q("UPDATE users SET google_sub=? WHERE id=?", [$sub, $u['id']]);
        if (($tz = tz_in()) !== null) q("UPDATE users SET tz_offset=? WHERE id=?", [$tz, $u['id']]);
        q("UPDATE users SET last_active=NOW(), last_ip=? WHERE id=?", [ip(), $u['id']]);
        ok(['token' => issue_token($u['id']), 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$u['id']])), 'created' => false]);
    }
    // New member: a few details are needed before the account is created.
    if (setting('allow_registration', '1') !== '1') fail('New registrations are temporarily closed.');
    $name = clean(inp('name', $g['given_name'] ?? ($g['name'] ?? '')), 60);
    $gender = pick('gender', inp('gender')); $lf = pick('looking_for', inp('looking_for')); $dob = (string)inp('dob', ''); $country = (string)inp('country', '');
    if (!$gender || !$lf || $dob === '' || $country === '' || !inp_bool('agree'))
        ok(['needs_profile' => true, 'name' => $name, 'email' => $email]);
    if (mb_strlen($name) < 2) fail('Please enter your first name.');
    if ($sh = shield_profile(['id' => 0], ['name' => $name, 'city' => (string)inp('city')])) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    $dt = DateTime::createFromFormat('Y-m-d', $dob); $ag = ($dt && $dt->format('Y-m-d') === $dob) ? age($dob) : null;
    if ($ag === null || $ag < 18 || $ag > 100) fail('You must be at least 18 years old to join.');
    if (!in_array($country, countries(), true)) fail('Please select your country.');
    $role = ((int)val("SELECT COUNT(*) FROM users")) === 0 ? 'admin' : 'user';
    q("INSERT INTO users (email, password, name, gender, looking_for, dob, country, city, role, pref_age_min, pref_age_max, last_active, last_ip, tz_offset, google_sub)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?,?)",
        [$email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $name, $gender, $lf, $dob, $country, clean(inp('city'), 80), $role, max(18, $ag - 8), min(99, $ag + 10), ip(), tz_in(), $sub]);
    $id = (int)db()->lastInsertId();
    ok(['token' => issue_token($id), 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$id])), 'created' => true]);

case 'me/push':
    // Register this phone for push notifications, and/or turn them on or off.
    $me = auth_user();
    if (($t = trim((string)inp('token', ''))) !== '' && strlen($t) <= 255) {
        q("INSERT INTO push_tokens (user_id, token, platform, updated_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), platform=VALUES(platform), updated_at=NOW()",
            [$me['id'], $t, clean(inp('platform', 'android'), 20)]);
        q("DELETE FROM push_tokens WHERE user_id=? AND id NOT IN (SELECT id FROM (SELECT id FROM push_tokens WHERE user_id=? ORDER BY updated_at DESC, id DESC LIMIT 5) x)", [$me['id'], $me['id']]);
    }
    if (inp('enabled', null) !== null) q("UPDATE users SET push_enabled=? WHERE id=?", [inp_bool('enabled') ? 1 : 0, $me['id']]);
    ok(['push_enabled' => (bool)val("SELECT push_enabled FROM users WHERE id=?", [$me['id']]), 'configured' => fcm_configured()]);

case 'duel/start':
    // This or That: challenge someone to 5 quick picks; results show how in sync you are.
    $me = auth_user(); $to = inp_int('to');
    $t = row("SELECT * FROM users WHERE id=? AND status='active'", [$to]);
    if (!$t || (int)$to === (int)$me['id'] || !can_message($me, $to)) fail('You cannot challenge this member.', 403, ['code' => 'locked']);
    $left = messages_left($me);
    if ($left === 0) { $fl = (int)setting('free_message_limit', 4); fail("You've used your $fl free messages. Subscribe to Premium for unlimited chats, duels and full matching.", 402, ['code' => 'limit', 'messages_left' => 0]); }
    $open = row("SELECT * FROM duels WHERE ((a_id=? AND b_id=?) OR (a_id=? AND b_id=?)) AND done_at IS NULL AND created_at > NOW() - INTERVAL 7 DAY ORDER BY id DESC LIMIT 1", [$me['id'], $to, $to, $me['id']]);
    if ($open) fail('You already have a duel in progress with ' . $t['name'] . '. Finish it first!', 409, ['code' => 'open_duel']);
    $idx = range(0, count(this_or_that()) - 1); shuffle($idx);
    q("INSERT INTO duels (a_id, b_id, qs) VALUES (?,?,?)", [$me['id'], $to, implode(',', array_slice($idx, 0, 5))]);
    $did = (int)db()->lastInsertId();
    q("INSERT INTO messages (sender_id, receiver_id, body, kind, ref_id) VALUES (?,?,?,?,?)", [$me['id'], $to, '⚔️ This or That — I challenged you to a duel! Open the ZAVENTRA app to play.', 'duel', $did]);
    $newId = (int)db()->lastInsertId(); // read before sync_bump inserts its own row
    sync_bump([$me['id'], $to], 'message');
    $m = row("SELECT * FROM messages WHERE id=?", [$newId]);
    notify($to, 'duel', $me['id']);
    ok(['message' => msg_json($m, $me['id']), 'duel' => duel_json(row("SELECT * FROM duels WHERE id=?", [$did]), $me['id']), 'messages_left' => $left < 0 ? -1 : max(0, $left - 1)]);

case 'duel':
    $me = auth_user();
    $d = row("SELECT * FROM duels WHERE id=? AND (a_id=? OR b_id=?)", [inp_int('id'), $me['id'], $me['id']]);
    if (!$d) fail('Duel not found.', 404);
    $o = row("SELECT * FROM users WHERE id=?", [(int)$d['a_id'] === (int)$me['id'] ? $d['b_id'] : $d['a_id']]);
    ok(['duel' => duel_json($d, $me['id']), 'user' => $o ? card($o, $me) : null]);

case 'duel/answer':
    $me = auth_user();
    $d = row("SELECT * FROM duels WHERE id=? AND (a_id=? OR b_id=?)", [inp_int('id'), $me['id'], $me['id']]);
    if (!$d) fail('Duel not found.', 404);
    $n = count(explode(',', $d['qs'])); $ans = strtoupper((string)inp('answers', ''));
    if (!preg_match('/^[AB]{' . $n . '}$/', $ans)) fail('Pick one side for every question.');
    $col = (int)$d['a_id'] === (int)$me['id'] ? 'a_ans' : 'b_ans';
    if ($d[$col] !== null) fail('You already played this duel.', 409);
    q("UPDATE duels SET $col=? WHERE id=?", [$ans, $d['id']]);
    $d = row("SELECT * FROM duels WHERE id=?", [$d['id']]);
    $other = (int)$d['a_id'] === (int)$me['id'] ? (int)$d['b_id'] : (int)$d['a_id'];
    if ($d['a_ans'] !== null && $d['b_ans'] !== null && !$d['done_at']) {
        q("UPDATE duels SET done_at=NOW() WHERE id=?", [$d['id']]);
        notify($other, 'duel_done', $me['id']);
    }
    ok(['duel' => duel_json($d, $me['id'])]);

case 'call/start':
    $me = auth_user(); $to = inp_int('to'); $type = inp('type') === 'video' ? 'video' : 'voice';
    $t = row("SELECT * FROM users WHERE id=? AND status='active'", [$to]);
    if (!$t || $to === (int)$me['id'] || blocked($me['id'], $to)) fail('You cannot call this member.', 403, ['code' => 'locked']);
    if (!matched($me['id'], $to) && !premium($me)) fail('Calls are free with your matches. Go Premium to call anyone you can message.', 402, ['code' => 'call_premium']);
    if (!can_message($me, $to)) fail($t['name'] . ' only accepts calls and messages from matches.', 403, ['code' => 'locked']);
    call_expire();
    if (val("SELECT 1 FROM calls WHERE (caller_id IN (?,?) OR callee_id IN (?,?)) AND (status='accepted' OR (status='ringing' AND created_at > NOW() - INTERVAL 45 SECOND)) LIMIT 1", [$to, $me['id'], $to, $me['id']])) {
        q("INSERT INTO calls (caller_id, callee_id, type, status, ended_at) VALUES (?,?,?,'busy',NOW())", [$me['id'], $to, $type]);
        fail($t['name'] . ' is on another call. Try again in a moment.', 409, ['code' => 'busy']);
    }
    q("INSERT INTO calls (caller_id, callee_id, type) VALUES (?,?,?)", [$me['id'], $to, $type]);
    $cid = (int)db()->lastInsertId();
    sync_bump($to, 'call');
    push_user($to, $type === 'video' ? '📹 Incoming video call' : '📞 Incoming voice call', $me['name'] . ' is calling you…',
        ['type' => 'call', 'call_id' => (string)$cid, 'from' => (string)$me['id'], 'call_type' => $type, 'name' => $me['name']]);
    ok(['call' => call_json(row("SELECT * FROM calls WHERE id=?", [$cid]), $me['id']), 'user' => card($t, $me), 'ice_servers' => ice_servers($me['id'])]);

case 'call/incoming':
    $me = auth_user();
    call_expire();
    $c = row("SELECT * FROM calls WHERE callee_id=? AND status='ringing' AND created_at > NOW() - INTERVAL 45 SECOND ORDER BY id DESC LIMIT 1", [$me['id']]);
    if (!$c) ok(['call' => null]);
    ok(['call' => call_json($c, $me['id']), 'user' => card(row("SELECT * FROM users WHERE id=?", [$c['caller_id']]), $me), 'ice_servers' => ice_servers($me['id'])]);

case 'call':
    $me = auth_user(); call_expire();
    $c = call_for(inp_int('id'), $me);
    $o = row("SELECT * FROM users WHERE id=?", [(int)$c['caller_id'] === (int)$me['id'] ? $c['callee_id'] : $c['caller_id']]);
    ok(['call' => call_json($c, $me['id']), 'user' => $o ? card($o, $me) : null, 'ice_servers' => ice_servers($me['id'])]);

case 'call/answer':
    $me = auth_user(); call_expire();
    $c = call_for(inp_int('id'), $me);
    if ((int)$c['callee_id'] !== (int)$me['id']) fail('Only the person being called can answer.', 403);
    if ($c['status'] !== 'ringing') fail($c['status'] === 'cancelled' || $c['status'] === 'missed' ? 'This call has ended.' : 'This call is no longer ringing.', 409, ['code' => 'call_over', 'status' => $c['status']]);
    q("UPDATE calls SET status='accepted', answered_at=NOW() WHERE id=? AND status='ringing'", [$c['id']]);
    sync_bump([$c['caller_id'], $c['callee_id']], 'call');
    ok(['call' => call_json(row("SELECT * FROM calls WHERE id=?", [$c['id']]), $me['id']), 'ice_servers' => ice_servers($me['id'])]);

case 'call/reject':
case 'call/end':
    $me = auth_user();
    $c = call_for(inp_int('id'), $me);
    $isCaller = (int)$c['caller_id'] === (int)$me['id'];
    if ($c['status'] === 'accepted') call_finish($c, 'ended', $me['id']);
    elseif ($c['status'] === 'ringing') call_finish($c, $isCaller ? 'cancelled' : 'rejected', $me['id']);
    q("INSERT INTO call_signals (call_id, from_id, kind, payload) VALUES (?,?,?,?)", [$c['id'], $me['id'], 'bye', '{}']);
    sync_bump([$c['caller_id'], $c['callee_id']], 'call');
    ok(['call' => call_json(row("SELECT * FROM calls WHERE id=?", [$c['id']]), $me['id'])]);

case 'call/violation':
    // The app's free on-device check saw nudity / sexual content in a video call.
    // who=self: my own camera (my app caught me)  ·  who=peer: the other person's video.
    // The call ends at once and the person shown is banned; admins can undo it in Reports.
    $me = auth_user(); $c = call_for(inp_int('id'), $me);
    $who = inp('who') === 'self' ? 'self' : 'peer';
    $score = max(0.0, min(1.0, (float)inp('score', 0)));
    $kind = preg_replace('/[^A-Za-z_]/', '', (string)inp('kind', 'nsfw')) ?: 'nsfw';
    $S = safety_settings();
    $peer = (int)$c['caller_id'] === (int)$me['id'] ? (int)$c['callee_id'] : (int)$c['caller_id'];
    if ($c['type'] !== 'video' || !$c['answered_at']) fail('Only answered video calls can be reported this way.', 409, ['code' => 'call_over']);
    if ($c['ended_at'] && strtotime($c['ended_at']) < time() - 300) fail('This call ended too long ago.', 409, ['code' => 'call_over']);
    $min = $kind === 'nsfw' ? $S['nsfw'] : ($kind === 'KNOWN_IMAGE' ? 0.5 : $S['parts']);
    if ($score < $min - 0.001) fail('Score too low.', 422);
    if ($c['status'] === 'accepted') call_finish($c, 'ended', $me['id']);
    q("INSERT INTO call_signals (call_id, from_id, kind, payload) VALUES (?,?,?,?)", [$c['id'], $me['id'], 'bye', '{"reason":"nudity"}']);
    sync_bump([$c['caller_id'], $c['callee_id']], 'call');
    $target = $who === 'self' ? (int)$me['id'] : $peer;
    $res = safety_punish($me, $target, $who, $kind, $score, 'call #' . (int)$c['id'], 'video call');
    // the frames the guard flagged, for the admin's review (kept until an admin deletes them)
    $res['snapshots'] = evidence_save(inp('shots'), $res['report_id'] ?? 0, $target, (int)$me['id'], 'call', (int)$c['id'], $kind, $score);
    evidence_note($res['report_id'] ?? 0, inp('shots'), $res['snapshots']);
    unset($res['report_id']);
    ok($res);

/* ---- live streams ---- */
case 'live/list':
    $me = auth_user(false); live_expire();
    $mid = $me ? (int)$me['id'] : 0;
    $list = rows("SELECT l.* FROM lives l JOIN users u ON u.id=l.host_id AND u.status='active' WHERE l.status='live'"
        . ($mid ? " AND l.host_id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$mid) AND l.host_id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$mid)" : '')
        . " ORDER BY (l.host_id IN (SELECT followed_id FROM follows WHERE follower_id=$mid)) DESC, (u.spotlight_until > NOW()) DESC, l.peak DESC, l.id DESC LIMIT 30");
    $mine = $mid ? row("SELECT * FROM lives WHERE host_id=? AND status='live'", [$mid]) : null;
    ok(['lives' => array_map(function ($l) use ($me) { return live_json($l, $me); }, $list), 'can_go_live' => premium($me), 'my_live' => $mine ? (int)$mine['id'] : null,
        'max_viewers' => lk_on() ? (int)LIVE_MAX_VIEWERS_SFU : (int)LIVE_MAX_VIEWERS, 'mode' => lk_on() ? 'sfu' : 'p2p']);

case 'live/start':
    $me = auth_user(); live_expire();
    if (!premium($me)) fail('Going live is for members with an active subscription. Watching lives is free.', 402, ['code' => 'premium']);
    $title = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)inp('title', '')))), 0, 80);
    if ($sh = shield_check($me, $title, 'live')) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    foreach (rows("SELECT id FROM lives WHERE host_id=? AND status='live'", [$me['id']]) as $old) {
        q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='restart' WHERE id=?", [$old['id']]); live_closed($old['id'], 'restart');
    }
    q("INSERT INTO lives (host_id, title, beat_at, mode) VALUES (?,?,NOW(),?)", [$me['id'], $title, lk_on() && app_has_sfu() ? 'sfu' : 'p2p']);
    $lid = (int)db()->lastInsertId();
    // tell followers (at most once every 3 hours per host)
    $recent = (int)val("SELECT COUNT(*) FROM lives WHERE host_id=? AND id<>? AND started_at > NOW() - INTERVAL 3 HOUR", [$me['id'], $lid]);
    if (!$recent) {
        $fol = array_map('intval', array_column(rows("SELECT f.follower_id FROM follows f JOIN users u ON u.id=f.follower_id AND u.status='active' WHERE f.followed_id=? ORDER BY u.last_active DESC LIMIT 300", [$me['id']]), 'follower_id'));
        sync_bump($fol, 'live');
        foreach ($fol as $f) push_user($f, '🔴 ' . $me['name'] . ' is live', $title !== '' ? $title : 'Tap to watch now.', ['type' => 'live', 'from' => (string)$me['id'], 'live' => (string)$lid]); // queued, sent after the reply
    }
    $lv = row("SELECT * FROM lives WHERE id=?", [$lid]);
    ok(['live' => live_json($lv, $me), 'ice' => ice_servers($me['id']), 'max_viewers' => lk_on() ? (int)LIVE_MAX_VIEWERS_SFU : (int)LIVE_MAX_VIEWERS,
        'lk' => $lv['mode'] === 'sfu' ? lk_join($lv, $me, true) : null]);

case 'live/join':
    $me = auth_user(); live_expire();
    $l = live_for(inp_int('id'), $me);
    if ((int)$l['host_id'] === (int)$me['id']) fail('This is your own live.', 409, ['code' => 'own_live']);
    $sfu = $l['mode'] === 'sfu' && lk_on();
    // older apps can't play the live server's stream; the 'live_full' code makes them show this message
    if ($sfu && !app_has_sfu()) fail('Please update ZAVENTRA from Google Play to watch this live.', 409, ['code' => 'live_full']);
    $cap = $sfu ? (int)LIVE_MAX_VIEWERS_SFU : (int)LIVE_MAX_VIEWERS;
    $already = row("SELECT * FROM live_viewers WHERE live_id=? AND user_id=?", [$l['id'], $me['id']]);
    if ($cap > 0 && (!$already || $already['left_at']) && live_viewer_count($l['id']) >= $cap) fail('This live is full right now. Try again in a moment.', 409, ['code' => 'live_full']);
    q("INSERT INTO live_viewers (live_id, user_id, seen_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE left_at=NULL, seen_at=NOW()", [$l['id'], $me['id']]);
    $n = live_viewer_count($l['id']);
    q("UPDATE lives SET peak=GREATEST(peak, ?), viewers=? WHERE id=?", [$n, $n, $l['id']]);
    if (!$already || $already['left_at']) { $jl = live_join_line($l['id'], $me['id']); if ($jl && $sfu) lk_send($l['id'], ['t' => 'c', 'c' => $jl]); }
    // phone-to-phone: ask the host's phone to send this viewer an offer
    if (!$sfu) q("INSERT INTO live_signals (live_id, from_id, to_id, kind, payload) VALUES (?,?,?,?,?)", [$l['id'], $me['id'], $l['host_id'], 'join', '{}']);
    $cm = rows("SELECT c.*, u.name, u.photo, u.highlight_until, u.gift_points_total FROM live_comments c JOIN users u ON u.id=c.user_id WHERE c.live_id=? ORDER BY c.id DESC LIMIT 30", [$l['id']]);
    $lv = row("SELECT * FROM lives WHERE id=?", [$l['id']]);
    ok(['live' => live_json($lv, $me), 'ice' => ice_servers($me['id']), 'comments' => array_map('live_comment_json', array_reverse($cm)),
        'after' => (int)val("SELECT COALESCE(MAX(id),0) FROM live_signals WHERE live_id=?", [$l['id']]) - 1, 'lk' => $sfu ? lk_join($lv, $me, false) : null]);

case 'live/signal':
    // offer / answer / ice between the host and one viewer (?to=<user id>)
    $me = auth_user(); $l = live_for(inp_int('id'), $me);
    $host = (int)$l['host_id'] === (int)$me['id'];
    $list = inp('signals', null); if (!is_array($list)) $list = [];
    $n = 0;
    foreach (array_slice($list, 0, 60) as $sg) {
        $kind = (string)($sg['kind'] ?? ''); $pl = $sg['payload'] ?? '';
        if (!in_array($kind, ['offer', 'answer', 'ice'], true)) continue;
        $to = $host ? (int)($sg['to'] ?? 0) : (int)$l['host_id'];
        if ($host && !val("SELECT 1 FROM live_viewers WHERE live_id=? AND user_id=?", [$l['id'], $to])) continue;
        if (!$host && !val("SELECT 1 FROM live_viewers WHERE live_id=? AND user_id=? AND left_at IS NULL", [$l['id'], $me['id']])) fail('Join the live first.', 409);
        $pl = is_string($pl) ? $pl : json_encode($pl);
        if (strlen($pl) > 30000) continue;
        q("INSERT INTO live_signals (live_id, from_id, to_id, kind, payload) VALUES (?,?,?,?,?)", [$l['id'], $me['id'], $to, $kind, $pl]); $n++;
    }
    ok(['stored' => $n]);

case 'live/poll':
    // ?id=&after=<signal id>&cafter=<comment id>  -> status, viewers, new signals for me, new comments
    $me = auth_user(); live_expire();
    $l = live_for(inp_int('id'), $me, false);
    $host = (int)$l['host_id'] === (int)$me['id'];
    if ($l['status'] === 'live') {
        if ($host) q("UPDATE lives SET beat_at=NOW() WHERE id=?", [$l['id']]);
        else q("UPDATE live_viewers SET seen_at=NOW() WHERE live_id=? AND user_id=? AND left_at IS NULL", [$l['id'], $me['id']]);
        // on the live server the host's check-in (every few seconds) also sends the viewer and heart counts to everyone
        if ($host && $l['mode'] === 'sfu') { $vc = live_viewer_count($l['id']); q("UPDATE lives SET viewers=?, peak=GREATEST(peak, ?) WHERE id=?", [$vc, $vc, $l['id']]); lk_send($l['id'], ['t' => 's', 'viewers' => $vc, 'hearts' => (int)$l['hearts']]); }
    }
    $sig = rows("SELECT id, from_id, kind, payload FROM live_signals WHERE live_id=? AND to_id=? AND id>? ORDER BY id ASC LIMIT 120", [$l['id'], $me['id'], inp_int('after')]);
    $cm = rows("SELECT c.*, u.name, u.photo, u.highlight_until, u.gift_points_total FROM live_comments c JOIN users u ON u.id=c.user_id WHERE c.live_id=? AND c.id>? ORDER BY c.id ASC LIMIT 60", [$l['id'], inp_int('cafter')]);
    $out = ['live' => live_json(row("SELECT * FROM lives WHERE id=?", [$l['id']]), $me),
        'signals' => array_map(function ($s) { return ['id' => (int)$s['id'], 'from' => (int)$s['from_id'], 'kind' => $s['kind'], 'payload' => $s['payload']]; }, $sig),
        'comments' => array_map('live_comment_json', $cm)];
    if ($host) $out['viewer_ids'] = array_map('intval', array_column(rows("SELECT user_id FROM live_viewers WHERE live_id=? AND left_at IS NULL", [$l['id']]), 'user_id'));
    ok($out);

case 'live/comment':
    $me = auth_user(); $l = live_for(inp_int('id'), $me);
    $body = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)inp('body', '')))), 0, 200);
    if ($body === '') fail('Write a comment first.');
    $host = (int)$l['host_id'] === (int)$me['id'];
    if (!$host && !val("SELECT 1 FROM live_viewers WHERE live_id=? AND user_id=? AND left_at IS NULL", [$l['id'], $me['id']])) fail('Join the live first.', 409);
    if (val("SELECT 1 FROM live_comments WHERE live_id=? AND user_id=? AND kind='text' AND created_at > NOW() - INTERVAL 2 SECOND", [$l['id'], $me['id']])) fail('Slow down a little 🙂', 429, ['code' => 'slow']);
    if (scan_message($body) === 'blocked') fail('Keep it respectful — explicit content is not allowed.', 422, ['code' => 'explicit']);
    if ($sh = shield_check($me, $body, 'live')) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    q("INSERT INTO live_comments (live_id, user_id, kind, body) VALUES (?,?,?,?)", [$l['id'], $me['id'], 'text', $body]);
    $cj = live_comment_json(row("SELECT c.*, u.name, u.photo, u.highlight_until, u.gift_points_total FROM live_comments c JOIN users u ON u.id=c.user_id WHERE c.id=?", [db()->lastInsertId()]));
    if ($l['mode'] === 'sfu') lk_send($l['id'], ['t' => 'c', 'c' => $cj]);
    ok(['comment' => $cj]);

case 'live/heart':
    $me = auth_user(); $l = live_for(inp_int('id'), $me);
    q("UPDATE lives SET hearts=hearts+1 WHERE id=?", [$l['id']]);
    $hn = (int)val("SELECT hearts FROM lives WHERE id=?", [$l['id']]);
    if (!val("SELECT 1 FROM live_comments WHERE live_id=? AND user_id=? AND kind='heart' AND created_at > NOW() - INTERVAL 3 SECOND", [$l['id'], $me['id']])) {
        q("INSERT INTO live_comments (live_id, user_id, kind, body) VALUES (?,?,?,?)", [$l['id'], $me['id'], 'heart', '❤️']);
        if ($l['mode'] === 'sfu') lk_send($l['id'], ['t' => 'h', 'hearts' => $hn, 'user_id' => (int)$me['id']]); // at most one per viewer every 3 seconds
    }
    ok(['hearts' => $hn]);

case 'live/leave':
    $me = auth_user(); $l = live_for(inp_int('id'), $me, false);
    q("UPDATE live_viewers SET left_at=NOW() WHERE live_id=? AND user_id=? AND left_at IS NULL", [$l['id'], $me['id']]);
    if ($l['status'] === 'live' && $l['mode'] !== 'sfu') q("INSERT INTO live_signals (live_id, from_id, to_id, kind, payload) VALUES (?,?,?,?,?)", [$l['id'], $me['id'], $l['host_id'], 'leave', '{}']);
    ok([]);

case 'live/end':
    $me = auth_user(); $l = live_for(inp_int('id'), $me, false);
    if ((int)$l['host_id'] !== (int)$me['id']) fail('Only the host can end this live.', 403);
    if ($l['status'] === 'live') { q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='host' WHERE id=?", [$l['id']]); live_closed($l['id'], 'host'); }
    $l = row("SELECT * FROM lives WHERE id=?", [$l['id']]);
    ok(['live' => live_json($l, $me), 'duration' => max(0, strtotime((string)$l['ended_at']) - strtotime($l['started_at']))]);

case 'live/violation':
    // The on-device guard saw nudity in the live video: who=self (host's own camera) or host (a viewer's phone).
    $me = auth_user(); $l = live_for(inp_int('id'), $me, false);
    $who = inp('who') === 'self' ? 'self' : 'host';
    $isHost = (int)$l['host_id'] === (int)$me['id'];
    if ($who === 'self' && !$isHost) fail('Only the host can report their own camera.', 403);
    if ($who === 'host' && !val("SELECT 1 FROM live_viewers WHERE live_id=? AND user_id=?", [$l['id'], $me['id']])) fail('Join the live first.', 409);
    if ($l['status'] !== 'live' && (!$l['ended_at'] || strtotime($l['ended_at']) < time() - 300)) fail('This live ended too long ago.', 409, ['code' => 'live_over']);
    $score = max(0.0, min(1.0, (float)inp('score', 0)));
    $kind = preg_replace('/[^A-Za-z_]/', '', (string)inp('kind', 'nsfw')) ?: 'nsfw';
    $S = safety_settings();
    $min = $kind === 'nsfw' ? $S['nsfw'] : ($kind === 'KNOWN_IMAGE' ? 0.5 : $S['parts']);
    if ($score < $min - 0.001) fail('Score too low.', 422);
    if ($l['status'] === 'live') { q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='safety' WHERE id=?", [$l['id']]); live_closed($l['id'], 'safety'); }
    $res = safety_punish($me, (int)$l['host_id'], $who === 'self' ? 'self' : 'peer', $kind, $score, 'live #' . (int)$l['id'], 'live stream');
    $res['snapshots'] = evidence_save(inp('shots'), $res['report_id'] ?? 0, (int)$l['host_id'], (int)$me['id'], 'live', (int)$l['id'], $kind, $score);
    evidence_note($res['report_id'] ?? 0, inp('shots'), $res['snapshots']);
    unset($res['report_id']);
    ok($res);

case 'live/webhook':
    // LiveKit tells us who joined / left a live room. Signed with the live server key (sha256 of the body).
    if (!lk_on()) fail('Not enabled.', 404);
    $raw = (string)file_get_contents('php://input');
    $auth = preg_replace('/^Bearer\s+/i', '', raw_auth_header());
    $cl = jwt_hs256_verify($auth, LIVEKIT_API_SECRET);
    if (!$cl || ($cl['iss'] ?? '') !== LIVEKIT_API_KEY || !hash_equals((string)($cl['sha256'] ?? ''), base64_encode(hash('sha256', $raw, true)))) fail('Bad signature.', 401);
    $ev = json_decode($raw, true) ?: [];
    $room = (string)($ev['room']['name'] ?? '');
    if (!preg_match('/^zav-live-(\d+)$/', $room, $mm)) ok([]);
    $lv = row("SELECT * FROM lives WHERE id=?", [(int)$mm[1]]);
    if (!$lv) ok([]);
    $who = (int)preg_replace('/\D/', '', (string)($ev['participant']['identity'] ?? ''));
    $event = (string)($ev['event'] ?? '');
    if ($who && $who !== (int)$lv['host_id']) {
        if ($event === 'participant_joined' && $lv['status'] === 'live') q("UPDATE live_viewers SET left_at=NULL, seen_at=NOW() WHERE live_id=? AND user_id=?", [$lv['id'], $who]);
        if ($event === 'participant_left') q("UPDATE live_viewers SET left_at=NOW() WHERE live_id=? AND user_id=? AND left_at IS NULL", [$lv['id'], $who]);
    }
    if ($event === 'room_finished' && $lv['status'] === 'live') { q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='timeout' WHERE id=?", [$lv['id']]); q("UPDATE live_viewers SET left_at=NOW() WHERE live_id=? AND left_at IS NULL", [$lv['id']]); }
    ok([]);

case 'rt/token':
    // WebSocket ticket for the real-time server: the member only receives their own channel.
    $me = auth_user();
    if (!rt_on()) ok(['enabled' => false]);
    ok(['enabled' => true, 'url' => RT_WS_URL, 'token' => jwt_hs256(['sub' => (string)$me['id'], 'exp' => time() + 86400, 'channels' => [rt_channel($me['id'])]], RT_TOKEN_SECRET), 'channel' => rt_channel($me['id'])]);

case 'call/signal':
    // WebRTC offer / answer / ICE candidates. Several can be sent in one request.
    $me = auth_user();
    $c = call_for(inp_int('id'), $me);
    if (!in_array($c['status'], ['ringing', 'accepted'], true)) fail('This call has ended.', 409, ['code' => 'call_over', 'status' => $c['status']]);
    $list = inp('signals', null);
    if (!is_array($list)) $list = [['kind' => inp('kind'), 'payload' => inp('payload')]];
    $n = 0;
    foreach (array_slice($list, 0, 40) as $sg) {
        $kind = (string)($sg['kind'] ?? ''); $pl = $sg['payload'] ?? '';
        if (!in_array($kind, ['offer', 'answer', 'ice', 'cam', 'mute'], true)) continue;
        $pl = is_string($pl) ? $pl : json_encode($pl);
        if (strlen($pl) > 30000) continue;
        q("INSERT INTO call_signals (call_id, from_id, kind, payload) VALUES (?,?,?,?)", [$c['id'], $me['id'], $kind, $pl]); $n++;
    }
    ok(['stored' => $n]);

case 'call/poll':
    $me = auth_user(); call_expire();
    $c = call_for(inp_int('id'), $me);
    $sig = rows("SELECT id, kind, payload FROM call_signals WHERE call_id=? AND from_id<>? AND id>? ORDER BY id ASC LIMIT 100", [$c['id'], $me['id'], inp_int('after')]);
    ok(['call' => call_json($c, $me['id']), 'signals' => array_map(function ($s) { return ['id' => (int)$s['id'], 'kind' => $s['kind'], 'payload' => $s['payload']]; }, $sig)]);

case 'calls':
    // Call history, newest first, 30 per page (?before=<id>).
    $me = auth_user(); call_expire();
    $before = inp_int('before');
    $list = rows("SELECT * FROM calls WHERE (caller_id=? OR callee_id=?)" . ($before > 0 ? " AND id<" . $before : '') . " AND status<>'busy' ORDER BY id DESC LIMIT 31", [$me['id'], $me['id']]);
    $more = count($list) > 30; if ($more) array_pop($list);
    $ids = array_unique(array_map(function ($c) use ($me) { return (int)((int)$c['caller_id'] === (int)$me['id'] ? $c['callee_id'] : $c['caller_id']); }, $list));
    $users = [];
    if ($ids) foreach (rows("SELECT * FROM users WHERE id IN (" . implode(',', $ids) . ")") as $u) $users[(int)$u['id']] = card($u, $me);
    ok(['calls' => array_map(function ($c) use ($me, $users) { $j = call_json($c, $me['id']); $j['user'] = $users[$j['other_id']] ?? null; return $j; }, $list), 'has_more' => $more]);

/* ---- translations, monitoring, analytics ---- */
case 'me/lang':
    $me = auth_user(); $lang = (string)inp('lang', 'en');
    if (!preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $lang)) fail('Unknown language.', 422);
    q("UPDATE users SET lang=? WHERE id=?", [$lang === 'en' ? null : $lang, $me['id']]);
    ok(['lang' => $lang]);

case 'log/error':
    // Crash & error reports from the app (grouped, with a count).
    $me = auth_user(false);
    $kind = clean(inp('kind', 'error'), 20); $msg = clean(inp('message', ''), 500); $stack = mb_substr((string)inp('stack', ''), 0, 6000);
    if ($msg === '') ok();
    $top = implode("\n", array_slice(preg_split('/\R/', $stack), 0, 4));
    $h = sha1($kind . '|' . $msg . '|' . $top);
    q("INSERT INTO app_errors (hash, kind, message, stack, app_version, os, device, user_id, last_seen) VALUES (?,?,?,?,?,?,?,?,NOW())
       ON DUPLICATE KEY UPDATE count=count+1, last_seen=NOW(), app_version=VALUES(app_version), user_id=VALUES(user_id)",
        [$h, $kind, $msg, $stack, clean(inp('app_version', ''), 20), clean(inp('os', ''), 40), clean(inp('device', ''), 80), $me ? $me['id'] : null]);
    ok();

case 'log/events':
    // Anonymous-by-default usage analytics: screen views and key actions, sent in small batches.
    $me = auth_user(false);
    $dev = clean(inp('device', ''), 64); $n = 0;
    $evs = inp('events', []);
    if (is_array($evs)) foreach (array_slice($evs, 0, 50) as $ev) {
        $name = (string)($ev['name'] ?? '');
        if (!preg_match('/^[a-z0-9_]{1,60}$/', $name)) continue;
        $props = isset($ev['props']) ? mb_substr(is_string($ev['props']) ? $ev['props'] : json_encode($ev['props'], JSON_UNESCAPED_UNICODE), 0, 500) : null;
        q("INSERT INTO app_events (user_id, device, name, props) VALUES (?,?,?,?)", [$me ? $me['id'] : null, $dev ?: null, $name, $props]); $n++;
    }
    ok(['stored' => $n]);

case 'search':
    $me = auth_user(false);
    $guest = !$me;
    if ($guest) $me = ['id' => 0, 'lat' => inp('lat', null) !== null ? (float)inp('lat') : null, 'lng' => inp('lng', null) !== null ? (float)inp('lng') : null,
        'dna' => null, 'tz_offset' => null, 'looking_for' => 'everyone', 'pref_age_min' => 18, 'pref_age_max' => 60];
    $id = (int)$me['id'];
    $g = pick('looking_for', inp('gender', $me['looking_for'])) ?: 'everyone';
    $mn = max(18, min(99, inp_int('min', $me['pref_age_min']))); $mx = max(18, min(99, inp_int('max', $me['pref_age_max'])));
    if ($mn > $mx) { $t = $mn; $mn = $mx; $mx = $t; }
    $w = "u.dob IS NOT NULL" . ($guest ? " AND u.status='active' AND u.public_profile=1 AND (u.incognito=0 OR u.premium_until IS NULL OR u.premium_until<NOW())" : excl_sql($id) . incog_sql($id))
        . " AND TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN $mn AND $mx"; $p = [];
    if ($g !== 'everyone') { $w .= " AND u.gender=?"; $p[] = $g; }
    if (in_array(inp('country'), countries(), true)) { $w .= " AND u.country=?"; $p[] = inp('country'); }
    if (($c = clean(inp('city', ''), 80)) !== '') { $w .= " AND u.city LIKE ?"; $p[] = "%$c%"; }
    if ($goal = pick('relationship_goal', inp('goal', ''))) { $w .= " AND u.relationship_goal=?"; $p[] = $goal; }
    if (($kw = clean(inp('q', ''), 60)) !== '') { $w .= " AND (u.name LIKE ? OR u.interests LIKE ? OR u.occupation LIKE ? OR u.headline LIKE ?)"; $l = "%$kw%"; array_push($p, $l, $l, $l, $l); }
    if (inp_bool('online')) $w .= " AND u.last_active > NOW() - INTERVAL 5 MINUTE";
    if (inp_bool('photo')) $w .= " AND u.photo IS NOT NULL";
    if (inp_bool('verified')) $w .= " AND u.is_verified=1";
    if (($v = (string)inp('vibe', '')) && isset(vibes()[$v])) { $w .= " AND u.vibe=? AND u.vibe_until>NOW()"; $p[] = $v; }
    $order = "(u.boost_until > NOW() OR u.spotlight_until > NOW()) DESC, u.last_active DESC";
    if (inp('sort') === 'new') $order = "u.created_at DESC";
    if (inp('sort') === 'distance' && $me['lat'] !== null) $order = "(u.lat IS NULL), POW(u.lat-" . (float)$me['lat'] . ",2)+POW((u.lng-" . (float)$me['lng'] . ")*COS(RADIANS(" . (float)$me['lat'] . ")),2) ASC";
    $total = (int)val("SELECT COUNT(*) FROM users u WHERE $w", $p);
    $per = 24; $page = max(1, inp_int('page', 1));
    $list = rows("SELECT u.* FROM users u WHERE $w ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $p);
    ok(['total' => $total, 'page' => $page, 'has_more' => $page * $per < $total, 'users' => array_map(function ($u) use ($me) { return card($u, $me); }, $list)]);

case 'user':
    $me = auth_user(false); $uid = inp_int('id');
    $guest = !$me;
    if ($guest) $me = ['id' => 0, 'lat' => null, 'lng' => null, 'dna' => null, 'tz_offset' => inp('tz_offset', null) !== null ? (int)inp('tz_offset') : null, 'premium_until' => null, 'incognito' => 0];
    $u = row("SELECT * FROM users WHERE id=?", [$uid]);
    $self = !$guest && $uid === (int)$me['id'];
    if (!$u || $u['status'] !== 'active' || (!$self && !$guest && blocked($me['id'], $uid))) fail('This member is no longer available.', 404);
    if ($guest && (!$u['public_profile'] || ($u['incognito'] && premium($u)))) fail('Sign in to see this profile.', 403, ['code' => 'auth_required']);
    if (!$self && !$guest && !(premium($me) && $me['incognito'])) {
        $prev = val("SELECT created_at FROM visits WHERE visitor_id=? AND visited_id=?", [$me['id'], $uid]);
        q("INSERT INTO visits (visitor_id, visited_id) VALUES (?,?) ON DUPLICATE KEY UPDATE created_at=NOW()", [$me['id'], $uid]);
        q("UPDATE users SET profile_views=profile_views+1 WHERE id=?", [$uid]);
        if (!$prev || strtotime($prev) < time() - 86400) notify($uid, 'visit', $me['id']);
    }
    $c = card($u, $me);
    $photos = [];
    foreach (rows("SELECT filename FROM photos WHERE user_id=? AND status='approved' ORDER BY (filename=?) DESC, id ASC", [$uid, (string)$u['photo']]) as $ph) {
        list($url, $bl) = photo_url_for($u, $me, $ph['filename']); if ($url) $photos[] = $url;
    }
    $myLike = ($self || $guest) ? null : val("SELECT type FROM likes WHERE from_id=? AND to_id=?", [$me['id'], $uid]);
    $g = opts();
    ok(['user' => $c + follow_counts($uid) + [
        'bio' => $u['bio'], 'photos' => $photos, 'interests' => split_tags($u['interests']), 'languages' => split_tags($u['languages']),
        'gender_label' => $g['gender'][$u['gender']] ?? '', 'looking_for_label' => $g['looking_for'][$u['looking_for']] ?? '',
        'details' => array_values(array_filter([
            ['icon' => 'work', 'label' => 'Work', 'value' => $u['occupation']], ['icon' => 'school', 'label' => 'Education', 'value' => $u['education']],
            ['icon' => 'height', 'label' => 'Height', 'value' => $u['height_cm'] ? $u['height_cm'] . ' cm' : null], ['icon' => 'body', 'label' => 'Body type', 'value' => $u['body_type']],
            ['icon' => 'ring', 'label' => 'Status', 'value' => $u['marital_status']], ['icon' => 'child', 'label' => 'Children', 'value' => $u['children']],
            ['icon' => 'faith', 'label' => 'Religion', 'value' => $u['religion']], ['icon' => 'smoke', 'label' => 'Smoking', 'value' => $u['smoking']],
            ['icon' => 'drink', 'label' => 'Drinking', 'value' => $u['drinking']]], function ($d) { return !empty($d['value']); })),
        'golden_hours' => $self ? null : golden_hours($me, $u), 'kindness' => kindness($uid),
        'liked' => $myLike && $myLike !== 'pass', 'matched' => !$self && !$guest && matched($me['id'], $uid),
        'favorite' => !$self && !$guest && (bool)val("SELECT 1 FROM favorites WHERE user_id=? AND fav_id=?", [$me['id'], $uid]),
        'can_message' => !$self && !$guest && can_message($me, $uid), 'is_me' => $self, 'guest' => $guest,
        'following' => !$self && !$guest && is_following($me['id'], $uid), 'follows_me' => !$self && !$guest && is_following($uid, $me['id']),
        // voice/video calls: free between matches, Premium can call anyone who accepts their messages
        'can_call' => !$self && !$guest && can_message($me, $uid) && (matched($me['id'], $uid) || premium($me)),
        'call_locked' => !$self && !$guest && can_message($me, $uid) && !matched($me['id'], $uid) && !premium($me),
        'live_id' => ($lv = (int)val("SELECT id FROM lives WHERE host_id=? AND status='live' AND beat_at > NOW() - INTERVAL 30 SECOND ORDER BY id DESC LIMIT 1", [$uid])) ?: null,
        'spark_answer' => val("SELECT answer FROM spark_answers WHERE user_id=? AND qdate=?", [$uid, gmdate('Y-m-d')]) ?: null,
        'revealed' => !$u['soul_first'] || $self || (!$guest && revealed($me['id'], $uid)),
    ]]);

/* ---- interactions ---- */
case 'like':
    $me = auth_user();
    $type = in_array(inp('type'), ['like', 'pass', 'super'], true) ? inp('type') : 'like';
    ok(do_like($me, inp_int('to'), $type));

case 'fav':
    $me = auth_user(); $id = inp_int('id');
    if (!$id || $id === (int)$me['id']) fail('Invalid member.');
    if (val("SELECT 1 FROM favorites WHERE user_id=? AND fav_id=?", [$me['id'], $id])) { q("DELETE FROM favorites WHERE user_id=? AND fav_id=?", [$me['id'], $id]); ok(['favorite' => false]); }
    q("INSERT IGNORE INTO favorites (user_id, fav_id) VALUES (?,?)", [$me['id'], $id]);
    ok(['favorite' => true]);

case 'follow':
    $me = auth_user();
    ok(do_follow($me, inp_int('id'), inp('on', '1') !== '0'));

case 'unfollow':
    $me = auth_user();
    ok(do_follow($me, inp_int('id'), false));

case 'followers':
case 'following':
    // ?id= (default: me) &offset=&limit=   ->  members who follow id / members id follows
    $me = auth_user(); $id = inp_int('id') ?: (int)$me['id'];
    $limit = max(1, min(50, inp_int('limit') ?: 30)); $offset = max(0, inp_int('offset'));
    $t = row("SELECT id, status FROM users WHERE id=?", [$id]);
    if (!$t || $t['status'] !== 'active' || ($id !== (int)$me['id'] && blocked($me['id'], $id))) fail('This member is no longer available.', 404);
    $mid = (int)$me['id'];
    $join = $route === 'followers' ? 'f.follower_id' : 'f.followed_id';
    $where = $route === 'followers' ? 'f.followed_id=?' : 'f.follower_id=?';
    $list = rows("SELECT u.*, f.created_at AS followed_at FROM follows f JOIN users u ON u.id=$join
        WHERE $where AND u.status='active' AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$mid) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$mid)
        ORDER BY f.id DESC LIMIT " . ($limit + 1) . " OFFSET $offset", [$id]);
    $more = count($list) > $limit; $list = array_slice($list, 0, $limit);
    $ids = array_map(function ($u) { return (int)$u['id']; }, $list);
    $mine = $theirs = [];
    if ($ids) {
        $in = implode(',', $ids);
        foreach (rows("SELECT followed_id FROM follows WHERE follower_id=? AND followed_id IN ($in)", [$mid]) as $r) $mine[(int)$r['followed_id']] = true;
        foreach (rows("SELECT follower_id FROM follows WHERE followed_id=? AND follower_id IN ($in)", [$mid]) as $r) $theirs[(int)$r['follower_id']] = true;
    }
    ok(['users' => array_map(function ($u) use ($me, $mine, $theirs, $mid) {
        $uid = (int)$u['id'];
        return card($u, $me) + ['following' => isset($mine[$uid]), 'follows_me' => isset($theirs[$uid]), 'is_me' => $uid === $mid, 'followed_at' => iso($u['followed_at'])];
    }, $list), 'has_more' => $more, 'next_offset' => $offset + count($list)] + follow_counts($id));

case 'block':
    $me = auth_user(); $id = inp_int('id');
    if ($id && $id !== (int)$me['id']) {
        q("INSERT IGNORE INTO blocks (blocker_id, blocked_id) VALUES (?,?)", [$me['id'], $id]);
        q("DELETE FROM matches WHERE user1=? AND user2=?", [min($me['id'], $id), max($me['id'], $id)]);
        q("DELETE FROM favorites WHERE (user_id=? AND fav_id=?) OR (user_id=? AND fav_id=?)", [$me['id'], $id, $id, $me['id']]);
        q("DELETE FROM follows WHERE (follower_id=? AND followed_id=?) OR (follower_id=? AND followed_id=?)", [$me['id'], $id, $id, $me['id']]);
        sync_bump([$me['id'], $id], 'matches');
    }
    ok(['message' => 'Member blocked.']);

case 'unblock':
    $me = auth_user(); q("DELETE FROM blocks WHERE blocker_id=? AND blocked_id=?", [$me['id'], inp_int('id')]); ok();

case 'blocked':
    $me = auth_user();
    ok(['users' => array_map(function ($u) { return ['id' => (int)$u['id'], 'name' => $u['name'], 'photo' => img_url($u['photo'])]; },
        rows("SELECT u.id, u.name, u.photo FROM blocks b JOIN users u ON u.id=b.blocked_id WHERE b.blocker_id=? ORDER BY b.id DESC", [$me['id']]))]);

case 'report':
    $me = auth_user(); $id = inp_int('id'); $reason = pick('report_reason', inp('reason'));
    if (!$id || !$reason || $id === (int)$me['id']) fail('Please choose a reason.');
    q("INSERT INTO reports (reporter_id, reported_id, reason, details) VALUES (?,?,?,?)", [$me['id'], $id, $reason, clean(inp('details', ''), 2000)]);
    if ($reason === CHILD_SAFETY_REASON || $reason === 'Appears to be under 18') child_safety_escalate($id, $me['id'], $reason, clean(inp('details', ''), 2000));
    if (inp_bool('block')) {
        q("INSERT IGNORE INTO blocks (blocker_id, blocked_id) VALUES (?,?)", [$me['id'], $id]);
        q("DELETE FROM matches WHERE user1=? AND user2=?", [min($me['id'], $id), max($me['id'], $id)]);
    }
    ok(['message' => $reason === CHILD_SAFETY_REASON ? 'Thank you. This child-safety report is being treated as urgent and the member’s photos have been hidden while we review it.' : 'Thank you. Our safety team will review this report.']);

case 'unmatch':
    $me = auth_user(); $id = inp_int('id');
    q("DELETE FROM matches WHERE user1=? AND user2=?", [min($me['id'], $id), max($me['id'], $id)]);
    q("UPDATE likes SET type='pass' WHERE from_id=? AND to_id=?", [$me['id'], $id]);
    ok();

case 'matches':
    $me = auth_user(); $id = (int)$me['id'];
    $list = rows("SELECT u.*, m.created_at AS matched_at, (SELECT COUNT(*) FROM messages x WHERE (x.sender_id=u.id AND x.receiver_id=?) OR (x.sender_id=? AND x.receiver_id=u.id)) AS msg_count
        FROM matches m JOIN users u ON u.id = IF(m.user1=?, m.user2, m.user1) WHERE (m.user1=? OR m.user2=?) AND u.status='active' ORDER BY m.id DESC", [$id, $id, $id, $id, $id]);
    ok(['users' => array_map(function ($u) use ($me) { return card($u, $me) + ['matched_at' => iso($u['matched_at']), 'has_messages' => (int)$u['msg_count'] > 0]; }, $list)]);

/* ---- chat ---- */
case 'conversations':
    $me = auth_user(); $id = (int)$me['id'];
    $convs = rows("SELECT u.*, m.body AS last_body, m.created_at AS mtime, m.sender_id AS last_sender, m.flag AS last_flag, m.kind AS last_kind, m.unlock_at AS last_unlock,
        (SELECT COUNT(*) FROM messages x WHERE x.sender_id=u.id AND x.receiver_id=? AND x.is_read=0) AS unread
        FROM (SELECT IF(sender_id=?, receiver_id, sender_id) AS other, MAX(id) AS last_id FROM messages WHERE sender_id=? OR receiver_id=? GROUP BY other) c
        JOIN messages m ON m.id=c.last_id JOIN users u ON u.id=c.other
        WHERE u.status='active' AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=?) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=?)
        ORDER BY m.id DESC LIMIT " . (max(10, min(100, inp_int('limit', 50))) + 1) . " OFFSET " . max(0, inp_int('offset')), [$id, $id, $id, $id, $id, $id]);
    $moreConvs = count($convs) > max(10, min(100, inp_int('limit', 50)));
    if ($moreConvs) array_pop($convs);
    $new = rows("SELECT u.* FROM matches m JOIN users u ON u.id = IF(m.user1=?, m.user2, m.user1)
        WHERE (m.user1=? OR m.user2=?) AND u.status='active' AND NOT EXISTS (SELECT 1 FROM messages x WHERE (x.sender_id=u.id AND x.receiver_id=?) OR (x.sender_id=? AND x.receiver_id=u.id))
        ORDER BY m.id DESC LIMIT 30", [$id, $id, $id, $id, $id]);
    ok(['conversations' => array_map(function ($c) use ($me) {
        return ['user' => card($c, $me), 'last' => ['body' => msg_preview(['body' => $c['last_body'], 'kind' => $c['last_kind'], 'unlock_at' => $c['last_unlock']], $me['id']), 'mine' => (int)$c['last_sender'] === (int)$me['id'], 'ts' => iso($c['mtime']), 'flag' => $c['last_flag']], 'unread' => (int)$c['unread']];
    }, $convs), 'has_more' => $moreConvs, 'new_matches' => array_map(function ($u) use ($me) { return card($u, $me); }, $new)]);

case 'messages':
    $me = auth_user(); $w = inp_int('with'); $after = inp_int('after');
    $o = row("SELECT * FROM users WHERE id=? AND status='active'", [$w]);
    if (!$o || blocked($me['id'], $w)) fail('This conversation is not available.', 404);
    if (q("UPDATE messages SET is_read=1 WHERE sender_id=? AND receiver_id=? AND is_read=0", [$w, $me['id']])->rowCount()) { sync_bump($w, 'read'); sync_bump($me['id'], 'counts'); }
    $before = inp_int('before'); $per = max(20, min(100, inp_int('limit', 50)));
    $ms = $after > 0
        ? rows("SELECT * FROM messages WHERE id>? AND ((sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?)) ORDER BY id ASC LIMIT 300", [$after, $me['id'], $w, $w, $me['id']])
        : rows("SELECT * FROM (SELECT * FROM messages WHERE ((sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?))" . ($before > 0 ? " AND id<" . $before : '') . " ORDER BY id DESC LIMIT " . ($per + 1) . ") t ORDER BY id ASC", [$me['id'], $w, $w, $me['id']]);
    $older = $after <= 0 && count($ms) > $per;
    if ($older) array_shift($ms);
    $res = ['messages' => array_map(function ($m) use ($me) { return msg_json($m, $me['id']); }, $ms), 'has_older' => $older,
        'seen' => (int)val("SELECT COALESCE(MAX(id),0) FROM messages WHERE sender_id=? AND receiver_id=? AND is_read=1", [$me['id'], $w]),
        'status' => last_seen($o), 'online' => online($o)];
    if ($after <= 0 && $before <= 0) $res += ['user' => card($o, $me), 'golden_hours' => golden_hours($me, $o), 'can_message' => can_message($me, $w), 'goodbye' => goodbye_state($me['id'], $w), 'matched' => matched($me['id'], $w), 'revealed' => !$o['soul_first'] || revealed($me['id'], $w), 'msg_privacy' => $o['msg_privacy'], 'messages_left' => messages_left($me)];
    ok($res);

case 'send':
    $me = auth_user(); $to = inp_int('to'); $body = trim((string)inp('body', ''));
    if ($body === '') fail('Write a message first.');
    $body = mb_substr($body, 0, 2000);
    $t = row("SELECT * FROM users WHERE id=? AND status='active'", [$to]);
    if ($t && goodbye_state($me['id'], $to) === 'them') fail($t['name'] . ' said a kind goodbye, so this chat has ended.', 403, ['code' => 'goodbye']);
    if (!$t || !can_message($me, $to)) fail($t && $t['msg_privacy'] === 'matches' ? $t['name'] . ' only accepts messages from matches. Like them — if they like you back, you can chat.' : 'You cannot message this member.', 403, ['code' => 'locked']);
    $left = messages_left($me);
    if ($left === 0) { $fl = (int)setting('free_message_limit', 4);
        fail("You've used your $fl free message" . ($fl === 1 ? '' : 's') . ". Subscribe to Premium for unlimited chats and full matching.", 402, ['code' => 'limit', 'messages_left' => 0]); }
    $hasConv = val("SELECT 1 FROM messages WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?) LIMIT 1", [$me['id'], $to, $to, $me['id']]);
    $lim = (int)setting('free_daily_new_chats', 20);
    if (!$hasConv && !premium($me) && !matched($me['id'], $to) && $lim > 0 && new_chats_today($me['id']) >= $lim)
        fail("You've started $lim new chats today. Go Premium to start unlimited new chats, or keep talking with your matches.", 429, ['code' => 'limit']);
    $flag = scan_message($body);
    if ($flag === 'blocked') fail('Keep it respectful — explicit messages are not allowed on ' . site() . '.', 422, ['code' => 'explicit']);
    if ($sh = shield_check($me, $body, 'chat', $to)) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    $firstUnread = !val("SELECT 1 FROM messages WHERE sender_id=? AND receiver_id=? AND is_read=0", [$me['id'], $to]);
    $days = inp_int('capsule_days');
    $unlock = in_array($days, [1, 3, 7, 30, 365], true) ? gmdate('Y-m-d H:i:s', time() + $days * 86400) : null;
    $rt = inp_int('reply_to');
    if ($rt && !val("SELECT 1 FROM messages WHERE id=? AND deleted=0 AND ((sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?))", [$rt, $me['id'], $to, $to, $me['id']])) $rt = 0;
    q("INSERT INTO messages (sender_id, receiver_id, body, flag, kind, unlock_at, reply_to) VALUES (?,?,?,?,?,?,?)", [$me['id'], $to, $body, $flag, $unlock ? 'capsule' : null, $unlock, $rt ?: null]);
    $newId = (int)db()->lastInsertId(); // read before sync_bump inserts its own row
    goodbye_undo($me['id'], $to);
    sync_bump([$me['id'], $to], 'message');
    $m = row("SELECT * FROM messages WHERE id=?", [$newId]);
    push_user($to, $unlock ? '⏳ ' . $me['name'] . ' sent you a time capsule' : $me['name'], $unlock ? 'It opens in ' . $days . ' day' . ($days === 1 ? '' : 's') . '. No peeking!' : ($flag ? 'New message' : mb_substr($body, 0, 140)),
        ['type' => 'message', 'from' => (string)$me['id']]);
    if ($firstUnread && $t['email_notify'] && !online($t)) send_mail($t['email'], $me['name'] . ' sent you a message on ' . site(), '<p>Hi ' . htmlspecialchars($t['name']) . ',</p><p>You have a new message from <b>' . htmlspecialchars($me['name']) . '</b>. Open the app to reply.</p>', $t['id']);
    ok(['message' => msg_json($m, $me['id']), 'messages_left' => $left < 0 ? -1 : max(0, $left - 1)]);

/* ---- Golden Hour calls and kind goodbyes ---- */
case 'date/slots':
    $me = auth_user(); $o = row("SELECT * FROM users WHERE id=? AND status='active'", [inp_int('with')]);
    if (!$o || !can_message($me, $o['id'])) fail('You cannot message this member.', 403, ['code' => 'locked']);
    list($ta, $tb) = date_tzs($me, $o);
    ok(['slots' => array_map(function ($ts) { return gmdate('Y-m-d\TH:i:s\Z', $ts); }, date_slots($me, $o)), 'their_tz' => $tb, 'my_tz' => $ta]);

case 'date/propose':
    $me = auth_user(); $o = row("SELECT * FROM users WHERE id=? AND status='active'", [inp_int('to')]);
    if (!$o) fail('This member is no longer available.', 404);
    $r = messages_left($me) === 0 ? ['error' => "You've used your free messages. Subscribe to Premium for unlimited chats and full matching.", 'limit' => true]
        : date_propose($me, $o, (int)strtotime((string)inp('at', '')), (string)inp('type', 'voice'));
    if (isset($r['error'])) fail($r['error'], !empty($r['limit']) ? 402 : 409, !empty($r['limit']) ? ['code' => 'call_premium'] : []);
    ok(['message' => msg_json(row("SELECT * FROM messages WHERE id=?", [$r['id']]), $me['id']), 'messages_left' => messages_left($me)]);

case 'date/answer':
    $me = auth_user(); $op = (string)inp('op');
    if (!in_array($op, ['accept', 'decline', 'cancel'], true)) fail('Unknown action.');
    $err = date_answer($me, inp_int('id'), $op);
    if ($err !== '') fail($err, 409);
    ok(['date' => date_json(row("SELECT * FROM call_dates WHERE id=?", [inp_int('id')]), $me['id'])]);

case 'goodbye':
    $me = auth_user(); $r = goodbye_say($me, inp_int('id'), inp_int('text', -1));
    if (isset($r['error'])) fail($r['error'], 409);
    ok(['message' => msg_json(row("SELECT * FROM messages WHERE id=?", [$r['id']]), $me['id'])]);

case 'message/react':
    // one emoji per person per message; empty emoji removes it
    $me = auth_user(); $m = row("SELECT * FROM messages WHERE id=?", [inp_int('id')]);
    if (!$m || ((int)$m['sender_id'] !== (int)$me['id'] && (int)$m['receiver_id'] !== (int)$me['id']) || $m['deleted']) fail('Message not found.', 404);
    $e = (string)inp('emoji', '');
    if ($e !== '' && !in_array($e, ['❤️', '😂', '😮', '😢', '👍', '🔥', '😍'], true)) fail('Pick one of the reactions.');
    $col = (int)$m['sender_id'] === (int)$me['id'] ? 'react_s' : 'react_r';
    q("UPDATE messages SET $col=? WHERE id=?", [$e === '' ? null : $e, $m['id']]);
    sync_bump([$m['sender_id'], $m['receiver_id']], 'msgedit');
    $other = (int)$m['sender_id'] === (int)$me['id'] ? (int)$m['receiver_id'] : (int)$m['sender_id'];
    if ($e !== '' && $col === 'react_r') push_user($other, $me['name'], $e . ' reacted to your message: ' . mb_substr((string)$m['body'], 0, 60), ['type' => 'message', 'from' => (string)$me['id']]);
    ok(['message' => msg_json(row("SELECT * FROM messages WHERE id=?", [$m['id']]), $me['id'])]);

case 'message/delete':
    // "Delete for everyone": your own messages, within 24 hours
    $me = auth_user(); $m = row("SELECT * FROM messages WHERE id=? AND sender_id=?", [inp_int('id'), $me['id']]);
    if (!$m) fail('Message not found.', 404);
    if (in_array($m['kind'], ['call', 'duel', 'date', 'goodbye'], true)) fail('This message cannot be deleted.');
    if (strtotime($m['created_at']) < time() - 86400) fail('Messages can be deleted for everyone within 24 hours.', 409, ['code' => 'too_old']);
    q("UPDATE messages SET deleted=1, body='', react_s=NULL, react_r=NULL WHERE id=?", [$m['id']]);
    sync_bump([$m['sender_id'], $m['receiver_id']], 'msgedit');
    ok(['message' => msg_json(row("SELECT * FROM messages WHERE id=?", [$m['id']]), $me['id'])]);

/* ---- likes, visitors, favorites ---- */
case 'likes':
    $me = auth_user(); $id = (int)$me['id']; $prem = premium($me);
    $tab = in_array(inp('tab'), ['likes', 'visitors', 'favorites', 'sent'], true) ? inp('tab') : 'likes';
    $ex = " AND u.status='active' AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=$id) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=$id)";
    if ($tab === 'likes') $list = rows("SELECT u.*, l.type AS ltype, l.note AS lnote, l.created_at AS at FROM likes l JOIN users u ON u.id=l.from_id WHERE l.to_id=? AND l.type<>'pass' AND l.from_id NOT IN (SELECT to_id FROM likes WHERE from_id=?) $ex ORDER BY l.created_at DESC LIMIT 150", [$id, $id]);
    elseif ($tab === 'visitors') $list = rows("SELECT u.*, v.created_at AS at FROM visits v JOIN users u ON u.id=v.visitor_id WHERE v.visited_id=? $ex ORDER BY v.created_at DESC LIMIT 150", [$id]);
    elseif ($tab === 'favorites') $list = rows("SELECT u.*, f.created_at AS at FROM favorites f JOIN users u ON u.id=f.fav_id WHERE f.user_id=? $ex ORDER BY f.id DESC LIMIT 150", [$id]);
    else $list = rows("SELECT u.*, l.type AS ltype, l.created_at AS at FROM likes l JOIN users u ON u.id=l.to_id WHERE l.from_id=? AND l.type<>'pass' $ex ORDER BY l.created_at DESC LIMIT 150", [$id]);
    $gated = !$prem && in_array($tab, ['likes', 'visitors'], true);
    ok(['tab' => $tab, 'gated' => $gated, 'count' => count($list), 'users' => array_map(function ($u) use ($me, $gated) {
        $c = $gated ? gated_card($u) : card($u, $me);
        return $c + ['type' => $u['ltype'] ?? null, 'note' => $gated ? null : ($u['lnote'] ?? null), 'at' => iso($u['at'])];
    }, $list)]);

case 'notifications':
    $me = auth_user(); $prem = premium($me);
    $list = rows("SELECT n.*, u.id AS uid, u.name, u.photo, u.soul_first, u.status AS ustatus FROM notifications n LEFT JOIN users u ON u.id=n.from_id WHERE n.user_id=? ORDER BY n.id DESC LIMIT 100", [$me['id']]);
    if (q("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0", [$me['id']])->rowCount()) sync_bump($me['id'], 'counts');
    $out = [];
    foreach ($list as $n) {
        $hidden = !$prem && in_array($n['type'], ['like', 'superlike', 'visit', 'spark'], true);
        $who = $hidden ? 'Someone' : ($n['name'] ?: 'A member');
        $texts = ['like' => "$who liked you", 'superlike' => "$who Super Liked you! ⭐", 'match' => "You matched with $who! Say hello 👋", 'visit' => "$who viewed your profile",
            'spark' => "$who replied to your Spark: “" . $n['data'] . "”",
            'automatch' => "📍 Auto-match! You and " . ($n['name'] ?: 'a member') . " are " . $n['data'] . " apart and fit each other's preferences. Say hello!", 'premium' => 'Your Premium is active (' . $n['data'] . ' added). Enjoy!',
            'payment_rejected' => 'Your payment (ref ' . $n['data'] . ') could not be confirmed.', 'verified' => 'Congratulations — your profile is now verified! ✔',
            'verification_rejected' => 'Your verification selfie was not approved. Please try again.', 'photo_approved' => 'Your photo was approved and is now visible.',
            'photo_rejected' => 'A photo you uploaded was removed because it broke our photo rules.', 'system' => (string)$n['data'], 'admin_payment' => "New payment from $who: " . $n['data'],
            'date' => $n['type'] === 'date' ? implode(' · ', date_note($n['data'], $who, $me['tz_offset'])) : '', 'goodbye' => "💚 $who said a kind goodbye",
            'capsule' => "⏳ A time capsule from $who just opened. Read it now!", 'duel' => "⚔️ $who challenged you to This or That. Play now!",
            'duel_done' => "⚔️ Your This or That results with $who are ready!", 'follow' => "$who started following you 👋", 'purchase' => '✅ Your purchase is ready: ' . $n['data'] . '.', 'gift' => "🎁 $who sent you " . $n['data'] . '!'];
        $out[] = ['id' => (int)$n['id'], 'type' => $n['type'], 'text' => $texts[$n['type']] ?? (string)$n['data'], 'read' => (bool)$n['is_read'], 'ts' => iso($n['created_at']),
            'gated' => $hidden, 'user_id' => (!$hidden && $n['uid'] && $n['ustatus'] === 'active') ? (int)$n['uid'] : null,
            'photo' => (!$hidden && $n['photo'] && !$n['soul_first']) ? img_url($n['photo']) : null, 'name' => $hidden ? null : $n['name']];
    }
    ok(['notifications' => $out]);

/* ---- Daily Spark ---- */
case 'spark':
    $me = auth_user(false);
    list($d, $qn) = spark_today();
    if (!$me) ok(['date' => $d, 'question' => $qn, 'my_answer' => null, 'total' => (int)val("SELECT COUNT(*) FROM spark_answers WHERE qdate=?", [$d]), 'answers' => [], 'locked' => true, 'guest' => true]);
    $id = (int)$me['id'];
    $mine = val("SELECT answer FROM spark_answers WHERE user_id=? AND qdate=?", [$id, $d]);
    $base = "FROM spark_answers s JOIN users u ON u.id=s.user_id WHERE s.qdate=? AND u.dob IS NOT NULL" . excl_sql($id) . gender_sql($me) . incog_sql($id);
    $total = (int)val("SELECT COUNT(*) $base", [$d]);
    $answers = [];
    if ($mine) {
        $page = max(1, inp_int('page', 1));
        $list = rows("SELECT u.*, s.id AS sid, s.answer, s.created_at AS sat $base ORDER BY s.id DESC LIMIT 30 OFFSET " . (($page - 1) * 30), [$d]);
        foreach ($list as $u) $answers[] = ['id' => (int)$u['sid'], 'answer' => $u['answer'], 'ts' => iso($u['sat']), 'user' => card($u, $me),
            'liked' => (bool)val("SELECT 1 FROM likes WHERE from_id=? AND to_id=? AND type<>'pass'", [$id, $u['id']])];
    }
    ok(['date' => $d, 'question' => $qn, 'my_answer' => $mine ?: null, 'total' => $total, 'answers' => $answers, 'locked' => !$mine]);

case 'spark/answer':
    $me = auth_user(); $a = clean(inp('answer', ''), 300);
    if (mb_strlen($a) < 2) fail('Write a short answer first.');
    if (scan_message($a) === 'blocked') fail('Keep it respectful — explicit content is not allowed.');
    if ($sh = shield_check($me, $a, 'spark')) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    list($d,) = spark_today();
    q("INSERT INTO spark_answers (user_id, qdate, answer) VALUES (?,?,?) ON DUPLICATE KEY UPDATE answer=VALUES(answer)", [$me['id'], $d, $a]);
    ok(['message' => 'Your Spark is live! 24 hours to make an impression ✨']);

case 'spark/react':
    $me = auth_user();
    $s = row("SELECT * FROM spark_answers WHERE id=?", [inp_int('answer_id')]);
    if (!$s) fail('That Spark is no longer available.');
    $note = clean(inp('note', ''), 200);
    if (mb_strlen($note) < 1) fail('Write a short reply.');
    if (scan_message($note) === 'blocked') fail('Keep it respectful — explicit content is not allowed.');
    if ($sh = shield_check($me, $note, 'chat', (int)$s['user_id'])) fail($sh['msg'], 422, ['code' => 'shield', 'reason' => $sh['reason']]);
    ok(do_like($me, (int)$s['user_id'], 'like', $note));

/* ---- Safe Date ---- */
case 'dates':
    $me = auth_user();
    ok(['dates' => array_map(function ($d) { return ['id' => (int)$d['id'], 'with_id' => $d['with_id'] ? (int)$d['with_id'] : null, 'with_name' => $d['with_name'], 'place' => $d['place'],
        'starts_at' => iso($d['starts_at']), 'contact_name' => $d['contact_name'], 'contact_phone' => $d['contact_phone'], 'status' => $d['status'], 'checked_in_at' => iso($d['checked_in_at'])]; },
        rows("SELECT * FROM safe_dates WHERE user_id=? ORDER BY starts_at DESC LIMIT 50", [$me['id']]))]);

case 'dates/create':
    $me = auth_user();
    $place = clean(inp('place', ''), 160); $starts = (string)inp('starts_at', '');
    $ts = strtotime($starts);
    if (mb_strlen($place) < 2 || !$ts) fail('Add the place and time of your date.');
    $wid = inp_int('with_id'); $wname = clean(inp('with_name', ''), 80);
    if ($wid && ($o = row("SELECT name FROM users WHERE id=?", [$wid]))) $wname = $o['name'];
    q("INSERT INTO safe_dates (user_id, with_id, with_name, place, starts_at, contact_name, contact_phone) VALUES (?,?,?,?,?,?,?)",
        [$me['id'], $wid ?: null, $wname, $place, gmdate('Y-m-d H:i:s', $ts), clean(inp('contact_name', ''), 80), clean(inp('contact_phone', ''), 40)]);
    ok(['id' => (int)db()->lastInsertId(), 'message' => 'Date plan saved.']);

case 'dates/checkin':
    $me = auth_user();
    q("UPDATE safe_dates SET status='safe', checked_in_at=NOW() WHERE id=? AND user_id=?", [inp_int('id'), $me['id']]);
    ok(['message' => "Glad you're safe! 💚"]);

case 'dates/delete':
    $me = auth_user(); q("DELETE FROM safe_dates WHERE id=? AND user_id=?", [inp_int('id'), $me['id']]); ok();

/* ---- Premium ---- */
case 'premium':
    // Plans are visible to everyone (guests too), so people know exactly what they pay for.
    $me = auth_user(false) ?: ['id' => 0, 'premium_until' => null, 'boost_until' => null];
    $T = function ($s) { return $s; };
    ok(['premium' => premium($me), 'premium_until' => iso($me['premium_until']), 'boost_until' => iso($me['boost_until']),
        'billing' => 'google_play', 'package' => GOOGLE_PLAY_PACKAGE,
        'plans' => array_map(function ($p) use ($T) { return ['id' => (int)$p['id'], 'name' => $T($p['name']), 'days' => (int)$p['days'], 'price' => (float)$p['price'], 'currency' => $p['currency'], 'product_id' => $p['google_product_id'], 'features' => array_map($T, array_values(array_filter(array_map('trim', explode("\n", (string)$p['features'])))))]; },
            rows("SELECT * FROM plans WHERE active=1 ORDER BY sort, price")),
        'methods' => array_values(array_filter(array_map('trim', explode(',', setting('payment_methods', 'Mobile Money'))))),
        'instructions' => setting('payment_instructions'),
        'shop' => array_values(array_map(function ($it) use ($T) { $it['name'] = $T($it['name']); $it['desc'] = $T($it['desc']); return $it; }, shop_items())),
        'payments' => array_map(function ($p) { $it = $p['item'] ? (shop_items()[$p['item']]['name'] ?? $p['item']) : null; return ['id' => (int)$p['id'], 'plan' => $it ?: $p['plan_name'], 'amount' => (float)$p['amount'], 'currency' => $p['currency'], 'method' => $p['method'], 'reference' => $p['reference'], 'status' => $p['status'], 'ts' => iso($p['created_at'])]; },
            $me['id'] ? rows("SELECT p.*, pl.name AS plan_name FROM payments p LEFT JOIN plans pl ON pl.id=p.plan_id WHERE p.user_id=? ORDER BY p.id DESC LIMIT 20", [$me['id']]) : [])]);

case 'premium/pay':
    $me = auth_user();
    $p = row("SELECT * FROM plans WHERE id=? AND active=1", [inp_int('plan_id')]);
    $method = clean(inp('method', ''), 60); $ref = clean(inp('reference', ''), 120);
    if (!$p || $method === '' || mb_strlen($ref) < 4) fail('Choose a plan, a payment method and enter your transaction reference.');
    if (val("SELECT 1 FROM payments WHERE reference=? AND status<>'rejected'", [$ref])) fail('This transaction reference was already submitted.');
    q("INSERT INTO payments (user_id, plan_id, amount, currency, method, reference) VALUES (?,?,?,?,?,?)", [$me['id'], $p['id'], $p['price'], $p['currency'], $method, $ref]);
    foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'admin_payment', $me['id'], $p['name'] . ' — ' . $p['currency'] . ' ' . $p['price']);
    ok(['message' => 'Payment submitted! Premium will be activated as soon as it is confirmed.']);

case 'premium/google':
    $me = auth_user();
    $pid = clean(inp('product_id', ''), 100); $tok = trim((string)inp('purchase_token', ''));
    if ($pid === '' || strlen($tok) < 10 || strlen($tok) > 4000) fail('Missing Google Play purchase details.');
    list($st, $msg) = gp_sync($me['id'], $pid, $tok, clean(inp('order_id', ''), 120));
    if ($st === 'invalid') fail($msg, 422, ['code' => 'invalid_purchase']);
    ok(['status' => $st, 'message' => $msg, 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$me['id']]))]);

case 'shop':
    // Extras: Verified badge, Boosts, Super Likes, message packs.
    $me = auth_user(false);
    $items = array_values(shop_items());
    ok(['items' => $items, 'credits' => $me ? ['boosts' => (int)$me['credit_boosts'], 'supers' => (int)$me['credit_supers'], 'messages' => (int)$me['credit_messages']] : null,
        'verified' => $me ? (bool)$me['is_verified'] : false, 'verify_paid' => $me ? (bool)$me['verify_paid'] : false, 'verify_allowed' => $me ? verify_allowed($me) : false,
        'premium' => $me ? premium($me) : false, 'boost_until' => $me ? iso($me['boost_until']) : null]);

case 'gifts':
    // Gifts you can send, coin packs (Google Play products), rewards for gift points, and your wallet.
    $me = auth_user(false);
    $act = function ($x) { return !empty($x['active']); };
    ok(['gifts' => array_values(array_filter(gift_types(), $act)), 'packs' => array_values(coin_packs()), 'rewards' => array_values(array_filter(gift_rewards(), $act)),
        'share' => gift_share(), 'badges' => ['bronze' => (int)setting('gift_badge_bronze', '1000'), 'silver' => (int)setting('gift_badge_silver', '10000'), 'gold' => (int)setting('gift_badge_gold', '50000')],
        'wallet' => $me ? wallet_json($me) : null]);

case 'gifts/send':
    // A gift during a connected video/voice call (to the other person) or a live stream (viewer → host). Paid with coins.
    $me = auth_user();
    $to = inp_int('to'); $key = clean(inp('gift', ''), 16); $ctx = inp('context', '') === 'live' ? 'live' : 'call'; $ref = inp_int('ref');
    $g = gift_types()[$key] ?? null;
    if (!$g || !$g['active']) fail('This gift is not available.', 422, ['code' => 'invalid_gift']);
    if ($to === (int)$me['id']) fail('You cannot send a gift to yourself.', 422);
    $l = null;
    if ($ctx === 'call') {
        $c = row("SELECT * FROM calls WHERE id=?", [$ref]);
        $both = $c ? [(int)$c['caller_id'], (int)$c['callee_id']] : [];
        if (!$c || $c['status'] !== 'accepted' || !in_array((int)$me['id'], $both, true) || !in_array($to, $both, true)) fail('Gifts can be sent while the call is connected.', 409, ['code' => 'not_in_call']);
    } else {
        $l = row("SELECT * FROM lives WHERE id=?", [$ref]);
        if (!$l || $l['status'] !== 'live' || (int)$l['host_id'] !== $to) fail('This live has ended.', 409, ['code' => 'live_over']);
        if (!val("SELECT 1 FROM live_viewers WHERE live_id=? AND user_id=? AND left_at IS NULL", [$l['id'], $me['id']])) fail('Join the live first.', 409);
    }
    $t = row("SELECT id, name, status FROM users WHERE id=?", [$to]);
    if (!$t || $t['status'] !== 'active' || blocked($me['id'], $to)) fail('This member cannot receive gifts.', 409);
    if ((int)val("SELECT COUNT(*) FROM gifts WHERE from_id=? AND created_at > NOW() - INTERVAL 10 SECOND", [$me['id']]) >= 8) fail('Slow down a little 🙂', 429, ['code' => 'slow']);
    $points = max(1, (int)floor($g['coins'] * gift_share() / 100));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // coins leave the sender only if there are enough (no going below zero, even with two taps at once)
        if (!q("UPDATE users SET coins=coins-?, gifts_sent=gifts_sent+? WHERE id=? AND coins>=?", [$g['coins'], $g['coins'], $me['id'], $g['coins']])->rowCount()) {
            $pdo->rollBack();
            fail('You need more coins for this gift.', 402, ['code' => 'no_coins', 'coins' => (int)val("SELECT coins FROM users WHERE id=?", [$me['id']])]);
        }
        q("UPDATE users SET gift_points=gift_points+?, gift_points_total=gift_points_total+? WHERE id=?", [$points, $points, $to]);
        q("INSERT INTO gifts (from_id, to_id, gift, coins, points, context, ref_id) VALUES (?,?,?,?,?,?,?)", [$me['id'], $to, $key, $g['coins'], $points, $ctx, $ref]);
        coin_log($me['id'], 'gift_sent', -$g['coins'], 0, $key . ':' . $to);
        coin_log($to, 'gift_recv', 0, $points, $key . ':' . $me['id']);
        if ($ctx === 'live') q("UPDATE lives SET gift_coins=gift_coins+? WHERE id=?", [$g['coins'], $ref]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $info = ['gift' => $key, 'emoji' => $g['emoji'], 'name' => $g['name'], 'coins' => $g['coins'], 'points' => $points, 'from' => (int)$me['id'], 'from_name' => $me['name'], 'to' => $to];
    $cj = null;
    if ($ctx === 'call') {
        q("INSERT INTO call_signals (call_id, from_id, kind, payload) VALUES (?,?,?,?)", [$ref, $me['id'], 'gift', json_encode($info, JSON_UNESCAPED_UNICODE)]);
    } else {
        q("INSERT INTO live_comments (live_id, user_id, kind, body, gift) VALUES (?,?,?,?,?)", [$ref, $me['id'], 'gift', 'sent ' . $g['emoji'] . ' ' . $g['name'], $key]);
        $cj = live_comment_json(row("SELECT c.*, u.name, u.photo, u.highlight_until, u.gift_points_total FROM live_comments c JOIN users u ON u.id=c.user_id WHERE c.id=?", [db()->lastInsertId()]));
        if (($l['mode'] ?? '') === 'sfu') lk_send($ref, ['t' => 'c', 'c' => $cj]);
    }
    notify($to, 'gift', $me['id'], $g['emoji'] . ' ' . $g['name']);
    ok(['gift' => $info, 'comment' => $cj, 'wallet' => wallet_json(row("SELECT * FROM users WHERE id=?", [$me['id']]))]);

case 'gifts/redeem':
    // Spend gift points on a reward (boost, super likes, messages, Premium days, frame, spotlight, highlight).
    $me = auth_user();
    list($okR, $msg) = gift_redeem((int)$me['id'], clean(inp('reward', ''), 20));
    if (!$okR) fail($msg, 402, ['code' => 'no_points']);
    $u = row("SELECT * FROM users WHERE id=?", [$me['id']]);
    ok(['message' => $msg, 'wallet' => wallet_json($u), 'user' => me_json($u)]);

case 'gifts/history':
    // Coins bought and spent, gifts sent and received, rewards — newest first, 30 at a time (?before=<id>).
    $me = auth_user();
    $before = inp_int('before');
    $list = rows("SELECT * FROM coin_log WHERE user_id=?" . ($before > 0 ? " AND id<" . $before : '') . " ORDER BY id DESC LIMIT 31", [$me['id']]);
    $more = count($list) > 30; if ($more) array_pop($list);
    $types = gift_types(); $rw = gift_rewards(); $ids = [];
    foreach ($list as $r) if (preg_match('/^[a-z]+:(\d+)$/', $r['ref'], $m)) $ids[] = (int)$m[1];
    $names = [];
    if ($ids) foreach (rows("SELECT id, name, photo FROM users WHERE id IN (" . implode(',', array_unique($ids)) . ")") as $u) $names[(int)$u['id']] = $u;
    ok(['items' => array_map(function ($r) use ($types, $rw, $names) {
        $o = ['id' => (int)$r['id'], 'kind' => $r['kind'], 'coins' => (int)$r['coins'], 'points' => (int)$r['points'], 'ts' => iso($r['created_at'])];
        if (preg_match('/^([a-z]+):(\d+)$/', $r['ref'], $m) && isset($types[$m[1]])) {
            $o['gift'] = ['emoji' => $types[$m[1]]['emoji'], 'name' => $types[$m[1]]['name']];
            $u = $names[(int)$m[2]] ?? null; $o['user'] = $u ? ['id' => (int)$u['id'], 'name' => $u['name'], 'photo' => img_url($u['photo'])] : null;
        } elseif ($r['kind'] === 'redeem' && isset($rw[$r['ref']])) $o['reward'] = ['emoji' => $rw[$r['ref']]['emoji'], 'name' => $rw[$r['ref']]['name']];
        elseif ($r['kind'] === 'buy') $o['note'] = number_format((int)$r['coins']) . ' coins';
        else $o['note'] = $r['ref'];
        return $o;
    }, $list), 'has_more' => $more]);

case 'shop/google':
    // A one-time Google Play purchase: verify with Google, add the extra once, then consume it so it can be bought again.
    $me = auth_user();
    $pid = clean(inp('product_id', ''), 100); $tok = trim((string)inp('purchase_token', '')); $order = clean(inp('order_id', ''), 120);
    $it = shop_item_by_product($pid) ?: coin_pack_by_product($pid);
    if (!$it || strlen($tok) < 10 || strlen($tok) > 4000) fail('Unknown purchase.', 422, ['code' => 'invalid_purchase']);
    $th = hash('sha256', $tok);
    $gp = row("SELECT * FROM google_purchases WHERE token_hash=?", [$th]);
    if ($gp && (int)$gp['user_id'] !== (int)$me['id']) fail('This Google Play purchase is linked to another account.', 422, ['code' => 'invalid_purchase']);
    if ($gp && $gp['state'] === 'granted') ok(['status' => 'granted', 'message' => $it['name'] . ' is already on your account.', 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$me['id']]))]);
    if (!gp_configured()) {
        if (!$gp) {
            q("INSERT INTO google_purchases (user_id, token_hash, purchase_token, product_id, order_id, state, updated_at) VALUES (?,?,?,?,?,'unverified',NOW())", [$me['id'], $th, $tok, $pid, $order ?: null]);
            q("INSERT INTO payments (user_id, plan_id, amount, currency, method, reference, item) VALUES (?,0,?,?,'Google Play',?,?)", [$me['id'], $it['price'], $it['currency'], $order ?: substr($tok, 0, 40), $it['key']]);
            foreach (rows("SELECT id FROM users WHERE role='admin'") as $ad) notify($ad['id'], 'admin_payment', $me['id'], 'Google Play: ' . $it['name']);
        }
        ok(['status' => 'pending', 'message' => 'Thank you! ' . $it['name'] . ' will be added as soon as we confirm the payment.', 'user' => me_json($me)]);
    }
    $base = GP_API_BASE . '/applications/' . rawurlencode(GOOGLE_PLAY_PACKAGE) . '/purchases/products/' . rawurlencode($pid) . '/tokens/' . rawurlencode($tok);
    try { list($code, $r) = http_req('GET', $base, ['Authorization: Bearer ' . gp_access_token()]); } catch (Throwable $e) { fail('Could not reach Google Play. Please try again.', 502); }
    if ($code !== 200 || !is_array($r)) { error_log('ZAVENTRA GP product ' . $code . ' ' . json_encode($r)); fail('Google Play could not confirm this purchase. Please try again.', 422, ['code' => 'invalid_purchase']); }
    $ps = (int)($r['purchaseState'] ?? -1);
    if ($ps === 2) ok(['status' => 'pending', 'message' => 'Payment pending — ' . $it['name'] . ' will be added when Google Play confirms it.', 'user' => me_json($me)]);
    if ($ps !== 0) fail('This Google Play purchase was cancelled or refunded.', 422, ['code' => 'invalid_purchase']);
    $order = (string)($r['orderId'] ?? $order);
    // Credit exactly once per purchase token, even if the app reports it twice.
    $st = $gp ? q("UPDATE google_purchases SET state='granted', order_id=?, updated_at=NOW() WHERE id=? AND state<>'granted'", [$order ?: null, $gp['id']])
              : q("INSERT IGNORE INTO google_purchases (user_id, token_hash, purchase_token, product_id, order_id, state, updated_at) VALUES (?,?,?,?,?,'granted',NOW())", [$me['id'], $th, $tok, $pid, $order ?: null]);
    if ($st->rowCount() === 1) {
        shop_grant($me['id'], $it['key']);
        $ref = $order ?: substr($tok, 0, 40);
        if (!q("UPDATE payments SET status='approved', reviewed_at=NOW() WHERE user_id=? AND item=? AND method='Google Play' AND status='pending' AND reference=?", [$me['id'], $it['key'], $ref])->rowCount())
            q("INSERT INTO payments (user_id, plan_id, amount, currency, method, reference, status, reviewed_at, item) VALUES (?,0,?,?,'Google Play',?,'approved',NOW(),?)", [$me['id'], $it['price'], $it['currency'], $ref, $it['key']]);
    }
    try {
        http_req('POST', $base . ($it['consumable'] ? ':consume' : ':acknowledge'), ['Authorization: Bearer ' . gp_access_token(), 'Content-Type: application/json'], '{}');
    } catch (Throwable $e) { error_log('ZAVENTRA GP consume: ' . $e->getMessage()); }
    ok(['status' => 'granted', 'message' => $it['name'] . ' added to your account! ✅', 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$me['id']]))]);

case 'google/rtdn':
    // Google Play Real-time developer notifications (Pub/Sub push). URL: api.php?r=google/rtdn&key=GOOGLE_RTDN_KEY
    if (GOOGLE_RTDN_KEY === '' || !hash_equals(GOOGLE_RTDN_KEY, (string)($_GET['key'] ?? ''))) fail('Forbidden', 403);
    $msg = inp('message', []);
    $data = is_array($msg) ? json_decode((string)base64_decode((string)($msg['data'] ?? '')), true) : null;
    $sn = is_array($data) ? ($data['subscriptionNotification'] ?? null) : null;
    if (is_array($sn) && !empty($sn['purchaseToken'])) {
        $gp = row("SELECT * FROM google_purchases WHERE token_hash=?", [hash('sha256', $sn['purchaseToken'])]);
        if ($gp) { try { gp_sync($gp['user_id'], (string)($sn['subscriptionId'] ?? $gp['product_id']), $sn['purchaseToken']); } catch (Throwable $e) { error_log('ZAVENTRA RTDN: ' . $e->getMessage()); } }
    }
    ok();

case 'boost':
    $me = auth_user();
    list($bok, $bmsg) = use_boost($me);
    if (!$bok) fail($bmsg, 402, ['code' => 'boost']);
    ok(['message' => $bmsg, 'user' => me_json(row("SELECT * FROM users WHERE id=?", [$me['id']]))]);

default:
    fail('Unknown endpoint.', 404);
}
