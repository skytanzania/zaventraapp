import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/i18n.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/gifts_ui.dart';
import '../ui/notif_bell.dart';
import 'chat_screen.dart';
import 'edit_profile_screen.dart';
import 'profile_screen.dart';
import 'search_screen.dart';
import 'spark_screen.dart';

class DiscoverScreen extends StatefulWidget {
  const DiscoverScreen({super.key});
  @override
  State<DiscoverScreen> createState() => _DiscoverScreenState();
}

class _DiscoverScreenState extends State<DiscoverScreen> with SingleTickerProviderStateMixin {
  final List<Member> _cards = [];
  final Set<int> _seen = {};
  // Endless deck: after everyone has been seen, the server starts new rounds (loop).
  int _round = 0, _offset = 0, _curRound = 0;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _likesLeft = -1;
  String? _vibe;
  bool _dnaSort = false;
  bool _nearby = false;
  double _radius = 50;
  bool? _wasLoggedIn;
  Offset _drag = Offset.zero;
  late final AnimationController _anim = AnimationController(vsync: this, duration: Duration(milliseconds: 300));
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
      final s = context.read<AppState>();
      final q = <String, dynamic>{};
      if (_vibe != null) q['vibe'] = _vibe;
      if (_dnaSort) q['sort'] = 'dna';
      if (reset) {
        _round = 0;
        _offset = 0;
        _curRound = 0;
      }
      if (s.loggedIn) {
        q['round'] = _round;
        q['offset'] = _offset;
      }
      if (_nearby) {
        q['mode'] = 'nearby';
        q['radius'] = _radius.round();
      }
      if (!s.loggedIn) {
        q['gender'] = s.guestLookingFor;
        if (s.lat != null) {
          q['lat'] = s.lat;
          q['lng'] = s.lng;
        }
        if (!reset) q['offset'] = _seen.length;
      }
      final r = await Api.get('discover', q);
      if (!mounted) return;
      s.addAutoMatches(r['auto_matches']);
      final list = asMapList(r['users']).map((e) => Member(e)).toList();
      final loop = asBool(r['loop']);
      final round = asInt(r['round']) ?? 0;
      final newRound = loop && (round != _curRound || !s.loggedIn);
      _round = asInt(r['next_round']) ?? 0;
      _offset = asInt(r['next_offset']) ?? 0;
      setState(() {
        if (reset) {
          _cards.clear();
          _seen.clear();
        }
        if (newRound) {
          // a new round may show people again — except those still on the deck
          _seen
            ..clear()
            ..addAll(_cards.map((c) => c.id));
          _curRound = round;
        }
        for (final m in list) {
          if (_seen.add(m.id)) _cards.add(m);
        }
        _likesLeft = asInt(r['likes_left']) ?? -1;
        _loading = false;
      });
      if (newRound && list.isNotEmpty && mounted && (reset || _cards.length <= list.length)) {
        showSnack(context, tr("You've seen everyone — here they are again 🔁"));
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'location') {
        final ok = await context.read<AppState>().updateLocation(prompt: true);
        if (ok && mounted) return _load(reset: reset);
        if (mounted) setState(() => _nearby = false);
      }
      setState(() {
        if (reset) _error = e.message;
        _loading = false;
      });
    } finally {
      _loadingMore = false;
    }
  }

  Future<void> _toggleNearby(bool on) async {
    if (on) {
      final s = context.read<AppState>();
      final ok = await s.updateLocation(prompt: true);
      if (!mounted) return;
      if (!ok) {
        showSnack(context, tr('Turn on location so we can show people near you.'), error: true);
        return;
      }
      final r = await showModalBottomSheet<double>(
        context: context,
        backgroundColor: ZColors.sheet,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
        builder: (ctx) => _RadiusSheet(initial: _radius),
      );
      if (r == null || !mounted) return;
      _radius = r;
    }
    setState(() => _nearby = on);
    _load();
  }

  void _message(Member m) {
    if (!requireAuth(context, trf('Create a free account to chat with {0}.', [m.name]))) return;
    push(context, ChatScreen(userId: m.id, preview: m));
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
    final guest = !context.read<AppState>().loggedIn;
    if (guest && type != 'pass') {
      _snapBack();
      requireAuth(context, type == 'super' ? tr('Create a free account to send a Super Like.') : trf('Create a free account to like {0} — if they like you back, it’s a match!', [_cards.first.name]));
      return;
    }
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
    if (guest) return;
    try {
      final r = await Api.post('like', {'to': m.id, 'type': type});
      if (!mounted) return;
      setState(() => _likesLeft = asInt(r['likes_left']) ?? _likesLeft);
      if (r['match'] == true) {
        HapticFeedback.mediumImpact();
        showMatchDialog(context, Member.from(r['user']));
      } else if (type == 'super') {
        showSnack(context, trf('Super Like sent to {0} ⭐', [m.name]));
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
    if (_wasLoggedIn != null && _wasLoggedIn != s.loggedIn) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load();
      });
    }
    _wasLoggedIn = s.loggedIn;
    return Scaffold(
      body: SafeArea(
        child: Column(children: [
          _topBar(s),
          _filterBar(s),
          Expanded(child: _deck()),
          _actions(),
          if (_likesLeft >= 0)
            Padding(
              padding: EdgeInsets.only(bottom: 6),
              child: Text(trf('{0} free likes left today', [_likesLeft]), style: TextStyle(color: ZColors.muted, fontSize: 12.5, fontWeight: FontWeight.w600)),
            ),
        ]),
      ),
    );
  }

  Widget _topBar(AppState s) {
    return Padding(
      padding: EdgeInsets.fromLTRB(18, 10, 8, 4),
      child: Row(children: [
        ClipRRect(borderRadius: BorderRadius.circular(11), child: Image.asset('assets/images/logo.png', width: 36, height: 36)),
        SizedBox(width: 10),
        Text(tr('ZAVENTRA'), style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, letterSpacing: 2.2, color: ZColors.ink)),
        Spacer(),
        IconButton(tooltip: tr('Daily Spark'), icon: Icon(Icons.bolt_rounded, size: 28, color: ZColors.gold), onPressed: () => push(context, SparkScreen())),
        IconButton(tooltip: tr('Search'), icon: Icon(Icons.search_rounded, size: 28), onPressed: () => push(context, SearchScreen())),
        if (s.loggedIn)
          NotifBell(size: 28)
        else
          Padding(
            padding: EdgeInsets.only(right: 6),
            child: FilledButton(onPressed: () => showAuthSheet(context, tr('Create a free account to like, match and chat.')), child: Text(tr('Sign in'))),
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
        padding: EdgeInsets.symmetric(horizontal: 14, vertical: 4),
        children: [
          Padding(
            padding: EdgeInsets.only(right: 8),
            child: FilterChip(
              label: Text(_nearby ? trf('📍 Within {0} km', [_radius.round()]) : tr('📍 Nearby')),
              selected: _nearby,
              onSelected: _toggleNearby,
            ),
          ),
          if (!s.loggedIn)
            ...s.assocOption('looking_for').entries.map((e) => Padding(
                  padding: EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(tr(e.value)),
                    selected: s.guestLookingFor == e.key,
                    onSelected: (_) {
                      s.setGuestLookingFor(e.key);
                      _load();
                    },
                  ),
                )),
          if (s.loggedIn)
          Padding(
            padding: EdgeInsets.only(right: 8),
            child: FilterChip(
              label: Text(tr('🧬 Values first')),
              selected: _dnaSort,
              onSelected: (v) {
                setState(() => _dnaSort = v);
                _load();
              },
            ),
          ),
          Padding(
            padding: EdgeInsets.only(right: 8),
            child: ChoiceChip(
              label: Text(tr('All vibes')),
              selected: _vibe == null,
              onSelected: (_) {
                setState(() => _vibe = null);
                _load();
              },
            ),
          ),
          ...vibes.entries.map((e) => Padding(
                padding: EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: Text(tr(e.value)),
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
    if (_loading) return Loading();
    if (_error != null) return ErrorRetry(message: _error!, onRetry: _load);
    if (_cards.isEmpty) {
      return EmptyState(
        icon: Icons.public_rounded,
        title: tr("You've seen everyone for now"),
        text: _nearby
            ? trf('No one new within {0} km right now. Try a bigger distance.', [_radius.round()])
            : _vibe != null
                ? tr('No one has this vibe right now. Try all vibes.')
                : tr('Widen your age range or country — new members join every day.'),
        action: Wrap(spacing: 10, runSpacing: 10, alignment: WrapAlignment.center, children: [
          if (_nearby) FilledButton(onPressed: () => _toggleNearby(true), child: Text(tr('Change distance')))
          else if (context.read<AppState>().loggedIn) FilledButton(onPressed: () => push(context, EditProfileScreen(focusPrefs: true)).then((_) => _load()), child: Text(tr('Adjust preferences'))),
          OutlinedButton(onPressed: _load, child: Text(tr('Refresh'))),
        ]),
      );
    }
    return LayoutBuilder(builder: (context, c) {
      final size = Size(c.maxWidth, c.maxHeight);
      final top = _cards.first;
      return Padding(
        padding: EdgeInsets.fromLTRB(14, 6, 14, 4),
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
            color: gradient ? null : ZColors.card,
            gradient: gradient ? zGradient : null,
            shape: BoxShape.circle,
            boxShadow: [BoxShadow(color: Color(0xFF280A46).withValues(alpha: .16), blurRadius: 18, offset: Offset(0, 8))],
          ),
          child: Icon(icon, color: gradient ? Colors.white : color, size: size * .44),
        ),
      );
    }

    return Padding(
      padding: EdgeInsets.fromLTRB(0, 10, 0, 8),
      child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        btn(Icons.close_rounded, ZColors.red, 62, 'pass'),
        SizedBox(width: 16),
        btn(Icons.star_rounded, ZColors.blue, 50, 'super'),
        SizedBox(width: 16),
        GestureDetector(
          onTap: _cards.isEmpty ? null : () => _message(_cards.first),
          child: Container(
            width: 50,
            height: 50,
            decoration: BoxDecoration(
              color: ZColors.card,
              shape: BoxShape.circle,
              boxShadow: [BoxShadow(color: Color(0xFF280A46).withValues(alpha: .16), blurRadius: 18, offset: Offset(0, 8))],
            ),
            child: Icon(Icons.chat_bubble_rounded, color: ZColors.violet, size: 23),
          ),
        ),
        SizedBox(width: 16),
        btn(Icons.favorite_rounded, ZColors.brand, 62, 'like', gradient: true),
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
      if (m.vibeLabel != null) _chip(m.vibeLabel!),
      if (m.goal != null) _chip('💞 ${m.goal}'),
      if (gh != null && gh.diffHours != 0) _chip(trf('🕰 {0} for {1}', [gh.theirTime, m.name])),
      if (m.occupation != null) _chip('💼 ${m.occupation}'),
    ];
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(30),
        boxShadow: [BoxShadow(color: Color(0xFF280A46).withValues(alpha: .28), blurRadius: 30, offset: Offset(0, 16))],
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(30),
        child: Stack(fit: StackFit.expand, children: [
          NetImg(url: m.photo, name: m.name, seed: m.id, initialsSize: 110),
          Positioned.fill(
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
              child: Center(child: Pill(tr('🔒 Soul First — photos unlock as you chat'), color: Colors.white, bg: Colors.black.withValues(alpha: .45))),
            ),
          Positioned(
            top: 16,
            left: 16,
            child: Row(children: [
              if (m.spotlight) Padding(padding: EdgeInsets.only(right: 6), child: Pill(tr('🎁 Top gifted'), color: Colors.white, bg: ZColors.brand.withValues(alpha: .92)))
              else if (m.boosted) Padding(padding: EdgeInsets.only(right: 6), child: Pill(tr('⚡ Boosted'), color: Colors.white, bg: ZColors.gold.withValues(alpha: .9))),
              if (m.online) Pill(tr('Online'), icon: Icons.circle, color: Colors.white, bg: Color(0xFF16A34A).withValues(alpha: .9), fontSize: 11.5),
            ]),
          ),
          Positioned(
            top: 12,
            right: 12,
            child: IconButton.filled(
              style: IconButton.styleFrom(backgroundColor: Colors.black.withValues(alpha: .35)),
              onPressed: onInfo,
              icon: Icon(Icons.info_outline_rounded, color: Colors.white),
            ),
          ),
          Positioned(top: 54, left: 24, child: _stamp('LIKE', Color(0xFF22C55E), -0.25, likeO)),
          Positioned(top: 54, right: 24, child: _stamp('NOPE', ZColors.red, 0.25, nopeO)),
          Positioned(bottom: 200, left: 0, right: 0, child: Center(child: _stamp('SUPER', ZColors.blue, 0, superO))),
          Positioned(
            left: 20,
            right: 20,
            bottom: 20,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
              Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Flexible(child: Text(m.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w900))),
                if (m.age != null) Text('  ${m.age}', style: TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w400)),
                if (m.verified) Padding(padding: EdgeInsets.only(left: 6, bottom: 4), child: Icon(Icons.verified, color: Color(0xFF60B8FF), size: 24)),
              ]),
              SizedBox(height: 4),
              Row(children: [
                Text(m.flag, style: TextStyle(fontSize: 16)),
                SizedBox(width: 6),
                Flexible(
                  child: Text(m.place + (m.distanceText != null ? trf(' · {0} away', [m.distanceText]) : ''),
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white, fontSize: 14.5)),
                ),
              ]),
              if (chips.isNotEmpty) ...[SizedBox(height: 10), Wrap(spacing: 6, runSpacing: 6, children: chips)],
              if (m.headline != null) ...[
                SizedBox(height: 10),
                Text(m.headline!, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withValues(alpha: .9), fontSize: 14, height: 1.35)),
              ],
            ]),
          ),
          Positioned.fill(child: GiftFrame(on: m.giftFrame, radius: 30)),
        ]),
      ),
    );
  }

  Widget _chip(String t) => Container(
        padding: EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(color: Colors.white.withValues(alpha: .2), borderRadius: BorderRadius.circular(20)),
        child: Text(t, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5)),
      );

  Widget _stamp(String t, Color c, double angle, double opacity) => Opacity(
        opacity: opacity,
        child: Transform.rotate(
          angle: angle,
          child: Container(
            padding: EdgeInsets.symmetric(horizontal: 12, vertical: 4),
            decoration: BoxDecoration(border: Border.all(color: c, width: 4), borderRadius: BorderRadius.circular(12)),
            child: Text(t, style: TextStyle(color: c, fontSize: 32, fontWeight: FontWeight.w900, letterSpacing: 2)),
          ),
        ),
      );
}

class _RadiusSheet extends StatefulWidget {
  final double initial;
  const _RadiusSheet({required this.initial});
  @override
  State<_RadiusSheet> createState() => _RadiusSheetState();
}

class _RadiusSheetState extends State<_RadiusSheet> {
  late double _v = widget.initial;
  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(24, 24, 24, 12),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(tr('📍 People near you'), style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900)),
          SizedBox(height: 6),
          Text(tr('Nearest people are always shown first. Choose how far to look:'), style: TextStyle(color: ZColors.muted)),
          SizedBox(height: 16),
          Text(trf('Within {0} km', [_v.round()]), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          Slider(value: _v, min: 2, max: 300, divisions: 149, label: '${_v.round()} km', onChanged: (x) => setState(() => _v = x)),
          SizedBox(height: 8),
          GradientButton(label: tr('Show people nearby'), icon: Icons.near_me_rounded, onPressed: () => Navigator.pop(context, _v)),
        ]),
      ),
    );
  }
}
