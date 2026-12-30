import 'dart:async';
import 'dart:convert';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_webrtc/flutter_webrtc.dart';

import '../core/api.dart';
import '../core/calls.dart';
import '../core/i18n.dart';
import '../core/models.dart';
import '../core/monitor.dart';
import '../core/safety.dart';
import '../core/app_state.dart';
import 'package:provider/provider.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/gifts_ui.dart';

enum _Phase { incoming, ringing, connecting, active, ended }

/// One-to-one voice or video call (WebRTC). Handles incoming (accept / decline),
/// outgoing (ringing), the live call (timer, mute, camera, switch camera, speaker) and the end.
class CallScreen extends StatefulWidget {
  final int callId;
  final Member peer;
  final bool video;
  final bool outgoing;
  final List<Map<String, dynamic>> iceServers;
  const CallScreen({super.key, required this.callId, required this.peer, required this.video, required this.outgoing, required this.iceServers});
  @override
  State<CallScreen> createState() => _CallScreenState();
}

class _CallScreenState extends State<CallScreen> {
  final _burst = GlobalKey<GiftBurstState>();
  late _Phase _phase = widget.outgoing ? _Phase.ringing : _Phase.incoming;
  RTCPeerConnection? _pc;
  MediaStream? _local;
  final _localR = RTCVideoRenderer();
  final _remoteR = RTCVideoRenderer();
  bool _renderers = false;
  bool _remoteVideo = false;

  bool _mic = true;
  late bool _cam = widget.video;
  late bool _speaker = widget.video;
  bool _front = true;
  bool _peerCamOff = false;
  bool _peerMuted = false;
  bool _reconnecting = false;
  bool _ringing = false;

  int _after = 0;
  bool _polling = false;
  bool _remoteSet = false;
  bool _closing = false;
  final List<Map<String, dynamic>> _outbox = [];
  final List<RTCIceCandidate> _pendingIce = [];
  Timer? _pollT;
  Timer? _flushT;
  Timer? _clockT;
  Timer? _dropT;
  DateTime? _since;
  Duration _dur = Duration.zero;
  String _endText = '';
  Offset _pip = const Offset(16, 110);

  bool get _isVideoLive => widget.video && _phase == _Phase.active && _remoteVideo && !_peerCamOff;

  @override
  void initState() {
    super.initState();
    Calls.activeCallId = widget.callId;
    _initRenderers();
    if (widget.outgoing) {
      _ringback(true);
      _startOutgoing();
    } else {
      _ring(true);
      _schedulePoll(1500);
    }
  }

  Future<void> _initRenderers() async {
    await _localR.initialize();
    await _remoteR.initialize();
    if (mounted) setState(() => _renderers = true);
  }

  /// The phone's own ringtone while a call is coming in (silent / vibrate mode is respected).
  static const _ringtone = MethodChannel('zaventra/ringtone');

  bool _ringbackOn = false;

  /// "Tuu… tuu…" for the caller until the other person answers.
  void _ringback(bool on) {
    if (on == _ringbackOn) return;
    _ringbackOn = on;
    _ringtone.invokeMethod(on ? 'ringback_start' : 'ringback_stop').catchError((_) => null);
  }

  void _ring(bool on) {
    if (on == _ringing) return;
    _ringing = on;
    _ringtone.invokeMethod(on ? 'play' : 'stop').catchError((_) => null);
    if (on) HapticFeedback.heavyImpact();
  }

  // ---------------- media & connection ----------------
  Future<void> _startMedia() async {
    _local = await navigator.mediaDevices.getUserMedia({
      'audio': {'echoCancellation': true, 'noiseSuppression': true, 'autoGainControl': true},
      'video': widget.video
          ? {
              'facingMode': 'user',
              'width': {'ideal': 960},
              'height': {'ideal': 540},
              'frameRate': {'ideal': 24},
            }
          : false,
    });
    if (widget.video) _localR.srcObject = _local;
    try {
      await Helper.setSpeakerphoneOn(_speaker);
    } catch (_) {}
    if (mounted) setState(() {});
  }

  Future<void> _createPc() async {
    final pc = await createPeerConnection({'iceServers': widget.iceServers, 'sdpSemantics': 'unified-plan'});
    _pc = pc;
    for (final t in _local?.getTracks() ?? <MediaStreamTrack>[]) {
      await pc.addTrack(t, _local!);
    }
    pc.onIceCandidate = (c) {
      if (c.candidate == null || c.candidate!.isEmpty) return;
      _outbox.add({'kind': 'ice', 'payload': jsonEncode({'candidate': c.candidate, 'sdpMid': c.sdpMid, 'sdpMLineIndex': c.sdpMLineIndex})});
    };
    pc.onTrack = (e) {
      if (e.streams.isNotEmpty) _remoteR.srcObject = e.streams.first;
      if (e.track.kind == 'video' && mounted) setState(() => _remoteVideo = true);
    };
    pc.onConnectionState = (st) {
      if (st == RTCPeerConnectionState.RTCPeerConnectionStateConnected) {
        _dropT?.cancel();
        if (mounted) setState(() => _reconnecting = false);
        _onConnected();
      } else if (st == RTCPeerConnectionState.RTCPeerConnectionStateDisconnected) {
        if (mounted) setState(() => _reconnecting = true);
        _dropT?.cancel();
        _dropT = Timer(const Duration(seconds: 15), () => _finish(tr('Connection lost'), tellServer: true));
      } else if (st == RTCPeerConnectionState.RTCPeerConnectionStateFailed) {
        _finish(tr('Connection lost'), tellServer: true);
      }
    };
    _flushT = Timer.periodic(const Duration(milliseconds: 350), (_) => _flush());
  }

  Future<void> _startOutgoing() async {
    try {
      await _startMedia();
      await _createPc();
      final offer = await _pc!.createOffer({'offerToReceiveAudio': true, 'offerToReceiveVideo': widget.video});
      await _pc!.setLocalDescription(offer);
      await Api.post('call/signal', {
        'id': widget.callId,
        'signals': [
          {'kind': 'offer', 'payload': jsonEncode({'type': offer.type, 'sdp': offer.sdp})}
        ]
      });
      _schedulePoll(1000);
    } catch (e, st) {
      Monitor.report('call', 'outgoing setup: $e', st);
      _finish(tr('Could not start the call'), tellServer: true);
    }
  }

  Future<void> _accept() async {
    if (_phase != _Phase.incoming) return;
    _ring(false);
    if (!await Calls.permissionsFor(widget.video)) return;
    setState(() => _phase = _Phase.connecting);
    try {
      await Api.post('call/answer', {'id': widget.callId});
      Monitor.event('call_answered', {'type': widget.video ? 'video' : 'voice'});
      await _startMedia();
      await _createPc();
      _after = 0;
      _schedulePoll(100);
    } on ApiException catch (e) {
      _finish(e.code == 'call_over' ? tr('Call ended') : e.message);
    } catch (e, st) {
      Monitor.report('call', 'answer setup: $e', st);
      _finish(tr('Could not connect the call'), tellServer: true);
    }
  }

  Future<void> _decline() async {
    _ring(false);
    unawaited(Api.post('call/reject', {'id': widget.callId}).catchError((_) => <String, dynamic>{}));
    _finish(tr('Call declined'));
  }

  void _hangUp() => _finish(_phase == _Phase.active ? tr('Call ended') : tr('Call cancelled'), tellServer: true);

  void _onConnected() {
    if (_phase == _Phase.active || _closing) return;
    _ringback(false);
    Monitor.event('call_connected', {'type': widget.video ? 'video' : 'voice'});
    HapticFeedback.mediumImpact();
    setState(() {
      _phase = _Phase.active;
      _since = DateTime.now();
    });
    _clockT = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted && _since != null) setState(() => _dur = DateTime.now().difference(_since!));
    });
    _startSafety();
  }

  // ---------------- free on-device video-call guard ----------------
  // Every 1.5 s one frame of the other person's video and one of my own camera are checked on
  // this phone by two free open-source models: open_nsfw (sexual content) and NudeNet (exposed
  // breasts, genitals, buttocks, stomach…). Frames stay on the phone; only when the call is ended
  // for nudity, up to 3 of the flagged frames are sent with the report so an admin can check it.
  //  * Nudity in 2 of the last 3 checks ends the call; the server suspends or bans the person.
  //  * Their video is blurred on my screen at once on any hit.
  //  * Admins tune the rules in Admin → Safety (strictness, stomach rule).
  Timer? _safetyT;
  bool _safetyBusy = false, _peerBlur = false, _selfWarn = false;
  String _blurWhy = '';
  final List<String?> _hitsPeer = [], _hitsSelf = [];
  final _shotsPeer = SafetySnapshots(), _shotsSelf = SafetySnapshots();
  static Map<String, dynamic>? _rules;
  static List<String> _known = const [];
  static DateTime? _rulesAt;
  static const _banParts = ['FEMALE_BREAST_EXPOSED', 'FEMALE_GENITALIA_EXPOSED', 'MALE_GENITALIA_EXPOSED', 'BUTTOCKS_EXPOSED', 'ANUS_EXPOSED'];
  static const _dressParts = ['BELLY_EXPOSED', 'MALE_BREAST_EXPOSED'];

  double get _partsMin => asDouble(_rules?['parts']) ?? 0.6;
  double get _nsfwMin => asDouble(_rules?['nsfw']) ?? 0.9;
  bool get _bellyBans => (asStr(_rules?['belly']) ?? 'suspend') != 'blur';

  void _startSafety() {
    if (!widget.video || _safetyT != null) return;
    Nudity.load();
    BodyParts.load();
    if (_rulesAt == null || DateTime.now().difference(_rulesAt!) > const Duration(minutes: 10)) {
      Api.get('safety').then((r) {
        _rules = asMap(r['safety']);
        _known = asStrList(r['hashes']);
        _rulesAt = DateTime.now();
      }).catchError((_) {});
    }
    _safetyT = Timer.periodic(const Duration(milliseconds: 1500), (_) => _safetyTick());
  }

  /// What a frame shows: (kind, score) of the worst problem, or null when it is fine.
  ({String kind, double score, bool ban})? _judge(FrameResult f) {
    for (final h in _known) {
      if (hashDistance(f.hash, h) <= 8) return (kind: 'KNOWN_IMAGE', score: 1.0, ban: true);
    }
    var worst = (kind: '', score: 0.0, ban: false);
    for (final k in _banParts) {
      final v = f.part(k);
      if (v >= _partsMin && v > worst.score) worst = (kind: k, score: v, ban: true);
    }
    if (f.nsfw >= _nsfwMin && f.nsfw > worst.score) worst = (kind: 'nsfw', score: f.nsfw, ban: true);
    if (worst.kind.isNotEmpty) return worst;
    for (final k in _dressParts) {
      final v = f.part(k);
      if (v >= _partsMin && v > worst.score) worst = (kind: k, score: v, ban: _bellyBans);
    }
    return worst.kind.isEmpty ? null : worst;
  }

  /// 2 of the last 3 checks with a banned problem.
  String? _strike(List<String?> hits, String? kind) {
    hits.add(kind);
    if (hits.length > 3) hits.removeAt(0);
    final real = hits.whereType<String>().toList();
    return real.length >= 2 ? real.last : null;
  }

  Future<FrameResult?> _grab(MediaStreamTrack? t) async {
    if (t == null || t.enabled == false) return null;
    try {
      final b = await t.captureFrame();
      return await FrameResult.analyze(b.asUint8List());
    } catch (_) {
      return null; // this phone cannot grab frames: no check
    }
  }

  Future<void> _safetyTick() async {
    if (_safetyBusy || _closing || _phase != _Phase.active) return;
    _safetyBusy = true;
    try {
      // the other person's video (what I see)
      if (_remoteVideo && !_peerCamOff) {
        final tracks = _remoteR.srcObject?.getVideoTracks() ?? const <MediaStreamTrack>[];
        final f = await _grab(tracks.isEmpty ? null : tracks.first);
        if (f != null) {
          final j = _judge(f);
          final blur = j != null;
          final why = j != null ? tr('Video hidden for safety') : '';
          if (mounted && (blur != _peerBlur || why != _blurWhy)) setState(() {
            _peerBlur = blur;
            _blurWhy = why;
          });
          if (j != null && j.ban) _shotsPeer.add(f.raw);
          final v = _strike(_hitsPeer, j != null && j.ban ? j.kind : null);
          if (v != null && j != null) return await _violation('peer', j.score, v);
        }
      }
      // my own camera
      if (_cam && !_closing) {
        final tracks = _local?.getVideoTracks() ?? const <MediaStreamTrack>[];
        final f = await _grab(tracks.isEmpty ? null : tracks.first);
        if (f != null) {
          final j = _judge(f);
          final warn = j != null;
          if (mounted && warn != _selfWarn) setState(() => _selfWarn = warn);
          if (j != null && j.ban) _shotsSelf.add(f.raw);
          final v = _strike(_hitsSelf, j != null && j.ban ? j.kind : null);
          if (v != null && j != null) return await _violation('self', j.score, v);
        }
      }
    } finally {
      _safetyBusy = false;
    }
  }

  Future<void> _violation(String who, double score, String kind) async {
    _safetyT?.cancel();
    final app = context.read<AppState>();
    Monitor.event('call_nudity', {'who': who, 'kind': kind});
    Map<String, dynamic> r = const {};
    try {
      final shots = await (who == 'self' ? _shotsSelf : _shotsPeer).encode();
      r = await Api.post('call/violation', {'id': widget.callId, 'who': who, 'score': score.toStringAsFixed(3), 'kind': kind, if (shots.isNotEmpty) 'shots': shots});
      _shotsPeer.clear();
      _shotsSelf.clear();
    } catch (_) {}
    final action = asStr(r['action']);
    _finish(who == 'self'
        ? tr('Call ended: nudity was detected on your camera. Nudity and sexual content are not allowed.')
        : (action == 'suspended'
            ? tr('Call ended: nudity was detected. The account has been suspended.')
            : tr('Call ended: nudity or sexual content was detected. The account has been reported and banned.')));
    if (asStr(r['banned']) == 'me') {
      Future.delayed(const Duration(milliseconds: 1800), () => app.showBanned(action == 'suspended'
          ? tr('Your account has been suspended for showing nudity in a video call. It stays suspended until an administrator reviews it.')
          : tr('Your account has been banned for showing nudity in a video call.')));
    }
  }

  // ---------------- signalling through the server ----------------
  Future<void> _flush() async {
    if (_outbox.isEmpty || _closing) return;
    final batch = List<Map<String, dynamic>>.from(_outbox);
    _outbox.clear();
    try {
      await Api.post('call/signal', {'id': widget.callId, 'signals': batch});
    } catch (_) {
      if (!_closing) _outbox.insertAll(0, batch);
    }
  }

  void _schedulePoll(int ms) {
    _pollT?.cancel();
    if (_closing) return;
    _pollT = Timer(Duration(milliseconds: ms), _poll);
  }

  Future<void> _poll() async {
    if (_polling || _closing) return;
    _polling = true;
    try {
      if (_phase == _Phase.incoming) {
        // Not answered yet: only watch whether the caller hung up.
        final r = await Api.get('call', {'id': widget.callId});
        final st = asStr(asMap(r['call'])['status']);
        if (st != 'ringing') _finish(st == 'accepted' ? tr('Answered on another device') : trf('Missed call from {0}', [widget.peer.name]));
      } else {
        final r = await Api.get('call/poll', {'id': widget.callId, 'after': _after});
        // declined / no answer first: the "bye" that comes with them would only say "cancelled"
        final st0 = asStr(asMap(r['call'])['status']);
        if (st0 == 'rejected') _finish(trf('{0} declined the call', [widget.peer.name]));
        if (st0 == 'missed') _finish(tr('No answer'));
        for (final s in asMapList(r['signals'])) {
          if (_closing) break;
          _after = asInt(s['id']) ?? _after;
          await _onSignal(asStr(s['kind']) ?? '', asStr(s['payload']) ?? '{}');
          if (_closing) break;
        }
        final st = asStr(asMap(r['call'])['status']);
        if (!_closing) {
          if (st == 'accepted' && _phase == _Phase.ringing) {
            _ringback(false);
            setState(() => _phase = _Phase.connecting);
          }
          if (st == 'rejected') _finish(trf('{0} declined the call', [widget.peer.name]));
          if (st == 'missed') _finish(tr('No answer'));
          if (st == 'cancelled') _finish(tr('Call cancelled'));
          if (st == 'ended') _finish(tr('Call ended'));
        }
      }
    } on ApiException catch (e) {
      if (e.code == 'call_missing') _finish(tr('Call ended'));
    } catch (_) {}
    _polling = false;
    if (!_closing) {
      _schedulePoll(switch (_phase) { _Phase.incoming => 1500, _Phase.ringing => 1200, _Phase.connecting => 600, _ => 2500 });
    }
  }

  Future<void> _onSignal(String kind, String payload) async {
    Map<String, dynamic> p;
    try {
      p = asMap(jsonDecode(payload));
    } catch (_) {
      p = {};
    }
    final pc = _pc;
    switch (kind) {
      case 'offer':
        if (pc == null || widget.outgoing) return;
        await pc.setRemoteDescription(RTCSessionDescription(asStr(p['sdp']), asStr(p['type']) ?? 'offer'));
        _remoteSet = true;
        await _drainIce();
        final answer = await pc.createAnswer({});
        await pc.setLocalDescription(answer);
        await Api.post('call/signal', {
          'id': widget.callId,
          'signals': [
            {'kind': 'answer', 'payload': jsonEncode({'type': answer.type, 'sdp': answer.sdp})}
          ]
        });
      case 'answer':
        if (pc == null || !widget.outgoing || _remoteSet) return;
        await pc.setRemoteDescription(RTCSessionDescription(asStr(p['sdp']), asStr(p['type']) ?? 'answer'));
        _remoteSet = true;
        await _drainIce();
      case 'ice':
        final c = RTCIceCandidate(asStr(p['candidate']), asStr(p['sdpMid']), asInt(p['sdpMLineIndex']));
        if (_remoteSet && pc != null) {
          try {
            await pc.addCandidate(c);
          } catch (_) {}
        } else {
          _pendingIce.add(c);
        }
      case 'cam':
        if (mounted) setState(() => _peerCamOff = p['on'] == false);
      case 'mute':
        if (mounted) setState(() => _peerMuted = p['on'] == true);
      case 'gift':
        // the other person sent me a gift
        if (mounted) {
          _burst.currentState?.show(asStr(p['emoji']) ?? '🎁', trf('{0} sent you {1}', [asStr(p['from_name']) ?? widget.peer.name, tr(asStr(p['name']) ?? '')]));
          final pts = asInt(p['points']) ?? 0;
          if (pts > 0) showSnack(context, trf('+{0} gift points 🎁', [pts]));
        }
      case 'bye':
        _finish(p['reason'] == 'nudity'
            ? tr('Call ended for safety: nudity or sexual content was detected.')
            : (_phase == _Phase.active ? tr('Call ended') : tr('Call cancelled')));
    }
  }

  Future<void> _drainIce() async {
    final pc = _pc;
    if (pc == null) return;
    for (final c in List<RTCIceCandidate>.from(_pendingIce)) {
      try {
        await pc.addCandidate(c);
      } catch (_) {}
    }
    _pendingIce.clear();
  }

  // ---------------- controls ----------------
  void _toggleMic() {
    setState(() => _mic = !_mic);
    for (final t in _local?.getAudioTracks() ?? <MediaStreamTrack>[]) {
      t.enabled = _mic;
    }
    _outbox.add({'kind': 'mute', 'payload': jsonEncode({'on': !_mic})});
  }

  void _toggleCam() {
    setState(() => _cam = !_cam);
    for (final t in _local?.getVideoTracks() ?? <MediaStreamTrack>[]) {
      t.enabled = _cam;
    }
    _outbox.add({'kind': 'cam', 'payload': jsonEncode({'on': _cam})});
  }

  Future<void> _switchCam() async {
    final tracks = _local?.getVideoTracks() ?? <MediaStreamTrack>[];
    if (tracks.isEmpty) return;
    try {
      await Helper.switchCamera(tracks.first);
      setState(() => _front = !_front);
    } catch (_) {}
  }

  Future<void> _toggleSpeaker() async {
    setState(() => _speaker = !_speaker);
    try {
      await Helper.setSpeakerphoneOn(_speaker);
    } catch (_) {}
  }

  // ---------------- the end ----------------
  void _finish(String text, {bool tellServer = false}) {
    if (_closing) return;
    _closing = true;
    _ring(false);
    _ringback(false);
    if (tellServer) unawaited(Api.post('call/end', {'id': widget.callId}).catchError((_) => <String, dynamic>{}));
    Monitor.event('call_finished', {'secs': _dur.inSeconds, 'type': widget.video ? 'video' : 'voice'});
    _release();
    if (mounted) {
      setState(() {
        _phase = _Phase.ended;
        _endText = text;
      });
    }
    Future.delayed(const Duration(milliseconds: 1600), () {
      if (mounted && Navigator.of(context).canPop()) Navigator.of(context).pop();
    });
  }

  void _release() {
    _pollT?.cancel();
    _flushT?.cancel();
    _clockT?.cancel();
    _safetyT?.cancel();
    _dropT?.cancel();
    for (final t in _local?.getTracks() ?? <MediaStreamTrack>[]) {
      try {
        t.stop();
      } catch (_) {}
    }
    try {
      _local?.dispose();
    } catch (_) {}
    _local = null;
    try {
      _pc?.close();
    } catch (_) {}
    _pc = null;
    try {
      Helper.setSpeakerphoneOn(false);
    } catch (_) {}
    if (Calls.activeCallId == widget.callId) Calls.activeCallId = null;
  }

  @override
  void dispose() {
    if (!_closing) {
      _closing = true;
      _ring(false);
      _ringback(false);
      final route = _phase == _Phase.incoming ? 'call/reject' : 'call/end';
      unawaited(Api.post(route, {'id': widget.callId}).catchError((_) => <String, dynamic>{}));
      _release();
    }
    _localR.srcObject = null;
    _remoteR.srcObject = null;
    _localR.dispose();
    _remoteR.dispose();
    super.dispose();
  }

  // ---------------- UI ----------------
  String get _clock {
    final s = _dur.inSeconds;
    String two(int n) => n.toString().padLeft(2, '0');
    return s >= 3600 ? '${s ~/ 3600}:${two(s % 3600 ~/ 60)}:${two(s % 60)}' : '${two(s ~/ 60)}:${two(s % 60)}';
  }

  String get _status {
    if (_reconnecting) return tr('Reconnecting…');
    switch (_phase) {
      case _Phase.incoming:
        return widget.video ? tr('Incoming video call') : tr('Incoming voice call');
      case _Phase.ringing:
        return tr('Ringing…');
      case _Phase.connecting:
        return tr('Connecting…');
      case _Phase.active:
        return _clock;
      case _Phase.ended:
        return _endText;
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = widget.peer;
    final showLocalFull = widget.video && _cam && _renderers && (_phase == _Phase.ringing || _phase == _Phase.connecting);
    return PopScope(
      canPop: _phase == _Phase.ended,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        if (_phase == _Phase.incoming) {
          _decline();
        } else {
          _hangUp();
        }
      },
      child: AnnotatedRegion<SystemUiOverlayStyle>(
        value: SystemUiOverlayStyle.light.copyWith(statusBarColor: Colors.transparent),
        child: Scaffold(
          backgroundColor: const Color(0xFF14061F),
          body: Stack(fit: StackFit.expand, children: [
            // Background: the other person's video, my camera while ringing, or their blurred photo.
            if (_isVideoLive && _renderers)
              ImageFiltered(
                enabled: _peerBlur,
                imageFilter: ui.ImageFilter.blur(sigmaX: 48, sigmaY: 48, tileMode: TileMode.decal),
                child: RTCVideoView(_remoteR, objectFit: RTCVideoViewObjectFit.RTCVideoViewObjectFitCover),
              )
            else if (showLocalFull)
              RTCVideoView(_localR, mirror: _front, objectFit: RTCVideoViewObjectFit.RTCVideoViewObjectFitCover)
            else
              _blurredPhoto(p),
            DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: _isVideoLive
                      ? [Colors.black.withValues(alpha: .45), Colors.transparent, Colors.transparent, Colors.black.withValues(alpha: .55)]
                      : [const Color(0xAA240A45), const Color(0x66541A86), const Color(0xCC240A45)],
                ),
              ),
            ),
            SafeArea(
              child: Column(children: [
                _topBar(p),
                Expanded(child: _isVideoLive ? const SizedBox() : _center(p)),
                _controls(),
                const SizedBox(height: 18),
              ]),
            ),
            if (_isVideoLive && _peerBlur)
              Center(child: GlassChip(icon: Icons.visibility_off_rounded, text: _blurWhy.isEmpty ? tr('Video hidden for safety') : _blurWhy)),
            if (widget.video && _phase == _Phase.active && _selfWarn)
              Positioned(
                left: 16,
                right: 16,
                bottom: 150,
                child: Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(color: const Color(0xE6B91C1C), borderRadius: BorderRadius.circular(16)),
                  child: Row(children: [
                    const Icon(Icons.warning_amber_rounded, color: Colors.white),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(tr('Stay dressed. Nudity ends the call and suspends your account.'),
                          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)),
                    ),
                  ]),
                ),
              ),
            // My own camera as a small draggable window during a video call.
            if (widget.video && _phase == _Phase.active && _renderers)
              Positioned(
                right: _pip.dx,
                top: _pip.dy,
                child: GestureDetector(
                  onPanUpdate: (d) => setState(() => _pip = Offset((_pip.dx - d.delta.dx).clamp(8, MediaQuery.of(context).size.width - 120), (_pip.dy + d.delta.dy).clamp(40, MediaQuery.of(context).size.height - 260))),
                  onTap: _switchCam,
                  child: Container(
                    width: 108,
                    height: 160,
                    decoration: BoxDecoration(borderRadius: BorderRadius.circular(18), border: Border.all(color: Colors.white54, width: 1.4), boxShadow: const [BoxShadow(color: Colors.black45, blurRadius: 14)]),
                    clipBehavior: Clip.antiAlias,
                    child: _cam
                        ? RTCVideoView(_localR, mirror: _front, objectFit: RTCVideoViewObjectFit.RTCVideoViewObjectFitCover)
                        : const ColoredBox(color: Color(0xFF2A1240), child: Center(child: Icon(Icons.videocam_off_rounded, color: Colors.white70))),
                  ),
                ),
              ),
            Positioned.fill(child: GiftBurst(key: _burst)),
          ]),
        ),
      ),
    );
  }

  /// Send a gift (paid with coins bought on Google Play).
  Future<void> _gift() async {
    final r = await showGiftSheet(context, to: widget.peer.id, toName: widget.peer.name, where: 'call', ref: widget.callId);
    if (r == null || !mounted) return;
    final g = asMap(r['gift']);
    _burst.currentState?.show(asStr(g['emoji']) ?? '🎁', trf('You sent {0}', [tr(asStr(g['name']) ?? '')]));
  }

  Widget _blurredPhoto(Member p) {
    if (p.photo == null || p.photo!.isEmpty) return const DecoratedBox(decoration: BoxDecoration(gradient: zGlowGradient));
    return ImageFiltered(
      imageFilter: ui.ImageFilter.blur(sigmaX: 28, sigmaY: 28, tileMode: TileMode.mirror),
      child: Transform.scale(scale: 1.15, child: NetImg(url: p.photo, name: p.name, seed: p.id, cacheWidth: 400)),
    );
  }

  Widget _topBar(Member p) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(8, 4, 16, 0),
      child: Row(children: [
        IconButton(
          icon: const Icon(Icons.keyboard_arrow_down_rounded, color: Colors.white, size: 32),
          onPressed: () => Navigator.maybePop(context),
        ),
        Expanded(
          child: _isVideoLive
              ? Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(p.name, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 17)),
                  Text(_status, style: const TextStyle(color: Colors.white70, fontSize: 13, fontWeight: FontWeight.w600)),
                ])
              : Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                  const Icon(Icons.lock_rounded, color: Colors.white70, size: 14),
                  const SizedBox(width: 5),
                  Text(tr('End-to-end encrypted'), style: const TextStyle(color: Colors.white70, fontSize: 12.5, fontWeight: FontWeight.w600)),
                ]),
        ),
        const SizedBox(width: 40),
      ]),
    );
  }

  Widget _center(Member p) {
    final pulsing = _phase == _Phase.incoming || _phase == _Phase.ringing;
    return Column(mainAxisAlignment: MainAxisAlignment.center, children: [
      _Pulse(
        active: pulsing,
        child: Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: Colors.white.withValues(alpha: .5), width: 2)),
          child: ZAvatar(url: p.photo, name: p.name, seed: p.id, size: 132),
        ),
      ),
      const SizedBox(height: 22),
      Row(mainAxisSize: MainAxisSize.min, children: [
        Flexible(child: Text(p.name, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w900, letterSpacing: -.3))),
        if (p.verified) const Padding(padding: EdgeInsets.only(left: 6), child: Icon(Icons.verified, color: Color(0xFF7DD3FC), size: 24)),
      ]),
      const SizedBox(height: 8),
      Text(_status, style: TextStyle(color: Colors.white.withValues(alpha: .85), fontSize: _phase == _Phase.active ? 20 : 16, fontWeight: FontWeight.w700, letterSpacing: _phase == _Phase.active ? 1.2 : 0)),
      if (widget.video && _phase != _Phase.active && _phase != _Phase.ended)
        Padding(
          padding: const EdgeInsets.only(top: 14),
          child: GlassChip(icon: Icons.shield_rounded, text: tr('Protected call: stay dressed. Nudity ends the call and suspends the account')),
        ),
      if (_phase == _Phase.active && (_peerMuted || (widget.video && _peerCamOff)))
        Padding(
          padding: const EdgeInsets.only(top: 12),
          child: GlassChip(icon: _peerMuted ? Icons.mic_off_rounded : Icons.videocam_off_rounded, text: _peerMuted ? trf('{0} is muted', [p.name]) : trf('{0} turned off the camera', [p.name])),
        ),
    ]);
  }

  Widget _controls() {
    if (_phase == _Phase.ended) {
      return Padding(
        padding: const EdgeInsets.only(bottom: 30),
        child: GlassChip(icon: Icons.call_end_rounded, text: _endText),
      );
    }
    if (_phase == _Phase.incoming) {
      return Padding(
        padding: const EdgeInsets.symmetric(horizontal: 44, vertical: 20),
        child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
          _BigRound(color: ZColors.red, icon: Icons.call_end_rounded, label: tr('Decline'), onTap: _decline),
          _BigRound(color: ZColors.ok, icon: widget.video ? Icons.videocam_rounded : Icons.call_rounded, label: tr('Accept'), onTap: _accept, bounce: true),
        ]),
      );
    }
    final buttons = <Widget>[
      if (widget.video) _GlassRound(icon: Icons.cameraswitch_rounded, label: tr('Flip'), onTap: _cam ? _switchCam : null),
      if (widget.video) _GlassRound(icon: _cam ? Icons.videocam_rounded : Icons.videocam_off_rounded, label: tr('Camera'), on: !_cam, onTap: _toggleCam),
      if (!widget.video) _GlassRound(icon: _speaker ? Icons.volume_up_rounded : Icons.volume_down_rounded, label: tr('Speaker'), on: _speaker, onTap: _toggleSpeaker),
      _BigRound(color: ZColors.red, icon: Icons.call_end_rounded, label: tr('End'), onTap: _hangUp, size: 58),
      _GlassRound(icon: _mic ? Icons.mic_rounded : Icons.mic_off_rounded, label: _mic ? tr('Mute') : tr('Unmute'), on: !_mic, onTap: _toggleMic),
      if (_phase == _Phase.active) _GlassRound(icon: Icons.card_giftcard_rounded, label: tr('Gift'), onTap: _gift),
      if (widget.video) _GlassRound(icon: _speaker ? Icons.volume_up_rounded : Icons.hearing_rounded, label: tr('Speaker'), on: _speaker, onTap: _toggleSpeaker),
    ];
    // Compact bar that always fits: centred when there is room, scrolls sideways on narrow phones.
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 10),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(32),
        child: BackdropFilter(
          filter: ui.ImageFilter.blur(sigmaX: 18, sigmaY: 18),
          child: Container(
            padding: const EdgeInsets.symmetric(vertical: 10),
            decoration: BoxDecoration(color: Colors.white.withValues(alpha: .12), borderRadius: BorderRadius.circular(32), border: Border.all(color: Colors.white24)),
            child: LayoutBuilder(
              builder: (context, box) => SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                physics: const BouncingScrollPhysics(),
                padding: const EdgeInsets.symmetric(horizontal: 8),
                child: ConstrainedBox(
                  constraints: BoxConstraints(minWidth: box.maxWidth - 16),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [for (final b in buttons) Padding(padding: const EdgeInsets.symmetric(horizontal: 3), child: b)],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// A frosted round control button (speaker, mute, camera…). [on] highlights it.
class _GlassRound extends StatelessWidget {
  final IconData icon;
  final String label;
  final bool on;
  final VoidCallback? onTap;
  const _GlassRound({required this.icon, required this.label, this.on = false, this.onTap});
  @override
  Widget build(BuildContext context) {
    return Opacity(
      opacity: onTap == null ? .45 : 1,
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        Material(
          color: on ? Colors.white : Colors.white.withValues(alpha: .18),
          shape: const CircleBorder(),
          child: InkWell(
            customBorder: const CircleBorder(),
            onTap: onTap,
            child: SizedBox(width: 46, height: 46, child: Icon(icon, color: on ? const Color(0xFF4E1580) : Colors.white, size: 22)),
          ),
        ),
        const SizedBox(height: 5),
        SizedBox(width: 56, child: Text(label, textAlign: TextAlign.center, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 10.5, fontWeight: FontWeight.w600))),
      ]),
    );
  }
}

class _BigRound extends StatefulWidget {
  final Color color;
  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final double size;
  final bool bounce;
  const _BigRound({required this.color, required this.icon, required this.label, required this.onTap, this.size = 74, this.bounce = false});
  @override
  State<_BigRound> createState() => _BigRoundState();
}

class _BigRoundState extends State<_BigRound> with SingleTickerProviderStateMixin {
  late final AnimationController _a = AnimationController(vsync: this, duration: const Duration(milliseconds: 900));

  @override
  void initState() {
    super.initState();
    if (widget.bounce) _a.repeat(reverse: true);
  }

  @override
  void dispose() {
    _a.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Column(mainAxisSize: MainAxisSize.min, children: [
      AnimatedBuilder(
        animation: _a,
        builder: (_, child) => Transform.translate(offset: Offset(0, widget.bounce ? -6 * Curves.easeInOut.transform(_a.value) : 0), child: child),
        child: Material(
          color: widget.color,
          shape: const CircleBorder(),
          elevation: 8,
          shadowColor: widget.color.withValues(alpha: .6),
          child: InkWell(
            customBorder: const CircleBorder(),
            onTap: widget.onTap,
            child: SizedBox(width: widget.size, height: widget.size, child: Icon(widget.icon, color: Colors.white, size: widget.size * .42)),
          ),
        ),
      ),
      SizedBox(height: widget.size < 66 ? 5 : 8),
      Text(widget.label, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: widget.size < 66 ? 10.5 : 13)),
    ]);
  }
}

/// Soft expanding rings behind the avatar while a call is ringing.
class _Pulse extends StatefulWidget {
  final Widget child;
  final bool active;
  const _Pulse({required this.child, required this.active});
  @override
  State<_Pulse> createState() => _PulseState();
}

class _PulseState extends State<_Pulse> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1800))..repeat();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.active) return widget.child;
    return AnimatedBuilder(
      animation: _c,
      builder: (_, child) => Stack(alignment: Alignment.center, children: [
        for (final k in [0.0, .5])
          Builder(builder: (_) {
            final t = (_c.value + k) % 1.0;
            return Container(
              width: 146 + 90 * t,
              height: 146 + 90 * t,
              decoration: BoxDecoration(shape: BoxShape.circle, color: Colors.white.withValues(alpha: .16 * (1 - t))),
            );
          }),
        child!,
      ]),
      child: widget.child,
    );
  }
}
