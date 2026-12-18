import 'dart:async';
import 'dart:convert';
import 'dart:ui' show PlatformDispatcher;

import 'package:flutter/services.dart' show rootBundle;

import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';

/// App languages. English is built in; every other language is a translation file shipped
/// inside the app (assets/i18n/<code>.json), so switching is instant, works offline and
/// costs nothing — no translation service is used.
class I18n {
  static const _kLang = 'zaventra_lang';
  static const _kChosen = 'zaventra_lang_chosen';

  static String lang = 'en';
  static bool chosen = false;
  static Map<String, String> dict = {};

  static const _rtlLangs = {'ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ug', 'yi', 'dv', 'ckb'};
  static bool get rtl => _rtlLangs.contains(lang.split('-').first);

  /// Called before the app starts: the saved language and its texts.
  static Future<void> load() async {
    try {
      final p = await SharedPreferences.getInstance();
      lang = p.getString(_kLang) ?? 'en';
      chosen = p.getBool(_kChosen) ?? false;
      if (!kLanguages.any((l) => l[0] == lang)) lang = 'en';
      dict = await _read(lang);
    } catch (_) {
      lang = 'en';
      dict = {};
    }
  }

  static Future<Map<String, String>> _read(String code) async {
    if (code == 'en') return {};
    final raw = await rootBundle.loadString('assets/i18n/$code.json');
    return Map<String, String>.from(jsonDecode(raw) as Map);
  }

  /// The phone's own language, offered first in the language list (if the app has it).
  static String get deviceLang {
    final l = PlatformDispatcher.instance.locale;
    final code = l.languageCode.toLowerCase();
    return code == 'in' ? 'id' : code;
  }

  /// Switches to [code] (instant: the texts are inside the app).
  static Future<void> setLang(String code) async {
    dict = await _read(code);
    lang = code;
    chosen = true;
    final p = await SharedPreferences.getInstance();
    await p.setString(_kLang, code);
    await p.setBool(_kChosen, true);
    unawaited(_sendToServer());
  }

  /// Remembered on the server (shown to admins in Insights).
  static Future<void> _sendToServer() async {
    if (Api.token == null) return;
    try {
      await Api.post('me/lang', {'lang': lang});
    } catch (_) {}
  }

  static Future<void> syncWithServer() => _sendToServer();

  static String nameOf(String code) {
    for (final l in kLanguages) {
      if (l[0] == code) return l[2];
    }
    return code;
  }
}

/// Set by the app: rebuilds every screen (after a language or appearance change).
void Function()? rebuildAppHook;
void rebuildWholeApp() => rebuildAppHook?.call();

/// Translates an English UI text into the chosen language.
String tr(String s) => I18n.dict[s] ?? s;

/// For an English word used with two meanings: [id] picks the translation ("@id" in the
/// language file), [english] is shown when there is none. trc('following_count', 'Following').
String trc(String id, String english) => I18n.dict['@$id'] ?? tr(english);

/// Same, for texts with values: trf('Hi {0}!', [name]).
String trf(String s, List<Object?> args) {
  var t = I18n.dict[s] ?? s;
  for (var i = 0; i < args.length; i++) {
    t = t.replaceAll('{$i}', '${args[i] ?? ''}');
  }
  return t;
}

/// [code, English name, native name] — the languages translated inside the app.
const kLanguages = <List<String>>[
  ['en', 'English', 'English'],
  ['sw', 'Swahili', 'Kiswahili'],
  ['fr', 'French', 'Français'],
  ['es', 'Spanish', 'Español'],
  ['pt', 'Portuguese', 'Português'],
  ['ar', 'Arabic', 'العربية'],
  ['hi', 'Hindi', 'हिन्दी'],
  ['bn', 'Bengali', 'বাংলা'],
  ['ur', 'Urdu', 'اردو'],
  ['zh', 'Chinese (Simplified)', '简体中文'],
  ['ja', 'Japanese', '日本語'],
  ['ko', 'Korean', '한국어'],
  ['id', 'Indonesian', 'Bahasa Indonesia'],
  ['vi', 'Vietnamese', 'Tiếng Việt'],
  ['ru', 'Russian', 'Русский'],
  ['de', 'German', 'Deutsch'],
  ['it', 'Italian', 'Italiano'],
  ['tr', 'Turkish', 'Türkçe'],
  ['am', 'Amharic', 'አማርኛ'],
];
