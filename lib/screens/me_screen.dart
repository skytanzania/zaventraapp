import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/config.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import 'dna_screen.dart';
import 'edit_profile_screen.dart';
import 'notifications_screen.dart';
import 'premium_screen.dart';
import 'profile_screen.dart';
import 'safe_date_screen.dart';
import 'settings_screen.dart';

class MeScreen extends StatelessWidget {
  const MeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final u = s.user ?? {};
    final completeness = asInt(u['completeness']) ?? 0;
    final vibe = u['vibe'] is Map ? asStr((u['vibe'] as Map)['key']) : null;
    final dna = asStr(u['dna']) ?? '';
    final dnaDone = RegExp('[1-4]').allMatches(dna).length;
    final kind = asMap(u['kindness']);
    final verification = asStr(u['verification']);
    final verified = asBool(u['verified']);

    return Scaffold(
      appBar: AppBar(
        title: const Text('My ZAVENTRA'),
        actions: [IconButton(icon: const Icon(Icons.settings_outlined), onPressed: () => push(context, const SettingsScreen()))],
      ),
      body: RefreshIndicator(
        onRefresh: () => s.refreshMe(),
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 30), children: [
          ZCard(
            child: Column(children: [
              Stack(alignment: Alignment.center, children: [
                SizedBox(
                  width: 118,
                  height: 118,
                  child: CircularProgressIndicator(value: completeness / 100, strokeWidth: 5, backgroundColor: ZColors.line, color: ZColors.brand),
                ),
                ZAvatar(url: s.myPhoto, name: s.myName, seed: s.myId, size: 100),
              ]),
              const SizedBox(height: 12),
              Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                Flexible(child: Text('${s.myName}${u['age'] != null ? ', ${u['age']}' : ''}', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w900))),
                if (verified) const Padding(padding: EdgeInsets.only(left: 6), child: Icon(Icons.verified, color: ZColors.blue)),
                if (s.isPremium) const Padding(padding: EdgeInsets.only(left: 8), child: PremiumBadge()),
              ]),
              const SizedBox(height: 4),
              Text('Profile $completeness% complete · ${asInt(u['profile_views']) ?? 0} views', style: const TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600)),
              const SizedBox(height: 14),
              Row(children: [
                Expanded(child: OutlinedButton.icon(onPressed: () => push(context, ProfileScreen(userId: s.myId)), icon: const Icon(Icons.visibility_outlined), label: const Text('Preview'))),
                const SizedBox(width: 10),
                Expanded(child: FilledButton.icon(onPressed: () => push(context, const EditProfileScreen()), icon: const Icon(Icons.edit_outlined), label: const Text('Edit profile'))),
              ]),
            ]),
          ),
          ZCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const SectionTitle("Today's vibe", icon: Icons.mood_rounded),
              const Text('Tell people what you are up for. Lasts 24 hours — others can filter Discover by vibe.', style: TextStyle(color: ZColors.muted, fontSize: 13)),
              const SizedBox(height: 12),
              Wrap(spacing: 8, runSpacing: 8, children: [
                ...s.vibes.entries.map((e) => ChoiceChip(
                      label: Text(e.value),
                      selected: vibe == e.key,
                      onSelected: (_) => _setVibe(context, vibe == e.key ? 'none' : e.key),
                    )),
              ]),
            ]),
          ),
          if (asBool(kind['badge']) || asInt(kind['reply_rate']) != null)
            ZCard(
              color: const Color(0xFFE7F8EE),
              child: Row(children: [
                const Text('💚', style: TextStyle(fontSize: 28)),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    asBool(kind['badge'])
                        ? 'You have the Kind Replier badge! You reply to ${asInt(kind['reply_rate'])}% of first messages.'
                        : 'You reply to ${asInt(kind['reply_rate'])}% of first messages. Reach 70% to earn the Kind Replier badge.',
                    style: const TextStyle(fontWeight: FontWeight.w600, color: Color(0xFF166534)),
                  ),
                ),
              ]),
            ),
          _tile(context, Icons.science_rounded, 'Values DNA', dnaDone == 0 ? 'Take the 1-minute quiz to unlock match %' : '$dnaDone of ${s.dnaQuestions.isEmpty ? 12 : s.dnaQuestions.length} answered',
              () => push(context, const DnaScreen())),
          _tile(context, Icons.workspace_premium_rounded, 'Premium', s.isPremium ? 'Active until ${_date(u['premium_until'])}' : 'Unlimited likes, see who likes you & more',
              () => push(context, const PremiumScreen()), color: ZColors.gold),
          _tile(context, Icons.verified_rounded, 'Get verified', verified ? 'Verified ✓' : verification == 'pending' ? 'Your selfie is being reviewed' : 'Earn the blue badge with a quick selfie',
              verified ? null : () => push(context, const VerifyScreen()), color: ZColors.blue),
          _tile(context, Icons.shield_moon_rounded, 'Safe Date', 'Share your date plans with someone you trust', () => push(context, const SafeDatesScreen()), color: ZColors.ok),
          _tile(context, Icons.notifications_none_rounded, 'Notifications', s.unreadNotifications > 0 ? '${s.unreadNotifications} new' : 'Likes, matches and visitors',
              () => push(context, const NotificationsScreen())),
          _tile(context, Icons.health_and_safety_outlined, 'Safety tips', 'How to date safely online', () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=safety'), mode: LaunchMode.externalApplication)),
          _tile(context, Icons.settings_outlined, 'Settings & privacy', 'Soul First, incognito, password, blocked members', () => push(context, const SettingsScreen())),
        ]),
      ),
    );
  }

  static String _date(dynamic iso) {
    final d = parseTs(iso);
    return d == null ? '' : '${d.day}/${d.month}/${d.year}';
  }

  Future<void> _setVibe(BuildContext context, String key) async {
    try {
      final r = await Api.post('me/vibe', {'vibe': key});
      if (!context.mounted) return;
      context.read<AppState>().setUser(r['user']);
      showSnack(context, key == 'none' ? 'Vibe cleared' : 'Vibe set for 24 hours ✨');
    } on ApiException catch (e) {
      if (context.mounted) showSnack(context, e.message, error: true);
    }
  }

  Widget _tile(BuildContext context, IconData icon, String title, String sub, VoidCallback? onTap, {Color color = ZColors.brand}) {
    return ZCard(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      margin: const EdgeInsets.only(bottom: 10),
      onTap: onTap,
      child: Row(children: [
        Container(
          width: 44,
          height: 44,
          decoration: BoxDecoration(color: color.withValues(alpha: .12), borderRadius: BorderRadius.circular(14)),
          child: Icon(icon, color: color),
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
            const SizedBox(height: 2),
            Text(sub, style: const TextStyle(color: ZColors.muted, fontSize: 13)),
          ]),
        ),
        if (onTap != null) const Icon(Icons.chevron_right_rounded, color: ZColors.muted),
      ]),
    );
  }
}

class VerifyScreen extends StatefulWidget {
  const VerifyScreen({super.key});
  @override
  State<VerifyScreen> createState() => _VerifyScreenState();
}

class _VerifyScreenState extends State<VerifyScreen> {
  bool _busy = false;

  Future<void> _take() async {
    final x = await ImagePicker().pickImage(source: ImageSource.camera, preferredCameraDevice: CameraDevice.front, maxWidth: 1400, imageQuality: 85);
    if (x == null) return;
    setState(() => _busy = true);
    try {
      final r = await Api.upload('me/verify', 'selfie', File(x.path));
      if (!mounted) return;
      context.read<AppState>().setUser(r['user']);
      showSnack(context, r['message']?.toString() ?? 'Sent!');
      Navigator.pop(context);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Get verified')),
      body: ListView(padding: const EdgeInsets.all(22), children: [
        Center(
          child: Container(
            width: 120,
            height: 120,
            decoration: BoxDecoration(color: ZColors.blue.withValues(alpha: .12), shape: BoxShape.circle),
            child: const Center(child: Text('✌️', style: TextStyle(fontSize: 60))),
          ),
        ),
        const SizedBox(height: 22),
        const Text('Show us it’s really you', textAlign: TextAlign.center, style: TextStyle(fontSize: 24, fontWeight: FontWeight.w900)),
        const SizedBox(height: 10),
        const Text(
          'Take a selfie while showing two fingers (✌️) next to your face. A moderator compares it with your profile photos. The selfie is never shown on your profile and is deleted after review.',
          textAlign: TextAlign.center,
          style: TextStyle(color: ZColors.muted, height: 1.45),
        ),
        const SizedBox(height: 28),
        GradientButton(label: 'Take my selfie', icon: Icons.camera_alt_rounded, loading: _busy, onPressed: _take),
      ]),
    );
  }
}
