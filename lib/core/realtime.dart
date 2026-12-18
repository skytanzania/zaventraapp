import 'dart:async';
import 'dart:math';

import 'package:flutter/widgets.dart';

import 'api.dart';
import 'app_state.dart';
import 'models.dart';

/// Live updates without pulling to refresh.
///
/// While the app is open it asks the server "anything new since event N?" every 3 seconds
/// (api.php?r=sync — a tiny reply, usually "304 nothing changed"). A push notification that
/// arrives while the app is open makes it ask at once. When something changed, the counts
/// and badges update and every open screen that shows that kind of data reloads itself.
///
/// Kinds: message, read, notify, likes, matches, follow, call, counts, me, all.
class Realtime {
  static AppState? _state;
  static int _rev = 0;
  static Timer? _timer;
  static bool _running = false, _busy = false, _paused = false, _again = false;
  static int _fails = 0;
  static AppLifecycleListener? _life;
  static final _events = StreamController<Set<String>>.broadcast();

  static const _every = Duration(seconds: 3);

  /// Changes as they happen.
  static Stream<Set<String>> get events => _events.stream;

  static void start(AppState s) {
    _state = s;
    _life ??= AppLifecycleListener(
      onResume: () {
        _paused = false;
        poke();
      },
      onPause: () => _paused = true,
    );
    if (_running) return;
    _running = true;
    _rev = 0;
    poke();
  }

  static void stop() {
    _running = false;
    _timer?.cancel();
    _rev = 0;
  }

  /// Check right now (a push arrived, the app came back, the member did something).
  static void poke() {
    if (!_running) return;
    if (_busy) {
      _again = true;
      return;
    }
    _timer?.cancel();
    _timer = Timer(Duration.zero, _tick);
  }

  static Future<void> _tick() async {
    if (!_running || Api.token == null) return;
    if (_paused) return; // in the background, push notifications take over; we resume on return
    _busy = true;
    try {
      final r = await Api.get('sync', {'rev': _rev});
      _fails = 0;
      final kinds = asStrList(r['kinds']).toSet();
      _rev = asInt(r['rev']) ?? _rev;
      if (kinds.isNotEmpty) {
        _state?.applySync(r, kinds);
        _events.add(kinds);
      }
    } catch (_) {
      _fails++;
    } finally {
      _busy = false;
      if (_running) {
        final wait = _again ? Duration.zero : (_fails == 0 ? _every : Duration(seconds: min(30, 3 * (_fails + 1))));
        _again = false;
        _timer?.cancel();
        _timer = Timer(wait, _tick);
      }
    }
  }
}

/// Reload a screen when data it shows changes elsewhere:
///   _sub = onRealtime({'message', 'read'}, _refresh);   …   _sub.cancel() in dispose.
StreamSubscription<Set<String>> onRealtime(Set<String> kinds, void Function() reload) {
  DateTime last = DateTime.fromMillisecondsSinceEpoch(0);
  Timer? pending;
  return Realtime.events.listen((k) {
    if (!(k.contains('all') || k.any(kinds.contains))) return;
    // at most one reload per second, even when several changes arrive together
    final since = DateTime.now().difference(last);
    if (since >= const Duration(seconds: 1)) {
      last = DateTime.now();
      reload();
    } else {
      pending?.cancel();
      pending = Timer(const Duration(seconds: 1) - since, () {
        last = DateTime.now();
        reload();
      });
    }
  });
}
