import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/realtime.dart';
import '../core/calls.dart';
import '../core/monitor.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../core/push.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'duel_screen.dart';
import 'premium_screen.dart';
import 'profile_screen.dart';
import 'safe_date_screen.dart';
import '../core/i18n.dart';

class ChatScreen extends StatefulWidget {
  final int userId;
  final Member? preview;
  const ChatScreen({super.key, required this.userId, this.preview});
  @override
  State<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends State<ChatScreen> {
  final _input = TextEditingController();
  Map<String, dynamic>? _replyTo; // message being answered (shown above the box)
  static const _emojis = ['❤️', '😂', '😮', '😢', '👍', '🔥', '😍'];
  final List<Map<String, dynamic>> _msgs = [];
  Member? _other;
  GoldenHours? _golden;
  bool _loading = true;
  String? _error;
  bool _canMessage = true;
  bool _matched = false;
  bool _revealed = true;
  String _goodbye = ''; // 'me' / 'them' when the chat ended with a kind goodbye
  bool _sending = false;
  bool _showGolden = true;
  int _last = 0;
  int _seen = 0;
  String _status = '';
  bool _online = false;
  /// Free messages left (-1 = unlimited / Premium).
  int _left = -1;
  Timer? _poll;

  // Older messages load in pages of 50 while scrolling up.
  final _scroll = ScrollController();
  bool _hasOlder = false;
  bool _loadingOlder = false;

  // Polling adapts: fast while the conversation is active, slower when quiet, paused in the background.
  DateTime _lastActivity = DateTime.now();
  AppLifecycleListener? _life;
  bool _paused = false;

  StreamSubscription<Set<String>>? _rt; // live updates

  @override
  void initState() {
    super.initState();
    _rt = onRealtime({'message', 'read', 'matches', 'msgedit'}, () {
      if (mounted) _refresh(edits: true);
    });
    _other = widget.preview;
    Push.openChatWith = widget.userId;
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 300) _loadOlder();
    });
    _life = AppLifecycleListener(
      onPause: () => _paused = true,
      onResume: () {
        _paused = false;
        _lastActivity = DateTime.now();
        _refresh();
      },
    );
    _load();
  }

  Duration get _pollEvery {
    final idle = DateTime.now().difference(_lastActivity).inSeconds;
    // Live updates bring new messages at once; this slower check also keeps 'online' and typing state fresh.
    return Duration(milliseconds: idle < 90 ? 6000 : (idle < 300 ? 12000 : 25000));
  }

  void _schedule() {
    _poll?.cancel();
    _poll = Timer(_pollEvery, () async {
      if (!_paused) await _refresh();
      if (mounted) _schedule();
    });
  }

  Future<void> _loadOlder() async {
    if (!_hasOlder || _loadingOlder || _msgs.isEmpty) return;
    setState(() => _loadingOlder = true);
    try {
      final r = await Api.get('messages', {'with': widget.userId, 'before': _msgs.first['id']});
      if (!mounted) return;
      final older = asMapList(r['messages']);
      setState(() {
        _msgs.insertAll(0, older.where((m) => _msgs.every((x) => x['id'] != m['id'])));
        _hasOlder = asBool(r['has_older']);
      });
    } catch (_) {}
    if (mounted) setState(() => _loadingOlder = false);
  }

  @override
  void dispose() {
    _rt?.cancel();
    if (Push.openChatWith == widget.userId) Push.openChatWith = null;
    _poll?.cancel();
    _life?.dispose();
    _scroll.dispose();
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
        _goodbye = asStr(r['goodbye']) ?? '';
        _msgs
          ..clear()
          ..addAll(asMapList(r['messages']));
        _last = _msgs.isEmpty ? 0 : (asInt(_msgs.last['id']) ?? 0);
        _seen = asInt(r['seen']) ?? 0;
        _status = asStr(r['status']) ?? '';
        _online = asBool(r['online']);
        _left = asInt(r['messages_left']) ?? -1;
        _hasOlder = asBool(r['has_older']);
        _loading = false;
      });
      context.read<AppState>().setMessagesLeft(_left);
      context.read<AppState>().refreshCounts();
      _schedule();
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _loading = false;
        });
      }
    }
  }

  Future<void> _refresh({bool edits = false}) async {
    if (edits) await _reloadRecent();
    try {
      final r = await Api.get('messages', {'with': widget.userId, 'after': _last});
      if (!mounted) return;
      final fresh = asMapList(r['messages']);
      if (fresh.isNotEmpty) _lastActivity = DateTime.now();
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
      // the other person said goodbye, or wrote again after one: reload what this chat allows
      if (fresh.any((m) => !asBool(m['mine']) && (asStr(m['kind']) == 'goodbye' || _goodbye == 'them'))) {
        _poll?.cancel();
        await _load();
      }
    } catch (_) {}
  }

  /// Reactions and deletions change existing messages: reload the latest page and swap them in.
  Future<void> _reloadRecent() async {
    try {
      final r = await Api.get('messages', {'with': widget.userId});
      if (!mounted) return;
      final byId = {for (final m in asMapList(r['messages'])) asInt(m['id']) ?? 0: m};
      setState(() {
        for (var i = 0; i < _msgs.length; i++) {
          final n = byId[asInt(_msgs[i]['id']) ?? -1];
          if (n != null) _msgs[i] = n;
        }
      });
    } catch (_) {}
  }

  void _replace(Map<String, dynamic> m) {
    final id = asInt(m['id']);
    final i = _msgs.indexWhere((x) => asInt(x['id']) == id);
    if (i >= 0 && mounted) setState(() => _msgs[i] = m);
  }

  Future<void> _react(Map<String, dynamic> m, String emoji) async {
    final cur = asStr(asMap(m['reactions'])['mine']);
    try {
      final r = await Api.post('message/react', {'id': m['id'], 'emoji': cur == emoji ? '' : emoji});
      _replace(asMap(r['message']));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _deleteForAll(Map<String, dynamic> m) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(tr('Delete for everyone?')),
        content: Text(tr('This message will be removed for both of you.')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('Cancel'))),
          FilledButton(style: FilledButton.styleFrom(backgroundColor: ZColors.red), onPressed: () => Navigator.pop(c, true), child: Text(tr('Delete'))),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final r = await Api.post('message/delete', {'id': m['id']});
      _replace(asMap(r['message']));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  /// Long-press a message: react, reply, copy or delete it.
  void _messageMenu(Map<String, dynamic> m) {
    final mine = asBool(m['mine']);
    final body = asStr(m['body']) ?? '';
    final ts = DateTime.tryParse(asStr(m['ts']) ?? '');
    final canDelete = mine && ts != null && DateTime.now().difference(ts.toLocal()) < const Duration(hours: 24);
    final current = asStr(asMap(m['reactions'])['mine']);
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: ZColors.sheet,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      builder: (c) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 14, 12, 8),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(children: [
                for (final e in _emojis)
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 3),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(30),
                      onTap: () {
                        Navigator.pop(c);
                        _react(m, e);
                      },
                      child: Container(
                        width: 50,
                        height: 50,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(shape: BoxShape.circle, color: current == e ? ZColors.brand.withValues(alpha: .18) : ZColors.soft),
                        child: Text(e, style: const TextStyle(fontSize: 26)),
                      ),
                    ),
                  ),
              ]),
            ),
            const SizedBox(height: 8),
            ListTile(
              leading: const Icon(Icons.reply_rounded),
              title: Text(tr('Reply')),
              onTap: () {
                Navigator.pop(c);
                setState(() => _replyTo = m);
              },
            ),
            if (body.isNotEmpty)
              ListTile(
                leading: const Icon(Icons.copy_rounded),
                title: Text(tr('Copy text')),
                onTap: () {
                  Navigator.pop(c);
                  Clipboard.setData(ClipboardData(text: body));
                  showSnack(context, tr('Copied'));
                },
              ),
            if (canDelete)
              ListTile(
                leading: Icon(Icons.delete_outline_rounded, color: ZColors.red),
                title: Text(tr('Delete for everyone'), style: TextStyle(color: ZColors.red)),
                onTap: () {
                  Navigator.pop(c);
                  _deleteForAll(m);
                },
              ),
          ]),
        ),
      ),
    );
  }

  Widget _quote(Map<String, dynamic> q, bool onGradient) {
    final mine = asBool(q['mine']);
    final text = asBool(q['deleted']) ? tr('Deleted message') : (asStr(q['body']) ?? tr('Message'));
    return Container(
      margin: const EdgeInsets.only(bottom: 6),
      padding: const EdgeInsets.fromLTRB(10, 6, 10, 6),
      decoration: BoxDecoration(
        color: onGradient ? Colors.white.withValues(alpha: .18) : ZColors.soft,
        borderRadius: BorderRadius.circular(10),
        border: Border(left: BorderSide(color: onGradient ? Colors.white : ZColors.brand, width: 3)),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(mine ? tr('You') : (_other?.name ?? ''), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 12, color: onGradient ? Colors.white : ZColors.brand)),
        Text(text, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 13, color: onGradient ? Colors.white70 : ZColors.muted)),
      ]),
    );
  }

  Future<void> _maybeReveal() async {
    final mine = _msgs.where((m) => asBool(m['mine'])).length;
    final theirs = _msgs.length - mine;
    if (mine >= 3 && theirs >= 3) {
      _poll?.cancel();
      await _load();
      if (mounted && _revealed) showSnack(context, tr('✨ Soul First unlocked — photos revealed!'));
    }
  }

  Future<void> _send([String? text, int? capsuleDays]) async {
    final body = (text ?? _input.text).trim();
    if (body.isEmpty || _sending) return;
    final reply = _replyTo;
    setState(() {
      _sending = true;
      _replyTo = null;
    });
    _input.clear();
    try {
      final r = await Api.post('send', {'to': widget.userId, 'body': body, if (capsuleDays != null) 'capsule_days': capsuleDays, if (reply != null) 'reply_to': reply['id']});
      if (capsuleDays != null && mounted) showSnack(context, trf('⏳ Time capsule sealed! It opens in {0}.', [_period(capsuleDays)]));
      if (!mounted) return;
      final m = asMap(r['message']);
      _lastActivity = DateTime.now();
      Monitor.event('message_sent');
      setState(() {
        _msgs.add(m);
        _last = asInt(m['id']) ?? _last;
        _left = asInt(r['messages_left']) ?? _left;
        if (_goodbye == 'me') _goodbye = '';
      });
      context.read<AppState>().setMessagesLeft(_left);
      if (_left == 0) {
        showSnack(context, tr('That was your last free message. Go Premium to keep chatting.'));
      }
      if (!_revealed) _maybeReveal();
    } on ApiException catch (e) {
      if (!mounted) return;
      _input.text = body;
      if (reply != null) setState(() => _replyTo = reply);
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
      ? tr('1 day')
      : days == 7
          ? tr('1 week')
          : days == 30
              ? tr('1 month')
              : days == 365
                  ? tr('1 year')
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
      backgroundColor: ZColors.sheet,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 18, 12, 8),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 10),
              child: Text(tr('Something special'), style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ZColors.ink)),
            ),
            ListTile(
              leading: const Text('⏳', style: TextStyle(fontSize: 28)),
              title: Text(tr('Time capsule'), style: TextStyle(fontWeight: FontWeight.w800)),
              subtitle: Text(tr('Seal your message — it opens on a day you choose. No peeking!')),
              onTap: () => Navigator.pop(ctx, 'capsule'),
            ),
            ListTile(
              leading: const Text('☀️', style: TextStyle(fontSize: 28)),
              title: Text(tr('Golden Hour call'), style: TextStyle(fontWeight: FontWeight.w800)),
              subtitle: Text(tr('Book a call at a time when you are both awake.')),
              onTap: () => Navigator.pop(ctx, 'golden'),
            ),
            ListTile(
              leading: const Text('⚔️', style: TextStyle(fontSize: 28)),
              title: Text(tr('This or That duel'), style: TextStyle(fontWeight: FontWeight.w800)),
              subtitle: Text(trf('5 quick picks each, then see how in sync you are with {0}.', [_other?.name ?? 'them'])),
              onTap: () => Navigator.pop(ctx, 'duel'),
            ),
          ]),
        ),
      ),
    );
    if (!mounted || pick == null) return;
    if (pick == 'capsule') await _capsule();
    if (pick == 'duel') await _startDuel();
    if (pick == 'golden') await _bookCall();
  }

  /// Golden Hour call: pick voice or video and one of the suggested times (both people are awake).
  Future<void> _bookCall() async {
    final List<DateTime> slots;
    final int theirTz;
    try {
      final r = await Api.get('date/slots', {'with': widget.userId});
      slots = asStrList(r['slots']).map(DateTime.tryParse).whereType<DateTime>().toList();
      theirTz = asInt(r['their_tz']) ?? 0;
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
      return;
    }
    if (!mounted) return;
    var type = 'voice';
    final at = await showModalBottomSheet<DateTime>(
      context: context,
      isScrollControlled: true,
      backgroundColor: ZColors.sheet,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, upd) => SafeArea(
          child: ConstrainedBox(
            constraints: BoxConstraints(maxHeight: MediaQuery.of(ctx).size.height * .8),
            child: ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(18, 18, 18, 10), children: [
              Text('☀️ ${tr('Golden Hour call')}', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ZColors.ink)),
              const SizedBox(height: 4),
              Text(tr('Book a call at a time when you are both awake.'), style: TextStyle(color: ZColors.muted)),
              const SizedBox(height: 12),
              Wrap(spacing: 8, children: [
                ChoiceChip(label: Text(tr('Voice call')), selected: type == 'voice', onSelected: (_) => upd(() => type = 'voice')),
                ChoiceChip(label: Text(tr('Video call')), selected: type == 'video', onSelected: (_) => upd(() => type = 'video')),
              ]),
              const SizedBox(height: 6),
              for (final s in slots)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(Icons.wb_sunny_rounded, color: ZColors.gold),
                  title: Text(DateFormat('EEE d MMM, HH:mm').format(s.toLocal()), style: const TextStyle(fontWeight: FontWeight.w800)),
                  subtitle: Text(trf('{0} for {1}', [DateFormat('EEE HH:mm').format(s.toUtc().add(Duration(minutes: theirTz))), _other?.name ?? ''])),
                  onTap: () => Navigator.pop(ctx, s),
                ),
            ]),
          ),
        ),
      ),
    );
    if (at == null || !mounted) return;
    try {
      final r = await Api.post('date/propose', {'to': widget.userId, 'at': at.toUtc().toIso8601String(), 'type': type});
      if (!mounted) return;
      final m = asMap(r['message']);
      setState(() {
        _msgs.add(m);
        _last = asInt(m['id']) ?? _last;
        _left = asInt(r['messages_left']) ?? _left;
      });
      Monitor.event('golden_call_booked');
      context.read<AppState>().setMessagesLeft(_left);
    } on ApiException catch (e) {
      if (!mounted) return;
      e.status == 402 ? showPremiumUpsell(context, e.message) : showSnack(context, e.message, error: true);
    }
  }

  Future<void> _answerCall(Map<String, dynamic> m, String op) async {
    try {
      final r = await Api.post('date/answer', {'id': asMap(m['date'])['id'], 'op': op});
      if (mounted) setState(() => m['date'] = asMap(r['date']));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
      _reloadRecent();
    }
  }

  Widget _dateCard(Map<String, dynamic> m, Member o) {
    final d = asMap(m['date']);
    final mine = asBool(d['mine']);
    final video = asStr(d['type']) == 'video';
    final at = DateTime.tryParse(asStr(d['at']) ?? '')?.toLocal();
    var st = asStr(d['status']) ?? '';
    final now = DateTime.now();
    if (at != null && ((st == 'proposed' && at.isBefore(now)) || (st == 'accepted' && at.isBefore(now.subtract(const Duration(minutes: 30)))))) st = 'passed';
    final canCall = st == 'accepted' && at != null && at.isBefore(now.add(const Duration(minutes: 10)));
    final text = switch (st) {
      'proposed' => mine ? trf('Waiting for {0} to answer…', [o.name]) : tr('You are both awake then. Can you make it?'),
      'accepted' => tr("It's a date! We'll remind you both. 💚"),
      'declined' => tr('Declined'),
      'cancelled' => tr('Cancelled'),
      _ => tr('This time has passed'),
    };
    Widget light(String label, VoidCallback f) => FilledButton(
        style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: ZColors.brand), onPressed: f, child: Text(label));
    Widget ghost(String label, VoidCallback f) => TextButton(style: TextButton.styleFrom(foregroundColor: Colors.white70), onPressed: f, child: Text(label));
    return Container(
      width: 270,
      margin: const EdgeInsets.only(top: 8, bottom: 2),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(gradient: zNightGradient, borderRadius: BorderRadius.circular(22)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Text('☀️', style: TextStyle(fontSize: 22)),
          const SizedBox(width: 8),
          Expanded(child: Text(tr('Golden Hour call'), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 16.5))),
          Icon(video ? Icons.videocam_rounded : Icons.call_rounded, color: Colors.white70, size: 20),
        ]),
        const SizedBox(height: 8),
        if (at != null) Text(DateFormat('EEE d MMM, HH:mm').format(at), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 18)),
        const SizedBox(height: 4),
        Text(text, style: const TextStyle(color: Colors.white70, fontWeight: FontWeight.w600)),
        if (st == 'proposed' || st == 'accepted')
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Wrap(spacing: 8, runSpacing: 4, children: [
              if (st == 'proposed' && !mine) ...[light(tr('Accept'), () => _answerCall(m, 'accept')), ghost(tr('Decline'), () => _answerCall(m, 'decline'))],
              if (canCall) light(tr('Call now'), () => Calls.start(context, o, video ? 'video' : 'voice')),
              if (st == 'accepted' || mine) ghost(tr('Cancel'), () => _answerCall(m, 'cancel')),
            ]),
          ),
      ]),
    );
  }

  /// No-Ghost Promise: end the chat with one kind message instead of silence.
  static const _goodbyes = [
    "It was lovely chatting with you, but I don't feel we're a match. I wish you all the best!",
    "I've met someone and want to give it a real chance. Thank you for your kindness, take care!",
    "I'm taking a break from dating. Thank you for the nice talks, and good luck!",
  ];
  Future<void> _sayGoodbye() async {
    final i = await showModalBottomSheet<int>(
      context: context,
      isScrollControlled: true,
      backgroundColor: ZColors.sheet,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => SafeArea(
        child: ConstrainedBox(
          constraints: BoxConstraints(maxHeight: MediaQuery.of(ctx).size.height * .8),
          child: ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(18, 18, 18, 10), children: [
            Text('💚 ${tr('Say a kind goodbye')}', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ZColors.ink)),
            const SizedBox(height: 4),
            Text(tr('No ghosting: choose a message. It ends the chat kindly for both of you.'), style: TextStyle(color: ZColors.muted)),
            const SizedBox(height: 10),
            for (var k = 0; k < _goodbyes.length; k++)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: OutlinedButton(
                  style: OutlinedButton.styleFrom(alignment: AlignmentDirectional.centerStart, padding: const EdgeInsets.all(14)),
                  onPressed: () => Navigator.pop(ctx, k),
                  child: Text(tr(_goodbyes[k]), style: TextStyle(color: ZColors.ink, fontWeight: FontWeight.w600)),
                ),
              ),
            TextButton(onPressed: () => Navigator.pop(ctx), child: Text(tr('Not now'))),
          ]),
        ),
      ),
    );
    if (i == null || !mounted) return;
    try {
      await Api.post('goodbye', {'id': widget.userId, 'text': i});
      if (!mounted) return;
      Monitor.event('kind_goodbye');
      showSnack(context, tr('Your goodbye was sent. Thank you for being kind. 💚'));
      _poll?.cancel();
      await _load();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _capsule() async {
    if (_input.text.trim().isEmpty) {
      showSnack(context, tr('Type your message first, then tap ＋ → Time capsule to seal it.'));
      return;
    }
    final days = await showModalBottomSheet<int>(
      context: context,
      backgroundColor: ZColors.sheet,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 18, 12, 8),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 4),
              child: Text(tr('⏳ When should it open?'), style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ZColors.ink)),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
              child: Text(trf('{0} will see a sealed capsule with a countdown until then.', [_other?.name ?? tr('They')]), style: TextStyle(color: ZColors.muted)),
            ),
            for (final d in const [1, 3, 7, 30, 365])
              ListTile(
                leading: Icon(Icons.lock_clock_rounded, color: ZColors.violet),
                title: Text(trf('In {0}', [_period(d)]), style: const TextStyle(fontWeight: FontWeight.w700)),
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
    final name = _other?.name ?? tr('They');
    final status = done
        ? trf('{0}% in sync', [asInt(d['sync']) ?? 0])
        : myAnswer == null
            ? (mine ? tr('Your turn to play') : trf('{0} challenged you!', [name]))
            : trf('Waiting for {0} to play…', [name]);
    final action = done ? tr('See results') : (myAnswer == null ? tr('Play now') : tr('View'));
    return Container(
      width: 260,
      margin: const EdgeInsets.only(top: 8, bottom: 2),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(gradient: zNightGradient, borderRadius: BorderRadius.circular(22)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Text('⚔️', style: TextStyle(fontSize: 22)),
          SizedBox(width: 8),
          Text(tr('This or That'), style: TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 16.5)),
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
          Expanded(child: Text(trf('Time capsule from {0}', [_other?.name ?? 'them']), style: TextStyle(fontWeight: FontWeight.w800, color: ZColors.ink))),
        ]),
        const SizedBox(height: 8),
        Text(at == null ? tr('Sealed') : trf('Sealed until {0}', [DateFormat('EEE d MMM, HH:mm').format(at)]), style: TextStyle(color: ZColors.muted, fontSize: 13)),
        const SizedBox(height: 4),
        Text(left.isEmpty ? tr('Opening now…') : trf('Opens in {0}', [left]), style: const TextStyle(color: ZColors.violet, fontWeight: FontWeight.w900, fontSize: 16)),
        if (left.isEmpty)
          TextButton(onPressed: () => _load(), child: Text(tr('Open it'))),
      ]),
    );
  }

  List<String> _icebreakers(Member o) {
    final list = <String>['Hi ${o.name}! How is your day going? 😊'];
    if (o.interests.isNotEmpty) list.add(trf('I see you love {0} — what got you into it?', [o.interests.first.toLowerCase()]));
    if (o.country.isNotEmpty) list.add(trf('What’s one thing I must experience in {0}?', [o.country]));
    list.add(tr('What does your perfect weekend look like?'));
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
        actions: [NotifBell(), 
          if (o != null) ...[
            IconButton(tooltip: tr('Voice call'), icon: Icon(Icons.call_rounded, color: ZColors.brand), onPressed: () => Calls.start(context, o, 'voice')),
            IconButton(tooltip: tr('Video call'), icon: Icon(Icons.videocam_rounded, color: ZColors.brand, size: 28), onPressed: () => Calls.start(context, o, 'video')),
          ],
          if (o != null)
            PopupMenuButton<String>(
              onSelected: (v) async {
                if (v == 'profile') push(context, ProfileScreen(userId: o.id));
                if (v == 'date') push(context, SafeDateFormScreen(withMember: o));
                if (v == 'report') showReportSheet(context, o.id, o.name);
                if (v == 'goodbye') _sayGoodbye();
                if (v == 'unmatch') {
                  await Api.post('unmatch', {'id': o.id});
                  if (mounted) Navigator.pop(context);
                }
                if (v == 'block') {
                  await Api.post('block', {'id': o.id});
                  if (!mounted) return;
                  showSnack(context, trf('{0} has been blocked.', [o.name]));
                  Navigator.pop(context);
                }
              },
              itemBuilder: (_) => [
                PopupMenuItem(value: 'profile', child: Text(tr('View profile'))),
                PopupMenuItem(value: 'date', child: Text(tr('🛡 Plan a Safe Date'))),
                if (_goodbye.isEmpty && (_matched || _msgs.isNotEmpty)) PopupMenuItem(value: 'goodbye', child: Text('💚 ${tr('Say a kind goodbye')}')),
                if (_matched) PopupMenuItem(value: 'unmatch', child: Text(tr('Unmatch'))),
                PopupMenuItem(value: 'report', child: Text(tr('Report'))),
                PopupMenuItem(value: 'block', child: Text(tr('Block'))),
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
                      ? (_goodbye == 'them' ? _endedKindly(o) : _locked(o))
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
              trf("It's {0} for {1}. Golden Hours: {2} your time.", [g.theirTime, o.name, g.rangesText]),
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
          child: Text(trf('Soul First: {0}’s photos unlock after you both send 3 messages. You {1}/3 · {2} {3}/3', [o.name, mine, o.name, theirs]),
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
            Text(_matched ? trf('You matched with {0}!', [o.name]) : trf('Say hello to {0}', [o.name]), style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
            SizedBox(height: 6),
            Text(tr('Ask about something on their profile — it works better than “hi”.'), textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted)),
            SizedBox(height: 12),
            Pill(tr('🛡 Never send money or share bank details'), color: ZColors.greenText, bg: ZColors.tint(Color(0xFFE7F8EE))),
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
      controller: _scroll,
      padding: EdgeInsets.fromLTRB(12, 12, 12, 8),
      itemCount: _msgs.length + (_hasOlder ? 1 : 0),
      itemBuilder: (_, rev) {
        if (rev == _msgs.length) {
          return Padding(padding: EdgeInsets.all(14), child: Center(child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.2))));
        }
        final i = _msgs.length - 1 - rev;
        final m = _msgs[i];
        final mine = asBool(m['mine']);
        final flag = asStr(m['flag']);
        final seen = mine && i == lastMineIdx && (asInt(m['id']) ?? 0) <= _seen;
        if (asStr(m['kind']) == 'call') return _callLine(m, o);
        if (asStr(m['kind']) == 'duel' && m['duel'] != null) {
          return Align(alignment: mine ? Alignment.centerRight : Alignment.centerLeft, child: _duelCard(m, mine));
        }
        if (asStr(m['kind']) == 'date' && m['date'] != null) {
          return Align(alignment: mine ? Alignment.centerRight : Alignment.centerLeft, child: _dateCard(m, o));
        }
        if (asBool(m['sealed'])) {
          return Align(alignment: Alignment.centerLeft, child: _sealedCard(m));
        }
        if (asStr(m['kind']) == 'deleted') {
          return Align(
            alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
            child: Container(
              margin: const EdgeInsets.only(top: 6),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
              decoration: BoxDecoration(border: Border.all(color: ZColors.line), borderRadius: BorderRadius.circular(18)),
              child: Text(mine ? tr('🚫 You deleted this message') : tr('🚫 This message was deleted'), style: TextStyle(color: ZColors.muted, fontStyle: FontStyle.italic, fontSize: 14)),
            ),
          );
        }
        final rx = asMap(m['reactions']);
        final reacts = [asStr(rx['theirs']), asStr(rx['mine'])].whereType<String>().toList();
        final capsuleAt = DateTime.tryParse(asStr(m['unlock_at']) ?? '')?.toLocal();
        return Align(
          alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * .78),
            child: Column(crossAxisAlignment: mine ? CrossAxisAlignment.end : CrossAxisAlignment.start, children: [
              GestureDetector(
                onLongPress: () {
                  HapticFeedback.selectionClick();
                  _messageMenu(m);
                },
                onDoubleTap: () => _react(m, '❤️'),
                child: Container(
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
                  if (m['reply'] is Map) _quote(asMap(m['reply']), mine),
                  if (capsuleAt != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 4),
                      child: Text(
                          capsuleAt.isAfter(DateTime.now()) ? trf('⏳ Time capsule · opens {0}', [DateFormat('MMM d, HH:mm').format(capsuleAt)]) : tr('⏳ Time capsule · opened'),
                          style: TextStyle(color: mine ? Colors.white70 : ZColors.violet, fontSize: 11.5, fontWeight: FontWeight.w800)),
                    ),
                  if (asStr(m['kind']) == 'goodbye')
                    Text('💚 ${tr('Kind goodbye')}', style: TextStyle(color: mine ? Colors.white70 : ZColors.greenText, fontSize: 11.5, fontWeight: FontWeight.w800)),
                  Text(asStr(m['kind']) == 'goodbye' ? tr(asStr(m['body']) ?? '') : (asStr(m['body']) ?? ''), style: TextStyle(color: mine ? Colors.white : ZColors.ink, fontSize: 15.5, height: 1.35)),
                ]),
              ),
              ),
              if (reacts.isNotEmpty)
                Transform.translate(
                  offset: const Offset(0, -6),
                  child: GestureDetector(
                    onTap: () => _messageMenu(m),
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                      decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(14), border: Border.all(color: ZColors.line), boxShadow: zShadow(.08)),
                      child: Text(reacts.join(' '), style: const TextStyle(fontSize: 15)),
                    ),
                  ),
                ),
              if (!mine && flag != null) _scamCard(flag),
              Padding(
                padding: EdgeInsets.fromLTRB(6, 3, 6, 2),
                child: Text(seen ? trf('{0} · Seen ✓✓', [clockTime(m['ts'])]) : clockTime(m['ts']),
                    style: TextStyle(fontSize: 11, color: seen ? ZColors.violet : ZColors.muted, fontWeight: seen ? FontWeight.w700 : FontWeight.w500)),
              ),
            ]),
          ),
        );
      },
    );
  }

  /// A call in the conversation ("📹 Video call · 02:05", "📵 Missed voice call"). Tap to call back.
  Widget _callLine(Map<String, dynamic> m, Member o) {
    final body = asStr(m['body']) ?? '';
    final missed = body.startsWith('📵');
    final video = body.contains('ideo');
    return Center(
      child: Padding(
        padding: EdgeInsets.symmetric(vertical: 8),
        child: Material(
          color: missed ? ZColors.tint(Color(0xFFFDECEC)) : ZColors.card,
          shape: StadiumBorder(side: BorderSide(color: ZColors.line)),
          child: InkWell(
            customBorder: StadiumBorder(),
            onTap: () => Calls.start(context, o, video ? 'video' : 'voice'),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: 14, vertical: 8),
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                Icon(video ? Icons.videocam_rounded : Icons.call_rounded, size: 17, color: missed ? ZColors.red : ZColors.ok),
                SizedBox(width: 8),
                Text(_callText(body), style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: missed ? ZColors.red : ZColors.ink)),
                Text('  ·  ${clockTime(m['ts'])}', style: TextStyle(fontSize: 12, color: ZColors.muted)),
              ]),
            ),
          ),
        ),
      ),
    );
  }

  /// Call lines are stored in English by the server; show them in the chosen language.
  String _callText(String body) {
    final dur = RegExp(r'·\s*([0-9:]+)$').firstMatch(body)?.group(1);
    final video = body.contains('ideo');
    if (body.startsWith('📵 Missed')) return video ? tr('Missed video call') : tr('Missed voice call');
    if (body.contains('declined')) return video ? tr('Video call declined') : tr('Voice call declined');
    final base = video ? tr('Video call') : tr('Voice call');
    return dur == null ? base : '$base · $dur';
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
                ? tr('Scam Shield: this message mentions money, payments or crypto. Never send money to someone you have not met in person.')
                : tr('Scam Shield: moving to another app or sharing contacts early is a common scam tactic. Stay here until you trust them.'),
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
          child: Column(mainAxisSize: MainAxisSize.min, children: [
          if (_replyTo != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Row(children: [
                Icon(Icons.reply_rounded, color: ZColors.brand, size: 20),
                const SizedBox(width: 6),
                Expanded(child: _quote({'mine': _replyTo!['mine'], 'body': _replyTo!['body']}, false)),
                IconButton(tooltip: tr('Cancel'), icon: const Icon(Icons.close_rounded), onPressed: () => setState(() => _replyTo = null)),
              ]),
            ),
          Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Padding(
              padding: const EdgeInsets.only(bottom: 3),
              child: IconButton(
                tooltip: tr('Time capsule & duel'),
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
                  hintText: tr('Type a message…'),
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
            child: Text((_left == 1 ? tr('1 free message left') : trf('{0} free messages left', [_left])), style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: ZColors.ink)),
          ),
          TextButton(
            style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
            onPressed: () => push(context, PremiumScreen()).then((_) => _load()),
            child: Text(tr('Go unlimited')),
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
                  Text(tr('Keep the conversation going'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
                  SizedBox(height: 2),
                  Text(trf('You’ve used your free messages. Subscribe for unlimited chats with {0} and everyone else.', [o.name]),
                      style: TextStyle(color: ZColors.muted, fontSize: 13, height: 1.3)),
                ]),
              ),
            ]),
            SizedBox(height: 12),
            GradientButton(
              label: tr('Unlock unlimited chats'),
              icon: Icons.lock_open_rounded,
              gradient: zGoldGradient,
              height: 50,
              onPressed: () => push(context, PremiumScreen()).then((_) => _load()),
            ),
          ]),
        ),
      );

  Widget _endedKindly(Member o) => SafeArea(
        top: false,
        child: Container(
          width: double.infinity,
          padding: const EdgeInsets.all(18),
          color: ZColors.tint(const Color(0xFFE7F8EE)),
          child: Text(trf('{0} said a kind goodbye. We hope your next match is the one. 💚', [o.name]), textAlign: TextAlign.center, style: TextStyle(color: ZColors.greenText, fontWeight: FontWeight.w700)),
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
            Expanded(child: Text(trf('{0} only accepts messages from matches. Like their profile — if they like you back, you can chat.', [o.name]), style: TextStyle(fontWeight: FontWeight.w600))),
            FilledButton(
              onPressed: () => push(context, ProfileScreen(userId: o.id)).then((_) => _load()),
              child: Text(tr('Profile')),
            ),
          ]),
        ),
      );
}
