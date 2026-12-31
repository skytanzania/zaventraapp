import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/realtime.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'chat_screen.dart';
import 'edit_profile_screen.dart';
import 'premium_screen.dart';
import 'profile_screen.dart';
import '../core/i18n.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});
  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  StreamSubscription<Set<String>>? _rt; // live updates

  @override
  void initState() {
    super.initState();
    _rt = onRealtime({'notify'}, () {
      if (mounted) _load();
    });
    _load();
  }

  @override
  void dispose() {
    _rt?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('notifications');
      if (!mounted) return;
      setState(() => _list = asMapList(r['notifications']));
      context.read<AppState>().clearNotificationBadge();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  IconData _icon(String t) {
    switch (t) {
      case 'like':
        return Icons.favorite_rounded;
      case 'superlike':
        return Icons.star_rounded;
      case 'match':
        return Icons.favorite_rounded;
      case 'visit':
        return Icons.visibility_rounded;
      case 'spark':
        return Icons.bolt_rounded;
      case 'automatch':
        return Icons.near_me_rounded;
      case 'premium':
        return Icons.workspace_premium_rounded;
      case 'verified':
        return Icons.verified_rounded;
      case 'photo_approved':
        return Icons.check_circle_rounded;
      case 'photo_rejected':
        return Icons.shield_rounded;
      case 'follow':
        return Icons.person_add_alt_1_rounded;
      case 'missed_call':
        return Icons.phone_missed_rounded;
      case 'gift':
        return Icons.card_giftcard_rounded;
      case 'date':
        return Icons.wb_sunny_rounded;
      case 'goodbye':
        return Icons.volunteer_activism_rounded;
      default:
        return Icons.notifications_rounded;
    }
  }

  void _tap(Map<String, dynamic> n) {
    final t = asStr(n['type']) ?? '';
    final uid = asInt(n['user_id']);
    if (asBool(n['gated'])) {
      push(context, PremiumScreen());
    } else if (uid != null && (t == 'date' || t == 'goodbye')) {
      push(context, ChatScreen(userId: uid));
    } else if (uid != null) {
      push(context, ProfileScreen(userId: uid));
    } else if (t.startsWith('photo') || t == 'verification_rejected') {
      push(context, EditProfileScreen());
    } else if (t == 'premium' || t == 'payment_rejected') {
      push(context, PremiumScreen());
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = _list;
    return Scaffold(
      appBar: AppBar(title: Text(tr('Notifications'))),
      body: _error != null
          ? ErrorRetry(message: _error!, onRetry: () {
              setState(() => _error = null);
              _load();
            })
          : l == null
              ? Loading()
              : l.isEmpty
                  ? EmptyState(icon: Icons.notifications_none_rounded, title: tr("You're all caught up"), text: tr('Likes, matches and visitors will show up here.'))
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.separated(
                        itemCount: l.length,
                        separatorBuilder: (_, __) => Divider(height: 1, color: ZColors.line),
                        itemBuilder: (_, i) {
                          final n = l[i];
                          final type = asStr(n['type']) ?? '';
                          final gated = asBool(n['gated']);
                          final photo = asStr(n['photo']);
                          return ListTile(
                            tileColor: asBool(n['read']) ? null : ZColors.tint(Color(0xFFFDF3F8)),
                            contentPadding: EdgeInsets.symmetric(horizontal: 18, vertical: 6),
                            leading: photo != null && !gated
                                ? ZAvatar(url: photo, name: asStr(n['name']), seed: asInt(n['user_id']) ?? 0, size: 50)
                                : CircleAvatar(
                                    radius: 25,
                                    backgroundColor: ZColors.soft,
                                    child: Icon(gated ? Icons.lock_rounded : _icon(type), color: ZColors.brand),
                                  ),
                            title: Text(asStr(n['text']) ?? '', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14.5)),
                            subtitle: Text(timeAgo(n['ts']), style: TextStyle(color: ZColors.muted, fontSize: 12)),
                            onTap: () => _tap(n),
                          );
                        },
                      ),
                    ),
    );
  }
}
