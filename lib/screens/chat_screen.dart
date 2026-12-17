import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../core/push.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'duel_screen.dart';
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
    Push.openChatWith = widget.userId;
    _load();
  }

  @override
  void dispose() {
    if (Push.openChatWith == widget.userId) Push.openChatWith = null;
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
      _poll = Timer.periodic(Duration(seconds: 3), (_) => _refresh());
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

  Future<void> _send([String? text, int? capsuleDays]) async {
    final body = (text ?? _input.text).trim();
    if (body.isEmpty || _sending) return;
    setState(() => _sending = true);
    _input.clear();
    try {
      final r = await Api.post('send', {'to': widget.userId, 'body': body, if (capsuleDays != null) 'capsule_days': capsuleDays});
      if (capsuleDays != null && mounted) showSnack(context, '⏳ Time capsule sealed! It opens in ${_period(capsuleDays)}.');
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


  String _period(int days) => days == 1
      ? '1 day'
      : days == 7
          ? '1 week'
          : days == 30
              ? '1 month'
              : days == 365
                  ? '1 year'
                  : '$days days';

  String _countdown(DateTime at) {
    final d = at.difference(DateTime.now());
    if (d.isNegative) return '';
    if (d.inDays > 0) return '${d.inDays}d ${d.inHours % 24}h';
    if (d.inHours > 0) return '${d.inHours}h ${d.inMinutes % 60}m';
    return '${d.inMinutes < 1 ? 1 : d.inMinutes}m';
  }

  /// The ＋ menu: Time Capsule and This or That duel.
  Future<void> _extras() async {
    final pick = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: ZColors.card,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 18, 12, 8),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 10),
              child: Text('Something special', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ZColors.ink)),
            ),
            ListTile(
              leading: const Text('⏳', style: TextStyle(fontSize: 28)),
              title: const Text('Time capsule', style: TextStyle(fontWeight: FontWeight.w800)),
              subtitle: const Text('Seal your message — it opens on a day you choose. No peeking!'),
              onTap: () => Navigator.pop(ctx, 'capsule'),
            ),
            ListTile(
              leading: const Text('⚔️', style: TextStyle(fontSize: 28)),
              title: const Text('This or That duel', style: TextStyle(fontWeight: FontWeight.w800)),
              subtitle: Text('5 quick picks each, then see how in sync you are with ${_other?.name ?? 'them'}.'),
              onTap: () => Navigator.pop(ctx, 'duel'),
            ),
          ]),
        ),
      ),
    );
    if (!mounted || pick == null) return;
    if (pick == 'capsule') await _capsule();
    if (pick == 'duel') await _startDuel();
  }

  Future<void> _capsule() async {
    if (_input.text.trim().isEmpty) {
      showSnack(context, 'Type your message first, then tap ＋ → Time capsule to seal it.');
      return;
    }
    final days = await showModalBottomSheet<int>(
      context: context,
      backgroundColor: ZColors.card,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 18, 12, 8),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 4),
              child: Text('⏳ When should it open?', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ZColors.ink)),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
              child: Text('${_other?.name ?? 'They'} will see a sealed capsule with a countdown until then.', style: TextStyle(color: ZColors.muted)),
            ),
            for (final d in const [1, 3, 7, 30, 365])
              ListTile(
                leading: Icon(Icons.lock_clock_rounded, color: ZColors.violet),
                title: Text('In ${_period(d)}', style: const TextStyle(fontWeight: FontWeight.w700)),
                subtitle: Text(DateFormat('EEEE, d MMMM y').format(DateTime.now().add(Duration(days: d)))),
                onTap: () => Navigator.pop(ctx, d),
              ),
          ]),
        ),
      ),
    );
    if (days != null && mounted) await _send(null, days);
  }

  Future<void> _startDuel() async {
    try {
      final r = await Api.post('duel/start', {'to': widget.userId});
      if (!mounted) return;
      final m = asMap(r['message']);
      setState(() {
        _msgs.add(m);
        _last = asInt(m['id']) ?? _last;
        _left = asInt(r['messages_left']) ?? _left;
      });
      context.read<AppState>().setMessagesLeft(_left);
      await _openDuel(m);
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'limit') {
        showPremiumUpsell(context, e.message);
      } else {
        showSnack(context, e.message, error: true);
      }
    }
  }

  Future<void> _openDuel(Map<String, dynamic> m) async {
    final id = asInt(asMap(m['duel'])['id']);
    if (id == null) return;
    final r = await push<Map<String, dynamic>>(context, DuelScreen(id: id, other: _other));
    if (r != null && mounted) setState(() => m['duel'] = r);
  }

  Widget _duelCard(Map<String, dynamic> m, bool mine) {
    final d = asMap(m['duel']);
    final done = asBool(d['done']);
    final myAnswer = asStr(d['mine']);
    final name = _other?.name ?? 'They';
    final status = done
        ? '${asInt(d['sync']) ?? 0}% in sync'
        : myAnswer == null
            ? (mine ? 'Your turn to play' : '$name challenged you!')
            : 'Waiting for $name to play…';
    final action = done ? 'See results' : (myAnswer == null ? 'Play now' : 'View');
    return Container(
      width: 260,
      margin: const EdgeInsets.only(top: 8, bottom: 2),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(gradient: zNightGradient, borderRadius: BorderRadius.circular(22)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Row(children: [
          Text('⚔️', style: TextStyle(fontSize: 22)),
          SizedBox(width: 8),
          Text('This or That', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 16.5)),
        ]),
        const SizedBox(height: 6),
        Text(status, style: const TextStyle(color: Colors.white70, fontWeight: FontWeight.w600)),
        const SizedBox(height: 12),
        SizedBox(
          width: double.infinity,
          child: FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: ZColors.brand, padding: const EdgeInsets.symmetric(vertical: 11)),
            onPressed: () => _openDuel(m),
            child: Text(action),
          ),
        ),
      ]),
    );
  }

  Widget _sealedCard(Map<String, dynamic> m) {
    final at = DateTime.tryParse(asStr(m['unlock_at']) ?? '')?.toLocal();
    final left = at == null ? '' : _countdown(at);
    return Container(
      width: 250,
      margin: const EdgeInsets.only(top: 8, bottom: 2),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(22), border: Border.all(color: ZColors.violet.withValues(alpha: .4), width: 1.5)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Text('⏳', style: TextStyle(fontSize: 24)),
          const SizedBox(width: 8),
          Expanded(child: Text('Time capsule from ${_other?.name ?? 'them'}', style: TextStyle(fontWeight: FontWeight.w800, color: ZColors.ink))),
        ]),
        const SizedBox(height: 8),
        Text(at == null ? 'Sealed' : 'Sealed until ${DateFormat('EEE d MMM, HH:mm').format(at)}', style: TextStyle(color: ZColors.muted, fontSize: 13)),
        const SizedBox(height: 4),
        Text(left.isEmpty ? 'Opening now…' : 'Opens in $left', style: const TextStyle(color: ZColors.violet, fontWeight: FontWeight.w900, fontSize: 16)),
        if (left.isEmpty)
          TextButton(onPressed: () => _load(), child: const Text('Open it')),
      ]),
    );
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
      backgroundColor: ZColors.bg,
      appBar: AppBar(
        backgroundColor: ZColors.card,
        titleSpacing: 0,
        title: o == null
            ? SizedBox()
            : InkWell(
                onTap: () => push(context, ProfileScreen(userId: o.id)),
                child: Row(children: [
                  ZAvatar(url: o.photo, name: o.name, seed: o.id, size: 40, online: _online),
                  SizedBox(width: 10),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Row(children: [
                        Flexible(child: Text(o.name, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800))),
                        if (o.verified) Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, color: ZColors.blue, size: 17)),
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
                PopupMenuItem(value: 'profile', child: Text('View profile')),
                PopupMenuItem(value: 'date', child: Text('🛡 Plan a Safe Date')),
                if (_matched) PopupMenuItem(value: 'unmatch', child: Text('Unmatch')),
                PopupMenuItem(value: 'report', child: Text('Report')),
                PopupMenuItem(value: 'block', child: Text('Block')),
              ],
            ),
        ],
      ),
      body: _loading
          ? Loading()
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
        margin: EdgeInsets.fromLTRB(12, 10, 12, 0),
        padding: EdgeInsets.fromLTRB(14, 10, 6, 10),
        decoration: BoxDecoration(color: ZColors.tint(Color(0xFFFFF3DC)), borderRadius: BorderRadius.circular(16)),
        child: Row(children: [
          Text('☀️', style: TextStyle(fontSize: 20)),
          SizedBox(width: 10),
          Expanded(
            child: Text(
              "It's ${g.theirTime} for ${o.name}. Golden Hours: ${g.rangesText} your time.",
              style: TextStyle(color: ZColors.amberText, fontWeight: FontWeight.w600, fontSize: 13),
            ),
          ),
          IconButton(visualDensity: VisualDensity.compact, icon: Icon(Icons.close, size: 18), onPressed: () => setState(() => _showGolden = false)),
        ]),
      );

  Widget _soulBanner(Member o) {
    final mine = _msgs.where((m) => asBool(m['mine'])).length.clamp(0, 3);
    final theirs = (_msgs.length - _msgs.where((m) => asBool(m['mine'])).length).clamp(0, 3);
    return Container(
      margin: EdgeInsets.fromLTRB(12, 10, 12, 0),
      padding: EdgeInsets.all(12),
      decoration: BoxDecoration(gradient: zNightGradient, borderRadius: BorderRadius.circular(16)),
      child: Row(children: [
        Text('🔒', style: TextStyle(fontSize: 20)),
        SizedBox(width: 10),
        Expanded(
          child: Text('Soul First: ${o.name}’s photos unlock after you both send 3 messages. You $mine/3 · ${o.name} $theirs/3',
              style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13)),
        ),
      ]),
    );
  }

  Widget _list(Member o) {
    if (_msgs.isEmpty) {
      return Center(
        child: Padding(
          padding: EdgeInsets.all(30),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            ZAvatar(url: o.photo, name: o.name, seed: o.id, size: 96, ring: true),
            SizedBox(height: 14),
            Text(_matched ? 'You matched with ${o.name}!' : 'Say hello to ${o.name}', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
            SizedBox(height: 6),
            Text('Ask about something on their profile — it works better than “hi”.', textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted)),
            SizedBox(height: 12),
            Pill('🛡 Never send money or share bank details', color: ZColors.greenText, bg: ZColors.tint(Color(0xFFE7F8EE))),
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
      padding: EdgeInsets.fromLTRB(12, 12, 12, 8),
      itemCount: _msgs.length,
      itemBuilder: (_, rev) {
        final i = _msgs.length - 1 - rev;
        final m = _msgs[i];
        final mine = asBool(m['mine']);
        final flag = asStr(m['flag']);
        final seen = mine && i == lastMineIdx && (asInt(m['id']) ?? 0) <= _seen;
        if (asStr(m['kind']) == 'duel' && m['duel'] != null) {
          return Align(alignment: mine ? Alignment.centerRight : Alignment.centerLeft, child: _duelCard(m, mine));
        }
        if (asBool(m['sealed'])) {
          return Align(alignment: Alignment.centerLeft, child: _sealedCard(m));
        }
        final capsuleAt = DateTime.tryParse(asStr(m['unlock_at']) ?? '')?.toLocal();
        return Align(
          alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * .78),
            child: Column(crossAxisAlignment: mine ? CrossAxisAlignment.end : CrossAxisAlignment.start, children: [
              Container(
                margin: EdgeInsets.only(top: 6),
                padding: EdgeInsets.symmetric(horizontal: 15, vertical: 10),
                decoration: BoxDecoration(
                  gradient: mine ? zGradient : null,
                  color: mine ? null : ZColors.card,
                  border: mine ? null : Border.all(color: ZColors.line),
                  borderRadius: BorderRadius.only(
                    topLeft: Radius.circular(20),
                    topRight: Radius.circular(20),
                    bottomLeft: Radius.circular(mine ? 20 : 6),
                    bottomRight: Radius.circular(mine ? 6 : 20),
                  ),
                ),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                  if (capsuleAt != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 4),
                      child: Text(
                          capsuleAt.isAfter(DateTime.now()) ? '⏳ Time capsule · opens ${DateFormat('MMM d, HH:mm').format(capsuleAt)}' : '⏳ Time capsule · opened',
                          style: TextStyle(color: mine ? Colors.white70 : ZColors.violet, fontSize: 11.5, fontWeight: FontWeight.w800)),
                    ),
                  SelectableText(asStr(m['body']) ?? '', style: TextStyle(color: mine ? Colors.white : ZColors.ink, fontSize: 15.5, height: 1.35)),
                ]),
              ),
              if (!mine && flag != null) _scamCard(flag),
              Padding(
                padding: EdgeInsets.fromLTRB(6, 3, 6, 2),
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
      margin: EdgeInsets.only(top: 6),
      padding: EdgeInsets.all(10),
      decoration: BoxDecoration(color: ZColors.tint(Color(0xFFFFF7E6)), border: Border.all(color: ZColors.tint(Color(0xFFFDE2B0))), borderRadius: BorderRadius.circular(14)),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Icon(Icons.shield_rounded, color: ZColors.amberText, size: 20),
        SizedBox(width: 8),
        Expanded(
          child: Text(
            money
                ? 'Scam Shield: this message mentions money, payments or crypto. Never send money to someone you have not met in person.'
                : 'Scam Shield: moving to another app or sharing contacts early is a common scam tactic. Stay here until you trust them.',
            style: TextStyle(color: ZColors.amberText, fontSize: 12.5, height: 1.35),
          ),
        ),
      ]),
    );
  }

  Widget _iceBar(Member o) => SizedBox(
        height: 48,
        child: ListView(
          scrollDirection: Axis.horizontal,
          padding: EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          children: _icebreakers(o)
              .map((t) => Padding(
                    padding: EdgeInsets.only(right: 8),
                    child: ActionChip(label: Text(t), onPressed: () => setState(() => _input.text = t)),
                  ))
              .toList(),
        ),
      );

  Widget _composer() => SafeArea(
        top: false,
        child: Container(
          padding: EdgeInsets.fromLTRB(12, 8, 8, 8),
          decoration: BoxDecoration(color: ZColors.card, border: Border(top: BorderSide(color: ZColors.line))),
          child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Padding(
              padding: const EdgeInsets.only(bottom: 3),
              child: IconButton(
                tooltip: 'Time capsule & duel',
                onPressed: _extras,
                icon: Icon(Icons.add_circle_outline_rounded, color: ZColors.brand, size: 30),
              ),
            ),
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
                  contentPadding: EdgeInsets.symmetric(horizontal: 18, vertical: 12),
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(26), borderSide: BorderSide(color: ZColors.line)),
                  enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(26), borderSide: BorderSide(color: ZColors.line)),
                  focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(26), borderSide: BorderSide(color: ZColors.brand, width: 1.6)),
                ),
              ),
            ),
            SizedBox(width: 8),
            GestureDetector(
              onTap: () => _send(),
              child: Container(
                width: 50,
                height: 50,
                decoration: BoxDecoration(gradient: zGradient, shape: BoxShape.circle),
                child: _sending
                    ? Padding(padding: EdgeInsets.all(14), child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
                    : Icon(Icons.send_rounded, color: Colors.white),
              ),
            ),
          ]),
        ),
      );

  Widget _freeLeftBar() => Container(
        width: double.infinity,
        padding: EdgeInsets.fromLTRB(16, 7, 8, 7),
        color: ZColors.soft,
        child: Row(children: [
          Icon(Icons.mark_email_unread_outlined, size: 18, color: ZColors.brand),
          SizedBox(width: 8),
          Expanded(
            child: Text('$_left free message${_left == 1 ? '' : 's'} left', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: ZColors.ink)),
          ),
          TextButton(
            style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
            onPressed: () => push(context, PremiumScreen()).then((_) => _load()),
            child: Text('Go unlimited'),
          ),
        ]),
      );

  Widget _upgradeBar(Member o) => SafeArea(
        top: false,
        child: Container(
          padding: EdgeInsets.fromLTRB(16, 14, 16, 14),
          decoration: BoxDecoration(color: ZColors.card, border: Border(top: BorderSide(color: ZColors.line))),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Row(children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(gradient: zGoldGradient, borderRadius: BorderRadius.circular(12)),
                child: Icon(Icons.workspace_premium_rounded, color: Colors.white),
              ),
              SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('Keep the conversation going', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
                  SizedBox(height: 2),
                  Text('You’ve used your free messages. Subscribe for unlimited chats with ${o.name} and everyone else.',
                      style: TextStyle(color: ZColors.muted, fontSize: 13, height: 1.3)),
                ]),
              ),
            ]),
            SizedBox(height: 12),
            GradientButton(
              label: 'Unlock unlimited chats',
              icon: Icons.lock_open_rounded,
              gradient: zGoldGradient,
              height: 50,
              onPressed: () => push(context, PremiumScreen()).then((_) => _load()),
            ),
          ]),
        ),
      );

  Widget _locked(Member o) => SafeArea(
        top: false,
        child: Container(
          padding: EdgeInsets.all(16),
          color: ZColors.tint(Color(0xFFFFFAF0)),
          child: Row(children: [
            Icon(Icons.lock_rounded, color: ZColors.gold),
            SizedBox(width: 10),
            Expanded(child: Text('${o.name} only accepts messages from matches. Like their profile — if they like you back, you can chat.', style: TextStyle(fontWeight: FontWeight.w600))),
            FilledButton(
              onPressed: () => push(context, ProfileScreen(userId: o.id)).then((_) => _load()),
              child: Text('Profile'),
            ),
          ]),
        ),
      );
}
