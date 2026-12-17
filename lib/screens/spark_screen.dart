import 'package:flutter/material.dart';

import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'profile_screen.dart';

/// Daily Spark: one global question a day. Answer it to unlock everyone else's answers,
/// then reply to the answers that make you smile — a like with a message attached.
class SparkScreen extends StatefulWidget {
  const SparkScreen({super.key});
  @override
  State<SparkScreen> createState() => _SparkScreenState();
}

class _SparkScreenState extends State<SparkScreen> {
  Map<String, dynamic>? _data;
  List<Map<String, dynamic>> _answers = [];
  bool _loading = true;
  String? _error;
  bool _posting = false;
  bool _editing = false;
  int _page = 1;
  bool _more = false;
  final _answer = TextEditingController();

  @override
  void initState() {
    super.initState();
    _load();
  }

  bool? _wasLoggedIn;

  Future<void> _load() async {
    try {
      final r = await Api.get('spark', {'page': 1});
      if (!mounted) return;
      setState(() {
        _data = r;
        _answers = asMapList(r['answers']);
        _page = 1;
        _more = _answers.length >= 30;
        _loading = false;
        _error = null;
        _answer.text = asStr(r['my_answer']) ?? '';
      });
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _loading = false;
        });
      }
    }
  }

  Future<void> _loadMore() async {
    try {
      final r = await Api.get('spark', {'page': _page + 1});
      if (!mounted) return;
      final more = asMapList(r['answers']);
      setState(() {
        _page++;
        _answers.addAll(more);
        _more = more.length >= 30;
      });
    } catch (_) {}
  }

  Future<void> _submit() async {
    if (!requireAuth(context, 'Create a free account to share your answer and unlock everyone else’s.')) return;
    if (_answer.text.trim().length < 2) {
      showSnack(context, 'Write a short answer first.', error: true);
      return;
    }
    setState(() => _posting = true);
    try {
      final r = await Api.post('spark/answer', {'answer': _answer.text.trim()});
      if (!mounted) return;
      showSnack(context, r['message']?.toString() ?? 'Shared!');
      _editing = false;
      await _load();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _posting = false);
    }
  }

  Future<void> _reply(Map<String, dynamic> a) async {
    final m = Member.from(a['user']);
    final ctrl = TextEditingController();
    final note = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(20, 22, 20, 16 + MediaQuery.of(ctx).viewInsets.bottom),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Reply to ${m.name}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
          const SizedBox(height: 8),
          Text('“${asStr(a['answer']) ?? ''}”', style: const TextStyle(fontStyle: FontStyle.italic, color: ZColors.muted)),
          const SizedBox(height: 14),
          TextField(controller: ctrl, autofocus: true, maxLength: 200, maxLines: 3, decoration: const InputDecoration(hintText: 'Say something about their answer…')),
          const SizedBox(height: 8),
          GradientButton(label: 'Send reply & like', icon: Icons.bolt_rounded, onPressed: () => Navigator.pop(ctx, ctrl.text.trim())),
        ]),
      ),
    );
    if (note == null || note.isEmpty) return;
    try {
      final r = await Api.post('spark/react', {'answer_id': asInt(a['id']), 'note': note});
      if (!mounted) return;
      setState(() => a['liked'] = true);
      if (r['match'] == true) {
        showMatchDialog(context, Member.from(r['user']));
      } else {
        showSnack(context, 'Reply sent to ${m.name} ✨');
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'limit') {
        showPremiumUpsell(context, e.message);
      } else {
        showSnack(context, e.message, error: true);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final logged = context.watch<AppState>().loggedIn;
    if (_wasLoggedIn != null && _wasLoggedIn != logged) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load();
      });
    }
    _wasLoggedIn = logged;
    return Scaffold(
      appBar: AppBar(title: const Text('Daily Spark ✨')),
      body: _loading
          ? const Loading()
          : _error != null
              ? ErrorRetry(message: _error!, onRetry: _load)
              : RefreshIndicator(onRefresh: _load, child: _body()),
    );
  }

  Widget _body() {
    final d = _data!;
    final locked = asBool(d['locked']);
    final mine = asStr(d['my_answer']);
    final total = asInt(d['total']) ?? 0;
    return ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 30), children: [
      ZCard(
        gradient: zNightGradient,
        padding: const EdgeInsets.all(22),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            const Text("TODAY'S QUESTION", style: TextStyle(color: Colors.white70, fontWeight: FontWeight.w900, fontSize: 12, letterSpacing: 1.2)),
            const Spacer(),
            Pill('$total answered', color: Colors.white, bg: Colors.white.withValues(alpha: .15)),
          ]),
          const SizedBox(height: 12),
          Text(asStr(d['question']) ?? '', style: const TextStyle(color: Colors.white, fontSize: 24, fontWeight: FontWeight.w900, height: 1.25)),
          const SizedBox(height: 10),
          Text('Same question for everyone on Earth today. New one at midnight UTC.', style: TextStyle(color: Colors.white.withValues(alpha: .7), fontSize: 13)),
        ]),
      ),
      if (locked || _editing) ...[
        TextField(controller: _answer, maxLength: 300, maxLines: 4, minLines: 2, decoration: const InputDecoration(hintText: 'Your answer…')),
        const SizedBox(height: 6),
        GradientButton(label: locked ? 'Share my answer' : 'Update my answer', icon: Icons.bolt_rounded, loading: _posting, onPressed: _submit),
        if (locked) ...[
          const SizedBox(height: 18),
          ZCard(
            child: Row(children: [
              const Icon(Icons.lock_rounded, color: ZColors.brand, size: 30),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  total > 0 ? '$total ${total == 1 ? 'person has' : 'people have'} answered. Share yours to unlock their answers and reply to the ones you love.' : 'Be the first to answer today — others will see your answer when they unlock theirs.',
                  style: const TextStyle(fontWeight: FontWeight.w600, height: 1.4),
                ),
              ),
            ]),
          ),
        ],
      ] else ...[
        ZCard(
          child: Row(children: [
            const Text('💬', style: TextStyle(fontSize: 24)),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                const Text('Your Spark', style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w700, fontSize: 12.5)),
                Text(mine ?? '', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
              ]),
            ),
            IconButton(icon: const Icon(Icons.edit_outlined), onPressed: () => setState(() => _editing = true)),
          ]),
        ),
        if (_answers.isEmpty)
          const Padding(
            padding: EdgeInsets.only(top: 30),
            child: EmptyState(icon: Icons.bolt_rounded, title: 'You are early!', text: 'No one you can match with has answered yet. Check back later today.'),
          ),
        ..._answers.map(_answerCard),
        if (_more) TextButton(onPressed: _loadMore, child: const Text('Load more answers')),
      ],
    ]);
  }

  Widget _answerCard(Map<String, dynamic> a) {
    final m = Member.from(a['user']);
    final liked = asBool(a['liked']);
    return ZCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        InkWell(
          onTap: () => push(context, ProfileScreen(userId: m.id)),
          child: Row(children: [
            ZAvatar(url: m.photo, name: m.name, seed: m.id, size: 46, online: m.online),
            const SizedBox(width: 10),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Flexible(child: Text(m.nameAge, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5))),
                  if (m.verified) const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, color: ZColors.blue, size: 16)),
                ]),
                Text(m.place, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: ZColors.muted, fontSize: 12.5)),
              ]),
            ),
            if (m.match != null) Pill('🧬 ${m.match}%'),
          ]),
        ),
        const SizedBox(height: 12),
        Text('“${asStr(a['answer']) ?? ''}”', style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700, height: 1.35)),
        const SizedBox(height: 12),
        Row(children: [
          Text(timeAgo(a['ts']), style: const TextStyle(color: ZColors.muted, fontSize: 12)),
          const Spacer(),
          liked
              ? const Pill('Replied ✓', color: ZColors.ok, bg: Color(0xFFE7F8EE))
              : FilledButton.icon(onPressed: () => _reply(a), icon: const Icon(Icons.bolt_rounded, size: 18), label: const Text('Reply')),
        ]),
      ]),
    );
  }
}
