import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'premium_screen.dart';
import 'profile_screen.dart';
import 'safe_date_screen.dart';

class ChatScreen extends StatefulWidget {
  final int userId;
  final Member? preview;
  const ChatScreen({super.key, required this.userId, this.preview});
  @override
  State<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends State<ChatScreen> {
  final _input = TextEditingController();
  final List<Map<String, dynamic>> _msgs = [];
  Member? _other;
  GoldenHours? _golden;
  bool _loading = true;
  String? _error;
  bool _canMessage = true;
  bool _matched = false;
  bool _revealed = true;
  bool _sending = false;
  bool _showGolden = true;
  int _last = 0;
  int _seen = 0;
  String _status = '';
  bool _online = false;
  /// Free messages left (-1 = unlimited / Premium).
  int _left = -1;
  Timer? _poll;

  @override
  void initState() {
    super.initState();
    _other = widget.preview;
    _load();
  }

  @override
  void dispose() {
    _poll?.cancel();
    _input.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('messages', {'with': widget.userId});
      if (!mounted) return;
      setState(() {
        _other = Member.from(r['user']);
        _golden = r['golden_hours'] is Map ? GoldenHours.fromJson(asMap(r['golden_hours'])) : null;
        _canMessage = asBool(r['can_message']);
        _matched = asBool(r['matched']);
        _revealed = asBool(r['revealed']);
        _msgs
          ..clear()
          ..addAll(asMapList(r['messages']));
        _last = _msgs.isEmpty ? 0 : (asInt(_msgs.last['id']) ?? 0);
        _seen = asInt(r['seen']) ?? 0;
        _status = asStr(r['status']) ?? '';
        _online = asBool(r['online']);
        _left = asInt(r['messages_left']) ?? -1;
        _loading = false;
      });
      context.read<AppState>().setMessagesLeft(_left);
      context.read<AppState>().refreshCounts();
      _poll?.cancel();
      _poll = Timer.periodic(const Duration(seconds: 3), (_) => _refresh());
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _loading = false;
        });
      }
    }
  }

  Future<void> _refresh() async {
    try {
      final r = await Api.get('messages', {'with': widget.userId, 'after': _last});
      if (!mounted) return;
      final fresh = asMapList(r['messages']);
      setState(() {
        for (final m in fresh) {
          final id = asInt(m['id']) ?? 0;
          if (_msgs.every((x) => asInt(x['id']) != id)) _msgs.add(m);
          if (id > _last) _last = id;
        }
        _seen = asInt(r['seen']) ?? _seen;
        _status = asStr(r['status']) ?? _status;
        _online = asBool(r['online']);
      });
      if (fresh.isNotEmpty && !_revealed) _maybeReveal();
    } catch (_) {}
  }

  Future<void> _maybeReveal() async {
    final mine = _msgs.where((m) => asBool(m['mine'])).length;
    final theirs = _msgs.length - mine;
    if (mine >= 3 && theirs >= 3) {
      _poll?.cancel();
      await _load();
      if (mounted && _revealed) showSnack(context, '✨ Soul First unlocked — photos revealed!');
    }
  }

  Future<void> _send([String? text]) async {
    final body = (text ?? _input.text).trim();
    if (body.isEmpty || _sending) return;
    setState(() => _sending = true);
    _input.clear();
    try {
      final r = await Api.post('send', {'to': widget.userId, 'body': body});
      if (!mounted) return;
      final m = asMap(r['message']);
      setState(() {
        _msgs.add(m);
        _last = asInt(m['id']) ?? _last;
        _left = asInt(r['messages_left']) ?? _left;
      });
      context.read<AppState>().setMessagesLeft(_left);
      if (_left == 0) {
        showSnack(context, 'That was your last free message. Go Premium to keep chatting.');
      }
      if (!_revealed) _maybeReveal();
    } on ApiException catch (e) {
      if (!mounted) return;
      _input.text = body;
      if (e.code == 'limit') {
        if (e.status == 402) {
          setState(() => _left = 0);
          context.read<AppState>().setMessagesLeft(0);
        }
        showPremiumUpsell(context, e.message);
      } else {
        showSnack(context, e.message, error: true);
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  List<String> _icebreakers(Member o) {
    final list = <String>['Hi ${o.name}! How is your day going? 😊'];
    if (o.interests.isNotEmpty) list.add('I see you love ${o.interests.first.toLowerCase()} — what got you into it?');
    if (o.country.isNotEmpty) list.add('What’s one thing I must experience in ${o.country}?');
    list.add('What does your perfect weekend look like?');
    return list;
  }

  @override
  Widget build(BuildContext context) {
    final o = _other;
    return Scaffold(
      backgroundColor: const Color(0xFFFBF8FD),
      appBar: AppBar(
        backgroundColor: Colors.white,
        titleSpacing: 0,
        title: o == null
            ? const SizedBox()
            : InkWell(
                onTap: () => push(context, ProfileScreen(userId: o.id)),
                child: Row(children: [
                  ZAvatar(url: o.photo, name: o.name, seed: o.id, size: 40, online: _online),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Row(children: [
                        Flexible(child: Text(o.name, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800))),
                        if (o.verified) const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, color: ZColors.blue, size: 17)),
                      ]),
                      Text(_status, style: TextStyle(fontSize: 12.5, color: _online ? ZColors.ok : ZColors.muted, fontWeight: FontWeight.w600)),
                    ]),
                  ),
                ]),
              ),
        actions: [
          if (o != null)
            PopupMenuButton<String>(
              onSelected: (v) async {
                if (v == 'profile') push(context, ProfileScreen(userId: o.id));
                if (v == 'date') push(context, SafeDateFormScreen(withMember: o));
                if (v == 'report') showReportSheet(context, o.id, o.name);
                if (v == 'unmatch') {
                  await Api.post('unmatch', {'id': o.id});
                  if (mounted) Navigator.pop(context);
                }
                if (v == 'block') {
                  await Api.post('block', {'id': o.id});
                  if (!mounted) return;
                  showSnack(context, '${o.name} has been blocked.');
                  Navigator.pop(context);
                }
              },
              itemBuilder: (_) => [
                const PopupMenuItem(value: 'profile', child: Text('View profile')),
                const PopupMenuItem(value: 'date', child: Text('🛡 Plan a Safe Date')),
                if (_matched) const PopupMenuItem(value: 'unmatch', child: Text('Unmatch')),
                const PopupMenuItem(value: 'report', child: Text('Report')),
                const PopupMenuItem(value: 'block', child: Text('Block')),
              ],
            ),
        ],
      ),
      body: _loading
          ? const Loading()
          : _error != null
              ? ErrorRetry(message: _error!, onRetry: () {
                  setState(() {
                    _error = null;
                    _loading = true;
                  });
                  _load();
                })
              : Column(children: [
                  if (_golden != null && _showGolden && _golden!.diffHours != 0) _goldenBanner(_golden!, o!),
                  if (!_revealed) _soulBanner(o!),
                  Expanded(child: _list(o!)),
                  if (_canMessage && _msgs.isEmpty && _left != 0) _iceBar(o),
                  if (_canMessage && _left > 0) _freeLeftBar(),
                  !_canMessage
                      ? _locked(o)
                      : _left == 0
                          ? _upgradeBar(o)
                          : _composer(),
                ]),
    );
  }

  Widget _goldenBanner(GoldenHours g, Member o) => Container(
        margin: const EdgeInsets.fromLTRB(12, 10, 12, 0),
        padding: const EdgeInsets.fromLTRB(14, 10, 6, 10),
        decoration: BoxDecoration(color: const Color(0xFFFFF3DC), borderRadius: BorderRadius.circular(16)),
        child: Row(children: [
          const Text('☀️', style: TextStyle(fontSize: 20)),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              "It's ${g.theirTime} for ${o.name}. Golden Hours: ${g.rangesText} your time.",
              style: const TextStyle(color: Color(0xFF92400E), fontWeight: FontWeight.w600, fontSize: 13),
            ),
          ),
          IconButton(visualDensity: VisualDensity.compact, icon: const Icon(Icons.close, size: 18), onPressed: () => setState(() => _showGolden = false)),
        ]),
      );

  Widget _soulBanner(Member o) {
    final mine = _msgs.where((m) => asBool(m['mine'])).length.clamp(0, 3);
    final theirs = (_msgs.length - _msgs.where((m) => asBool(m['mine'])).length).clamp(0, 3);
    return Container(
      margin: const EdgeInsets.fromLTRB(12, 10, 12, 0),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(gradient: zNightGradient, borderRadius: BorderRadius.circular(16)),
      child: Row(children: [
        const Text('🔒', style: TextStyle(fontSize: 20)),
        const SizedBox(width: 10),
        Expanded(
          child: Text('Soul First: ${o.name}’s photos unlock after you both send 3 messages. You $mine/3 · ${o.name} $theirs/3',
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13)),
        ),
      ]),
    );
  }

  Widget _list(Member o) {
    if (_msgs.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(30),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            ZAvatar(url: o.photo, name: o.name, seed: o.id, size: 96, ring: true),
            const SizedBox(height: 14),
            Text(_matched ? 'You matched with ${o.name}!' : 'Say hello to ${o.name}', style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            const Text('Ask about something on their profile — it works better than “hi”.', textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted)),
            const SizedBox(height: 12),
            const Pill('🛡 Never send money or share bank details', color: Color(0xFF166534), bg: Color(0xFFE7F8EE)),
          ]),
        ),
      );
    }
    int lastMineIdx = -1;
    for (var i = _msgs.length - 1; i >= 0; i--) {
      if (asBool(_msgs[i]['mine'])) {
        lastMineIdx = i;
        break;
      }
    }
    return ListView.builder(
      reverse: true,
      padding: const EdgeInsets.fromLTRB(12, 12, 12, 8),
      itemCount: _msgs.length,
      itemBuilder: (_, rev) {
        final i = _msgs.length - 1 - rev;
        final m = _msgs[i];
        final mine = asBool(m['mine']);
        final flag = asStr(m['flag']);
        final seen = mine && i == lastMineIdx && (asInt(m['id']) ?? 0) <= _seen;
        return Align(
          alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * .78),
            child: Column(crossAxisAlignment: mine ? CrossAxisAlignment.end : CrossAxisAlignment.start, children: [
              Container(
                margin: const EdgeInsets.only(top: 6),
                padding: const EdgeInsets.symmetric(horizontal: 15, vertical: 10),
                decoration: BoxDecoration(
                  gradient: mine ? zGradient : null,
                  color: mine ? null : Colors.white,
                  border: mine ? null : Border.all(color: ZColors.line),
                  borderRadius: BorderRadius.only(
                    topLeft: const Radius.circular(20),
                    topRight: const Radius.circular(20),
                    bottomLeft: Radius.circular(mine ? 20 : 6),
                    bottomRight: Radius.circular(mine ? 6 : 20),
                  ),
                ),
                child: SelectableText(asStr(m['body']) ?? '', style: TextStyle(color: mine ? Colors.white : ZColors.ink, fontSize: 15.5, height: 1.35)),
              ),
              if (!mine && flag != null) _scamCard(flag),
              Padding(
                padding: const EdgeInsets.fromLTRB(6, 3, 6, 2),
                child: Text(seen ? '${clockTime(m['ts'])} · Seen ✓✓' : clockTime(m['ts']),
                    style: TextStyle(fontSize: 11, color: seen ? ZColors.violet : ZColors.muted, fontWeight: seen ? FontWeight.w700 : FontWeight.w500)),
              ),
            ]),
          ),
        );
      },
    );
  }

  Widget _scamCard(String flag) {
    final money = flag == 'money';
    return Container(
      margin: const EdgeInsets.only(top: 6),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(color: const Color(0xFFFFF7E6), border: Border.all(color: const Color(0xFFFDE2B0)), borderRadius: BorderRadius.circular(14)),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Icon(Icons.shield_rounded, color: Color(0xFFB45309), size: 20),
        const SizedBox(width: 8),
        Expanded(
          child: Text(
            money
                ? 'Scam Shield: this message mentions money, payments or crypto. Never send money to someone you have not met in person.'
                : 'Scam Shield: moving to another app or sharing contacts early is a common scam tactic. Stay here until you trust them.',
            style: const TextStyle(color: Color(0xFF92400E), fontSize: 12.5, height: 1.35),
          ),
        ),
      ]),
    );
  }

  Widget _iceBar(Member o) => SizedBox(
        height: 48,
        child: ListView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          children: _icebreakers(o)
              .map((t) => Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ActionChip(label: Text(t), onPressed: () => setState(() => _input.text = t)),
                  ))
              .toList(),
        ),
      );

  Widget _composer() => SafeArea(
        top: false,
        child: Container(
          padding: const EdgeInsets.fromLTRB(12, 8, 8, 8),
          decoration: const BoxDecoration(color: Colors.white, border: Border(top: BorderSide(color: ZColors.line))),
          child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Expanded(
              child: TextField(
                controller: _input,
                minLines: 1,
                maxLines: 5,
                maxLength: 2000,
                textCapitalization: TextCapitalization.sentences,
                decoration: InputDecoration(
                  hintText: 'Type a message…',
                  counterText: '',
                  contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(26), borderSide: const BorderSide(color: ZColors.line)),
                  enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(26), borderSide: const BorderSide(color: ZColors.line)),
                  focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(26), borderSide: const BorderSide(color: ZColors.brand, width: 1.6)),
                ),
              ),
            ),
            const SizedBox(width: 8),
            GestureDetector(
              onTap: () => _send(),
              child: Container(
                width: 50,
                height: 50,
                decoration: const BoxDecoration(gradient: zGradient, shape: BoxShape.circle),
                child: _sending
                    ? const Padding(padding: EdgeInsets.all(14), child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
                    : const Icon(Icons.send_rounded, color: Colors.white),
              ),
            ),
          ]),
        ),
      );

  Widget _freeLeftBar() => Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(16, 7, 8, 7),
        color: ZColors.soft,
        child: Row(children: [
          const Icon(Icons.mark_email_unread_outlined, size: 18, color: ZColors.brand),
          const SizedBox(width: 8),
          Expanded(
            child: Text('$_left free message${_left == 1 ? '' : 's'} left', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: ZColors.ink)),
          ),
          TextButton(
            style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
            onPressed: () => push(context, const PremiumScreen()).then((_) => _load()),
            child: const Text('Go unlimited'),
          ),
        ]),
      );

  Widget _upgradeBar(Member o) => SafeArea(
        top: false,
        child: Container(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
          decoration: const BoxDecoration(color: Colors.white, border: Border(top: BorderSide(color: ZColors.line))),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Row(children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(gradient: zGoldGradient, borderRadius: BorderRadius.circular(12)),
                child: const Icon(Icons.workspace_premium_rounded, color: Colors.white),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Text('Keep the conversation going', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
                  const SizedBox(height: 2),
                  Text('You’ve used your free messages. Subscribe for unlimited chats with ${o.name} and everyone else.',
                      style: const TextStyle(color: ZColors.muted, fontSize: 13, height: 1.3)),
                ]),
              ),
            ]),
            const SizedBox(height: 12),
            GradientButton(
              label: 'Unlock unlimited chats',
              icon: Icons.lock_open_rounded,
              gradient: zGoldGradient,
              height: 50,
              onPressed: () => push(context, const PremiumScreen()).then((_) => _load()),
            ),
          ]),
        ),
      );

  Widget _locked(Member o) => SafeArea(
        top: false,
        child: Container(
          padding: const EdgeInsets.all(16),
          color: const Color(0xFFFFFAF0),
          child: Row(children: [
            const Icon(Icons.lock_rounded, color: ZColors.gold),
            const SizedBox(width: 10),
            Expanded(child: Text('${o.name} only accepts messages from matches. Like their profile — if they like you back, you can chat.', style: const TextStyle(fontWeight: FontWeight.w600))),
            FilledButton(
              onPressed: () => push(context, ProfileScreen(userId: o.id)).then((_) => _load()),
              child: const Text('Profile'),
            ),
          ]),
        ),
      );
}
