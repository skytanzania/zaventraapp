import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'premium_screen.dart';
import 'profile_screen.dart';

class LikesScreen extends StatelessWidget {
  const LikesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    if (!context.watch<AppState>().loggedIn) {
      return Scaffold(
        appBar: AppBar(title: const Text('Likes & interest')),
        body: const GuestPrompt(icon: Icons.favorite_border_rounded, title: 'See who likes you', text: 'Create a free account to like people, get liked back and see who visited your profile.'),
      );
    }
    return DefaultTabController(
      length: 4,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Likes & interest'),
          bottom: const TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            labelStyle: TextStyle(fontWeight: FontWeight.w800),
            tabs: [Tab(text: 'Liked me'), Tab(text: 'Visitors'), Tab(text: 'Favorites'), Tab(text: 'I liked')],
          ),
        ),
        body: const TabBarView(children: [_LikesTab('likes'), _LikesTab('visitors'), _LikesTab('favorites'), _LikesTab('sent')]),
      ),
    );
  }
}

class _LikesTab extends StatefulWidget {
  final String tab;
  const _LikesTab(this.tab);
  @override
  State<_LikesTab> createState() => _LikesTabState();
}

class _LikesTabState extends State<_LikesTab> with AutomaticKeepAliveClientMixin {
  List<Map<String, dynamic>> _items = [];
  bool _gated = false;
  bool _loading = true;
  String? _error;

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('likes', {'tab': widget.tab});
      if (!mounted) return;
      setState(() {
        _items = asMapList(r['users']);
        _gated = asBool(r['gated']);
        _loading = false;
        _error = null;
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

  Future<void> _respond(Member m, String type) async {
    try {
      final r = await Api.post('like', {'to': m.id, 'type': type});
      if (!mounted) return;
      setState(() => _items.removeWhere((e) => asInt(e['id']) == m.id));
      context.read<AppState>().refreshCounts();
      if (r['match'] == true) showMatchDialog(context, Member.from(r['user']));
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'limit') {
        showPremiumUpsell(context, e.message);
      } else {
        showSnack(context, e.message, error: true);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    if (_loading) return const Loading();
    if (_error != null) return ErrorRetry(message: _error!, onRetry: _load);
    const empty = {
      'likes': ['No new likes yet', 'Add great photos and take the Values DNA quiz to stand out.'],
      'visitors': ['No visitors yet', 'People who view your profile will appear here.'],
      'favorites': ['No favorites yet', 'Tap the bookmark on any profile to save it here.'],
      'sent': ["You haven't liked anyone yet", 'Head to Discover and start exploring.'],
    };
    return RefreshIndicator(
      onRefresh: _load,
      child: _items.isEmpty
          ? ListView(children: [
              const SizedBox(height: 60),
              EmptyState(icon: Icons.favorite_border_rounded, title: empty[widget.tab]![0], text: empty[widget.tab]![1]),
            ])
          : CustomScrollView(slivers: [
              if (_gated)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
                    child: ZCard(
                      gradient: const LinearGradient(colors: [Color(0xFFF97316), ZColors.brand]),
                      onTap: () => push(context, const PremiumScreen()).then((_) => _load()),
                      child: Row(children: [
                        const Icon(Icons.workspace_premium_rounded, color: Color(0xFFFDE68A), size: 34),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(
                              widget.tab == 'likes'
                                  ? '${_items.length} ${_items.length == 1 ? 'person likes' : 'people like'} you'
                                  : '${_items.length} ${_items.length == 1 ? 'person' : 'people'} viewed your profile',
                              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900, fontSize: 16),
                            ),
                            const Text('See exactly who with Premium — and match instantly.', style: TextStyle(color: Colors.white)),
                          ]),
                        ),
                        const Icon(Icons.chevron_right, color: Colors.white),
                      ]),
                    ),
                  ),
                ),
              SliverPadding(
                padding: const EdgeInsets.all(16),
                sliver: SliverGrid(
                  gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 2,
                    mainAxisSpacing: 12,
                    crossAxisSpacing: 12,
                    childAspectRatio: widget.tab == 'likes' && !_gated ? .6 : .72,
                  ),
                  delegate: SliverChildBuilderDelegate(
                    (_, i) {
                      final it = _items[i];
                      final m = Member(it);
                      final note = asStr(it['note']);
                      final type = asStr(it['type']);
                      return MemberCard(
                        m: m,
                        tag: type == 'super' && !_gated ? const Pill('⭐ Super Like', color: Colors.white, bg: ZColors.blue) : null,
                        onTap: () => _gated ? push(context, const PremiumScreen()).then((_) => _load()) : push(context, ProfileScreen(userId: m.id)).then((_) => _load()),
                        footer: widget.tab == 'likes' && !_gated
                            ? Padding(
                                padding: const EdgeInsets.all(8),
                                child: Column(children: [
                                  if (note != null)
                                    Padding(
                                      padding: const EdgeInsets.only(bottom: 6),
                                      child: Text('✨ “$note”', maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                                    ),
                                  Row(children: [
                                    IconButton.outlined(visualDensity: VisualDensity.compact, onPressed: () => _respond(m, 'pass'), icon: const Icon(Icons.close, color: ZColors.red, size: 20)),
                                    const SizedBox(width: 6),
                                    Expanded(child: GradientButton(label: 'Like back', height: 40, onPressed: () => _respond(m, 'like'))),
                                  ]),
                                ]),
                              )
                            : widget.tab == 'visitors' && !_gated
                                ? Padding(padding: const EdgeInsets.all(8), child: Text('Visited ${timeAgo(it['at'])} ago', style: const TextStyle(color: ZColors.muted, fontSize: 12)))
                                : null,
                      );
                    },
                    childCount: _items.length,
                  ),
                ),
              ),
            ]),
    );
  }
}
