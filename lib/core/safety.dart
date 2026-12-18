import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/foundation.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';
import 'package:image/image.dart' as img;
import 'package:tflite_flutter/tflite_flutter.dart';

import 'monitor.dart';

/// Free safety checks that run entirely on the phone — no internet, no paid API, nothing uploaded.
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
    if (!await load()) return null;
    final input = await compute(_prepare, bytes);
    if (input == null) return null;
    final out = [List<double>.filled(2, 0)];
    try {
      await _iso!.run(input.buffer, out);
    } catch (e, st) {
      Monitor.report('safety', 'nsfw run: $e', st);
      return null;
    }
    return out[0][1];
  }

  static Future<double?> scoreFile(File f) async {
    try {
      return await score(await f.readAsBytes());
    } catch (_) {
      return null;
    }
  }
}

/// open_nsfw input: 256×256, centre 224×224, BGR, minus the VGG mean.
Float32List? _prepare(Uint8List bytes) {
  final src = img.decodeImage(bytes);
  if (src == null) return null;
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
