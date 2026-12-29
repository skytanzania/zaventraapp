import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/billing.dart';
import '../core/gifts.dart';
import '../core/i18n.dart';
import '../core/models.dart';
import '../ui/gifts_ui.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// Gifts & coins: buy coins on Google Play (to send gifts), and spend the gift points you received.
class WalletScreen extends StatefulWidget {
  const WalletScreen({super.key});
  @override
  State<WalletScreen> createState() => _WalletScreenState();
}

class _WalletScreenState extends State<WalletScreen> {
  GiftCatalog? _cat;
  String? _error;
  List<Map<String, dynamic>> _hist = [];
  bool _histMore = false, _histLoading = false;
  String? _redeeming;
  final Billing _billing = Billing.instance;

  @override
  void initState() {
    super.initState();
    _billing.onResult = (msg, ok) {
      if (!mounted) return;
      showSnack(context, msg, error: !ok);
      if (ok) _load();
    };
    _load();
  }

  @override
  void dispose() {
    _billing.onResult = null;
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final c = await Gifts.load(fresh: true);
      if (!mounted) return;
      setState(() {
        _cat = c;
        _error = null;
      });
      _history(reset: true);
      await _billing.init();
      await _billing.loadProducts(c.packs.map((p) => asStr(p['product_id'])).whereType<String>().toSet());
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _history({bool reset = false}) async {
    if (_histLoading) return;
    _histLoading = true;
    try {
      final before = reset || _hist.isEmpty ? null : asInt(_hist.last['id']);
      final r = await Api.get('gifts/history', {if (before != null) 'before': before});
      if (!mounted) return;
      setState(() {
        _hist = [if (!reset) ..._hist, ...asMapList(r['items'])];
        _histMore = asBool(r['has_more']);
      });
    } on ApiException catch (_) {
    } finally {
      _histLoading = false;
    }
  }

  void _buy(Map<String, dynamic> p) {
    final pid = asStr(p['product_id']);
    if (pid == null) return;
    if (!_billing.available) {
      showSnack(context, tr('Google Play Billing is not available on this device. Install ZAVENTRA from Google Play to buy coins.'), error: true);
      return;
    }
    _billing.buyItem(pid, consumable: true);
  }

  Future<void> _redeem(Map<String, dynamic> r) async {
    final key = asStr(r['key']);
    if (key == null) return;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('${asStr(r['emoji']) ?? ''} ${tr(asStr(r['name']) ?? '')}'),
        content: Text(trf('Use {0} gift points for this?', [asInt(r['points']) ?? 0])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(tr('Cancel'))),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(tr('Get it'))),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    setState(() => _redeeming = key);
    try {
      final res = await Gifts.redeem(key);
      if (!mounted) return;
      if (res['user'] != null) context.read<AppState>().setUser(res['user']);
      showSnack(context, trf('{0} is yours!', ['${asStr(r['emoji']) ?? ''} ${tr(asStr(r['name']) ?? '')}']));
      _load();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _redeeming = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: _billing,
      builder: (context, _) => Scaffold(
        appBar: AppBar(title: Text(tr('Gifts & coins'))),
        body: _error != null
            ? ErrorRetry(message: _error!, onRetry: _load)
            : _cat == null
                ? Loading()
                : RefreshIndicator(onRefresh: _load, child: _body(_cat!)),
      ),
    );
  }

  Widget _body(GiftCatalog c) {
    final w = c.wallet;
    final now = DateTime.now();
    String two(int n) => n < 10 ? '0$n' : '$n';
    String? until(DateTime? d) => d != null && d.isAfter(now) ? trf('until {0}', ['${d.day}/${d.month} ${two(d.hour)}:${two(d.minute)}']) : null;
    final bronze = asInt(c.badges['bronze']) ?? 1000, silver = asInt(c.badges['silver']) ?? 10000, gold = asInt(c.badges['gold']) ?? 50000;
    final nextBadge = w.pointsTotal < bronze ? (bronze, tr('Bronze gift star')) : w.pointsTotal < silver ? (silver, tr('Silver gift star')) : w.pointsTotal < gold ? (gold, tr('Gold gift star')) : null;
    return ListView(padding: const EdgeInsets.fromLTRB(16, 6, 16, 30), children: [
      // balances
      Container(
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
          gradient: const LinearGradient(colors: [Color(0xFFFF4D94), Color(0xFFE11D74), Color(0xFF7C3AED)], begin: Alignment.topLeft, end: Alignment.bottomRight),
          borderRadius: BorderRadius.circular(22),
          boxShadow: zShadow(.12),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: _bal('🪙', '${w.coins}', tr('Coins to send gifts'))),
            Container(width: 1, height: 46, color: Colors.white24),
            const SizedBox(width: 16),
            Expanded(child: _bal('🎁', '${w.points}', tr('Gift points to use'))),
          ]),
          if (w.badge != null || nextBadge != null) ...[
            const SizedBox(height: 14),
            Row(children: [
              if (w.badge != null) ...[GiftBadge(w.badge), const SizedBox(width: 8)],
              if (nextBadge != null)
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(trf('{0} more points for the {1}', [nextBadge.$1 - w.pointsTotal, nextBadge.$2]), style: const TextStyle(color: Colors.white, fontSize: 12.5, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 5),
                    ClipRRect(
                      borderRadius: BorderRadius.circular(6),
                      child: LinearProgressIndicator(value: (w.pointsTotal / nextBadge.$1).clamp(0, 1), minHeight: 6, backgroundColor: Colors.white24, color: Colors.white),
                    ),
                  ]),
                ),
            ]),
          ],
        ]),
      ),
      if ([w.frameUntil, w.spotlightUntil, w.highlightUntil].any((d) => d != null && d.isAfter(now))) ...[
        const SizedBox(height: 12),
        Wrap(spacing: 8, runSpacing: 8, children: [
          if (until(w.frameUntil) != null) Pill('🖼️ ${tr('Gift frame')} · ${until(w.frameUntil)}'),
          if (until(w.spotlightUntil) != null) Pill('🔦 ${tr('Top gifted')} · ${until(w.spotlightUntil)}'),
          if (until(w.highlightUntil) != null) Pill('✨ ${tr('Highlighted comments')} · ${until(w.highlightUntil)}'),
        ]),
      ],
      // buy coins
      _section(tr('Buy coins'), tr('Send gifts in video calls and live streams. Paid securely through Google Play.')),
      GridView.count(
        crossAxisCount: 2,
        shrinkWrap: true,
        physics: const NeverScrollableScrollPhysics(),
        mainAxisSpacing: 10,
        crossAxisSpacing: 10,
        childAspectRatio: 1.55,
        children: [
          for (final p in c.packs)
            Builder(builder: (_) {
              final pid = asStr(p['product_id']);
              final pd = pid == null ? null : _billing.products[pid];
              final price = pd?.price ?? '${asStr(p['currency']) ?? 'USD'} ${(asDouble(p['price']) ?? 0).toStringAsFixed(2)}';
              return InkWell(
                onTap: _billing.busy ? null : () => _buy(p),
                borderRadius: BorderRadius.circular(18),
                child: Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(18), border: Border.all(color: ZColors.line)),
                  child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                    Text('🪙 ${asInt(p['coins']) ?? 0}', style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 19)),
                    const SizedBox(height: 6),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 5),
                      decoration: BoxDecoration(color: ZColors.soft, borderRadius: BorderRadius.circular(20)),
                      child: _billing.busy ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)) : Text(price, style: TextStyle(color: ZColors.pillText, fontWeight: FontWeight.w800)),
                    ),
                    if (pd == null && _billing.available && !_billing.loadingProducts)
                      Padding(padding: const EdgeInsets.only(top: 4), child: Text(tr('Not available on Google Play yet'), textAlign: TextAlign.center, style: const TextStyle(color: ZColors.red, fontSize: 10.5))),
                  ]),
                ),
              );
            }),
        ],
      ),
      // rewards
      _section(tr('Use your gift points'), trf('Gifts you receive give you points ({0}% of their coins). Swap them for:', [c.share])),
      ...c.rewards.map((r) {
        final pts = asInt(r['points']) ?? 0;
        final can = w.points >= pts;
        final key = asStr(r['key']);
        return Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(18), border: Border.all(color: ZColors.line)),
          child: Row(children: [
            Text(asStr(r['emoji']) ?? '🎁', style: const TextStyle(fontSize: 30)),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(tr(asStr(r['name']) ?? ''), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                const SizedBox(height: 2),
                Text(tr(asStr(r['desc']) ?? ''), style: TextStyle(color: ZColors.muted, fontSize: 12.5, height: 1.3)),
              ]),
            ),
            const SizedBox(width: 8),
            FilledButton(
              onPressed: can && _redeeming == null ? () => _redeem(r) : null,
              style: FilledButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 12)),
              child: _redeeming == key
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : Text('🎁 $pts', style: const TextStyle(fontWeight: FontWeight.w800)),
            ),
          ]),
        );
      }),
      // history
      _section(tr('History'), null),
      if (_hist.isEmpty) Padding(padding: const EdgeInsets.all(12), child: Text(tr('Nothing yet. Gifts you send and receive appear here.'), style: TextStyle(color: ZColors.muted))),
      ..._hist.map(_histRow),
      if (_histMore) TextButton(onPressed: () => _history(), child: Text(tr('Show more'))),
      const SizedBox(height: 8),
      Text(tr('Coins and gift points have no cash value and cannot be exchanged for money.'), textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, fontSize: 11.5, height: 1.4)),
    ]);
  }

  Widget _bal(String emoji, String n, String label) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('$emoji $n', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 26)),
        Text(label, style: const TextStyle(color: Colors.white70, fontSize: 12.5, fontWeight: FontWeight.w600)),
      ]);

  Widget _section(String title, String? sub) => Padding(
        padding: const EdgeInsets.fromLTRB(2, 22, 2, 10),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 18)),
          if (sub != null) Padding(padding: const EdgeInsets.only(top: 3), child: Text(sub, style: TextStyle(color: ZColors.muted, fontSize: 13, height: 1.35))),
        ]),
      );

  Widget _histRow(Map<String, dynamic> h) {
    final kind = asStr(h['kind']) ?? '';
    final g = asMap(h['gift']);
    final u = asMap(h['user']);
    final name = asStr(u['name']) ?? tr('a member');
    final (String emoji, String text) = switch (kind) {
      'buy' => ('🪙', trf('Bought {0}', [asStr(h['note']) ?? ''])),
      'gift_sent' => (asStr(g['emoji']) ?? '🎁', trf('Sent {0} to {1}', [tr(asStr(g['name']) ?? ''), name])),
      'gift_recv' => (asStr(g['emoji']) ?? '🎁', trf('{0} sent you {1}', [name, tr(asStr(g['name']) ?? '')])),
      'redeem' => (asStr(asMap(h['reward'])['emoji']) ?? '🎁', tr(asStr(asMap(h['reward'])['name']) ?? 'Reward')),
      _ => ('⚙️', tr('Adjusted by ZAVENTRA')),
    };
    final coins = asInt(h['coins']) ?? 0, pts = asInt(h['points']) ?? 0;
    final amount = [if (coins != 0) '${coins > 0 ? '+' : ''}$coins 🪙', if (pts != 0) '${pts > 0 ? '+' : ''}$pts 🎁'].join('  ');
    return ListTile(
      contentPadding: const EdgeInsets.symmetric(horizontal: 4),
      leading: Text(emoji, style: const TextStyle(fontSize: 26)),
      title: Text(text, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
      subtitle: Text(timeAgo(h['ts']), style: TextStyle(color: ZColors.muted, fontSize: 12)),
      trailing: Text(amount, style: TextStyle(fontWeight: FontWeight.w800, color: coins + pts >= 0 ? ZColors.ok : ZColors.ink)),
    );
  }
}
