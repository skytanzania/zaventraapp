import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:permission_handler/permission_handler.dart';

import 'api.dart';
import 'realtime.dart';
import 'app_state.dart';
import 'calls.dart';
import 'i18n.dart';
import 'models.dart';

/// Shows in-app banners for notifications that arrive while the app is open.
final GlobalKey<ScaffoldMessengerState> messengerKey = GlobalKey<ScaffoldMessengerState>();

/// Push notifications through Firebase Cloud Messaging.
/// The Firebase settings come from the server (api.php → config), so no rebuild is
/// needed when they are added or changed. Without them, push simply stays off.
class Push {
  static bool _started = false;
  static bool ready = false;
  static String? token;
  static AppState? _state;

  /// The chat currently on screen (no banner for messages from that person).
  static int? openChatWith;

  /// Called when a notification is tapped: (type, id of the member it is about).
  static void Function(String type, int? from, Map<String, dynamic> data)? onOpen;
  static Map<String, dynamic>? _pendingOpen;

  static Future<bool> isPermitted() async {
    try {
      return await Permission.notification.isGranted;
    } catch (_) {
      return false;
    }
  }

  /// Shows the system "Allow notifications?" prompt (Android 13+).
  static Future<bool> requestPermission() async {
    try {
      final st = await Permission.notification.request();
      if (st.isGranted) unawaited(register());
      return st.isGranted;
    } catch (_) {
      return false;
    }
  }

  static Future<void> init(AppState s) async {
    _state = s;
    if (_started) {
      await register();
      return;
    }
    final fb = asMap(s.config['firebase']);
    final apiKey = asStr(fb['api_key']);
    final appId = asStr(fb['app_id']);
    final sender = asStr(fb['sender_id']);
    final project = asStr(fb['project_id']);
    if (apiKey == null || appId == null || sender == null || project == null) return;
    _started = true;
    try {
      if (Firebase.apps.isEmpty) {
        await Firebase.initializeApp(options: FirebaseOptions(apiKey: apiKey, appId: appId, messagingSenderId: sender, projectId: project));
      }
      ready = true;
      FirebaseMessaging.onMessage.listen(_foreground);
      FirebaseMessaging.onMessageOpenedApp.listen((m) => _open(m.data));
      FirebaseMessaging.instance.onTokenRefresh.listen((t) {
        token = t;
        unawaited(_send());
      });
      final initial = await FirebaseMessaging.instance.getInitialMessage();
      if (initial != null) _open(initial.data);
      await register();
    } catch (_) {
      ready = false;
    }
  }

  /// Sends this phone's push token to the server (when signed in).
  static Future<void> register() async {
    if (!ready || Api.token == null) return;
    try {
      token ??= await FirebaseMessaging.instance.getToken();
      await _send();
    } catch (_) {}
  }

  static Future<void> _send() async {
    if (token == null || Api.token == null) return;
    try {
      await Api.post('me/push', {'token': token, 'platform': 'android'});
    } catch (_) {}
  }

  static void _foreground(RemoteMessage m) {
    unawaited(_state?.refreshCounts());
    Realtime.poke(); // update open screens at once
    final title = m.notification?.title ?? asStr(m.data['title']) ?? tr('ZAVENTRA');
    final body = m.notification?.body ?? asStr(m.data['body']) ?? '';
    final type = asStr(m.data['type']) ?? '';
    final from = asInt(m.data['from']);
    // Incoming call while the app is open: show the call screen right away.
    if (type == 'call') {
      final id = asInt(m.data['call_id']);
      if (id != null) unawaited(Calls.incoming(id));
      return;
    }
    if (type == 'message' && from != null && openChatWith == from) return;
    messengerKey.currentState
      ?..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(
        content: Text(body.isEmpty ? title : '$title — $body', maxLines: 2, overflow: TextOverflow.ellipsis),
        action: SnackBarAction(label: tr('Open'), onPressed: () => _open(m.data)),
        duration: const Duration(seconds: 5),
      ));
  }

  static void _open(Map<String, dynamic> data) {
    final handler = onOpen;
    if (handler == null) {
      _pendingOpen = data; // the home screen is not ready yet; it picks this up
      return;
    }
    handler(asStr(data['type']) ?? '', asInt(data['from']), data);
  }

  /// Called by the home screen once it can navigate.
  static void flushPending() {
    final d = _pendingOpen;
    _pendingOpen = null;
    if (d != null) _open(d);
  }
}
