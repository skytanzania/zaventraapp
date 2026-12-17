import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'chat_screen.dart';
import 'search_screen.dart';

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

  @override
  void initState() {
    super.initState();
    if (context.read<AppState>().loggedIn) {
      _requested = true;
      _load();
    }
  }

  Future<void> _load() async {
    if (!context.read<AppState>().loggedIn) return;
    try {
      final r = await Api.get('conversations');
      if (!mounted) return;
      setState(() {
        _convs = asMapList(r['conversations']);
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
        appBar: AppBar(title: const Text('Chats')),
        body: const GuestPrompt(icon: Icons.chat_bubble_outline_rounded, title: 'Chat with anyone', text: 'Create a free account to message any member, see your matches and keep your conversations.'),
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
      appBar: AppBar(title: const Text('Chats')),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: ZColors.brand,
        foregroundColor: Colors.white,
        onPressed: () => push(context, const SearchScreen(pickForChat: true)).then((_) => _load()),
        icon: const Icon(Icons.edit_square),
        label: const Text('New chat'),
      ),
      body: _loading
          ? const Loading()
          : _error != null
              ? ErrorRetry(message: _error!, onRetry: _load)
              : RefreshIndicator(
                  onRefresh: _load,
                  child: (_convs.isEmpty && _new.isEmpty)
                      ? ListView(children: const [
                          SizedBox(height: 80),
                          EmptyState(icon: Icons.chat_bubble_outline_rounded, title: 'No conversations yet', text: 'Tap “New chat” to message anyone — or break the ice with one of your matches.'),
                        ])
                      : ListView(padding: const EdgeInsets.only(bottom: 20), children: [
                          if (_new.isNotEmpty) ...[
                            const Padding(padding: EdgeInsets.fromLTRB(18, 4, 18, 10), child: Text('New matches', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
                            SizedBox(
                              height: 108,
                              child: ListView.separated(
                                scrollDirection: Axis.horizontal,
                                padding: const EdgeInsets.symmetric(horizontal: 16),
                                itemCount: _new.length,
                                separatorBuilder: (_, __) => const SizedBox(width: 14),
                                itemBuilder: (_, i) {
                                  final m = _new[i];
                                  return GestureDetector(
                                    onTap: () => _open(m),
                                    child: SizedBox(
                                      width: 72,
                                      child: Column(children: [
                                        ZAvatar(url: m.photo, name: m.name, seed: m.id, size: 64, ring: true),
                                        const SizedBox(height: 6),
                                        Text(m.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                                      ]),
                                    ),
                                  );
                                },
                              ),
                            ),
                          ],
                          if (_convs.isNotEmpty) const Padding(padding: EdgeInsets.fromLTRB(18, 10, 18, 6), child: Text('Messages', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
                          ..._convs.map((c) {
                            final m = Member.from(c['user']);
                            final last = asMap(c['last']);
                            final n = asInt(c['unread']) ?? 0;
                            final flagged = !asBool(last['mine']) && asStr(last['flag']) != null;
                            return ListTile(
                              onTap: () => _open(m),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 4),
                              leading: ZAvatar(url: m.photo, name: m.name, seed: m.id, size: 54, online: m.online),
                              title: Row(children: [
                                Flexible(child: Text(m.name, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: n > 0 ? FontWeight.w900 : FontWeight.w700))),
                                if (m.verified) const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, color: ZColors.blue, size: 16)),
                              ]),
                              subtitle: Row(children: [
                                if (flagged) const Padding(padding: EdgeInsets.only(right: 4), child: Icon(Icons.shield_rounded, size: 15, color: Color(0xFFB45309))),
                                Expanded(
                                  child: Text('${asBool(last['mine']) ? 'You: ' : ''}${asStr(last['body']) ?? ''}',
                                      maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: n > 0 ? ZColors.ink : ZColors.muted, fontWeight: n > 0 ? FontWeight.w700 : FontWeight.w500)),
                                ),
                              ]),
                              trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                                Text(timeAgo(last['ts']), style: const TextStyle(color: ZColors.muted, fontSize: 12)),
                                const SizedBox(height: 4),
                                if (n > 0) Badge(label: Text('$n'), backgroundColor: ZColors.brand),
                              ]),
                            );
                          }),
                        ]),
                ),
    );
  }
}
