import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/billing.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'shop_screen.dart';
import '../core/i18n.dart';

/// Premium is sold as Google Play subscriptions. Prices come from Google Play
/// (in the buyer's currency); every purchase is verified on our server.
class PremiumScreen extends StatefulWidget {
  const PremiumScreen({super.key});
  @override
  State<PremiumScreen> createState() => _PremiumScreenState();
}

class _PremiumScreenState extends State<PremiumScreen> {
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
      final r = await Api.get('premium');
      if (!mounted) return;
      setState(() => _d = r);
      await _billing.init();
      final ids = asMapList(r['plans']).map((p) => asStr(p['product_id'])).whereType<String>().toSet();
      await _billing.loadProducts(ids);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _boost() async {
    setState(() => _boosting = true);
    try {
      final r = await Api.post('boost');
      if (!mounted) return;
      context.read<AppState>().setUser(r['user']);
      showSnack(context, r['message']?.toString() ?? tr('Boosted!'));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _boosting = false);
    }
  }

  void _buy(String? productId) {
    if (!requireAuth(context, tr('Create a free account first — then upgrade to Premium.'))) return;
    if (productId == null) {
      showSnack(context, tr('This plan is not available in the app yet.'), error: true);
      return;
    }
    if (!_billing.available) {
      showSnack(context, tr('Google Play Billing is not available on this device. Install ZAVENTRA from Google Play to subscribe.'), error: true);
      return;
    }
    _billing.buy(productId);
  }

  Future<void> _manage() async {
    final pkg = asStr(_d?['package']) ?? 'tz.co.salesmaster.zaventra';
    await launchUrl(Uri.parse('https://play.google.com/store/account/subscriptions?package=$pkg'), mode: LaunchMode.externalApplication);
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    return ListenableBuilder(
      listenable: _billing,
      builder: (context, _) => Scaffold(
        appBar: AppBar(title: Text(tr('Premium')), actions: [NotifBell()]),
        body: _error != null
            ? ErrorRetry(message: _error!, onRetry: () {
                setState(() => _error = null);
                _load();
              })
            : _d == null
                ? Loading()
                : RefreshIndicator(
                    onRefresh: () async {
                      await _load();
                      if (s.loggedIn) await s.refreshMe();
                    },
                    child: _body(s),
                  ),
      ),
    );
  }

  Widget _body(AppState s) {
    final d = _d!;
    final prem = asBool(d['premium']) || s.isPremium;
    final plans = asMapList(d['plans']);
    final pays = asMapList(d['payments']);
    final until = parseTs(d['premium_until']) ?? parseTs(s.user?['premium_until']);
    final perks = [
      [Icons.forum_rounded, tr('Unlimited messages')],
      [Icons.all_inclusive_rounded, tr('Unlimited likes')],
      [Icons.visibility_rounded, tr('See who liked you')],
      [Icons.person_search_rounded, tr('See your visitors')],
      [Icons.star_rounded, tr('5 Super Likes a day')],
      [Icons.bolt_rounded, tr('Daily Boost')],
      [Icons.visibility_off_rounded, tr('Incognito browsing')],
      [Icons.workspace_premium_rounded, tr('Premium badge')],
    ];
    return ListView(padding: EdgeInsets.fromLTRB(16, 4, 16, 30), children: [
      ZCard(
        gradient: zNightGradient,
        padding: EdgeInsets.all(24),
        child: Column(children: [
          Icon(Icons.workspace_premium_rounded, color: Color(0xFFFBBF24), size: 52),
          SizedBox(height: 10),
          Text(tr('ZAVENTRA Premium'), style: TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w900)),
          SizedBox(height: 6),
          Text(
            prem && until != null ? trf('Active until {0}/{1}/{2} 👑', [until.day, until.month, until.year]) : tr('Get noticed, see who likes you and connect without limits.'),
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.white.withValues(alpha: .85)),
          ),
          if (prem) ...[
            SizedBox(height: 16),
            GradientButton(label: tr('Boost me for 30 minutes'), icon: Icons.bolt_rounded, gradient: zGoldGradient, loading: _boosting, onPressed: _boost),
          ],
        ]),
      ),
      GridView.count(
        crossAxisCount: 2,
        shrinkWrap: true,
        physics: NeverScrollableScrollPhysics(),
        childAspectRatio: 3.2,
        mainAxisSpacing: 10,
        crossAxisSpacing: 10,
        children: perks
            .map((p) => Container(
                  padding: EdgeInsets.symmetric(horizontal: 12),
                  decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(16), border: Border.all(color: ZColors.line)),
                  child: Row(children: [
                    Icon(p[0] as IconData, color: ZColors.gold, size: 22),
                    SizedBox(width: 8),
                    Expanded(child: Text(p[1] as String, maxLines: 2, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13))),
                  ]),
                ))
            .toList(),
      ),
      SizedBox(height: 18),
      if (!s.loggedIn)
        ZCard(
          onTap: () => requireAuth(context, tr('Create a free account first — then upgrade to Premium.')),
          child: Row(children: [
            Icon(Icons.person_add_alt_1_rounded, color: ZColors.brand),
            SizedBox(width: 12),
            Expanded(child: Text(tr('Create a free account or log in to subscribe.'), style: TextStyle(fontWeight: FontWeight.w700))),
            Icon(Icons.chevron_right),
          ]),
        )
      else if (!_billing.available)
        ZCard(
          color: ZColors.tint(Color(0xFFFFF8EB)),
          child: Text(
            tr('Google Play Billing is not available on this device. Install ZAVENTRA from the Google Play Store and sign in with your Google account to subscribe.'),
            style: TextStyle(color: ZColors.amberText, fontWeight: FontWeight.w600, height: 1.4),
          ),
        ),
      if (s.loggedIn && _billing.loadingProducts) Padding(padding: EdgeInsets.all(20), child: Loading()),
      ...plans.asMap().entries.map((e) {
        final p = e.value;
        final pid = asStr(p['product_id']);
        final pd = pid == null ? null : _billing.products[pid];
        final popular = plans.length > 1 && e.key == 1;
        final days = asInt(p['days']) ?? 30;
        final priceText = pd?.price ?? '${asStr(p['currency'])} ${(asDouble(p['price']) ?? 0).toStringAsFixed(2)}';
        // "7 days · USD 12.86/month" — from the Google Play price when known, else the plan price.
        final cur = pd?.currencyCode ?? asStr(p['currency']) ?? 'USD';
        final raw = pd?.rawPrice ?? asDouble(p['price']) ?? 0;
        final perMonth = '$cur ${NumberFormat('#,##0.00').format(raw / (days < 1 ? 1 : days) * 30)}/month';
        final features = (p['features'] is List ? p['features'] as List : const []).map((f) => f.toString()).where((f) => f.trim().isNotEmpty).toList();
        return Container(
          margin: EdgeInsets.only(bottom: 14),
          padding: EdgeInsets.all(20),
          decoration: BoxDecoration(
            color: ZColors.card,
            borderRadius: BorderRadius.circular(24),
            border: Border.all(color: popular ? ZColors.brand : ZColors.line, width: popular ? 2 : 1.5),
          ),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Text(tr(asStr(p['name']) ?? ''), style: TextStyle(fontSize: 18, fontWeight: FontWeight.w900)),
              Spacer(),
              if (popular) Pill(tr('Best value'), color: Colors.white, bg: ZColors.brand),
            ]),
            SizedBox(height: 6),
            Text(priceText, style: TextStyle(fontSize: 30, fontWeight: FontWeight.w900)),
            Text(trf('{0} days · {1}', [days, perMonth]), style: TextStyle(color: ZColors.ink, fontWeight: FontWeight.w700, fontSize: 14)),
            Text(tr('Renews automatically · cancel anytime in Google Play'), style: TextStyle(color: ZColors.muted, fontSize: 12.5)),
            if (features.isNotEmpty) ...[
              SizedBox(height: 12),
              ...features.map((f) => Padding(
                    padding: EdgeInsets.only(bottom: 7),
                    child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Icon(Icons.check_circle_rounded, color: ZColors.ok, size: 19),
                      SizedBox(width: 8),
                      Expanded(child: Text(tr(f), style: TextStyle(fontWeight: FontWeight.w600, height: 1.3))),
                    ]),
                  )),
            ],
            if (pd == null && _billing.available && !_billing.loadingProducts)
              Padding(
                padding: EdgeInsets.only(top: 6),
                child: Text(tr('Not available on Google Play yet'), style: TextStyle(color: ZColors.red, fontSize: 12.5, fontWeight: FontWeight.w600)),
              ),
            SizedBox(height: 14),
            GradientButton(
              label: prem ? trf('Switch to {0}', [tr(asStr(p['name']) ?? '')]) : tr('Subscribe'),
              icon: Icons.shop_rounded,
              gradient: popular ? zGradient : zGoldGradient,
              height: 50,
              loading: _billing.busy,
              onPressed: _billing.busy ? null : () => _buy(pid),
            ),
          ]),
        );
      }),
      ZCard(
        onTap: () => push(context, ShopScreen()),
        child: Row(children: [
          Container(
            width: 44,
            height: 44,
            decoration: BoxDecoration(color: ZColors.violet.withValues(alpha: .12), borderRadius: BorderRadius.circular(14)),
            child: Icon(Icons.shopping_bag_rounded, color: ZColors.violet),
          ),
          SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(tr('Extras'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
              Text(tr('Verified badge, Boosts, Super Likes and message packs — one-time, no subscription'), style: TextStyle(color: ZColors.muted, fontSize: 12.5)),
            ]),
          ),
          Icon(Icons.chevron_right),
        ]),
      ),
      if (s.loggedIn)
        Wrap(alignment: WrapAlignment.center, children: [
          TextButton.icon(
            onPressed: () {
              _billing.restore();
              showSnack(context, tr('Checking Google Play for your subscription…'));
            },
            icon: Icon(Icons.restore),
            label: Text(tr('Restore purchase')),
          ),
          TextButton.icon(onPressed: _manage, icon: Icon(Icons.open_in_new), label: Text(tr('Manage subscription'))),
        ]),
      Padding(
        padding: EdgeInsets.symmetric(horizontal: 8, vertical: 6),
        child: Text(
          tr('Payment is charged to your Google Play account. Subscriptions renew automatically unless cancelled at least 24 hours before the end of the period. Manage or cancel anytime in Google Play → Subscriptions.'),
          textAlign: TextAlign.center,
          style: TextStyle(color: ZColors.muted, fontSize: 11.5, height: 1.4),
        ),
      ),
      if (pays.isNotEmpty) ...[
        SizedBox(height: 12),
        SectionTitle(tr('Your payments'), icon: Icons.receipt_long_rounded),
        ...pays.map((p) {
          final st = asStr(p['status']) ?? 'pending';
          final color = st == 'approved' ? ZColors.ok : (st == 'rejected' ? ZColors.red : ZColors.gold);
          return ZCard(
            padding: EdgeInsets.all(14),
            margin: EdgeInsets.only(bottom: 8),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(asStr(p['plan']) ?? tr('Premium'), style: TextStyle(fontWeight: FontWeight.w800)),
                  Text('${asStr(p['method']) ?? ''} · ${clockTime(p['ts'])}', style: TextStyle(color: ZColors.muted, fontSize: 12.5)),
                ]),
              ),
              Pill(st[0].toUpperCase() + st.substring(1), color: color, bg: color.withValues(alpha: .12)),
            ]),
          );
        }),
      ],
    ]);
  }
}
