import 'package:flutter/material.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/push.dart';
import '../core/config.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'premium_screen.dart';

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});
  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  bool _saving = false;

  Future<void> _privacy(String key, Object value) async {
    final s = context.read<AppState>();
    final u = s.user ?? {};
    if (key == 'incognito' && value == true && !s.isPremium) {
      showPremiumUpsell(context, 'Incognito mode lets you browse privately — only people you like can see you.');
      return;
    }
    final body = <String, dynamic>{
      'hide_age': asBool(u['hide_age']),
      'show_distance': asBool(u['show_distance']),
      'email_notify': asBool(u['email_notify']),
      'incognito': asBool(u['incognito']),
      'soul_first': asBool(u['soul_first']),
      'public_profile': asBool(u['public_profile']),
      'msg_privacy': asStr(u['msg_privacy']) ?? 'everyone',
    };
    body[key] = value;
    setState(() => _saving = true);
    try {
      final r = await Api.post('me/privacy', body);
      if (!mounted) return;
      s.setUser(r['user']);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _changePassword() async {
    final cur = TextEditingController();
    final nw = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text('Change password'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: cur, obscureText: true, decoration: InputDecoration(labelText: 'Current password')),
          SizedBox(height: 12),
          TextField(controller: nw, obscureText: true, decoration: InputDecoration(labelText: 'New password (8+)')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: Text('Change')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final r = await Api.post('me/password', {'current': cur.text, 'new': nw.text});
      if (mounted) showSnack(context, r['message']?.toString() ?? 'Password changed.');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _delete() async {
    final pw = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text('Delete account?'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          Text('This permanently deletes your profile, photos, matches and messages. It cannot be undone.'),
          SizedBox(height: 12),
          TextField(controller: pw, obscureText: true, decoration: InputDecoration(labelText: 'Enter your password')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text('Cancel')),
          FilledButton(style: FilledButton.styleFrom(backgroundColor: ZColors.red), onPressed: () => Navigator.pop(c, true), child: Text('Delete forever')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await Api.post('me/delete', {'password': pw.text});
      if (!mounted) return;
      await context.read<AppState>().logout();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  void _open(String page) => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=$page'), mode: LaunchMode.externalApplication);

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final u = s.user ?? {};
    Widget sw(String key, String title, String sub, {bool premium = false}) => SwitchListTile(
          value: asBool(u[key]),
          onChanged: _saving ? null : (v) => _privacy(key, v),
          title: Row(children: [
            Flexible(child: Text(title, style: TextStyle(fontWeight: FontWeight.w700))),
            if (premium) Padding(padding: EdgeInsets.only(left: 8), child: PremiumBadge()),
          ]),
          subtitle: Text(sub),
        );
    return Scaffold(
      appBar: AppBar(title: Text('Settings & privacy')),
      body: ListView(padding: EdgeInsets.fromLTRB(12, 4, 12, 30), children: [
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Appearance', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
            SizedBox(height: 4),
            Text('Light, dark, or follow your phone’s setting.', style: TextStyle(color: ZColors.muted, fontSize: 13)),
            SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: SegmentedButton<String>(
                segments: [
                  ButtonSegment(value: 'system', label: Text('System'), icon: Icon(Icons.brightness_auto_rounded)),
                  ButtonSegment(value: 'light', label: Text('Light'), icon: Icon(Icons.light_mode_rounded)),
                  ButtonSegment(value: 'dark', label: Text('Dark'), icon: Icon(Icons.dark_mode_rounded)),
                ],
                selected: {s.themeMode},
                onSelectionChanged: (v) => s.setThemeMode(v.first),
              ),
            ),
          ]),
        ),
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 6),
          child: SwitchListTile(
            value: u['push_enabled'] == null ? true : asBool(u['push_enabled']),
            onChanged: (v) async {
              if (v && !await Push.isPermitted()) {
                final ok = await Push.requestPermission();
                if (!ok) {
                  if (context.mounted) showSnack(context, 'Allow notifications for ZAVENTRA in your phone settings first.', error: true);
                  await openAppSettings();
                  return;
                }
              }
              try {
                await s.setPushEnabled(v);
              } on ApiException catch (e) {
                if (context.mounted) showSnack(context, e.message, error: true);
              }
            },
            title: Text('Push notifications', style: TextStyle(fontWeight: FontWeight.w700)),
            subtitle: Text('Messages, likes, matches, duels and time capsules — even when the app is closed.'),
          ),
        ),
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 6),
          child: Column(children: [
            sw('soul_first', '🔒 Soul First mode', 'Your photos stay blurred until you and the other person have each sent 3 messages. Personality first.'),
            sw('hide_age', 'Hide my age', 'Your age is not shown on your profile.'),
            sw('show_distance', 'Show distance', 'Let others see roughly how far away you are.'),
            sw('incognito', 'Incognito mode', 'Only people you like can see you, and your visits stay private.', premium: true),
            sw('public_profile', 'Visible to visitors', 'People browsing ZAVENTRA before signing up can see your profile. Turn off to show it to members only.'),
            sw('email_notify', 'Email notifications', 'Emails for new matches and messages while you are away.'),
          ]),
        ),
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Who can message me', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
            SizedBox(height: 4),
            Text('Anyone can start a chat with you, or only people you have matched with.', style: TextStyle(color: ZColors.muted, fontSize: 13)),
            SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: SegmentedButton<String>(
                segments: [
                  ButtonSegment(value: 'everyone', label: Text('Everyone'), icon: Icon(Icons.public)),
                  ButtonSegment(value: 'matches', label: Text('Only matches'), icon: Icon(Icons.favorite)),
                ],
                selected: {asStr(u['msg_privacy']) ?? 'everyone'},
                onSelectionChanged: _saving ? null : (v) => _privacy('msg_privacy', v.first),
              ),
            ),
          ]),
        ),
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 4),
          child: Column(children: [
            ListTile(leading: Icon(Icons.alternate_email), title: Text('Email'), subtitle: Text(asStr(u['email']) ?? '')),
            ListTile(leading: Icon(Icons.key_outlined), title: Text('Change password'), trailing: Icon(Icons.chevron_right), onTap: _changePassword),
            ListTile(leading: Icon(Icons.block), title: Text('Blocked members'), trailing: Icon(Icons.chevron_right), onTap: () => push(context, BlockedScreen())),
            ListTile(leading: Icon(Icons.workspace_premium_outlined), title: Text('Premium & payments'), trailing: Icon(Icons.chevron_right), onTap: () => push(context, PremiumScreen())),
          ]),
        ),
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 4),
          child: Column(children: [
            ListTile(leading: Icon(Icons.health_and_safety_outlined), title: Text('Safety tips'), onTap: () => _open('safety')),
            ListTile(
              leading: Icon(Icons.child_care_rounded),
              title: Text('Child Safety Standards'),
              subtitle: Text('Report child-safety concerns from any profile or chat → Report'),
              onTap: () => _open('child_safety'),
            ),
            ListTile(leading: Icon(Icons.description_outlined), title: Text('Terms of Service'), onTap: () => _open('terms')),
            ListTile(leading: Icon(Icons.privacy_tip_outlined), title: Text('Privacy Policy'), onTap: () => _open('privacy')),
            if (asStr(s.config['contact_email']) != null)
              ListTile(
                leading: Icon(Icons.support_agent),
                title: Text('Contact support'),
                subtitle: Text(asStr(s.config['contact_email'])!),
                onTap: () => launchUrl(Uri.parse('mailto:${asStr(s.config['contact_email'])}')),
              ),
          ]),
        ),
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 4),
          child: Column(children: [
            ListTile(
              leading: Icon(Icons.logout),
              title: Text('Log out', style: TextStyle(fontWeight: FontWeight.w700)),
              onTap: () => context.read<AppState>().logout(),
            ),
            ListTile(
              leading: Icon(Icons.delete_forever_outlined, color: ZColors.red),
              title: Text('Delete account', style: TextStyle(color: ZColors.red, fontWeight: FontWeight.w700)),
              onTap: _delete,
            ),
          ]),
        ),
        Center(child: Text('ZAVENTRA for Android · v1.0', style: TextStyle(color: ZColors.muted, fontSize: 12))),
      ]),
    );
  }
}

class BlockedScreen extends StatefulWidget {
  const BlockedScreen({super.key});
  @override
  State<BlockedScreen> createState() => _BlockedScreenState();
}

class _BlockedScreenState extends State<BlockedScreen> {
  List<Map<String, dynamic>>? _list;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('blocked');
      if (mounted) setState(() => _list = asMapList(r['users']));
    } catch (_) {
      if (mounted) setState(() => _list = []);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = _list;
    return Scaffold(
      appBar: AppBar(title: Text('Blocked members')),
      body: l == null
          ? Loading()
          : l.isEmpty
              ? EmptyState(icon: Icons.block, title: 'No one blocked', text: 'Members you block will appear here.')
              : ListView(
                  children: l.map((u) {
                    final m = Member(u);
                    return ListTile(
                      leading: ZAvatar(url: m.photo, name: m.name, seed: m.id, size: 44),
                      title: Text(m.name),
                      trailing: OutlinedButton(
                        onPressed: () async {
                          await Api.post('unblock', {'id': m.id});
                          _load();
                        },
                        child: Text('Unblock'),
                      ),
                    );
                  }).toList(),
                ),
    );
  }
}
