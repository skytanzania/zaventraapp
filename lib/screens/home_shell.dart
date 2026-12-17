import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/app_state.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'chats_screen.dart';
import 'discover_screen.dart';
import 'likes_screen.dart';
import 'me_screen.dart';
import 'people_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});
  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;
  bool _celebrating = false;

  static const _pages = <Widget>[PeopleScreen(), DiscoverScreen(), LikesScreen(), ChatsScreen(), MeScreen()];

  Future<void> _celebrate(AppState s) async {
    if (_celebrating) return;
    _celebrating = true;
    final m = s.takeAutoMatch();
    if (m != null && mounted) {
      showSnack(context, '📍 Auto-match nearby: ${m.name}${m.distance != null ? ' · ${m.distance} km away' : ''}');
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
            backgroundColor: const Color(0xFFFFF3DC),
            content: const Text('You are offline. Some features are unavailable.'),
            actions: [TextButton(onPressed: () => s.retryStartup(), child: const Text('Retry'))],
          ),
        Expanded(child: IndexedStack(index: _index, children: _pages)),
      ]),
      bottomNavigationBar: DecoratedBox(
        decoration: const BoxDecoration(border: Border(top: BorderSide(color: ZColors.line))),
        child: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) {
          setState(() => _index = i);
          s.refreshCounts();
        },
        destinations: [
          const NavigationDestination(icon: Icon(Icons.people_alt_outlined), selectedIcon: Icon(Icons.people_alt_rounded), label: 'People'),
          const NavigationDestination(icon: Icon(Icons.local_fire_department_outlined), selectedIcon: Icon(Icons.local_fire_department), label: 'Discover'),
          NavigationDestination(icon: badged(Icons.favorite_border, s.newLikes), selectedIcon: badged(Icons.favorite, s.newLikes), label: 'Likes'),
          NavigationDestination(icon: badged(Icons.chat_bubble_outline, s.unreadMessages), selectedIcon: badged(Icons.chat_bubble, s.unreadMessages), label: 'Chats'),
          NavigationDestination(
            icon: s.loggedIn ? ZAvatar(url: s.myPhoto, name: s.myName, seed: s.myId, size: 31) : const Icon(Icons.person_outline),
            selectedIcon: s.loggedIn
                ? Container(
                    padding: const EdgeInsets.all(1.5),
                    decoration: const BoxDecoration(shape: BoxShape.circle, gradient: zGradient),
                    child: ZAvatar(url: s.myPhoto, name: s.myName, seed: s.myId, size: 30),
                  )
                : const Icon(Icons.person),
            label: s.loggedIn ? 'Me' : 'Sign in',
          ),
        ],
      ),
      ),
    );
  }
}
