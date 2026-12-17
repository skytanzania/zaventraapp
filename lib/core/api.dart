import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'config.dart';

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

  /// One shared client keeps the HTTPS connection open between requests (much faster than a new connection each time).
  static final http.Client _client = http.Client();

  static Map<String, String> _headers({bool json = true}) {
    final h = <String, String>{'Accept': 'application/json'};
    if (json) h['Content-Type'] = 'application/json';
    final t = token;
    if (t != null) {
      h['Authorization'] = 'Bearer $t';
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

  static Future<Map<String, dynamic>> get(String route, [Map<String, dynamic>? query]) {
    return _handle(() => _client.get(_uri(route, query), headers: _headers(json: false)));
  }

  static Future<Map<String, dynamic>> post(String route, [Map<String, dynamic>? body]) {
    return _handle(() => _client.post(_uri(route), headers: _headers(), body: jsonEncode(body ?? <String, dynamic>{})));
  }

  static Future<Map<String, dynamic>> upload(String route, String field, File file) {
    return _handle(() async {
      final req = http.MultipartRequest('POST', _uri(route));
      req.headers.addAll(_headers(json: false));
      req.files.add(await http.MultipartFile.fromPath(field, file.path));
      final streamed = await _client.send(req);
      return http.Response.fromStream(streamed);
    }, timeout: 90);
  }

  static Future<Map<String, dynamic>> _handle(Future<http.Response> Function() fn, {int timeout = 40}) async {
    http.Response res;
    try {
      res = await fn().timeout(Duration(seconds: timeout));
    } on SocketException {
      throw ApiException('No internet connection. Please check your network and try again.');
    } on TimeoutException {
      throw ApiException('The server is taking too long. Please try again.');
    } on HandshakeException {
      throw ApiException('Secure connection failed. Please try again.');
    } catch (_) {
      throw ApiException('Could not reach ZAVENTRA. Please try again.');
    }
    Map<String, dynamic> data;
    try {
      final decoded = jsonDecode(res.body);
      data = Map<String, dynamic>.from(decoded as Map);
    } catch (_) {
      throw ApiException('Unexpected server response (${res.statusCode}).', status: res.statusCode);
    }
    if (data['ok'] == true) return data;
    final code = data['code']?.toString();
    if (res.statusCode == 401 || code == 'auth') {
      final cb = onUnauthorized;
      if (cb != null) cb();
    }
    throw ApiException(data['error']?.toString() ?? 'Something went wrong.', status: res.statusCode, code: code);
  }
}
