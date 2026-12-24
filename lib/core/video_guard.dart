import 'package:flutter_webrtc/flutter_webrtc.dart';

import 'api.dart';
import 'models.dart';
import 'safety.dart';

/// What the guard thinks of one video frame.
class GuardVerdict {
  final bool blur; // hide this video on screen (nudity seen, or no face)
  final bool noFace;
  final String? violation; // set when the person must be stopped (nudity in 2 of the last 3 checks)
  final double score;
  const GuardVerdict({this.blur = false, this.noFace = false, this.violation, this.score = 0});
}

/// The free on-device video guard used by live streams (same rules as video calls):
/// open_nsfw + NudeNet run on this phone, frames never leave it. Admins tune it in Admin → Safety.
class VideoGuard {
  static Map<String, dynamic>? _rules;
  static List<String> _known = const [];
  static DateTime? _at;
  static const _banParts = ['FEMALE_BREAST_EXPOSED', 'FEMALE_GENITALIA_EXPOSED', 'MALE_GENITALIA_EXPOSED', 'BUTTOCKS_EXPOSED', 'ANUS_EXPOSED'];
  static const _dressParts = ['BELLY_EXPOSED', 'MALE_BREAST_EXPOSED'];

  final List<String?> _hits = [];
  int _checks = 0;

  static Future<void> warmUp() async {
    Nudity.load();
    BodyParts.load();
    if (_at != null && DateTime.now().difference(_at!) < const Duration(minutes: 10)) return;
    try {
      final r = await Api.get('safety');
      _rules = asMap(r['safety']);
      _known = asStrList(r['hashes']);
      _at = DateTime.now();
    } catch (_) {}
  }

  static double get _partsMin => asDouble(_rules?['parts']) ?? 0.6;
  static double get _nsfwMin => asDouble(_rules?['nsfw']) ?? 0.9;
  static bool get _bellyBans => (asStr(_rules?['belly']) ?? 'suspend') != 'blur';
  static bool get _faceRequired => _rules == null || asBool(_rules!['face_required']);

  static ({String kind, double score, bool ban})? _judge(FrameResult f) {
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

  /// Check one frame of [track]. Null when the phone cannot grab frames.
  Future<GuardVerdict?> check(MediaStreamTrack? track) async {
    if (track == null || track.enabled == false) return null;
    FrameResult? f;
    try {
      final b = await track.captureFrame();
      f = await FrameResult.analyze(b.asUint8List());
    } catch (_) {
      return null;
    }
    if (f == null) return null;
    _checks++;
    final j = _judge(f);
    _hits.add(j != null && j.ban ? j.kind : null);
    if (_hits.length > 3) _hits.removeAt(0);
    final real = _hits.whereType<String>().toList();
    final noFace = _faceRequired && _checks > 2 && f.face < 0.3;
    return GuardVerdict(blur: j != null || noFace, noFace: noFace && j == null, violation: real.length >= 2 ? real.last : null, score: j?.score ?? 0);
  }
}
