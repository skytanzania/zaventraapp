<?php
/* =====================================================================
 *  ZAVENTRA ADMIN — admin.php
 *  Put it next to index.php, api.php and config.php. It uses index.php as its engine (database, helpers and
 *  the same admin actions as the website), so every change here behaves exactly like the rest of ZAVENTRA.
 *  Only members with the admin role can sign in. Every action is written to the admin log.
 * ===================================================================== */
define('ZV_LIB', true);
require __DIR__ . '/index.php';
define('ADMIN_VERSION', '1.0.0');
header('Cache-Control: no-store');

// admin log table (created once)
if (setting('admin_log_rev') !== '1') {
    q("CREATE TABLE IF NOT EXISTS admin_log (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id INT UNSIGNED NOT NULL, action VARCHAR(40) NOT NULL,
        target VARCHAR(60) NULL, details VARCHAR(500) NULL, ip VARCHAR(45) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY k_al_created (created_at), KEY k_al_admin (admin_id))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    q("REPLACE INTO settings (k, v) VALUES ('admin_log_rev', '1')");
}

/* ---------------- helpers ---------------- */
function A($tab = 'dashboard', $p = []) { return 'admin.php?' . http_build_query(['tab' => $tab] + $p); }
function cfg($k, $d = '') { return defined($k) ? constant($k) : $d; }
function alog($action, $target = null, $details = '')
{
    $u = me();
    if (!$u) return;
    q("INSERT INTO admin_log (admin_id, action, target, details, ip) VALUES (?,?,?,?,?)", [$u['id'], mb_substr($action, 0, 40), $target === null ? null : mb_substr((string)$target, 0, 60), mb_substr((string)$details, 0, 500), ip()]);
}
function n($x) { return number_format((float)$x); }
function money($x) { return number_format((float)$x, 2); }
function abtn($action, $id, $op, $label, $cls = '', $confirm = '', $extra = '')
{
    return '<form method="post" class="inline"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="' . (int)$id . '">'
        . ($op !== '' ? '<input type="hidden" name="op" value="' . e($op) . '">' : '') . $extra . '<button class="b ' . $cls . '">' . $label . '</button></form>';
}
/* Safety snapshots of one report (or of one member): placeholders that load the picture only when clicked. */
function ev_kind($k) { return ['nsfw' => 'sexual content', 'KNOWN_IMAGE' => 'known nudity picture', 'FEMALE_BREAST_EXPOSED' => 'exposed breasts', 'FEMALE_GENITALIA_EXPOSED' => 'exposed genitals', 'MALE_GENITALIA_EXPOSED' => 'exposed genitals',
    'BUTTOCKS_EXPOSED' => 'exposed buttocks', 'ANUS_EXPOSED' => 'exposed anus', 'BELLY_EXPOSED' => 'exposed stomach', 'MALE_BREAST_EXPOSED' => 'bare chest'][$k] ?? 'nudity'; }
function evidence_strip($list, $reportId = 0, $userId = 0)
{
    if (!$list) return '';
    $c = count($list);
    $h = '<div class="ev"><div class="evh"><i class="fa-solid fa-camera"></i> <b>' . $c . ' safety snapshot' . ($c === 1 ? '' : 's') . '</b> <span class="muted small">hidden until you click · from the app that saw it</span></div><div class="evs">';
    foreach ($list as $e) {
        $t = ev_kind($e['kind']) . ($e['score'] !== null ? ' · score ' . number_format((float)$e['score'], 2) : '') . ' · ' . ($e['source'] === 'live' ? 'live #' : 'call #') . (int)$e['ref_id'] . ' · ' . date('M j, H:i', strtotime($e['created_at']));
        $h .= '<button type="button" class="evt" data-src="' . e('admin.php?evidence=' . (int)$e['id'] . '&t=' . csrf()) . '" title="' . e($t) . '"><span><i class="fa-solid fa-eye-slash"></i>Click to view</span><small>' . e($t) . '</small></button>';
    }
    $h .= '</div><p class="small evn"><i class="fa-solid fa-triangle-exclamation"></i> If the person may be under 18, do not download or share these pictures. Ban the account, report it to the police, then delete the snapshots.</p>'
        . abtn('evidence_delete', $reportId ?: $userId, $reportId ? 'report' : 'user', '<i class="fa-solid fa-trash"></i> Delete ' . ($c === 1 ? 'snapshot' : 'snapshots'), 'danger sm', 'Delete ' . ($c === 1 ? 'this snapshot' : 'these ' . $c . ' snapshots') . ' for good? They cannot be recovered.');
    return $h . '</div>';
}
/* Auto nudity reports from a live stream are titled as such (the stored reason is shared with calls). */
function rep_title($r) { return $r['reason'] === AUTO_NUDITY_REASON && strpos((string)$r['details'], 'in a live stream') !== false ? 'Nudity in a live stream (auto-detected)' : $r['reason']; }
function chip($status)
{
    $map = ['active' => 'ok', 'suspended' => 'warn', 'banned' => 'bad', 'open' => 'warn', 'resolved' => 'ok', 'dismissed' => 'mute', 'pending' => 'warn', 'approved' => 'ok',
        'rejected' => 'bad', 'live' => 'bad', 'ended' => 'mute', 'accepted' => 'ok', 'ringing' => 'warn', 'missed' => 'mute', 'cancelled' => 'mute', 'busy' => 'mute'];
    return '<span class="chip c-' . ($map[$status] ?? 'mute') . '">' . e($status) . '</span>';
}
function pager($total, $per, $pg, $tab, $params)
{
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $h = '<div class="pager">';
    if ($pg > 1) $h .= '<a href="' . e(A($tab, $params + ['p' => $pg - 1])) . '">‹ Previous</a>';
    $h .= '<span>Page ' . $pg . ' of ' . $pages . ' · ' . n($total) . '</span>';
    if ($pg < $pages) $h .= '<a href="' . e(A($tab, $params + ['p' => $pg + 1])) . '">Next ›</a>';
    return $h . '</div>';
}
function bars($rows, $label = 'd', $val = 'c', $fmt = 'D j')
{
    if (!$rows) return '<p class="muted">Nothing yet.</p>';
    $max = max(1, max(array_map(function ($r) use ($val) { return (int)$r[$val]; }, $rows)));
    $h = '<div class="bars">';
    foreach ($rows as $r) {
        $v = (int)$r[$val];
        $h .= '<div class="bar" title="' . e(date('D j M', strtotime($r[$label])) . ': ' . n($v)) . '"><i style="height:' . max(2, round(100 * $v / $max)) . '%"></i><b>' . ($v ? n($v) : '') . '</b><span>' . e(date($fmt, strtotime($r[$label]))) . '</span></div>';
    }
    return $h . '</div>';
}
function days_series($sql, $days = 14)
{
    $got = [];
    foreach (rows($sql) as $r) $got[$r['d']] = (int)$r['c'];
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $out[] = ['d' => $d, 'c' => $got[$d] ?? 0]; }
    return $out;
}
function aud_sql($aud, $country)
{
    $w = "u.status='active'";
    if ($aud === 'premium') $w .= " AND u.premium_until > NOW()";
    elseif ($aud === 'free') $w .= " AND (u.premium_until IS NULL OR u.premium_until <= NOW())";
    elseif ($aud === 'new') $w .= " AND u.created_at > NOW() - INTERVAL 7 DAY";
    elseif ($aud === 'inactive') $w .= " AND (u.last_active IS NULL OR u.last_active < NOW() - INTERVAL 14 DAY)";
    elseif ($aud === 'country') $w .= " AND u.country=" . db()->quote((string)$country);
    return $w;
}
function api_version()
{
    $f = __DIR__ . '/api.php';
    if (!is_file($f)) return null;
    $s = (string)file_get_contents($f, false, null, 0, 6000);
    return preg_match("/define\('API_VERSION',\s*'([^']+)'\)/", $s, $m) ? $m[1] : null;
}
function dir_size($dir)
{
    $n = 0; $b = 0;
    foreach ((array)@scandir($dir) as $f) { if ($f === '.' || $f === '..') continue; $p = $dir . $f; if (is_file($p)) { $n++; $b += (int)@filesize($p); } }
    return [$n, $b];
}
function human_bytes($b) { $u = ['B', 'KB', 'MB', 'GB', 'TB']; $i = 0; while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; } return round($b, $i ? 1 : 0) . ' ' . $u[$i]; }
function http_check($url)
{
    if (!function_exists('curl_init')) return [0, 'curl missing'];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6, CURLOPT_NOBODY => false]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    return [$code, $code ? substr((string)$r, 0, 60) : $err];
}
/* Close a live on the live video server too (when LIVEKIT_* is set in config.php). */
function lk_close_room($lid)
{
    if (cfg('LIVEKIT_URL') === '' || cfg('LIVEKIT_API_KEY') === '' || cfg('LIVEKIT_API_SECRET') === '' || !function_exists('curl_init')) return;
    $b = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
    $room = 'zav-live-' . (int)$lid;
    $h = $b(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $p = $b(json_encode(['iss' => cfg('LIVEKIT_API_KEY'), 'sub' => 'zaventra-admin', 'nbf' => time() - 10, 'exp' => time() + 120, 'video' => ['room' => $room, 'roomAdmin' => true, 'roomCreate' => true]]));
    $tok = $h . '.' . $p . '.' . $b(hash_hmac('sha256', $h . '.' . $p, cfg('LIVEKIT_API_SECRET'), true));
    $base = cfg('LIVEKIT_API_URL') !== '' ? cfg('LIVEKIT_API_URL') : preg_replace('#^ws#', 'http', cfg('LIVEKIT_URL'));
    foreach (['SendData' => ['room' => $room, 'data' => base64_encode(json_encode(['t' => 'end', 'reason' => 'admin'])), 'kind' => 'RELIABLE', 'topic' => 'zaventra'], 'DeleteRoom' => ['room' => $room]] as $m => $body) {
        $ch = curl_init(rtrim($base, '/') . '/twirp/livekit.RoomService/' . $m);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $tok]]);
        curl_exec($ch); curl_close($ch);
    }
}

/* ---------------- push notification test ---------------- */
function push_explain($code, $st, $msg)
{
    $proj = cfg('FIREBASE_PROJECT_ID');
    $m = [
        'SENDER_ID_MISMATCH' => "This phone got its push ID from a different Firebase project than the one the server sends with. FIREBASE_API_KEY, FIREBASE_APP_ID and FIREBASE_SENDER_ID in config.php must come from the same Firebase project as FIREBASE_PROJECT_ID ($proj) and the service account file. Fix config.php, then the member opens the app once to get a new push ID.",
        'PERMISSION_DENIED' => "The service account file is not allowed to send pushes for project $proj. In Google Cloud Console (project $proj) open APIs & Services → Library and enable “Firebase Cloud Messaging API”. Use a service account key made in Firebase → Project settings → Service accounts → Generate new private key, from this same project.",
        'UNAUTHENTICATED' => 'Google did not accept the server\'s sign-in. Make a new key in Firebase → Project settings → Service accounts → Generate new private key and upload it in place of the old file.',
        'UNREGISTERED' => 'This phone\'s push ID is no longer valid (the app was removed, reinstalled or its data cleared). It was removed; the member gets a new one the next time they open the app.',
        'NOT_FOUND' => 'This phone\'s push ID is no longer valid (the app was removed, reinstalled or its data cleared). It was removed; the member gets a new one the next time they open the app.',
        'INVALID_ARGUMENT' => 'Google says this push ID is not valid. It was removed; the member gets a new one the next time they open the app.',
        'QUOTA_EXCEEDED' => 'Too many pushes were sent in a short time. Try again in a few minutes.',
        'UNAVAILABLE' => 'Google\'s push service was busy. Try again in a minute.',
        'INTERNAL' => 'Google\'s push service had an error. Try again in a minute.',
        'SIGN_IN' => 'The server could not sign in to Google with the service account file. ' . (stripos($msg, 'invalid_grant') !== false ? 'The key was deleted in Firebase, or the server clock is wrong. Make a new key in Firebase → Project settings → Service accounts → Generate new private key.' : 'Check that the file is the full JSON key downloaded from Firebase.'),
    ];
    return $m[$st] ?? ('Google answered ' . ($code ?: 'nothing') . ($st ? " ($st)" : '') . ($msg !== '' ? ': ' . $msg : '.'));
}
function push_test($uid)
{
    $steps = [];
    $add = function ($ok, $label, $detail = '') use (&$steps) { $steps[] = [$ok, $label, $detail]; return $ok; };
    $proj = cfg('FIREBASE_PROJECT_ID');
    $app = ['FIREBASE_API_KEY' => cfg('FIREBASE_API_KEY'), 'FIREBASE_APP_ID' => cfg('FIREBASE_APP_ID'), 'FIREBASE_SENDER_ID' => cfg('FIREBASE_SENDER_ID')];
    $missing = array_keys(array_filter($app, function ($v) { return $v === ''; }));
    if (!$add($proj !== '', 'Firebase project in config.php', $proj !== '' ? $proj : 'FIREBASE_PROJECT_ID is empty in config.php.')) return $steps;
    if (!$add(!$missing, 'App settings in config.php (the app needs them to get a push ID)', $missing ? implode(', ', $missing) . ' empty. Copy them from Firebase → Project settings → General → Your apps → Android app.' : 'API key, app ID and sender ID are set.')) return $steps;
    if ($app['FIREBASE_APP_ID'] !== '' && strpos($app['FIREBASE_APP_ID'], ':' . $app['FIREBASE_SENDER_ID'] . ':') === false)
        $add(false, 'App ID and sender ID belong together', 'FIREBASE_APP_ID (' . $app['FIREBASE_APP_ID'] . ') does not contain FIREBASE_SENDER_ID (' . $app['FIREBASE_SENDER_ID'] . '). They must both come from the same Android app in the same Firebase project.');
    $f = fcm_sa_file();
    if (!$add($f !== '', 'Service account file found', $f !== '' ? basename($f) : 'Set FIREBASE_SERVICE_ACCOUNT_FILE in config.php to the full path of the JSON key (keep it outside public_html).')) return $steps;
    $sa = json_decode((string)@file_get_contents($f), true);
    if (!$add(is_array($sa) && !empty($sa['private_key']) && !empty($sa['client_email']), 'Service account file is a valid key', is_array($sa) ? ($sa['client_email'] ?? '') : 'The file is not a JSON key. Download it again from Firebase → Project settings → Service accounts.')) return $steps;
    if (!empty($sa['project_id']) && $sa['project_id'] !== $proj)
        $add(false, 'Key and Firebase project match', "The key belongs to project “{$sa['project_id']}” but FIREBASE_PROJECT_ID is “{$proj}”. Either use a key from the $proj Firebase project (Project settings → Service accounts → Generate new private key), or give {$sa['client_email']} the “Firebase Cloud Messaging API Admin” role in $proj.");
    q("DELETE FROM settings WHERE k IN ('fcm_token','fcm_token_exp')"); // test with a fresh sign-in
    try { $tok = fcm_access_token(); $add(true, 'Server signs in to Google', 'OK'); }
    catch (Throwable $e) { $add(false, 'Server signs in to Google', push_explain(0, 'SIGN_IN', $e->getMessage())); return $steps; }
    $u = row("SELECT id, name, push_enabled, status FROM users WHERE id=?", [$uid]);
    if (!$add((bool)$u, 'Member found', $u ? $u['name'] . ' #' . $u['id'] : 'No member with that email or ID.')) return $steps;
    if (!$add((int)$u['push_enabled'] === 1, 'Member has notifications turned on in the app', (int)$u['push_enabled'] === 1 ? 'Yes' : 'No — they turned notifications off in the app\'s settings.')) return $steps;
    $dev = rows("SELECT id, token, platform, COALESCE(updated_at, created_at) at FROM push_tokens WHERE user_id=? ORDER BY id DESC LIMIT 5", [$uid]);
    if (!$add((bool)$dev, 'Member\'s phone or browser is registered for push', $dev ? count($dev) . ' device(s), last ' . ago($dev[0]['at']) : 'None. The member must allow notifications when the app asks (or in Android Settings → Apps → ZAVENTRA → Notifications), then open the app once while signed in. If it stays empty, the app settings in config.php are wrong.')) return $steps;
    foreach ($dev as $i => $d) {
        $msg = ['message' => ['token' => $d['token'], 'notification' => ['title' => site() . ' test', 'body' => 'If you can see this, notifications work 🎉'],
            'data' => ['type' => 'system', 'title' => site() . ' test', 'body' => 'If you can see this, notifications work 🎉'],
            'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'zaventra_main', 'sound' => 'default']]]];
        if ($d['platform'] === 'web' && ($wp = push_web_part(['type' => 'system'], site() . ' test', 'If you can see this, notifications work 🎉', false))) $msg['message']['webpush'] = $wp;
        list($code, $r) = fcm_http('POST', FCM_API_BASE . '/projects/' . $proj . '/messages:send', ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], json_encode($msg));
        $st = (string)($r['error']['status'] ?? ''); $em = (string)($r['error']['message'] ?? '');
        foreach ((array)($r['error']['details'] ?? []) as $dd) if (!empty($dd['errorCode'])) $st = $dd['errorCode'];
        if ($code === 404 || $st === 'UNREGISTERED' || ($code === 400 && $st === 'INVALID_ARGUMENT')) q("DELETE FROM push_tokens WHERE id=?", [$d['id']]);
        $add($code === 200, ($d['platform'] === 'web' ? 'Browser ' : 'Phone ') . ($i + 1) . ' (registered ' . ago($d['at']) . ')', $code === 200 ? 'Google accepted it and is delivering it now.' : push_explain($code, $st, $em));
    }
    return $steps;
}
function adm_push_test($me)
{
    $who = trim((string)($_POST['who'] ?? ''));
    $uid = isset($_POST['id']) && (int)$_POST['id'] ? (int)$_POST['id'] : (ctype_digit($who) ? (int)$who : (int)val("SELECT id FROM users WHERE email=?", [strtolower($who)]));
    $steps = push_test($uid);
    $_SESSION['push_test'] = ['uid' => $uid, 'steps' => $steps, 'at' => time()];
    $bad = array_filter($steps, function ($x) { return !$x[0]; });
    flash($bad ? 'The test found a problem — see the steps below.' : 'Test push sent. Check the phone.', $bad ? 'error' : 'success');
}
function push_test_card()
{
    $t = $_SESSION['push_test'] ?? null;
    unset($_SESSION['push_test']);
    if (!$t) return '';
    $h = '<div class="card"><h3>Push test result</h3>';
    foreach ($t['steps'] as $s) $h .= '<div class="chk ' . ($s[0] ? 'ok' : 'no') . '"><i class="fa-solid fa-' . ($s[0] ? 'circle-check' : 'circle-exclamation') . '"></i><span><b>' . e($s[1]) . '</b><small>' . e($s[2]) . '</small></span></div>';
    $allOk = !array_filter($t['steps'], function ($x) { return !$x[0]; });
    if ($allOk) $h .= '<p class="small mt"><b>Google accepted the push.</b> If it still does not show on the phone while the app is closed, the phone is blocking it: see the phone settings tips on the System page.</p>';
    return $h . '</div>';
}

/* ---------------- email ---------------- */
function mail_explain($err)
{
    $e = strtolower((string)$err);
    if ($e === '') return '';
    if (strpos($e, 'could not authenticate') !== false || strpos($e, '535') !== false || strpos($e, 'authentication failed') !== false)
        return 'The email account or its password is wrong. MAIL_USER must be the full address (for example no-reply@salesmaster.co.tz) and MAIL_PASS that mailbox\'s password — reset it in cPanel → Email Accounts → Manage → Password if unsure.';
    if (strpos($e, 'could not connect') !== false || strpos($e, 'failed to connect') !== false || strpos($e, 'connection refused') !== false || strpos($e, 'timed out') !== false || strpos($e, 'network is unreachable') !== false || strpos($e, 'getaddrinfo') !== false)
        return 'The server could not reach ' . MAIL_HOST . ' on port ' . MAIL_PORT . '. On cPanel use MAIL_HOST \'mail.your-domain\' (or \'localhost\'), with port 465 + \'ssl\' or port 587 + \'tls\'. cPanel → Email Accounts → Connect Devices shows the exact “Outgoing Server”.';
    if (strpos($e, 'certificate') !== false || strpos($e, 'ssl') !== false && strpos($e, 'peer') !== false || strpos($e, 'crypto') !== false)
        return 'The mail server\'s security certificate does not match ' . MAIL_HOST . '. Use the server name shown in cPanel → Email Accounts → Connect Devices → Outgoing Server, or MAIL_HOST \'localhost\' with MAIL_PORT 587, MAIL_SECURE \'tls\' and MAIL_ALLOW_SELF_SIGNED true.';
    if (strpos($e, 'sender address rejected') !== false || strpos($e, 'not owned') !== false || strpos($e, 'from address') !== false || strpos($e, '553') !== false)
        return 'The mail server refused the sender address. MAIL_FROM must be an address on your own domain — best leave it empty so the MAIL_USER address is used.';
    if (strpos($e, 'recipient') !== false || strpos($e, '550') !== false)
        return 'The receiving server refused this address (it may not exist). Check the member\'s email.';
    if (strpos($e, 'exceeded') !== false || strpos($e, 'too many') !== false || strpos($e, '421') !== false || strpos($e, '451') !== false)
        return 'Your hosting\'s hourly email limit was reached. Wait an hour and continue, or choose a slower speed.';
    if (strpos($e, 'mail()') !== false) return 'Emails are using PHP mail(). Fill MAIL_HOST, MAIL_USER and MAIL_PASS in config.php and upload the PHPMailer folder to send through your email account.';
    return '';
}
function mail_compose($text, $name = '', $btn = '', $url = '')
{
    $h = htmlspecialchars((string)$text);
    $h = str_replace(['{name}', '{NAME}', '{Name}'], htmlspecialchars((string)$name), $h);
    $h = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#e11d74">$1</a>', $h);
    $out = '';
    foreach (preg_split("/\r?\n\s*\r?\n/", trim($h)) as $para) if (trim($para) !== '') $out .= '<p style="margin:0 0 14px">' . nl2br(trim($para)) . '</p>';
    if ($btn !== '' && preg_match('~^https?://~', $url)) $out .= mail_button($btn, $url);
    return $out;
}
function mail_subject($sub, $name) { return str_replace(['{name}', '{NAME}', '{Name}'], (string)$name, (string)$sub); }
function first_name($n) { $n = trim((string)$n); return $n === '' ? '' : preg_split('/\s+/', $n)[0]; }
function email_job() { $j = json_decode((string)setting('adm_email_job', ''), true); return is_array($j) ? $j : null; }
function email_job_save($j) { q("REPLACE INTO settings (k, v) VALUES ('adm_email_job', ?)", [json_encode($j, JSON_UNESCAPED_UNICODE)]); }
function email_aud_where($aud, $country) { return aud_sql($aud, $country) . " AND u.email_notify=1 AND u.email<>''"; }
function adm_user_email($me)
{
    $u = row("SELECT * FROM users WHERE id=?", [(int)$_POST['id']]);
    $sub = mb_substr(trim(strip_tags((string)($_POST['subject'] ?? ''))), 0, 150); $msg = trim((string)($_POST['message'] ?? ''));
    if (!$u || $sub === '' || $msg === '') { flash('Write a subject and a message.', 'error'); return; }
    $r = mail_send_raw($u['email'], mail_subject($sub, first_name($u['name'])), mail_layout(mail_compose(mb_substr($msg, 0, 5000), first_name($u['name'])), (int)$u['id']), ['name' => $u['name'], 'unsub' => mail_unsub_link($u['id'])]);
    if ($r['ok']) { mail_note_ok(); flash('Email sent to ' . $u['email'] . '.' . (mail_smtp_ready() ? '' : ' (It used PHP mail(), so it may land in spam.)')); }
    else { mail_note_error($r['error']); flash('The email was not sent: ' . (mail_explain($r['error']) ?: $r['error']), 'error'); }
}
function adm_email_test($me)
{
    $to = trim((string)($_POST['to'] ?? ''));
    $html = mail_layout('<p style="margin:0 0 14px">Hello! 👋</p><p style="margin:0 0 14px">This is a test email from <b>' . htmlspecialchars(site()) . '</b>. If you can read it, sending emails works.</p>'
        . '<p style="margin:0;color:#8a8199;font-size:13px">Sent ' . gmdate('j M Y, H:i') . ' UTC ' . (mail_smtp_ready() ? 'through ' . htmlspecialchars(MAIL_HOST) : 'with PHP mail()') . '.</p>');
    $r = mail_send_raw($to, site() . ' test email', $html, ['debug' => true]);
    $r['ok'] ? mail_note_ok() : mail_note_error($r['error']);
    $_SESSION['email_test'] = ['to' => $to, 'ok' => $r['ok'], 'error' => $r['error'], 'explain' => mail_explain($r['error']), 'log' => mb_substr($r['log'], 0, 12000), 'smtp' => mail_smtp_ready()];
    flash($r['ok'] ? 'Test email sent to ' . $to . '. Check the inbox (and the spam folder).' : 'The test email was not sent — see the details below.', $r['ok'] ? 'success' : 'error');
}
function email_form_values()
{
    $aud = in_array($_POST['audience'] ?? '', ['all', 'premium', 'free', 'new', 'inactive', 'country'], true) ? $_POST['audience'] : 'all';
    return ['subject' => mb_substr(trim(strip_tags((string)($_POST['subject'] ?? ''))), 0, 150), 'body' => mb_substr(trim((string)($_POST['message'] ?? '')), 0, 8000),
        'btn' => mb_substr(trim(strip_tags((string)($_POST['btn'] ?? ''))), 0, 40), 'url' => mb_substr(trim((string)($_POST['url'] ?? '')), 0, 300),
        'aud' => $aud, 'country' => mb_substr((string)($_POST['country'] ?? ''), 0, 60), 'rate' => max(0, min(5000, (int)($_POST['rate'] ?? 300)))];
}
function adm_email_testme($me)
{
    $v = email_form_values();
    $_SESSION['email_draft'] = $v;
    if ($v['subject'] === '' || $v['body'] === '') { flash('Write a subject and a message first.', 'error'); return; }
    $r = mail_send_raw($me['email'], '[TEST] ' . mail_subject($v['subject'], first_name($me['name'])), mail_layout(mail_compose($v['body'], first_name($me['name']), $v['btn'], $v['url']), (int)$me['id']), ['unsub' => mail_unsub_link($me['id'])]);
    $r['ok'] ? mail_note_ok() : mail_note_error($r['error']);
    flash($r['ok'] ? 'Test sent to ' . $me['email'] . '. Check how it looks, then press Start sending.' : 'The test was not sent: ' . (mail_explain($r['error']) ?: $r['error']), $r['ok'] ? 'success' : 'error');
}
function adm_email_start($me)
{
    $v = email_form_values();
    $_SESSION['email_draft'] = $v;
    if ($v['subject'] === '' || $v['body'] === '') { flash('Write a subject and a message first.', 'error'); return; }
    $j = email_job();
    if ($j && empty($j['done']) && empty($j['cancelled'])) { flash('Another email is still being sent. Cancel it first or wait until it finishes.', 'error'); return; }
    $total = (int)val("SELECT COUNT(*) FROM users u WHERE " . email_aud_where($v['aud'], $v['country']));
    if (!$total) { flash('No members in that group allow emails.', 'error'); return; }
    email_job_save($v + ['last' => 0, 'sent' => 0, 'failed' => 0, 'total' => $total, 'at' => gmdate('c'), 'by' => (int)$me['id'], 'done' => false, 'cancelled' => false, 'paused' => '', 'errors' => []]);
    unset($_SESSION['email_draft']);
    flash('Sending to ' . n($total) . ' members has started. Keep this page open until it finishes — you can pause at any time.');
}
function adm_email_cancel($me) { $j = email_job(); if ($j) { $j['cancelled'] = true; email_job_save($j); } flash('Sending cancelled. ' . n($j['sent'] ?? 0) . ' emails had been sent.', 'info'); }
function adm_email_resume($me) { $j = email_job(); if ($j) { $j['paused'] = ''; email_job_save($j); } flash('Sending continues.', 'info'); }

/* ---------------- sign in / out ---------------- */
if (isset($_GET['logout']) && hash_equals(csrf(), (string)($_GET['t'] ?? ''))) {
    alog('logout');
    if (!empty($_SESSION['zv_api'])) q("DELETE FROM api_tokens WHERE token_hash=?", [hash('sha256', (string)$_SESSION['zv_api'])]);
    $_SESSION = []; session_regenerate_id(true);
    redirect('admin.php');
}
function adm_login()
{
    $email = strtolower(trim((string)($_POST['email'] ?? ''))); $pass = (string)($_POST['password'] ?? '');
    $la = row("SELECT * FROM login_attempts WHERE ip=?", [ip()]);
    if ($la && $la['attempts'] >= 6 && strtotime($la['last_at']) > time() - 900) { flash('Too many failed attempts. Please wait 15 minutes.', 'error'); redirect('admin.php'); }
    $u = row("SELECT * FROM users WHERE email=?", [$email]);
    if (!$u || !password_verify($pass, (string)$u['password']) || $u['role'] !== 'admin' || $u['status'] !== 'active') {
        q("INSERT INTO login_attempts (ip, attempts, last_at) VALUES (?,1,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(last_at < NOW() - INTERVAL 15 MINUTE, 1, attempts+1), last_at=NOW()", [ip()]);
        flash('Wrong email or password, or this account is not an administrator.', 'error'); redirect('admin.php');
    }
    q("DELETE FROM login_attempts WHERE ip=?", [ip()]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    q("UPDATE users SET last_active=NOW(), last_ip=? WHERE id=?", [ip(), $u['id']]);
    alog('login');
    redirect('admin.php');
}

/* ---------------- actions ---------------- */
// the website's own admin actions (same code, same results)
const ENGINE_ACTIONS = ['admin_user', 'admin_report', 'admin_payment', 'admin_verification', 'admin_photo_review', 'admin_photo_delete', 'admin_plan_save', 'admin_plan_delete',
    'admin_errors', 'admin_safety', 'admin_safety_add', 'admin_safety_delete', 'admin_settings'];

function adm_user_suspend($me)
{
    $id = (int)$_POST['id'];
    if ($id === (int)$me['id']) { flash('You cannot suspend your own account.', 'error'); return; }
    q("UPDATE users SET status='suspended', suspended_until=NULL WHERE id=?", [$id]);
    q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='admin' WHERE host_id=? AND status='live'", [$id]);
    flash('Member suspended. The account stays suspended until you restore it.');
}
function adm_user_restore($me)
{
    $id = (int)$_POST['id'];
    q("UPDATE users SET status='active', suspended_until=NULL WHERE id=?", [$id]);
    q("UPDATE reports SET status='resolved' WHERE reported_id=? AND reason=? AND status='open'", [$id, AUTO_NUDITY_REASON]);
    flash('Member restored — the account works again.');
}
function adm_user_logout($me)
{
    $id = (int)$_POST['id'];
    $n = q("DELETE FROM api_tokens WHERE user_id=?", [$id])->rowCount();
    flash("Signed out of the app and website on $n device" . ($n === 1 ? '' : 's') . '.');
}
function adm_user_message($me)
{
    $id = (int)$_POST['id']; $msg = mb_substr(trim(strip_tags((string)($_POST['message'] ?? ''))), 0, 250);
    if ($msg === '') { flash('Write a message first.', 'error'); return; }
    notify($id, 'system', null, $msg);
    push_user($id, site(), $msg, ['type' => 'system']);
    flash('Message sent' . (fcm_configured() ? ' (in the app, the website and as a push notification).' : ' (in the app and the website).'));
}
function adm_user_password($me)
{
    $id = (int)$_POST['id']; $pw = (string)($_POST['password'] ?? '');
    if (mb_strlen($pw) < 8) { flash('The new password needs at least 8 characters.', 'error'); return; }
    q("UPDATE users SET password=? WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $id]);
    q("DELETE FROM api_tokens WHERE user_id=?", [$id]);
    flash('Password changed. The member was signed out everywhere and can log in with the new password.');
}
function adm_user_edit($me)
{
    $id = (int)$_POST['id'];
    $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 60);
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $head = mb_substr(trim(strip_tags((string)($_POST['headline'] ?? ''))), 0, 120);
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Enter a name and a valid email.', 'error'); return; }
    if (val("SELECT 1 FROM users WHERE email=? AND id<>?", [$email, $id])) { flash('Another member already uses that email.', 'error'); return; }
    q("UPDATE users SET name=?, email=?, headline=? WHERE id=?", [$name, $email, $head !== '' ? $head : null, $id]);
    flash('Profile details saved.');
}
function adm_shield_save($me)
{
    q("REPLACE INTO settings (k, v) VALUES ('shield_on', ?)", [empty($_POST['shield_on']) ? '0' : '1']);
    q("REPLACE INTO settings (k, v) VALUES ('shield_pause', ?)", [(string)max(0, min(100, (int)($_POST['shield_pause'] ?? 8)))]);
    flash('Contact shield settings saved.');
}
/* Remove contact details that are already on profiles (only the field that has them is emptied). */
function adm_shield_clean($me)
{
    @set_time_limit(300); $n = 0; $last = 0;
    while ($us = rows("SELECT id, name, headline, bio, occupation, city FROM users WHERE id>? AND role<>'admin' ORDER BY id LIMIT 500", [$last])) foreach ($us as $u) {
        $last = (int)$u['id'];
        foreach (['headline', 'bio', 'occupation', 'city', 'name'] as $k) if ((string)$u[$k] !== '' && ($r = shield_scan($u[$k], 'profile'))) {
            shield_log($u['id'], 0, 'profile', $r, $k . ': ' . $u[$k]);
            q("UPDATE users SET `$k`=? WHERE id=?", [$k === 'name' ? 'Member' : null, $u['id']]); $n++;
        }
    }
    flash($n ? $n . ' profile text' . ($n === 1 ? '' : 's') . ' with contact details removed.' : 'No contact details found on profiles.');
}
function adm_evidence_delete($me)
{
    $id = (int)($_POST['id'] ?? 0);
    $n = ($_POST['op'] ?? '') === 'user' ? evidence_delete('user_id=?', [$id]) : evidence_delete('report_id=?', [$id]);
    flash($n . ' snapshot' . ($n === 1 ? '' : 's') . ' deleted.');
}
function adm_user_strikes($me) { q("UPDATE users SET mod_strikes=0 WHERE id=?", [(int)$_POST['id']]); flash('Photo strikes reset.'); }
function adm_live_end($me)
{
    $l = row("SELECT * FROM lives WHERE id=?", [(int)$_POST['id']]);
    if (!$l || $l['status'] !== 'live') { flash('That live has already ended.', 'info'); return; }
    q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='admin' WHERE id=?", [$l['id']]);
    q("UPDATE live_viewers SET left_at=NOW() WHERE live_id=? AND left_at IS NULL", [$l['id']]);
    if ($l['mode'] === 'sfu') lk_close_room($l['id']);
    flash('Live ended for the host and every viewer.');
}
function adm_call_end($me)
{
    $c = row("SELECT * FROM calls WHERE id=?", [(int)$_POST['id']]);
    if (!$c || !in_array($c['status'], ['ringing', 'accepted'], true)) { flash('That call has already ended.', 'info'); return; }
    q("UPDATE calls SET status=?, ended_at=NOW(), duration=IF(answered_at IS NULL, 0, TIMESTAMPDIFF(SECOND, answered_at, NOW())) WHERE id=?", [$c['status'] === 'accepted' ? 'ended' : 'cancelled', $c['id']]);
    q("INSERT INTO call_signals (call_id, from_id, kind, payload) VALUES (?,?,?,?)", [$c['id'], $me['id'], 'bye', '{}']);
    sync_bump([$c['caller_id'], $c['callee_id']], 'call');
    flash('Call ended.');
}
function adm_broadcast_start($me)
{
    $title = mb_substr(trim(strip_tags((string)($_POST['title'] ?? ''))), 0, 60) ?: site();
    $msg = mb_substr(trim(strip_tags((string)($_POST['message'] ?? ''))), 0, 250);
    $aud = in_array($_POST['audience'] ?? '', ['all', 'premium', 'free', 'new', 'inactive', 'country'], true) ? $_POST['audience'] : 'all';
    $country = mb_substr((string)($_POST['country'] ?? ''), 0, 60);
    if ($msg === '') { flash('Write the message first.', 'error'); return; }
    $w = aud_sql($aud, $country);
    $inapp = q("INSERT INTO notifications (user_id, type, data) SELECT u.id, 'system', ? FROM users u WHERE $w", [$msg])->rowCount();
    $push = !empty($_POST['push']) && fcm_configured();
    $total = $push ? (int)val("SELECT COUNT(DISTINCT u.id) FROM users u JOIN push_tokens t ON t.user_id=u.id WHERE $w AND u.push_enabled=1") : 0;
    q("REPLACE INTO settings (k, v) VALUES ('adm_broadcast', ?)", [json_encode(['title' => $title, 'msg' => $msg, 'aud' => $aud, 'country' => $country, 'last' => 0, 'sent' => 0,
        'total' => $total, 'push' => $push, 'inapp' => $inapp, 'at' => gmdate('c'), 'done' => !$push || !$total], JSON_UNESCAPED_UNICODE)]);
    flash('Sent to ' . n($inapp) . ' members in the app and website' . ($push ? ($total ? '. Push notifications are going out now to ' . n($total) . ' phones — keep this page open.' : '. No phones to push to.') : (empty($_POST['push']) ? '.' : ' (push notifications are not set up).')));
}
function adm_gifts_save($me)
{
    $set = function ($k, $v) { q("REPLACE INTO settings (k, v) VALUES (?, ?)", [$k, (string)$v]); };
    $set('gift_share', max(1, min(100, (int)($_POST['gift_share'] ?? 70))));
    foreach (['bronze', 'silver', 'gold'] as $b) $set('gift_badge_' . $b, max(1, (int)($_POST['badge_' . $b] ?? 1)));
    $types = [];
    foreach (gift_types() as $k => $g) $types[$k] = ['name' => mb_substr(trim(strip_tags((string)($_POST['gname'][$k] ?? $g['name']))), 0, 30) ?: $g['name'],
        'coins' => max(1, (int)($_POST['gcoins'][$k] ?? $g['coins'])), 'active' => !empty($_POST['gactive'][$k])];
    $set('gift_types', json_encode($types, JSON_UNESCAPED_UNICODE));
    foreach (coin_packs() as $k => $p) {
        $pid = preg_replace('/[^a-z0-9_.]/', '', strtolower((string)($_POST['pid'][$k] ?? $p['product_id'])));
        $set('coin_product_' . $k, $pid !== '' ? $pid : $p['product_id']);
        $set('coin_amount_' . $k, max(1, (int)($_POST['pcoins'][$k] ?? $p['coins'])));
        $set('coin_price_' . $k, max(0, (float)($_POST['pprice'][$k] ?? $p['price'])));
    }
    foreach (gift_rewards() as $k => $r) {
        $set('gift_reward_' . $k, max(1, (int)($_POST['rpoints'][$k] ?? $r['points'])));
        $set('gift_reward_off_' . $k, empty($_POST['ractive'][$k]) ? '1' : '0');
    }
    flash('Gift settings saved.');
}
function adm_user_wallet($me)
{
    $id = (int)$_POST['id']; $c = (int)($_POST['coins'] ?? 0); $pt = (int)($_POST['points'] ?? 0);
    $note = mb_substr(trim(strip_tags((string)($_POST['note'] ?? ''))), 0, 60);
    if (!$c && !$pt) { flash('Enter coins or points to add or remove.', 'error'); return; }
    q("UPDATE users SET coins=GREATEST(0, coins+?), gift_points=GREATEST(0, gift_points+?), gift_points_total=GREATEST(0, gift_points_total+GREATEST(0, ?)) WHERE id=?", [$c, $pt, $pt, $id]);
    coin_log($id, 'admin', $c, $pt, $note !== '' ? $note : 'admin');
    flash('Wallet updated.');
}
function adm_maintenance($me)
{
    $done = [
        'old sync events' => q("DELETE FROM sync_events WHERE created_at < NOW() - INTERVAL 3 DAY")->rowCount(),
        'old call signals' => q("DELETE FROM call_signals WHERE created_at < NOW() - INTERVAL 2 DAY")->rowCount(),
        'old live signals' => q("DELETE FROM live_signals WHERE created_at < NOW() - INTERVAL 2 DAY")->rowCount(),
        'old app events (180 days)' => q("DELETE FROM app_events WHERE created_at < NOW() - INTERVAL 180 DAY")->rowCount(),
        'old login attempts' => q("DELETE FROM login_attempts WHERE last_at < NOW() - INTERVAL 1 DAY")->rowCount(),
        'unused app sign-ins (90 days)' => q("DELETE FROM api_tokens WHERE COALESCE(last_used, created_at) < NOW() - INTERVAL 90 DAY")->rowCount(),
        'stuck calls' => q("UPDATE calls SET status='missed', ended_at=NOW() WHERE status='ringing' AND created_at < NOW() - INTERVAL 2 MINUTE")->rowCount(),
        'stuck lives' => q("UPDATE lives SET status='ended', ended_at=NOW(), end_reason='timeout' WHERE status='live' AND beat_at < NOW() - INTERVAL 1 MINUTE")->rowCount(),
    ];
    $txt = [];
    foreach ($done as $k => $v) if ($v) $txt[] = n($v) . ' ' . $k;
    flash($txt ? 'Cleaned up: ' . implode(', ', $txt) . '.' : 'Everything was already clean.');
}

/* ---------------- AJAX: broadcast pushes in small batches ---------------- */
if (isset($_GET['ajax'])) {
    $me = me();
    if (!$me || $me['role'] !== 'admin' || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) json_out(['ok' => false, 'error' => 'Please sign in again.']);
    if ($_GET['ajax'] === 'broadcast_step') {
        @set_time_limit(120); ignore_user_abort(true);
        $j = json_decode((string)setting('adm_broadcast', ''), true);
        if (!$j || !empty($j['done'])) json_out(['ok' => true, 'done' => true, 'sent' => (int)($j['sent'] ?? 0), 'total' => (int)($j['total'] ?? 0)]);
        $w = aud_sql($j['aud'], $j['country']);
        $ids = array_map('intval', array_column(rows("SELECT DISTINCT u.id FROM users u JOIN push_tokens t ON t.user_id=u.id WHERE $w AND u.push_enabled=1 AND u.id > ? ORDER BY u.id LIMIT 40", [(int)$j['last']]), 'id'));
        foreach ($ids as $uid) push_user($uid, $j['title'], $j['msg'], ['type' => 'system']);
        push_flush(); // send now, inside this request, so the progress bar is true
        $j['sent'] += count($ids);
        $j['last'] = $ids ? end($ids) : $j['last'];
        $j['done'] = count($ids) < 40;
        q("REPLACE INTO settings (k, v) VALUES ('adm_broadcast', ?)", [json_encode($j, JSON_UNESCAPED_UNICODE)]);
        json_out(['ok' => true, 'done' => $j['done'], 'sent' => $j['sent'], 'total' => $j['total']]);
    }
    if ($_GET['ajax'] === 'email_preview') {
        $v = email_form_values();
        json_out(['ok' => true, 'subject' => mail_subject($v['subject'], first_name($me['name'])), 'html' => mail_layout(mail_compose($v['body'] !== '' ? $v['body'] : '(Your message appears here.)', first_name($me['name']), $v['btn'], $v['url']), (int)$me['id'])]);
    }
    if ($_GET['ajax'] === 'email_count') {
        $v = email_form_values();
        json_out(['ok' => true, 'n' => (int)val("SELECT COUNT(*) FROM users u WHERE " . email_aud_where($v['aud'], $v['country']))]);
    }
    if ($_GET['ajax'] === 'email_step') {
        @set_time_limit(120); ignore_user_abort(true);
        if (!(int)val("SELECT GET_LOCK('zv_email_job', 0)")) json_out(['ok' => true, 'busy' => true, 'wait' => 5]);
        $j = email_job();
        if (!$j || !empty($j['done']) || !empty($j['cancelled']) || !empty($j['paused'])) json_out(['ok' => true, 'done' => !empty($j['done']) || !empty($j['cancelled']), 'paused' => (string)($j['paused'] ?? ''), 'sent' => (int)($j['sent'] ?? 0), 'failed' => (int)($j['failed'] ?? 0), 'total' => (int)($j['total'] ?? 0)]);
        $batch = 10; $t0 = microtime(true); $fails = 0;
        $list = rows("SELECT u.id, u.name, u.email FROM users u WHERE " . email_aud_where($j['aud'], $j['country']) . " AND u.id > ? ORDER BY u.id LIMIT $batch", [(int)$j['last']]);
        foreach ($list as $r) {
            $res = mail_send_raw($r['email'], mail_subject($j['subject'], first_name($r['name'])), mail_layout(mail_compose($j['body'], first_name($r['name']), $j['btn'], $j['url']), (int)$r['id']), ['keep' => true, 'name' => $r['name'], 'unsub' => mail_unsub_link($r['id'])]);
            $j['last'] = (int)$r['id'];
            if ($res['ok']) { $j['sent']++; $fails = 0; mail_note_ok(); }
            else {
                $j['failed']++; $fails++; mail_note_error($res['error']);
                $j['errors'] = array_slice(array_merge($j['errors'] ?? [], [$r['email'] . ': ' . mb_substr($res['error'], 0, 160)]), -5);
                $ex = mail_explain($res['error']);
                // a settings problem or the hourly limit: stop instead of failing for everyone
                if ($fails >= 3 || ($ex !== '' && (stripos($res['error'], 'authenticate') !== false || stripos($res['error'], 'connect') !== false || stripos($ex, 'hourly') !== false))) { $j['paused'] = $ex ?: $res['error']; break; }
            }
            if (microtime(true) - $t0 > 40) break;
        }
        mail_close();
        if (!$list || (count($list) < $batch && !$j['paused'])) $j['done'] = true;
        email_job_save($j);
        $per = $j['rate'] > 0 ? 3600 / $j['rate'] : 0; // seconds per email at the chosen speed
        $wait = $j['done'] || $j['paused'] ? 0 : max(1, (int)ceil($per * max(1, count($list)) - (microtime(true) - $t0)));
        json_out(['ok' => true, 'done' => $j['done'], 'paused' => (string)$j['paused'], 'sent' => $j['sent'], 'failed' => $j['failed'], 'total' => $j['total'], 'wait' => $wait, 'errors' => $j['errors']]);
    }
    json_out(['ok' => false, 'error' => 'Unknown request.']);
}

/* ---------------- CSV export of members ---------------- */
if (isset($_GET['evidence'])) {
    $me = me();
    if (!$me || $me['role'] !== 'admin' || !hash_equals(csrf(), (string)($_GET['t'] ?? ''))) { http_response_code(403); exit('Not allowed.'); }
    $ev = row("SELECT * FROM evidence WHERE id=?", [(int)$_GET['evidence']]);
    $jpg = $ev ? evidence_read($ev) : null;
    if ($jpg === null) { http_response_code(404); exit('Not found.'); }
    if (empty($_SESSION['ev_seen'][$ev['id']])) { $_SESSION['ev_seen'][$ev['id']] = 1; alog('evidence_view', $ev['user_id'], 'snapshot #' . $ev['id'] . ' of report #' . (int)$ev['report_id']); }
    header('Content-Type: image/jpeg'); header('Cache-Control: no-store, private, max-age=0'); header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="snapshot-' . (int)$ev['id'] . '.jpg"'); header('Content-Length: ' . strlen($jpg));
    echo $jpg; exit;
}
if (isset($_GET['export']) && ($me = me()) && $me['role'] === 'admin' && hash_equals(csrf(), (string)($_GET['t'] ?? ''))) {
    alog('export_members');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zaventra-members-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id', 'name', 'email', 'gender', 'age', 'country', 'city', 'status', 'premium_until', 'verified', 'joined', 'last_active']);
    $st = db()->query("SELECT id, name, email, gender, dob, country, city, status, premium_until, is_verified, created_at, last_active FROM users ORDER BY id");
    while ($r = $st->fetch()) fputcsv($out, [$r['id'], $r['name'], $r['email'], $r['gender'], age($r['dob']), $r['country'], $r['city'], $r['status'], $r['premium_until'], $r['is_verified'], $r['created_at'], $r['last_active']]);
    exit;
}

/* ---------------- POST ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = preg_replace('/[^a-z_]/', '', (string)($_POST['action'] ?? ''));
    if (!csrf_ok()) { flash('Your session expired. Please try again.', 'error'); redirect('admin.php'); }
    if ($a === 'adm_login') adm_login();
    $me = me();
    if (!$me || $me['role'] !== 'admin') redirect('admin.php');
    $tid = isset($_POST['id']) ? (int)$_POST['id'] : null;
    $who = '';
    if ($tid && (strpos($a, 'admin_user') === 0 || strpos($a, 'user_') === 0)) $who = (string)val("SELECT CONCAT(name, ' <', email, '>') FROM users WHERE id=?", [$tid]);
    alog($a, $tid, trim(($_POST['op'] ?? '') . ' ' . $who . (isset($_POST['days']) ? ' days=' . (int)$_POST['days'] : '') . (isset($_POST['message']) ? ' "' . mb_substr((string)$_POST['message'], 0, 120) . '"' : '')));
    if ($a === 'admin_user' && ($_POST['op'] ?? '') === 'delete') $_SERVER['HTTP_REFERER'] = A('users'); // the member page is gone afterwards
    if (in_array($a, ENGINE_ACTIONS, true)) { $fn = 'act_' . $a; $fn($me); }
    elseif (function_exists('adm_' . $a)) { $fn = 'adm_' . $a; $fn($me); }
    back(A());
}

/* ---------------- page ---------------- */
$me = me();
$isAdmin = $me && $me['role'] === 'admin';
$tab = preg_replace('/[^a-z_]/', '', (string)($_GET['tab'] ?? 'dashboard'));
if (!empty($_GET['page']) && $_GET['page'] === 'admin' && empty($_GET['tab'])) $tab = 'dashboard';

function a_top($title, $tab)
{
    $me = me();
    $cnt = [
        'reports' => (int)val("SELECT COUNT(*) FROM reports WHERE status='open'"),
        'photos' => (int)val("SELECT COUNT(*) FROM photos WHERE status='pending'"),
        'verifications' => (int)val("SELECT COUNT(*) FROM verifications WHERE status='pending'"),
        'payments' => (int)val("SELECT COUNT(*) FROM payments WHERE status='pending'"),
        'lives' => (int)val("SELECT COUNT(*) FROM lives WHERE status='live' AND beat_at > NOW() - INTERVAL 30 SECOND"),
    ];
    $menu = [
        'Overview' => ['dashboard' => ['fa-gauge-high', 'Dashboard']],
        'People' => ['users' => ['fa-users', 'Members'], 'reports' => ['fa-flag', 'Reports'], 'photos' => ['fa-images', 'Photo review'], 'verifications' => ['fa-circle-check', 'Verifications']],
        'Activity' => ['lives' => ['fa-tower-broadcast', 'Live streams'], 'calls' => ['fa-phone', 'Calls'], 'insights' => ['fa-chart-line', 'App insights']],
        'Money' => ['payments' => ['fa-money-bill-wave', 'Payments'], 'plans' => ['fa-crown', 'Plans']],
        'Tools' => ['broadcast' => ['fa-bullhorn', 'Notify members'], 'email' => ['fa-envelope', 'Email members'], 'gifts' => ['fa-gift', 'Gifts & coins'], 'safety' => ['fa-shield-halved', 'Safety'], 'settings' => ['fa-sliders', 'Settings'], 'system' => ['fa-server', 'System'], 'log' => ['fa-clock-rotate-left', 'Admin log']],
    ]; ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · <?= e(site()) ?> Admin</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='26' fill='%23e11d74'/><text x='50' y='70' font-size='60' text-anchor='middle' fill='white' font-family='Arial' font-weight='bold'>Z</text></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style><?php a_css(); ?></style>
</head>
<body>
<?php if ($me): ?>
<aside class="side" id="side">
  <a class="brand" href="admin.php"><span class="mark">Z</span><span><?= e(site()) ?><small>Admin</small></span></a>
  <?php foreach ($menu as $grp => $items): ?>
    <div class="grp"><?= e($grp) ?></div>
    <?php foreach ($items as $k => $it): ?>
      <a class="nav<?= $tab === $k || ($tab === 'user' && $k === 'users') ? ' on' : '' ?>" href="<?= e(A($k)) ?>"><i class="fa-solid <?= $it[0] ?>"></i><span><?= e($it[1]) ?></span><?= !empty($cnt[$k]) ? '<em>' . $cnt[$k] . '</em>' : '' ?></a>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <div class="grp">Website</div>
  <a class="nav" href="./" target="_blank"><i class="fa-solid fa-up-right-from-square"></i><span>Open website</span></a>
</aside>
<div class="shade" onclick="document.body.classList.remove('menu')"></div>
<?php endif; ?>
<div class="main">
<?php if ($me): ?>
  <header class="top">
    <button class="burger" onclick="document.body.classList.toggle('menu')" aria-label="Menu"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <h1><?= e($title) ?></h1>
    <form class="search" method="get" action="admin.php"><input type="hidden" name="tab" value="users"><i class="fa-solid fa-magnifying-glass"></i><input name="q" placeholder="Find a member: name, email, ID…" value="<?= e($tab === 'users' ? (string)($_GET['q'] ?? '') : '') ?>"></form>
    <div class="me"><img src="<?= e(avatar($me)) ?>" alt=""><span><?= e($me['name']) ?></span><a href="admin.php?logout=1&t=<?= e(csrf()) ?>" title="Sign out" aria-label="Sign out"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg></a></div>
  </header>
<?php endif; ?>
  <div class="content">
  <?php foreach ($_SESSION['flash'] ?? [] as $f): ?><div class="flash f-<?= e($f[0]) ?>"><?= e($f[1]) ?></div><?php endforeach; $_SESSION['flash'] = []; ?>
<?php
}
function a_bottom()
{ ?>
  </div>
  <footer class="foot"><?= e(site()) ?> Admin <?= ADMIN_VERSION ?> · <?= date('Y') ?></footer>
</div>
<script><?php a_js(); ?></script>
</body></html>
<?php
}

/* ---------------- login screen ---------------- */
if (!$isAdmin) {
    a_top('Sign in', ''); ?>
  <div class="login">
    <div class="card">
      <div class="brand big"><span class="mark">Z</span><span><?= e(site()) ?><small>Admin panel</small></span></div>
      <?php if ($me): ?><p class="muted">You are signed in as <b><?= e($me['name']) ?></b>, who is not an administrator. Sign in with an admin account.</p><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="adm_login">
        <label>Email<input type="email" name="email" required autofocus></label>
        <label>Password<input type="password" name="password" required></label>
        <button class="b primary block">Sign in</button>
      </form>
      <p class="muted small">Only members with the admin role can sign in here.</p>
    </div>
  </div>
<?php
    a_bottom(); exit;
}

/* ---------------- pages ---------------- */
$titles = ['dashboard' => 'Dashboard', 'users' => 'Members', 'user' => 'Member', 'reports' => 'Reports', 'photos' => 'Photo review', 'verifications' => 'Verifications',
    'lives' => 'Live streams', 'calls' => 'Calls', 'insights' => 'App insights', 'payments' => 'Payments', 'plans' => 'Plans', 'broadcast' => 'Notify members', 'email' => 'Email members', 'gifts' => 'Gifts & coins',
    'safety' => 'Safety', 'settings' => 'Settings', 'system' => 'System', 'log' => 'Admin log'];
if (!isset($titles[$tab])) $tab = 'dashboard';
$pg = max(1, (int)($_GET['p'] ?? 1));
a_top($titles[$tab], $tab);

if ($tab === 'dashboard') {
    $k = row("SELECT COUNT(*) total, SUM(created_at >= CURDATE()) today, SUM(created_at > NOW() - INTERVAL 7 DAY) week, SUM(last_active > NOW() - INTERVAL 5 MINUTE) online,
        SUM(last_active > NOW() - INTERVAL 1 DAY) dau, SUM(premium_until > NOW()) prem, SUM(status='suspended') susp, SUM(status='banned') ban, SUM(is_verified=1) ver FROM users");
    $rev = rows("SELECT currency, SUM(amount) s, COUNT(*) c FROM payments WHERE status='approved' AND COALESCE(reviewed_at, created_at) > NOW() - INTERVAL 30 DAY GROUP BY currency");
    $gp = (int)val("SELECT COUNT(*) FROM google_purchases WHERE created_at > NOW() - INTERVAL 30 DAY");
    $msgsToday = (int)val("SELECT COUNT(*) FROM messages WHERE created_at >= CURDATE()");
    $matchesToday = (int)val("SELECT COUNT(*) FROM matches WHERE created_at >= CURDATE()");
    $callsToday = (int)val("SELECT COUNT(*) FROM calls WHERE created_at >= CURDATE() AND status<>'busy'");
    $livesNow = (int)val("SELECT COUNT(*) FROM lives WHERE status='live' AND beat_at > NOW() - INTERVAL 30 SECOND");
    $todo = [
        ['reports', 'fa-flag', 'Open reports', (int)val("SELECT COUNT(*) FROM reports WHERE status='open'")],
        ['photos', 'fa-images', 'Photos to review', (int)val("SELECT COUNT(*) FROM photos WHERE status='pending'")],
        ['verifications', 'fa-circle-check', 'Verifications', (int)val("SELECT COUNT(*) FROM verifications WHERE status='pending'")],
        ['payments', 'fa-money-bill-wave', 'Payments to check', (int)val("SELECT COUNT(*) FROM payments WHERE status='pending'")],
    ];
    $signups = days_series("SELECT DATE(created_at) d, COUNT(*) c FROM users WHERE created_at > CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)");
    $msgs = days_series("SELECT DATE(created_at) d, COUNT(*) c FROM messages WHERE created_at > CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)");
    $newest = rows("SELECT * FROM users ORDER BY id DESC LIMIT 8");
    $reports = rows("SELECT r.*, u.name dname FROM reports r LEFT JOIN users u ON u.id=r.reported_id WHERE r.status='open' ORDER BY r.id DESC LIMIT 6"); ?>
  <div class="todo"><?php foreach ($todo as $t): ?><a class="<?= $t[3] ? 'hot' : '' ?>" href="<?= e(A($t[0])) ?>"><i class="fa-solid <?= $t[1] ?>"></i><b><?= n($t[3]) ?></b><span><?= e($t[2]) ?></span></a><?php endforeach; ?></div>
  <div class="stats">
    <?php foreach ([
        ['fa-users', 'Members', $k['total'], '+' . n($k['today']) . ' today · +' . n($k['week']) . ' this week'],
        ['fa-signal', 'Online now', $k['online'], n($k['dau']) . ' active in the last 24 h'],
        ['fa-crown', 'Premium', $k['prem'], $k['total'] ? round(100 * $k['prem'] / max(1, $k['total']), 1) . '% of members' : ''],
        ['fa-coins', 'Revenue (30 days)', null, $rev ? implode(' · ', array_map(function ($r) { return money($r['s']) . ' ' . $r['currency']; }, $rev)) : 'No approved payments', n($gp) . ' Google Play purchases'],
        ['fa-comments', 'Messages today', $msgsToday, n($matchesToday) . ' new matches today'],
        ['fa-phone', 'Calls today', $callsToday, n($livesNow) . ' live right now'],
        ['fa-circle-check', 'Verified', $k['ver'], ''],
        ['fa-user-lock', 'Suspended / banned', null, n($k['susp']) . ' suspended · ' . n($k['ban']) . ' banned'],
    ] as $s): ?>
      <div class="stat"><i class="fa-solid <?= $s[0] ?>"></i><div><span><?= e($s[1]) ?></span><b><?= $s[2] === null ? e($s[3]) : n($s[2]) ?></b><?php if ($s[2] !== null && $s[3] !== ''): ?><small><?= e($s[3]) ?></small><?php elseif ($s[2] === null && isset($s[4])): ?><small><?= e($s[4]) ?></small><?php endif; ?></div></div>
    <?php endforeach; ?>
  </div>
  <div class="g2">
    <div class="card"><h3>New members · last 14 days</h3><?= bars($signups) ?></div>
    <div class="card"><h3>Messages · last 14 days</h3><?= bars($msgs) ?></div>
  </div>
  <div class="g2">
    <div class="card"><h3>Newest members <a class="more" href="<?= e(A('users')) ?>">All members ›</a></h3>
      <?php foreach ($newest as $u): ?><a class="row" href="<?= e(A('user', ['id' => $u['id']])) ?>"><img src="<?= e(avatar($u)) ?>" alt=""><span><b><?= e($u['name']) ?></b><small><?= e(trim($u['city'] . ', ' . $u['country'], ', ')) ?> · <?= e(ago($u['created_at'])) ?></small></span><?= $u['status'] !== 'active' ? chip($u['status']) : '' ?></a><?php endforeach; ?>
    </div>
    <div class="card"><h3>Open reports <a class="more" href="<?= e(A('reports')) ?>">All reports ›</a></h3>
      <?php if (!$reports) echo '<p class="muted">No open reports. 🎉</p>'; foreach ($reports as $r): ?><a class="row" href="<?= e(A('reports')) ?>"><i class="fa-solid fa-flag ico"></i><span><b><?= e(rep_title($r)) ?></b><small><?= e($r['dname'] ?: 'Deleted member') ?> · <?= e(ago($r['created_at'])) ?></small></span></a><?php endforeach; ?>
    </div>
  </div>
<?php
} elseif ($tab === 'users') {
    $qq = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
    $f = in_array($_GET['f'] ?? '', ['online', 'premium', 'free', 'verified', 'suspended', 'banned', 'admin', 'new', 'reported'], true) ? $_GET['f'] : '';
    $sort = ($_GET['s'] ?? '') === 'active' ? 'last_active DESC' : 'id DESC';
    $w = '1'; $p = [];
    if ($qq !== '') {
        if (ctype_digit($qq)) { $w = 'id=?'; $p = [(int)$qq]; }
        else { $w = "(name LIKE ? OR email LIKE ? OR country LIKE ? OR city LIKE ?)"; $l = "%$qq%"; $p = [$l, $l, $l, $l]; }
    }
    $fw = ['online' => "last_active > NOW() - INTERVAL 5 MINUTE", 'premium' => "premium_until > NOW()", 'free' => "(premium_until IS NULL OR premium_until <= NOW())", 'verified' => 'is_verified=1',
        'suspended' => "status='suspended'", 'banned' => "status='banned'", 'admin' => "role='admin'", 'new' => "created_at > NOW() - INTERVAL 7 DAY",
        'reported' => "id IN (SELECT reported_id FROM reports WHERE status='open')"];
    if ($f) $w .= ' AND ' . $fw[$f];
    $total = (int)val("SELECT COUNT(*) FROM users WHERE $w", $p);
    $list = rows("SELECT * FROM users WHERE $w ORDER BY $sort LIMIT 30 OFFSET " . (($pg - 1) * 30), $p); ?>
  <div class="bar-tools">
    <div class="pills"><?php foreach (['' => 'All', 'online' => 'Online', 'new' => 'New (7 days)', 'premium' => 'Premium', 'free' => 'Free', 'verified' => 'Verified', 'reported' => 'Reported', 'suspended' => 'Suspended', 'banned' => 'Banned', 'admin' => 'Admins'] as $k2 => $v): ?>
      <a class="<?= $f === $k2 ? 'on' : '' ?>" href="<?= e(A('users', array_filter(['f' => $k2, 'q' => $qq, 's' => $_GET['s'] ?? '']))) ?>"><?= e($v) ?></a><?php endforeach; ?></div>
    <div class="right"><a class="b" href="<?= e(A('users', array_filter(['f' => $f, 'q' => $qq, 's' => $sort === 'id DESC' ? 'active' : '']))) ?>"><i class="fa-solid fa-arrow-down-wide-short"></i> <?= $sort === 'id DESC' ? 'Newest first' : 'Last active first' ?></a>
      <a class="b" href="admin.php?export=users&t=<?= e(csrf()) ?>"><i class="fa-solid fa-file-csv"></i> Export CSV</a></div>
  </div>
  <div class="card flush"><div class="tbl"><table>
    <thead><tr><th>Member</th><th>Where</th><th>Joined</th><th>Last active</th><th>Status</th><th></th></tr></thead><tbody>
    <?php if (!$list) echo '<tr><td colspan="6" class="muted center">No members found.</td></tr>'; foreach ($list as $u): ?>
      <tr><td><a class="who" href="<?= e(A('user', ['id' => $u['id']])) ?>"><img src="<?= e(avatar($u)) ?>" alt=""><span><b><?= e($u['name']) ?><?= $u['is_verified'] ? ' <i class="fa-solid fa-circle-check v"></i>' : '' ?></b><small>#<?= (int)$u['id'] ?> · <?= e($u['email']) ?></small></span></a></td>
        <td><?= e(trim($u['city'] . ', ' . $u['country'], ', ')) ?><small class="muted block"><?= e(ucfirst((string)$u['gender'])) ?><?= age($u['dob']) ? ' · ' . age($u['dob']) : '' ?></small></td>
        <td><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
        <td><?= online($u) ? '<span class="dot"></span> Online' : e($u['last_active'] ? ago($u['last_active']) : '—') ?></td>
        <td><?= chip($u['status']) ?><?= premium($u) ? ' <span class="chip c-gold">premium</span>' : '' ?><?= $u['role'] === 'admin' ? ' <span class="chip c-admin">admin</span>' : '' ?></td>
        <td class="r"><a class="b sm" href="<?= e(A('user', ['id' => $u['id']])) ?>">Manage</a></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  <?= pager($total, 30, $pg, 'users', array_filter(['f' => $f, 'q' => $qq, 's' => $_GET['s'] ?? ''])) ?>
<?php
} elseif ($tab === 'user') {
    $uid = (int)($_GET['id'] ?? 0);
    $u = row("SELECT * FROM users WHERE id=?", [$uid]);
    if (!$u) { echo '<div class="card"><p>This member does not exist (it may have been deleted). <a href="' . e(A('users')) . '">Back to members</a></p></div>'; a_bottom(); exit; }
    $st = row("SELECT (SELECT COUNT(*) FROM likes WHERE from_id=? AND type<>'pass') likes_out, (SELECT COUNT(*) FROM likes WHERE to_id=? AND type<>'pass') likes_in,
        (SELECT COUNT(*) FROM matches WHERE user1=? OR user2=?) matches, (SELECT COUNT(*) FROM messages WHERE sender_id=?) msgs,
        (SELECT COUNT(*) FROM calls WHERE caller_id=? OR callee_id=?) calls, (SELECT COUNT(*) FROM lives WHERE host_id=?) lives,
        (SELECT COUNT(*) FROM reports WHERE reported_id=?) rep_in, (SELECT COUNT(*) FROM reports WHERE reporter_id=?) rep_out", array_fill(0, 10, $uid));
    $fc = follow_counts($uid);
    $photos = rows("SELECT * FROM photos WHERE user_id=? ORDER BY id DESC", [$uid]);
    $reps = rows("SELECT r.*, u.name rname FROM reports r LEFT JOIN users u ON u.id=r.reporter_id WHERE r.reported_id=? ORDER BY r.id DESC LIMIT 20", [$uid]);
    $evAll = rows("SELECT * FROM evidence WHERE user_id=? ORDER BY id DESC LIMIT 30", [$uid]);
    $devices = rows("SELECT device, created_at, last_used FROM api_tokens WHERE user_id=? ORDER BY COALESCE(last_used, created_at) DESC LIMIT 10", [$uid]);
    $pushN = (int)val("SELECT COUNT(*) FROM push_tokens WHERE user_id=?", [$uid]);
    $pays = rows("SELECT p.*, pl.name plan FROM payments p LEFT JOIN plans pl ON pl.id=p.plan_id WHERE p.user_id=? ORDER BY p.id DESC LIMIT 10", [$uid]);
    $gps = rows("SELECT * FROM google_purchases WHERE user_id=? ORDER BY id DESC LIMIT 10", [$uid]);
    $calls = rows("SELECT c.*, IF(c.caller_id=?, c.callee_id, c.caller_id) other, o.name oname FROM calls c LEFT JOIN users o ON o.id=IF(c.caller_id=?, c.callee_id, c.caller_id) WHERE c.caller_id=? OR c.callee_id=? ORDER BY c.id DESC LIMIT 10", [$uid, $uid, $uid, $uid]);
    $self = $uid === (int)$me['id'];
    $prem = premium($u); ?>
  <p><a href="<?= e(A('users')) ?>">‹ Members</a></p>
  <?= push_test_card() ?>
  <div class="card hero">
    <img class="big-av" src="<?= e(avatar($u)) ?>" alt="">
    <div class="grow">
      <h2><?= e($u['name']) ?><?= $u['is_verified'] ? ' <i class="fa-solid fa-circle-check v"></i>' : '' ?> <small class="muted">#<?= $uid ?></small></h2>
      <p><?= chip($u['status']) ?><?= $prem ? ' <span class="chip c-gold">premium until ' . e(date('M j, Y', strtotime($u['premium_until']))) . '</span>' : '' ?><?= $u['role'] === 'admin' ? ' <span class="chip c-admin">admin</span>' : '' ?><?= (int)$u['mod_strikes'] ? ' <span class="chip c-warn">' . (int)$u['mod_strikes'] . ' photo strikes</span>' : '' ?></p>
      <p class="muted"><?= e($u['email']) ?> · <?= e(ucfirst((string)$u['gender'])) ?><?= age($u['dob']) ? ', ' . age($u['dob']) : '' ?> · <?= e(trim($u['city'] . ', ' . $u['country'], ', ')) ?></p>
      <p class="muted small">Joined <?= e(date('M j, Y H:i', strtotime($u['created_at']))) ?> · last active <?= e($u['last_active'] ? ago($u['last_active']) : 'never') ?><?= $u['last_ip'] ? ' · IP ' . e($u['last_ip']) : '' ?><?= $u['google_sub'] ? ' · Google sign-in' : '' ?><?= $u['lang'] ? ' · app language ' . e($u['lang']) : '' ?></p>
      <?php if ($u['status'] === 'suspended'): ?><p class="warnbox"><i class="fa-solid fa-user-lock"></i> <?= e(suspended_text($u)) ?></p><?php endif; ?>
    </div>
    <a class="b" href="./?page=profile&id=<?= $uid ?>" target="_blank"><i class="fa-solid fa-up-right-from-square"></i> Public profile</a>
  </div>
  <div class="minis">
    <?php foreach ([['Likes given', $st['likes_out']], ['Likes received', $st['likes_in']], ['Matches', $st['matches']], ['Messages sent', $st['msgs']], ['Calls', $st['calls']], ['Lives', $st['lives']],
        ['Followers', $fc['followers'] ?? 0], ['Following', $fc['following'] ?? 0], ['Reports against', $st['rep_in']], ['Reports made', $st['rep_out']], ['Profile views', $u['profile_views']], ['Phones (push)', $pushN]] as $m): ?>
      <div><b><?= n($m[1]) ?></b><span><?= e($m[0]) ?></span></div><?php endforeach; ?>
  </div>
  <div class="g2">
    <div class="card"><h3>Account</h3><div class="acts">
      <?php if ($u['status'] === 'active'): ?>
        <?= $self ? '' : abtn('user_suspend', $uid, '', '<i class="fa-solid fa-user-lock"></i> Suspend', 'warn', 'Suspend ' . $u['name'] . '? The account stays suspended until you restore it.') ?>
        <?= $self ? '' : abtn('admin_user', $uid, 'ban', '<i class="fa-solid fa-ban"></i> Ban', 'danger', 'Ban ' . $u['name'] . '?') ?>
      <?php elseif ($u['status'] === 'suspended'): ?>
        <?= abtn('user_restore', $uid, '', '<i class="fa-solid fa-rotate-left"></i> Restore account', 'ok', 'Restore ' . $u['name'] . '\'s account?') ?>
        <?= abtn('admin_user', $uid, 'ban', '<i class="fa-solid fa-ban"></i> Ban', 'danger', 'Ban ' . $u['name'] . '?') ?>
      <?php else: ?>
        <?= abtn('user_restore', $uid, '', '<i class="fa-solid fa-rotate-left"></i> Unban', 'ok', 'Unban ' . $u['name'] . '?') ?>
      <?php endif; ?>
      <?= $u['is_verified'] ? abtn('admin_user', $uid, 'unverify', 'Remove verification') : abtn('admin_user', $uid, 'verify', '<i class="fa-solid fa-circle-check"></i> Verify') ?>
      <?= abtn('admin_user', $uid, 'premium', '<i class="fa-solid fa-crown"></i> Add Premium', 'gold', '', '<input type="number" name="days" value="30" min="1" max="3650" class="mini" title="Days"> <span class="muted small">days</span>') ?>
      <?= $prem ? abtn('admin_user', $uid, 'revoke_premium', 'Remove Premium', '', 'Remove Premium from ' . $u['name'] . '?') : '' ?>
      <?= $u['role'] === 'admin' ? ($self ? '' : abtn('admin_user', $uid, 'remove_admin', 'Remove admin', '', 'Remove admin rights?')) : abtn('admin_user', $uid, 'make_admin', '<i class="fa-solid fa-user-shield"></i> Make admin', '', 'Give ' . $u['name'] . ' full admin rights?') ?>
      <?= abtn('user_logout', $uid, '', '<i class="fa-solid fa-right-from-bracket"></i> Sign out everywhere', '', 'Sign ' . $u['name'] . ' out of the app and website?') ?>
      <?= abtn('push_test', $uid, '', '<i class="fa-solid fa-bell"></i> Send test push') ?>
      <?= (int)$u['mod_strikes'] ? abtn('user_strikes', $uid, '', 'Reset photo strikes') : '' ?>
      <?= $self ? '' : abtn('admin_user', $uid, 'delete', '<i class="fa-solid fa-trash"></i> Delete account', 'danger', 'Permanently delete ' . $u['name'] . ' and all their data? This cannot be undone.') ?>
    </div></div>
    <div class="card"><h3>Send a message</h3>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="user_message"><input type="hidden" name="id" value="<?= $uid ?>">
        <textarea name="message" maxlength="250" rows="3" placeholder="It appears in their notifications<?= fcm_configured() ? ' and as a push on their phone' : '' ?>…" required></textarea>
        <button class="b primary"><i class="fa-solid fa-paper-plane"></i> Send</button></form>
      <h3 class="mt">Gifts &amp; coins</h3>
      <p class="small">🪙 <b><?= n($u['coins'] ?? 0) ?></b> coins · 🎁 <b><?= n($u['gift_points'] ?? 0) ?></b> gift points (<?= n($u['gift_points_total'] ?? 0) ?> received in total<?= ($gb = gift_badge($u['gift_points_total'] ?? 0)) ? ', ' . e($gb) . ' gift star' : '' ?>) · sent <?= n($u['gifts_sent'] ?? 0) ?> coins of gifts</p>
      <form method="post" class="acts" data-confirm="Change this member's coins and gift points?"><?= csrf_field() ?><input type="hidden" name="action" value="user_wallet"><input type="hidden" name="id" value="<?= $uid ?>">
        <input class="mini" type="number" name="coins" value="0" title="Coins (+ or −)"> <span class="muted small">coins</span>
        <input class="mini" type="number" name="points" value="0" title="Gift points (+ or −)"> <span class="muted small">points</span>
        <input class="mini" style="width:150px" name="note" maxlength="60" placeholder="Reason"> <button class="b sm">Apply</button></form>
      <h3 class="mt">Send an email</h3>
      <?= (int)$u['email_notify'] ? '' : '<p class="small muted">This member turned email notifications off; a direct email from you still arrives.</p>' ?>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="user_email"><input type="hidden" name="id" value="<?= $uid ?>">
        <label>Subject<input name="subject" maxlength="150" required></label>
        <textarea name="message" rows="4" maxlength="5000" required placeholder="Hi {name}, …"></textarea>
        <button class="b"><i class="fa-solid fa-envelope"></i> Send email to <?= e($u['email']) ?></button></form>
    </div>
  </div>
  <div class="g2">
    <div class="card"><h3>Edit details</h3>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="user_edit"><input type="hidden" name="id" value="<?= $uid ?>">
        <label>Name<input name="name" value="<?= e($u['name']) ?>" maxlength="60" required></label>
        <label>Email<input type="email" name="email" value="<?= e($u['email']) ?>" required></label>
        <label>Headline<input name="headline" value="<?= e($u['headline']) ?>" maxlength="120"></label>
        <button class="b primary">Save details</button></form>
    </div>
    <div class="card"><h3>Set a new password</h3>
      <form method="post" class="form" data-confirm="Change this member's password and sign them out everywhere?"><?= csrf_field() ?><input type="hidden" name="action" value="user_password"><input type="hidden" name="id" value="<?= $uid ?>">
        <label>New password (8+ characters)<input type="text" name="password" minlength="8" autocomplete="off" required></label>
        <button class="b">Change password</button></form>
      <h3 class="mt">Signed-in devices</h3>
      <?php if (!$devices) echo '<p class="muted small">None.</p>'; foreach ($devices as $d): ?><div class="line"><i class="fa-solid fa-<?= $d['device'] === 'web' ? 'globe' : 'mobile-screen' ?>"></i> <?= e($d['device'] ?: 'app') ?> <span class="muted small">· since <?= e(date('M j, Y', strtotime($d['created_at']))) ?> · used <?= e($d['last_used'] ? ago($d['last_used']) : '—') ?></span></div><?php endforeach; ?>
    </div>
  </div>
  <div class="card"><h3>Photos (<?= count($photos) ?>)</h3>
    <div class="ph"><?php if (!$photos) echo '<p class="muted">No photos.</p>'; foreach ($photos as $p): ?>
      <div class="p"><img src="<?= e(UPLOAD_URL . rawurlencode($p['filename'])) ?>" alt="" loading="lazy"><div><?= chip($p['status']) ?><?= abtn('admin_photo_delete', $p['id'], '', '<i class="fa-solid fa-trash"></i>', 'danger sm', 'Delete this photo?') ?></div></div>
    <?php endforeach; ?></div>
  </div>
  <div class="g2">
    <div class="card"><h3>Reports about this member</h3>
      <?php if (!$reps) echo '<p class="muted">None.</p>'; foreach ($reps as $r): ?><div class="line"><?= chip($r['status']) ?> <b><?= e(rep_title($r)) ?></b> <span class="muted small">by <?= e($r['rname'] ?: 'the system') ?> · <?= e(ago($r['created_at'])) ?></span><?= $r['details'] ? '<small class="muted block">' . e(mb_substr($r['details'], 0, 220)) . '</small>' : '' ?></div><?php endforeach; ?>
      <?= $evAll ? '<h4 class="mt">Safety snapshots</h4>' . evidence_strip($evAll, 0, $uid) : '' ?>
    </div>
    <div class="card"><h3>Recent calls</h3>
      <?php if (!$calls) echo '<p class="muted">None.</p>'; foreach ($calls as $c): ?><div class="line"><i class="fa-solid fa-<?= $c['type'] === 'video' ? 'video' : 'phone' ?>"></i> <?= (int)$c['caller_id'] === $uid ? 'to' : 'from' ?> <a href="<?= e(A('user', ['id' => $c['other']])) ?>"><?= e($c['oname'] ?: 'deleted') ?></a> <?= chip($c['status']) ?> <span class="muted small"><?= (int)$c['duration'] ? gmdate('i:s', (int)$c['duration']) . ' · ' : '' ?><?= e(ago($c['created_at'])) ?></span></div><?php endforeach; ?>
    </div>
  </div>
  <?php if ($pays || $gps): ?><div class="card"><h3>Payments</h3>
    <?php foreach ($pays as $p): ?><div class="line"><?= chip($p['status']) ?> <?= money($p['amount']) ?> <?= e($p['currency']) ?> · <?= e($p['plan'] ?: ($p['item'] ?: 'plan')) ?> · <?= e($p['method']) ?> <span class="muted small"><?= e($p['reference']) ?> · <?= e(ago($p['created_at'])) ?></span></div><?php endforeach; ?>
    <?php foreach ($gps as $g): ?><div class="line"><i class="fa-brands fa-google-play"></i> <?= e($g['product_id']) ?> · <?= e($g['state']) ?> <span class="muted small"><?= e($g['order_id']) ?><?= $g['expiry'] ? ' · until ' . e(date('M j, Y', strtotime($g['expiry']))) : '' ?></span></div><?php endforeach; ?>
  </div><?php endif; ?>
<?php
} elseif ($tab === 'reports') {
    $f = ($_GET['f'] ?? 'open') === 'all' ? 'all' : 'open';
    $w = $f === 'open' ? "r.status='open'" : '1';
    $total = (int)val("SELECT COUNT(*) FROM reports r WHERE $w");
    $list = rows("SELECT r.*, d.name dname, d.status dstatus, d.photo dphoto, d.id did, s.name rname FROM reports r LEFT JOIN users d ON d.id=r.reported_id LEFT JOIN users s ON s.id=r.reporter_id WHERE $w ORDER BY r.status='open' DESC, r.id DESC LIMIT 30 OFFSET " . (($pg - 1) * 30));
    $evs = [];
    if ($list) foreach (rows("SELECT * FROM evidence WHERE report_id IN (" . implode(',', array_map(fn($r) => (int)$r['id'], $list)) . ") ORDER BY id") as $ev) $evs[(int)$ev['report_id']][] = $ev; ?>
  <div class="pills mb"><a class="<?= $f === 'open' ? 'on' : '' ?>" href="<?= e(A('reports')) ?>">Open</a><a class="<?= $f === 'all' ? 'on' : '' ?>" href="<?= e(A('reports', ['f' => 'all'])) ?>">All</a></div>
  <div class="card flush"><div class="tbl"><table><thead><tr><th>Member</th><th>Reason</th><th>From</th><th>When</th><th>Status</th><th></th></tr></thead><tbody>
    <?php if (!$list) echo '<tr><td colspan="6" class="muted center">No reports. 🎉</td></tr>'; foreach ($list as $r): ?>
      <tr><td><?php if ($r['did']): ?><a class="who" href="<?= e(A('user', ['id' => $r['did']])) ?>"><img src="<?= e(avatar(['id' => $r['did'], 'name' => $r['dname'], 'photo' => $r['dphoto']])) ?>" alt=""><span><b><?= e($r['dname']) ?></b><small><?= e($r['dstatus']) ?></small></span></a><?php else: ?><span class="muted">Deleted</span><?php endif; ?></td>
        <td><?= in_array($r['reason'], [CHILD_SAFETY_REASON, 'Appears to be under 18'], true) ? '<span class="chip c-bad">URGENT</span> ' : '' ?><b><?= e(rep_title($r)) ?></b><?= $r['details'] ? '<small class="muted block">' . nl2br(e(mb_substr($r['details'], 0, 500))) . '</small>' : '' ?><?= evidence_strip($evs[(int)$r['id']] ?? [], (int)$r['id']) ?></td>
        <td><?= e($r['rname'] ?: ((int)$r['reporter_id'] ? 'System' : 'Deleted member')) ?></td><td><small><?= e(date('M j, H:i', strtotime($r['created_at']))) ?></small></td><td><?= chip($r['status']) ?></td>
        <td class="r acts"><?php if ($r['status'] === 'open'): ?>
          <?php if ($r['reason'] === AUTO_NUDITY_REASON && in_array($r['dstatus'], ['banned', 'suspended'], true)): ?><?= abtn('admin_report', $r['id'], 'unban', 'Restore (false alarm)', 'ok sm', 'Restore this member\'s account?') ?><?php endif; ?>
          <?= abtn('admin_report', $r['id'], 'ban', 'Ban', 'danger sm', 'Ban this member?') ?><?= abtn('admin_report', $r['id'], 'resolve', 'Resolve', 'sm') ?><?= abtn('admin_report', $r['id'], 'dismiss', 'Dismiss', 'sm') ?>
        <?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  <?= pager($total, 30, $pg, 'reports', ['f' => $f]) ?>
<?php
} elseif ($tab === 'photos') {
    $queue = rows("SELECT p.*, u.name, u.mod_strikes FROM photos p JOIN users u ON u.id=p.user_id WHERE p.status='pending' ORDER BY p.id ASC LIMIT 60");
    $recent = rows("SELECT p.*, u.name FROM photos p JOIN users u ON u.id=p.user_id WHERE p.status='approved' ORDER BY p.id DESC LIMIT 48"); ?>
  <div class="card"><h3>Waiting for review (<?= count($queue) ?>)</h3>
    <div class="ph"><?php if (!$queue) echo '<p class="muted">Nothing to review. New photos the safety check is unsure about appear here.</p>'; foreach ($queue as $p): ?>
      <div class="p big"><img src="<?= e(UPLOAD_URL . rawurlencode($p['filename'])) ?>" alt=""><div class="col"><a href="<?= e(A('user', ['id' => $p['user_id']])) ?>"><b><?= e($p['name']) ?></b></a><small class="muted"><?= e($p['mod_note'] ?: '') ?><?= $p['mod_score'] !== null ? ' · score ' . e($p['mod_score']) : '' ?><?= (int)$p['mod_strikes'] ? ' · ' . (int)$p['mod_strikes'] . ' strikes' : '' ?></small>
        <span><?= abtn('admin_photo_review', $p['id'], 'approve', '<i class="fa-solid fa-check"></i> Approve', 'ok sm') ?><?= abtn('admin_photo_review', $p['id'], 'reject', '<i class="fa-solid fa-xmark"></i> Reject', 'danger sm') ?></span></div></div>
    <?php endforeach; ?></div></div>
  <div class="card"><h3>Recently published</h3>
    <div class="ph"><?php foreach ($recent as $p): ?><div class="p"><img src="<?= e(UPLOAD_URL . rawurlencode($p['filename'])) ?>" alt="" loading="lazy"><div><a class="small" href="<?= e(A('user', ['id' => $p['user_id']])) ?>"><?= e($p['name']) ?></a><?= abtn('admin_photo_delete', $p['id'], '', '<i class="fa-solid fa-trash"></i>', 'danger sm', 'Delete this photo?') ?></div></div><?php endforeach; ?></div></div>
<?php
} elseif ($tab === 'verifications') {
    $list = rows("SELECT v.*, u.name, u.photo, u.id uid, u.verify_paid FROM verifications v JOIN users u ON u.id=v.user_id WHERE v.status='pending' ORDER BY u.verify_paid DESC, v.id ASC LIMIT 40");
    if (!$list) echo '<div class="card"><p class="muted">No selfies waiting. New verification requests appear here.</p></div>';
    foreach ($list as $v): $ph = rows("SELECT filename FROM photos WHERE user_id=? AND status='approved' ORDER BY id LIMIT 3", [$v['uid']]); ?>
  <div class="card ver"><div class="vs"><figure><img src="<?= e(UPLOAD_URL . rawurlencode((string)$v['filename'])) ?>" alt=""><figcaption>Selfie</figcaption></figure>
    <?php foreach ($ph as $p): ?><figure><img src="<?= e(UPLOAD_URL . rawurlencode($p['filename'])) ?>" alt=""><figcaption>Profile photo</figcaption></figure><?php endforeach; ?></div>
    <div class="vrow"><a href="<?= e(A('user', ['id' => $v['uid']])) ?>"><b><?= e($v['name']) ?></b></a><?= $v['verify_paid'] ? ' <span class="chip c-gold">paid</span>' : '' ?> <span class="muted small"><?= e(ago($v['created_at'])) ?></span>
      <span class="r"><?= abtn('admin_verification', $v['id'], 'approve', '<i class="fa-solid fa-circle-check"></i> Same person — verify', 'ok') ?><?= abtn('admin_verification', $v['id'], 'reject', 'Reject', 'danger') ?></span></div></div>
<?php endforeach;
} elseif ($tab === 'lives') {
    $now = rows("SELECT l.*, u.name, u.photo, u.id uid, (SELECT COUNT(*) FROM live_viewers v WHERE v.live_id=l.id AND v.left_at IS NULL) watching FROM lives l JOIN users u ON u.id=l.host_id WHERE l.status='live' ORDER BY l.id DESC");
    $hist = rows("SELECT l.*, u.name FROM lives l LEFT JOIN users u ON u.id=l.host_id WHERE l.status='ended' ORDER BY l.id DESC LIMIT 40");
    $s = row("SELECT COUNT(*) c, COALESCE(SUM(peak),0) p, COALESCE(SUM(hearts),0) h, COALESCE(SUM(TIMESTAMPDIFF(MINUTE, started_at, COALESCE(ended_at, NOW()))),0) m FROM lives WHERE started_at > NOW() - INTERVAL 30 DAY"); ?>
  <div class="stats">
    <div class="stat"><i class="fa-solid fa-tower-broadcast"></i><div><span>Live now</span><b><?= count($now) ?></b><small><?= cfg('LIVEKIT_URL') !== '' ? 'through the live video server' : 'phone to phone (no live server set)' ?></small></div></div>
    <div class="stat"><i class="fa-solid fa-video"></i><div><span>Lives (30 days)</span><b><?= n($s['c']) ?></b><small><?= n($s['m']) ?> minutes in total</small></div></div>
    <div class="stat"><i class="fa-solid fa-eye"></i><div><span>Viewers at most (sum)</span><b><?= n($s['p']) ?></b></div></div>
    <div class="stat"><i class="fa-solid fa-heart"></i><div><span>Hearts (30 days)</span><b><?= n($s['h']) ?></b></div></div>
  </div>
  <div class="card flush"><h3 class="pad">Live right now</h3><div class="tbl"><table><thead><tr><th>Host</th><th>Title</th><th>Watching</th><th>Started</th><th>Mode</th><th></th></tr></thead><tbody>
    <?php if (!$now) echo '<tr><td colspan="6" class="muted center">No one is live right now.</td></tr>'; foreach ($now as $l): ?>
      <tr><td><a class="who" href="<?= e(A('user', ['id' => $l['uid']])) ?>"><img src="<?= e(avatar($l)) ?>" alt=""><span><b><?= e($l['name']) ?></b></span></a></td><td><?= e($l['title'] ?: '—') ?></td>
        <td><?= n($l['watching']) ?> <span class="muted small">(max <?= n($l['peak']) ?>)</span></td><td><?= e(ago($l['started_at'])) ?></td><td><?= $l['mode'] === 'sfu' ? 'Live server' : 'Phone to phone' ?></td>
        <td class="r acts"><a class="b sm" href="./?page=live&id=<?= (int)$l['id'] ?>" target="_blank"><i class="fa-solid fa-eye"></i> Watch</a><?= abtn('live_end', $l['id'], '', '<i class="fa-solid fa-stop"></i> End live', 'danger sm', 'End this live for the host and every viewer?') ?></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  <div class="card flush"><h3 class="pad">Recent lives</h3><div class="tbl"><table><thead><tr><th>Host</th><th>Title</th><th>Viewers at most</th><th>Hearts</th><th>Length</th><th>Ended</th></tr></thead><tbody>
    <?php if (!$hist) echo '<tr><td colspan="6" class="muted center">No lives yet.</td></tr>'; foreach ($hist as $l): $mins = $l['ended_at'] ? max(0, (int)round((strtotime($l['ended_at']) - strtotime($l['started_at'])) / 60)) : 0; ?>
      <tr><td><a href="<?= e(A('user', ['id' => $l['host_id']])) ?>"><?= e($l['name'] ?: 'Deleted') ?></a></td><td><?= e($l['title'] ?: '—') ?></td><td><?= n($l['peak']) ?></td><td><?= n($l['hearts']) ?></td><td><?= $mins ?> min</td>
        <td><?= e(ago($l['ended_at'] ?: $l['started_at'])) ?> <?= $l['end_reason'] && $l['end_reason'] !== 'host' ? '<span class="chip ' . ($l['end_reason'] === 'safety' ? 'c-bad' : 'c-mute') . '">' . e($l['end_reason']) . '</span>' : '' ?></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
<?php
} elseif ($tab === 'calls') {
    $d = max(1, min(90, (int)($_GET['days'] ?? 7)));
    $s = row("SELECT COUNT(*) total, SUM(status='ended' AND duration>0) answered, SUM(status IN ('missed','cancelled')) missed, SUM(status='rejected') rejected, SUM(type='video') video,
        COALESCE(SUM(duration),0) secs, COALESCE(AVG(NULLIF(duration,0)),0) avgsecs FROM calls WHERE status<>'busy' AND created_at > NOW() - INTERVAL $d DAY");
    $live = rows("SELECT c.*, a.name aname, b.name bname FROM calls c LEFT JOIN users a ON a.id=c.caller_id LEFT JOIN users b ON b.id=c.callee_id WHERE c.status IN ('ringing','accepted') ORDER BY c.id DESC");
    $recent = rows("SELECT c.*, a.name aname, b.name bname FROM calls c LEFT JOIN users a ON a.id=c.caller_id LEFT JOIN users b ON b.id=c.callee_id WHERE c.status<>'busy' ORDER BY c.id DESC LIMIT 60");
    $fmt = function ($x) { $x = (int)$x; return $x >= 3600 ? floor($x / 3600) . 'h ' . floor($x % 3600 / 60) . 'm' : floor($x / 60) . 'm ' . ($x % 60) . 's'; };
    $series = days_series("SELECT DATE(created_at) d, COUNT(*) c FROM calls WHERE status<>'busy' AND created_at > CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)"); ?>
  <div class="pills mb"><?php foreach ([1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days'] as $k2 => $v): ?><a class="<?= $d === $k2 ? 'on' : '' ?>" href="<?= e(A('calls', ['days' => $k2])) ?>"><?= $v ?></a><?php endforeach; ?></div>
  <div class="stats">
    <div class="stat"><i class="fa-solid fa-phone"></i><div><span>Calls</span><b><?= n($s['total']) ?></b><small><?= n($s['video']) ?> video</small></div></div>
    <div class="stat"><i class="fa-solid fa-phone-volume"></i><div><span>Answered</span><b><?= (int)$s['total'] ? round(100 * (int)$s['answered'] / (int)$s['total']) : 0 ?>%</b><small><?= n($s['missed']) ?> missed · <?= n($s['rejected']) ?> declined</small></div></div>
    <div class="stat"><i class="fa-solid fa-stopwatch"></i><div><span>Talk time</span><b><?= $fmt($s['secs']) ?></b><small>average <?= $fmt($s['avgsecs']) ?></small></div></div>
    <div class="stat"><i class="fa-solid fa-server"></i><div><span>Call relay</span><b><?= cfg('TURN_URLS') !== '' ? 'On' : 'Off' ?></b><small><?= cfg('TURN_URLS') !== '' ? 'calls on strict networks go through your VPS' : 'set TURN_URLS in config.php' ?></small></div></div>
  </div>
  <div class="card"><h3>Calls · last 14 days</h3><?= bars($series) ?></div>
  <?php if ($live): ?><div class="card flush"><h3 class="pad">Happening now</h3><div class="tbl"><table><tbody>
    <?php foreach ($live as $c): ?><tr><td><i class="fa-solid fa-<?= $c['type'] === 'video' ? 'video' : 'phone' ?>"></i> <a href="<?= e(A('user', ['id' => $c['caller_id']])) ?>"><?= e($c['aname']) ?></a> → <a href="<?= e(A('user', ['id' => $c['callee_id']])) ?>"><?= e($c['bname']) ?></a></td><td><?= chip($c['status']) ?></td><td><?= e(ago($c['created_at'])) ?></td><td class="r"><?= abtn('call_end', $c['id'], '', 'End call', 'danger sm', 'End this call?') ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div><?php endif; ?>
  <div class="card flush"><h3 class="pad">Recent calls</h3><div class="tbl"><table><thead><tr><th>Caller → called</th><th>Type</th><th>Status</th><th>Length</th><th>When</th></tr></thead><tbody>
    <?php if (!$recent) echo '<tr><td colspan="5" class="muted center">No calls yet.</td></tr>'; foreach ($recent as $c): ?>
      <tr><td><a href="<?= e(A('user', ['id' => $c['caller_id']])) ?>"><?= e($c['aname'] ?: 'Deleted') ?></a> → <a href="<?= e(A('user', ['id' => $c['callee_id']])) ?>"><?= e($c['bname'] ?: 'Deleted') ?></a></td><td><?= e($c['type']) ?></td><td><?= chip($c['status']) ?></td>
        <td><?= (int)$c['duration'] ? gmdate((int)$c['duration'] >= 3600 ? 'G:i:s' : 'i:s', (int)$c['duration']) : '—' ?></td><td><?= e(date('M j, H:i', strtotime($c['created_at']))) ?></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
<?php
} elseif ($tab === 'insights') {
    $d = max(1, min(90, (int)($_GET['days'] ?? 7)));
    $since = "NOW() - INTERVAL $d DAY";
    $dau = (int)val("SELECT COUNT(DISTINCT COALESCE(user_id, device)) FROM app_events WHERE created_at > NOW() - INTERVAL 1 DAY");
    $active = (int)val("SELECT COUNT(DISTINCT COALESCE(user_id, device)) FROM app_events WHERE created_at > $since");
    $evs = rows("SELECT name, COUNT(*) c, COUNT(DISTINCT COALESCE(user_id, device)) u FROM app_events WHERE created_at > $since GROUP BY name ORDER BY c DESC LIMIT 25");
    $daily = days_series("SELECT DATE(created_at) d, COUNT(DISTINCT COALESCE(user_id, device)) c FROM app_events WHERE created_at > CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)");
    $langs = rows("SELECT lang, COUNT(*) c FROM users WHERE lang IS NOT NULL GROUP BY lang ORDER BY c DESC LIMIT 12");
    $vers = rows("SELECT app_version v, SUM(count) c FROM app_errors WHERE last_seen > $since AND app_version IS NOT NULL AND app_version<>'' GROUP BY app_version ORDER BY c DESC LIMIT 6");
    $errs = rows("SELECT * FROM app_errors ORDER BY last_seen DESC LIMIT 40");
    $countries = rows("SELECT country, COUNT(*) c FROM users WHERE status='active' AND country IS NOT NULL AND country<>'' GROUP BY country ORDER BY c DESC LIMIT 10"); ?>
  <div class="pills mb"><?php foreach ([1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days'] as $k2 => $v): ?><a class="<?= $d === $k2 ? 'on' : '' ?>" href="<?= e(A('insights', ['days' => $k2])) ?>"><?= $v ?></a><?php endforeach; ?></div>
  <div class="stats">
    <div class="stat"><i class="fa-solid fa-mobile-screen"></i><div><span>App users today</span><b><?= n($dau) ?></b></div></div>
    <div class="stat"><i class="fa-solid fa-users"></i><div><span>App users (<?= $d ?> days)</span><b><?= n($active) ?></b></div></div>
    <div class="stat"><i class="fa-solid fa-bug"></i><div><span>App errors (<?= $d ?> days)</span><b><?= n(val("SELECT COALESCE(SUM(count),0) FROM app_errors WHERE last_seen > $since")) ?></b></div></div>
    <div class="stat"><i class="fa-solid fa-language"></i><div><span>Languages in use</span><b><?= count($langs) ?></b><small><?= e(implode(', ', array_map(function ($x) { return $x['lang'] . ' ' . $x['c']; }, array_slice($langs, 0, 6)))) ?></small></div></div>
  </div>
  <div class="g2">
    <div class="card"><h3>Daily app users · last 14 days</h3><?= bars($daily) ?></div>
    <div class="card"><h3>Members by country</h3><?php $mx = max(1, (int)($countries[0]['c'] ?? 1)); foreach ($countries as $c): ?><div class="hb"><span><?= e($c['country']) ?></span><i><em style="width:<?= round(100 * $c['c'] / $mx) ?>%"></em></i><b><?= n($c['c']) ?></b></div><?php endforeach; ?><?= $countries ? '' : '<p class="muted">No members yet.</p>' ?></div>
  </div>
  <div class="g2">
    <div class="card"><h3>Top screens & actions</h3><?php if (!$evs) echo '<p class="muted">No app activity yet.</p>'; $mx = max(1, (int)($evs[0]['c'] ?? 1)); foreach ($evs as $x): ?><div class="hb"><span><?= e(str_replace('_', ' ', $x['name'])) ?></span><i><em style="width:<?= round(100 * $x['c'] / $mx) ?>%"></em></i><b><?= n($x['c']) ?> <small class="muted">· <?= n($x['u']) ?> users</small></b></div><?php endforeach; ?></div>
    <div class="card"><h3>App errors <?= $errs ? abtn('admin_errors', 0, 'clear', 'Clear all', 'sm right', 'Delete every error report?') : '' ?></h3>
      <?php if ($vers): ?><p class="muted small">By app version: <?= e(implode(' · ', array_map(function ($x) { return $x['v'] . ' (' . $x['c'] . ')'; }, $vers))) ?></p><?php endif; ?>
      <?php if (!$errs) echo '<p class="muted">No errors reported. 🎉</p>'; foreach ($errs as $x): ?>
        <details class="err"><summary><b><?= n($x['count']) ?>×</b> <?= e(mb_substr($x['message'], 0, 120)) ?> <small class="muted"><?= e($x['app_version']) ?> · <?= e(ago($x['last_seen'] ?: $x['first_seen'])) ?></small></summary>
          <pre><?= e((string)$x['stack']) ?></pre><p class="muted small"><?= e($x['kind']) ?> · <?= e($x['os']) ?> · <?= e($x['device']) ?></p><?= abtn('admin_errors', $x['id'], 'fixed', 'Mark fixed', 'sm') ?></details>
      <?php endforeach; ?></div>
  </div>
<?php
} elseif ($tab === 'payments') {
    $pending = rows("SELECT p.*, u.name, u.email, pl.name plan, pl.days FROM payments p JOIN users u ON u.id=p.user_id LEFT JOIN plans pl ON pl.id=p.plan_id WHERE p.status='pending' ORDER BY p.id ASC");
    $hist = rows("SELECT p.*, u.name, pl.name plan FROM payments p LEFT JOIN users u ON u.id=p.user_id LEFT JOIN plans pl ON pl.id=p.plan_id WHERE p.status<>'pending' ORDER BY p.id DESC LIMIT 40");
    $gp = rows("SELECT g.*, u.name FROM google_purchases g LEFT JOIN users u ON u.id=g.user_id ORDER BY g.id DESC LIMIT 40");
    $rev = rows("SELECT DATE_FORMAT(COALESCE(reviewed_at, created_at), '%Y-%m') m, currency, SUM(amount) s, COUNT(*) c FROM payments WHERE status='approved' GROUP BY m, currency ORDER BY m DESC LIMIT 12"); ?>
  <div class="card flush"><h3 class="pad">Waiting for approval (<?= count($pending) ?>)</h3><div class="tbl"><table><thead><tr><th>Member</th><th>For</th><th>Amount</th><th>Method / reference</th><th>Sent</th><th></th></tr></thead><tbody>
    <?php if (!$pending) echo '<tr><td colspan="6" class="muted center">No payments to check.</td></tr>'; foreach ($pending as $p): ?>
      <tr><td><a href="<?= e(A('user', ['id' => $p['user_id']])) ?>"><b><?= e($p['name']) ?></b></a><small class="muted block"><?= e($p['email']) ?></small></td><td><?= e($p['item'] ?: ($p['plan'] . ($p['days'] ? ' · ' . $p['days'] . ' days' : ''))) ?></td>
        <td><b><?= money($p['amount']) ?> <?= e($p['currency']) ?></b></td><td><?= e($p['method']) ?><small class="muted block"><?= e($p['reference']) ?></small></td><td><?= e(ago($p['created_at'])) ?></td>
        <td class="r acts"><?= abtn('admin_payment', $p['id'], 'approve', '<i class="fa-solid fa-check"></i> Approve', 'ok sm', 'Approve this payment? The member gets what they paid for at once.') ?><?= abtn('admin_payment', $p['id'], 'reject', 'Reject', 'danger sm', 'Reject this payment?') ?></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  <div class="g2">
    <div class="card"><h3>Revenue by month (approved)</h3><?php if (!$rev) echo '<p class="muted">None yet.</p>'; foreach ($rev as $r): ?><div class="line"><b><?= e(date('F Y', strtotime($r['m'] . '-01'))) ?></b> · <?= money($r['s']) ?> <?= e($r['currency']) ?> <span class="muted small">(<?= n($r['c']) ?> payments)</span></div><?php endforeach; ?></div>
    <div class="card"><h3>Google Play purchases</h3><?php if (!$gp) echo '<p class="muted">None yet.</p>'; foreach ($gp as $g): ?><div class="line"><i class="fa-brands fa-google-play"></i> <a href="<?= e(A('user', ['id' => $g['user_id']])) ?>"><?= e($g['name'] ?: 'Deleted') ?></a> · <?= e($g['product_id']) ?> · <?= e($g['state']) ?> <span class="muted small"><?= e($g['order_id']) ?> · <?= e(ago($g['created_at'])) ?></span></div><?php endforeach; ?></div>
  </div>
  <div class="card flush"><h3 class="pad">History</h3><div class="tbl"><table><thead><tr><th>Member</th><th>For</th><th>Amount</th><th>Method</th><th>Status</th><th>When</th></tr></thead><tbody>
    <?php foreach ($hist as $p): ?><tr><td><a href="<?= e(A('user', ['id' => $p['user_id']])) ?>"><?= e($p['name'] ?: 'Deleted') ?></a></td><td><?= e($p['item'] ?: $p['plan']) ?></td><td><?= money($p['amount']) ?> <?= e($p['currency']) ?></td><td><?= e($p['method']) ?></td><td><?= chip($p['status']) ?></td><td><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td></tr><?php endforeach; ?>
    <?php if (!$hist) echo '<tr><td colspan="6" class="muted center">No payments yet.</td></tr>'; ?></tbody></table></div></div>
<?php
} elseif ($tab === 'plans') {
    $plans = rows("SELECT p.*, (SELECT COUNT(*) FROM payments x WHERE x.plan_id=p.id AND x.status='approved') sold FROM plans p ORDER BY sort, id");
    $edit = isset($_GET['edit']) ? row("SELECT * FROM plans WHERE id=?", [(int)$_GET['edit']]) : null; ?>
  <div class="g2">
    <div class="card flush"><h3 class="pad">Premium plans</h3><div class="tbl"><table><thead><tr><th>Plan</th><th>Length</th><th>Price</th><th>Google Play ID</th><th>Sold</th><th></th></tr></thead><tbody>
      <?php if (!$plans) echo '<tr><td colspan="6" class="muted center">No plans yet.</td></tr>'; foreach ($plans as $p): ?>
        <tr><td><b><?= e($p['name']) ?></b> <?= $p['active'] ? '' : '<span class="chip c-mute">hidden</span>' ?></td><td><?= (int)$p['days'] ?> days</td><td><?= money($p['price']) ?> <?= e($p['currency']) ?></td><td><small><?= e($p['google_product_id'] ?: '—') ?></small></td><td><?= n($p['sold']) ?></td>
          <td class="r acts"><a class="b sm" href="<?= e(A('plans', ['edit' => $p['id']])) ?>">Edit</a><?= abtn('admin_plan_delete', $p['id'], '', '<i class="fa-solid fa-trash"></i>', 'danger sm', 'Delete the plan "' . $p['name'] . '"?') ?></td></tr>
      <?php endforeach; ?></tbody></table></div></div>
    <div class="card"><h3><?= $edit ? 'Edit "' . e($edit['name']) . '"' : 'Add a plan' ?></h3>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="admin_plan_save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <label>Name<input name="name" value="<?= e($edit['name'] ?? '') ?>" maxlength="60" required placeholder="1 month"></label>
        <div class="two"><label>Days<input type="number" name="days" value="<?= (int)($edit['days'] ?? 30) ?>" min="1"></label><label>Order<input type="number" name="sort" value="<?= (int)($edit['sort'] ?? 0) ?>"></label></div>
        <div class="two"><label>Price<input type="number" step="0.01" min="0" name="price" value="<?= e($edit['price'] ?? '') ?>"></label><label>Currency<input name="currency" value="<?= e($edit['currency'] ?? 'USD') ?>" maxlength="8"></label></div>
        <label>Google Play product ID<input name="google_product_id" value="<?= e($edit['google_product_id'] ?? '') ?>" placeholder="premium_month"></label>
        <label>Features (one per line)<textarea name="features" rows="4"><?= e($edit['features'] ?? '') ?></textarea></label>
        <label class="check"><input type="checkbox" name="active" value="1"<?= !$edit || $edit['active'] ? ' checked' : '' ?>> Show this plan to members</label>
        <button class="b primary"><?= $edit ? 'Save plan' : 'Add plan' ?></button><?= $edit ? ' <a class="b" href="' . e(A('plans')) . '">Cancel</a>' : '' ?></form>
    </div>
  </div>
<?php
} elseif ($tab === 'broadcast') {
    $j = json_decode((string)setting('adm_broadcast', ''), true);
    $countries = array_column(rows("SELECT DISTINCT country FROM users WHERE status='active' AND country IS NOT NULL AND country<>'' ORDER BY country"), 'country');
    $recent = rows("SELECT data, COUNT(*) c, MAX(created_at) at FROM notifications WHERE type='system' AND from_id IS NULL GROUP BY data ORDER BY at DESC LIMIT 10"); ?>
  <div class="g2">
    <div class="card"><h3>Send a notification</h3>
      <form method="post" class="form" data-confirm="Send this to the chosen members?"><?= csrf_field() ?><input type="hidden" name="action" value="broadcast_start">
        <label>Title (push only)<input name="title" maxlength="60" placeholder="<?= e(site()) ?>"></label>
        <label>Message<textarea name="message" maxlength="250" rows="4" required placeholder="Habari! New this week…"></textarea></label>
        <label>Who gets it<select name="audience" onchange="document.getElementById('bcCountry').hidden = this.value !== 'country'">
          <option value="all">Everyone (active members)</option><option value="premium">Premium members</option><option value="free">Free members</option>
          <option value="new">New members (last 7 days)</option><option value="inactive">Not seen for 14+ days</option><option value="country">One country…</option></select></label>
        <label id="bcCountry" hidden>Country<select name="country"><?php foreach ($countries as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></label>
        <label class="check"><input type="checkbox" name="push" value="1"<?= fcm_configured() ? ' checked' : ' disabled' ?>> Also send as a push notification to their phones<?= fcm_configured() ? '' : ' (push is not set up in config.php)' ?></label>
        <button class="b primary"><i class="fa-solid fa-bullhorn"></i> Send</button></form>
    </div>
    <div class="card"><h3>Latest send</h3>
      <?php if (!$j): ?><p class="muted">Nothing sent yet.</p><?php else: ?>
        <p><b><?= e($j['msg']) ?></b></p><p class="muted small"><?= n($j['inapp']) ?> members in the app and website · <?= e(date('M j, H:i', strtotime($j['at']))) ?></p>
        <?php if ($j['push']): ?><div class="prog" id="bcProg" data-done="<?= $j['done'] ? '1' : '0' ?>"><i style="width:<?= $j['total'] ? round(100 * $j['sent'] / $j['total']) : 100 ?>%"></i></div>
          <p class="small" id="bcText">Push: <?= n($j['sent']) ?> of <?= n($j['total']) ?> phones<?= $j['done'] ? ' — done.' : ' — sending… keep this page open.' ?></p><?php endif; ?>
      <?php endif; ?>
      <h3 class="mt">Earlier announcements</h3><?php if (!$recent) echo '<p class="muted small">None.</p>'; foreach ($recent as $r): ?><div class="line"><?= e(mb_substr($r['data'], 0, 90)) ?> <span class="muted small">· <?= n($r['c']) ?> members · <?= e(ago($r['at'])) ?></span></div><?php endforeach; ?>
    </div>
  </div>
<?php
} elseif ($tab === 'email') {
    $j = email_job();
    $d = $_SESSION['email_draft'] ?? []; unset($_SESSION['email_draft']);
    $countries = array_column(rows("SELECT DISTINCT country FROM users WHERE status='active' AND country IS NOT NULL AND country<>'' ORDER BY country"), 'country');
    $allow = (int)val("SELECT COUNT(*) FROM users WHERE status='active' AND email_notify=1");
    $running = $j && empty($j['done']) && empty($j['cancelled']);
    $dv = function ($k, $def = '') use ($d) { return e($d[$k] ?? $def); }; ?>
  <?php if (!mail_smtp_ready()): ?><div class="card warnbox"><b><i class="fa-solid fa-triangle-exclamation"></i> Emails are sent with PHP mail() for now, and many will land in spam.</b>
    <p class="small">To send through your own email account: upload the <b>PHPMailer</b> folder next to index.php and fill MAIL_HOST, MAIL_USER and MAIL_PASS in config.php. Missing: <?= e(implode(', ', mail_missing())) ?>. Then try <a href="<?= e(A('system')) ?>">System → Send test email</a>.</p></div><?php endif; ?>
  <div class="g2">
    <div class="card"><h3>Write an email</h3>
      <form method="post" class="form" id="emailForm" data-confirm="Send this email to the chosen members?"><?= csrf_field() ?>
        <label>Subject<input name="subject" maxlength="150" required value="<?= $dv('subject') ?>" placeholder="Habari! New on <?= e(site()) ?> this week"></label>
        <label>Message<textarea name="message" rows="9" maxlength="8000" required placeholder="Hi {name},&#10;&#10;…"><?= $dv('body') ?></textarea></label>
        <p class="muted small" style="margin:-6px 0 12px">Write {name} (in the subject or message) for each member's first name. Leave an empty line between paragraphs. Web addresses become links.</p>
        <div class="two"><label>Button text (optional)<input name="btn" maxlength="40" value="<?= $dv('btn') ?>" placeholder="Open ZAVENTRA"></label><label>Button link<input name="url" maxlength="300" value="<?= $dv('url', mail_base()) ?>" placeholder="https://…"></label></div>
        <div class="two"><label>Who gets it<select name="audience" id="emAud">
          <?php foreach (['all' => 'Everyone (active members)', 'premium' => 'Premium members', 'free' => 'Free members', 'new' => 'New members (last 7 days)', 'inactive' => 'Not seen for 14+ days', 'country' => 'One country…'] as $k2 => $v2): ?><option value="<?= $k2 ?>"<?= ($d['aud'] ?? '') === $k2 ? ' selected' : '' ?>><?= $v2 ?></option><?php endforeach; ?></select></label>
          <label>Speed<select name="rate"><?php foreach ([100 => '100 per hour', 200 => '200 per hour', 300 => '300 per hour (safe for most cPanel hosting)', 500 => '500 per hour', 1000 => '1,000 per hour', 0 => 'As fast as possible'] as $k2 => $v2): ?><option value="<?= $k2 ?>"<?= (int)($d['rate'] ?? 300) === $k2 ? ' selected' : '' ?>><?= $v2 ?></option><?php endforeach; ?></select></label></div>
        <label id="emCountry"<?= ($d['aud'] ?? '') === 'country' ? '' : ' hidden' ?>>Country<select name="country"><?php foreach ($countries as $c): ?><option<?= ($d['country'] ?? '') === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label>
        <p class="small"><b id="emCount">…</b> members will get it. Members who turned email notifications off are always skipped, and every email has an unsubscribe link.</p>
        <div class="acts"><button type="button" class="b" id="emPreview"><i class="fa-solid fa-eye"></i> Preview</button>
          <button class="b" name="action" value="email_testme" formnovalidate data-noconfirm><i class="fa-solid fa-flask"></i> Send test to me</button>
          <button class="b primary" name="action" value="email_start"<?= $running ? ' disabled title="Another email is still being sent"' : '' ?>><i class="fa-solid fa-paper-plane"></i> Start sending</button></div>
      </form>
    </div>
    <div class="card"><h3><?= $running ? 'Sending now' : 'Latest email' ?></h3>
      <?php if (!$j): ?><p class="muted">Nothing sent yet. <?= n($allow) ?> active members allow emails.</p><?php else: $pct = $j['total'] ? min(100, round(100 * ($j['sent'] + $j['failed']) / $j['total'])) : 100; ?>
        <p><b><?= e($j['subject']) ?></b></p>
        <p class="muted small">Started <?= e(ago(date('Y-m-d H:i:s', strtotime($j['at'])))) ?> · <?= $j['rate'] ? n($j['rate']) . ' per hour' : 'full speed' ?></p>
        <div class="prog" id="emProg" data-run="<?= $running && empty($j['paused']) ? '1' : '0' ?>"><i style="width:<?= $pct ?>%"></i></div>
        <p class="small" id="emText"><?= n($j['sent']) ?> sent<?= $j['failed'] ? ' · ' . n($j['failed']) . ' failed' : '' ?> of <?= n($j['total']) ?><?= !empty($j['cancelled']) ? ' — cancelled.' : (!empty($j['done']) ? ' — done.' : '') ?></p>
        <?php if ($running && !empty($j['paused'])): ?><p class="warnbox"><i class="fa-solid fa-circle-pause"></i> Paused: <?= e($j['paused']) ?></p><?php endif; ?>
        <?php if (!empty($j['errors'])): ?><details class="err"><summary>Last problems (<?= count($j['errors']) ?>)</summary><pre><?= e(implode("\n", $j['errors'])) ?></pre></details><?php endif; ?>
        <?php if ($running): ?><div class="acts mt">
          <button type="button" class="b" id="emPause"<?= empty($j['paused']) ? '' : ' hidden' ?>><i class="fa-solid fa-pause"></i> Pause</button>
          <?= abtn('email_resume', 0, '', '<i class="fa-solid fa-play"></i> Continue', 'ok', '', '') ?>
          <?= abtn('email_cancel', 0, '', '<i class="fa-solid fa-xmark"></i> Cancel', 'danger', 'Stop sending this email?') ?></div>
          <p class="muted small mt">Keep this page open while it sends. Closing it pauses sending; open this page again to continue.</p><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="card" id="emPrevCard" hidden><h3>Preview <span class="muted small" id="emPrevSub"></span></h3><iframe id="emFrame" style="width:100%;height:560px;border:1px solid var(--line);border-radius:12px;background:#f6f3fa" sandbox></iframe></div>
<?php
} elseif ($tab === 'gifts') {
    $sold = row("SELECT COALESCE(SUM(coins),0) c, COUNT(*) n FROM coin_log WHERE kind='buy' AND created_at > NOW() - INTERVAL 30 DAY");
    $sent = row("SELECT COUNT(*) n, COALESCE(SUM(coins),0) c, COALESCE(SUM(points),0) p FROM gifts WHERE created_at > NOW() - INTERVAL 30 DAY");
    $used = (int)val("SELECT COALESCE(-SUM(points),0) FROM coin_log WHERE kind='redeem' AND created_at > NOW() - INTERVAL 30 DAY");
    $bal = row("SELECT COALESCE(SUM(coins),0) c, COALESCE(SUM(gift_points),0) p FROM users");
    $topR = rows("SELECT u.id, u.name, u.photo, SUM(g.points) p, COUNT(*) n FROM gifts g JOIN users u ON u.id=g.to_id WHERE g.created_at > NOW() - INTERVAL 30 DAY GROUP BY g.to_id ORDER BY p DESC LIMIT 8");
    $topS = rows("SELECT u.id, u.name, u.photo, SUM(g.coins) c, COUNT(*) n FROM gifts g JOIN users u ON u.id=g.from_id WHERE g.created_at > NOW() - INTERVAL 30 DAY GROUP BY g.from_id ORDER BY c DESC LIMIT 8");
    $recent = rows("SELECT g.*, a.name aname, b.name bname FROM gifts g LEFT JOIN users a ON a.id=g.from_id LEFT JOIN users b ON b.id=g.to_id ORDER BY g.id DESC LIMIT 25");
    $series = days_series("SELECT DATE(created_at) d, COUNT(*) c FROM gifts WHERE created_at > CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)");
    $types = gift_types(); $packs = coin_packs(); $rewards = gift_rewards(); ?>
  <div class="stats">
    <div class="stat"><i class="fa-solid fa-coins"></i><div><span>Coins bought (30 days)</span><b><?= n($sold['c']) ?></b><small><?= n($sold['n']) ?> Google Play purchases</small></div></div>
    <div class="stat"><i class="fa-solid fa-gift"></i><div><span>Gifts sent (30 days)</span><b><?= n($sent['n']) ?></b><small><?= n($sent['c']) ?> coins → <?= n($sent['p']) ?> points</small></div></div>
    <div class="stat"><i class="fa-solid fa-wand-magic-sparkles"></i><div><span>Points used (30 days)</span><b><?= n($used) ?></b></div></div>
    <div class="stat"><i class="fa-solid fa-wallet"></i><div><span>In members' wallets</span><b><?= n($bal['c']) ?> 🪙</b><small><?= n($bal['p']) ?> gift points not used yet</small></div></div>
  </div>
  <div class="g2">
    <div class="card"><h3>Gifts · last 14 days</h3><?= bars($series) ?></div>
    <div class="card"><h3>Top receivers (30 days)</h3><?php if (!$topR) echo '<p class="muted">No gifts yet.</p>'; foreach ($topR as $t): ?><a class="row" href="<?= e(A('user', ['id' => $t['id']])) ?>"><img src="<?= e(avatar($t)) ?>" alt=""><span><b><?= e($t['name']) ?></b><small><?= n($t['n']) ?> gifts</small></span><b><?= n($t['p']) ?> 🎁</b></a><?php endforeach; ?></div>
  </div>
  <div class="g2">
    <div class="card"><h3>Top senders (30 days)</h3><?php if (!$topS) echo '<p class="muted">No gifts yet.</p>'; foreach ($topS as $t): ?><a class="row" href="<?= e(A('user', ['id' => $t['id']])) ?>"><img src="<?= e(avatar($t)) ?>" alt=""><span><b><?= e($t['name']) ?></b><small><?= n($t['n']) ?> gifts</small></span><b><?= n($t['c']) ?> 🪙</b></a><?php endforeach; ?></div>
    <div class="card"><h3>Latest gifts</h3><?php if (!$recent) echo '<p class="muted">No gifts yet.</p>'; foreach ($recent as $g): $t = $types[$g['gift']] ?? null; ?><div class="line"><?= $t ? $t['emoji'] : '🎁' ?> <a href="<?= e(A('user', ['id' => $g['from_id']])) ?>"><?= e($g['aname'] ?: 'Deleted') ?></a> → <a href="<?= e(A('user', ['id' => $g['to_id']])) ?>"><?= e($g['bname'] ?: 'Deleted') ?></a> <span class="muted small">· <?= n($g['coins']) ?> coins · <?= $g['context'] === 'live' ? 'live' : 'call' ?> · <?= e(ago($g['created_at'])) ?></span></div><?php endforeach; ?></div>
  </div>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="gifts_save">
  <div class="g2">
    <div class="card"><h3>Gifts members can send</h3>
      <div class="tbl"><table><thead><tr><th></th><th>Name</th><th>Coins</th><th>On</th></tr></thead><tbody>
      <?php foreach ($types as $k => $g): ?><tr><td style="font-size:24px"><?= $g['emoji'] ?></td><td><input name="gname[<?= $k ?>]" value="<?= e($g['name']) ?>" maxlength="30"></td><td><input type="number" min="1" name="gcoins[<?= $k ?>]" value="<?= (int)$g['coins'] ?>" style="width:90px"></td><td><input type="checkbox" name="gactive[<?= $k ?>]" value="1"<?= $g['active'] ? ' checked' : '' ?>></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <div class="two mt"><label>Receiver gets (% of coins as points)<input type="number" min="1" max="100" name="gift_share" value="<?= gift_share() ?>"></label><span></span></div>
      <div class="two"><label>Bronze star at (points received)<input type="number" min="1" name="badge_bronze" value="<?= (int)setting('gift_badge_bronze', '1000') ?>"></label><label>Silver star at<input type="number" min="1" name="badge_silver" value="<?= (int)setting('gift_badge_silver', '10000') ?>"></label></div>
      <div class="two"><label>Gold star at<input type="number" min="1" name="badge_gold" value="<?= (int)setting('gift_badge_gold', '50000') ?>"></label><span></span></div>
    </div>
    <div class="card"><h3>Coin packs (Google Play)</h3>
      <p class="muted small">Create each product in Play Console → your app → Monetize → Products → <b>In-app products</b> (one-time, consumable) with exactly this product ID and set its price there. The price here is only used for your records.</p>
      <div class="tbl"><table><thead><tr><th>Product ID</th><th>Coins</th><th>Price (records)</th></tr></thead><tbody>
      <?php foreach ($packs as $k => $p): ?><tr><td><input name="pid[<?= $k ?>]" value="<?= e($p['product_id']) ?>"></td><td><input type="number" min="1" name="pcoins[<?= $k ?>]" value="<?= (int)$p['coins'] ?>" style="width:90px"></td><td><input type="number" step="0.01" min="0" name="pprice[<?= $k ?>]" value="<?= e($p['price']) ?>" style="width:100px"></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <h3 class="mt">What gift points buy</h3>
      <div class="tbl"><table><thead><tr><th></th><th>Reward</th><th>Points</th><th>On</th></tr></thead><tbody>
      <?php foreach ($rewards as $k => $r): ?><tr><td style="font-size:20px"><?= $r['emoji'] ?></td><td><?= e($r['name']) ?></td><td><input type="number" min="1" name="rpoints[<?= $k ?>]" value="<?= (int)$r['points'] ?>" style="width:90px"></td><td><input type="checkbox" name="ractive[<?= $k ?>]" value="1"<?= $r['active'] ? ' checked' : '' ?>></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </div>
  </div>
  <p><button class="b primary big"><i class="fa-solid fa-floppy-disk"></i> Save gift settings</button></p>
  </form>
<?php
} elseif ($tab === 'safety') {
    $S = safety_settings();
    $ex = rows("SELECT s.*, u.name admin FROM safety_hashes s LEFT JOIN users u ON u.id=s.added_by ORDER BY s.id DESC LIMIT 60");
    $auto30 = (int)val("SELECT COUNT(*) FROM reports WHERE reason=? AND created_at > NOW() - INTERVAL 30 DAY", [AUTO_NUDITY_REASON]);
    $susp = (int)val("SELECT COUNT(*) FROM users WHERE status='suspended'");
    $sel = function ($k, $v) use ($S) { return (string)$S[$k] === (string)$v ? ' selected' : ''; }; ?>
  <div class="stats">
    <div class="stat"><i class="fa-solid fa-video-slash"></i><div><span>Automatic suspensions (30 days)</span><b><?= n($auto30) ?></b></div></div>
    <div class="stat"><i class="fa-solid fa-user-lock"></i><div><span>Suspended now</span><b><?= n($susp) ?></b><small><a href="<?= e(A('users', ['f' => 'suspended'])) ?>">See and restore ›</a></small></div></div>
    <div class="stat"><i class="fa-solid fa-fingerprint"></i><div><span>Example fingerprints</span><b><?= n(val("SELECT COUNT(*) FROM safety_hashes")) ?></b></div></div>
  </div>
  <div class="g2">
    <div class="card"><h3>Video call & live stream rules</h3>
      <p class="muted small">Checked on each phone and browser by free, open-source models. Video stays on the device. Only when nudity ends a call or live, the device sends up to 3 of the frames it flagged, so you can check the suspension in <a href="<?= e(A('reports')) ?>">Reports</a>.</p>
      <?php $evN = (int)val("SELECT COUNT(*) FROM evidence"); $evB = (int)val("SELECT COALESCE(SUM(bytes),0) FROM evidence"); $evD = evidence_dir(); ?>
      <p class="small"><i class="fa-solid fa-camera"></i> <b><?= n($evN) ?> snapshot<?= $evN === 1 ? '' : 's' ?></b> stored (<?= number_format($evB / 1048576, 1) ?> MB), encrypted,
        <?= $evD === '' ? '<span class="chip c-bad">no folder can be written</span>' : (evidence_outside_web() ? 'outside the website folder <span class="chip c-ok">safe</span>' : 'in a blocked folder inside the website <span class="chip c-warn">ok</span>') ?>. Kept until you delete them.</p>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="admin_safety">
        <label>How strict<select name="safety_sensitivity"><option value="relaxed"<?= $sel('sensitivity', 'relaxed') ?>>Relaxed — fewer false alarms</option><option value="normal"<?= $sel('sensitivity', 'normal') ?>>Normal (recommended)</option><option value="strict"<?= $sel('sensitivity', 'strict') ?>>Strict — catches more, more false alarms</option></select></label>
        <label>Bare stomach or bare chest on camera<select name="safety_belly"><option value="suspend"<?= $sel('belly', 'suspend') ?>>End the call and suspend the account</option><option value="blur"<?= $sel('belly', 'blur') ?>>Blur that video until covered (no suspension)</option></select></label>
        <p class="small"><i class="fa-solid fa-user-lock"></i> <b>Nudity suspends the account with no end date.</b> It stays suspended until you restore it.</p>
        <button class="b primary">Save rules</button></form>
    </div>
    <div class="card"><h3>Add example images</h3>
      <p class="muted small">Upload pictures that must never be shown. Only a fingerprint is kept; the image itself is deleted at once. Never upload images of minors.</p>
      <form method="post" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="admin_safety_add">
        <label>Images<input type="file" name="examples[]" accept="image/*" multiple required></label>
        <label>Category<select name="category"><?php foreach (['nudity' => 'Nudity', 'sexual_act' => 'Sexual act', 'genitals' => 'Genitals', 'breasts' => 'Breasts', 'buttocks' => 'Buttocks', 'stomach' => 'Stomach', 'other' => 'Other'] as $k2 => $v): ?><option value="<?= $k2 ?>"><?= $v ?></option><?php endforeach; ?></select></label>
        <label>Note (optional)<input name="note" maxlength="160"></label>
        <button class="b primary">Add fingerprints</button></form>
    </div>
  </div>
  <?php $shN = ['phone' => 'Phone number', 'split' => 'Number in parts', 'app' => 'Contact app', 'request' => 'Asking for a number', 'link' => 'Link or email', 'spam' => 'Spam', 'repeat' => 'Repeated message'];
    $sh24 = (int)val("SELECT COUNT(*) FROM shield_log WHERE reason<>'part' AND created_at > NOW() - INTERVAL 24 HOUR");
    $shL = rows("SELECT s.*, u.name, u.status, (SELECT COUNT(*) FROM shield_log x WHERE x.user_id=s.user_id AND x.reason<>'part' AND x.created_at > NOW() - INTERVAL 7 DAY) AS wk FROM shield_log s LEFT JOIN users u ON u.id=s.user_id WHERE s.reason<>'part' ORDER BY s.id DESC LIMIT 50"); ?>
  <div class="card"><h3>Contact shield</h3>
    <p class="muted small">Blocks phone numbers (digits, words, or sent in parts), WhatsApp and other contact apps, links, emails and spam in chats, profiles, Sparks and lives. It runs on your own server, free.</p>
    <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="shield_save">
      <label class="check"><input type="checkbox" name="shield_on" value="1"<?= setting('shield_on', '1') === '1' ? ' checked' : '' ?>> Shield is on</label>
      <label>Pause sending after this many blocked texts in one hour (0 = never)<input type="number" min="0" max="100" name="shield_pause" value="<?= (int)setting('shield_pause', 8) ?>"></label>
      <button class="b primary">Save</button></form>
    <?= abtn('shield_clean', 0, 'clean', '<i class="fa-solid fa-broom"></i> Clean existing profiles', 'sm', 'Check every profile and empty the texts that contain phone numbers, contact apps or links?') ?>
  </div>
  <div class="card flush"><h3 class="pad">Blocked texts <span class="muted small"><?= n($sh24) ?> in the last 24 hours</span></h3><div class="tbl"><table><thead><tr><th>When</th><th>Member</th><th>Reason</th><th>Where</th><th>Text</th></tr></thead><tbody>
    <?php if (!$shL) echo '<tr><td colspan="5" class="muted center">Nothing blocked yet.</td></tr>'; foreach ($shL as $x): ?><tr><td><small><?= e(ago($x['created_at'])) ?></small></td><td><a href="<?= e(A('user', ['id' => $x['user_id']])) ?>"><?= e($x['name'] ?: '#' . $x['user_id']) ?></a><small class="muted block"><?= (int)$x['wk'] ?> this week</small></td><td><b><?= e($shN[$x['reason']] ?? $x['reason']) ?></b></td><td><?= e(ucfirst($x['place'])) ?></td><td><small><?= e(mb_substr((string)$x['body'], 0, 200)) ?></small></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
  <div class="card flush"><h3 class="pad">Example fingerprints <?= $ex ? abtn('admin_safety_delete', 0, 'clear', 'Remove all', 'danger sm right', 'Remove every example fingerprint?') : '' ?></h3><div class="tbl"><table><thead><tr><th>Fingerprint</th><th>Category</th><th>Note</th><th>Added</th><th></th></tr></thead><tbody>
    <?php if (!$ex) echo '<tr><td colspan="5" class="muted center">None yet.</td></tr>'; foreach ($ex as $x): ?><tr><td><code><?= e($x['hash']) ?></code></td><td><?= e($x['category']) ?></td><td><?= e($x['note'] ?: '—') ?></td><td><?= e($x['admin'] ?: '') ?> <small class="muted"><?= e(ago($x['created_at'])) ?></small></td><td class="r"><?= abtn('admin_safety_delete', $x['id'], '', '<i class="fa-solid fa-trash"></i>', 'danger sm') ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<?php
} elseif ($tab === 'settings') {
    $v = function ($k, $d = '') { return e(setting($k, $d)); }; ?>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="admin_settings">
  <div class="g2">
    <div class="card"><h3>Website</h3>
      <label>Site name<input name="site_name" value="<?= $v('site_name', APP_NAME) ?>"></label>
      <label>Tagline<input name="tagline" value="<?= $v('tagline') ?>"></label>
      <label>Contact email<input type="email" name="contact_email" value="<?= $v('contact_email') ?>"></label>
      <label>Currency<input name="currency" value="<?= $v('currency', 'USD') ?>" maxlength="8"></label>
      <label class="check"><input type="checkbox" name="allow_registration" value="1"<?= setting('allow_registration', '1') === '1' ? ' checked' : '' ?>> New members can sign up</label>
    </div>
    <div class="card"><h3>Free member limits</h3>
      <div class="two"><label>Likes per day<input type="number" name="free_daily_likes" value="<?= $v('free_daily_likes', '50') ?>"></label><label>Super likes per day<input type="number" name="free_daily_supers" value="<?= $v('free_daily_supers', '1') ?>"></label></div>
      <div class="two"><label>New chats per day<input type="number" name="free_daily_new_chats" value="<?= $v('free_daily_new_chats', '5') ?>"></label><label>Free messages in total<input type="number" name="free_message_limit" value="<?= $v('free_message_limit', '4') ?>"></label></div>
      <div class="two"><label>Premium super likes per day<input type="number" name="premium_daily_supers" value="<?= $v('premium_daily_supers', '5') ?>"></label><label>Auto-matches per day<input type="number" name="auto_match_daily_limit" value="<?= $v('auto_match_daily_limit', '3') ?>"></label></div>
      <p class="muted small">Use -1 for unlimited free messages.</p>
    </div>
  </div>
  <div class="g2">
    <div class="card"><h3>Manual payments</h3>
      <label>Payment methods (one per line)<textarea name="payment_methods" rows="3"><?= $v('payment_methods') ?></textarea></label>
      <label>Instructions shown to members<textarea name="payment_instructions" rows="4"><?= $v('payment_instructions') ?></textarea></label>
    </div>
    <div class="card"><h3>Shop prices</h3>
      <div class="two"><label>Verified badge<input name="shop_price_verified" value="<?= $v('shop_price_verified') ?>"></label><label>Boost<input name="shop_price_boost" value="<?= $v('shop_price_boost') ?>"></label></div>
      <div class="two"><label>5 boosts<input name="shop_price_boost5" value="<?= $v('shop_price_boost5') ?>"></label><label>Super likes pack<input name="shop_price_supers" value="<?= $v('shop_price_supers') ?>"></label></div>
      <div class="two"><label>Messages pack<input name="shop_price_messages" value="<?= $v('shop_price_messages') ?>"></label><label>Verification needs payment<select name="verify_requires_payment"><option value="0"<?= setting('verify_requires_payment', '0') === '1' ? '' : ' selected' ?>>No</option><option value="1"<?= setting('verify_requires_payment', '0') === '1' ? ' selected' : '' ?>>Yes</option></select></label></div>
    </div>
  </div>
  <p><button class="b primary big"><i class="fa-solid fa-floppy-disk"></i> Save settings</button></p>
  </form>
<?php
} elseif ($tab === 'system') {
    $dbv = (string)val("SELECT VERSION()");
    $tables = rows("SELECT table_name t, table_rows r, (data_length + index_length) b FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY (data_length + index_length) DESC");
    $dbsize = array_sum(array_map(function ($x) { return (int)$x['b']; }, $tables));
    list($files, $bytes) = dir_size(UPLOAD_DIR);
    $lk = cfg('LIVEKIT_URL'); $lkCheck = $lk !== '' ? http_check(preg_replace('#^ws#', 'http', $lk)) : null;
    $checks = [
        ['Website address (SITE_URL)', cfg('SITE_URL') !== '', cfg('SITE_URL') ?: 'not set'],
        ['Google sign-in (web client ID)', cfg('GOOGLE_WEB_CLIENT_ID') !== '', cfg('GOOGLE_WEB_CLIENT_ID') !== '' ? substr(cfg('GOOGLE_WEB_CLIENT_ID'), 0, 24) . '…' : 'GOOGLE_WEB_CLIENT_ID is empty'],
        ['Push notifications (Firebase)', fcm_configured(), fcm_configured() ? 'project ' . cfg('FIREBASE_PROJECT_ID') : 'FIREBASE_PROJECT_ID or the key file is missing'],
        ['Google Play billing (service account)', cfg('GOOGLE_SERVICE_ACCOUNT_FILE') !== '' && is_file(sa_path(cfg('GOOGLE_SERVICE_ACCOUNT_FILE'))), cfg('GOOGLE_SERVICE_ACCOUNT_FILE') ? basename(cfg('GOOGLE_SERVICE_ACCOUNT_FILE')) : 'not set'],
        ['Live video server (LiveKit)', $lkCheck && $lkCheck[0] === 200, $lk === '' ? 'not set — lives run phone to phone' : ($lkCheck[0] === 200 ? $lk . ' answers' : $lk . ' does not answer (' . e($lkCheck[1]) . ')')],
        ['Browser notifications (website)', web_push_ready(), web_push_ready() ? n(val("SELECT COUNT(*) FROM push_tokens WHERE platform='web'")) . ' browsers registered' : 'Missing: ' . implode(', ', web_push_missing())],
        ['Call relay (TURN)', cfg('TURN_URLS') !== '' && cfg('TURN_SECRET') !== '', cfg('TURN_URLS') !== '' ? explode(',', cfg('TURN_URLS'))[0] : 'not set — calls only connect directly'],
        ['Email sending (PHPMailer + your mailbox)', mail_smtp_ready(), mail_smtp_ready() ? MAIL_USER . ' via ' . MAIL_HOST . ':' . MAIL_PORT . (MAIL_SECURE !== '' ? ' (' . MAIL_SECURE . ')' : '') : 'Missing: ' . implode(', ', mail_missing()) . ' — emails now use PHP mail() and often land in spam'],
        ['Uploads folder writable', is_writable(UPLOAD_DIR), UPLOAD_DIR],
        ['HTTPS', (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'needed for calls and lives in browsers'],
    ]; ?>
  <?php $et = $_SESSION['email_test'] ?? null; unset($_SESSION['email_test']); if ($et): ?>
  <div class="card"><h3>Test email result</h3>
    <div class="chk <?= $et['ok'] ? 'ok' : 'no' ?>"><i class="fa-solid fa-<?= $et['ok'] ? 'circle-check' : 'circle-exclamation' ?>"></i><span><b><?= $et['ok'] ? 'Sent to ' . e($et['to']) : 'Not sent to ' . e($et['to']) ?></b>
      <small><?= $et['ok'] ? ($et['smtp'] ? 'Your mail server accepted it. If it is not in the inbox within a few minutes, look in spam and set up SPF and DKIM in cPanel → Email Deliverability.' : 'PHP mail() accepted it, but such emails often land in spam. Set up MAIL_* in config.php.') : e($et['explain'] ?: $et['error']) ?></small></span></div>
    <?php if (!$et['ok'] && $et['explain'] && $et['error']): ?><p class="small muted mt">Server said: <?= e($et['error']) ?></p><?php endif; ?>
    <?php if ($et['log'] !== ''): ?><details class="err mt"><summary>Conversation with the mail server (password hidden)</summary><pre><?= e($et['log']) ?></pre></details><?php endif; ?>
  </div>
  <?php endif; ?>
  <?= push_test_card() ?>
  <div class="stats">
    <div class="stat"><i class="fa-brands fa-php"></i><div><span>PHP</span><b><?= e(PHP_VERSION) ?></b><small>memory <?= e(ini_get('memory_limit')) ?> · upload <?= e(ini_get('upload_max_filesize')) ?></small></div></div>
    <div class="stat"><i class="fa-solid fa-database"></i><div><span>Database</span><b><?= human_bytes($dbsize) ?></b><small><?= e($dbv) ?> · <?= count($tables) ?> tables</small></div></div>
    <div class="stat"><i class="fa-solid fa-images"></i><div><span>Uploads</span><b><?= human_bytes($bytes) ?></b><small><?= n($files) ?> files</small></div></div>
    <div class="stat"><i class="fa-solid fa-code-branch"></i><div><span>Versions</span><b>API <?= e(api_version() ?: '?') ?></b><small>website schema <?= e(SCHEMA_REV) ?> · admin <?= ADMIN_VERSION ?></small></div></div>
  </div>
  <?php
    // The app reports when Google sign-in is refused because its signing fingerprint is not registered.
    $gs = [];
    foreach (rows("SELECT message, MAX(COALESCE(last_seen, first_seen)) at, SUM(count) c FROM app_errors WHERE kind='google_setup' AND COALESCE(last_seen, first_seen) > NOW() - INTERVAL 30 DAY GROUP BY message ORDER BY at DESC LIMIT 20") as $r)
        if (preg_match('/add SHA-1 ([0-9A-F:]{59}) for ([a-z0-9_.]+) \(installed from ([^)]+)\)/i', $r['message'], $m) && !isset($gs[$m[1]])) $gs[$m[1]] = ['pkg' => $m[2], 'from' => $m[3], 'at' => $r['at'], 'c' => $r['c']];
    if ($gs): ?>
  <div class="card warnbox"><h3><i class="fa-brands fa-google"></i> Google sign-in is refused on some phones</h3>
    <p class="small">Google only allows sign-in from app copies whose signing fingerprint is registered. Add each SHA-1 below in <b>Google Cloud Console → APIs &amp; Services → Credentials → Create credentials → OAuth client ID → Android</b>, with package name <b><?= e(reset($gs)['pkg']) ?></b>, in the same project as GOOGLE_WEB_CLIENT_ID. One Android client per SHA-1. Sign-in works again a few minutes later, no app update needed.</p>
    <?php foreach ($gs as $sha => $g): ?><div class="line"><code style="font-size:13px;user-select:all"><?= e($sha) ?></code> <span class="muted small">· <?= e($g['from']) ?> · <?= n($g['c']) ?>× · last <?= e(ago($g['at'])) ?></span></div><?php endforeach; ?>
    <p class="small muted mt">The Google Play copy uses Google's own signing key: its SHA-1 is also in Play Console → your app → Test and release → App integrity → App signing → "App signing key certificate".</p>
  </div>
  <?php endif; ?>
  <div class="g2">
    <div class="card"><h3>Setup checks</h3><?php foreach ($checks as $c): ?><div class="chk <?= $c[1] ? 'ok' : 'no' ?>"><i class="fa-solid fa-<?= $c[1] ? 'circle-check' : 'circle-exclamation' ?>"></i><span><b><?= e($c[0]) ?></b><small><?= e($c[2]) ?></small></span></div><?php endforeach; ?></div>
    <div class="card"><h3>Push notifications</h3>
      <?php $pe = json_decode((string)setting('push_last_error', ''), true); $pok = setting('push_last_ok', ''); ?>
      <p class="small"><?= n(val("SELECT COUNT(*) FROM push_tokens")) ?> phones and browsers registered · <?= n(val("SELECT COUNT(DISTINCT user_id) FROM push_tokens")) ?> members<?= $pok ? ' · last push delivered to Google ' . e(ago(date('Y-m-d H:i:s', strtotime($pok)))) : '' ?></p>
      <?php if ($pe && (!$pok || strtotime($pe['at']) > strtotime($pok))): ?><p class="warnbox mt"><i class="fa-solid fa-triangle-exclamation"></i> Last refusal, <?= e(ago(date('Y-m-d H:i:s', strtotime($pe['at'])))) ?>: <?= e(push_explain($pe['code'], $pe['status'], $pe['message'])) ?></p><?php endif; ?>
      <form method="post" class="form mt"><?= csrf_field() ?><input type="hidden" name="action" value="push_test">
        <label>Send a test push to (email or member ID)<input name="who" required placeholder="you@example.com" value="<?= e(me()['email']) ?>"></label>
        <button class="b primary"><i class="fa-solid fa-bell"></i> Test push</button></form>
      <details class="mt"><summary><b>Phone settings that block notifications when the app is closed</b></summary>
        <ul class="tips small">
          <li><b>All phones:</b> Settings → Apps → ZAVENTRA → Notifications → allow, and turn on every category.</li>
          <li><b>Battery:</b> Settings → Apps → ZAVENTRA → Battery → <i>Unrestricted</i> (or “No restrictions” / “Don't optimise”).</li>
          <li><b>Tecno, Infinix, itel:</b> Phone Master / Settings → App management → ZAVENTRA → <i>Auto-start</i> on, and in Power saving turn off “Smart power saving” for ZAVENTRA.</li>
          <li><b>Xiaomi, Redmi, POCO:</b> Settings → Apps → ZAVENTRA → <i>Autostart</i> on, Battery saver → <i>No restrictions</i>.</li>
          <li><b>Samsung:</b> Settings → Battery → Background usage limits → remove ZAVENTRA from “Sleeping apps” and “Deep sleeping apps”.</li>
          <li><b>Oppo, Realme, Vivo:</b> Settings → Battery → ZAVENTRA → allow background activity and auto-launch.</li>
          <li>Swiping the app away is fine on most phones; <b>“Force stop”</b> blocks all notifications until the app is opened again.</li>
        </ul></details>
    </div>
    <div class="card"><h3>Email</h3>
      <?php $me_ = me(); $mle = json_decode((string)setting('mail_last_error', ''), true); $mlo = setting('mail_last_ok', ''); ?>
      <p class="small"><?= mail_smtp_ready() ? 'Sending through <b>' . e(MAIL_USER) . '</b> (' . e(MAIL_HOST) . ':' . (int)MAIL_PORT . ')' : 'Using PHP mail() — set up MAIL_* in config.php' ?><?= $mlo ? ' · last email sent ' . e(ago(date('Y-m-d H:i:s', strtotime($mlo)))) : '' ?></p>
      <?php if ($mle && (!$mlo || strtotime($mle['at']) > strtotime($mlo))): ?><p class="warnbox mt"><i class="fa-solid fa-triangle-exclamation"></i> Last failure, <?= e(ago(date('Y-m-d H:i:s', strtotime($mle['at'])))) ?>: <?= e(mail_explain($mle['error']) ?: $mle['error']) ?></p><?php endif; ?>
      <form method="post" class="form mt"><?= csrf_field() ?><input type="hidden" name="action" value="email_test">
        <label>Send a test email to<input type="email" name="to" required value="<?= e($me_['email']) ?>"></label>
        <button class="b primary"><i class="fa-solid fa-envelope"></i> Send test email</button></form>
    </div>
    <div class="card"><h3>Clean up</h3><p class="muted small">Removes old temporary data (sync events, call and live signals, app events older than 180 days, unused sign-ins older than 90 days) and closes stuck calls and lives. Member data is not touched.</p>
      <?= abtn('maintenance', 0, '', '<i class="fa-solid fa-broom"></i> Clean up now', 'primary', 'Remove old temporary data now?') ?>
      <h3 class="mt">Biggest tables</h3><?php foreach (array_slice($tables, 0, 12) as $t): ?><div class="hb"><span><?= e($t['t']) ?></span><i><em style="width:<?= $dbsize ? max(1, round(100 * $t['b'] / max(1, $tables[0]['b']))) : 0 ?>%"></em></i><b><?= human_bytes((int)$t['b']) ?> <small class="muted">· ~<?= n($t['r']) ?> rows</small></b></div><?php endforeach; ?>
    </div>
  </div>
<?php
} elseif ($tab === 'log') {
    $total = (int)val("SELECT COUNT(*) FROM admin_log");
    $list = rows("SELECT l.*, u.name FROM admin_log l LEFT JOIN users u ON u.id=l.admin_id ORDER BY l.id DESC LIMIT 50 OFFSET " . (($pg - 1) * 50));
    $names = ['admin_user' => 'Member', 'user_suspend' => 'Suspended member', 'user_restore' => 'Restored member', 'user_logout' => 'Signed member out', 'user_message' => 'Messaged member',
        'user_password' => 'Changed password', 'user_edit' => 'Edited member', 'user_strikes' => 'Reset strikes', 'admin_report' => 'Report', 'admin_payment' => 'Payment', 'admin_verification' => 'Verification',
        'admin_photo_review' => 'Photo review', 'admin_photo_delete' => 'Deleted photo', 'admin_plan_save' => 'Saved plan', 'admin_plan_delete' => 'Deleted plan', 'admin_errors' => 'App errors',
        'admin_safety' => 'Safety rules', 'admin_safety_add' => 'Added fingerprints', 'admin_safety_delete' => 'Removed fingerprints', 'admin_settings' => 'Settings', 'live_end' => 'Ended live', 'push_test' => 'Test push', 'gifts_save' => 'Saved gift settings', 'user_wallet' => 'Changed member wallet', 'user_email' => 'Emailed member', 'email_test' => 'Test email', 'email_testme' => 'Email test to self', 'email_start' => 'Started email to members', 'email_cancel' => 'Cancelled email', 'email_resume' => 'Resumed email',
        'call_end' => 'Ended call', 'broadcast_start' => 'Sent notification', 'maintenance' => 'Clean up', 'login' => 'Signed in', 'logout' => 'Signed out', 'export_members' => 'Exported members']; ?>
  <div class="card flush"><div class="tbl"><table><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th><th>IP</th></tr></thead><tbody>
    <?php if (!$list) echo '<tr><td colspan="5" class="muted center">Nothing yet.</td></tr>'; foreach ($list as $l): ?>
      <tr><td><small><?= e(date('M j, H:i:s', strtotime($l['created_at']))) ?></small></td><td><?= e($l['name'] ?: '#' . $l['admin_id']) ?></td><td><b><?= e($names[$l['action']] ?? $l['action']) ?></b><?= $l['target'] ? ' <small class="muted">#' . e($l['target']) . '</small>' : '' ?></td><td><small><?= e($l['details']) ?></small></td><td><small class="muted"><?= e($l['ip']) ?></small></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  <?= pager($total, 50, $pg, 'log', []) ?>
<?php
}
a_bottom();

/* =====================================================================
 *  LOOK
 * ===================================================================== */
function a_css()
{ ?>
.ev{margin-top:8px;padding:8px;border:1px dashed var(--line);border-radius:10px;background:#fbf9fd}.evh{margin-bottom:6px}.evs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:6px}.evt{width:150px;min-height:112px;border:1px solid var(--line);border-radius:8px;background:#2a2238;color:#fff;cursor:pointer;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;padding:6px;font:inherit;overflow:hidden}.evt span{display:flex;flex-direction:column;align-items:center;gap:4px;font-weight:700;font-size:13px}.evt small{font-size:11px;opacity:.75;text-align:center;line-height:1.25}.evt img{display:block;width:100%;height:auto;border-radius:6px}.evt.on{background:#000;padding:0}.evt.on span,.evt.on small{display:none}.evn{color:var(--bad);margin:4px 0 6px}
:root{--brand:#e11d74;--brand2:#7c3aed;--ink:#1c1330;--muted:#6e6585;--line:#ece5f3;--bg:#f6f3fa;--card:#fff;--ok:#16a34a;--warn:#d97706;--bad:#dc2626;--gold:#b7791f}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Plus Jakarta Sans',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);font-size:14.5px;line-height:1.5;-webkit-font-smoothing:antialiased}
a{color:var(--brand);text-decoration:none}a:hover{text-decoration:underline}
.side{position:fixed;inset:0 auto 0 0;width:240px;background:#1c1330;color:#e9e3f3;overflow-y:auto;padding:16px 12px 30px;z-index:20;transition:transform .2s}
.brand{display:flex;align-items:center;gap:10px;color:#fff;font-weight:800;font-size:17px;padding:6px 8px 14px;text-decoration:none!important}
.brand small{display:block;font-size:11px;font-weight:600;opacity:.6;letter-spacing:.08em;text-transform:uppercase}
.mark{width:36px;height:36px;border-radius:11px;background:linear-gradient(135deg,#ff4d94,#e11d74 45%,#7c3aed);display:grid;place-items:center;color:#fff;font-weight:800;font-size:18px;flex:none}
.grp{font-size:11px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;opacity:.45;padding:14px 10px 6px}
.nav{display:flex;align-items:center;gap:11px;color:#d8d0e6;padding:9px 10px;border-radius:10px;font-weight:600;text-decoration:none!important}
.nav i{width:18px;text-align:center;opacity:.8}
.nav:hover{background:rgba(255,255,255,.07);color:#fff}
.nav.on{background:linear-gradient(90deg,rgba(225,29,116,.35),rgba(124,58,237,.25));color:#fff}
.nav em{margin-left:auto;background:var(--brand);color:#fff;font-style:normal;font-size:11px;font-weight:800;padding:1px 7px;border-radius:9px}
.main{margin-left:240px;min-height:100vh;display:flex;flex-direction:column}
.top{position:sticky;top:0;z-index:10;display:flex;align-items:center;gap:14px;padding:12px 22px;background:rgba(255,255,255,.92);backdrop-filter:blur(8px);border-bottom:1px solid var(--line)}
.top h1{font-size:19px;font-weight:800;white-space:nowrap}
.burger{display:none;border:0;background:none;color:var(--ink);cursor:pointer;padding:4px;line-height:0}
.search{flex:1;max-width:420px;margin-left:auto;position:relative}
.search i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--muted)}
.search input{width:100%;padding:9px 12px 9px 36px;border:1px solid var(--line);border-radius:12px;background:var(--bg);font:inherit}
.me{display:flex;align-items:center;gap:8px;font-weight:600}
.me img{width:32px;height:32px;border-radius:50%;object-fit:cover}
.me a{color:var(--muted);margin-left:6px}
.content{padding:22px;flex:1;max-width:1400px;width:100%}
.foot{padding:16px 22px;color:var(--muted);font-size:12.5px}
.card{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:18px;margin-bottom:16px}
.card.flush{padding:0;overflow:hidden}.card .pad{padding:16px 18px 6px}
.card h3{font-size:15.5px;font-weight:800;margin-bottom:12px;display:flex;align-items:center;gap:8px}
.card h3 .more{margin-left:auto;font-size:13px;font-weight:600}
.mt{margin-top:18px}.mb{margin-bottom:14px}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:16px}.g2>.card{margin-bottom:0}.g2{margin-bottom:16px}
.muted{color:var(--muted)}.small{font-size:12.5px}.block{display:block}.center{text-align:center}.r{text-align:right}.right{margin-left:auto}
.stats{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:14px;margin-bottom:16px}
.stat{display:flex;gap:14px;align-items:flex-start;background:var(--card);border:1px solid var(--line);border-radius:18px;padding:16px}
.stat>i{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:#fbe8f2;color:var(--brand);font-size:17px;flex:none}
.stat span{display:block;color:var(--muted);font-size:12.5px;font-weight:600}
.stat b{display:block;font-size:22px;font-weight:800;line-height:1.25}
.stat small{display:block;color:var(--muted);font-size:12px}
.todo{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:16px}
.todo a{display:flex;align-items:center;gap:12px;background:var(--card);border:1px solid var(--line);border-radius:16px;padding:14px 16px;color:var(--ink);text-decoration:none!important}
.todo a i{color:var(--muted);font-size:18px}.todo a b{font-size:22px}.todo a span{color:var(--muted);font-weight:600;font-size:13px}
.todo a.hot{border-color:#f7c3dc;background:#fff5fa}.todo a.hot i,.todo a.hot b{color:var(--brand)}
.bars{display:flex;align-items:flex-end;gap:6px;height:170px;padding-top:18px}
.bar{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;position:relative;min-width:0}
.bar i{display:block;width:100%;max-width:34px;background:linear-gradient(#ff4d94,#7c3aed);border-radius:6px 6px 2px 2px}
.bar b{position:absolute;top:-2px;font-size:10.5px;color:var(--muted)}
.bar span{font-size:10.5px;color:var(--muted);margin-top:5px;white-space:nowrap}
.hb{display:grid;grid-template-columns:140px 1fr auto;gap:10px;align-items:center;margin:7px 0;font-size:13px}
.hb span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.hb i{height:8px;border-radius:8px;background:var(--line);overflow:hidden}.hb em{display:block;height:100%;background:linear-gradient(90deg,#ff4d94,#7c3aed)}
.row{display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid var(--line);color:var(--ink);text-decoration:none!important}
.row:last-child{border:0}.row img{width:38px;height:38px;border-radius:50%;object-fit:cover}.row span{flex:1;min-width:0}.row small{display:block;color:var(--muted)}
.row .ico{width:38px;text-align:center;color:var(--warn)}
.line{padding:7px 0;border-bottom:1px dashed var(--line)}.line:last-child{border:0}
.tbl{overflow-x:auto}
.tips{margin:8px 0 0 18px}.tips li{margin:5px 0}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:12px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.04em;padding:10px 14px;border-bottom:1px solid var(--line);background:#fcfaff;white-space:nowrap}
td{padding:10px 14px;border-bottom:1px solid var(--line);vertical-align:middle}
tr:last-child td{border-bottom:0}
.who{display:flex;align-items:center;gap:10px;color:var(--ink);text-decoration:none!important}
.who img{width:36px;height:36px;border-radius:50%;object-fit:cover;flex:none}.who small{display:block;color:var(--muted);font-size:12px}
.v{color:#0ea5e9}
.chip{display:inline-block;font-size:11.5px;font-weight:700;padding:2px 9px;border-radius:20px;background:#eee;color:#555;text-transform:capitalize}
.c-ok{background:#dcfce7;color:#166534}.c-warn{background:#fef3c7;color:#92400e}.c-bad{background:#fee2e2;color:#991b1b}.c-mute{background:#f1eff5;color:#6e6585}
.c-gold{background:#fdf2d0;color:#8a5a00}.c-admin{background:#ede9fe;color:#5b21b6}
.dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--ok);margin-right:4px}
form.inline{display:inline-block;margin:2px}
.b{display:inline-flex;align-items:center;gap:7px;border:1px solid var(--line);background:#fff;color:var(--ink);padding:8px 13px;border-radius:11px;font:inherit;font-weight:700;font-size:13.5px;cursor:pointer;text-decoration:none!important}
.b:hover{border-color:#d8cbe8}
.b.sm{padding:5px 10px;font-size:12.5px;border-radius:9px}
.b.primary{background:linear-gradient(135deg,#ff4d94,#e11d74 45%,#7c3aed);color:#fff;border:0}
.b.ok{background:var(--ok);color:#fff;border:0}.b.danger{background:#fff;color:var(--bad);border-color:#f7caca}.b.warn{background:#fff7ed;color:#9a3412;border-color:#fed7aa}
.b.gold{background:#fdf2d0;color:#7a4f00;border-color:#f3dc9b}.b.block{width:100%;justify-content:center}.b.big{padding:12px 20px;font-size:15px}
.acts{display:flex;flex-wrap:wrap;gap:4px;align-items:center}.acts form{margin:0}
td.acts{justify-content:flex-end}
.mini{width:70px;padding:5px 7px;border:1px solid var(--line);border-radius:8px;font:inherit}
.form label,.login label{display:block;font-weight:600;font-size:13px;margin-bottom:12px}
.form input:not([type=checkbox]),.form select,.form textarea,.login input,textarea{display:block;width:100%;margin-top:5px;padding:10px 12px;border:1px solid var(--line);border-radius:11px;font:inherit;background:#fff}
textarea{resize:vertical;margin-bottom:10px}
.form .check,label.check{display:flex;gap:8px;align-items:center;font-weight:600}
.two{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.pills{display:flex;flex-wrap:wrap;gap:6px}
.pills a{padding:6px 12px;border-radius:20px;border:1px solid var(--line);background:#fff;color:var(--ink);font-weight:600;font-size:13px;text-decoration:none!important}
.pills a.on{background:var(--ink);color:#fff;border-color:var(--ink)}
.bar-tools{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px}.bar-tools .right{display:flex;gap:8px}
.pager{display:flex;gap:16px;align-items:center;justify-content:center;padding:6px 0 16px;color:var(--muted)}
.flash{padding:12px 16px;border-radius:12px;margin-bottom:14px;font-weight:600;background:#dcfce7;color:#14532d}
.f-error{background:#fee2e2;color:#7f1d1d}.f-info{background:#e0f2fe;color:#0c4a6e}
.hero{display:flex;gap:18px;align-items:flex-start}.grow{flex:1;min-width:0}
.hero h2{font-size:22px;margin-bottom:4px}.hero p{margin:4px 0}
.big-av{width:96px;height:96px;border-radius:24px;object-fit:cover;flex:none}
.warnbox{background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;padding:8px 12px;border-radius:10px;font-weight:600;font-size:13px}
.minis{display:grid;grid-template-columns:repeat(6,1fr);gap:10px;margin-bottom:16px}
.minis div{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:10px 12px}
.minis b{display:block;font-size:18px}.minis span{color:var(--muted);font-size:12px;font-weight:600}
.ph{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:12px}
.ph .p{border:1px solid var(--line);border-radius:14px;overflow:hidden;background:#fff}
.ph .p img{width:100%;aspect-ratio:4/5;object-fit:cover;display:block;background:#f1eff5}
.ph .p>div{display:flex;justify-content:space-between;align-items:center;gap:4px;padding:6px 8px;flex-wrap:wrap}
.ph .p.big{grid-column:span 2;display:flex}.ph .p.big img{width:50%}.ph .p .col{flex-direction:column;align-items:flex-start;justify-content:center}
.ver .vs{display:flex;gap:12px;overflow-x:auto;margin-bottom:12px}
.ver figure{flex:none;width:180px}.ver img{width:180px;height:220px;object-fit:cover;border-radius:12px;display:block}.ver figcaption{font-size:12px;color:var(--muted);text-align:center;margin-top:4px}
.vrow{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.vrow .r{margin-left:auto}
.chk{display:flex;gap:12px;align-items:flex-start;padding:9px 0;border-bottom:1px solid var(--line)}.chk:last-child{border:0}
.chk i{font-size:17px;margin-top:2px}.chk.ok i{color:var(--ok)}.chk.no i{color:var(--warn)}.chk small{display:block;color:var(--muted);word-break:break-all}
.prog{height:10px;border-radius:10px;background:var(--line);overflow:hidden;margin:8px 0}.prog i{display:block;height:100%;background:linear-gradient(90deg,#ff4d94,#7c3aed);transition:width .4s}
details.err{border-bottom:1px solid var(--line);padding:8px 0}details.err summary{cursor:pointer}details.err pre{white-space:pre-wrap;font-size:11.5px;background:#faf8fd;padding:8px;border-radius:8px;margin:8px 0;max-height:240px;overflow:auto}
code{font-size:12px;background:#f4f1f8;padding:2px 6px;border-radius:6px}
.login{min-height:80vh;display:grid;place-items:center}.login .card{width:100%;max-width:380px;padding:28px}
.brand.big{color:var(--ink);font-size:20px;margin-bottom:12px}.brand.big small{color:var(--muted);opacity:1}
.shade{display:none}
@media(max-width:1100px){.todo{grid-template-columns:1fr 1fr}.minis{grid-template-columns:repeat(3,1fr)}}
@media(max-width:860px){
  .side{transform:translateX(-100%)}body.menu .side{transform:none}
  body.menu .shade{display:block;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:15}
  .main{margin-left:0}.burger{display:block}.g2{grid-template-columns:1fr}.top{padding:10px 14px;flex-wrap:wrap}
  .search{order:3;max-width:none;flex-basis:100%}.me span{display:none}.content{padding:14px}
  .hero{flex-wrap:wrap}.minis{grid-template-columns:repeat(2,1fr)}.hb{grid-template-columns:100px 1fr auto}
}
<?php }

function a_js()
{ ?>
document.addEventListener('click', function (e) {
  var b = e.target.closest ? e.target.closest('.evt') : null; if (!b) return;
  var im = b.querySelector('img');
  if (im) { im.remove(); b.classList.remove('on'); return; }
  im = new Image(); im.alt = 'Safety snapshot'; im.src = b.getAttribute('data-src'); b.appendChild(im); b.classList.add('on');
});
document.addEventListener('submit', function (e) {
  var f = e.target, m = f.getAttribute('data-confirm');
  if (e.submitter && e.submitter.hasAttribute('data-noconfirm')) m = null;
  if (m && !confirm(m)) { e.preventDefault(); return; }
  var b = e.submitter || f.querySelector('button'); if (b) setTimeout(function () { b.disabled = true; }, 0);
});
(function () {
  var f = document.getElementById('emailForm'); if (!f) return;
  var csrf = f.querySelector('input[name=csrf]').value;
  function fd() { var d = new FormData(f); d.set('csrf', csrf); return d; }
  function post(a) { return fetch('admin.php?ajax=' + a, {method: 'POST', body: fd(), credentials: 'same-origin'}).then(function (r) { return r.json(); }); }
  var aud = document.getElementById('emAud'), cnt = document.getElementById('emCount');
  function count() { document.getElementById('emCountry').hidden = aud.value !== 'country'; post('email_count').then(function (r) { cnt.textContent = r.ok ? Number(r.n).toLocaleString() : '?'; }); }
  aud.onchange = count; f.querySelector('[name=country]').onchange = count; count();
  document.getElementById('emPreview').onclick = function () {
    post('email_preview').then(function (r) {
      if (!r.ok) return;
      var c = document.getElementById('emPrevCard'); c.hidden = false;
      document.getElementById('emPrevSub').textContent = '— ' + (r.subject || '(no subject)');
      document.getElementById('emFrame').srcdoc = r.html; c.scrollIntoView({behavior: 'smooth'});
    });
  };
})();
(function () {
  var p = document.getElementById('emProg'); if (!p) return;
  var t = document.getElementById('emText'), pause = document.getElementById('emPause'), stop = p.dataset.run !== '1', timer = null;
  var csrf = document.querySelector('input[name=csrf]').value;
  if (pause) pause.onclick = function () { stop = true; clearTimeout(timer); pause.hidden = true; t.textContent += ' — paused (press Continue to go on).'; };
  function step() {
    if (stop) return;
    var d = new FormData(); d.append('csrf', csrf);
    fetch('admin.php?ajax=email_step', {method: 'POST', body: d, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (r) {
      if (!r.ok) { t.textContent = r.error || 'Stopped.'; return; }
      if (r.busy) { timer = setTimeout(step, r.wait * 1000); return; }
      p.firstElementChild.style.width = (r.total ? Math.min(100, Math.round(100 * (r.sent + r.failed) / r.total)) : 100) + '%';
      t.textContent = r.sent.toLocaleString() + ' sent' + (r.failed ? ' · ' + r.failed + ' failed' : '') + ' of ' + r.total.toLocaleString() + (r.done ? ' — done.' : r.paused ? ' — paused: ' + r.paused : ' — sending…');
      if (r.done || r.paused) { setTimeout(function () { location.reload(); }, 1500); return; }
      timer = setTimeout(step, (r.wait || 1) * 1000);
    }).catch(function () { t.textContent = 'Connection lost — reload this page to continue sending.'; });
  }
  step();
})();
(function () {
  var p = document.getElementById('bcProg');
  if (!p || p.dataset.done === '1') return;
  var csrf = document.querySelector('input[name=csrf]'); if (!csrf) return;
  var t = document.getElementById('bcText');
  function step() {
    var fd = new FormData(); fd.append('csrf', csrf.value);
    fetch('admin.php?ajax=broadcast_step', {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (r) {
      if (!r.ok) { t.textContent = r.error || 'Stopped.'; return; }
      p.firstElementChild.style.width = (r.total ? Math.round(100 * r.sent / r.total) : 100) + '%';
      t.textContent = 'Push: ' + r.sent + ' of ' + r.total + ' phones' + (r.done ? ' — done.' : ' — sending… keep this page open.');
      if (!r.done) setTimeout(step, 300);
    }).catch(function () { t.textContent = 'Connection lost — reload this page to continue sending.'; });
  }
  step();
})();
<?php }
