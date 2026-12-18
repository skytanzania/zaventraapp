import 'dart:async';

import 'package:flutter/material.dart';
import 'package:permission_handler/permission_handler.dart';

import '../screens/call_screen.dart';
import '../screens/premium_screen.dart';
import 'api.dart';
import 'app_state.dart';
import 'i18n.dart';
import 'models.dart';
import 'monitor.dart';

/// Starts calls and shows incoming ones. Calls are one-to-one, peer-to-peer WebRTC
/// (audio/video go directly between the phones, or through a TURN relay when a network
/// blocks that); our server only passes the connection details between the two phones.
class Calls {
  /// The call currently on screen (incoming, ringing or connected).
  static int? activeCallId;
  static final Set<int> _handled = {};

  static ScaffoldMessengerState? get _messenger => navigatorKey.currentContext == null ? null : ScaffoldMessenger.maybeOf(navigatorKey.currentContext!);

  static void _toast(String msg) => _messenger?.showSnackBar(SnackBar(content: Text(msg)));

  /// Camera and microphone permission (asked the first time a call needs them).
  static Future<bool> _permissions(bool video) async {
    final asks = <Permission>[Permission.microphone, if (video) Permission.camera];
    final res = await asks.request();
    final ok = res.values.every((s) => s.isGranted || s.isLimited);
    if (!ok) {
      final forever = res.values.any((s) => s.isPermanentlyDenied);
      _messenger?.showSnackBar(SnackBar(
        content: Text(video ? tr('Allow the camera and microphone to make video calls.') : tr('Allow the microphone to make voice calls.')),
        action: forever ? SnackBarAction(label: tr('Settings'), onPressed: openAppSettings) : null,
      ));
    }
    return ok;
  }

  /// Calls [m] — 'voice' or 'video'.
  static Future<void> start(BuildContext context, Member m, String type) async {
    if (activeCallId != null) return;
    if (!await _permissions(type == 'video')) return;
    try {
      final r = await Api.post('call/start', {'to': m.id, 'type': type});
      final call = asMap(r['call']);
      final id = asInt(call['id']);
      if (id == null) return;
      Monitor.event('call_started', {'type': type});
      final peer = r['user'] is Map ? Member.from(r['user']) : m;
      navigatorKey.currentState?.push(MaterialPageRoute(
        settings: const RouteSettings(name: 'call'),
        builder: (_) => CallScreen(callId: id, peer: peer, video: type == 'video', outgoing: true, iceServers: asMapList(r['ice_servers'])),
      ));
    } on ApiException catch (e) {
      if (e.code == 'call_premium') {
        final nav = navigatorKey.currentState;
        _messenger?.showSnackBar(SnackBar(
          content: Text(e.message),
          action: SnackBarAction(label: tr('Go Premium'), onPressed: () => nav?.push(MaterialPageRoute(builder: (_) => const PremiumScreen()))),
        ));
      } else {
        _toast(e.message);
      }
    }
  }

  /// A call is ringing for this member (from a push notification, a tap on one, or the
  /// periodic check). Opens the incoming-call screen once.
  static Future<void> incoming(int callId) async {
    if (activeCallId == callId || _handled.contains(callId) || Api.token == null) return;
    _handled.add(callId);
    try {
      final r = await Api.get('call', {'id': callId});
      final call = asMap(r['call']);
      if (r['user'] is! Map || asStr(call['direction']) != 'incoming') return;
      final peer = Member.from(r['user']);
      if (asStr(call['status']) != 'ringing') {
        _toast('📵 ${trf('Missed call from {0}', [peer.name])}');
        return;
      }
      if (activeCallId != null) return; // already on another call; it will show as missed
      Monitor.event('call_incoming', {'type': asStr(call['type'])});
      navigatorKey.currentState?.push(MaterialPageRoute(
        settings: const RouteSettings(name: 'call_incoming'),
        builder: (_) => CallScreen(callId: callId, peer: peer, video: asStr(call['type']) == 'video', outgoing: false, iceServers: asMapList(r['ice_servers'])),
      ));
    } catch (_) {
      _handled.remove(callId);
    }
  }

  /// Ask permissions before accepting an incoming call.
  static Future<bool> permissionsFor(bool video) => _permissions(video);
}
