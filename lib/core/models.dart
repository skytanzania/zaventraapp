import 'package:intl/intl.dart';

import 'flags.dart';
import 'i18n.dart';

int? asInt(dynamic v) {
  if (v == null) return null;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

double? asDouble(dynamic v) {
  if (v == null) return null;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString());
}

bool asBool(dynamic v) => v == true || v == 1 || v == '1' || v == 'true';

String? asStr(dynamic v) {
  if (v == null) return null;
  final s = v.toString();
  return s.isEmpty ? null : s;
}

Map<String, dynamic> asMap(dynamic v) => v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};

List<Map<String, dynamic>> asMapList(dynamic v) =>
    v is List ? v.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList() : <Map<String, dynamic>>[];

List<String> asStrList(dynamic v) {
  if (v is List) return v.map((e) => e.toString()).where((e) => e.isNotEmpty).toList();
  if (v is String) return v.split(',').map((e) => e.trim()).where((e) => e.isNotEmpty).toList();
  return <String>[];
}

int myTzOffset() => DateTime.now().timeZoneOffset.inMinutes;

DateTime? parseTs(dynamic iso) {
  final s = asStr(iso);
  if (s == null) return null;
  return DateTime.tryParse(s)?.toLocal();
}

String timeAgo(dynamic iso) {
  final d = parseTs(iso);
  if (d == null) return '';
  final diff = DateTime.now().difference(d);
  if (diff.inSeconds < 60) return 'now';
  if (diff.inMinutes < 60) return '${diff.inMinutes}m';
  if (diff.inHours < 24) return '${diff.inHours}h';
  if (diff.inDays < 7) return '${diff.inDays}d';
  return DateFormat('MMM d').format(d);
}

String clockTime(dynamic iso) {
  final d = parseTs(iso);
  if (d == null) return '';
  final now = DateTime.now();
  final sameDay = d.year == now.year && d.month == now.month && d.day == now.day;
  return sameDay ? DateFormat('HH:mm').format(d) : DateFormat('MMM d, HH:mm').format(d);
}

/// A member as returned by the API "card" format.
class Member {
  final Map<String, dynamic> j;
  Member(this.j);

  factory Member.from(dynamic v) => Member(asMap(v));

  int get id => asInt(j['id']) ?? 0;
  String get name => asStr(j['name']) ?? '';
  int? get age => asInt(j['age']);
  String get city => asStr(j['city']) ?? '';
  String get country => asStr(j['country']) ?? '';
  String? get cc => asStr(j['cc']);
  String get flag => flagEmoji(cc);
  int? get score => asInt(j['score']);
  bool get liked => asBool(j['liked']);
  set liked(bool v) => j['liked'] = v;
  /// Small image for grids and lists (falls back to the full photo).
  String? get thumb => asStr(j['thumb']) ?? photo;
  String? get distanceText {
    final d = distance;
    if (d == null) return null;
    return d < 1000 ? '$d km' : '${NumberFormat.decimalPattern().format(d)} km';
  }

  String get place => [city, country].where((s) => s.isNotEmpty).join(', ');
  int? get distance => asInt(j['distance']);
  String? get photo => asStr(j['photo']);
  bool get blurred => asBool(j['blurred']);
  bool get verified => asBool(j['verified']);
  bool get online => asBool(j['online']);
  bool get premium => asBool(j['premium']);
  bool get boosted => asBool(j['boosted']);
  bool get spotlight => asBool(j['spotlight']);
  bool get giftFrame => asBool(j['gift_frame']);
  String? get giftBadge => asStr(j['gift_badge']);
  bool get gated => asBool(j['gated']);
  bool get soulFirst => asBool(j['soul_first']);
  String? get headline => asStr(j['headline']);
  String? get goal => asStr(j['goal']);
  String? get occupation => asStr(j['occupation']);
  String? get lastSeen => asStr(j['last_seen']);
  String? get vibeLabel => j['vibe'] is Map ? asStr((j['vibe'] as Map)['label']) : null;
  int? get match => asInt(j['match']);
  int? get tz => asInt(j['tz_offset']);
  List<String> get interests => asStrList(j['interests']);
  String get nameAge => age != null ? '$name, $age' : name;
}

/// Golden Hours: the times of day when both people are normally awake (08:00–23:00 local).
class GoldenHours {
  final double hours;
  final List<List<String>> ranges;
  final String theirTime;
  final double diffHours;
  GoldenHours(this.hours, this.ranges, this.theirTime, this.diffHours);

  factory GoldenHours.fromJson(Map<String, dynamic> m) => GoldenHours(
        asDouble(m['hours']) ?? 0,
        (m['ranges'] is List)
            ? (m['ranges'] as List).map((r) => (r as List).map((e) => e.toString()).toList()).toList()
            : <List<String>>[],
        asStr(m['their_time']) ?? '',
        asDouble(m['diff_hours']) ?? 0,
      );

  String get rangesText => ranges.isEmpty ? tr('no overlap') : ranges.map((r) => '${r[0]}–${r[1]}').join(', ');

  String get diffText {
    if (diffHours == 0) return tr('Same time zone');
    final h = diffHours.abs();
    final hs = h == h.roundToDouble() ? h.toInt().toString() : h.toStringAsFixed(1);
    return diffHours > 0 ? trf('{0} h ahead of you', [hs]) : trf('{0} h behind you', [hs]);
  }
}

String _fmtMin(int m) {
  final x = ((m % 1440) + 1440) % 1440;
  return '${(x ~/ 60).toString().padLeft(2, '0')}:${(x % 60).toString().padLeft(2, '0')}';
}

GoldenHours? goldenHours(int? mine, int? theirs) {
  if (mine == null || theirs == null) return null;
  bool awake(int utcMin, int tz) {
    final l = ((utcMin + tz) % 1440 + 1440) % 1440;
    return l >= 480 && l < 1380;
  }

  final slots = <int>[];
  for (var s = 0; s < 48; s++) {
    final m = s * 30;
    if (awake(m, mine) && awake(m, theirs)) slots.add(((m + mine) % 1440 + 1440) % 1440);
  }
  slots.sort();
  final ranges = <List<String>>[];
  int? start;
  var prev = 0;
  for (final l in slots) {
    if (start == null) {
      start = l;
      prev = l;
      continue;
    }
    if (l != prev + 30) {
      ranges.add([_fmtMin(start), _fmtMin(prev + 30)]);
      start = l;
    }
    prev = l;
  }
  if (start != null) ranges.add([_fmtMin(start), _fmtMin(prev + 30)]);
  final now = DateTime.now().toUtc();
  return GoldenHours(slots.length / 2, ranges, _fmtMin(now.hour * 60 + now.minute + theirs), (theirs - mine) / 60);
}
