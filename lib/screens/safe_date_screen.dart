import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:share_plus/share_plus.dart';

import '../core/api.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

String _planText(String withName, String place, DateTime when, String? contactName) {
  final t = DateFormat('EEEE d MMMM, HH:mm').format(when);
  final hello = (contactName != null && contactName.isNotEmpty) ? 'Hi $contactName! ' : '';
  final checkBy = DateFormat('HH:mm').format(when.add(const Duration(hours: 3)));
  return '${hello}I’m going on a date with $withName (met on ZAVENTRA).\n📍 $place\n🕒 $t\nIf you don’t hear from me by $checkBy, please call me. 💛';
}

/// Safe Date: plan your date, share it with someone you trust in one tap,
/// then check in when you are home safe.
class SafeDatesScreen extends StatefulWidget {
  const SafeDatesScreen({super.key});
  @override
  State<SafeDatesScreen> createState() => _SafeDatesScreenState();
}

class _SafeDatesScreenState extends State<SafeDatesScreen> {
  List<Map<String, dynamic>>? _dates;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('dates');
      if (mounted) setState(() => _dates = asMapList(r['dates']));
    } catch (_) {
      if (mounted) setState(() => _dates = []);
    }
  }

  Future<void> _checkIn(Map<String, dynamic> d) async {
    try {
      final r = await Api.post('dates/checkin', {'id': asInt(d['id'])});
      if (!mounted) return;
      showSnack(context, r['message']?.toString() ?? 'Checked in');
      final name = asStr(d['contact_name']);
      await SharePlus.instance.share(ShareParams(text: '${name != null ? 'Hi $name! ' : ''}I’m home safe after my date 💚 — sent from ZAVENTRA Safe Date'));
      _load();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = _dates;
    return Scaffold(
      appBar: AppBar(title: const Text('Safe Date 🛡')),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: ZColors.brand,
        foregroundColor: Colors.white,
        onPressed: () => push(context, const SafeDateFormScreen()).then((_) => _load()),
        icon: const Icon(Icons.add),
        label: const Text('Plan a date'),
      ),
      body: l == null
          ? const Loading()
          : ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 100), children: [
              ZCard(
                color: const Color(0xFFE7F8EE),
                child: const Text(
                  'Meeting someone new? Save where and when, share it with a friend or family member in one tap, and check in when you are home. First dates should always be in a public place.',
                  style: TextStyle(color: Color(0xFF166534), fontWeight: FontWeight.w600, height: 1.4),
                ),
              ),
              if (l.isEmpty) const Padding(padding: EdgeInsets.only(top: 40), child: EmptyState(icon: Icons.shield_moon_outlined, title: 'No date plans yet', text: 'Tap “Plan a date” before your next meet-up.')),
              ...l.map((d) {
                final when = parseTs(d['starts_at']);
                final safe = asStr(d['status']) == 'safe';
                return ZCard(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Row(children: [
                      Expanded(child: Text('Date with ${asStr(d['with_name']) ?? 'someone'}', style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 17))),
                      safe ? const Pill('Home safe ✓', color: ZColors.ok, bg: Color(0xFFE7F8EE)) : const Pill('Planned', color: Color(0xFFB45309), bg: Color(0xFFFFF3DC)),
                    ]),
                    const SizedBox(height: 8),
                    Text('📍 ${asStr(d['place']) ?? ''}'),
                    if (when != null) Text('🕒 ${DateFormat('EEE d MMM, HH:mm').format(when)}'),
                    if (asStr(d['contact_name']) != null) Text('👤 Trusted contact: ${asStr(d['contact_name'])} ${asStr(d['contact_phone']) ?? ''}'),
                    const SizedBox(height: 12),
                    Row(children: [
                      if (when != null)
                        OutlinedButton.icon(
                          onPressed: () => SharePlus.instance.share(ShareParams(text: _planText(asStr(d['with_name']) ?? 'someone', asStr(d['place']) ?? '', when, asStr(d['contact_name'])))),
                          icon: const Icon(Icons.share_outlined, size: 18),
                          label: const Text('Share'),
                        ),
                      const SizedBox(width: 8),
                      if (!safe) Expanded(child: FilledButton.icon(onPressed: () => _checkIn(d), icon: const Icon(Icons.home_rounded, size: 18), label: const Text("I'm home safe"))),
                      if (safe) const Spacer(),
                      IconButton(
                        icon: const Icon(Icons.delete_outline),
                        onPressed: () async {
                          await Api.post('dates/delete', {'id': asInt(d['id'])});
                          _load();
                        },
                      ),
                    ]),
                  ]),
                );
              }),
            ]),
    );
  }
}

class SafeDateFormScreen extends StatefulWidget {
  final Member? withMember;
  const SafeDateFormScreen({super.key, this.withMember});
  @override
  State<SafeDateFormScreen> createState() => _SafeDateFormScreenState();
}

class _SafeDateFormScreenState extends State<SafeDateFormScreen> {
  final _with = TextEditingController();
  final _place = TextEditingController();
  final _contact = TextEditingController();
  final _phone = TextEditingController();
  DateTime _when = DateTime.now().add(const Duration(days: 1));
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _with.text = widget.withMember?.name ?? '';
    _when = DateTime(_when.year, _when.month, _when.day, 19, 0);
  }

  Future<void> _pickWhen() async {
    final d = await showDatePicker(context: context, initialDate: _when, firstDate: DateTime.now().subtract(const Duration(days: 1)), lastDate: DateTime.now().add(const Duration(days: 365)));
    if (d == null || !mounted) return;
    final t = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(_when));
    if (t == null) return;
    setState(() => _when = DateTime(d.year, d.month, d.day, t.hour, t.minute));
  }

  Future<void> _save() async {
    if (_place.text.trim().length < 2 || _with.text.trim().isEmpty) {
      showSnack(context, 'Add who you are meeting and where.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await Api.post('dates/create', {
        'with_id': widget.withMember?.id ?? 0,
        'with_name': _with.text.trim(),
        'place': _place.text.trim(),
        'starts_at': _when.toUtc().toIso8601String(),
        'contact_name': _contact.text.trim(),
        'contact_phone': _phone.text.trim(),
      });
      if (!mounted) return;
      await SharePlus.instance.share(ShareParams(text: _planText(_with.text.trim(), _place.text.trim(), _when, _contact.text.trim())));
      if (mounted) Navigator.pop(context);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Plan a Safe Date')),
      body: ListView(padding: const EdgeInsets.all(18), children: [
        TextField(controller: _with, enabled: widget.withMember == null, decoration: const InputDecoration(labelText: 'Who are you meeting?', prefixIcon: Icon(Icons.person_outline))),
        const SizedBox(height: 12),
        TextField(controller: _place, decoration: const InputDecoration(labelText: 'Where? (a public place)', prefixIcon: Icon(Icons.place_outlined))),
        const SizedBox(height: 12),
        InkWell(
          onTap: _pickWhen,
          borderRadius: BorderRadius.circular(16),
          child: InputDecorator(
            decoration: const InputDecoration(labelText: 'When?', prefixIcon: Icon(Icons.schedule)),
            child: Text(DateFormat('EEE d MMM yyyy, HH:mm').format(_when)),
          ),
        ),
        const SizedBox(height: 20),
        const Text('Trusted contact', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
        const SizedBox(height: 4),
        const Text('A friend or family member who should know your plans.', style: TextStyle(color: ZColors.muted)),
        const SizedBox(height: 12),
        TextField(controller: _contact, decoration: const InputDecoration(labelText: 'Their name', prefixIcon: Icon(Icons.favorite_outline))),
        const SizedBox(height: 12),
        TextField(controller: _phone, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Their phone (optional)', prefixIcon: Icon(Icons.phone_outlined))),
        const SizedBox(height: 24),
        GradientButton(label: 'Save & share with my contact', icon: Icons.ios_share_rounded, loading: _busy, onPressed: _save),
      ]),
    );
  }
}
