import 'dart:async';
import 'package:flutter/material.dart';

import '../core/api.dart';
import '../core/realtime.dart';
import '../core/i18n.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'profile_screen.dart';

/// Followers / Following of a member (two tabs, endless scrolling).
class FollowsScreen extends StatefulWidget {
  final int userId;
  final String name;
  final bool isMe;
  final bool following; // open on the Following tab
  const FollowsScreen({super.key, required this.userId, required this.name, this.isMe = false, this.following = false});
  @override
  State<FollowsScreen> createState() => _FollowsScreenState();
}

class _FollowsScreenState extends State<FollowsScreen> {
  final _counts = <String, int?>{'followers': null, 'following': null};

  void _setCounts(Map<String, dynamic> r) {
    final a = asInt(r['followers_count']), b = asInt(r['following_count']);
    if (a == _counts['followers'] && b == _counts['following']) return;
    setState(() {
      _counts['followers'] = a;
      _counts['following'] = b;
    });
  }

  String _tab(String label, int? n) => n == null ? label : '$label · $n';

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      initialIndex: widget.following ? 1 : 0,
      child: Scaffold(
        appBar: AppBar(
          title: Text(widget.isMe ? tr('Your connections') : widget.name),
          bottom: TabBar(
            labelColor: ZColors.brand,
            indicatorColor: ZColors.brand,
            unselectedLabelColor: ZColors.muted,
            labelStyle: TextStyle(fontWeight: FontWeight.w800),
            tabs: [
              Tab(text: _tab(tr('Followers'), _counts['followers'])),
              Tab(text: _tab(trc('following_count', 'Following'), _counts['following'])),
            ],
          ), actions: [NotifBell()],
        ),
        body: TabBarView(children: [
          _FollowList(userId: widget.userId, route: 'followers', isMe: widget.isMe, name: widget.name, onCounts: _setCounts),
          _FollowList(userId: widget.userId, route: 'following', isMe: widget.isMe, name: widget.name, onCounts: _setCounts),
        ]),
      ),
    );
  }
}

class _FollowList extends StatefulWidget {
  final int userId;
  final String route;
  final bool isMe;
  final String name;
  final void Function(Map<String, dynamic>) onCounts;
  const _FollowList({required this.userId, required this.route, required this.isMe, required this.name, required this.onCounts});
  @override
  State<_FollowList> createState() => _FollowListState();
}

class _FollowListState extends State<_FollowList> with AutomaticKeepAliveClientMixin {
  final _items = <Map<String, dynamic>>[];
  final _scroll = ScrollController();
  final _busy = <int>{};
  bool _loading = false, _more = true;
  String? _error;
  int _offset = 0;

  @override
  bool get wantKeepAlive => true;

  StreamSubscription<Set<String>>? _rt; // live updates

  @override
  void initState() {
    super.initState();
    _rt = onRealtime({'follow'}, () {
      if (mounted) _load(reset: true);
    });
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 400) _load();
    });
    _load();
  }

  @override
  void dispose() {
    _rt?.cancel();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load({bool reset = false}) async {
    if (_loading || (!_more && !reset)) return;
    _loading = true;
    if (reset) {
      _offset = 0;
      _more = true;
    }
    try {
      final r = await Api.get(widget.route, {'id': widget.userId, 'offset': _offset, 'limit': 30});
      if (!mounted) return;
      widget.onCounts(r);
      setState(() {
        if (reset) _items.clear();
        _items.addAll(asMapList(r['users']));
        _more = asBool(r['has_more']);
        _offset = asInt(r['next_offset']) ?? _items.length;
        _error = null;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      _loading = false;
    }
  }

  Future<void> _toggle(Map<String, dynamic> u) async {
    final id = asInt(u['id']) ?? 0;
    if (_busy.contains(id)) return;
    final on = !asBool(u['following']);
    setState(() {
      _busy.add(id);
      u['following'] = on;
    });
    try {
      final r = await Api.post('follow', {'id': id, 'on': on ? 1 : 0});
      u['following'] = asBool(r['following']);
    } on ApiException catch (e) {
      u['following'] = !on;
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy.remove(id));
    }
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    if (_items.isEmpty) {
      if (_error != null) {
        return ErrorRetry(message: _error!, onRetry: () {
          setState(() => _error = null);
          _load(reset: true);
        });
      }
      if (_loading || _more) return Loading();
      final followers = widget.route == 'followers';
      return EmptyState(
        icon: followers ? Icons.people_outline_rounded : Icons.person_add_alt_1_rounded,
        title: followers ? tr('No followers yet') : tr('Not following anyone yet'),
        text: widget.isMe
            ? (followers ? tr('When people follow you, they show up here. A great photo and bio help.') : tr('Tap Follow on any profile to keep up with them.'))
            : (followers ? trf('{0} has no followers yet.', [widget.name]) : trf('{0} isn’t following anyone yet.', [widget.name])),
      );
    }
    return RefreshIndicator(
      onRefresh: () => _load(reset: true),
      child: ListView.separated(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        itemCount: _items.length + (_more ? 1 : 0),
        separatorBuilder: (_, __) => Divider(height: 1, color: ZColors.line),
        itemBuilder: (_, i) {
          if (i >= _items.length) return Padding(padding: EdgeInsets.all(20), child: Center(child: CircularProgressIndicator(strokeWidth: 2.5)));
          final u = _items[i];
          final m = Member(u);
          final me = asBool(u['is_me']);
          final f = asBool(u['following']);
          return ListTile(
            contentPadding: EdgeInsets.symmetric(horizontal: 16, vertical: 6),
            onTap: () => push(context, ProfileScreen(userId: m.id, preview: m)),
            leading: ZAvatar(url: m.blurred ? null : m.thumb, name: m.name, seed: m.id, size: 52),
            title: Row(children: [
              Flexible(child: Text(m.nameAge, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w800))),
              if (m.verified) Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, size: 16, color: ZColors.blue)),
            ]),
            subtitle: Text(
              [
                '${m.flag} ${m.place.isEmpty ? tr('Somewhere on Earth') : m.place}',
                if (asBool(u['follows_me']) && !me) tr('Follows you'),
              ].join(' · '),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
            trailing: me
                ? Text(tr('You'), style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w700))
                : SizedBox(
                    width: 116,
                    child: f
                        ? OutlinedButton(onPressed: () => _toggle(u), style: OutlinedButton.styleFrom(padding: EdgeInsets.zero), child: Text(tr('Following')))
                        : FilledButton(
                            onPressed: () => _toggle(u),
                            style: FilledButton.styleFrom(backgroundColor: ZColors.brand, padding: EdgeInsets.zero),
                            child: Text(asBool(u['follows_me']) ? tr('Follow back') : tr('Follow')),
                          ),
                  ),
          );
        },
      ),
    );
  }
}
