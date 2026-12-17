import 'dart:async';

import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'models.dart';

final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

class AppState extends ChangeNotifier {
  static const _kToken = 'zaventra_token';

  bool ready = false;
  bool offline = false;
  Map<String, dynamic>? user;
  Map<String, dynamic> config = {};
  int unreadMessages = 0;
  int unreadNotifications = 0;
  int newLikes = 0;
  Timer? _timer;

  bool get loggedIn => user != null;
  bool get isPremium => asBool(user?['premium']);
  int get myId => asInt(user?['id']) ?? 0;
  String? get myPhoto => asStr(user?['photo']);
  String get myName => asStr(user?['name']) ?? '';

  Future<void> init() async {
    Api.onUnauthorized = _clear;
    final prefs = await SharedPreferences.getInstance();
    Api.token = prefs.getString(_kToken);
    await loadConfig();
    if (Api.token != null) {
      try {
        await refreshMe();
        offline = false;
      } on ApiException catch (e) {
        offline = e.status == 0;
      }
    }
    ready = true;
    notifyListeners();
  }

  Future<void> retryStartup() async {
    ready = false;
    notifyListeners();
    await init();
  }

  Future<void> loadConfig() async {
    try {
      config = await Api.get('config');
    } catch (_) {}
  }

  Future<void> _onAuth(Map<String, dynamic> r) async {
    final t = asStr(r['token']);
    if (t == null) throw ApiException('Login failed. Please try again.');
    Api.token = t;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kToken, t);
    user = asMap(r['user']);
    offline = false;
    _startPolling();
    notifyListeners();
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
    _startPolling();
    notifyListeners();
  }

  void setUser(dynamic u) {
    if (u is Map) {
      user = Map<String, dynamic>.from(u);
      notifyListeners();
    }
  }

  void _startPolling() {
    _timer?.cancel();
    refreshCounts();
    _timer = Timer.periodic(const Duration(seconds: 25), (_) => refreshCounts());
  }

  Future<void> refreshCounts() async {
    if (Api.token == null) return;
    try {
      final r = await Api.get('counts');
      unreadMessages = asInt(r['messages']) ?? 0;
      unreadNotifications = asInt(r['notifications']) ?? 0;
      newLikes = asInt(r['likes']) ?? 0;
      notifyListeners();
    } catch (_) {}
  }

  void clearNotificationBadge() {
    unreadNotifications = 0;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await Api.post('auth/logout');
    } catch (_) {}
    _clear();
  }

  void _clear() {
    _timer?.cancel();
    Api.token = null;
    user = null;
    unreadMessages = 0;
    unreadNotifications = 0;
    newLikes = 0;
    SharedPreferences.getInstance().then((p) => p.remove(_kToken));
    navigatorKey.currentState?.popUntil((r) => r.isFirst);
    notifyListeners();
  }

  // ---- option lists from the server (with offline fallbacks) ----
  Map<String, String> assocOption(String key) {
    final o = asMap(config['options'])[key];
    if (o is Map) return o.map((k, v) => MapEntry(k.toString(), v.toString()));
    if (key == 'gender') return const {'male': 'Man', 'female': 'Woman', 'other': 'Non-binary'};
    if (key == 'looking_for') return const {'female': 'Women', 'male': 'Men', 'everyone': 'Everyone'};
    return const {};
  }

  List<String> listOption(String key) {
    final o = asMap(config['options'])[key];
    if (o is List) return o.map((e) => e.toString()).toList();
    if (key == 'report_reason') {
      return const ['Fake profile or scam', 'Asking for money', 'Inappropriate photos', 'Harassment or abusive messages', 'Appears to be under 18', 'Spam or advertising', 'Other'];
    }
    return const [];
  }

  List<String> get countries {
    final c = asStrList(config['countries']);
    return c.isNotEmpty ? c : const ['Kenya', 'Nigeria', 'South Africa', 'Tanzania', 'Uganda', 'United Kingdom', 'United States'];
  }

  Map<String, String> get vibes {
    final v = config['vibes'];
    if (v is Map) return v.map((k, val) => MapEntry(k.toString(), val.toString()));
    return const {};
  }

  List<Map<String, dynamic>> get dnaQuestions => asMapList(config['dna_questions']);

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }
}
