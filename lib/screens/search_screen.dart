import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'chat_screen.dart';
import 'profile_screen.dart';

class SearchScreen extends StatefulWidget {
  /// When true, tapping a member opens a chat with them right away.
  final bool pickForChat;
  const SearchScreen({super.key, this.pickForChat = false});
  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final List<Member> _list = [];
  final _q = TextEditingController();
  String _gender = 'everyone';
  RangeValues _ages = const RangeValues(18, 60);
  String? _country;
  String? _goal;
  String _sort = 'active';
  bool _online = false;
  bool _photo = true;
  bool _verified = false;
  int _page = 1;
  int _total = 0;
  bool _more = false;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    final u = context.read<AppState>().user ?? {};
    _gender = asStr(u['looking_for']) ?? context.read<AppState>().guestLookingFor;
    final mn = (asInt(u['pref_age_min']) ?? 18).clamp(18, 99).toDouble();
    final mx = (asInt(u['pref_age_max']) ?? 60).clamp(18, 99).toDouble();
    _ages = RangeValues(mn, mx < mn ? mn : mx);
    _search();
  }

  Map<String, dynamic> _params(int page) => {
        'gender': _gender,
        'min': _ages.start.round(),
        'max': _ages.end.round(),
        if (_country != null) 'country': _country,
        if (_goal != null) 'goal': _goal,
        if (_q.text.trim().isNotEmpty) 'q': _q.text.trim(),
        'sort': _sort,
        if (_online) 'online': 1,
        if (_photo) 'photo': 1,
        if (_verified) 'verified': 1,
        if (!context.read<AppState>().loggedIn && context.read<AppState>().lat != null) 'lat': context.read<AppState>().lat,
        if (!context.read<AppState>().loggedIn && context.read<AppState>().lng != null) 'lng': context.read<AppState>().lng,
        'page': page,
      };

  Future<void> _search() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final r = await Api.get('search', _params(1));
      if (!mounted) return;
      setState(() {
        _list
          ..clear()
          ..addAll(asMapList(r['users']).map((e) => Member(e)));
        _page = 1;
        _total = asInt(r['total']) ?? 0;
        _more = asBool(r['has_more']);
        _loading = false;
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
      final r = await Api.get('search', _params(_page + 1));
      if (!mounted) return;
      setState(() {
        _list.addAll(asMapList(r['users']).map((e) => Member(e)));
        _page++;
        _more = asBool(r['has_more']);
      });
    } catch (_) {}
  }

  Future<void> _filters() async {
    final s = context.read<AppState>();
    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, set) {
          void upd(VoidCallback f) {
            set(f);
            setState(() {});
          }

          return Padding(
            padding: EdgeInsets.fromLTRB(20, 20, 20, 16 + MediaQuery.of(ctx).viewInsets.bottom),
            child: SingleChildScrollView(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                const Text('Filters', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900)),
                const SizedBox(height: 14),
                Wrap(
                  spacing: 8,
                  children: s.assocOption('looking_for').entries.map((e) => ChoiceChip(label: Text(e.value), selected: _gender == e.key, onSelected: (_) => upd(() => _gender = e.key))).toList(),
                ),
                const SizedBox(height: 14),
                Text('Age ${_ages.start.round()} – ${_ages.end.round()}', style: const TextStyle(fontWeight: FontWeight.w700)),
                RangeSlider(values: _ages, min: 18, max: 99, divisions: 81, onChanged: (v) => upd(() => _ages = v)),
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.public),
                  title: Text(_country ?? 'Anywhere in the world'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () async {
                    final c = await pickFromList(ctx, 'Country', s.countries, current: _country, clearLabel: 'Anywhere');
                    if (c != null) upd(() => _country = c.isEmpty ? null : c);
                  },
                ),
                DropdownButtonFormField<String>(
                  value: _goal,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Looking for'),
                  items: [
                    const DropdownMenuItem<String>(value: null, child: Text('Any')),
                    ...s.listOption('relationship_goal').map((g) => DropdownMenuItem<String>(value: g, child: Text(g))),
                  ],
                  onChanged: (v) => upd(() => _goal = v),
                ),
                const SizedBox(height: 10),
                Wrap(spacing: 8, children: [
                  FilterChip(label: const Text('Online now'), selected: _online, onSelected: (v) => upd(() => _online = v)),
                  FilterChip(label: const Text('With photo'), selected: _photo, onSelected: (v) => upd(() => _photo = v)),
                  FilterChip(label: const Text('Verified'), selected: _verified, onSelected: (v) => upd(() => _verified = v)),
                ]),
                const SizedBox(height: 10),
                Wrap(spacing: 8, children: [
                  ChoiceChip(label: const Text('Recently active'), selected: _sort == 'active', onSelected: (_) => upd(() => _sort = 'active')),
                  ChoiceChip(label: const Text('Newest'), selected: _sort == 'new', onSelected: (_) => upd(() => _sort = 'new')),
                  ChoiceChip(label: const Text('Nearest'), selected: _sort == 'distance', onSelected: (_) => upd(() => _sort = 'distance')),
                ]),
                const SizedBox(height: 18),
                GradientButton(
                    label: 'Show results',
                    onPressed: () {
                      Navigator.pop(ctx);
                      _search();
                    }),
              ]),
            ),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: TextField(
          controller: _q,
          textInputAction: TextInputAction.search,
          onSubmitted: (_) => _search(),
          decoration: InputDecoration(
            hintText: widget.pickForChat ? 'Who do you want to chat with?' : 'Name, interest, job…',
            prefixIcon: const Icon(Icons.search),
            contentPadding: const EdgeInsets.symmetric(vertical: 10),
            border: OutlineInputBorder(borderRadius: BorderRadius.circular(30), borderSide: const BorderSide(color: ZColors.line)),
            enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(30), borderSide: const BorderSide(color: ZColors.line)),
          ),
        ),
        actions: [IconButton(icon: const Icon(Icons.tune_rounded), onPressed: _filters)],
      ),
      body: _loading
          ? const Loading()
          : _error != null
              ? ErrorRetry(message: _error!, onRetry: _search)
              : _list.isEmpty
                  ? EmptyState(
                      icon: Icons.person_search_rounded,
                      title: 'No members found',
                      text: 'Try a wider age range, another country or fewer filters.',
                      action: FilledButton(onPressed: _filters, child: const Text('Change filters')),
                    )
                  : CustomScrollView(slivers: [
                      SliverToBoxAdapter(
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(18, 4, 18, 0),
                          child: Text('$_total member${_total == 1 ? '' : 's'} found', style: const TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600)),
                        ),
                      ),
                      SliverPadding(
                        padding: const EdgeInsets.all(14),
                        sliver: SliverGrid(
                          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 12, crossAxisSpacing: 12, childAspectRatio: .74),
                          delegate: SliverChildBuilderDelegate(
                            (_, i) => MemberCard(
                              m: _list[i],
                              tag: _list[i].match != null ? Pill('🧬 ${_list[i].match}%', color: Colors.white, bg: ZColors.violet.withValues(alpha: .85)) : null,
                              onTap: () => widget.pickForChat
                                  ? push(context, ChatScreen(userId: _list[i].id, preview: _list[i]))
                                  : push(context, ProfileScreen(userId: _list[i].id)),
                            ),
                            childCount: _list.length,
                          ),
                        ),
                      ),
                      if (_more) SliverToBoxAdapter(child: Center(child: TextButton(onPressed: _loadMore, child: const Text('Load more')))),
                      const SliverToBoxAdapter(child: SizedBox(height: 30)),
                    ]),
    );
  }
}
