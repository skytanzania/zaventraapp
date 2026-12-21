import 'dart:async';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:provider/provider.dart';

import '../core/app_state.dart';
import '../core/i18n.dart';
import '../core/perms.dart';
import '../core/push.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// Asks for every permission ZAVENTRA needs: notifications, location, camera, microphone and
/// nearby devices. Shown on first launch and again at every launch while one is missing.
/// A permission Android no longer prompts for gets an "Open settings" button instead.
class PermissionsScreen extends StatefulWidget {
  const PermissionsScreen({super.key});
  @override
  State<PermissionsScreen> createState() => _PermissionsScreenState();
}

class _PermissionsScreenState extends State<PermissionsScreen> {
  Map<AppPerm, bool> _ok = {};
  Map<AppPerm, bool> _blocked = {};
  bool _busy = false;
  AppLifecycleListener? _life;

  @override
  void initState() {
    super.initState();
    // back from the phone's Settings: show what changed
    _life = AppLifecycleListener(onResume: _check);
    _check();
  }

  @override
  void dispose() {
    _life?.dispose();
    super.dispose();
  }

  Future<void> _check() async {
    final ok = await Perms.all();
    final bl = <AppPerm, bool>{};
    await Future.wait(AppPerm.values.map((p) async => bl[p] = !(ok[p] ?? false) && await Perms.blocked(p)));
    if (mounted) {
      setState(() {
        _ok = ok;
        _blocked = bl;
      });
    }
  }

  Future<void> _ask(AppPerm p) async {
    if (_blocked[p] == true) {
      await Perms.openSettings();
      return;
    }
    final s = context.read<AppState>();
    switch (p) {
      case AppPerm.notifications:
        await Push.requestPermission();
      case AppPerm.location:
        // ask, then fetch the position in the background — never wait for GPS here
        if (!await Geolocator.isLocationServiceEnabled()) {
          await Geolocator.openLocationSettings();
        } else if (await Perms.request(AppPerm.location)) {
          unawaited(s.updateLocation());
        }
      default:
        await Perms.request(p);
    }
    await _check();
  }

  bool get _allDone => _ok.isNotEmpty && !_ok.containsValue(false);

  Future<void> _allowAll() async {
    if (_allDone) return _finish();
    setState(() => _busy = true);
    for (final p in AppPerm.values) {
      if (_ok[p] == true || _blocked[p] == true) continue;
      await _ask(p);
    }
    if (!mounted) return;
    setState(() => _busy = false);
    if (_allDone) {
      await _finish();
    } else if (_blocked.containsValue(true)) {
      showSnack(context, tr('Some permissions are turned off in your phone settings. Tap “Open settings” to allow them.'));
    }
  }

  Future<void> _finish() => context.read<AppState>().finishPermissions();

  ({IconData icon, Color color, String title, String text}) _info(AppPerm p) => switch (p) {
        AppPerm.notifications => (
            icon: Icons.notifications_active_rounded,
            color: ZColors.violet,
            title: tr('Notifications'),
            text: tr('Know the moment you get a message, a like, a match or a call — even when the app is closed.'),
          ),
        AppPerm.location => (
            icon: Icons.near_me_rounded,
            color: ZColors.brand,
            title: tr('Location'),
            text: tr('See how far away people are, find matches near you and get auto-matched with people close by. Your exact location is never shown.'),
          ),
        AppPerm.camera => (
            icon: Icons.videocam_rounded,
            color: ZColors.blue,
            title: tr('Camera'),
            text: tr('For video calls, profile photos and your verification selfie.'),
          ),
        AppPerm.microphone => (
            icon: Icons.mic_rounded,
            color: ZColors.ok,
            title: tr('Microphone'),
            text: tr('So people can hear you in voice and video calls.'),
          ),
        AppPerm.nearby => (
            icon: Icons.headphones_rounded,
            color: ZColors.gold,
            title: tr('Nearby devices'),
            text: tr('Use Bluetooth headphones and car speakers during calls.'),
          ),
      };

  Widget _tile(AppPerm p) {
    final i = _info(p);
    final done = _ok[p] == true;
    final blocked = _blocked[p] == true;
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.fromLTRB(14, 14, 10, 14),
      decoration: BoxDecoration(
        color: ZColors.card,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: done ? ZColors.ok.withValues(alpha: .45) : ZColors.line),
        boxShadow: zShadow(.05),
      ),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Container(
          width: 44,
          height: 44,
          decoration: BoxDecoration(color: i.color.withValues(alpha: .12), borderRadius: BorderRadius.circular(14)),
          child: Icon(i.icon, color: i.color, size: 25),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(i.title, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: ZColors.ink)),
            const SizedBox(height: 3),
            Text(i.text, style: TextStyle(color: ZColors.muted, height: 1.35, fontSize: 13.5)),
          ]),
        ),
        const SizedBox(width: 6),
        if (done)
          const Padding(padding: EdgeInsets.only(top: 8), child: Icon(Icons.check_circle_rounded, color: ZColors.ok, size: 28))
        else
          TextButton(onPressed: _busy ? null : () => _ask(p), child: Text(blocked ? tr('Open settings') : tr('Allow'))),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final missing = _ok.values.where((v) => !v).length;
    return Scaffold(
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(20, 22, 20, 22), children: [
          Center(child: ClipRRect(borderRadius: BorderRadius.circular(24), child: Image.asset('assets/images/logo.png', width: 76, height: 76))),
          const SizedBox(height: 16),
          Text(tr('Allow permissions'), textAlign: TextAlign.center, style: TextStyle(fontSize: 26, fontWeight: FontWeight.w800, color: ZColors.ink, letterSpacing: -.4)),
          const SizedBox(height: 8),
          Text(tr('ZAVENTRA needs these permissions to work well: messages and calls arrive instantly, calls have sound and video, and you see people near you.'),
              textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, height: 1.4)),
          const SizedBox(height: 22),
          if (_ok.isEmpty) const Padding(padding: EdgeInsets.all(30), child: Center(child: CircularProgressIndicator())) else ...AppPerm.values.map(_tile),
          const SizedBox(height: 10),
          GradientButton(
            label: _allDone ? tr('Continue') : tr('Allow all'),
            icon: _allDone ? Icons.arrow_forward_rounded : Icons.verified_user_rounded,
            loading: _busy,
            onPressed: _allowAll,
          ),
          if (!_allDone && _ok.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              missing == 1 ? tr('1 permission is still off. Some features will not work until you allow it.') : trf('{0} permissions are still off. Some features will not work until you allow them.', [missing]),
              textAlign: TextAlign.center,
              style: TextStyle(color: ZColors.amberText, fontSize: 13, fontWeight: FontWeight.w600),
            ),
            Center(
              child: TextButton(
                onPressed: _busy ? null : _finish,
                child: Text(tr('Not now'), style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600)),
              ),
            ),
          ],
        ]),
      ),
    );
  }
}
