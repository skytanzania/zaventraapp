import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/app_state.dart';
import '../core/i18n.dart';
import '../screens/notifications_screen.dart';
import 'widgets.dart';

/// Bell with the live unread count, shown in the top bar of every screen.
class NotifBell extends StatelessWidget {
  final Color? color;
  final double size;
  const NotifBell({super.key, this.color, this.size = 26});

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    if (!s.loggedIn) return const SizedBox.shrink();
    final n = s.unreadNotifications;
    return IconButton(
      tooltip: tr('Notifications'),
      onPressed: () => push(context, const NotificationsScreen()),
      icon: Badge(
        isLabelVisible: n > 0,
        label: Text(n > 99 ? '99+' : '$n'),
        child: Icon(n > 0 ? Icons.notifications_active_rounded : Icons.notifications_none_rounded, size: size, color: color),
      ),
    );
  }
}
