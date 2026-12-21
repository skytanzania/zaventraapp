import 'dart:async';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'billing.dart';
import 'cache.dart';
import 'calls.dart';
import 'i18n.dart';
import 'push.dart';
import 'models.dart';
import 'perms.dart';
import 'realtime.dart';
import 'monitor.dart';

final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

class AppState extends ChangeNotifier {
  static const _kToken = 'zaventra_token';
  static const _kTheme = 'zaventra_theme';
  static const _kPerm = 'zaventra_permissions_done';

  /// Appearance: 'system', 'light', 'dark' or 'glow'.
  String themeMode = 'light';

  /// False until the first-launch screen asking for location and notifications has been shown.
  bool permOnboarded = true;
  /// A needed permission is off: the permissions screen is shown again at launch.
  bool permsNeeded = false;

  bool ready = false;
  bool offline = false;
  Map<String, dynamic>? user;
  Map<String, dynamic> config = {};
  int unreadMessages = 0;
  int unreadNotifications = 0;
  int newLikes = 0;
  Timer? _timer;
  bool _restored = false;

  /// Device location (also used for guests to sort people by distance).
  double? lat;
  double? lng;

  /// What a guest wants to browse before creating an account.
  String guestLookingFor = 'everyone';

  /// Auto-matches the server created, waiting to be celebrated by the UI.
  final List<Member> pendingAutoMatches = [];

  bool get loggedIn => user != null;

  /// Redraws everything that depends on the app state (e.g. after choosing a language).
  void refresh() => notifyListeners();
  bool get isPremium => asBool(user?['premium']);
  int get myId => asInt(user?['id']) ?? 0;
  String? get myPhoto => asStr(user?['photo']);
  String get myName => asStr(user?['name']) ?? '';

  /// Free messages left before Premium is needed (-1 = unlimited).
  int get messagesLeft => isPremium ? -1 : (asInt(user?['messages_left']) ?? -1);
  int get freeMessageLimit => asInt(user?['free_message_limit']) ?? asInt(config['free_message_limit']) ?? 4;

  void setMessagesLeft(int? n) {
    if (n == null || user == null) return;
    user!['messages_left'] = n;
    notifyListeners();
  }

  Future<void> init() async {
    final billing = Billing.instance;
    try {
      Api.onUnauthorized = _clear;
      Api.onBanned = (m) => showBanned(m.isEmpty ? tr('Your account has been suspended.') : m);
      billing.onPremiumChanged = () async {
        try {
          await refreshMe();
        } catch (_) {}
      };
      final prefs = await SharedPreferences.getInstance();
      Api.token = prefs.getString(_kToken);
      themeMode = prefs.getString(_kTheme) ?? 'light';
      permOnboarded = prefs.getBool(_kPerm) ?? false;
      permsNeeded = !await Perms.allGranted().timeout(const Duration(seconds: 2), onTimeout: () => true);
      // Last known settings and profile: the app opens instantly, even on a slow network.
      final cc = await JsonCache.read('config');
      if (cc != null) config = cc;
      if (Api.token != null) {
        final cm = await JsonCache.read('me');
        if (cm != null) user = cm;
      }
      final net = () async {
        if (const bool.fromEnvironment('SMOKE')) debugPrint('ZAVENTRA startup: loading config');
        await loadConfig();
        if (const bool.fromEnvironment('SMOKE')) debugPrint('ZAVENTRA startup: config loaded (${config.isNotEmpty})');
        if (Api.token != null) {
          try {
            await refreshMe();
            offline = false;
          } on ApiException catch (e) {
            offline = e.status == 0;
          } catch (_) {}
        }
      }();
      // Never keep the splash screen up waiting for the server.
      await net.timeout(Duration(seconds: (cc != null || user != null) ? 2 : 6), onTimeout: () {});
    } catch (e, st) {
      // whatever happens, open the app
      Monitor.report('startup', e.toString(), st);
    } finally {
      if (const bool.fromEnvironment('SMOKE')) debugPrint('ZAVENTRA startup: ready (config ${config.isNotEmpty}, user ${user != null})');
      ready = true;
      notifyListeners();
    }
    unawaited(billing.init().then((_) => _restoreOnce()).catchError((_) {}));
    unawaited(updateLocation());
    if (permOnboarded) unawaited(Push.init(this).catchError((_) {}));
  }

  Future<void> setThemeMode(String mode) async {
    themeMode = mode;
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kTheme, mode);
  }

  /// Called when the first-launch permissions screen is finished (or skipped).
  Future<void> finishPermissions() async {
    permOnboarded = true;
    permsNeeded = false; // until the next launch
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_kPerm, true);
    unawaited(Push.init(this));
  }

  /// Sign in with a Google ID token. Returns the server reply; when it contains
  /// `needs_profile`, a few details must be sent again with the same token.
  Future<Map<String, dynamic>> loginWithGoogle(Map<String, dynamic> body) async {
    final r = await Api.post('auth/google', {...body, 'tz_offset': myTzOffset(), 'device': 'android'});
    if (asBool(r['needs_profile'])) return r;
    await _onAuth(r);
    return r;
  }

  Future<void> setPushEnabled(bool on) async {
    final r = await Api.post('me/push', {'enabled': on});
    user?['push_enabled'] = asBool(r['push_enabled']);
    notifyListeners();
  }

  Future<void> retryStartup() async {
    offline = false;
    await loadConfig();
    if (Api.token != null) {
      try {
        await refreshMe();
      } on ApiException catch (e) {
        offline = e.status == 0;
      }
    }
    notifyListeners();
  }

  Future<void> loadConfig() async {
    try {
      final c = await Api.get('config');
      if (const bool.fromEnvironment('SMOKE')) print('ZAVENTRA config reply received'); // i18n-skip
      config = c;
      unawaited(JsonCache.write('config', config));
      notifyListeners();
      if (const bool.fromEnvironment('SMOKE')) print('ZAVENTRA config applied'); // i18n-skip
    } catch (e, st) {
      if (const bool.fromEnvironment('SMOKE')) print('ZAVENTRA config failed: $e'); // i18n-skip
      Monitor.report('config', e.toString(), st);
    }
  }

  Future<void> _onAuth(Map<String, dynamic> r) async {
    final t = asStr(r['token']);
    if (t == null) throw ApiException(tr('Login failed. Please try again.'));
    Api.token = t;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kToken, t);
    user = asMap(r['user']);
    offline = false;
    _restored = false;
    _startPolling();
    notifyListeners();
    unawaited(_restoreOnce());
    if (lat != null) unawaited(_sendLocation());
    unawaited(Push.init(this));
    unawaited(I18n.syncWithServer());
  }

  Future<void> login(String email, String password) async {
    final r = await Api.post('auth/login', {'email': email.trim(), 'password': password, 'tz_offset': myTzOffset(), 'device': 'android'});
    await _onAuth(r);
  }

  Future<void> register(Map<String, dynamic> data) async {
    final body = Map<String, dynamic>.from(data);
    body['tz_offset'] = myTzOffset();
    body['device'] = 'android';
    body['agree'] = true;
    final r = await Api.post('auth/register', body);
    await _onAuth(r);
  }

  Future<void> refreshMe() async {
    final r = await Api.get('me', {'tz_offset': myTzOffset()});
    user = asMap(r['user']);
    unawaited(JsonCache.write('me', user!));
    _startPolling();
    notifyListeners();
  }

  void setUser(dynamic u) {
    if (u is Map) {
      user = Map<String, dynamic>.from(u);
      notifyListeners();
    }
  }

  Future<void> _restoreOnce() async {
    if (_restored || Api.token == null || !Billing.instance.available) return;
    _restored = true;
    await Billing.instance.restore();
  }

  // ---------------- location & auto-match ----------------
  /// Reads the device location. With [prompt] the permission dialog may be shown.
  Future<bool> updateLocation({bool prompt = false}) async {
    try {
      if (!await Geolocator.isLocationServiceEnabled()) {
        if (prompt) await Geolocator.openLocationSettings();
        return false;
      }
      var perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied && prompt) perm = await Geolocator.requestPermission();
      if (perm == LocationPermission.denied || perm == LocationPermission.deniedForever) return false;
      // Fast: use the phone's last known position at once, then refine in the background.
      // (Waiting for a fresh GPS fix could take up to 20 s — that made "Continue" feel stuck.)
      final last = await Geolocator.getLastKnownPosition().catchError((_) => null);
      if (last != null) _setPos(last.latitude, last.longitude);
      final fresh = Geolocator.getCurrentPosition(
        locationSettings: LocationSettings(accuracy: LocationAccuracy.low, timeLimit: Duration(seconds: 20)),
      ).then((pos) => _setPos(pos.latitude, pos.longitude)).catchError((_) {});
      if (last == null) await fresh.timeout(const Duration(seconds: 6), onTimeout: () {});
      return lat != null;
    } catch (_) {
      return false;
    }
  }

  void _setPos(double la, double ln) {
    final moved = lat == null || (la - lat!).abs() > .001 || (ln - lng!).abs() > .001;
    lat = la;
    lng = ln;
    if (moved && loggedIn) unawaited(_sendLocation());
    notifyListeners();
  }

  Future<void> _sendLocation() async {
    if (lat == null || lng == null || Api.token == null) return;
    try {
      final r = await Api.post('me/location', {'lat': lat, 'lng': lng});
      if (r['user'] is Map) user = asMap(r['user']);
      addAutoMatches(r['auto_matches']);
      notifyListeners();
    } catch (_) {}
  }

  void addAutoMatches(dynamic list) {
    final items = asMapList(list).map((e) => Member(e)).toList();
    if (items.isEmpty) return;
    pendingAutoMatches.addAll(items);
    notifyListeners();
  }

  Member? takeAutoMatch() {
    if (pendingAutoMatches.isEmpty) return null;
    return pendingAutoMatches.removeAt(0);
  }

  // ---------------- counts ----------------
  void _startPolling() {
    // Live updates every few seconds (see Realtime); a slow safety net for the counts as well.
    Realtime.start(this);
    _timer?.cancel();
    _timer = Timer.periodic(Duration(seconds: 60), (_) => refreshCounts());
  }

  /// A live update arrived: new counts, a ringing call, or changes to my own profile.
  void applySync(Map<String, dynamic> r, Set<String> kinds) {
    final c = r['counts'];
    if (c is Map) {
      unreadMessages = asInt(c['messages']) ?? unreadMessages;
      unreadNotifications = asInt(c['notifications']) ?? unreadNotifications;
      newLikes = asInt(c['likes']) ?? newLikes;
    }
    final callId = asInt(asMap(r['incoming_call'])['id']);
    if (callId != null) unawaited(Calls.incoming(callId));
    if (kinds.contains('me') || kinds.contains('follow')) unawaited(refreshMe().catchError((_) {}));
    notifyListeners();
  }

  Future<void> refreshCounts() async {
    if (Api.token == null) return;
    try {
      final r = await Api.get('counts');
      unreadMessages = asInt(r['messages']) ?? 0;
      unreadNotifications = asInt(r['notifications']) ?? 0;
      newLikes = asInt(r['likes']) ?? 0;
      // Backup for a slow or missing push: a call is ringing for me.
      final ic = asMap(r['incoming_call']);
      final callId = asInt(ic['id']);
      if (callId != null) unawaited(Calls.incoming(callId));
      notifyListeners();
    } catch (_) {}
  }

  void clearNotificationBadge() {
    unreadNotifications = 0;
    notifyListeners();
  }

  void setGuestLookingFor(String v) {
    guestLookingFor = v;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await Api.post('auth/logout', {if (Push.token != null) 'push_token': Push.token});
    } catch (_) {}
    _clear();
  }

  bool _showingBan = false;

  /// The account was suspended: sign out on this phone and say why.
  void showBanned(String message) {
    if (_showingBan || user == null) return;
    _showingBan = true;
    _clear();
    final ctx = navigatorKey.currentState?.overlay?.context;
    if (ctx == null) {
      _showingBan = false;
      return;
    }
    showDialog<void>(
      context: ctx,
      builder: (c) => AlertDialog(
        icon: const Icon(Icons.block_rounded, color: Color(0xFFDC2626), size: 40),
        title: Text(tr('Account suspended')),
        content: Text('$message\n\n${tr('If you think this is a mistake, contact ZAVENTRA support. A moderator reviews every automatic ban.')}'),
        actions: [FilledButton(onPressed: () => Navigator.pop(c), child: const Text('OK'))],
      ),
    ).whenComplete(() => _showingBan = false);
  }

  void _clear() {
    _timer?.cancel();
    Realtime.stop();
    Api.token = null;
    user = null;
    unreadMessages = 0;
    unreadNotifications = 0;
    newLikes = 0;
    pendingAutoMatches.clear();
    SharedPreferences.getInstance().then((p) => p.remove(_kToken));
    JsonCache.clear();
    navigatorKey.currentState?.popUntil((r) => r.isFirst);
    notifyListeners();
  }

  // ---- option lists from the server (with offline fallbacks) ----
  Map<String, String> assocOption(String key) {
    final o = asMap(config['options'])[key];
    if (o is Map) return o.map((k, v) => MapEntry(k.toString(), tr(v.toString())));
    if (key == 'gender') return {'male': tr('Man'), 'female': tr('Woman'), 'other': tr('Non-binary')};
    if (key == 'looking_for') return {'female': tr('Women'), 'male': tr('Men'), 'everyone': tr('Everyone')};
    return {};
  }

  List<String> listOption(String key) {
    final o = asMap(config['options'])[key];
    if (o is List) return o.map((e) => e.toString()).toList();
    if (key == 'report_reason') {
      return ['Fake profile or scam', 'Asking for money', 'Inappropriate photos', 'Harassment or abusive messages', 'Appears to be under 18', 'Spam or advertising', 'Other']; // i18n-skip (values are sent to the server)
    }
    return [];
  }

  List<String> get countries {
    final c = asStrList(config['countries']);
    return c.isNotEmpty ? c : ['Kenya', 'Nigeria', 'South Africa', 'Tanzania', 'Uganda', 'United Kingdom', 'United States']; // i18n-skip
  }

  Map<String, String> get vibes {
    final v = config['vibes'];
    if (v is Map) return v.map((k, val) => MapEntry(k.toString(), val.toString()));
    return {};
  }

  List<Map<String, dynamic>> get dnaQuestions => asMapList(config['dna_questions']);

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }
}
