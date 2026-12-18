import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/billing.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'me_screen.dart';
import 'premium_screen.dart';
import '../core/i18n.dart';

/// Extras: one-time purchases through Google Play — Verified badge, Profile Boosts,
/// Super Likes and extra messages. No subscription needed.
class ShopScreen extends StatefulWidget {
  const ShopScreen({super.key});
  @override
  State<ShopScreen> createState() => _ShopScreenState();
}

class _ShopScreenState extends State<ShopScreen> {
  Map<String, dynamic>? _d;
  String? _error;
  bool _boosting = false;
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
      final r = await Api.get('shop');
      if (!mounted) return;
      setState(() {
        _d = r;
        _error = null;
      });
      await _billing.init();
      final ids = asMapList(r['items']).map((i) => asStr(i['product_id'])).whereType<String>().toSet();
      await _billing.loadProducts(ids);
      if (mounted) await context.read<AppState>().refreshMe();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  void _buy(Map<String, dynamic> it) {
    if (!requireAuth(context, tr('Create a free account first — then pick your extras.'))) return;
    final pid = asStr(it['product_id']);
    if (pid == null) return;
    if (!_billing.available) {
      showSnack(context, tr('Google Play Billing is not available on this device. Install ZAVENTRA from Google Play to buy extras.'), error: true);
      return;
    }
    _billing.buyItem(pid, consumable: asBool(it['consumable']));
  }

  Future<void> _useBoost() async {
    setState(() => _boosting = true);
    try {
      final r = await Api.post('boost');
      if (!mounted) return;
      context.read<AppState>().setUser(r['user']);
      showSnack(context, asStr(r['message']) ?? tr('Boost activated! ⚡'));
      _load();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _boosting = false);
    }
  }

  IconData _icon(String? k) => switch (k) {
        'verified' => Icons.verified_rounded,
        'bolt' => Icons.bolt_rounded,
        'star' => Icons.star_rounded,
        'chat' => Icons.chat_bubble_rounded,
        _ => Icons.card_giftcard_rounded,
      };

  Color _color(String? k) => switch (k) {
        'verified' => ZColors.blue,
        'bolt' => ZColors.violet,
        'star' => ZColors.gold,
        'chat' => ZColors.brand,
        _ => ZColors.brand,
      };

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    return ListenableBuilder(
      listenable: _billing,
      builder: (context, _) => Scaffold(
        appBar: AppBar(title: Text(tr('Extras')), actions: [NotifBell()]),
        body: _error != null
            ? ErrorRetry(message: _error!, onRetry: _load)
            : _d == null
                ? Loading()
                : RefreshIndicator(onRefresh: _load, child: _body(s)),
      ),
    );
  }

  Widget _body(AppState s) {
    final d = _d!;
    final items = asMapList(d['items']);
    final cr = asMap(s.user?['credits']);
    final boosts = asInt(cr['boosts']) ?? 0;
    final supers = asInt(cr['supers']) ?? 0;
    final msgs = asInt(cr['messages']) ?? 0;
    final verified = asBool(s.user?['is_verified']) || asBool(s.user?['verified']);
    final verifyAllowed = asBool(s.user?['verify_allowed']);
    final boostUntil = DateTime.tryParse(asStr(s.user?['boost_until']) ?? '')?.toLocal();
    final boosting = boostUntil != null && boostUntil.isAfter(DateTime.now());
    return ListView(padding: EdgeInsets.fromLTRB(16, 6, 16, 30), children: [
      Text(tr('One-time purchases — no subscription needed. Paid securely through Google Play.'), style: TextStyle(color: ZColors.muted, height: 1.4)),
      SizedBox(height: 14),
      if (s.loggedIn)
        Container(
          padding: EdgeInsets.all(14),
          decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(18), border: Border.all(color: ZColors.line)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(tr('You have'), style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w700, fontSize: 13)),
            SizedBox(height: 8),
            Row(children: [
              _credit(Icons.bolt_rounded, ZColors.violet, '$boosts', tr('Boosts')),
              _credit(Icons.star_rounded, ZColors.gold, '$supers', tr('Super Likes')),
              _credit(Icons.chat_bubble_rounded, ZColors.brand, '$msgs', tr('Messages')),
            ]),
            if (boosts > 0 || s.isPremium) ...[
              SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: FilledButton.icon(
                  onPressed: boosting || _boosting ? null : _useBoost,
                  icon: Icon(Icons.bolt_rounded),
                  label: Text(boosting ? trf('Boost running until {0}', [clockTime(boostUntil.toUtc().toIso8601String())]) : tr('Use a Boost now (30 min)')),
                ),
              ),
            ],
          ]),
        ),
      SizedBox(height: 14),
      ...items.map((it) {
        final pid = asStr(it['product_id']);
        final pd = pid == null ? null : _billing.products[pid];
        final key = asStr(it['key']);
        final color = _color(asStr(it['icon']));
        final price = pd?.price ?? '${asStr(it['currency']) ?? 'USD'} ${(asDouble(it['price']) ?? 0).toStringAsFixed(2)}';
        final isVerify = key == 'verified';
        final ownsVerify = isVerify && (verified || verifyAllowed);
        return Container(
          margin: EdgeInsets.only(bottom: 12),
          padding: EdgeInsets.all(16),
          decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(20), border: Border.all(color: ZColors.line), boxShadow: zShadow(.04)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Container(
                width: 46,
                height: 46,
                decoration: BoxDecoration(color: color.withValues(alpha: .12), borderRadius: BorderRadius.circular(14)),
                child: Icon(_icon(asStr(it['icon'])), color: color, size: 26),
              ),
              SizedBox(width: 12),
              Expanded(child: Text(tr(asStr(it['name']) ?? ''), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16.5))),
              if (!ownsVerify) Text(price, style: TextStyle(fontWeight: FontWeight.w900, fontSize: 17)),
            ]),
            SizedBox(height: 10),
            Text(tr(asStr(it['desc']) ?? ''), style: TextStyle(color: ZColors.muted, height: 1.4, fontSize: 13.5)),
            if (pd == null && _billing.available && !_billing.loadingProducts && !ownsVerify)
              Padding(
                padding: EdgeInsets.only(top: 6),
                child: Text(tr('Not available on Google Play yet'), style: TextStyle(color: ZColors.red, fontSize: 12.5, fontWeight: FontWeight.w600)),
              ),
            SizedBox(height: 12),
            if (isVerify && verified)
              Pill(tr('✔ You are verified'), color: Colors.white, bg: ZColors.blue)
            else if (ownsVerify)
              SizedBox(
                width: double.infinity,
                child: FilledButton.icon(onPressed: () => push(context, VerifyScreen()), icon: Icon(Icons.camera_alt_rounded), label: Text(tr('Take your verification selfie'))),
              )
            else
              SizedBox(
                width: double.infinity,
                child: OutlinedButton(
                  onPressed: _billing.busy ? null : () => _buy(it),
                  child: _billing.busy ? SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.2)) : Text(trf('Buy for {0}', [price])),
                ),
              ),
          ]),
        );
      }),
      SizedBox(height: 6),
      ZCard(
        onTap: () => push(context, PremiumScreen()),
        child: Row(children: [
          Icon(Icons.workspace_premium_rounded, color: ZColors.gold),
          SizedBox(width: 12),
          Expanded(child: Text(tr('Want it all? Premium includes unlimited messages, 5 Super Likes a day, a daily Boost and free verification.'), style: TextStyle(fontWeight: FontWeight.w600, height: 1.35))),
          Icon(Icons.chevron_right),
        ]),
      ),
      Padding(
        padding: EdgeInsets.symmetric(horizontal: 8, vertical: 6),
        child: Text(tr('Payments are charged to your Google Play account. Extras are added to your ZAVENTRA account as soon as Google Play confirms the payment.'),
            textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, fontSize: 11.5, height: 1.4)),
      ),
    ]);
  }

  Widget _credit(IconData icon, Color color, String n, String label) => Expanded(
        child: Row(children: [
          Icon(icon, color: color, size: 20),
          SizedBox(width: 6),
          Flexible(
            child: Text.rich(TextSpan(children: [
              TextSpan(text: '$n ', style: TextStyle(fontWeight: FontWeight.w900, fontSize: 16)),
              TextSpan(text: label, style: TextStyle(color: ZColors.muted, fontSize: 12.5, fontWeight: FontWeight.w600)),
            ])),
          ),
        ]),
      );
}
