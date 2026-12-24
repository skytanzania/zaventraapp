import 'dart:async';
import 'dart:io';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';

/// Crash reporting, error monitoring and usage analytics, sent to our own server
/// (shown to admins under Admin → Insights on the website). Small, batched and silent.
class Monitor {
  static const appVersion = '2.1.0';
  static String _device = '';
  static final List<Map<String, dynamic>> _queue = [];
  static final Map<String, DateTime> _recent = {};

  static Future<void> init() async {
    try {
      final p = await SharedPreferences.getInstance();
      _device = p.getString('zaventra_device') ?? '';
      if (_device.isEmpty) {
        final r = Random.secure();
        _device = List.generate(16, (_) => r.nextInt(16).toRadixString(16)).join();
        await p.setString('zaventra_device', _device);
      }
    } catch (_) {}

    // Flutter framework errors (layout, build, rendering)…
    final prev = FlutterError.onError;
    FlutterError.onError = (details) {
      prev?.call(details);
      report('flutter', details.exceptionAsString(), details.stack);
    };
    // …and everything else (async errors, plugins).
    PlatformDispatcher.instance.onError = (error, stack) {
      report('dart', error.toString(), stack);
      return true;
    };
    Timer.periodic(const Duration(seconds: 45), (_) => flush());
  }

  /// Sends one crash/error report (the same error at most once a minute).
  static void report(String kind, String message, StackTrace? stack) {
    // Visible in the device log (adb logcat -s flutter) in debug and test builds.
    if (kDebugMode || const bool.fromEnvironment('SMOKE')) debugPrint('ZAVENTRA ERROR [$kind] $message\n${(stack ?? StackTrace.current).toString().split('\n').take(12).join('\n')}');
    if (kDebugMode) return;
    final key = '$kind|$message';
    final last = _recent[key];
    if (last != null && DateTime.now().difference(last).inSeconds < 60) return;
    _recent[key] = DateTime.now();
    final msg = message.length > 480 ? message.substring(0, 480) : message;
    unawaited(Api.post('log/error', {
      'kind': kind,
      'message': msg,
      'stack': (stack ?? StackTrace.current).toString().split('\n').take(40).join('\n'),
      'app_version': appVersion,
      'os': '${Platform.operatingSystem} ${Platform.operatingSystemVersion}'.substring(0, min(40, '${Platform.operatingSystem} ${Platform.operatingSystemVersion}'.length)),
      'device': _device,
    }).catchError((_) => <String, dynamic>{}));
  }

  /// Records a usage event, e.g. Monitor.event('call_started', {'type': 'video'}).
  static void event(String name, [Map<String, Object?>? props]) {
    _queue.add({'name': name, if (props != null) 'props': props});
    if (_queue.length >= 20) unawaited(flush());
  }

  static Future<void> flush() async {
    if (_queue.isEmpty) return;
    final batch = List<Map<String, dynamic>>.from(_queue);
    _queue.clear();
    try {
      await Api.post('log/events', {'device': _device, 'events': batch});
    } catch (_) {
      if (_queue.length < 200) _queue.insertAll(0, batch); // try again later
    }
  }
}

/// Logs a screen view each time a page is opened.
class ScreenObserver extends NavigatorObserver {
  @override
  void didPush(Route<dynamic> route, Route<dynamic>? previousRoute) {
    final name = route.settings.name;
    if (name != null && name.isNotEmpty) Monitor.event('screen_$name');
  }
}
