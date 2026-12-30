import 'dart:async';
import 'dart:convert';
import 'dart:math';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_webrtc/flutter_webrtc.dart';
import 'package:livekit_client/livekit_client.dart' as lk;
import 'package:permission_handler/permission_handler.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/i18n.dart';
import '../core/models.dart';
import '../core/monitor.dart';
import '../core/realtime.dart';
import '../core/video_guard.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/gifts_ui.dart';
import '../core/gifts.dart';
import 'profile_screen.dart';

/* =====================================================================
 *  LIVE STREAMS — WebRTC, like video calls. Two ways, chosen by the server:
 *  • Live video server (LiveKit, "sfu"): the host's phone sends ONE stream in
 *    three qualities; the server gives each viewer the quality their network
 *    can take. No viewer limit. Comments / hearts / counts arrive as room
 *    messages, so viewers never poll.
 *  • Phone to phone ("p2p", fallback): the host's phone sends a copy to each
 *    viewer; small audiences only.
 *  Going live needs an active subscription; watching and commenting are free.
 * ===================================================================== */

/// Messages the API sends into a live room: c = comment, h = hearts, s = stats, end.
Map<String, dynamic>? _lkMessage(List<int> data) {
  try {
    return asMap(jsonDecode(utf8.decode(data)));
  } catch (_) {
    return null;
  }
}

Future<bool> _camMic() async {
  final res = await [Permission.camera, Permission.microphone].request();
  return res.values.every((s) => s.isGranted || s.isLimited);
}

/// Open someone's live (from the strip, a push or their profile).
Future<void> openLive(BuildContext context, int liveId, {Member? host}) async {
  if (!requireAuth(context, tr('Create a free account to watch lives.'))) return;
  await push(context, LiveWatchScreen(liveId: liveId, host: host));
}

/// "Go live" — Premium only.
Future<void> goLive(BuildContext context) async {
  if (!requireAuth(context, tr('Create a free account to go live.'))) return;
  final s = context.read<AppState>();
  if (!s.isPremium) {
    showPremiumUpsell(context, tr('Going live is for members with an active subscription. Watching lives is free.'));
    return;
  }
  if (!await _camMic()) {
    if (context.mounted) showSnack(context, tr('Allow the camera and microphone to go live.'), error: true);
    return;
  }
  if (context.mounted) await push(context, const LiveHostScreen());
}

/// Horizontal "Live now" row with a "Go live" button first (shown at the top of People).
class LiveStrip extends StatefulWidget {
  const LiveStrip({super.key});
  @override
  State<LiveStrip> createState() => _LiveStripState();
}

class _LiveStripState extends State<LiveStrip> {
  List<Map<String, dynamic>> _lives = [];
  Timer? _t;
  StreamSubscription<Set<String>>? _rt;

  @override
  void initState() {
    super.initState();
    _load();
    _t = Timer.periodic(const Duration(seconds: 30), (_) => _load());
    _rt = onRealtime({'live'}, _load);
  }

  @override
  void dispose() {
    _t?.cancel();
    _rt?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('live/list');
      if (mounted) setState(() => _lives = asMapList(r['lives']));
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    final mine = context.watch<AppState>().myId;
    final others = _lives.where((l) => asInt(l['host_id']) != mine).toList();
    return SizedBox(
      height: 104,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 6),
        children: [
          _bubble(
            onTap: () => goLive(context).then((_) => _load()),
            child: Container(
              decoration: const BoxDecoration(gradient: zGradient, shape: BoxShape.circle),
              child: const Icon(Icons.videocam_rounded, color: Colors.white, size: 30),
            ),
            label: tr('Go live'),
            badge: null,
          ),
          for (final l in others)
            _bubble(
              onTap: () => openLive(context, asInt(l['id'])!, host: Member(asMap(l['host']))).then((_) => _load()),
              child: ZAvatar(url: Member(asMap(l['host'])).thumb, name: Member(asMap(l['host'])).name, seed: asInt(l['host_id']) ?? 0, size: 62),
              label: Member(asMap(l['host'])).name,
              badge: '${asInt(l['viewers']) ?? 0}',
            ),
          if (others.isEmpty)
            Padding(
              padding: const EdgeInsets.only(left: 6, top: 18),
              child: Text(tr('No one is live right now.\nBe the first!'), style: TextStyle(color: ZColors.muted, fontSize: 13, height: 1.35)),
            ),
        ],
      ),
    );
  }

  Widget _bubble({required VoidCallback onTap, required Widget child, required String label, String? badge}) => GestureDetector(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.only(right: 12),
          child: SizedBox(
            width: 70,
            child: Column(children: [
              Stack(clipBehavior: Clip.none, alignment: Alignment.bottomCenter, children: [
                Container(
                  width: 68,
                  height: 68,
                  padding: const EdgeInsets.all(3),
                  decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: badge == null ? ZColors.brand : const Color(0xFFEF4444), width: 2.4)),
                  child: ClipOval(child: SizedBox.expand(child: child)),
                ),
                if (badge != null)
                  Positioned(
                    bottom: -6,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                      decoration: BoxDecoration(color: const Color(0xFFEF4444), borderRadius: BorderRadius.circular(8), border: Border.all(color: Colors.white, width: 1.5)),
                      child: Text('LIVE · $badge', style: const TextStyle(color: Colors.white, fontSize: 9.5, fontWeight: FontWeight.w900)),
                    ),
                  ),
              ]),
              const SizedBox(height: 9),
              Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: ZColors.ink)),
            ]),
          ),
        ),
      );
}

/* ---------------- shared bits ---------------- */

class _Comment {
  final int id, userId;
  final String kind, body, name;
  final String? photo, giftEmoji, giftName, badge;
  final bool highlight;
  _Comment(Map<String, dynamic> m)
      : id = asInt(m['id']) ?? 0,
        userId = asInt(m['user_id']) ?? 0,
        kind = asStr(m['kind']) ?? 'text',
        body = asStr(m['body']) ?? '',
        name = asStr(m['name']) ?? '',
        photo = asStr(m['photo']),
        giftEmoji = asStr(asMap(m['gift'])['emoji']),
        giftName = asStr(asMap(m['gift'])['name']),
        badge = asStr(m['badge']),
        highlight = asBool(m['highlight']);
  bool get isGift => kind == 'gift' && giftEmoji != null;
  String get giftText => trf('{0} sent {1}', [name, '${giftEmoji ?? ''} ${tr(giftName ?? '')}']);
}

/// Comments floating over the video (newest at the bottom).
class _CommentFeed extends StatelessWidget {
  final List<_Comment> items;
  const _CommentFeed({required this.items});
  @override
  Widget build(BuildContext context) {
    final list = items.where((c) => c.kind != 'heart').toList();
    final shown = list.length > 40 ? list.sublist(list.length - 40) : list;
    return ShaderMask(
      shaderCallback: (r) => const LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Colors.transparent, Colors.black, Colors.black], stops: [0, .25, 1]).createShader(r),
      blendMode: BlendMode.dstIn,
      child: ListView.builder(
        reverse: true,
        padding: const EdgeInsets.only(top: 40),
        itemCount: shown.length,
        itemBuilder: (_, i) {
          final c = shown[shown.length - 1 - i];
          return Padding(
            padding: const EdgeInsets.only(bottom: 6),
            child: Align(
              alignment: Alignment.centerLeft,
              child: Container(
                padding: const EdgeInsets.fromLTRB(5, 5, 12, 5),
                decoration: c.isGift
                    ? BoxDecoration(
                        gradient: const LinearGradient(colors: [Color(0xE6FF4D94), Color(0xE67C3AED)]),
                        borderRadius: BorderRadius.circular(18),
                        boxShadow: [BoxShadow(color: const Color(0xFFFF4D94).withValues(alpha: .4), blurRadius: 12)])
                    : BoxDecoration(
                        color: c.highlight ? const Color(0x66B7791F) : Colors.black.withValues(alpha: .35),
                        borderRadius: BorderRadius.circular(18),
                        border: c.highlight ? Border.all(color: const Color(0xFFFFC94D), width: 1.4) : null),
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  ZAvatar(url: c.photo, name: c.name, seed: c.userId, size: 26),
                  const SizedBox(width: 7),
                  Flexible(
                    child: Text.rich(
                      TextSpan(children: [
                        TextSpan(
                            text: '${c.name}${c.badge != null ? ' ${Gifts.badgeLabel(c.badge)}' : ''}  ',
                            style: TextStyle(fontWeight: FontWeight.w800, color: c.highlight ? const Color(0xFFFFE08A) : const Color(0xFFFFD1EC))),
                        TextSpan(
                            text: c.isGift ? trf('sent {0}', ['${c.giftEmoji} ${tr(c.giftName ?? '')}']) : (c.kind == 'join' ? tr('joined 👋') : c.body),
                            style: c.isGift ? const TextStyle(fontWeight: FontWeight.w800) : null),
                      ]),
                      style: const TextStyle(color: Colors.white, fontSize: 13.5),
                    ),
                  ),
                ]),
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Little hearts flying up from the heart button.
class _Hearts extends StatefulWidget {
  final int count;
  const _Hearts({required this.count});
  @override
  State<_Hearts> createState() => _HeartsState();
}

class _HeartsState extends State<_Hearts> with TickerProviderStateMixin {
  final _items = <(AnimationController, double)>[];
  int _shown = 0;
  final _rnd = Random();

  @override
  void didUpdateWidget(covariant _Hearts old) {
    super.didUpdateWidget(old);
    final add = min(6, widget.count - _shown);
    for (var i = 0; i < add; i++) {
      final c = AnimationController(vsync: this, duration: Duration(milliseconds: 1600 + _rnd.nextInt(700)));
      final x = _rnd.nextDouble() * 40 - 20;
      _items.add((c, x));
      c.forward().whenComplete(() {
        if (!mounted) return;
        setState(() => _items.removeWhere((e) => e.$1 == c));
        c.dispose();
      });
    }
    _shown = widget.count;
  }

  @override
  void dispose() {
    for (final e in _items) {
      e.$1.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => IgnorePointer(
        child: SizedBox(
          width: 80,
          height: 260,
          child: Stack(children: [
            for (final e in _items)
              AnimatedBuilder(
                animation: e.$1,
                builder: (_, __) {
                  final t = e.$1.value;
                  return Positioned(
                    bottom: t * 240,
                    left: 28 + e.$2 + sin(t * 9) * 10,
                    child: Opacity(opacity: (1 - t).clamp(0, 1), child: Transform.scale(scale: .7 + t * .6, child: const Text('❤️', style: TextStyle(fontSize: 24)))),
                  );
                },
              ),
          ]),
        ),
      );
}

Widget _liveBadge(String text) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(color: const Color(0xFFEF4444), borderRadius: BorderRadius.circular(8)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        const Icon(Icons.circle, color: Colors.white, size: 8),
        const SizedBox(width: 5),
        Text(text, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 12)),
      ]),
    );

Widget _pill(IconData icon, String text) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(color: Colors.black.withValues(alpha: .38), borderRadius: BorderRadius.circular(8)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(icon, color: Colors.white, size: 15),
        const SizedBox(width: 4),
        Text(text, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 12)),
      ]),
    );

String _clock(Duration d) => '${d.inMinutes.toString().padLeft(2, '0')}:${(d.inSeconds % 60).toString().padLeft(2, '0')}';

Widget _roundBtn(IconData icon, VoidCallback onTap, {Color? color}) => Material(
      color: color ?? Colors.black.withValues(alpha: .38),
      shape: const CircleBorder(),
      child: InkWell(customBorder: const CircleBorder(), onTap: onTap, child: SizedBox(width: 44, height: 44, child: Icon(icon, color: Colors.white, size: 22))),
    );

/// Comment box at the bottom of both screens.
class _CommentBox extends StatelessWidget {
  final TextEditingController ctl;
  final VoidCallback onSend;
  final List<Widget> trailing;
  const _CommentBox({required this.ctl, required this.onSend, this.trailing = const []});
  @override
  Widget build(BuildContext context) => Row(children: [
        Expanded(
          child: TextField(
            controller: ctl,
            maxLength: 200,
            textInputAction: TextInputAction.send,
            onSubmitted: (_) => onSend(),
            style: const TextStyle(color: Colors.white),
            decoration: InputDecoration(
              counterText: '',
              hintText: tr('Say something…'),
              hintStyle: const TextStyle(color: Colors.white70),
              filled: true,
              fillColor: Colors.black.withValues(alpha: .35),
              contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
              border: OutlineInputBorder(borderRadius: BorderRadius.circular(24), borderSide: BorderSide.none),
              suffixIcon: IconButton(icon: const Icon(Icons.send_rounded, color: Colors.white), onPressed: onSend),
            ),
          ),
        ),
        ...trailing,
      ]);
}

/* =====================================================================
 *  HOST
 * ===================================================================== */
class LiveHostScreen extends StatefulWidget {
  const LiveHostScreen({super.key});
  @override
  State<LiveHostScreen> createState() => _LiveHostScreenState();
}

class _ViewerPc {
  final RTCPeerConnection pc;
  bool remoteSet = false;
  final pendingIce = <RTCIceCandidate>[];
  _ViewerPc(this.pc);
}

class _LiveHostScreenState extends State<LiveHostScreen> {
  final _burst = GlobalKey<GiftBurstState>();
  int _giftCoins = 0;
  final _localR = RTCVideoRenderer();
  MediaStream? _local;
  final _title = TextEditingController();
  final _comment = TextEditingController();
  int? _liveId;
  List<Map<String, dynamic>> _ice = const [];
  bool _starting = false, _ended = false, _front = true, _mic = true, _warn = false;
  final Map<int, _ViewerPc> _pcs = {};
  final List<Map<String, dynamic>> _outbox = [];
  final List<_Comment> _comments = [];
  int _after = 0, _cafter = 0, _viewers = 0, _hearts = 0, _peak = 0;
  DateTime? _since;
  Timer? _pollT, _flushT, _clockT, _guardT;
  bool _polling = false, _guardBusy = false;
  final _guard = VideoGuard();
  // live video server
  bool _sfu = false;
  lk.Room? _room;
  lk.EventsListener<lk.RoomEvent>? _roomL;
  lk.LocalVideoTrack? _lkVideo;
  lk.LocalAudioTrack? _lkAudio;

  @override
  void initState() {
    super.initState();
    _sfu = context.read<AppState>().config['live_mode'] == 'sfu';
    _init();
  }

  Future<void> _init() async {
    await _localR.initialize();
    if (_sfu) {
      try {
        // HD camera: the live server makes the smaller copies for slow networks
        _lkVideo = await lk.LocalVideoTrack.createCameraTrack(
            const lk.CameraCaptureOptions(cameraPosition: lk.CameraPosition.front, params: lk.VideoParametersPresets.h720_169, maxFrameRate: 30));
        _lkAudio = await lk.LocalAudioTrack.create(const lk.AudioCaptureOptions());
        _local = _lkVideo!.mediaStream;
        _localR.srcObject = _local;
        await Helper.setSpeakerphoneOn(true);
      } catch (e) {
        if (mounted) showSnack(context, tr('Allow the camera and microphone to go live.'), error: true);
      }
      VideoGuard.warmUp();
      if (mounted) setState(() {});
      return;
    }
    try {
      _local = await navigator.mediaDevices.getUserMedia({
        'audio': {'echoCancellation': true, 'noiseSuppression': true, 'autoGainControl': true},
        // smaller video: the phone sends one copy to every viewer
        'video': {'facingMode': 'user', 'width': {'ideal': 640}, 'height': {'ideal': 360}, 'frameRate': {'ideal': 20}},
      });
      _localR.srcObject = _local;
      await Helper.setSpeakerphoneOn(true);
    } catch (e) {
      if (mounted) showSnack(context, tr('Allow the camera and microphone to go live.'), error: true);
    }
    VideoGuard.warmUp();
    if (mounted) setState(() {});
  }

  Future<void> _start() async {
    if (_local == null || _starting) return;
    setState(() => _starting = true);
    try {
      final r = await Api.post('live/start', {'title': _title.text.trim()});
      _ice = asMapList(r['ice']);
      _liveId = asInt(asMap(r['live'])['id']);
      _since = DateTime.now();
      final lkInfo = asMap(r['lk']);
      if (lkInfo.isNotEmpty && _lkVideo != null) {
        if (!await _connectRoom(asStr(lkInfo['url']) ?? '', asStr(lkInfo['token']) ?? '')) {
          await _finish(tr('Could not reach the live server. Please try again.'));
          return;
        }
        _pollT = Timer.periodic(const Duration(seconds: 2), (_) => _poll()); // comments + counts; no signalling needed
      } else {
        if (_lkVideo != null) {
          // the server switched to phone-to-phone: use our camera tracks directly
          await _local!.addTrack(_lkAudio!.mediaStreamTrack);
        }
        _pollT = Timer.periodic(const Duration(milliseconds: 1000), (_) => _poll());
        _flushT = Timer.periodic(const Duration(milliseconds: 400), (_) => _flush());
      }
      Monitor.event('live_start', {'mode': lkInfo.isNotEmpty ? 'sfu' : 'p2p'});
      _clockT = Timer.periodic(const Duration(seconds: 1), (_) {
        if (mounted) setState(() {});
      });
      _guardT = Timer.periodic(const Duration(milliseconds: 1500), (_) => _guardTick());
      HapticFeedback.mediumImpact();
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'premium') {
        showPremiumUpsell(context, e.message);
      } else {
        showSnack(context, e.message, error: true);
      }
    } finally {
      if (mounted) setState(() => _starting = false);
    }
  }

  Future<bool> _connectRoom(String url, String token) async {
    try {
      final room = lk.Room(
        roomOptions: const lk.RoomOptions(
          dynacast: true,
          defaultVideoPublishOptions: lk.VideoPublishOptions(simulcast: true, videoEncoding: lk.VideoEncoding(maxFramerate: 30, maxBitrate: 1700000)),
        ),
      );
      _roomL = room.createListener()
        ..on<lk.RoomDisconnectedEvent>((_) {
          if (!_ended) _finish(tr('Your live has ended.'));
        });
      await room.connect(url, token);
      await room.localParticipant!.publishVideoTrack(_lkVideo!);
      await room.localParticipant!.publishAudioTrack(_lkAudio!);
      _room = room;
      return true;
    } catch (e) {
      Monitor.event('live_server_error', {'e': e.toString().substring(0, min(120, e.toString().length))});
      return false;
    }
  }

  Future<void> _closeRoom() async {
    final room = _room;
    _room = null;
    await _roomL?.dispose();
    _roomL = null;
    if (room != null) {
      try {
        await room.disconnect();
        await room.dispose();
      } catch (_) {}
    }
    for (final t in [_lkVideo, _lkAudio]) {
      try {
        await t?.stop();
      } catch (_) {}
    }
  }

  Future<_ViewerPc> _newPc(int viewer) async {
    final old = _pcs.remove(viewer);
    await old?.pc.close();
    final pc = await createPeerConnection({'iceServers': _ice, 'sdpSemantics': 'unified-plan'});
    final v = _ViewerPc(pc);
    _pcs[viewer] = v;
    for (final t in _local?.getTracks() ?? <MediaStreamTrack>[]) {
      await pc.addTrack(t, _local!);
    }
    pc.onIceCandidate = (c) {
      if (c.candidate == null || c.candidate!.isEmpty) return;
      _outbox.add({'to': viewer, 'kind': 'ice', 'payload': jsonEncode({'candidate': c.candidate, 'sdpMid': c.sdpMid, 'sdpMLineIndex': c.sdpMLineIndex})});
    };
    pc.onConnectionState = (st) {
      if (st == RTCPeerConnectionState.RTCPeerConnectionStateFailed) _drop(viewer);
    };
    return v;
  }

  Future<void> _drop(int viewer) async {
    final v = _pcs.remove(viewer);
    try {
      await v?.pc.close();
    } catch (_) {}
  }

  Future<void> _onSignal(Map<String, dynamic> s) async {
    final from = asInt(s['from']) ?? 0;
    final kind = asStr(s['kind']);
    Map<String, dynamic> p = {};
    try {
      p = asMap(jsonDecode(asStr(s['payload']) ?? '{}'));
    } catch (_) {}
    try {
      switch (kind) {
        case 'join':
          final v = await _newPc(from);
          final offer = await v.pc.createOffer({'offerToReceiveAudio': false, 'offerToReceiveVideo': false});
          await v.pc.setLocalDescription(offer);
          _outbox.add({'to': from, 'kind': 'offer', 'payload': jsonEncode({'type': offer.type, 'sdp': offer.sdp})});
          await _flush();
        case 'answer':
          final v = _pcs[from];
          if (v == null || v.remoteSet) return;
          await v.pc.setRemoteDescription(RTCSessionDescription(asStr(p['sdp']), asStr(p['type']) ?? 'answer'));
          v.remoteSet = true;
          for (final c in v.pendingIce) {
            await v.pc.addCandidate(c);
          }
          v.pendingIce.clear();
        case 'ice':
          final v = _pcs[from];
          if (v == null) return;
          final c = RTCIceCandidate(asStr(p['candidate']), asStr(p['sdpMid']), asInt(p['sdpMLineIndex']));
          if (v.remoteSet) {
            await v.pc.addCandidate(c);
          } else {
            v.pendingIce.add(c);
          }
        case 'leave':
          await _drop(from);
      }
    } catch (_) {}
  }

  Future<void> _flush() async {
    if (_outbox.isEmpty || _liveId == null || _ended) return;
    final batch = List<Map<String, dynamic>>.from(_outbox);
    _outbox.clear();
    try {
      await Api.post('live/signal', {'id': _liveId, 'signals': batch});
    } catch (_) {
      if (!_ended) _outbox.insertAll(0, batch);
    }
  }

  Future<void> _poll() async {
    if (_polling || _liveId == null || _ended) return;
    _polling = true;
    try {
      final r = await Api.get('live/poll', {'id': _liveId, 'after': _after, 'cafter': _cafter});
      final l = asMap(r['live']);
      if (asStr(l['status']) != 'live') return await _finish(asStr(l['end_reason']) == 'safety' ? tr('Your live was stopped for safety.') : tr('Your live has ended.'));
      for (final s in asMapList(r['signals'])) {
        _after = max(_after, asInt(s['id']) ?? 0);
        await _onSignal(s);
      }
      final ids = ((r['viewer_ids'] as List?) ?? const []).map((e) => asInt(e) ?? 0).toSet();
      for (final v in _pcs.keys.toList()) {
        if (!ids.contains(v)) await _drop(v);
      }
      final cm = asMapList(r['comments']).map(_Comment.new).toList();
      if (cm.isNotEmpty) _cafter = cm.last.id;
      if (mounted) {
        for (final c in cm.where((c) => c.isGift)) {
          _burst.currentState?.show(c.giftEmoji!, c.giftText);
        }
        setState(() {
          _comments.addAll(cm);
          _viewers = asInt(l['viewers']) ?? _viewers;
          _hearts = asInt(l['hearts']) ?? _hearts;
          _giftCoins = asInt(l['gift_coins']) ?? _giftCoins;
          _peak = max(_peak, _viewers);
        });
      }
    } catch (_) {
    } finally {
      _polling = false;
    }
  }

  Future<void> _guardTick() async {
    if (_guardBusy || _ended || _local == null) return;
    _guardBusy = true;
    try {
      final tracks = _local!.getVideoTracks();
      final v = await _guard.check(tracks.isEmpty ? null : tracks.first);
      if (v == null) return;
      if (mounted && v.blur != _warn) setState(() => _warn = v.blur);
      if (v.violation != null) {
        final app = context.read<AppState>();
        Map<String, dynamic> r = const {};
        try {
          final shots = await _guard.snapshots.encode();
          r = await Api.post('live/violation', {'id': _liveId, 'who': 'self', 'kind': v.violation, 'score': v.score.toStringAsFixed(3), if (shots.isNotEmpty) 'shots': shots});
          _guard.snapshots.clear();
        } catch (_) {}
        await _finish(tr('Your live was stopped: nudity was detected on your camera.'));
        if (asStr(r['banned']) == 'me') {
          Future.delayed(const Duration(milliseconds: 1500), () => app.showBanned(asStr(r['action']) == 'suspended'
              ? tr('Your account has been suspended for showing nudity in a live stream. It stays suspended until an administrator reviews it.')
              : tr('Your account has been banned for showing nudity in a live stream.')));
        }
      }
    } finally {
      _guardBusy = false;
    }
  }

  Future<void> _sendComment() async {
    final t = _comment.text.trim();
    if (t.isEmpty || _liveId == null) return;
    _comment.clear();
    try {
      await Api.post('live/comment', {'id': _liveId, 'body': t});
      _poll();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _flip() async {
    final t = _local?.getVideoTracks();
    if (t == null || t.isEmpty) return;
    await Helper.switchCamera(t.first);
    setState(() => _front = !_front);
  }

  void _toggleMic() {
    if (_lkAudio != null && _room != null) {
      _mic ? _lkAudio!.mute(stopOnMute: false) : _lkAudio!.unmute(stopOnMute: false);
    } else {
      for (final t in _local?.getAudioTracks() ?? <MediaStreamTrack>[]) {
        t.enabled = !_mic;
      }
    }
    setState(() => _mic = !_mic);
  }

  Future<void> _finish(String message) async {
    if (_ended) return;
    _ended = true;
    for (final t in [_pollT, _flushT, _clockT, _guardT]) {
      t?.cancel();
    }
    final dur = _since == null ? Duration.zero : DateTime.now().difference(_since!);
    if (_liveId != null) {
      try {
        await Api.post('live/end', {'id': _liveId});
      } catch (_) {}
    }
    for (final v in _pcs.values) {
      try {
        await v.pc.close();
      } catch (_) {}
    }
    _pcs.clear();
    await _closeRoom();
    if (!mounted) return;
    setState(() {});
    if (_liveId != null) {
      await showDialog<void>(
        context: context,
        builder: (c) => AlertDialog(
          icon: const Icon(Icons.videocam_off_rounded, size: 38),
          title: Text(message),
          content: Text(trf('{0} live · {1} viewers at most · {2} hearts', [_clock(dur), _peak, _hearts]), textAlign: TextAlign.center),
          actions: [FilledButton(onPressed: () => Navigator.pop(c), child: Text(tr('Done')))],
        ),
      );
    }
    if (mounted) Navigator.of(context).maybePop();
  }

  Future<bool> _confirmEnd() async {
    if (_liveId == null || _ended) return true;
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(tr('End your live?')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('Keep going'))),
          FilledButton(style: FilledButton.styleFrom(backgroundColor: ZColors.red), onPressed: () => Navigator.pop(c, true), child: Text(tr('End live'))),
        ],
      ),
    );
    if (ok == true) await _finish(tr('Your live has ended.'));
    return false;
  }

  @override
  void dispose() {
    for (final t in [_pollT, _flushT, _clockT, _guardT]) {
      t?.cancel();
    }
    if (_liveId != null && !_ended) Api.post('live/end', {'id': _liveId}).catchError((_) => <String, dynamic>{});
    for (final v in _pcs.values) {
      v.pc.close();
    }
    if (_sfu) {
      _closeRoom();
    } else {
      for (final t in _local?.getTracks() ?? <MediaStreamTrack>[]) {
        t.stop();
      }
      _local?.dispose();
    }
    _localR.dispose();
    _title.dispose();
    _comment.dispose();
    Helper.setSpeakerphoneOn(false).catchError((_) {});
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final live = _liveId != null && !_ended;
    return PopScope(
      canPop: !live,
      onPopInvokedWithResult: (did, _) {
        if (!did) _confirmEnd();
      },
      child: AnnotatedRegion<SystemUiOverlayStyle>(
        value: SystemUiOverlayStyle.light,
        child: Scaffold(
          backgroundColor: Colors.black,
          resizeToAvoidBottomInset: true,
          body: Stack(fit: StackFit.expand, children: [
            if (_local != null) RTCVideoView(_localR, mirror: _front, objectFit: RTCVideoViewObjectFit.RTCVideoViewObjectFitCover) else const ColoredBox(color: Color(0xFF14061F)),
            const DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Color(0x99000000), Colors.transparent, Colors.transparent, Color(0xB3000000)], stops: [0, .22, .55, 1]),
              ),
            ),
            SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(14, 8, 14, 10),
                child: Column(children: [
                  Row(children: [
                    if (live) ...[
                      _liveBadge(tr('LIVE')),
                      const SizedBox(width: 8),
                      _pill(Icons.visibility_rounded, '$_viewers'),
                      const SizedBox(width: 8),
                      _pill(Icons.timer_outlined, _clock(DateTime.now().difference(_since!))),
                      const SizedBox(width: 8),
                      _pill(Icons.favorite_rounded, '$_hearts'),
                      if (_giftCoins > 0) ...[const SizedBox(width: 8), _pill(Icons.card_giftcard_rounded, '$_giftCoins')],
                    ] else
                      Text(tr('Go live'), style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w900)),
                    const Spacer(),
                    _roundBtn(Icons.close_rounded, () => live ? _confirmEnd() : Navigator.of(context).maybePop()),
                  ]),
                  if (_warn && live)
                    Container(
                      margin: const EdgeInsets.only(top: 12),
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(color: const Color(0xE6B91C1C), borderRadius: BorderRadius.circular(16)),
                      child: Row(children: [
                        const Icon(Icons.warning_amber_rounded, color: Colors.white),
                        const SizedBox(width: 10),
                        Expanded(child: Text(tr('Stay dressed. Nudity stops the live and suspends your account.'), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13))),
                      ]),
                    ),
                  const Spacer(),
                  if (!live) ...[
                    TextField(
                      controller: _title,
                      maxLength: 80,
                      style: const TextStyle(color: Colors.white, fontSize: 17, fontWeight: FontWeight.w700),
                      decoration: InputDecoration(
                        counterText: '',
                        hintText: tr('Add a title (optional)'),
                        hintStyle: const TextStyle(color: Colors.white70),
                        filled: true,
                        fillColor: Colors.black.withValues(alpha: .35),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(18), borderSide: BorderSide.none),
                      ),
                    ),
                    const SizedBox(height: 10),
                    GlassChip(icon: Icons.shield_rounded, text: tr('Stay dressed. Nudity stops the live and suspends the account.')),
                    const SizedBox(height: 12),
                    Row(children: [
                      _roundBtn(Icons.flip_camera_android_rounded, _flip),
                      const SizedBox(width: 12),
                      Expanded(
                        child: SizedBox(
                          height: 54,
                          child: FilledButton.icon(
                            style: FilledButton.styleFrom(backgroundColor: const Color(0xFFEF4444), shape: const StadiumBorder()),
                            onPressed: _local == null || _starting ? null : _start,
                            icon: _starting ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white)) : const Icon(Icons.sensors_rounded),
                            label: Text(tr('Start live'), style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w900)),
                          ),
                        ),
                      ),
                    ]),
                  ] else ...[
                    SizedBox(height: 220, child: _CommentFeed(items: _comments)),
                    const SizedBox(height: 8),
                    _CommentBox(ctl: _comment, onSend: _sendComment, trailing: [
                      const SizedBox(width: 8),
                      _roundBtn(_mic ? Icons.mic_rounded : Icons.mic_off_rounded, _toggleMic, color: _mic ? null : ZColors.red),
                      const SizedBox(width: 8),
                      _roundBtn(Icons.flip_camera_android_rounded, _flip),
                    ]),
                  ],
                ]),
              ),
            ),
            if (live) Positioned(right: 10, bottom: 70, child: _Hearts(count: _hearts)),
            Positioned.fill(child: GiftBurst(key: _burst)),
          ]),
        ),
      ),
    );
  }
}

/* =====================================================================
 *  VIEWER
 * ===================================================================== */
class LiveWatchScreen extends StatefulWidget {
  final int liveId;
  final Member? host;
  const LiveWatchScreen({super.key, required this.liveId, this.host});
  @override
  State<LiveWatchScreen> createState() => _LiveWatchScreenState();
}

class _LiveWatchScreenState extends State<LiveWatchScreen> {
  final _burst = GlobalKey<GiftBurstState>();
  final _remoteR = RTCVideoRenderer();
  RTCPeerConnection? _pc;
  bool _remoteSet = false, _video = false, _ended = false, _blur = false, _joined = false, _following = false;
  String _blurWhy = '', _endText = '';
  final _pending = <RTCIceCandidate>[];
  final _outbox = <Map<String, dynamic>>[];
  final _comments = <_Comment>[];
  final _comment = TextEditingController();
  Member? _host;
  String _title = '';
  int _after = 0, _cafter = 0, _viewers = 0, _hearts = 0;
  List<Map<String, dynamic>> _ice = const [];
  Timer? _pollT, _flushT, _guardT, _retryT;
  bool _polling = false, _guardBusy = false;
  final _guard = VideoGuard();
  // live video server
  lk.Room? _room;
  lk.EventsListener<lk.RoomEvent>? _roomL;
  final _seen = <int>{};
  int _hostId = 0;

  @override
  void initState() {
    super.initState();
    _host = widget.host;
    _join();
  }

  void _addComments(Iterable<_Comment> cm, {bool animate = true}) {
    final fresh = cm.where((c) => c.id == 0 || _seen.add(c.id)).toList();
    if (fresh.isEmpty || !mounted) return;
    if (animate) {
      for (final c in fresh.where((c) => c.isGift)) {
        _burst.currentState?.show(c.giftEmoji!, c.giftText);
      }
    }
    setState(() {
      _comments.addAll(fresh);
      if (_comments.length > 200) _comments.removeRange(0, _comments.length - 200);
    });
  }

  Future<void> _connectRoom(String url, String token) async {
    final room = lk.Room(roomOptions: const lk.RoomOptions(dynacast: true));
    _roomL = room.createListener()
      ..on<lk.TrackSubscribedEvent>((e) {
        if (e.track is lk.VideoTrack) {
          _remoteR.srcObject = e.track.mediaStream;
          if (mounted) setState(() => _video = true);
        }
      })
      ..on<lk.TrackUnsubscribedEvent>((e) {
        if (e.track is lk.VideoTrack && mounted) setState(() => _video = false);
      })
      ..on<lk.DataReceivedEvent>((e) {
        final m = _lkMessage(e.data);
        if (m == null) return;
        switch (asStr(m['t'])) {
          case 'c':
            _addComments([_Comment(asMap(m['c']))]);
          case 'h':
            if (mounted && asInt(m['user_id']) != context.read<AppState>().user?['id']) setState(() => _hearts = max(_hearts, asInt(m['hearts']) ?? _hearts));
          case 's':
            if (mounted) {
              setState(() {
                _viewers = asInt(m['viewers']) ?? _viewers;
                _hearts = max(_hearts, asInt(m['hearts']) ?? _hearts);
              });
            }
          case 'end':
            _stop(asStr(m['reason']) == 'safety' ? tr('This live was stopped for safety.') : tr('This live has ended.'));
        }
      })
      ..on<lk.ParticipantDisconnectedEvent>((e) {
        // the host dropped: if they don't come back, the server ends the live within 30 seconds
        if (e.participant.identity == 'u$_hostId') Future.delayed(const Duration(seconds: 35), () => _poll());
      })
      ..on<lk.RoomDisconnectedEvent>((_) {
        if (!_ended) _poll();
      });
    _room = room;
    await room.connect(url, token);
  }

  Future<void> _closeRoom() async {
    final room = _room;
    _room = null;
    await _roomL?.dispose();
    _roomL = null;
    if (room != null) {
      try {
        await room.disconnect();
        await room.dispose();
      } catch (_) {}
    }
  }

  Future<void> _join() async {
    await _remoteR.initialize();
    try {
      final r = await Api.post('live/join', {'id': widget.liveId});
      final l = asMap(r['live']);
      _ice = asMapList(r['ice']);
      _after = max(0, asInt(r['after']) ?? 0);
      final cm = asMapList(r['comments']).map(_Comment.new).toList();
      if (cm.isNotEmpty) _cafter = cm.last.id;
      if (!mounted) return;
      _hostId = asInt(l['host_id']) ?? 0;
      setState(() {
        _joined = true;
        _host = Member(asMap(l['host']));
        _title = asStr(l['title']) ?? '';
        _viewers = asInt(l['viewers']) ?? 0;
        _hearts = asInt(l['hearts']) ?? 0;
        _following = asBool(asMap(l['host'])['following']);
      });
      _addComments(cm, animate: false); // earlier comments: no animations for old gifts
      await Helper.setSpeakerphoneOn(true).catchError((_) {});
      VideoGuard.warmUp();
      final lkInfo = asMap(r['lk']);
      if (lkInfo.isNotEmpty) {
        // live video server: picture, comments and counts all come through the room
        try {
          await _connectRoom(asStr(lkInfo['url']) ?? '', asStr(lkInfo['token']) ?? '');
        } catch (_) {
          _stop(tr('Could not reach the live server. Please try again.'));
          return;
        }
        _guardT = Timer.periodic(const Duration(milliseconds: 1500), (_) => _guardTick());
        Monitor.event('live_watch', {'mode': 'sfu'});
        return;
      }
      _pollT = Timer.periodic(const Duration(milliseconds: 1000), (_) => _poll());
      _flushT = Timer.periodic(const Duration(milliseconds: 400), (_) => _flush());
      _guardT = Timer.periodic(const Duration(milliseconds: 1500), (_) => _guardTick());
      // no picture after a while (the offer got lost): ask the host again
      _retryT = Timer.periodic(const Duration(seconds: 12), (_) {
        if (!_video && !_ended) Api.post('live/join', {'id': widget.liveId}).catchError((_) => <String, dynamic>{});
      });
      Monitor.event('live_watch', {});
    } on ApiException catch (e) {
      if (mounted) setState(() {
        _ended = true;
        _endText = e.code == 'live_full' ? e.message : tr('This live has ended.');
      });
    }
  }

  Future<void> _onSignal(Map<String, dynamic> s) async {
    final kind = asStr(s['kind']);
    Map<String, dynamic> p = {};
    try {
      p = asMap(jsonDecode(asStr(s['payload']) ?? '{}'));
    } catch (_) {}
    try {
      if (kind == 'offer') {
        await _pc?.close();
        _remoteSet = false;
        final pc = await createPeerConnection({'iceServers': _ice, 'sdpSemantics': 'unified-plan'});
        _pc = pc;
        pc.onIceCandidate = (c) {
          if (c.candidate == null || c.candidate!.isEmpty) return;
          _outbox.add({'kind': 'ice', 'payload': jsonEncode({'candidate': c.candidate, 'sdpMid': c.sdpMid, 'sdpMLineIndex': c.sdpMLineIndex})});
        };
        pc.onTrack = (e) {
          if (e.streams.isNotEmpty) _remoteR.srcObject = e.streams.first;
          if (e.track.kind == 'video' && mounted) setState(() => _video = true);
        };
        await pc.setRemoteDescription(RTCSessionDescription(asStr(p['sdp']), asStr(p['type']) ?? 'offer'));
        _remoteSet = true;
        for (final c in _pending) {
          await pc.addCandidate(c);
        }
        _pending.clear();
        final answer = await pc.createAnswer({});
        await pc.setLocalDescription(answer);
        _outbox.add({'kind': 'answer', 'payload': jsonEncode({'type': answer.type, 'sdp': answer.sdp})});
        await _flush();
      } else if (kind == 'ice') {
        final c = RTCIceCandidate(asStr(p['candidate']), asStr(p['sdpMid']), asInt(p['sdpMLineIndex']));
        if (_remoteSet && _pc != null) {
          await _pc!.addCandidate(c);
        } else {
          _pending.add(c);
        }
      }
    } catch (_) {}
  }

  Future<void> _flush() async {
    if (_outbox.isEmpty || _ended) return;
    final batch = List<Map<String, dynamic>>.from(_outbox);
    _outbox.clear();
    try {
      await Api.post('live/signal', {'id': widget.liveId, 'signals': batch});
    } catch (_) {
      if (!_ended) _outbox.insertAll(0, batch);
    }
  }

  Future<void> _poll() async {
    if (_polling || _ended) return;
    _polling = true;
    try {
      final r = await Api.get('live/poll', {'id': widget.liveId, 'after': _after, 'cafter': _cafter});
      final l = asMap(r['live']);
      if (asStr(l['status']) != 'live') {
        _stop(asStr(l['end_reason']) == 'safety' ? tr('This live was stopped for safety.') : tr('This live has ended.'));
        return;
      }
      for (final s in asMapList(r['signals'])) {
        _after = max(_after, asInt(s['id']) ?? 0);
        await _onSignal(s);
      }
      final cm = asMapList(r['comments']).map(_Comment.new).toList();
      if (cm.isNotEmpty) _cafter = cm.last.id;
      _addComments(cm);
      if (mounted) {
        setState(() {
          _viewers = asInt(l['viewers']) ?? _viewers;
          _hearts = asInt(l['hearts']) ?? _hearts;
        });
      }
      // still live but the room connection dropped: connect again
      if (_room != null && _room!.connectionState == lk.ConnectionState.disconnected && !_ended) {
        final again = await Api.post('live/join', {'id': widget.liveId});
        final info = asMap(again['lk']);
        if (info.isNotEmpty) {
          await _closeRoom();
          await _connectRoom(asStr(info['url']) ?? '', asStr(info['token']) ?? '');
        }
      }
    } on ApiException catch (e) {
      if (e.code == 'live_over') _stop(tr('This live has ended.'));
    } catch (_) {
    } finally {
      _polling = false;
    }
  }

  Future<void> _guardTick() async {
    if (_guardBusy || _ended || !_video) return;
    _guardBusy = true;
    try {
      final tracks = _remoteR.srcObject?.getVideoTracks() ?? const <MediaStreamTrack>[];
      final v = await _guard.check(tracks.isEmpty ? null : tracks.first);
      if (v == null) return;
      final why = v.blur ? tr('Video hidden for safety') : '';
      if (mounted && (v.blur != _blur || why != _blurWhy)) {
        setState(() {
          _blur = v.blur;
          _blurWhy = why;
        });
      }
      if (v.violation != null) {
        try {
          final shots = await _guard.snapshots.encode();
          await Api.post('live/violation', {'id': widget.liveId, 'who': 'host', 'kind': v.violation, 'score': v.score.toStringAsFixed(3), if (shots.isNotEmpty) 'shots': shots});
          _guard.snapshots.clear();
        } catch (_) {}
        _stop(tr('This live was stopped: nudity or sexual content was detected. The host has been reported and suspended.'));
      }
    } finally {
      _guardBusy = false;
    }
  }

  void _stop(String text) {
    if (_ended) return;
    _ended = true;
    for (final t in [_pollT, _flushT, _guardT, _retryT]) {
      t?.cancel();
    }
    _pc?.close();
    _pc = null;
    _closeRoom();
    if (mounted) setState(() => _endText = text);
  }

  Future<void> _sendComment() async {
    final t = _comment.text.trim();
    if (t.isEmpty || _ended) return;
    _comment.clear();
    try {
      final r = await Api.post('live/comment', {'id': widget.liveId, 'body': t});
      if (_room != null) {
        _addComments([_Comment(asMap(r['comment']))]); // shown at once; the room copy is skipped as a duplicate
      } else {
        _poll();
      }
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  /// Send the host a gift (coins bought on Google Play); everyone in the live sees it.
  Future<void> _gift() async {
    final h = _host;
    if (h == null || _ended) return;
    final r = await showGiftSheet(context, to: h.id, toName: h.name, where: 'live', ref: widget.liveId);
    if (r == null || !mounted) return;
    HapticFeedback.mediumImpact();
    if (r['comment'] != null) _addComments([_Comment(asMap(r['comment']))]);
  }

  Future<void> _heart() async {
    HapticFeedback.selectionClick();
    setState(() => _hearts++);
    try {
      await Api.post('live/heart', {'id': widget.liveId});
    } catch (_) {}
  }

  Future<void> _follow() async {
    final h = _host;
    if (h == null) return;
    setState(() => _following = !_following);
    try {
      await Api.post('follow', {'id': h.id, 'on': _following ? 1 : 0});
    } catch (_) {
      if (mounted) setState(() => _following = !_following);
    }
  }

  @override
  void dispose() {
    for (final t in [_pollT, _flushT, _guardT, _retryT]) {
      t?.cancel();
    }
    if (_joined) Api.post('live/leave', {'id': widget.liveId}).catchError((_) => <String, dynamic>{});
    _pc?.close();
    _closeRoom();
    _remoteR.dispose();
    _comment.dispose();
    Helper.setSpeakerphoneOn(false).catchError((_) {});
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final h = _host;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: Colors.black,
        body: Stack(fit: StackFit.expand, children: [
          if (_video)
            ImageFiltered(
              enabled: _blur,
              imageFilter: ui.ImageFilter.blur(sigmaX: 48, sigmaY: 48, tileMode: TileMode.decal),
              child: RTCVideoView(_remoteR, objectFit: RTCVideoViewObjectFit.RTCVideoViewObjectFitCover),
            )
          else
            Stack(fit: StackFit.expand, children: [
              if (h?.photo != null) ImageFiltered(imageFilter: ui.ImageFilter.blur(sigmaX: 26, sigmaY: 26), child: NetImg(url: h!.photo, name: h.name, seed: h.id, cacheWidth: 400)),
              if (!_ended) const Center(child: CircularProgressIndicator(color: Colors.white)),
            ]),
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Color(0x99000000), Colors.transparent, Colors.transparent, Color(0xB3000000)], stops: [0, .22, .55, 1]),
            ),
          ),
          if (_video && _blur && !_ended) Center(child: GlassChip(icon: Icons.visibility_off_rounded, text: _blurWhy)),
          SafeArea(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
              child: Column(children: [
                Row(children: [
                  if (h != null)
                    Expanded(
                      child: GestureDetector(
                        onTap: () => push(context, ProfileScreen(userId: h.id, preview: h)),
                        child: Container(
                          padding: const EdgeInsets.fromLTRB(4, 4, 10, 4),
                          decoration: BoxDecoration(color: Colors.black.withValues(alpha: .35), borderRadius: BorderRadius.circular(30)),
                          child: Row(children: [
                            ZAvatar(url: h.thumb, name: h.name, seed: h.id, size: 38),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                Text(h.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900)),
                                if (_title.isNotEmpty) Text(_title, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white70, fontSize: 12)),
                              ]),
                            ),
                            if (!_ended)
                              GestureDetector(
                                onTap: _follow,
                                child: Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                                  decoration: BoxDecoration(color: _following ? Colors.white24 : ZColors.brand, borderRadius: BorderRadius.circular(14)),
                                  child: Text(_following ? tr('Following') : tr('Follow'), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 12)),
                                ),
                              ),
                          ]),
                        ),
                      ),
                    )
                  else
                    const Spacer(),
                  const SizedBox(width: 8),
                  _roundBtn(Icons.close_rounded, () => Navigator.of(context).maybePop()),
                ]),
                const SizedBox(height: 8),
                if (!_ended)
                  Row(children: [
                    _liveBadge(tr('LIVE')),
                    const SizedBox(width: 8),
                    _pill(Icons.visibility_rounded, '$_viewers'),
                    const SizedBox(width: 8),
                    _pill(Icons.favorite_rounded, '$_hearts'),
                  ]),
                const Spacer(),
                if (_ended)
                  Container(
                    width: double.infinity,
                    margin: const EdgeInsets.only(bottom: 40),
                    padding: const EdgeInsets.all(20),
                    decoration: BoxDecoration(color: Colors.black.withValues(alpha: .55), borderRadius: BorderRadius.circular(24)),
                    child: Column(children: [
                      const Icon(Icons.videocam_off_rounded, color: Colors.white, size: 40),
                      const SizedBox(height: 10),
                      Text(_endText, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 17, fontWeight: FontWeight.w800)),
                      const SizedBox(height: 14),
                      if (h != null)
                        FilledButton(onPressed: () => push(context, ProfileScreen(userId: h.id, preview: h)), child: Text(trf('See {0}’s profile', [h.name]))),
                    ]),
                  )
                else ...[
                  SizedBox(height: 230, child: _CommentFeed(items: _comments)),
                  const SizedBox(height: 8),
                  _CommentBox(ctl: _comment, onSend: _sendComment, trailing: [
                    const SizedBox(width: 8),
                    _roundBtn(Icons.card_giftcard_rounded, _gift, color: const Color(0xFFF59E0B)),
                    const SizedBox(width: 8),
                    _roundBtn(Icons.favorite_rounded, _heart, color: const Color(0xFFEC4899)),
                  ]),
                ],
              ]),
            ),
          ),
          if (!_ended) Positioned(right: 8, bottom: 70, child: _Hearts(count: _hearts)),
          Positioned.fill(child: GiftBurst(key: _burst)),
        ]),
      ),
    );
  }
}
