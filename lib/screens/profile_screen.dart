import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/i18n.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'chat_screen.dart';
import 'dna_screen.dart';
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

  @override
  void initState() {
    super.initState();
    _load();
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
    if (_error != null) return Scaffold(appBar: AppBar(), body: ErrorRetry(message: _error!, onRetry: () {
      setState(() => _error = null);
      _load();
    }));
    final u = _u;
    if (u == null) {
      return Scaffold(
        appBar: AppBar(title: Text(widget.preview?.name ?? '')),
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
                if (m.score != null && !isMe) Pill(trf('✨ {0}% match', [m.score]), color: Colors.white, bg: ZColors.brand),
                if (asBool(kind['badge'])) Pill(tr('💚 Kind Replier'), color: ZColors.greenText, bg: ZColors.tint(Color(0xFFE7F8EE))),
                if (asInt(kind['reply_rate']) != null) Pill(trf('Replies to {0}% of first messages', [asInt(kind['reply_rate'])]), icon: Icons.reply_rounded),
                if (m.vibeLabel != null) Pill(m.vibeLabel!, bg: ZColors.tint(Color(0xFFFFF3DC)), color: ZColors.amberText),
                if (m.goal != null) Pill('💞 ${m.goal}'),
              ]),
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
              if (asStr(u['bio']) != null)
                ZCard(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  SectionTitle(isMe ? tr('About me') : trf('About {0}', [m.name]), icon: Icons.person_outline),
                  Text(asStr(u['bio'])!, style: TextStyle(fontSize: 15, height: 1.5, color: Color(0xFF3A3150))),
                ])),
              if (m.interests.isNotEmpty)
                ZCard(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  SectionTitle(tr('Interests'), icon: Icons.interests_outlined),
                  Wrap(spacing: 8, runSpacing: 8, children: m.interests.map((t) => Pill(t)).toList()),
                ])),
              if (details.isNotEmpty || asStrList(u['languages']).isNotEmpty)
                ZCard(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  SectionTitle(tr('Details'), icon: Icons.list_alt_rounded),
                  if (asStr(u['gender_label']) != null) _detail(Icons.wc_rounded, tr('Gender'), asStr(u['gender_label'])!),
                  if (asStr(u['looking_for_label']) != null) _detail(Icons.favorite_border, tr('Interested in'), asStr(u['looking_for_label'])!),
                  ...details.map((d) => _detail(_icon(asStr(d['icon']) ?? ''), asStr(d['label']) ?? '', asStr(d['value']) ?? '')),
                  if (asStrList(u['languages']).isNotEmpty) _detail(Icons.translate_rounded, tr('Languages'), asStrList(u['languages']).join(', ')),
                ])),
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
