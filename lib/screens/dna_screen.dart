import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// Values DNA: 12 quick questions about how you live and love.
/// Everyone who answers gets a % values match on every profile.
class DnaScreen extends StatefulWidget {
  const DnaScreen({super.key});
  @override
  State<DnaScreen> createState() => _DnaScreenState();
}

class _DnaScreenState extends State<DnaScreen> {
  final _page = PageController();
  late List<int> _answers;
  int _i = 0;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    final s = context.read<AppState>();
    final n = s.dnaQuestions.length;
    final cur = asStr(s.user?['dna']) ?? '';
    _answers = List<int>.generate(n, (i) => i < cur.length ? (int.tryParse(cur[i]) ?? 0) : 0);
  }

  Future<void> _choose(int q, int a) async {
    setState(() => _answers[q] = a);
    await Future<void>.delayed(const Duration(milliseconds: 220));
    if (!mounted) return;
    if (q < _answers.length - 1) {
      _page.nextPage(duration: const Duration(milliseconds: 260), curve: Curves.easeOut);
    } else {
      _save();
    }
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    try {
      final r = await Api.post('me/dna', {'answers': _answers.join()});
      if (!mounted) return;
      context.read<AppState>().setUser(r['user']);
      showSnack(context, 'Your Values DNA is ready — match % now shows on profiles 🧬');
      Navigator.pop(context);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final qs = context.watch<AppState>().dnaQuestions;
    if (qs.isEmpty) {
      return Scaffold(appBar: AppBar(), body: ErrorRetry(message: 'Could not load the quiz.', onRetry: () => context.read<AppState>().loadConfig().then((_) => setState(() {}))));
    }
    if (_answers.length != qs.length) _answers = List<int>.filled(qs.length, 0);
    return Scaffold(
      appBar: AppBar(
        title: const Text('Values DNA 🧬'),
        actions: [TextButton(onPressed: _saving ? null : _save, child: const Text('Save', style: TextStyle(fontWeight: FontWeight.w800)))],
      ),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
          child: Column(children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(10),
              child: LinearProgressIndicator(value: (_i + 1) / qs.length, minHeight: 8, backgroundColor: ZColors.line, color: ZColors.brand),
            ),
            const SizedBox(height: 8),
            Text('Question ${_i + 1} of ${qs.length} · we match you on values, not just looks', style: const TextStyle(color: ZColors.muted, fontSize: 12.5)),
          ]),
        ),
        Expanded(
          child: PageView.builder(
            controller: _page,
            itemCount: qs.length,
            onPageChanged: (i) => setState(() => _i = i),
            itemBuilder: (_, q) {
              final opts = asStrList(qs[q]['a']);
              return ListView(padding: const EdgeInsets.all(20), children: [
                Text(asStr(qs[q]['q']) ?? '', style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w900, height: 1.2)),
                const SizedBox(height: 24),
                ...List.generate(opts.length, (a) {
                  final selected = _answers[q] == a + 1;
                  return Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(18),
                      onTap: () => _choose(q, a + 1),
                      child: AnimatedContainer(
                        duration: const Duration(milliseconds: 180),
                        padding: const EdgeInsets.all(18),
                        decoration: BoxDecoration(
                          gradient: selected ? zGradient : null,
                          color: selected ? null : Colors.white,
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(color: selected ? Colors.transparent : ZColors.line, width: 1.5),
                        ),
                        child: Row(children: [
                          Expanded(child: Text(opts[a], style: TextStyle(fontSize: 16.5, fontWeight: FontWeight.w700, color: selected ? Colors.white : ZColors.ink))),
                          if (selected) const Icon(Icons.check_circle, color: Colors.white),
                        ]),
                      ),
                    ),
                  );
                }),
                if (q > 0)
                  TextButton.icon(
                    onPressed: () => _page.previousPage(duration: const Duration(milliseconds: 260), curve: Curves.easeOut),
                    icon: const Icon(Icons.arrow_back),
                    label: const Text('Previous'),
                  ),
              ]);
            },
          ),
        ),
      ]),
    );
  }
}
