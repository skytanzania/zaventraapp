import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'edit_profile_screen.dart';
import 'notifications_screen.dart';
import 'profile_screen.dart';
import 'search_screen.dart';

class DiscoverScreen extends StatefulWidget {
  const DiscoverScreen({super.key});
  @override
  State<DiscoverScreen> createState() => _DiscoverScreenState();
}

class _DiscoverScreenState extends State<DiscoverScreen> with SingleTickerProviderStateMixin {
  final List<Member> _cards = [];
  final Set<int> _seen = {};
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _likesLeft = -1;
  String? _vibe;
  bool _dnaSort = false;
  Offset _drag = Offset.zero;
  late final AnimationController _anim = AnimationController(vsync: this, duration: const Duration(milliseconds: 300));
  Animation<Offset>? _fly;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _anim.dispose();
    super.dispose();
  }

  Future<void> _load({bool reset = true}) async {
    if (reset) {
      setState(() {
        _loading = true;
        _error = null;
      });
    } else {
      if (_loadingMore) return;
      _loadingMore = true;
    }
    try {
      final q = <String, dynamic>{};
      if (_vibe != null) q['vibe'] = _vibe;
      if (_dnaSort) q['sort'] = 'dna';
      final r = await Api.get('discover', q);
      if (!mounted) return;
      final list = asMapList(r['users']).map((e) => Member(e)).toList();
      setState(() {
        if (reset) {
          _cards.clear();
          _seen.clear();
        }
        for (final m in list) {
          if (_seen.add(m.id)) _cards.add(m);
        }
        _likesLeft = asInt(r['likes_left']) ?? -1;
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        if (reset) _error = e.message;
        _loading = false;
      });
    } finally {
      _loadingMore = false;
    }
  }

  void _onPanUpdate(DragUpdateDetails d) {
    if (_busy || _fly != null) return;
    setState(() => _drag += d.delta);
  }

  void _onPanEnd(DragEndDetails d, Size size) {
    if (_busy || _fly != null) return;
    if (_drag.dx > size.width * .26) {
      _decide('like');
    } else if (_drag.dx < -size.width * .26) {
      _decide('pass');
    } else if (_drag.dy < -150) {
      _decide('super');
    } else {
      _snapBack();
    }
  }

  void _snapBack() {
    _fly = Tween<Offset>(begin: _drag, end: Offset.zero).animate(CurvedAnimation(parent: _anim, curve: Curves.easeOutBack));
    _anim.forward(from: 0).then((_) {
      if (!mounted) return;
      setState(() {
        _drag = Offset.zero;
        _fly = null;
      });
      _anim.reset();
    });
  }

  Future<void> _decide(String type) async {
    if (_cards.isEmpty || _busy) return;
    _busy = true;
    final m = _cards.first;
    final size = MediaQuery.of(context).size;
    final Offset end;
    if (type == 'like') {
      end = Offset(size.width * 1.5, _drag.dy + 60);
    } else if (type == 'pass') {
      end = Offset(-size.width * 1.5, _drag.dy + 60);
    } else {
      end = Offset(_drag.dx, -size.height * 1.1);
    }
    HapticFeedback.lightImpact();
    _fly = Tween<Offset>(begin: _drag, end: end).animate(CurvedAnimation(parent: _anim, curve: Curves.easeIn));
    await _anim.forward(from: 0);
    if (!mounted) return;
    setState(() {
      if (_cards.isNotEmpty && identical(_cards.first, m)) _cards.removeAt(0);
      _drag = Offset.zero;
      _fly = null;
    });
    _anim.reset();
    _busy = false;
    if (_cards.length < 5) _load(reset: false);
    try {
      final r = await Api.post('like', {'to': m.id, 'type': type});
      if (!mounted) return;
      setState(() => _likesLeft = asInt(r['likes_left']) ?? _likesLeft);
      if (r['match'] == true) {
        HapticFeedback.mediumImpact();
        showMatchDialog(context, Member.from(r['user']));
      } else if (type == 'super') {
        showSnack(context, 'Super Like sent to ${m.name} ⭐');
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _cards.insert(0, m));
      if (e.code == 'limit') {
        showPremiumUpsell(context, e.message);
      } else {
        showSnack(context, e.message, error: true);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    return Scaffold(
      body: SafeArea(
        child: Column(children: [
          _topBar(s),
          _filterBar(s),
          Expanded(child: _deck()),
          _actions(),
          if (_likesLeft >= 0)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Text('$_likesLeft free likes left today', style: const TextStyle(color: ZColors.muted, fontSize: 12.5, fontWeight: FontWeight.w600)),
            ),
        ]),
      ),
    );
  }

  Widget _topBar(AppState s) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 10, 8, 4),
      child: Row(children: [
        ClipRRect(borderRadius: BorderRadius.circular(11), child: Image.asset('assets/images/logo.png', width: 36, height: 36)),
        const SizedBox(width: 10),
        const Text('ZAVENTRA', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w900, letterSpacing: 2.5, color: ZColors.ink)),
        const Spacer(),
        IconButton(tooltip: 'Search', icon: const Icon(Icons.tune_rounded), onPressed: () => push(context, const SearchScreen())),
        IconButton(
          tooltip: 'Notifications',
          icon: Badge(isLabelVisible: s.unreadNotifications > 0, label: Text('${s.unreadNotifications}'), child: const Icon(Icons.notifications_none_rounded)),
          onPressed: () => push(context, const NotificationsScreen()),
        ),
      ]),
    );
  }

  Widget _filterBar(AppState s) {
    final vibes = s.vibes;
    return SizedBox(
      height: 46,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
        children: [
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: FilterChip(
              label: const Text('🧬 Values first'),
              selected: _dnaSort,
              onSelected: (v) {
                setState(() => _dnaSort = v);
                _load();
              },
            ),
          ),
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: ChoiceChip(
              label: const Text('All vibes'),
              selected: _vibe == null,
              onSelected: (_) {
                setState(() => _vibe = null);
                _load();
              },
            ),
          ),
          ...vibes.entries.map((e) => Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: Text(e.value),
                  selected: _vibe == e.key,
                  onSelected: (_) {
                    setState(() => _vibe = _vibe == e.key ? null : e.key);
                    _load();
                  },
                ),
              )),
        ],
      ),
    );
  }

  Widget _deck() {
    if (_loading) return const Loading();
    if (_error != null) return ErrorRetry(message: _error!, onRetry: _load);
    if (_cards.isEmpty) {
      return EmptyState(
        icon: Icons.public_rounded,
        title: "You've seen everyone for now",
        text: _vibe != null ? 'No one has this vibe right now. Try all vibes.' : 'Widen your age range or country — new members join every day.',
        action: Wrap(spacing: 10, runSpacing: 10, alignment: WrapAlignment.center, children: [
          FilledButton(onPressed: () => push(context, const EditProfileScreen(focusPrefs: true)).then((_) => _load()), child: const Text('Adjust preferences')),
          OutlinedButton(onPressed: _load, child: const Text('Refresh')),
        ]),
      );
    }
    return LayoutBuilder(builder: (context, c) {
      final size = Size(c.maxWidth, c.maxHeight);
      final top = _cards.first;
      return Padding(
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 4),
        child: Stack(children: [
          if (_cards.length > 1)
            Positioned.fill(
              child: Transform.scale(scale: .94, child: _SwipeCard(m: _cards[1], offset: Offset.zero, onInfo: () {})),
            ),
          Positioned.fill(
            child: GestureDetector(
              onPanUpdate: _onPanUpdate,
              onPanEnd: (d) => _onPanEnd(d, size),
              child: AnimatedBuilder(
                animation: _anim,
                builder: (context, _) {
                  final off = _fly?.value ?? _drag;
                  return Transform.translate(
                    offset: off,
                    child: Transform.rotate(
                      angle: off.dx / size.width * .35,
                      child: _SwipeCard(
                        m: top,
                        offset: off,
                        onInfo: () async {
                          final r = await push<String>(context, ProfileScreen(userId: top.id, preview: top));
                          if (r == 'done' && mounted) setState(() => _cards.removeWhere((c) => c.id == top.id));
                        },
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
        ]),
      );
    });
  }

  Widget _actions() {
    Widget btn(IconData icon, Color color, double size, String type, {bool gradient = false}) {
      return GestureDetector(
        onTap: _cards.isEmpty ? null : () => _decide(type),
        child: Container(
          width: size,
          height: size,
          decoration: BoxDecoration(
            color: gradient ? null : Colors.white,
            gradient: gradient ? zGradient : null,
            shape: BoxShape.circle,
            boxShadow: [BoxShadow(color: const Color(0xFF280A46).withValues(alpha: .16), blurRadius: 18, offset: const Offset(0, 8))],
          ),
          child: Icon(icon, color: gradient ? Colors.white : color, size: size * .44),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.fromLTRB(0, 10, 0, 8),
      child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        btn(Icons.close_rounded, ZColors.red, 64, 'pass'),
        const SizedBox(width: 22),
        btn(Icons.star_rounded, ZColors.blue, 52, 'super'),
        const SizedBox(width: 22),
        btn(Icons.favorite_rounded, ZColors.brand, 64, 'like', gradient: true),
      ]),
    );
  }
}

class _SwipeCard extends StatelessWidget {
  final Member m;
  final Offset offset;
  final VoidCallback onInfo;
  const _SwipeCard({required this.m, required this.offset, required this.onInfo});

  @override
  Widget build(BuildContext context) {
    final likeO = (offset.dx / 110).clamp(0.0, 1.0).toDouble();
    final nopeO = (-offset.dx / 110).clamp(0.0, 1.0).toDouble();
    final superO = offset.dx.abs() < 80 ? (-offset.dy / 140).clamp(0.0, 1.0).toDouble() : 0.0;
    final gh = goldenHours(myTzOffset(), m.tz);
    final chips = <Widget>[
      if (m.match != null) _chip('🧬 ${m.match}% values match'),
      if (m.vibeLabel != null) _chip(m.vibeLabel!),
      if (m.goal != null) _chip('💞 ${m.goal}'),
      if (gh != null && gh.diffHours != 0) _chip('🕰 ${gh.theirTime} for ${m.name}'),
      if (m.occupation != null) _chip('💼 ${m.occupation}'),
    ];
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(30),
        boxShadow: [BoxShadow(color: const Color(0xFF280A46).withValues(alpha: .28), blurRadius: 30, offset: const Offset(0, 16))],
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(30),
        child: Stack(fit: StackFit.expand, children: [
          NetImg(url: m.photo, name: m.name, seed: m.id, initialsSize: 110),
          const Positioned.fill(
            child: IgnorePointer(
              child: DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(begin: Alignment(0, -.1), end: Alignment.bottomCenter, colors: [Colors.transparent, Color(0xEB0F051C)]),
                ),
              ),
            ),
          ),
          if (m.blurred)
            Positioned(
              top: 70,
              left: 20,
              right: 20,
              child: Center(child: Pill('🔒 Soul First — photos unlock as you chat', color: Colors.white, bg: Colors.black.withValues(alpha: .45))),
            ),
          Positioned(
            top: 16,
            left: 16,
            child: Row(children: [
              if (m.boosted) Padding(padding: const EdgeInsets.only(right: 6), child: Pill('⚡ Boosted', color: Colors.white, bg: ZColors.gold.withValues(alpha: .9))),
              if (m.online) Pill('Online', icon: Icons.circle, color: Colors.white, bg: const Color(0xFF16A34A).withValues(alpha: .9), fontSize: 11.5),
            ]),
          ),
          Positioned(
            top: 12,
            right: 12,
            child: IconButton.filled(
              style: IconButton.styleFrom(backgroundColor: Colors.black.withValues(alpha: .35)),
              onPressed: onInfo,
              icon: const Icon(Icons.info_outline_rounded, color: Colors.white),
            ),
          ),
          Positioned(top: 54, left: 24, child: _stamp('LIKE', const Color(0xFF22C55E), -0.25, likeO)),
          Positioned(top: 54, right: 24, child: _stamp('NOPE', ZColors.red, 0.25, nopeO)),
          Positioned(bottom: 200, left: 0, right: 0, child: Center(child: _stamp('SUPER', ZColors.blue, 0, superO))),
          Positioned(
            left: 20,
            right: 20,
            bottom: 20,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
              Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Flexible(child: Text(m.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w900))),
                if (m.age != null) Text('  ${m.age}', style: const TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w400)),
                if (m.verified) const Padding(padding: EdgeInsets.only(left: 6, bottom: 4), child: Icon(Icons.verified, color: Color(0xFF60B8FF), size: 24)),
              ]),
              const SizedBox(height: 4),
              Row(children: [
                const Icon(Icons.location_on_rounded, color: Colors.white70, size: 16),
                const SizedBox(width: 4),
                Flexible(
                  child: Text(m.place + (m.distance != null ? ' · ${m.distance} km away' : ''),
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 14.5)),
                ),
              ]),
              if (chips.isNotEmpty) ...[const SizedBox(height: 10), Wrap(spacing: 6, runSpacing: 6, children: chips)],
              if (m.headline != null) ...[
                const SizedBox(height: 10),
                Text(m.headline!, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withValues(alpha: .9), fontSize: 14, height: 1.35)),
              ],
            ]),
          ),
        ]),
      ),
    );
  }

  Widget _chip(String t) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(color: Colors.white.withValues(alpha: .2), borderRadius: BorderRadius.circular(20)),
        child: Text(t, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5)),
      );

  Widget _stamp(String t, Color c, double angle, double opacity) => Opacity(
        opacity: opacity,
        child: Transform.rotate(
          angle: angle,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
            decoration: BoxDecoration(border: Border.all(color: c, width: 4), borderRadius: BorderRadius.circular(12)),
            child: Text(t, style: TextStyle(color: c, fontSize: 32, fontWeight: FontWeight.w900, letterSpacing: 2)),
          ),
        ),
      );
}
