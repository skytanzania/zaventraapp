import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/app_state.dart';
import 'chats_screen.dart';
import 'discover_screen.dart';
import 'likes_screen.dart';
import 'me_screen.dart';
import 'spark_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});
  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;

  static const _pages = <Widget>[DiscoverScreen(), SparkScreen(), LikesScreen(), ChatsScreen(), MeScreen()];

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    Widget badged(IconData icon, int n) => Badge(isLabelVisible: n > 0, label: Text(n > 99 ? '99+' : '$n'), child: Icon(icon));
    return Scaffold(
      body: IndexedStack(index: _index, children: _pages),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) {
          setState(() => _index = i);
          s.refreshCounts();
        },
        destinations: [
          const NavigationDestination(icon: Icon(Icons.local_fire_department_outlined), selectedIcon: Icon(Icons.local_fire_department), label: 'Discover'),
          const NavigationDestination(icon: Icon(Icons.bolt_outlined), selectedIcon: Icon(Icons.bolt), label: 'Spark'),
          NavigationDestination(icon: badged(Icons.favorite_border, s.newLikes), selectedIcon: badged(Icons.favorite, s.newLikes), label: 'Likes'),
          NavigationDestination(icon: badged(Icons.chat_bubble_outline, s.unreadMessages), selectedIcon: badged(Icons.chat_bubble, s.unreadMessages), label: 'Chats'),
          const NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Me'),
        ],
      ),
    );
  }
}
