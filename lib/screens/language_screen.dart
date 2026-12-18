import 'package:flutter/material.dart';

import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/i18n.dart';
import '../core/monitor.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// Pick the app language. Shown once on first launch (English is the default) and from Settings.
class LanguageScreen extends StatefulWidget {
  /// First launch: no back button, and [onDone] is called after choosing.
  final VoidCallback? onDone;
  const LanguageScreen({super.key, this.onDone});
  @override
  State<LanguageScreen> createState() => _LanguageScreenState();
}

class _LanguageScreenState extends State<LanguageScreen> {
  final _q = TextEditingController();
  late String _sel = I18n.chosen ? I18n.lang : 'en';
  bool _busy = false;
  double? _progress;

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  List<List<String>> get _list {
    final dev = I18n.deviceLang;
    final all = List<List<String>>.from(kLanguages);
    // English first, then the phone's language, then A–Z by English name.
    final first = all.where((l) => l[0] == 'en').toList();
    final device = all.where((l) => l[0] == dev && dev != 'en').toList();
    final rest = all.where((l) => l[0] != 'en' && l[0] != dev).toList()..sort((a, b) => a[1].compareTo(b[1]));
    final q = _q.text.trim().toLowerCase();
    final out = [...first, ...device, ...rest];
    if (q.isEmpty) return out;
    return out.where((l) => l[1].toLowerCase().contains(q) || l[2].toLowerCase().contains(q) || l[0].toLowerCase() == q).toList();
  }

  Future<void> _apply() async {
    setState(() {
      _busy = true;
      _progress = null;
    });
    try {
      await I18n.setLang(_sel, onProgress: (p) {
        if (mounted) setState(() => _progress = p);
      });
      Monitor.event('language_set', {'lang': _sel});
      if (!mounted) return;
      await context.read<AppState>().loadConfig();
      if (!mounted) return;
      rebuildWholeApp();
      if (widget.onDone != null) {
        widget.onDone!();
      } else {
        Navigator.pop(context, true);
      }
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final list = _list;
    final dev = I18n.deviceLang;
    return Scaffold(
      appBar: AppBar(
        automaticallyImplyLeading: widget.onDone == null,
        title: Text(widget.onDone == null ? tr('Language') : '🌍  ${tr('Choose your language')}'),
      ),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 10),
          child: TextField(
            controller: _q,
            onChanged: (_) => setState(() {}),
            decoration: InputDecoration(prefixIcon: const Icon(Icons.search), hintText: tr('Search languages')),
          ),
        ),
        Expanded(
          child: ListView.builder(
            itemCount: list.length,
            itemBuilder: (_, i) {
              final l = list[i];
              final on = l[0] == _sel;
              return ListTile(
                onTap: _busy ? null : () => setState(() => _sel = l[0]),
                leading: CircleAvatar(
                  backgroundColor: on ? ZColors.brand : ZColors.soft,
                  child: Text(l[0].substring(0, 2).toUpperCase(), style: TextStyle(color: on ? Colors.white : ZColors.ink, fontWeight: FontWeight.w800, fontSize: 13)),
                ),
                title: Text(l[2], style: const TextStyle(fontWeight: FontWeight.w700)),
                subtitle: Text(l[0] == dev && dev != 'en' ? '${l[1]} · ${tr('Phone language')}' : l[1], style: TextStyle(color: ZColors.muted)),
                trailing: on ? const Icon(Icons.check_circle_rounded, color: ZColors.brand) : null,
              );
            },
          ),
        ),
        SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              if (_busy && _sel != 'en')
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Column(children: [
                    LinearProgressIndicator(value: _progress, borderRadius: BorderRadius.circular(8)),
                    const SizedBox(height: 6),
                    Text('${tr('Preparing')} ${I18n.nameOf(_sel)}…', style: TextStyle(color: ZColors.muted, fontSize: 13)),
                  ]),
                ),
              GradientButton(
                label: _busy ? tr('Please wait…') : tr('Continue'),
                icon: Icons.arrow_forward_rounded,
                onPressed: _busy ? null : _apply,
              ),
            ]),
          ),
        ),
      ]),
    );
  }
}
