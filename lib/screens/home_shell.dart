import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/app_state.dart';
import '../core/calls.dart';
import '../core/models.dart';
import '../core/monitor.dart';
import '../core/push.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'chat_screen.dart';
import 'profile_screen.dart';
import 'live_screens.dart';
import 'chats_screen.dart';
import 'discover_screen.dart';
import 'likes_screen.dart';
import 'me_screen.dart';
import 'notifications_screen.dart';
import 'people_screen.dart';
import '../core/i18n.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});
  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;
  bool _celebrating = false;

  static const _pages = <Widget>[PeopleScreen(), DiscoverScreen(), LikesScreen(), ChatsScreen(), MeScreen()];

  @override
  void initState() {
    super.initState();
    // Tapping a push notification opens the right place.
    Push.onOpen = (type, from, data) {
      if (!mounted) return;
      final nav = navigatorKey.currentState;
      if (type == 'call') {
        final id = asInt(data['call_id']);
        if (id != null) Calls.incoming(id);
        return;
      }
      const toChat = ['message', 'match', 'automatch', 'capsule', 'duel', 'duel_done', 'missed_call', 'date', 'goodbye'];
      if (toChat.contains(type) && from != null && from > 0) {
        nav?.popUntil((r) => r.isFirst);
        nav?.push(MaterialPageRoute(builder: (_) => ChatScreen(userId: from)));
      } else if (type == 'live') {
        final lid = asInt(data['live']);
        final ctx = nav?.context;
        if (lid != null && ctx != null) openLive(ctx, lid);
      } else if (type == 'follow' && from != null && from > 0) {
        nav?.push(MaterialPageRoute(builder: (_) => ProfileScreen(userId: from)));
      } else if (type == 'like' || type == 'superlike' || type == 'spark') {
        nav?.popUntil((r) => r.isFirst);
        setState(() => _index = 2);
      } else {
        nav?.push(MaterialPageRoute(builder: (_) => const NotificationsScreen()));
      }
      context.read<AppState>().refreshCounts();
    };
    WidgetsBinding.instance.addPostFrameCallback((_) => Push.flushPending());
  }

  @override
  void dispose() {
    Push.onOpen = null;
    super.dispose();
  }

  Future<void> _celebrate(AppState s) async {
    if (_celebrating) return;
    _celebrating = true;
    final m = s.takeAutoMatch();
    if (m != null && mounted) {
      showSnack(context, trf('📍 Auto-match nearby: {0}{1}', [m.name, m.distance != null ? trf(' · {0} km away', [m.distance]) : '']));
      await showMatchDialog(context, m);
    }
    _celebrating = false;
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    if (s.pendingAutoMatches.isNotEmpty && !_celebrating) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _celebrate(s));
    }
    Widget badged(IconData icon, int n) => Badge(isLabelVisible: n > 0, label: Text(n > 99 ? '99+' : '$n'), child: Icon(icon));
    return Scaffold(
      body: Column(children: [
        if (s.offline)
          MaterialBanner(
            backgroundColor: ZColors.tint(Color(0xFFFFF3DC)),
            content: Text(tr('You are offline. Some features are unavailable.')),
            actions: [TextButton(onPressed: () => s.retryStartup(), child: Text(tr('Retry')))],
          ),
        Expanded(child: IndexedStack(index: _index, children: _pages)),
      ]),
      bottomNavigationBar: DecoratedBox(
        decoration: BoxDecoration(border: Border(top: BorderSide(color: ZColors.line))),
        child: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) {
          setState(() => _index = i);
          Monitor.event('tab_${const ['people', 'discover', 'likes', 'chats', 'me'][i]}');
          s.refreshCounts();
        },
        destinations: [
          NavigationDestination(icon: Icon(Icons.people_alt_outlined), selectedIcon: Icon(Icons.people_alt_rounded), label: tr('People')),
          NavigationDestination(icon: Icon(Icons.local_fire_department_outlined), selectedIcon: Icon(Icons.local_fire_department), label: tr('Discover')),
          NavigationDestination(icon: badged(Icons.favorite_border, s.newLikes), selectedIcon: badged(Icons.favorite, s.newLikes), label: tr('Likes')),
          NavigationDestination(icon: badged(Icons.chat_bubble_outline, s.unreadMessages), selectedIcon: badged(Icons.chat_bubble, s.unreadMessages), label: tr('Chats')),
          NavigationDestination(
            icon: s.loggedIn ? ZAvatar(url: s.myPhoto, name: s.myName, seed: s.myId, size: 31) : Icon(Icons.person_outline),
            selectedIcon: s.loggedIn
                ? Container(
                    padding: EdgeInsets.all(1.5),
                    decoration: BoxDecoration(shape: BoxShape.circle, gradient: zGradient),
                    child: ZAvatar(url: s.myPhoto, name: s.myName, seed: s.myId, size: 30),
                  )
                : Icon(Icons.person),
            label: s.loggedIn ? tr('Me') : tr('Sign in'),
          ),
        ],
      ),
      ),
    );
  }
}
