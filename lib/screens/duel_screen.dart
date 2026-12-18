import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/api.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import '../core/i18n.dart';

/// This or That duel: both people pick one side of 5 quick pairs, without seeing
/// each other's answers, then see how in sync they are. Returns the updated duel.
class DuelScreen extends StatefulWidget {
  final int id;
  final Member? other;
  const DuelScreen({super.key, required this.id, this.other});
  @override
  State<DuelScreen> createState() => _DuelScreenState();
}

class _DuelScreenState extends State<DuelScreen> {
  Map<String, dynamic>? _duel;
  Member? _other;
  List<String?> _picks = [];
  bool _loading = true;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _other = widget.other;
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('duel', {'id': widget.id});
      if (!mounted) return;
      setState(() {
        _duel = asMap(r['duel']);
        if (r['user'] != null) _other = Member.from(r['user']);
        _picks = List<String?>.filled(_pairs.length, null);
        _loading = false;
        _error = null;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() {
        _loading = false;
        _error = e.message;
      });
    }
  }

  List<List<String>> get _pairs => (_duel?['pairs'] is List ? _duel!['pairs'] as List : const [])
      .map((p) => (p is List ? p : const []).map((x) => x.toString()).toList())
      .where((p) => p.length == 2)
      .toList();

  String get _name => _other?.name ?? 'them';

  Future<void> _submit() async {
    if (_picks.any((p) => p == null)) {
      showSnack(context, tr('Pick one side for every question.'), error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      final r = await Api.post('duel/answer', {'id': widget.id, 'answers': _picks.join()});
      if (!mounted) return;
      HapticFeedback.mediumImpact();
      setState(() => _duel = asMap(r['duel']));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (!didPop) Navigator.of(context).pop(_duel);
      },
      child: Scaffold(
        appBar: AppBar(title: Text(tr('⚔️ This or That')), actions: [NotifBell()]),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? ErrorRetry(message: _error!, onRetry: _load)
                : _body(),
      ),
    );
  }

  Widget _body() {
    final d = _duel!;
    final mine = asStr(d['mine']);
    if (asBool(d['done'])) return _results(d);
    if (mine != null) return _waiting(mine);
    return _play();
  }

  Widget _play() {
    final pairs = _pairs;
    final answered = _picks.where((p) => p != null).length;
    return ListView(padding: const EdgeInsets.fromLTRB(18, 6, 18, 28), children: [
      Text(tr('Pick your side'), style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800, color: ZColors.ink)),
      const SizedBox(height: 4),
      Text(trf('Answer honestly — {0} can’t see your picks until you have both played.', [_name]), style: TextStyle(color: ZColors.muted, height: 1.35)),
      const SizedBox(height: 18),
      for (var i = 0; i < pairs.length; i++) ...[
        Text('${i + 1} of ${pairs.length}', style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w700, fontSize: 12.5)),
        const SizedBox(height: 8),
        Row(children: [
          Expanded(child: _option(pairs[i][0], _picks[i] == 'A', () => setState(() => _picks[i] = 'A'))),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Text('or', style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w700)),
          ),
          Expanded(child: _option(pairs[i][1], _picks[i] == 'B', () => setState(() => _picks[i] = 'B'))),
        ]),
        const SizedBox(height: 18),
      ],
      GradientButton(
        label: answered < pairs.length ? trf('{0} of {1} picked', [answered, pairs.length]) : tr('Lock in my answers'),
        icon: Icons.bolt_rounded,
        loading: _busy,
        onPressed: _submit,
      ),
    ]);
  }

  Widget _option(String text, bool selected, VoidCallback onTap) {
    return GestureDetector(
      onTap: () {
        HapticFeedback.selectionClick();
        onTap();
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        height: 70,
        alignment: Alignment.center,
        padding: const EdgeInsets.symmetric(horizontal: 10),
        decoration: BoxDecoration(
          gradient: selected ? zGradient : null,
          color: selected ? null : ZColors.card,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: selected ? Colors.transparent : ZColors.line, width: 1.5),
          boxShadow: selected ? zShadow(.12) : null,
        ),
        child: Text(text,
            textAlign: TextAlign.center,
            maxLines: 2,
            style: TextStyle(color: selected ? Colors.white : ZColors.ink, fontWeight: FontWeight.w800, fontSize: 15)),
      ),
    );
  }

  Widget _waiting(String mine) {
    final pairs = _pairs;
    return ListView(padding: const EdgeInsets.fromLTRB(18, 20, 18, 28), children: [
      const Center(child: Text('⏳', style: TextStyle(fontSize: 56))),
      const SizedBox(height: 10),
      Text(tr('Your answers are locked in!'), textAlign: TextAlign.center, style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: ZColors.ink)),
      const SizedBox(height: 6),
      Text(trf('We’ll let you know when {0} has played. Then you’ll both see how in sync you are.', [_name]),
          textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, height: 1.4)),
      const SizedBox(height: 22),
      for (var i = 0; i < pairs.length && i < mine.length; i++) _row(pairs[i], mine[i], null),
    ]);
  }

  Widget _results(Map<String, dynamic> d) {
    final pairs = _pairs;
    final mine = asStr(d['mine']) ?? '';
    final theirs = asStr(d['theirs']) ?? '';
    final sync = asInt(d['sync']) ?? 0;
    final verdict = sync >= 80
        ? tr('Soulmates in the making 💞')
        : sync >= 60
            ? tr('Great chemistry ✨')
            : sync >= 40
                ? tr('Opposites attract 😉')
                : tr('Plenty to talk about 😄');
    return ListView(padding: const EdgeInsets.fromLTRB(18, 10, 18, 28), children: [
      Container(
        padding: const EdgeInsets.symmetric(vertical: 26, horizontal: 18),
        decoration: BoxDecoration(gradient: zNightGradient, borderRadius: BorderRadius.circular(26)),
        child: Column(children: [
          Text('$sync%', style: const TextStyle(color: Colors.white, fontSize: 56, fontWeight: FontWeight.w900, letterSpacing: -1)),
          Text(tr('in sync'), style: TextStyle(color: Colors.white70, fontWeight: FontWeight.w700, fontSize: 15)),
          const SizedBox(height: 10),
          Text(verdict, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 18)),
        ]),
      ),
      const SizedBox(height: 20),
      Row(children: [
        Expanded(child: Text(tr('You'), textAlign: TextAlign.center, style: TextStyle(fontWeight: FontWeight.w800, color: ZColors.muted))),
        Expanded(child: Text(_other?.name ?? tr('Them'), textAlign: TextAlign.center, style: TextStyle(fontWeight: FontWeight.w800, color: ZColors.muted))),
      ]),
      const SizedBox(height: 8),
      for (var i = 0; i < pairs.length && i < mine.length && i < theirs.length; i++) _row(pairs[i], mine[i], theirs[i]),
      const SizedBox(height: 10),
      Text(tr('Talk about the ones you disagreed on — it’s the best conversation starter.'), textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted)),
    ]);
  }

  Widget _row(List<String> pair, String mine, String? theirs) {
    final same = theirs != null && theirs == mine;
    Widget cell(String pick) => Expanded(
          child: Container(
            margin: const EdgeInsets.symmetric(horizontal: 4),
            padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 8),
            decoration: BoxDecoration(
              color: same ? ZColors.soft : ZColors.card,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: same ? ZColors.brand.withValues(alpha: .5) : ZColors.line),
            ),
            child: Text(pick == 'A' ? pair[0] : pair[1], textAlign: TextAlign.center, style: TextStyle(fontWeight: FontWeight.w700, color: ZColors.ink)),
          ),
        );
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(children: [
        cell(mine),
        if (theirs != null) cell(theirs),
        if (theirs != null) Icon(same ? Icons.favorite_rounded : Icons.compare_arrows_rounded, color: same ? ZColors.brand : ZColors.muted, size: 20),
      ]),
    );
  }
}
