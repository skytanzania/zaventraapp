import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/realtime.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'call_history_screen.dart';
import 'chat_screen.dart';
import 'search_screen.dart';
import '../core/i18n.dart';

class ChatsScreen extends StatefulWidget {
  const ChatsScreen({super.key});
  @override
  State<ChatsScreen> createState() => _ChatsScreenState();
}

class _ChatsScreenState extends State<ChatsScreen> {
  List<Map<String, dynamic>> _convs = [];
  List<Member> _new = [];
  bool _loading = true;
  String? _error;
  int _lastUnread = -1;
  bool _requested = false;
  bool _hasMore = false;
  bool _loadingMore = false;

  StreamSubscription<Set<String>>? _rt; // live updates

  @override
  void initState() {
    super.initState();
    _rt = onRealtime({'message', 'matches', 'read'}, () {
      if (mounted) _load();
    });
    if (context.read<AppState>().loggedIn) {
      _requested = true;
      _load();
    }
  }

  @override
  void dispose() {
    _rt?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    if (!context.read<AppState>().loggedIn) return;
    try {
      final r = await Api.get('conversations');
      if (!mounted) return;
      setState(() {
        _convs = asMapList(r['conversations']);
        _hasMore = asBool(r['has_more']);
        _new = asMapList(r['new_matches']).map((e) => Member(e)).toList();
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

  /// Next page of conversations (50 at a time) when scrolling near the end.
  Future<void> _loadMore() async {
    if (!_hasMore || _loadingMore) return;
    _loadingMore = true;
    try {
      final r = await Api.get('conversations', {'offset': _convs.length});
      if (mounted) {
        setState(() {
          _convs.addAll(asMapList(r['conversations']));
          _hasMore = asBool(r['has_more']);
        });
      }
    } catch (_) {}
    _loadingMore = false;
  }

  Future<void> _open(Member m) async {
    await push(context, ChatScreen(userId: m.id, preview: m));
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final st = context.watch<AppState>();
    if (!st.loggedIn) {
      _requested = false;
      _convs = [];
      _new = [];
      _loading = true;
      return Scaffold(
        appBar: AppBar(title: Text(tr('Chats')), actions: [NotifBell()]),
        body: GuestPrompt(icon: Icons.chat_bubble_outline_rounded, title: tr('Chat with anyone'), text: tr('Create a free account to message any member, see your matches and keep your conversations.')),
      );
    }
    if (_loading && _error == null && _convs.isEmpty && _new.isEmpty && !_requested) {
      _requested = true;
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }
    final unread = st.unreadMessages;
    if (unread != _lastUnread) {
      if (_lastUnread != -1) WidgetsBinding.instance.addPostFrameCallback((_) => _load());
      _lastUnread = unread;
    }
    return Scaffold(
      appBar: AppBar(title: Text(tr('Chats')), actions: [NotifBell(), 
        IconButton(tooltip: tr('Call history'), icon: Icon(Icons.call_rounded), onPressed: () => push(context, CallHistoryScreen())),
      ]),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: ZColors.brand,
        foregroundColor: Colors.white,
        onPressed: () => push(context, SearchScreen(pickForChat: true)).then((_) => _load()),
        icon: Icon(Icons.edit_square),
        label: Text(tr('New chat')),
      ),
      body: _loading
          ? Loading()
          : _error != null
              ? ErrorRetry(message: _error!, onRetry: _load)
              : RefreshIndicator(
                  onRefresh: _load,
                  child: (_convs.isEmpty && _new.isEmpty)
                      ? ListView(children: [
                          SizedBox(height: 80),
                          EmptyState(icon: Icons.chat_bubble_outline_rounded, title: tr('No conversations yet'), text: tr('Tap “New chat” to message anyone — or break the ice with one of your matches.')),
                        ])
                      : NotificationListener<ScrollNotification>(
                          onNotification: (n) {
                            if (n.metrics.pixels > n.metrics.maxScrollExtent - 500) _loadMore();
                            return false;
                          },
                          child: ListView(padding: EdgeInsets.only(bottom: 20), children: [
                          if (_new.isNotEmpty) ...[
                            Padding(padding: EdgeInsets.fromLTRB(18, 4, 18, 10), child: Text(tr('New matches'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
                            SizedBox(
                              height: 108,
                              child: ListView.separated(
                                scrollDirection: Axis.horizontal,
                                padding: EdgeInsets.symmetric(horizontal: 16),
                                itemCount: _new.length,
                                separatorBuilder: (_, __) => SizedBox(width: 14),
                                itemBuilder: (_, i) {
                                  final m = _new[i];
                                  return GestureDetector(
                                    onTap: () => _open(m),
                                    child: SizedBox(
                                      width: 72,
                                      child: Column(children: [
                                        ZAvatar(url: m.photo, name: m.name, seed: m.id, size: 64, ring: true),
                                        SizedBox(height: 6),
                                        Text(m.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                                      ]),
                                    ),
                                  );
                                },
                              ),
                            ),
                          ],
                          if (_convs.isNotEmpty) Padding(padding: EdgeInsets.fromLTRB(18, 10, 18, 6), child: Text(tr('Messages'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
                          ..._convs.map((c) {
                            final m = Member.from(c['user']);
                            final last = asMap(c['last']);
                            final n = asInt(c['unread']) ?? 0;
                            final flagged = !asBool(last['mine']) && asStr(last['flag']) != null;
                            return ListTile(
                              onTap: () => _open(m),
                              contentPadding: EdgeInsets.symmetric(horizontal: 18, vertical: 4),
                              leading: ZAvatar(url: m.photo, name: m.name, seed: m.id, size: 54, online: m.online),
                              title: Row(children: [
                                Flexible(child: Text(m.name, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: n > 0 ? FontWeight.w900 : FontWeight.w700))),
                                if (m.verified) Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, color: ZColors.blue, size: 16)),
                              ]),
                              subtitle: Row(children: [
                                if (flagged) Padding(padding: EdgeInsets.only(right: 4), child: Icon(Icons.shield_rounded, size: 15, color: ZColors.amberText)),
                                Expanded(
                                  child: Text('${asBool(last['mine']) ? 'You: ' : ''}${asStr(last['body']) ?? ''}',
                                      maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: n > 0 ? ZColors.ink : ZColors.muted, fontWeight: n > 0 ? FontWeight.w700 : FontWeight.w500)),
                                ),
                              ]),
                              trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                                Text(timeAgo(last['ts']), style: TextStyle(color: ZColors.muted, fontSize: 12)),
                                SizedBox(height: 4),
                                if (n > 0) Badge(label: Text('$n'), backgroundColor: ZColors.brand),
                              ]),
                            );
                          }),
                        ]),
                        ),
                ),
    );
  }
}
