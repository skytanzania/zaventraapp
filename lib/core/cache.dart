import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// Tiny on-device JSON cache so lists appear instantly while fresh data loads.
class JsonCache {
  static SharedPreferences? _p;
  static Future<SharedPreferences> _prefs() async => _p ??= await SharedPreferences.getInstance();

  static Future<Map<String, dynamic>?> read(String key) async {
    try {
      final s = (await _prefs()).getString('c_$key');
      if (s == null) return null;
      return Map<String, dynamic>.from(jsonDecode(s) as Map);
    } catch (_) {
      return null;
    }
  }

  static Future<void> write(String key, Map<String, dynamic> value) async {
    try {
      await (await _prefs()).setString('c_$key', jsonEncode(value));
    } catch (_) {}
  }

  static Future<void> clear() async {
    try {
      final p = await _prefs();
      for (final k in p.getKeys().where((k) => k.startsWith('c_')).toList()) {
        await p.remove(k);
      }
    } catch (_) {}
  }
}
