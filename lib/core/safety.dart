import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/foundation.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';
import 'package:image/image.dart' as img;
import 'package:tflite_flutter/tflite_flutter.dart';

import 'monitor.dart';

/// Free safety checks that run on the phone — no paid API. Video frames are only sent when nudity ends a call or live (see SafetySnapshots).
///
///  * [Nudity]: the open-source Yahoo "open_nsfw" model (BSD licence) scores an image
///    0..1 for nudity / sexual content. Used on profile photos and on video-call frames.
///  * [Faces]: Google ML Kit's on-device face detector (free, offline). Profile photos
///    must show a real person's face.
class Nudity {
  static Interpreter? _it;
  static IsolateInterpreter? _iso;
  static Future<bool>? _loading;

  static Future<bool> load() => _loading ??= _load();

  static Future<bool> _load() async {
    try {
      _it = await Interpreter.fromAsset('assets/models/nsfw.tflite', options: InterpreterOptions()..threads = 2);
      _iso = await IsolateInterpreter.create(address: _it!.address);
      return true;
    } catch (e, st) {
      Monitor.report('safety', 'nsfw model: $e', st);
      _loading = null;
      return false;
    }
  }

  /// Nudity score 0..1 for an encoded image (JPEG/PNG/WEBP), or null when it can't be checked.
  static Future<double?> score(Uint8List bytes) async {
    final input = await compute(_prepare, bytes);
    return input == null ? null : scoreInput(input);
  }

  static Future<double?> scoreInput(Float32List input) => _serial(() async {
        if (!await load()) return null;
        final out = [List<double>.filled(2, 0)];
        try {
          await _iso!.run(input.buffer, out);
        } catch (e, st) {
          Monitor.report('safety', 'nsfw run: $e', st);
          return null;
        }
        return out[0][1];
      });

  static Future<double?> scoreFile(File f) async {
    try {
      return await score(await f.readAsBytes());
    } catch (_) {
      return null;
    }
  }
}

/// One check at a time per model: the background interpreter skips calls made while it is busy.
Future<void> _queue = Future.value();
Future<T> _serial<T>(Future<T> Function() job) {
  final r = _queue.then((_) => job());
  _queue = r.then((_) {}, onError: (_) {});
  return r;
}

/// open_nsfw input: 256×256, centre 224×224, BGR, minus the VGG mean.
Float32List? _prepare(Uint8List bytes) {
  final src = img.decodeImage(bytes);
  return src == null ? null : _nsfwInput(src);
}

Float32List _nsfwInput(img.Image src) {
  final r = img.copyResize(src, width: 256, height: 256, interpolation: img.Interpolation.linear);
  final out = Float32List(224 * 224 * 3);
  var k = 0;
  for (var y = 16; y < 240; y++) {
    for (var x = 16; x < 240; x++) {
      final p = r.getPixel(x, y);
      out[k++] = p.b - 103.939;
      out[k++] = p.g - 116.779;
      out[k++] = p.r - 123.68;
    }
  }
  return out;
}

/// NudeNet input: padded to a square (black right/bottom), 320×320, RGB, 0..1.
Float32List _partsInput(img.Image src) {
  final m = src.width > src.height ? src.width : src.height;
  final sq = img.Image(width: m, height: m);
  img.compositeImage(sq, src, dstX: 0, dstY: 0);
  final r = img.copyResize(sq, width: 320, height: 320, interpolation: img.Interpolation.linear);
  final out = Float32List(320 * 320 * 3);
  var k = 0;
  for (var y = 0; y < 320; y++) {
    for (var x = 0; x < 320; x++) {
      final p = r.getPixel(x, y);
      out[k++] = p.r / 255.0;
      out[k++] = p.g / 255.0;
      out[k++] = p.b / 255.0;
    }
  }
  return out;
}

/// 64-bit difference hash, the same as the server's dhash_image() (16 hex digits).
String _dhash(img.Image src) {
  final g = img.copyResize(src, width: 9, height: 8, interpolation: img.Interpolation.average);
  final sb = StringBuffer();
  var nib = 0, n = 0;
  for (var y = 0; y < 8; y++) {
    num? prev;
    for (var x = 0; x < 9; x++) {
      final p = g.getPixel(x, y);
      final v = p.r * 299 + p.g * 587 + p.b * 114;
      if (prev != null) {
        nib = (nib << 1) | (v > prev ? 1 : 0);
        if (++n == 4) {
          sb.write(nib.toRadixString(16));
          nib = 0;
          n = 0;
        }
      }
      prev = v;
    }
  }
  return sb.toString();
}

int hashDistance(String a, String b) {
  if (a.length != 16 || b.length != 16) return 64;
  var d = 0;
  for (var i = 0; i < 16; i++) {
    var x = int.parse(a[i], radix: 16) ^ int.parse(b[i], radix: 16);
    while (x > 0) {
      d += x & 1;
      x >>= 1;
    }
  }
  return d;
}

class _Prepared {
  final Float32List nsfw, parts;
  final String hash;
  const _Prepared(this.nsfw, this.parts, this.hash);
}

_Prepared? _prepareFrame(Uint8List bytes) {
  final src = img.decodeImage(bytes);
  if (src == null) return null;
  return _Prepared(_nsfwInput(src), _partsInput(src), _dhash(src));
}

/// NudeNet (MIT): finds exposed / covered body parts and faces.
class BodyParts {
  static const labels = [
    'FEMALE_GENITALIA_COVERED', 'FACE_FEMALE', 'BUTTOCKS_EXPOSED', 'FEMALE_BREAST_EXPOSED', 'FEMALE_GENITALIA_EXPOSED', 'MALE_BREAST_EXPOSED',
    'ANUS_EXPOSED', 'FEET_EXPOSED', 'BELLY_COVERED', 'FEET_COVERED', 'ARMPITS_COVERED', 'ARMPITS_EXPOSED', 'FACE_MALE', 'BELLY_EXPOSED',
    'MALE_GENITALIA_EXPOSED', 'ANUS_COVERED', 'FEMALE_BREAST_COVERED', 'BUTTOCKS_COVERED',
  ];
  static Interpreter? _it;
  static IsolateInterpreter? _iso;
  static Future<bool>? _loading;

  static Future<bool> load() => _loading ??= () async {
        try {
          _it = await Interpreter.fromAsset('assets/models/bodyparts.tflite', options: InterpreterOptions()..threads = 2);
          _iso = await IsolateInterpreter.create(address: _it!.address);
          return true;
        } catch (e, st) {
          Monitor.report('safety', 'bodyparts model: $e', st);
          _loading = null;
          return false;
        }
      }();

  /// Highest score of each label anywhere in the picture.
  static Future<Map<String, double>?> scoresInput(Float32List input) => _serial(() async {
        if (!await load()) return null;
        final out = Float32List(22 * 2100);
        try {
          await _iso!.run(input.buffer, out.buffer);
        } catch (e, st) {
          Monitor.report('safety', 'bodyparts run: $e', st);
          return null;
        }
        final r = <String, double>{};
        for (var c = 0; c < labels.length; c++) {
          var best = 0.0;
          final base = (4 + c) * 2100;
          for (var j = 0; j < 2100; j++) {
            final v = out[base + j];
            if (v > best) best = v;
          }
          r[labels[c]] = best;
        }
        return r;
      });
}

/// Everything the video-call guard needs about one frame.
class FrameResult {
  final double nsfw;
  final Map<String, double> parts;
  final String hash;
  final Uint8List? raw; // the frame itself, kept only while it is needed as a safety snapshot
  const FrameResult(this.nsfw, this.parts, this.hash, [this.raw]);
  double part(String k) => parts[k] ?? 0;
  double get face => part('FACE_FEMALE') > part('FACE_MALE') ? part('FACE_FEMALE') : part('FACE_MALE');

  static Future<FrameResult?> analyze(Uint8List bytes) async {
    final p = await compute(_prepareFrame, bytes);
    if (p == null) return null;
    final n = await Nudity.scoreInput(p.nsfw);
    final b = await BodyParts.scoresInput(p.parts);
    if (n == null && b == null) return null;
    return FrameResult(n ?? 0, b ?? const {}, p.hash, bytes);
  }
}

/// A small JPEG (at most 480 px) of a flagged frame, for the admin's review.
Uint8List? _snapshotJpeg(Uint8List bytes) {
  final src = img.decodeImage(bytes);
  if (src == null) return null;
  final big = src.width >= src.height ? src.width : src.height;
  final out = big > 480 ? (src.width >= src.height ? img.copyResize(src, width: 480) : img.copyResize(src, height: 480)) : src;
  return Uint8List.fromList(img.encodeJpg(out, quality: 72));
}

/// The last few frames the guard flagged as nudity. They stay in memory only and are sent
/// (as small JPEGs) just when the call or live is ended for nudity, so an admin can check the
/// suspension. Cleared when the screen closes.
class SafetySnapshots {
  static const max = 3;
  // Each flagged frame is turned into a small JPEG in the background right away, so the
  // pictures are ready by the time the call or live is ended (slow phones need a few seconds).
  final List<Future<Uint8List?>> _jobs = [];
  void add(Uint8List? raw) {
    if (raw == null || raw.isEmpty) return;
    final job = compute(_snapshotJpeg, raw).then<Uint8List?>((v) => v, onError: (_) => null);
    _jobs.add(job);
    if (_jobs.length > max) _jobs.removeAt(0);
  }

  void clear() => _jobs.clear();
  bool get isEmpty => _jobs.isEmpty;

  /// Base64 JPEGs, oldest first. Waits up to 10 seconds in all; never throws.
  Future<List<String>> encode() async {
    final out = <String>[];
    final end = DateTime.now().add(const Duration(seconds: 10));
    for (final job in List<Future<Uint8List?>>.from(_jobs)) {
      final left = end.difference(DateTime.now());
      if (left.isNegative) break;
      try {
        final j = await job.timeout(left);
        if (j != null && j.isNotEmpty) out.add(base64Encode(j));
      } catch (_) {}
    }
    return out;
  }
}

class Faces {
  static FaceDetector? _d;

  /// Number of clearly visible human faces in the photo, or -1 when it could not be checked.
  static Future<int> count(String path) async {
    try {
      _d ??= FaceDetector(options: FaceDetectorOptions(performanceMode: FaceDetectorMode.accurate, minFaceSize: 0.06));
      final faces = await _d!.processImage(InputImage.fromFilePath(path));
      return faces.length;
    } catch (e, st) {
      Monitor.report('safety', 'face check: $e', st);
      return -1;
    }
  }
}

/// Result of checking a profile photo before it is uploaded.
class PhotoCheck {
  final int faces; // -1 = not checked
  final double? nudity;
  const PhotoCheck(this.faces, this.nudity);

  bool get noFace => faces == 0;
  bool get nude => (nudity ?? 0) >= 0.85;

  /// Sent with the upload so the server can approve the photo at once.
  Map<String, String> get fields => {
        if (faces >= 0) 'face': '$faces',
        if (nudity != null) 'nsfw': nudity!.toStringAsFixed(3),
      };

  static Future<PhotoCheck> run(File f) async {
    final results = await Future.wait([Faces.count(f.path), Nudity.scoreFile(f)]);
    return PhotoCheck(results[0] as int, results[1] as double?);
  }
}
