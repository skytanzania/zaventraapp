import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'config.dart';
import 'i18n.dart';
import 'monitor.dart';

class ApiException implements Exception {
  final String message;
  final int status;
  final String? code;
  ApiException(this.message, {this.status = 0, this.code});
  @override
  String toString() => message;
}

/// Thin JSON client for the ZAVENTRA PHP API.
class Api {
  static String? token;
  static void Function()? onUnauthorized;
  /// The account was suspended (e.g. automatic ban for nudity in a video call).
  static void Function(String message)? onBanned;

  /// One shared client keeps the HTTPS connection open between requests (much faster than a new connection each time).
  static final http.Client _client = http.Client();

  static Map<String, String> _headers({bool json = true}) {
    final h = <String, String>{'Accept': 'application/json', 'X-App-Version': Monitor.appVersion};
    if (json) h['Content-Type'] = 'application/json';
    final t = token;
    if (t != null) {
      h['Authorization'] = 'Bearer $t'; // i18n-skip
      h['X-Auth-Token'] = t;
    }
    return h;
  }

  static Uri _uri(String route, [Map<String, dynamic>? query]) {
    final q = <String, String>{'r': route};
    query?.forEach((k, v) {
      if (v != null) q[k] = v.toString();
    });
    return Uri.parse(AppConfig.apiUrl).replace(queryParameters: q);
  }

  /// Identical GET requests already on their way share one network call.
  static final Map<String, Future<Map<String, dynamic>>> _inflight = {};

  /// Last reply + ETag per URL: when nothing changed the server answers "304 Not Modified"
  /// with no body, and the saved reply is reused (saves data and time).
  static final Map<String, (String, String)> _etags = {};

  static Future<Map<String, dynamic>> get(String route, [Map<String, dynamic>? query]) {
    final uri = _uri(route, query);
    final key = '${token ?? ''}|$uri';
    final running = _inflight[key];
    if (running != null) return running;
    final f = _handle(() async {
      final h = _headers(json: false);
      final saved = _etags[key];
      if (saved != null) h['If-None-Match'] = saved.$1;
      final res = await _client.get(uri, headers: h);
      if (res.statusCode == 304 && saved != null) return http.Response(saved.$2, 200, headers: {'content-type': 'application/json; charset=utf-8'}); // i18n-skip
      final tag = res.headers['etag'];
      if (res.statusCode == 200 && tag != null && res.body.length < 400000) {
        if (_etags.length > 60) _etags.remove(_etags.keys.first);
        _etags[key] = (tag, res.body);
      }
      return res;
    });
    // NOTE: the callback must not return the removed Future — whenComplete would then wait
    // for this same request to finish and it would never complete (the v1.6.0 "stuck on splash" bug).
    f.whenComplete(() {
      _inflight.remove(key);
    }).ignore();
    _inflight[key] = f;
    return f;
  }

  static Future<Map<String, dynamic>> post(String route, [Map<String, dynamic>? body]) {
    return _handle(() => _client.post(_uri(route), headers: _headers(), body: jsonEncode(body ?? <String, dynamic>{})));
  }

  static Future<Map<String, dynamic>> upload(String route, String field, File file, [Map<String, String> fields = const {}]) {
    return _handle(() async {
      final req = http.MultipartRequest('POST', _uri(route));
      req.headers.addAll(_headers(json: false));
      req.fields.addAll(fields);
      req.files.add(await http.MultipartFile.fromPath(field, file.path));
      final streamed = await _client.send(req);
      return http.Response.fromStream(streamed);
    }, timeout: 90);
  }

  static const _smoke = bool.fromEnvironment('SMOKE');

  static Future<Map<String, dynamic>> _handle(Future<http.Response> Function() fn, {int timeout = 40}) async {
    http.Response res;
    final sw = Stopwatch()..start();
    try {
      res = await fn().timeout(Duration(seconds: timeout));
      if (_smoke) print('ZAVENTRA net ${res.statusCode} in ${sw.elapsedMilliseconds}ms ${res.request?.url.query}'); // i18n-skip
    } on SocketException catch (e) {
      if (_smoke) print('ZAVENTRA net socket error after ${sw.elapsedMilliseconds}ms: $e'); // i18n-skip
      throw ApiException(tr('No internet connection. Please check your network and try again.'));
    } on TimeoutException {
      if (_smoke) print('ZAVENTRA net timeout after ${sw.elapsedMilliseconds}ms'); // i18n-skip
      throw ApiException(tr('The server is taking too long. Please try again.'));
    } on HandshakeException {
      throw ApiException(tr('Secure connection failed. Please try again.'));
    } catch (e) {
      if (_smoke) print('ZAVENTRA net error after ${sw.elapsedMilliseconds}ms: $e'); // i18n-skip
      throw ApiException(tr('Could not reach ZAVENTRA. Please try again.'));
    }
    Map<String, dynamic> data;
    try {
      final decoded = jsonDecode(res.body);
      data = Map<String, dynamic>.from(decoded as Map);
    } catch (_) {
      throw ApiException(trf('Unexpected server response ({0}).', [res.statusCode]), status: res.statusCode);
    }
    if (_smoke) print('ZAVENTRA net decoded ok=${data['ok']} keys=${data.length}'); // i18n-skip
    if (data['ok'] == true) return data;
    final code = data['code']?.toString();
    if (res.statusCode == 401 || code == 'auth') {
      final cb = onUnauthorized;
      if (cb != null) cb();
    }
    if (code == 'banned') {
      final cb = onBanned;
      if (cb != null) cb(data['error']?.toString() ?? '');
    }
    throw ApiException(data['error']?.toString() ?? tr('Something went wrong.'), status: res.statusCode, code: code);
  }
}
