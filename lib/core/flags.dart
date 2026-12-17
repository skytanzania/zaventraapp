/// Country flag emoji from a two-letter ISO code (e.g. "TZ" → 🇹🇿).
/// Emoji flags need no images, so they cost nothing to load.
String flagEmoji(String? cc) {
  if (cc == null || cc.length != 2) return '🌍';
  final u = cc.toUpperCase();
  final a = u.codeUnitAt(0);
  final b = u.codeUnitAt(1);
  if (a < 65 || a > 90 || b < 65 || b > 90) return '🌍';
  const base = 0x1F1E6;
  return String.fromCharCodes([base + a - 65, base + b - 65]);
}
