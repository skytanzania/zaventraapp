import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/cache.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'profile_screen.dart';

/// Everyone on ZAVENTRA as a fast, filterable grid: For you (Smart Match), Nearby, Online, New, Verified.
class PeopleScreen extends StatefulWidget {
  const PeopleScreen({super.key});
  @override
  State<PeopleScreen> createState() => _PeopleScreenState();
}

class _PeopleScreenState extends State<PeopleScreen> {
  static const _tabs = <String, String>{
    'foryou': '✨ For you',
    'nearby': '📍 Nearby',
    'online': '🟢 Online now',
    'new': '👋 New',
    'verified': '✔ Verified',
  };

  final List<Member> _list = [];
  final _scroll = ScrollController();
  final _q = TextEditingController();
  String _tab = 'foryou';
  String? _gender;
  String? _country;
  RangeValues _ages = const RangeValues(18, 99);
  double _radius = 100;
  bool _loading = true;
  bool _loadingMore = false;
  bool _hasMore = false;
  bool _hasLocation = true;
  String? _error;
  int _total = 0;
  int _req = 0;
  bool? _wasLoggedIn;
  double? _lastLat;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 1200) _loadMore();
    });
    _load(fromCache: true);
  }

  @override
  void dispose() {
    _scroll.dispose();
    _q.dispose();
    super.dispose();
  }

  String get _gend => _gender ?? 'everyone';

  bool get _defaultFilters => _gender == null && _country == null && _ages.start == 18 && _ages.end == 99 && _q.text.trim().isEmpty;

  String get _cacheKey => 'people_${context.read<AppState>().myId}_$_tab';

  Map<String, dynamic> _params(int offset) {
    final s = context.read<AppState>();
    return {
      'tab': _tab,
      'gender': _gend,
      'min': _ages.start.round(),
      'max': _ages.end.round(),
      if (_country != null) 'country': _country,
      if (_q.text.trim().isNotEmpty) 'q': _q.text.trim(),
      if (_tab == 'nearby') 'radius': _radius.round(),
      if (!s.loggedIn && s.lat != null) 'lat': s.lat,
      if (!s.loggedIn && s.lng != null) 'lng': s.lng,
      'offset': offset,
      'limit': 30,
    };
  }

  void _apply(Map<String, dynamic> r, {bool append = false}) {
    final items = asMapList(r['users']).map((e) => Member(e)).toList();
    if (!append) _list.clear();
    final seen = _list.map((e) => e.id).toSet();
    for (final m in items) {
      if (seen.add(m.id)) _list.add(m);
    }
    _hasMore = asBool(r['has_more']);
    _hasLocation = asBool(r['has_location']);
    _total = asInt(r['total']) ?? _list.length;
  }

  Future<void> _load({bool fromCache = false}) async {
    final req = ++_req;
    final useCache = fromCache && _defaultFilters;
    if (useCache) {
      final c = await JsonCache.read(_cacheKey);
      if (!mounted || req != _req) return;
      if (c != null) {
        setState(() {
          _apply(c);
          _loading = false;
          _error = null;
        });
      }
    }
    if (_list.isEmpty || !useCache) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final r = await Api.get('people', _params(0));
      if (!mounted || req != _req) return;
      setState(() {
        _apply(r);
        _loading = false;
        _error = null;
      });
      if (_defaultFilters) JsonCache.write(_cacheKey, r);
      _precache();
    } on ApiException catch (e) {
      if (!mounted || req != _req) return;
      if (e.code == 'location') {
        setState(() {
          _loading = false;
          _hasLocation = false;
          _list.clear();
          _error = null;
        });
        return;
      }
      setState(() {
        _loading = false;
        if (_list.isEmpty) _error = e.message;
      });
      if (_list.isNotEmpty) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || !_hasMore || _loading) return;
    _loadingMore = true;
    final req = _req;
    setState(() {});
    try {
      final r = await Api.get('people', _params(_list.length));
      if (!mounted || req != _req) return;
      setState(() => _apply(r, append: true));
      _precache();
    } catch (_) {
    } finally {
      _loadingMore = false;
      if (mounted) setState(() {});
    }
  }

  /// Warm the image cache for the next cards so scrolling feels instant.
  void _precache() {
    final dpr = MediaQuery.maybeDevicePixelRatioOf(context) ?? 2.5;
    final w = (MediaQuery.sizeOf(context).width / 2 * dpr).round().clamp(200, 700);
    for (final m in _list.take(12)) {
      final u = m.thumb;
      if (u != null) precacheImage(ResizeImage(CachedNetworkImageProvider(u), width: w), context, onError: (_, __) {});
    }
  }

  Future<void> _enableLocation() async {
    final ok = await context.read<AppState>().updateLocation(prompt: true);
    if (!mounted) return;
    if (!ok) {
      showSnack(context, 'Turn on location in your phone settings to see distances and people near you.', error: true);
      return;
    }
    _load();
  }

  void _selectTab(String t) {
    if (_tab == t) return;
    setState(() => _tab = t);
    if (_scroll.hasClients) _scroll.jumpTo(0);
    _load(fromCache: true);
  }

  Future<void> _filters() async {
    final s = context.read<AppState>();
    var gender = _gend;
    var country = _country;
    var ages = _ages;
    var radius = _radius;
    final applied = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, set) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(22, 22, 22, 14),
            child: SingleChildScrollView(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                Row(children: [
                  const Expanded(child: Text('Filters', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800))),
                  TextButton(
                    onPressed: () => set(() {
                      gender = 'everyone';
                      country = null;
                      ages = const RangeValues(18, 99);
                      radius = 100;
                    }),
                    child: const Text('Reset'),
                  ),
                ]),
                const SizedBox(height: 12),
                const Text('Show me', style: TextStyle(fontWeight: FontWeight.w700, color: ZColors.muted)),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  children: s.assocOption('looking_for').entries.map((e) => ChoiceChip(label: Text(e.value), selected: gender == e.key, onSelected: (_) => set(() => gender = e.key))).toList(),
                ),
                const SizedBox(height: 18),
                Text('Age ${ages.start.round()} – ${ages.end.round()}', style: const TextStyle(fontWeight: FontWeight.w700, color: ZColors.muted)),
                RangeSlider(values: ages, min: 18, max: 99, divisions: 81, onChanged: (v) => set(() => ages = v)),
                const SizedBox(height: 6),
                const Text('Country', style: TextStyle(fontWeight: FontWeight.w700, color: ZColors.muted)),
                const SizedBox(height: 6),
                Material(
                  color: ZColors.bg,
                  borderRadius: BorderRadius.circular(14),
                  child: ListTile(
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                    leading: const Icon(Icons.public_rounded),
                    title: Text(country ?? 'Anywhere in the world', style: const TextStyle(fontWeight: FontWeight.w600)),
                    trailing: const Icon(Icons.chevron_right_rounded),
                    onTap: () async {
                      final c = await pickFromList(ctx, 'Country', s.countries, current: country, clearLabel: 'Anywhere in the world');
                      if (c != null) set(() => country = c.isEmpty ? null : c);
                    },
                  ),
                ),
                const SizedBox(height: 16),
                Text('Nearby distance: up to ${radius.round()} km', style: const TextStyle(fontWeight: FontWeight.w700, color: ZColors.muted)),
                Slider(value: radius, min: 5, max: 1000, divisions: 199, label: '${radius.round()} km', onChanged: (v) => set(() => radius = v)),
                const SizedBox(height: 10),
                GradientButton(label: 'Show people', onPressed: () => Navigator.pop(ctx, true)),
              ]),
            ),
          ),
        ),
      ),
    );
    if (applied != true || !mounted) return;
    setState(() {
      _gender = gender == 'everyone' ? null : gender;
      _country = country;
      _ages = ages;
      _radius = radius;
    });
    _load();
  }

  int get _activeFilters {
    var n = 0;
    if (_gender != null && _gender != 'everyone') n++;
    if (_country != null) n++;
    if (_ages.start != 18 || _ages.end != 99) n++;
    return n;
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    if (_wasLoggedIn != null && _wasLoggedIn != s.loggedIn) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          _gender = null;
          _load();
        }
      });
    }
    _wasLoggedIn = s.loggedIn;
    // Location just became available: reload so distances appear.
    if (_lastLat == null && s.lat != null && !_hasLocation) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load();
      });
    }
    _lastLat = s.lat;

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: RefreshIndicator(
          onRefresh: () => _load(),
          child: CustomScrollView(
            controller: _scroll,
            physics: const AlwaysScrollableScrollPhysics(),
            slivers: [
              SliverToBoxAdapter(child: _header()),
              SliverPersistentHeader(pinned: true, delegate: _TabsHeader(child: _tabBar())),
              if (!_hasLocation && _tab != 'nearby') SliverToBoxAdapter(child: _locationBanner()),
              ..._content(s),
            ],
          ),
        ),
      ),
    );
  }

  Widget _header() {
    final s = context.read<AppState>();
    final sexLabel = _gender == null ? 'Everyone' : (s.assocOption('looking_for')[_gender] ?? 'Everyone');
    final ageCustom = _ages.start != 18 || _ages.end != 99;
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 12, 10, 2),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('People', style: TextStyle(fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: -.6)),
              SizedBox(height: 2),
              Text('Everyone on ZAVENTRA, worldwide', style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w500)),
            ]),
          ),
          IconButton(
            tooltip: 'All filters',
            icon: Badge(isLabelVisible: _activeFilters > 0, label: Text('$_activeFilters'), child: const Icon(Icons.tune_rounded, size: 27)),
            onPressed: _filters,
          ),
        ]),
        const SizedBox(height: 10),
        Padding(
          padding: const EdgeInsets.only(right: 8),
          child: TextField(
            controller: _q,
            textInputAction: TextInputAction.search,
            onSubmitted: (_) => _load(),
            onChanged: (v) {
              if (v.isEmpty) _load();
              setState(() {});
            },
            decoration: InputDecoration(
              hintText: 'Search name, country, city, interest…',
              prefixIcon: const Icon(Icons.search_rounded),
              suffixIcon: _q.text.isEmpty
                  ? null
                  : IconButton(
                      icon: const Icon(Icons.close_rounded),
                      onPressed: () {
                        _q.clear();
                        setState(() {});
                        _load();
                      },
                    ),
              contentPadding: const EdgeInsets.symmetric(vertical: 12),
              border: OutlineInputBorder(borderRadius: BorderRadius.circular(30), borderSide: const BorderSide(color: ZColors.line)),
              enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(30), borderSide: const BorderSide(color: ZColors.line)),
            ),
          ),
        ),
        const SizedBox(height: 10),
        SizedBox(
          height: 40,
          child: ListView(scrollDirection: Axis.horizontal, children: [
            _quick(Icons.wc_rounded, 'Sex: $sexLabel', _gender != null, _pickSex),
            _quick(Icons.cake_outlined, ageCustom ? 'Age: ${_ages.start.round()}–${_ages.end.round()}' : 'Age: Any', ageCustom, _pickAge),
            _quick(Icons.public_rounded, _country == null ? 'Country: All' : '${flagFor(_country!)} $_country', _country != null, _pickCountry),
            if (_activeFilters > 0 || _q.text.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: TextButton.icon(onPressed: _clearAll, icon: const Icon(Icons.restart_alt_rounded, size: 18), label: const Text('Show everyone')),
              ),
          ]),
        ),
      ]),
    );
  }

  Widget _quick(IconData icon, String label, bool active, VoidCallback onTap) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: Material(
        color: active ? ZColors.soft : Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(30), side: BorderSide(color: active ? ZColors.brand : ZColors.line)),
        child: InkWell(
          borderRadius: BorderRadius.circular(30),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(icon, size: 17, color: active ? ZColors.brand : ZColors.muted),
              const SizedBox(width: 6),
              Text(label, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: active ? ZColors.brand : ZColors.ink)),
              const SizedBox(width: 2),
              Icon(Icons.expand_more_rounded, size: 18, color: active ? ZColors.brand : ZColors.muted),
            ]),
          ),
        ),
      ),
    );
  }

  Future<void> _pickSex() async {
    final opts = context.read<AppState>().assocOption('looking_for');
    final v = await showModalBottomSheet<String>(
      context: context,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          const Padding(padding: EdgeInsets.fromLTRB(20, 20, 20, 8), child: Text('Show me', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800))),
          ...opts.entries.map((e) => ListTile(
                title: Text(e.value, style: const TextStyle(fontWeight: FontWeight.w600)),
                trailing: _gend == e.key ? const Icon(Icons.check_circle_rounded, color: ZColors.brand) : null,
                onTap: () => Navigator.pop(ctx, e.key),
              )),
          const SizedBox(height: 8),
        ]),
      ),
    );
    if (v == null || !mounted) return;
    setState(() => _gender = v == 'everyone' ? null : v);
    _load();
  }

  Future<void> _pickAge() async {
    var ages = _ages;
    final ok = await showModalBottomSheet<bool>(
      context: context,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, set) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(22, 22, 22, 14),
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Age ${ages.start.round()} – ${ages.end.round()}', style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
              const SizedBox(height: 8),
              RangeSlider(values: ages, min: 18, max: 99, divisions: 81, labels: RangeLabels('${ages.start.round()}', '${ages.end.round()}'), onChanged: (v) => set(() => ages = v)),
              const SizedBox(height: 8),
              Row(children: [
                Expanded(child: OutlinedButton(onPressed: () => set(() => ages = const RangeValues(18, 99)), child: const Text('Any age'))),
                const SizedBox(width: 10),
                Expanded(child: FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Apply'))),
              ]),
            ]),
          ),
        ),
      ),
    );
    if (ok != true || !mounted) return;
    setState(() => _ages = ages);
    _load();
  }

  Future<void> _pickCountry() async {
    final c = await pickFromList(context, 'Country', context.read<AppState>().countries, current: _country, clearLabel: 'All countries');
    if (c == null || !mounted) return;
    setState(() => _country = c.isEmpty ? null : c);
    _load();
  }

  void _clearAll() {
    _q.clear();
    setState(() {
      _gender = null;
      _country = null;
      _ages = const RangeValues(18, 99);
    });
    _load();
  }

  /// Flag for a country name, using the code the server sends with members.
  String flagFor(String country) {
    for (final m in _list) {
      if (m.country == country) return m.flag;
    }
    return '🌍';
  }

  Widget _tabBar() {
    return Container(
      color: ZColors.bg,
      height: 54,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.fromLTRB(14, 8, 14, 8),
        children: _tabs.entries
            .map((e) => Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(e.value),
                    selected: _tab == e.key,
                    showCheckmark: false,
                    onSelected: (_) => _selectTab(e.key),
                  ),
                ))
            .toList(),
      ),
    );
  }

  Widget _locationBanner() {
    return Container(
      margin: const EdgeInsets.fromLTRB(14, 4, 14, 6),
      padding: const EdgeInsets.fromLTRB(14, 12, 10, 12),
      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16), border: Border.all(color: ZColors.line)),
      child: Row(children: [
        Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(color: ZColors.soft, borderRadius: BorderRadius.circular(12)),
          child: const Icon(Icons.near_me_rounded, color: ZColors.brand),
        ),
        const SizedBox(width: 12),
        const Expanded(
          child: Text('Turn on location to see how far away people are and who is near you.', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5, height: 1.3)),
        ),
        TextButton(onPressed: _enableLocation, child: const Text('Turn on')),
      ]),
    );
  }

  List<Widget> _content(AppState s) {
    if (_loading && _list.isEmpty) return const [SliverSkeletonGrid()];
    if (_tab == 'nearby' && !_hasLocation) {
      return [
        SliverFillRemaining(
          hasScrollBody: false,
          child: EmptyState(
            icon: Icons.near_me_rounded,
            title: 'See who is near you',
            text: 'Turn on location to find members close to you, sorted by distance.',
            action: FilledButton.icon(onPressed: _enableLocation, icon: const Icon(Icons.my_location_rounded), label: const Text('Turn on location')),
          ),
        ),
      ];
    }
    if (_error != null) {
      return [SliverFillRemaining(hasScrollBody: false, child: ErrorRetry(message: _error!, onRetry: _load))];
    }
    if (_list.isEmpty) {
      return [
        SliverFillRemaining(
          hasScrollBody: false,
          child: EmptyState(
            icon: Icons.person_search_rounded,
            title: 'No one here yet',
            text: _tab == 'online'
                ? 'Nobody matching your filters is online right now. Check back soon.'
                : _tab == 'nearby'
                    ? 'No members within ${_radius.round()} km. Try a bigger distance in Filters.'
                    : 'Try fewer filters, another country or a wider age range.',
            action: OutlinedButton(onPressed: _filters, child: const Text('Change filters')),
          ),
        ),
      ];
    }
    return [
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(18, 2, 18, 4),
          child: Text(
            _tab == 'foryou' ? 'Best matches for you first · $_total members' : '$_total member${_total == 1 ? '' : 's'}',
            style: const TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600, fontSize: 13),
          ),
        ),
      ),
      SliverPadding(
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 10),
        sliver: SliverGrid(
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 12, crossAxisSpacing: 12, childAspectRatio: .62),
          delegate: SliverChildBuilderDelegate(
            (_, i) {
              final m = _list[i];
              return MemberCard(
                key: ValueKey(m.id),
                m: m,
                onTap: () async {
                  final r = await push<String>(context, ProfileScreen(userId: m.id, preview: m));
                  if (r == 'done' && mounted) setState(() => _list.removeWhere((x) => x.id == m.id));
                },
                onLike: () => likeMember(context, m, () {
                  if (mounted) setState(() {});
                }),
                onMessage: () => openChat(context, m),
              );
            },
            childCount: _list.length,
          ),
        ),
      ),
      if (_hasMore) const SliverSkeletonGrid(count: 4),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(0, 6, 0, 30),
          child: Center(
            child: !_hasMore
                ? const Text('You’ve seen everyone here ✨', style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600))
                : const SizedBox(height: 10),
          ),
        ),
      ),
    ];
  }
}

class _TabsHeader extends SliverPersistentHeaderDelegate {
  final Widget child;
  _TabsHeader({required this.child});
  @override
  double get minExtent => 54;
  @override
  double get maxExtent => 54;
  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlapsContent) => child;
  @override
  bool shouldRebuild(covariant _TabsHeader oldDelegate) => true;
}
