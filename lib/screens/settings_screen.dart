import 'package:flutter/material.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/push.dart';
import '../core/config.dart';
import '../core/i18n.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'language_screen.dart';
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
      showPremiumUpsell(context, tr('Incognito mode lets you browse privately — only people you like can see you.'));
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
        title: Text(tr('Change password')),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: cur, obscureText: true, decoration: InputDecoration(labelText: tr('Current password'))),
          SizedBox(height: 12),
          TextField(controller: nw, obscureText: true, decoration: InputDecoration(labelText: tr('New password (8+)'))),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('Cancel'))),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(tr('Change'))),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final r = await Api.post('me/password', {'current': cur.text, 'new': nw.text});
      if (mounted) showSnack(context, r['message']?.toString() ?? tr('Password changed.'));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _delete() async {
    final pw = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(tr('Delete account?')),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(tr('This permanently deletes your profile, photos, matches and messages. It cannot be undone.')),
          SizedBox(height: 12),
          TextField(controller: pw, obscureText: true, decoration: InputDecoration(labelText: tr('Enter your password'))),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('Cancel'))),
          FilledButton(style: FilledButton.styleFrom(backgroundColor: ZColors.red), onPressed: () => Navigator.pop(c, true), child: Text(tr('Delete forever'))),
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

  Future<void> _confirmLogout() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        icon: const Icon(Icons.logout_rounded),
        title: Text(tr('Log out of ZAVENTRA?')),
        content: Text(tr('You can log back in any time.')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('Cancel'))),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(tr('Log out'))),
        ],
      ),
    );
    if (ok == true && mounted) await context.read<AppState>().logout();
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
      appBar: AppBar(title: Text(tr('Settings & privacy')), actions: [NotifBell()]),
      body: ListView(padding: EdgeInsets.fromLTRB(12, 4, 12, 30), children: [
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 4),
          child: ListTile(
            leading: Icon(Icons.translate_rounded, color: ZColors.brand),
            title: Text(tr('Language'), style: TextStyle(fontWeight: FontWeight.w700)),
            subtitle: Text(I18n.nameOf(I18n.lang)),
            trailing: Icon(Icons.chevron_right_rounded),
            onTap: () => push(context, LanguageScreen()),
          ),
        ),
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(tr('Appearance'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
            SizedBox(height: 4),
            Text(tr('Light, dark, Glow, or follow your phone’s setting.'), style: TextStyle(color: ZColors.muted, fontSize: 13)),
            SizedBox(height: 14),
            Row(children: [
              for (final t in [
                ('system', tr('System'), Icons.brightness_auto_rounded),
                ('light', tr('Light'), Icons.light_mode_rounded),
                ('dark', tr('Dark'), Icons.dark_mode_rounded),
                ('glow', tr('Glow'), Icons.auto_awesome_rounded),
              ])
                Expanded(child: _ThemeTile(id: t.$1, label: t.$2, icon: t.$3, selected: s.themeMode == t.$1, onTap: () => s.setThemeMode(t.$1))),
            ]),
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
                  if (context.mounted) showSnack(context, tr('Allow notifications for ZAVENTRA in your phone settings first.'), error: true);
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
            title: Text(tr('Push notifications'), style: TextStyle(fontWeight: FontWeight.w700)),
            subtitle: Text(tr('Messages, likes, matches, duels and time capsules — even when the app is closed.')),
          ),
        ),
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 6),
          child: Column(children: [
            sw('soul_first', tr('🔒 Soul First mode'), tr('Your photos stay blurred until you and the other person have each sent 3 messages. Personality first.')),
            sw('hide_age', tr('Hide my age'), tr('Your age is not shown on your profile.')),
            sw('show_distance', tr('Show distance'), tr('Let others see roughly how far away you are.')),
            sw('incognito', tr('Incognito mode'), tr('Only people you like can see you, and your visits stay private.'), premium: true),
            sw('public_profile', tr('Visible to visitors'), tr('People browsing ZAVENTRA before signing up can see your profile. Turn off to show it to members only.')),
            sw('email_notify', tr('Email notifications'), tr('Emails for new matches and messages while you are away.')),
          ]),
        ),
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(tr('Who can message me'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
            SizedBox(height: 4),
            Text(tr('Anyone can start a chat with you, or only people you have matched with.'), style: TextStyle(color: ZColors.muted, fontSize: 13)),
            SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: SegmentedButton<String>(
                segments: [
                  ButtonSegment(value: 'everyone', label: Text(tr('Everyone')), icon: Icon(Icons.public)),
                  ButtonSegment(value: 'matches', label: Text(tr('Only matches')), icon: Icon(Icons.favorite)),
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
            ListTile(leading: Icon(Icons.alternate_email), title: Text(tr('Email')), subtitle: Text(asStr(u['email']) ?? '')),
            ListTile(leading: Icon(Icons.key_outlined), title: Text(tr('Change password')), trailing: Icon(Icons.chevron_right), onTap: _changePassword),
            ListTile(leading: Icon(Icons.block), title: Text(tr('Blocked members')), trailing: Icon(Icons.chevron_right), onTap: () => push(context, BlockedScreen())),
            ListTile(leading: Icon(Icons.workspace_premium_outlined), title: Text(tr('Premium & payments')), trailing: Icon(Icons.chevron_right), onTap: () => push(context, PremiumScreen())),
          ]),
        ),
        ZCard(
          padding: EdgeInsets.symmetric(vertical: 4),
          child: Column(children: [
            ListTile(leading: Icon(Icons.health_and_safety_outlined), title: Text(tr('Safety tips')), onTap: () => _open('safety')),
            ListTile(
              leading: Icon(Icons.child_care_rounded),
              title: Text(tr('Child Safety Standards')),
              subtitle: Text(tr('Report child-safety concerns from any profile or chat → Report')),
              onTap: () => _open('child_safety'),
            ),
            ListTile(leading: Icon(Icons.description_outlined), title: Text(tr('Terms of Service')), onTap: () => _open('terms')),
            ListTile(leading: Icon(Icons.privacy_tip_outlined), title: Text(tr('Privacy Policy')), onTap: () => _open('privacy')),
            if (asStr(s.config['contact_email']) != null)
              ListTile(
                leading: Icon(Icons.support_agent),
                title: Text(tr('Contact support')),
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
              title: Text(tr('Log out'), style: TextStyle(fontWeight: FontWeight.w700)),
              onTap: _confirmLogout,
            ),
            ListTile(
              leading: Icon(Icons.delete_forever_outlined, color: ZColors.red),
              title: Text(tr('Delete account'), style: TextStyle(color: ZColors.red, fontWeight: FontWeight.w700)),
              onTap: _delete,
            ),
          ]),
        ),
        Center(child: Text(tr('ZAVENTRA for Android · v1.0'), style: TextStyle(color: ZColors.muted, fontSize: 12))),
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
      appBar: AppBar(title: Text(tr('Blocked members')), actions: [NotifBell()]),
      body: l == null
          ? Loading()
          : l.isEmpty
              ? EmptyState(icon: Icons.block, title: tr('No one blocked'), text: tr('Members you block will appear here.'))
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
                        child: Text(tr('Unblock')),
                      ),
                    );
                  }).toList(),
                ),
    );
  }
}


/// One appearance choice with a small preview of how it looks.
class _ThemeTile extends StatelessWidget {
  final String id;
  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;
  const _ThemeTile({required this.id, required this.label, required this.icon, required this.selected, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final Gradient? g = switch (id) {
      'glow' => zGlowGradient,
      'system' => const LinearGradient(colors: [Color(0xFFF6F7FB), Color(0xFFF6F7FB), Color(0xFF0D0E13), Color(0xFF0D0E13)], stops: [0, .5, .5, 1], begin: Alignment.topLeft, end: Alignment.bottomRight),
      _ => null,
    };
    final fill = id == 'dark' ? const Color(0xFF0D0E13) : const Color(0xFFF6F7FB);
    final fg = (id == 'dark' || id == 'glow') ? Colors.white : const Color(0xFF111827);
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Column(children: [
          AnimatedContainer(
            duration: const Duration(milliseconds: 200),
            height: 62,
            decoration: BoxDecoration(
              color: g == null ? fill : null,
              gradient: g,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: selected ? ZColors.brand : ZColors.line, width: selected ? 2.4 : 1.2),
            ),
            child: Center(child: Icon(selected ? Icons.check_circle_rounded : icon, color: id == 'system' ? ZColors.brand : fg)),
          ),
          const SizedBox(height: 6),
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12.5, fontWeight: selected ? FontWeight.w800 : FontWeight.w600, color: selected ? ZColors.brand : ZColors.ink)),
        ]),
      ),
    );
  }
}
