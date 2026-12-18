import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:provider/provider.dart';

import '../core/app_state.dart';
import '../core/push.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../core/i18n.dart';

/// Shown once, the first time the app opens: asks for location and notifications,
/// explaining why each helps. Either can be skipped and turned on later.
class PermissionsScreen extends StatefulWidget {
  const PermissionsScreen({super.key});
  @override
  State<PermissionsScreen> createState() => _PermissionsScreenState();
}

class _PermissionsScreenState extends State<PermissionsScreen> {
  bool _loc = false;
  bool _notif = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _check();
  }

  Future<void> _check() async {
    var loc = false;
    try {
      final p = await Geolocator.checkPermission();
      loc = p == LocationPermission.always || p == LocationPermission.whileInUse;
    } catch (_) {}
    final n = await Push.isPermitted();
    if (mounted) setState(() {
      _loc = loc;
      _notif = n;
    });
  }

  Future<void> _askLocation() async {
    final ok = await context.read<AppState>().updateLocation(prompt: true);
    if (mounted) setState(() => _loc = ok);
  }

  Future<void> _askNotifications() async {
    final ok = await Push.requestPermission();
    if (mounted) setState(() => _notif = ok);
  }

  Future<void> _allowAll() async {
    setState(() => _busy = true);
    if (!_loc) await _askLocation();
    if (!_notif) await _askNotifications();
    if (!mounted) return;
    setState(() => _busy = false);
    await context.read<AppState>().finishPermissions();
  }

  Widget _tile({required IconData icon, required Color color, required String title, required String text, required bool done, required VoidCallback onAllow}) {
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.fromLTRB(16, 16, 12, 16),
      decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(20), border: Border.all(color: ZColors.line), boxShadow: zShadow(.05)),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Container(
          width: 46,
          height: 46,
          decoration: BoxDecoration(color: color.withValues(alpha: .12), borderRadius: BorderRadius.circular(14)),
          child: Icon(icon, color: color, size: 26),
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: ZColors.ink)),
            const SizedBox(height: 4),
            Text(text, style: TextStyle(color: ZColors.muted, height: 1.35, fontSize: 13.5)),
          ]),
        ),
        const SizedBox(width: 8),
        done
            ? const Padding(padding: EdgeInsets.only(top: 10), child: Icon(Icons.check_circle_rounded, color: ZColors.ok, size: 28))
            : TextButton(onPressed: onAllow, child: Text(tr('Allow'))),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final allDone = _loc && _notif;
    return Scaffold(
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(22, 26, 22, 22), children: [
          Center(child: ClipRRect(borderRadius: BorderRadius.circular(24), child: Image.asset('assets/images/logo.png', width: 84, height: 84))),
          const SizedBox(height: 18),
          Text(tr('Welcome to ZAVENTRA'), textAlign: TextAlign.center, style: TextStyle(fontSize: 26, fontWeight: FontWeight.w800, color: ZColors.ink, letterSpacing: -.4)),
          const SizedBox(height: 8),
          Text(tr('Two quick permissions help ZAVENTRA work at its best. You can change them any time in your phone settings.'),
              textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, height: 1.4)),
          const SizedBox(height: 26),
          _tile(
            icon: Icons.near_me_rounded,
            color: ZColors.brand,
            title: tr('Location'),
            text: tr('See how far away people are, find matches near you and get auto-matched with people close by. Your exact location is never shown.'),
            done: _loc,
            onAllow: _askLocation,
          ),
          _tile(
            icon: Icons.notifications_active_rounded,
            color: ZColors.violet,
            title: tr('Notifications'),
            text: tr('Know the moment you get a message, a like or a match — plus when a time capsule opens or someone challenges you to a duel.'),
            done: _notif,
            onAllow: _askNotifications,
          ),
          const SizedBox(height: 12),
          GradientButton(
            label: allDone ? tr('Continue') : tr('Allow & continue'),
            icon: allDone ? Icons.arrow_forward_rounded : Icons.check_rounded,
            loading: _busy,
            onPressed: _allowAll,
          ),
          const SizedBox(height: 6),
          if (!allDone)
            Center(
              child: TextButton(
                onPressed: () => context.read<AppState>().finishPermissions(),
                child: Text(tr('Not now'), style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600)),
              ),
            ),
        ]),
      ),
    );
  }
}
