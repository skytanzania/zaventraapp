import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

class PremiumScreen extends StatefulWidget {
  const PremiumScreen({super.key});
  @override
  State<PremiumScreen> createState() => _PremiumScreenState();
}

class _PremiumScreenState extends State<PremiumScreen> {
  Map<String, dynamic>? _d;
  String? _error;
  bool _boosting = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('premium');
      if (mounted) setState(() => _d = r);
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
      showSnack(context, r['message']?.toString() ?? 'Boosted!');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _boosting = false);
    }
  }

  Future<void> _pay(Map<String, dynamic> plan) async {
    final methods = asStrList(_d?['methods']);
    String method = methods.isNotEmpty ? methods.first : 'Mobile Money';
    final ref = TextEditingController();
    bool busy = false;
    final sent = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, set) {
          return Padding(
            padding: EdgeInsets.fromLTRB(20, 22, 20, 16 + MediaQuery.of(ctx).viewInsets.bottom),
            child: SingleChildScrollView(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                Text('${asStr(plan['name'])} · ${asStr(plan['currency'])} ${(asDouble(plan['price']) ?? 0).toStringAsFixed(2)}',
                    style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
                const SizedBox(height: 12),
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(color: const Color(0xFFFAF6FD), borderRadius: BorderRadius.circular(14), border: Border.all(color: ZColors.line)),
                  child: SelectableText(asStr(_d?['instructions']) ?? '', style: const TextStyle(height: 1.45)),
                ),
                const SizedBox(height: 14),
                DropdownButtonFormField<String>(
                  value: method,
                  decoration: const InputDecoration(labelText: 'Payment method'),
                  items: (methods.isEmpty ? ['Mobile Money'] : methods).map((m) => DropdownMenuItem(value: m, child: Text(m))).toList(),
                  onChanged: (v) => set(() => method = v ?? method),
                ),
                const SizedBox(height: 12),
                TextField(controller: ref, decoration: const InputDecoration(labelText: 'Transaction reference / ID', hintText: 'e.g. QK72HD91XZ')),
                const SizedBox(height: 16),
                GradientButton(
                  label: 'Submit payment',
                  gradient: zGoldGradient,
                  loading: busy,
                  onPressed: () async {
                    if (ref.text.trim().length < 4) {
                      showSnack(ctx, 'Enter your transaction reference.', error: true);
                      return;
                    }
                    set(() => busy = true);
                    try {
                      final r = await Api.post('premium/pay', {'plan_id': asInt(plan['id']), 'method': method, 'reference': ref.text.trim()});
                      if (!ctx.mounted) return;
                      Navigator.pop(ctx, true);
                      showSnack(context, r['message']?.toString() ?? 'Submitted!');
                    } on ApiException catch (e) {
                      if (ctx.mounted) {
                        set(() => busy = false);
                        showSnack(ctx, e.message, error: true);
                      }
                    }
                  },
                ),
              ]),
            ),
          );
        },
      ),
    );
    if (sent == true) _load();
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    return Scaffold(
      appBar: AppBar(title: const Text('Premium')),
      body: _error != null
          ? ErrorRetry(message: _error!, onRetry: () {
              setState(() => _error = null);
              _load();
            })
          : _d == null
              ? const Loading()
              : RefreshIndicator(onRefresh: () async {
                  await _load();
                  await s.refreshMe();
                }, child: _body(s)),
    );
  }

  Widget _body(AppState s) {
    final d = _d!;
    final prem = asBool(d['premium']);
    final plans = asMapList(d['plans']);
    final pays = asMapList(d['payments']);
    final until = parseTs(d['premium_until']);
    const perks = [
      [Icons.all_inclusive_rounded, 'Unlimited likes'],
      [Icons.visibility_rounded, 'See who liked you'],
      [Icons.person_search_rounded, 'See your visitors'],
      [Icons.chat_rounded, 'Message without matching'],
      [Icons.star_rounded, '5 Super Likes a day'],
      [Icons.bolt_rounded, 'Daily Boost'],
      [Icons.visibility_off_rounded, 'Incognito browsing'],
      [Icons.workspace_premium_rounded, 'Premium badge'],
    ];
    return ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 30), children: [
      ZCard(
        gradient: zNightGradient,
        padding: const EdgeInsets.all(24),
        child: Column(children: [
          const Icon(Icons.workspace_premium_rounded, color: Color(0xFFFBBF24), size: 52),
          const SizedBox(height: 10),
          const Text('ZAVENTRA Premium', style: TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w900)),
          const SizedBox(height: 6),
          Text(
            prem && until != null ? 'Active until ${until.day}/${until.month}/${until.year}. Extending adds time to your membership.' : 'Get noticed, see who likes you and connect without limits.',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.white.withValues(alpha: .85)),
          ),
          if (prem) ...[
            const SizedBox(height: 16),
            GradientButton(label: 'Boost me for 30 minutes', icon: Icons.bolt_rounded, gradient: zGoldGradient, loading: _boosting, onPressed: _boost),
          ],
        ]),
      ),
      GridView.count(
        crossAxisCount: 2,
        shrinkWrap: true,
        physics: const NeverScrollableScrollPhysics(),
        childAspectRatio: 3.2,
        mainAxisSpacing: 10,
        crossAxisSpacing: 10,
        children: perks
            .map((p) => Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12),
                  decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16), border: Border.all(color: ZColors.line)),
                  child: Row(children: [
                    Icon(p[0] as IconData, color: ZColors.gold, size: 22),
                    const SizedBox(width: 8),
                    Expanded(child: Text(p[1] as String, maxLines: 2, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13))),
                  ]),
                ))
            .toList(),
      ),
      const SizedBox(height: 18),
      ...plans.asMap().entries.map((e) {
        final p = e.value;
        final popular = plans.length > 1 && e.key == 1;
        final days = asInt(p['days']) ?? 30;
        final price = asDouble(p['price']) ?? 0;
        return Container(
          margin: const EdgeInsets.only(bottom: 14),
          padding: const EdgeInsets.all(20),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(24),
            border: Border.all(color: popular ? ZColors.brand : ZColors.line, width: popular ? 2 : 1.5),
          ),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Text(asStr(p['name']) ?? '', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w900)),
              const Spacer(),
              if (popular) const Pill('Best value', color: Colors.white, bg: ZColors.brand),
            ]),
            const SizedBox(height: 6),
            Text('${asStr(p['currency'])} ${price.toStringAsFixed(2)}', style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w900)),
            Text('$days days · ${asStr(p['currency'])} ${(price / days * 30).toStringAsFixed(2)} / month', style: const TextStyle(color: ZColors.muted)),
            const SizedBox(height: 14),
            GradientButton(
              label: prem ? 'Extend with ${asStr(p['name'])}' : 'Choose ${asStr(p['name'])}',
              gradient: popular ? zGradient : zGoldGradient,
              height: 50,
              onPressed: () => _pay(p),
            ),
          ]),
        );
      }),
      if (pays.isNotEmpty) ...[
        const SizedBox(height: 8),
        const SectionTitle('Your payments', icon: Icons.receipt_long_rounded),
        ...pays.map((p) {
          final st = asStr(p['status']) ?? 'pending';
          final color = st == 'approved' ? ZColors.ok : st == 'rejected' ? ZColors.red : ZColors.gold;
          return ZCard(
            padding: const EdgeInsets.all(14),
            margin: const EdgeInsets.only(bottom: 8),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('${asStr(p['plan']) ?? 'Plan'} · ${asStr(p['currency'])} ${(asDouble(p['amount']) ?? 0).toStringAsFixed(2)}', style: const TextStyle(fontWeight: FontWeight.w800)),
                  Text('${asStr(p['method']) ?? ''} · Ref ${asStr(p['reference']) ?? ''}', style: const TextStyle(color: ZColors.muted, fontSize: 12.5)),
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
