import 'api.dart';
import 'models.dart';

/// Gifts: members buy coins on Google Play and send gifts in video calls and live streams.
/// The receiver collects gift points and swaps them for boosts, super likes, messages,
/// Premium days and gift-only perks (frame, spotlight, highlighted live comments).
class GiftType {
  final String key, emoji, name;
  final int coins;
  GiftType(Map<String, dynamic> m)
      : key = asStr(m['key']) ?? '',
        emoji = asStr(m['emoji']) ?? '🎁',
        name = asStr(m['name']) ?? '',
        coins = asInt(m['coins']) ?? 0;
}

class Wallet {
  final int coins, points, pointsTotal;
  final String? badge;
  final DateTime? frameUntil, spotlightUntil, highlightUntil;
  Wallet(Map<String, dynamic> m)
      : coins = asInt(m['coins']) ?? 0,
        points = asInt(m['points']) ?? 0,
        pointsTotal = asInt(m['points_total']) ?? 0,
        badge = asStr(m['badge']),
        frameUntil = parseTs(m['frame_until']),
        spotlightUntil = parseTs(m['spotlight_until']),
        highlightUntil = parseTs(m['highlight_until']);
  static Wallet empty() => Wallet(const {});
}

class GiftCatalog {
  final List<GiftType> gifts;
  final List<Map<String, dynamic>> packs, rewards;
  final Map<String, dynamic> badges;
  final int share;
  Wallet wallet;
  GiftCatalog(Map<String, dynamic> m)
      : gifts = asMapList(m['gifts']).map(GiftType.new).toList(),
        packs = asMapList(m['packs']),
        rewards = asMapList(m['rewards']),
        badges = asMap(m['badges']),
        share = asInt(m['share']) ?? 70,
        wallet = m['wallet'] == null ? Wallet.empty() : Wallet(asMap(m['wallet']));
}

class Gifts {
  static GiftCatalog? _cache;
  static DateTime _at = DateTime(2000);

  /// The gift list rarely changes; the wallet is refreshed every time.
  static Future<GiftCatalog> load({bool fresh = false}) async {
    if (!fresh && _cache != null && DateTime.now().difference(_at).inMinutes < 10) {
      return _cache!;
    }
    final c = GiftCatalog(await Api.get('gifts'));
    _cache = c;
    _at = DateTime.now();
    return c;
  }

  static void setWallet(dynamic w) {
    if (_cache != null && w != null) _cache!.wallet = Wallet(asMap(w));
  }

  /// [context] is 'call' (ref = call id) or 'live' (ref = live id; [to] = the host).
  static Future<Map<String, dynamic>> send({required int to, required String gift, required String context, required int ref}) async {
    final r = await Api.post('gifts/send', {'to': to, 'gift': gift, 'context': context, 'ref': ref});
    setWallet(r['wallet']);
    return r;
  }

  static Future<Map<String, dynamic>> redeem(String reward) async {
    final r = await Api.post('gifts/redeem', {'reward': reward});
    setWallet(r['wallet']);
    return r;
  }

  static String badgeLabel(String? b) => switch (b) {
        'gold' => '🥇',
        'silver' => '🥈',
        'bronze' => '🥉',
        _ => '',
      };
}
