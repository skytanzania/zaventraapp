import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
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
    if (!requireAuth(context, 'Create a free account to like ${_u?['name'] ?? 'members'} — if they like you back, it’s a match!')) return;
    final fromDeck = widget.preview != null && !(asBool(_u?['liked']) || asBool(_u?['matched']));
    setState(() => _acting = true);
    try {
      final r = await Api.post('like', {'to': widget.userId, 'type': type});
      if (!mounted) return;
      if (r['match'] == true) {
        await showMatchDialog(context, Member.from(r['user']));
      } else if (type != 'pass') {
        showSnack(context, type == 'super' ? 'Super Like sent ⭐' : 'Like sent ❤');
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
    if (!requireAuth(context, 'Create a free account to save favorites.')) return;
    try {
      final r = await Api.post('fav', {'id': widget.userId});
      if (!mounted) return;
      setState(() => _u!['favorite'] = r['favorite'] == true);
      showSnack(context, r['favorite'] == true ? 'Saved to favorites' : 'Removed from favorites');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _block(String name) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text('Block $name?'),
        content: const Text('They will not be able to see your profile or message you. You can unblock them in Settings.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Block')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await Api.post('block', {'id': widget.userId});
      if (!mounted) return;
      showSnack(context, '$name has been blocked.');
      Navigator.pop(context, 'done');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _unmatch(String name) async {
    try {
      await Api.post('unmatch', {'id': widget.userId});
      if (!mounted) return;
      showSnack(context, 'You unmatched $name.');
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
        body: const Loading(),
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
            padding: const EdgeInsets.all(6),
            child: CircleAvatar(backgroundColor: Colors.black38, child: IconButton(icon: const Icon(Icons.arrow_back, color: Colors.white), onPressed: () => Navigator.pop(context))),
          ),
          actions: [
            if (!isMe)
              Padding(
                padding: const EdgeInsets.only(right: 6),
                child: CircleAvatar(
                  backgroundColor: Colors.black38,
                  child: PopupMenuButton<String>(
                    icon: const Icon(Icons.more_vert, color: Colors.white),
                    onSelected: (v) {
                      if (!requireAuth(context)) return;
                      if (v == 'report') showReportSheet(context, widget.userId, m.name);
                      if (v == 'block') _block(m.name);
                      if (v == 'unmatch') _unmatch(m.name);
                      if (v == 'date') push(context, SafeDateFormScreen(withMember: m));
                    },
                    itemBuilder: (_) => [
                      const PopupMenuItem(value: 'date', child: Text('Plan a Safe Date')),
                      if (asBool(u['matched'])) const PopupMenuItem(value: 'unmatch', child: Text('Unmatch')),
                      const PopupMenuItem(value: 'report', child: Text('Report')),
                      const PopupMenuItem(value: 'block', child: Text('Block')),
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
                          margin: const EdgeInsets.symmetric(horizontal: 2),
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
                    child: Pill('🔒 Soul First: photos unlock after you both send 3 messages', color: Colors.white, bg: Colors.black.withValues(alpha: .5)),
                  ),
                ),
            ]),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(18, 18, 18, 120),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Flexible(child: Text(m.nameAge, style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: -.5))),
                if (m.verified) const Padding(padding: EdgeInsets.only(left: 6), child: Icon(Icons.verified, color: ZColors.blue, size: 24)),
                if (m.premium) const Padding(padding: EdgeInsets.only(left: 8), child: PremiumBadge()),
              ]),
              const SizedBox(height: 4),
              Row(children: [
                Text(m.flag, style: const TextStyle(fontSize: 18)),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(m.place.isEmpty ? 'Somewhere on Earth' : m.place,
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: ZColors.ink, fontWeight: FontWeight.w600, fontSize: 15)),
                ),
              ]),
              const SizedBox(height: 6),
              Wrap(spacing: 14, runSpacing: 4, children: [
                if (m.distanceText != null)
                  Row(mainAxisSize: MainAxisSize.min, children: [
                    const Icon(Icons.near_me_rounded, size: 15, color: ZColors.muted),
                    const SizedBox(width: 4),
                    Text('${m.distanceText} away', style: const TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600)),
                  ]),
                if ((m.lastSeen ?? '').isNotEmpty)
                  Row(mainAxisSize: MainAxisSize.min, children: [
                    Icon(Icons.circle, size: 9, color: m.online ? ZColors.ok : const Color(0xFFB8BCC8)),
                    const SizedBox(width: 5),
                    Text(m.lastSeen!, style: TextStyle(color: m.online ? ZColors.ok : ZColors.muted, fontWeight: FontWeight.w600)),
                  ]),
              ]),
              const SizedBox(height: 12),
              Wrap(spacing: 8, runSpacing: 8, children: [
                if (m.score != null && !isMe) Pill('✨ ${m.score}% match', color: Colors.white, bg: ZColors.brand),
                if (asBool(kind['badge'])) const Pill('💚 Kind Replier', color: Color(0xFF166534), bg: Color(0xFFE7F8EE)),
                if (asInt(kind['reply_rate']) != null) Pill('Replies to ${asInt(kind['reply_rate'])}% of first messages', icon: Icons.reply_rounded),
                if (m.vibeLabel != null) Pill(m.vibeLabel!, bg: const Color(0xFFFFF3DC), color: const Color(0xFF92400E)),
                if (m.goal != null) Pill('💞 ${m.goal}'),
              ]),
              if (m.headline != null) ...[
                const SizedBox(height: 16),
                Text('“${m.headline}”', style: const TextStyle(fontSize: 17, fontStyle: FontStyle.italic, color: Color(0xFF4B4263))),
              ],
              const SizedBox(height: 18),
              if (!isMe) _dnaCard(m, myDna),
              if (gh != null) _goldenCard(gh, m.name),
              if (asStr(u['spark_answer']) != null)
                ZCard(
                  gradient: zGradient,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    const Text("TODAY'S SPARK ✨", style: TextStyle(color: Colors.white70, fontWeight: FontWeight.w800, fontSize: 12, letterSpacing: 1)),
                    const SizedBox(height: 6),
                    Text(asStr(u['spark_answer'])!, style: const TextStyle(color: Colors.white, fontSize: 17, fontWeight: FontWeight.w700)),
                  ]),
                ),
              if (asStr(u['bio']) != null)
                ZCard(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  SectionTitle(isMe ? 'About me' : 'About ${m.name}', icon: Icons.person_outline),
                  Text(asStr(u['bio'])!, style: const TextStyle(fontSize: 15, height: 1.5, color: Color(0xFF3A3150))),
                ])),
              if (m.interests.isNotEmpty)
                ZCard(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const SectionTitle('Interests', icon: Icons.interests_outlined),
                  Wrap(spacing: 8, runSpacing: 8, children: m.interests.map((t) => Pill(t)).toList()),
                ])),
              if (details.isNotEmpty || asStrList(u['languages']).isNotEmpty)
                ZCard(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const SectionTitle('Details', icon: Icons.list_alt_rounded),
                  if (asStr(u['gender_label']) != null) _detail(Icons.wc_rounded, 'Gender', asStr(u['gender_label'])!),
                  if (asStr(u['looking_for_label']) != null) _detail(Icons.favorite_border, 'Interested in', asStr(u['looking_for_label'])!),
                  ...details.map((d) => _detail(_icon(asStr(d['icon']) ?? ''), asStr(d['label']) ?? '', asStr(d['value']) ?? '')),
                  if (asStrList(u['languages']).isNotEmpty) _detail(Icons.translate_rounded, 'Languages', asStrList(u['languages']).join(', ')),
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
        onTap: () => push(context, const DnaScreen()).then((_) => _load()),
        child: Row(children: [
          const Text('🧬', style: TextStyle(fontSize: 30)),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              myDna == null || !myDna.contains(RegExp('[1-4]')) ? 'Take the 1-minute Values DNA quiz to see how much you share with ${m.name}.' : '${m.name} hasn’t taken the Values DNA quiz yet.',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
          ),
          const Icon(Icons.chevron_right),
        ]),
      );
    }
    return ZCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Text('🧬', style: TextStyle(fontSize: 26)),
          const SizedBox(width: 10),
          const Expanded(child: Text('Values DNA match', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
          Text('$match%', style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w900, color: ZColors.brand)),
        ]),
        const SizedBox(height: 10),
        ClipRRect(
          borderRadius: BorderRadius.circular(10),
          child: LinearProgressIndicator(value: match / 100, minHeight: 10, backgroundColor: ZColors.line, color: ZColors.brand),
        ),
        const SizedBox(height: 8),
        Text(match >= 80 ? 'You see life in a very similar way.' : match >= 60 ? 'Plenty in common — and enough to talk about.' : 'Opposites attract? Worth a conversation.',
            style: const TextStyle(color: ZColors.muted)),
      ]),
    );
  }

  Widget _goldenCard(GoldenHours gh, String name) {
    return ZCard(
      color: const Color(0xFFFFF8EB),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const SectionTitle('Golden Hours', icon: Icons.wb_sunny_rounded),
        Text("It's ${gh.theirTime} for $name now · ${gh.diffText}", style: const TextStyle(fontWeight: FontWeight.w700)),
        const SizedBox(height: 6),
        Text(
          gh.hours > 0 ? 'You are both usually awake ${gh.hours.toStringAsFixed(gh.hours % 1 == 0 ? 0 : 1)} h a day: ${gh.rangesText} (your time). Best time to chat!' : 'Your waking hours barely overlap — leave a message and they’ll see it in the morning.',
          style: const TextStyle(color: Color(0xFF92400E), height: 1.4),
        ),
      ]),
    );
  }

  Widget _detail(IconData icon, String label, String value) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Row(children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(color: const Color(0xFFF6EFFC), borderRadius: BorderRadius.circular(12)),
            child: Icon(icon, color: ZColors.violet, size: 20),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(label, style: const TextStyle(color: ZColors.muted, fontSize: 12, fontWeight: FontWeight.w600)),
              Text(value, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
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
    if (!requireAuth(context, 'Create a free account to chat with ${m.name}.')) return;
    if (!asBool(u['can_message'])) {
      showSnack(context, asStr(u['msg_privacy']) == 'matches' ? '${m.name} only accepts messages from matches. Like them — if they like you back, you can chat.' : 'You cannot message ${m.name}.', error: true);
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
      decoration: const BoxDecoration(color: Colors.white, border: Border(top: BorderSide(color: ZColors.line))),
      child: Row(children: [
        IconButton.outlined(onPressed: _fav, icon: Icon(fav ? Icons.bookmark : Icons.bookmark_border, color: fav ? ZColors.brand : ZColors.ink)),
        const SizedBox(width: 8),
        if (!liked && !matched) ...[
          IconButton.outlined(onPressed: _acting ? null : () => _like('pass'), icon: const Icon(Icons.close_rounded, color: ZColors.red)),
          const SizedBox(width: 8),
          IconButton.outlined(onPressed: _acting ? null : () => _like('super'), icon: const Icon(Icons.star_rounded, color: ZColors.blue)),
          const SizedBox(width: 8),
          IconButton.outlined(onPressed: () => _message(u, m), icon: const Icon(Icons.chat_bubble_rounded, color: ZColors.violet)),
          const SizedBox(width: 8),
          Expanded(child: GradientButton(label: 'Like', icon: Icons.favorite_rounded, height: 48, loading: _acting, onPressed: () => _like('like'))),
        ] else
          Expanded(
            child: GradientButton(
              label: matched ? 'Message' : 'Send a message',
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
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, set) => Padding(
        padding: EdgeInsets.fromLTRB(20, 20, 20, 16 + MediaQuery.of(ctx).viewInsets.bottom),
        child: SingleChildScrollView(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
            Text('Report $name', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
            const SizedBox(height: 4),
            Text('Reports are confidential. $name won’t know it was you.', style: const TextStyle(color: ZColors.muted)),
            const SizedBox(height: 10),
            ...reasons.map((r) => RadioListTile<String>(
                  value: r,
                  groupValue: reason,
                  onChanged: (v) => set(() => reason = v),
                  title: Text(r),
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                )),
            TextField(controller: details, maxLines: 3, decoration: const InputDecoration(hintText: 'What happened? (optional)')),
            CheckboxListTile(value: block, onChanged: (v) => set(() => block = v ?? true), title: const Text('Also block this member'), contentPadding: EdgeInsets.zero),
            const SizedBox(height: 8),
            GradientButton(
              label: 'Send report',
              icon: Icons.flag_rounded,
              onPressed: () async {
                if (reason == null) {
                  showSnack(ctx, 'Please choose a reason.', error: true);
                  return;
                }
                try {
                  final r = await Api.post('report', {'id': userId, 'reason': reason, 'details': details.text, 'block': block});
                  if (!ctx.mounted) return;
                  Navigator.pop(ctx);
                  showSnack(context, r['message']?.toString() ?? 'Thank you.');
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
