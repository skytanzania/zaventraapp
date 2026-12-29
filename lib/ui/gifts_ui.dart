import 'dart:math';

import 'package:flutter/material.dart';

import '../core/api.dart';
import '../core/gifts.dart';
import '../core/i18n.dart';
import '../screens/wallet_screen.dart';
import 'theme.dart';
import 'widgets.dart';

/// A big gift that pops up, floats and fades, with "Amina sent 🌹 Rose" — one after another.
/// Put it on top of a Stack and call `key.currentState?.show(...)`.
class GiftBurst extends StatefulWidget {
  const GiftBurst({super.key});
  @override
  State<GiftBurst> createState() => GiftBurstState();
}

class GiftBurstState extends State<GiftBurst> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 2600));
  final _queue = <(String, String)>[];
  (String, String)? _now;

  void show(String emoji, String text) {
    _queue.add((emoji, text));
    if (_queue.length > 6) _queue.removeAt(0);
    if (_now == null) _next();
  }

  void _next() {
    if (!mounted) return;
    if (_queue.isEmpty) {
      setState(() => _now = null);
      return;
    }
    setState(() => _now = _queue.removeAt(0));
    _c.forward(from: 0).whenComplete(_next);
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final g = _now;
    if (g == null) return const SizedBox.shrink();
    return IgnorePointer(
      child: AnimatedBuilder(
        animation: _c,
        builder: (context, _) {
          final t = _c.value;
          final pop = Curves.elasticOut.transform((t / .35).clamp(0, 1));
          final fade = t < .8 ? 1.0 : (1 - (t - .8) / .2).clamp(0.0, 1.0);
          final rise = Curves.easeIn.transform(((t - .55) / .45).clamp(0, 1));
          return Opacity(
            opacity: fade,
            child: Stack(children: [
              Align(
                alignment: Alignment(0, -.1 - rise * .6),
                child: Transform.scale(
                  scale: .3 + pop * 1.0,
                  child: Container(
                    padding: const EdgeInsets.all(18),
                    decoration: BoxDecoration(shape: BoxShape.circle, boxShadow: [BoxShadow(color: const Color(0xFFFF4D94).withValues(alpha: .55), blurRadius: 60, spreadRadius: 10)]),
                    child: Text(g.$1, style: const TextStyle(fontSize: 96)),
                  ),
                ),
              ),
              // sparkles
              for (var i = 0; i < 10; i++)
                Align(
                  alignment: Alignment(cos(i * pi / 5) * (.15 + t * .55), -.1 + sin(i * pi / 5) * (.1 + t * .35) - rise * .3),
                  child: Opacity(opacity: (1 - t).clamp(0, 1), child: Text(i.isEven ? '✨' : '💖', style: TextStyle(fontSize: 16 + (i % 3) * 6.0))),
                ),
              Align(
                alignment: const Alignment(0, .32),
                child: Transform.translate(
                  offset: Offset((1 - Curves.easeOutBack.transform((t / .25).clamp(0, 1))) * -300, 0),
                  child: Container(
                    margin: const EdgeInsets.symmetric(horizontal: 24),
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                    decoration: BoxDecoration(
                      gradient: const LinearGradient(colors: [Color(0xFFFF4D94), Color(0xFFE11D74), Color(0xFF7C3AED)]),
                      borderRadius: BorderRadius.circular(30),
                      boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: .25), blurRadius: 16)],
                    ),
                    child: Text(g.$2, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15.5)),
                  ),
                ),
              ),
            ]),
          );
        },
      ),
    );
  }
}

/// The gift picker. Returns the server answer after a gift was sent, or null.
Future<Map<String, dynamic>?> showGiftSheet(BuildContext context, {required int to, required String toName, required String where, required int ref}) {
  return showModalBottomSheet<Map<String, dynamic>>(
    context: context,
    isScrollControlled: true,
    backgroundColor: const Color(0xFF1E0B30),
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(26))),
    builder: (_) => _GiftSheet(to: to, toName: toName, where: where, ref: ref),
  );
}

class _GiftSheet extends StatefulWidget {
  final int to, ref;
  final String toName, where;
  const _GiftSheet({required this.to, required this.toName, required this.where, required this.ref});
  @override
  State<_GiftSheet> createState() => _GiftSheetState();
}

class _GiftSheetState extends State<_GiftSheet> {
  GiftCatalog? _cat;
  String? _error;
  GiftType? _sel;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    _load(fresh: true);
  }

  Future<void> _load({bool fresh = false}) async {
    try {
      final c = await Gifts.load(fresh: fresh);
      if (mounted) setState(() => _cat = c);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _getCoins() async {
    await push(context, const WalletScreen());
    await _load(fresh: true);
  }

  Future<void> _send() async {
    final g = _sel;
    if (g == null || _sending) return;
    if ((_cat?.wallet.coins ?? 0) < g.coins) {
      _getCoins();
      return;
    }
    setState(() => _sending = true);
    try {
      final r = await Gifts.send(to: widget.to, gift: g.key, context: widget.where, ref: widget.ref);
      if (mounted) Navigator.pop(context, r);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _sending = false);
      if (e.code == 'no_coins') {
        await _load(fresh: true);
        if (mounted) showSnack(context, tr('You need more coins for this gift.'), error: true);
      } else {
        showSnack(context, e.message, error: true);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = _cat;
    final coins = c?.wallet.coins ?? 0;
    final g = _sel;
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 10, 16, 14),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Container(width: 40, height: 4, decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(4))),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(
              child: Text(trf('Send a gift to {0}', [widget.toName]),
                  maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 17)),
            ),
            InkWell(
              onTap: _getCoins,
              borderRadius: BorderRadius.circular(20),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                decoration: BoxDecoration(color: Colors.white.withValues(alpha: .1), borderRadius: BorderRadius.circular(20), border: Border.all(color: Colors.white24)),
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  const Text('🪙', style: TextStyle(fontSize: 15)),
                  const SizedBox(width: 5),
                  Text('$coins', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900)),
                  const SizedBox(width: 6),
                  const Icon(Icons.add_circle_rounded, color: ZColors.gold, size: 18),
                ]),
              ),
            ),
          ]),
          const SizedBox(height: 14),
          if (_error != null)
            Padding(padding: const EdgeInsets.all(20), child: Text(_error!, style: const TextStyle(color: Colors.white70)))
          else if (c == null)
            const Padding(padding: EdgeInsets.all(30), child: CircularProgressIndicator())
          else
            GridView.count(
              crossAxisCount: 4,
              shrinkWrap: true,
              mainAxisSpacing: 10,
              crossAxisSpacing: 10,
              childAspectRatio: .78,
              physics: const NeverScrollableScrollPhysics(),
              children: [
                for (final t in c.gifts)
                  GestureDetector(
                    onTap: () => setState(() => _sel = t),
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 160),
                      decoration: BoxDecoration(
                        color: _sel?.key == t.key ? const Color(0x40FF4D94) : Colors.white.withValues(alpha: .06),
                        borderRadius: BorderRadius.circular(18),
                        border: Border.all(color: _sel?.key == t.key ? const Color(0xFFFF4D94) : Colors.white12, width: 1.6),
                      ),
                      child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                        AnimatedScale(scale: _sel?.key == t.key ? 1.18 : 1, duration: const Duration(milliseconds: 160), child: Text(t.emoji, style: const TextStyle(fontSize: 34))),
                        const SizedBox(height: 4),
                        Text(tr(t.name), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)),
                        Text('🪙 ${t.coins}', style: TextStyle(color: t.coins > coins ? Colors.white38 : ZColors.gold, fontSize: 11.5, fontWeight: FontWeight.w800)),
                      ]),
                    ),
                  ),
              ],
            ),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            height: 50,
            child: FilledButton(
              style: FilledButton.styleFrom(backgroundColor: ZColors.brand, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16))),
              onPressed: g == null || _sending ? null : _send,
              child: _sending
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
                  : Text(
                      g == null
                          ? tr('Pick a gift')
                          : g.coins > coins
                              ? trf('Get coins to send {0}', [g.emoji])
                              : trf('Send {0} for {1} coins', [g.emoji, g.coins]),
                      style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
            ),
          ),
          const SizedBox(height: 8),
          Text(trf('{0} receives gift points to unlock boosts, Premium days and more.', [widget.toName]),
              textAlign: TextAlign.center, style: const TextStyle(color: Colors.white54, fontSize: 11.5)),
        ]),
      ),
    );
  }
}

/// Golden glow around a photo for members with the Gift frame perk.
class GiftFrame extends StatelessWidget {
  final bool on;
  final double radius;
  const GiftFrame({super.key, required this.on, this.radius = 0});
  @override
  Widget build(BuildContext context) {
    if (!on) return const SizedBox.shrink();
    return IgnorePointer(
      child: Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(radius),
          border: Border.all(color: const Color(0xFFFFC94D), width: 4),
          boxShadow: [BoxShadow(color: const Color(0xFFFFB020).withValues(alpha: .55), blurRadius: 18, spreadRadius: -2)],
        ),
      ),
    );
  }
}

/// 🥉/🥈/🥇 gift star badge, earned from all gift points ever received.
class GiftBadge extends StatelessWidget {
  final String? badge;
  final double size;
  const GiftBadge(this.badge, {super.key, this.size = 13});
  @override
  Widget build(BuildContext context) {
    final b = badge;
    if (b == null || b.isEmpty) return const SizedBox.shrink();
    final name = switch (b) { 'gold' => tr('Gold gift star'), 'silver' => tr('Silver gift star'), _ => tr('Bronze gift star') };
    return Tooltip(message: name, child: Pill('${Gifts.badgeLabel(b)} $name', fontSize: size, color: Colors.white, bg: const Color(0xFFB7791F)));
  }
}
