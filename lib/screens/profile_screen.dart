import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/realtime.dart';
import '../core/calls.dart';
import '../core/i18n.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'chat_screen.dart';
import 'dna_screen.dart';
import 'follows_screen.dart';
import 'live_screens.dart';
import 'safe_date_screen.dart';

/// Full profile of another member. Pops with 'done' when the member should leave the Discover deck.
class ProfileScreen extends StatefulWidget {
  final int userId;
  final Member? preview;
  const ProfileScreen({super.key, required this.userId, this.preview});
  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  Map<String, dynamic>? _u;
  String? _error;
  int _photo = 0;
  bool _acting = false;
  bool _following = false; // follow request in flight

  StreamSubscription<Set<String>>? _rt; // live updates

  @override
  void initState() {
    super.initState();
    _rt = onRealtime({'follow', 'matches'}, () {
      if (mounted) _load();
    });
    _load();
  }

  @override
  void dispose() {
    _rt?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('user', {'id': widget.userId});
      if (mounted) setState(() => _u = asMap(r['user']));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _like(String type) async {
    if (_acting) return;
    if (!requireAuth(context, trf('Create a free account to like {0} — if they like you back, it’s a match!', [_u?['name'] ?? 'members']))) return;
    final fromDeck = widget.preview != null && !(asBool(_u?['liked']) || asBool(_u?['matched']));
    setState(() => _acting = true);
    try {
      final r = await Api.post('like', {'to': widget.userId, 'type': type});
      if (!mounted) return;
      if (r['match'] == true) {
        await showMatchDialog(context, Member.from(r['user']));
      } else if (type != 'pass') {
        showSnack(context, type == 'super' ? tr('Super Like sent ⭐') : tr('Like sent ❤'));
      }
      if (!mounted) return;
      if (fromDeck) {
        Navigator.pop(context, 'done');
      } else {
        await _load();
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'limit') {
        showPremiumUpsell(context, e.message);
      } else {
        showSnack(context, e.message, error: true);
      }
    } finally {
      if (mounted) setState(() => _acting = false);
    }
  }

  Future<void> _fav() async {
    if (!requireAuth(context, tr('Create a free account to save favorites.'))) return;
    try {
      final r = await Api.post('fav', {'id': widget.userId});
      if (!mounted) return;
      setState(() => _u!['favorite'] = r['favorite'] == true);
      showSnack(context, r['favorite'] == true ? tr('Saved to favorites') : tr('Removed from favorites'));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _follow() async {
    final u = _u;
    if (u == null || _following) return;
    if (!requireAuth(context, trf('Create a free account to follow {0}.', [u['name'] ?? 'members']))) return;
    final on = !asBool(u['following']);
    final before = asInt(u['followers_count']) ?? 0;
    setState(() {
      _following = true;
      u['following'] = on;
      u['followers_count'] = before + (on ? 1 : -1);
    });
    try {
      final r = await Api.post('follow', {'id': widget.userId, 'on': on ? 1 : 0});
      if (!mounted) return;
      setState(() {
        u['following'] = asBool(r['following']);
        u['follows_me'] = asBool(r['follows_me']);
        u['followers_count'] = asInt(r['followers_count']) ?? u['followers_count'];
      });
      if (on) showSnack(context, trf('You are now following {0}', [u['name'] ?? '']));
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        u['following'] = !on;
        u['followers_count'] = before;
      });
      showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _following = false);
    }
  }

  void _call(Map<String, dynamic> u, Member m, String type) {
    if (!requireAuth(context, trf('Create a free account to call {0}.', [m.name]))) return;
    if (asBool(u['can_call'])) {
      Calls.start(context, m, type);
    } else if (asBool(u['call_locked'])) {
      showPremiumUpsell(context, tr('Calls are free with your matches. Go Premium to call anyone you can message.'));
    } else {
      showSnack(context, trf('{0} only accepts calls and messages from matches.', [m.name]), error: true);
    }
  }

  Widget _stat(int n, String one, String many, VoidCallback onTap) => InkWell(
        borderRadius: BorderRadius.circular(10),
        onTap: onTap,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: 4, vertical: 4),
          child: Text.rich(TextSpan(children: [
            TextSpan(text: '$n ', style: TextStyle(fontWeight: FontWeight.w900, fontSize: 17, color: ZColors.ink)),
            TextSpan(text: n == 1 ? one : many, style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600, fontSize: 15)),
          ])),
        ),
      );

  Widget _social(Map<String, dynamic> u, Member m, bool isMe) {
    final followers = asInt(u['followers_count']) ?? 0;
    final following = asInt(u['following_count']) ?? 0;
    final iFollow = asBool(u['following']);
    final followsMe = asBool(u['follows_me']);
    final guest = asBool(u['guest']);
    final showCalls = !isMe && (asBool(u['can_call']) || asBool(u['call_locked']) || guest);
    void open(bool followingTab) {
      if (!requireAuth(context, tr('Create a free account to see followers.'))) return;
      push(context, FollowsScreen(userId: m.id, name: m.name, isMe: isMe, following: followingTab)).then((_) => _load());
    }

    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Wrap(spacing: 14, runSpacing: 6, crossAxisAlignment: WrapCrossAlignment.center, children: [
        _stat(followers, tr('Follower'), tr('Followers'), () => open(false)),
        _stat(following, trc('following_count', 'Following'), trc('following_count', 'Following'), () => open(true)),
        if (followsMe && !isMe) Pill(tr('Follows you'), icon: Icons.how_to_reg_rounded, color: ZColors.brand, bg: ZColors.tint(Color(0xFFFDE7F1))),
      ]),
      if (!isMe && asInt(u['live_id']) != null) ...[
        SizedBox(height: 12),
        InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: () => openLive(context, asInt(u['live_id'])!, host: m),
          child: Container(
            padding: EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(gradient: LinearGradient(colors: [Color(0xFFEF4444), Color(0xFFEC4899)]), borderRadius: BorderRadius.circular(16)),
            child: Row(children: [
              Icon(Icons.sensors_rounded, color: Colors.white),
              SizedBox(width: 10),
              Expanded(child: Text(trf('{0} is live now', [m.name]), style: TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 15))),
              Text(tr('Watch'), style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)),
              Icon(Icons.chevron_right_rounded, color: Colors.white),
            ]),
          ),
        ),
      ],
      if (!isMe) ...[
        SizedBox(height: 12),
        Row(children: [
          Expanded(
            child: SizedBox(
              height: 46,
              child: iFollow
                  ? OutlinedButton.icon(
                      onPressed: _follow,
                      icon: Icon(Icons.how_to_reg_rounded),
                      label: Text(tr('Following'), style: TextStyle(fontWeight: FontWeight.w800)),
                      style: OutlinedButton.styleFrom(shape: StadiumBorder()),
                    )
                  : FilledButton.icon(
                      onPressed: _follow,
                      icon: Icon(Icons.person_add_alt_1_rounded),
                      label: Text(followsMe ? tr('Follow back') : tr('Follow'), style: TextStyle(fontWeight: FontWeight.w800)),
                      style: FilledButton.styleFrom(backgroundColor: ZColors.brand, foregroundColor: Colors.white, shape: StadiumBorder()),
                    ),
            ),
          ),
          SizedBox(width: 10),
          _callBtn(Icons.chat_bubble_rounded, tr('Message'), false, () => _message(u, m)),
          if (showCalls) ...[
            SizedBox(width: 10),
            _callBtn(Icons.call_rounded, tr('Voice call'), asBool(u['call_locked']), () => _call(u, m, 'voice')),
            SizedBox(width: 10),
            _callBtn(Icons.videocam_rounded, tr('Video call'), asBool(u['call_locked']), () => _call(u, m, 'video')),
          ],
        ]),
      ],
    ]);
  }

  Widget _callBtn(IconData icon, String tip, bool locked, VoidCallback onTap) => Tooltip(
        message: tip,
        child: Material(
          color: ZColors.tint(Color(0xFFFDE7F1)),
          shape: CircleBorder(),
          child: InkWell(
            customBorder: CircleBorder(),
            onTap: onTap,
            child: SizedBox(
              width: 46,
              height: 46,
              child: Stack(alignment: Alignment.center, children: [
                Icon(icon, color: ZColors.brand, size: 24),
                if (locked) Positioned(right: 6, bottom: 6, child: Icon(Icons.lock_rounded, size: 12, color: ZColors.amberText)),
              ]),
            ),
          ),
        ),
      );

  Future<void> _block(String name) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(trf('Block {0}?', [name])),
        content: Text(tr('They will not be able to see your profile or message you. You can unblock them in Settings.')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('Cancel'))),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(tr('Block'))),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await Api.post('block', {'id': widget.userId});
      if (!mounted) return;
      showSnack(context, trf('{0} has been blocked.', [name]));
      Navigator.pop(context, 'done');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _unmatch(String name) async {
    try {
      await Api.post('unmatch', {'id': widget.userId});
      if (!mounted) return;
      showSnack(context, trf('You unmatched {0}.', [name]));
      _load();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) return Scaffold(appBar: AppBar(actions: [NotifBell()]), body: ErrorRetry(message: _error!, onRetry: () {
      setState(() => _error = null);
      _load();
    }));
    final u = _u;
    if (u == null) {
      return Scaffold(
        appBar: AppBar(title: Text(widget.preview?.name ?? ''), actions: [NotifBell()]),
        body: Loading(),
      );
    }
    final m = Member(u);
    final photos = asStrList(u['photos']);
    final isMe = asBool(u['is_me']);
    final kind = asMap(u['kindness']);
    final gh = u['golden_hours'] is Map ? GoldenHours.fromJson(asMap(u['golden_hours'])) : null;
    final details = asMapList(u['details']);
    final myDna = asStr(context.read<AppState>().user?['dna']);

    return Scaffold(
      body: CustomScrollView(slivers: [
        SliverAppBar(
          expandedHeight: MediaQuery.of(context).size.height * .6,
          pinned: true,
          stretch: true,
          backgroundColor: ZColors.bg,
          foregroundColor: Colors.white,
          leading: Padding(
            padding: EdgeInsets.all(6),
            child: CircleAvatar(backgroundColor: Colors.black38, child: IconButton(icon: Icon(Icons.arrow_back, color: Colors.white), onPressed: () => Navigator.pop(context))),
          ),
          actions: [
            if (!isMe)
              Padding(
                padding: EdgeInsets.only(right: 6),
                child: CircleAvatar(
                  backgroundColor: Colors.black38,
                  child: IconButton(tooltip: tr('Message'), icon: Icon(Icons.chat_bubble_rounded, color: Colors.white, size: 21), onPressed: () => _message(u, m)),
                ),
              ),
            if (context.watch<AppState>().loggedIn)
              Padding(
                padding: EdgeInsets.only(right: 6),
                child: CircleAvatar(backgroundColor: Colors.black38, child: NotifBell(color: Colors.white, size: 22)),
              ),
            if (!isMe)
              Padding(
                padding: EdgeInsets.only(right: 6),
                child: CircleAvatar(
                  backgroundColor: Colors.black38,
                  child: PopupMenuButton<String>(
                    icon: Icon(Icons.more_vert, color: Colors.white),
                    onSelected: (v) {
                      if (!requireAuth(context)) return;
                      if (v == 'report') showReportSheet(context, widget.userId, m.name);
                      if (v == 'block') _block(m.name);
                      if (v == 'unmatch') _unmatch(m.name);
                      if (v == 'date') push(context, SafeDateFormScreen(withMember: m));
                    },
                    itemBuilder: (_) => [
                      PopupMenuItem(value: 'date', child: Text(tr('Plan a Safe Date'))),
                      if (asBool(u['matched'])) PopupMenuItem(value: 'unmatch', child: Text(tr('Unmatch'))),
                      PopupMenuItem(value: 'report', child: Text(tr('Report'))),
                      PopupMenuItem(value: 'block', child: Text(tr('Block'))),
                    ],
                  ),
                ),
              ),
          ],
          flexibleSpace: FlexibleSpaceBar(
            background: Stack(fit: StackFit.expand, children: [
              if (photos.isEmpty)
                NetImg(url: null, name: m.name, seed: m.id, initialsSize: 120)
              else
                PageView.builder(
                  itemCount: photos.length,
                  onPageChanged: (i) => setState(() => _photo = i),
                  itemBuilder: (_, i) => NetImg(url: photos[i], name: m.name, seed: m.id),
                ),
              if (photos.length > 1)
                Positioned(
                  top: MediaQuery.of(context).padding.top + 8,
                  left: 70,
                  right: 70,
                  child: Row(
                    children: List.generate(
                      photos.length,
                      (i) => Expanded(
                        child: Container(
                          height: 4,
                          margin: EdgeInsets.symmetric(horizontal: 2),
                          decoration: BoxDecoration(color: i == _photo ? Colors.white : Colors.white38, borderRadius: BorderRadius.circular(4)),
                        ),
                      ),
                    ),
                  ),
                ),
              if (m.blurred)
                Positioned(
                  bottom: 24,
                  left: 20,
                  right: 20,
                  child: Center(
                    child: Pill(tr('🔒 Soul First: photos unlock after you both send 3 messages'), color: Colors.white, bg: Colors.black.withValues(alpha: .5)),
                  ),
                ),
            ]),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: EdgeInsets.fromLTRB(18, 18, 18, 120),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Flexible(child: Text(m.nameAge, style: TextStyle(fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: -.5))),
                if (m.verified) Padding(padding: EdgeInsets.only(left: 6), child: Icon(Icons.verified, color: ZColors.blue, size: 24)),
                if (m.premium) Padding(padding: EdgeInsets.only(left: 8), child: PremiumBadge()),
              ]),
              SizedBox(height: 4),
              Row(children: [
                Text(m.flag, style: TextStyle(fontSize: 18)),
                SizedBox(width: 6),
                Flexible(
                  child: Text(m.place.isEmpty ? tr('Somewhere on Earth') : m.place,
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: ZColors.ink, fontWeight: FontWeight.w600, fontSize: 15)),
                ),
              ]),
              SizedBox(height: 6),
              Wrap(spacing: 14, runSpacing: 4, children: [
                if (m.distanceText != null)
                  Row(mainAxisSize: MainAxisSize.min, children: [
                    Icon(Icons.near_me_rounded, size: 15, color: ZColors.muted),
                    SizedBox(width: 4),
                    Text('${m.distanceText} away', style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600)),
                  ]),
                if ((m.lastSeen ?? '').isNotEmpty)
                  Row(mainAxisSize: MainAxisSize.min, children: [
                    Icon(Icons.circle, size: 9, color: m.online ? ZColors.ok : Color(0xFFB8BCC8)),
                    SizedBox(width: 5),
                    Text(m.lastSeen!, style: TextStyle(color: m.online ? ZColors.ok : ZColors.muted, fontWeight: FontWeight.w600)),
                  ]),
              ]),
              SizedBox(height: 12),
              Wrap(spacing: 8, runSpacing: 8, children: [
                if (asBool(kind['badge'])) Pill(tr('💚 Kind Replier'), color: ZColors.greenText, bg: ZColors.tint(Color(0xFFE7F8EE))),
                if (asInt(kind['reply_rate']) != null) Pill(trf('Replies to {0}% of first messages', [asInt(kind['reply_rate'])]), icon: Icons.reply_rounded),
                if (m.vibeLabel != null) Pill(m.vibeLabel!, bg: ZColors.tint(Color(0xFFFFF3DC)), color: ZColors.amberText),
                if (m.goal != null) Pill('💞 ${m.goal}'),
              ]),
              SizedBox(height: 14),
              _social(u, m, isMe),
              if (m.headline != null) ...[
                SizedBox(height: 16),
                Text('“${m.headline}”', style: TextStyle(fontSize: 17, fontStyle: FontStyle.italic, color: Color(0xFF4B4263))),
              ],
              SizedBox(height: 18),
              if (!isMe) _dnaCard(m, myDna),
              if (gh != null) _goldenCard(gh, m.name),
              if (asStr(u['spark_answer']) != null)
                ZCard(
                  gradient: zGradient,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(tr("TODAY'S SPARK ✨"), style: TextStyle(color: Colors.white70, fontWeight: FontWeight.w800, fontSize: 12, letterSpacing: 1)),
                    SizedBox(height: 6),
                    Text(asStr(u['spark_answer'])!, style: TextStyle(color: Colors.white, fontSize: 17, fontWeight: FontWeight.w700)),
                  ]),
                ),
              if (asStr(u['bio']) != null) _aboutCard(isMe ? tr('About me') : trf('About {0}', [m.name]), asStr(u['bio'])!),
              if (asStr(u['gender_label']) != null || asStr(u['looking_for_label']) != null || details.isNotEmpty)
                _section(tr('The basics'), Icons.auto_awesome_rounded, _tiles([
                  if (asStr(u['gender_label']) != null) (Icons.wc_rounded, tr('Gender'), asStr(u['gender_label'])!),
                  if (asStr(u['looking_for_label']) != null) (Icons.favorite_rounded, tr('Interested in'), asStr(u['looking_for_label'])!),
                  ...details.map((d) => (_icon(asStr(d['icon']) ?? ''), tr(asStr(d['label']) ?? ''), tr(asStr(d['value']) ?? ''))),
                ])),
              if (m.interests.isNotEmpty)
                _section(tr('Interests'), Icons.interests_rounded, Wrap(spacing: 8, runSpacing: 8, children: m.interests.map(_chip).toList())),
              if (asStrList(u['languages']).isNotEmpty)
                _section(tr('Languages'), Icons.translate_rounded,
                    Wrap(spacing: 8, runSpacing: 8, children: asStrList(u['languages']).map((l) => _chip('🗣️ $l')).toList())),
            ]),
          ),
        ),
      ]),
      bottomSheet: isMe ? null : _actionBar(u, m),
    );
  }

  Widget _dnaCard(Member m, String? myDna) {
    final match = m.match;
    if (match == null) {
      return ZCard(
        onTap: () => push(context, DnaScreen()).then((_) => _load()),
        child: Row(children: [
          Text('🧬', style: TextStyle(fontSize: 30)),
          SizedBox(width: 12),
          Expanded(
            child: Text(
              myDna == null || !myDna.contains(RegExp('[1-4]')) ? trf('Take the 1-minute Values DNA quiz to see how much you share with {0}.', [m.name]) : trf('{0} hasn’t taken the Values DNA quiz yet.', [m.name]),
              style: TextStyle(fontWeight: FontWeight.w600),
            ),
          ),
          Icon(Icons.chevron_right),
        ]),
      );
    }
    return ZCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Text('🧬', style: TextStyle(fontSize: 26)),
          SizedBox(width: 10),
          Expanded(child: Text(tr('Values DNA match'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
          Text('$match%', style: TextStyle(fontSize: 24, fontWeight: FontWeight.w900, color: ZColors.brand)),
        ]),
        SizedBox(height: 10),
        ClipRRect(
          borderRadius: BorderRadius.circular(10),
          child: LinearProgressIndicator(value: match / 100, minHeight: 10, backgroundColor: ZColors.line, color: ZColors.brand),
        ),
        SizedBox(height: 8),
        Text(match >= 80 ? tr('You see life in a very similar way.') : match >= 60 ? tr('Plenty in common — and enough to talk about.') : tr('Opposites attract? Worth a conversation.'),
            style: TextStyle(color: ZColors.muted)),
      ]),
    );
  }

  Widget _goldenCard(GoldenHours gh, String name) {
    return ZCard(
      color: ZColors.tint(Color(0xFFFFF8EB)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        SectionTitle(tr('Golden Hours'), icon: Icons.wb_sunny_rounded),
        Text(trf("It's {0} for {1} now · {2}", [gh.theirTime, name, gh.diffText]), style: TextStyle(fontWeight: FontWeight.w700)),
        SizedBox(height: 6),
        Text(
          gh.hours > 0 ? trf('You are both usually awake {0} h a day: {1} (your time). Best time to chat!', [gh.hours.toStringAsFixed(gh.hours % 1 == 0 ? 0 : 1), gh.rangesText]) : tr('Your waking hours barely overlap — leave a message and they’ll see it in the morning.'),
          style: TextStyle(color: ZColors.amberText, height: 1.4),
        ),
      ]),
    );
  }

  // ---------------- beautiful details ----------------
  static const _tileColors = [Color(0xFF8B5CF6), Color(0xFFEC4899), Color(0xFF3B82F6), Color(0xFFF59E0B), Color(0xFF10B981), Color(0xFF06B6D4), Color(0xFFEF4444), Color(0xFF6366F1)];

  Widget _section(String title, IconData icon, Widget child) => Container(
        margin: EdgeInsets.only(bottom: 14),
        padding: EdgeInsets.fromLTRB(16, 14, 16, 16),
        decoration: BoxDecoration(
          color: ZColors.card,
          borderRadius: BorderRadius.circular(24),
          border: Border.all(color: ZColors.line),
          boxShadow: zShadow(.05),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Container(
              padding: EdgeInsets.all(7),
              decoration: BoxDecoration(gradient: zGradient, borderRadius: BorderRadius.circular(10)),
              child: Icon(icon, color: Colors.white, size: 16),
            ),
            SizedBox(width: 10),
            Text(title, style: TextStyle(fontSize: 17, fontWeight: FontWeight.w900, color: ZColors.ink, letterSpacing: -.2)),
          ]),
          SizedBox(height: 14),
          child,
        ]),
      );

  Widget _aboutCard(String title, String bio) => Container(
        margin: EdgeInsets.only(bottom: 14),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(24),
          gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [ZColors.brand.withValues(alpha: .10), ZColors.violet.withValues(alpha: .10)]),
          border: Border.all(color: ZColors.brand.withValues(alpha: .18)),
        ),
        child: Stack(children: [
          Positioned(right: 12, top: -8, child: Text('”', style: TextStyle(fontSize: 96, height: 1, color: ZColors.brand.withValues(alpha: .15), fontWeight: FontWeight.w900))),
          Padding(
            padding: EdgeInsets.fromLTRB(18, 16, 18, 18),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(title.toUpperCase(), style: TextStyle(fontSize: 12, fontWeight: FontWeight.w900, color: ZColors.brand, letterSpacing: 1.1)),
              SizedBox(height: 8),
              Text(bio, style: TextStyle(fontSize: 15.5, height: 1.55, color: ZColors.ink)),
            ]),
          ),
        ]),
      );

  /// Two tiles per row: coloured icon, small label, bold value.
  Widget _tiles(List<(IconData, String, String)> items) => LayoutBuilder(builder: (context, box) {
        final w = (box.maxWidth - 10) / 2;
        return Wrap(spacing: 10, runSpacing: 10, children: [
          for (var i = 0; i < items.length; i++)
            Container(
              width: items[i].$3.length > 22 ? box.maxWidth : w,
              padding: EdgeInsets.all(12),
              decoration: BoxDecoration(color: _tileColors[i % _tileColors.length].withValues(alpha: .08), borderRadius: BorderRadius.circular(16)),
              child: Row(children: [
                Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(color: _tileColors[i % _tileColors.length], borderRadius: BorderRadius.circular(11)),
                  child: Icon(items[i].$1, color: Colors.white, size: 19),
                ),
                SizedBox(width: 10),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(items[i].$2, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: ZColors.muted, fontSize: 11.5, fontWeight: FontWeight.w700)),
                    SizedBox(height: 1),
                    Text(items[i].$3, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14.5, color: ZColors.ink)),
                  ]),
                ),
              ]),
            ),
        ]);
      });

  Widget _chip(String t) => Container(
        padding: EdgeInsets.symmetric(horizontal: 13, vertical: 8),
        decoration: BoxDecoration(
          color: ZColors.soft,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: ZColors.brand.withValues(alpha: .22)),
        ),
        child: Text(t, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5, color: ZColors.ink)),
      );

  Widget _detail(IconData icon, String label, String value) => Padding(
        padding: EdgeInsets.only(bottom: 12),
        child: Row(children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(color: ZColors.tint(Color(0xFFF6EFFC)), borderRadius: BorderRadius.circular(12)),
            child: Icon(icon, color: ZColors.violet, size: 20),
          ),
          SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(tr(label), style: TextStyle(color: ZColors.muted, fontSize: 12, fontWeight: FontWeight.w600)),
              Text(tr(value), style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
            ]),
          ),
        ]),
      );

  IconData _icon(String k) {
    switch (k) {
      case 'work':
        return Icons.work_outline;
      case 'school':
        return Icons.school_outlined;
      case 'height':
        return Icons.height_rounded;
      case 'body':
        return Icons.accessibility_new_rounded;
      case 'ring':
        return Icons.favorite_outline;
      case 'child':
        return Icons.child_care_rounded;
      case 'faith':
        return Icons.self_improvement_rounded;
      case 'smoke':
        return Icons.smoke_free_rounded;
      case 'drink':
        return Icons.local_bar_outlined;
      default:
        return Icons.info_outline;
    }
  }

  void _message(Map<String, dynamic> u, Member m) {
    if (!requireAuth(context, trf('Create a free account to chat with {0}.', [m.name]))) return;
    if (!asBool(u['can_message'])) {
      showSnack(context, asStr(u['msg_privacy']) == 'matches' ? trf('{0} only accepts messages from matches. Like them — if they like you back, you can chat.', [m.name]) : trf('You cannot message {0}.', [m.name]), error: true);
      return;
    }
    push(context, ChatScreen(userId: m.id, preview: m));
  }

  Widget _actionBar(Map<String, dynamic> u, Member m) {
    final liked = asBool(u['liked']);
    final matched = asBool(u['matched']);
    final fav = asBool(u['favorite']);
    return Container(
      padding: EdgeInsets.fromLTRB(16, 12, 16, 12 + MediaQuery.of(context).padding.bottom),
      decoration: BoxDecoration(color: ZColors.card, border: Border(top: BorderSide(color: ZColors.line))),
      child: Row(children: [
        IconButton.outlined(onPressed: _fav, icon: Icon(fav ? Icons.bookmark : Icons.bookmark_border, color: fav ? ZColors.brand : ZColors.ink)),
        SizedBox(width: 8),
        if (!liked && !matched) ...[
          IconButton.outlined(onPressed: _acting ? null : () => _like('pass'), icon: Icon(Icons.close_rounded, color: ZColors.red)),
          SizedBox(width: 8),
          IconButton.outlined(onPressed: _acting ? null : () => _like('super'), icon: Icon(Icons.star_rounded, color: ZColors.blue)),
          SizedBox(width: 8),
          IconButton.outlined(onPressed: () => _message(u, m), icon: Icon(Icons.chat_bubble_rounded, color: ZColors.violet)),
          SizedBox(width: 8),
          Expanded(child: GradientButton(label: tr('Like'), icon: Icons.favorite_rounded, height: 48, loading: _acting, onPressed: () => _like('like'))),
        ] else
          Expanded(
            child: GradientButton(
              label: matched ? tr('Message') : tr('Send a message'),
              icon: Icons.chat_bubble_rounded,
              height: 48,
              onPressed: () => _message(u, m),
            ),
          ),
      ]),
    );
  }
}

Future<void> showReportSheet(BuildContext context, int userId, String name) {
  final reasons = context.read<AppState>().listOption('report_reason');
  String? reason;
  bool block = true;
  final details = TextEditingController();
  return showModalBottomSheet(
    context: context,
    isScrollControlled: true,
    backgroundColor: ZColors.sheet,
    shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, set) => Padding(
        padding: EdgeInsets.fromLTRB(20, 20, 20, 16 + MediaQuery.of(ctx).viewInsets.bottom),
        child: SingleChildScrollView(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
            Text(trf('Report {0}', [name]), style: TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
            SizedBox(height: 4),
            Text(trf('Reports are confidential. {0} won’t know it was you.', [name]), style: TextStyle(color: ZColors.muted)),
            SizedBox(height: 10),
            ...reasons.map((r) => RadioListTile<String>(
                  value: r,
                  groupValue: reason,
                  onChanged: (v) => set(() => reason = v),
                  title: Text(tr(r)),
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                )),
            TextField(controller: details, maxLines: 3, decoration: InputDecoration(hintText: tr('What happened? (optional)'))),
            CheckboxListTile(value: block, onChanged: (v) => set(() => block = v ?? true), title: Text(tr('Also block this member')), contentPadding: EdgeInsets.zero),
            SizedBox(height: 8),
            GradientButton(
              label: tr('Send report'),
              icon: Icons.flag_rounded,
              onPressed: () async {
                if (reason == null) {
                  showSnack(ctx, tr('Please choose a reason.'), error: true);
                  return;
                }
                try {
                  final r = await Api.post('report', {'id': userId, 'reason': reason, 'details': details.text, 'block': block});
                  if (!ctx.mounted) return;
                  Navigator.pop(ctx);
                  showSnack(context, r['message']?.toString() ?? tr('Thank you.'));
                } on ApiException catch (e) {
                  if (ctx.mounted) showSnack(ctx, e.message, error: true);
                }
              },
            ),
          ]),
        ),
      ),
    ),
  );
}
