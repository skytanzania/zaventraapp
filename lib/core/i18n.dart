import 'dart:async';
import 'dart:convert';
import 'dart:ui' show PlatformDispatcher;

import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';

/// App languages. English is built in; any other language is downloaded once from the
/// server (machine-translated with Google, cached on the server for everyone) and then
/// kept on the phone, so the app works in that language offline too.
class I18n {
  static const _kLang = 'zaventra_lang';
  static const _kChosen = 'zaventra_lang_chosen';
  static const _kDict = 'zaventra_lang_dict_';
  static const _kVer = 'zaventra_lang_ver_';

  /// Bumped with each app version so new texts get translated after an update.
  static const catalogVersion = '1.6.0';

  static String lang = 'en';
  static bool chosen = false;
  static Map<String, String> dict = {};

  static const _rtlLangs = {'ar', 'he', 'iw', 'fa', 'ur', 'ps', 'sd', 'ug', 'yi', 'dv', 'ckb'};
  static bool get rtl => _rtlLangs.contains(lang.split('-').first);

  /// Called before the app starts: the saved language and its texts.
  static Future<void> load() async {
    try {
      final p = await SharedPreferences.getInstance();
      lang = p.getString(_kLang) ?? 'en';
      chosen = p.getBool(_kChosen) ?? false;
      if (lang != 'en') {
        final raw = p.getString(_kDict + lang);
        if (raw != null) dict = Map<String, String>.from(jsonDecode(raw) as Map);
      }
    } catch (_) {
      dict = {};
    }
  }

  /// The phone's own language, offered first in the language list.
  static String get deviceLang {
    final l = PlatformDispatcher.instance.locale;
    final code = l.languageCode.toLowerCase();
    if (code == 'zh') return (l.scriptCode == 'Hant' || ['TW', 'HK', 'MO'].contains(l.countryCode)) ? 'zh-TW' : 'zh';
    if (code == 'fil') return 'tl';
    if (code == 'nb' || code == 'nn') return 'no';
    return code;
  }

  /// Downloads (if needed) and switches to [code]. [onProgress] gets 0..1 while the
  /// server is translating a language nobody has used before.
  static Future<void> setLang(String code, {void Function(double)? onProgress}) async {
    final p = await SharedPreferences.getInstance();
    if (code == 'en') {
      dict = {};
    } else {
      final cached = p.getString(_kDict + code);
      final fresh = p.getString(_kVer + code) == catalogVersion;
      if (cached != null && fresh) {
        dict = Map<String, String>.from(jsonDecode(cached) as Map);
      } else {
        dict = await _download(code, onProgress: onProgress);
      }
    }
    lang = code;
    chosen = true;
    await p.setString(_kLang, code);
    await p.setBool(_kChosen, true);
    unawaited(_sendToServer());
  }

  /// Display texts that come from the server (profile options, vibes, Values DNA),
  /// translated by the server for the current language.
  static void addServerStrings(dynamic m) {
    if (lang == 'en' || m is! Map) return;
    m.forEach((k, v) => dict[k.toString()] = v.toString());
  }

  /// Marks the first-launch language question as answered (English kept).
  static Future<void> keepEnglish() => setLang('en');

  static Future<Map<String, String>> _download(String code, {void Function(double)? onProgress}) async {
    final p = await SharedPreferences.getInstance();
    Map<String, String> out = {};
    // A brand-new language is translated in rounds of ~40 s on the server.
    for (var round = 0; round < 6; round++) {
      final r = await Api.get('i18n', {'lang': code, 'v': catalogVersion});
      final s = r['strings'];
      if (s is Map) out = s.map((k, v) => MapEntry(k.toString(), v.toString()));
      final missing = (r['missing'] is int) ? r['missing'] as int : 0;
      final total = out.length + missing;
      if (onProgress != null && total > 0) onProgress(out.length / total);
      if (r['complete'] == true || r['configured'] == false) break;
    }
    await p.setString(_kDict + code, jsonEncode(out));
    await p.setString(_kVer + code, catalogVersion);
    return out;
  }

  /// After an app update, quietly fetch translations for the new texts.
  static Future<void> refreshIfOutdated() async {
    if (lang == 'en') return;
    try {
      final p = await SharedPreferences.getInstance();
      if (p.getString(_kVer + lang) == catalogVersion) return;
      dict = await _download(lang);
    } catch (_) {}
  }

  /// Remembered on the server so notifications arrive in this language.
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

/// Same, for texts with values: trf('Hi {0}!', [name]).
String trf(String s, List<Object?> args) {
  var t = I18n.dict[s] ?? s;
  for (var i = 0; i < args.length; i++) {
    t = t.replaceAll('{$i}', '${args[i] ?? ''}');
  }
  return t;
}

/// [code, English name, native name] — every language Google Translate supports.
const kLanguages = <List<String>>[
  ['en', 'English', 'English'],
  ['af', 'Afrikaans', 'Afrikaans'],
  ['ak', 'Twi', 'Twi'],
  ['am', 'Amharic', 'አማርኛ'],
  ['ar', 'Arabic', 'العربية'],
  ['as', 'Assamese', 'অসমীয়া'],
  ['ay', 'Aymara', 'Aymar aru'],
  ['az', 'Azerbaijani', 'Azərbaycan'],
  ['be', 'Belarusian', 'Беларуская'],
  ['bg', 'Bulgarian', 'Български'],
  ['bho', 'Bhojpuri', 'भोजपुरी'],
  ['bm', 'Bambara', 'Bamanankan'],
  ['bn', 'Bengali', 'বাংলা'],
  ['bs', 'Bosnian', 'Bosanski'],
  ['ca', 'Catalan', 'Català'],
  ['ceb', 'Cebuano', 'Cebuano'],
  ['ckb', 'Kurdish (Sorani)', 'کوردی'],
  ['co', 'Corsican', 'Corsu'],
  ['cs', 'Czech', 'Čeština'],
  ['cy', 'Welsh', 'Cymraeg'],
  ['da', 'Danish', 'Dansk'],
  ['de', 'German', 'Deutsch'],
  ['doi', 'Dogri', 'डोगरी'],
  ['dv', 'Dhivehi', 'ދިވެހި'],
  ['ee', 'Ewe', 'Eʋegbe'],
  ['el', 'Greek', 'Ελληνικά'],
  ['eo', 'Esperanto', 'Esperanto'],
  ['es', 'Spanish', 'Español'],
  ['et', 'Estonian', 'Eesti'],
  ['eu', 'Basque', 'Euskara'],
  ['fa', 'Persian', 'فارسی'],
  ['fi', 'Finnish', 'Suomi'],
  ['fr', 'French', 'Français'],
  ['fy', 'Frisian', 'Frysk'],
  ['ga', 'Irish', 'Gaeilge'],
  ['gd', 'Scots Gaelic', 'Gàidhlig'],
  ['gl', 'Galician', 'Galego'],
  ['gn', 'Guarani', 'Avañe\'ẽ'],
  ['gom', 'Konkani', 'कोंकणी'],
  ['gu', 'Gujarati', 'ગુજરાતી'],
  ['ha', 'Hausa', 'Hausa'],
  ['haw', 'Hawaiian', 'ʻŌlelo Hawaiʻi'],
  ['he', 'Hebrew', 'עברית'],
  ['hi', 'Hindi', 'हिन्दी'],
  ['hmn', 'Hmong', 'Hmoob'],
  ['hr', 'Croatian', 'Hrvatski'],
  ['ht', 'Haitian Creole', 'Kreyòl ayisyen'],
  ['hu', 'Hungarian', 'Magyar'],
  ['hy', 'Armenian', 'Հայերեն'],
  ['id', 'Indonesian', 'Bahasa Indonesia'],
  ['ig', 'Igbo', 'Igbo'],
  ['ilo', 'Ilocano', 'Ilokano'],
  ['is', 'Icelandic', 'Íslenska'],
  ['it', 'Italian', 'Italiano'],
  ['ja', 'Japanese', '日本語'],
  ['jv', 'Javanese', 'Basa Jawa'],
  ['ka', 'Georgian', 'ქართული'],
  ['kk', 'Kazakh', 'Қазақ тілі'],
  ['km', 'Khmer', 'ខ្មែរ'],
  ['kn', 'Kannada', 'ಕನ್ನಡ'],
  ['ko', 'Korean', '한국어'],
  ['kri', 'Krio', 'Krio'],
  ['ku', 'Kurdish (Kurmanji)', 'Kurdî'],
  ['ky', 'Kyrgyz', 'Кыргызча'],
  ['la', 'Latin', 'Latina'],
  ['lb', 'Luxembourgish', 'Lëtzebuergesch'],
  ['lg', 'Luganda', 'Luganda'],
  ['ln', 'Lingala', 'Lingála'],
  ['lo', 'Lao', 'ລາວ'],
  ['lt', 'Lithuanian', 'Lietuvių'],
  ['lus', 'Mizo', 'Mizo ṭawng'],
  ['lv', 'Latvian', 'Latviešu'],
  ['mai', 'Maithili', 'मैथिली'],
  ['mg', 'Malagasy', 'Malagasy'],
  ['mi', 'Maori', 'Māori'],
  ['mk', 'Macedonian', 'Македонски'],
  ['ml', 'Malayalam', 'മലയാളം'],
  ['mn', 'Mongolian', 'Монгол'],
  ['mni-Mtei', 'Meiteilon (Manipuri)', 'ꯃꯩꯇꯩꯂꯣꯟ'],
  ['mr', 'Marathi', 'मराठी'],
  ['ms', 'Malay', 'Bahasa Melayu'],
  ['mt', 'Maltese', 'Malti'],
  ['my', 'Myanmar (Burmese)', 'မြန်မာ'],
  ['ne', 'Nepali', 'नेपाली'],
  ['nl', 'Dutch', 'Nederlands'],
  ['no', 'Norwegian', 'Norsk'],
  ['nso', 'Sepedi', 'Sesotho sa Leboa'],
  ['ny', 'Chichewa', 'Chichewa'],
  ['om', 'Oromo', 'Afaan Oromoo'],
  ['or', 'Odia', 'ଓଡ଼ିଆ'],
  ['pa', 'Punjabi', 'ਪੰਜਾਬੀ'],
  ['pl', 'Polish', 'Polski'],
  ['ps', 'Pashto', 'پښتو'],
  ['pt', 'Portuguese', 'Português'],
  ['qu', 'Quechua', 'Runa Simi'],
  ['ro', 'Romanian', 'Română'],
  ['ru', 'Russian', 'Русский'],
  ['rw', 'Kinyarwanda', 'Ikinyarwanda'],
  ['sa', 'Sanskrit', 'संस्कृतम्'],
  ['sd', 'Sindhi', 'سنڌي'],
  ['si', 'Sinhala', 'සිංහල'],
  ['sk', 'Slovak', 'Slovenčina'],
  ['sl', 'Slovenian', 'Slovenščina'],
  ['sm', 'Samoan', 'Gagana Sāmoa'],
  ['sn', 'Shona', 'chiShona'],
  ['so', 'Somali', 'Soomaali'],
  ['sq', 'Albanian', 'Shqip'],
  ['sr', 'Serbian', 'Српски'],
  ['st', 'Sesotho', 'Sesotho'],
  ['su', 'Sundanese', 'Basa Sunda'],
  ['sv', 'Swedish', 'Svenska'],
  ['sw', 'Swahili', 'Kiswahili'],
  ['ta', 'Tamil', 'தமிழ்'],
  ['te', 'Telugu', 'తెలుగు'],
  ['tg', 'Tajik', 'Тоҷикӣ'],
  ['th', 'Thai', 'ไทย'],
  ['ti', 'Tigrinya', 'ትግርኛ'],
  ['tk', 'Turkmen', 'Türkmen'],
  ['tl', 'Filipino', 'Filipino'],
  ['tr', 'Turkish', 'Türkçe'],
  ['ts', 'Tsonga', 'Xitsonga'],
  ['tt', 'Tatar', 'Татар'],
  ['ug', 'Uyghur', 'ئۇيغۇرچە'],
  ['uk', 'Ukrainian', 'Українська'],
  ['ur', 'Urdu', 'اردو'],
  ['uz', 'Uzbek', 'Oʻzbek'],
  ['vi', 'Vietnamese', 'Tiếng Việt'],
  ['xh', 'Xhosa', 'isiXhosa'],
  ['yi', 'Yiddish', 'ייִדיש'],
  ['yo', 'Yoruba', 'Yorùbá'],
  ['zh', 'Chinese (Simplified)', '简体中文'],
  ['zh-TW', 'Chinese (Traditional)', '繁體中文'],
  ['zu', 'Zulu', 'isiZulu'],
];
