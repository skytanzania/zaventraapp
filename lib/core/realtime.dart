import 'dart:async';
import 'dart:math';

import 'package:centrifuge/centrifuge.dart' as cf;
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
/// On the ZAVENTRA server the app also keeps one WebSocket open (Centrifugo). The server then says
/// "something changed" the moment it happens, the app syncs once, and the 3-second check slows to
/// a safety net every 45 seconds. If the socket drops, the 3-second check takes over again.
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
  static const _everyLive = Duration(seconds: 45);
  static cf.Client? _ws;
  static bool _wsUp = false, _wsTried = false;
  static final List<StreamSubscription> _wsSubs = [];

  /// Changes as they happen.
  static Stream<Set<String>> get events => _events.stream;

  static void start(AppState s) {
    _state = s;
    _life ??= AppLifecycleListener(
      onResume: () {
        _paused = false;
        _wsOpen();
        poke();
      },
      onPause: () {
        _paused = true;
        _wsClose(); // in the background push notifications take over; no open connection drains the battery
      },
    );
    if (_running) return;
    _running = true;
    _rev = 0;
    poke();
    _wsOpen();
  }

  static void stop() {
    _running = false;
    _timer?.cancel();
    _rev = 0;
    _wsClose();
    _wsTried = false;
  }

  /// True while the WebSocket is connected.
  static bool get live => _wsUp;

  static Future<String?> _wsTicket() async {
    try {
      final r = await Api.get('rt/token');
      if (r['enabled'] == true) return asStr(r['token']);
    } catch (_) {}
    return null;
  }

  static Future<void> _wsOpen() async {
    if (!_running || _paused || _ws != null || Api.token == null) return;
    if (_wsTried && _state?.config['realtime'] != true) return;
    _wsTried = true;
    String? url;
    try {
      final r = await Api.get('rt/token');
      if (r['enabled'] != true) return;
      url = asStr(r['url']);
      final token = asStr(r['token']) ?? '';
      if (url == null || token.isEmpty || !_running || _paused || _ws != null) return;
      final c = cf.createClient(
        url,
        cf.ClientConfig(
          token: token,
          getToken: (_) async => (await _wsTicket()) ?? '',
          name: 'zaventra-android',
          maxReconnectDelay: const Duration(seconds: 30),
        ),
      );
      _ws = c;
      _wsSubs
        ..add(c.connected.listen((_) {
          _wsUp = true;
          poke(); // catch anything that happened while connecting
        }))
        ..add(c.disconnected.listen((_) => _wsUp = false))
        ..add(c.connecting.listen((_) {
          if (_wsUp) {
            _wsUp = false;
            poke();
          }
        }))
        ..add(c.publication.listen((_) => poke()));
      await c.connect();
    } catch (_) {
      _wsClose();
    }
  }

  static void _wsClose() {
    for (final s in _wsSubs) {
      s.cancel();
    }
    _wsSubs.clear();
    final c = _ws;
    _ws = null;
    _wsUp = false;
    if (c != null) {
      c.disconnect().catchError((_) {});
    }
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
        final wait = _again
            ? Duration.zero
            : (_fails == 0 ? (_wsUp ? _everyLive : _every) : Duration(seconds: min(30, 3 * (_fails + 1))));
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
