import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/safety.dart';
import '../core/app_state.dart';
import '../core/config.dart';
import '../core/models.dart';
import '../ui/google_button.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'dna_screen.dart';
import 'edit_profile_screen.dart';
import 'follows_screen.dart';
import 'notifications_screen.dart';
import 'premium_screen.dart';
import 'profile_screen.dart';
import 'safe_date_screen.dart';
import 'spark_screen.dart';
import 'auth_screens.dart';
import 'settings_screen.dart';
import 'call_history_screen.dart';
import 'language_screen.dart';
import '../core/i18n.dart';
import 'shop_screen.dart';
import 'wallet_screen.dart';

class MeScreen extends StatelessWidget {
  const MeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    if (!s.loggedIn) return _GuestMe();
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
        title: Text(tr('My ZAVENTRA')),
        actions: [NotifBell(), IconButton(icon: Icon(Icons.settings_outlined), onPressed: () => push(context, SettingsScreen()))],
      ),
      body: RefreshIndicator(
        onRefresh: () => s.refreshMe(),
        child: ListView(padding: EdgeInsets.fromLTRB(16, 4, 16, 30), children: [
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
              SizedBox(height: 12),
              Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                Flexible(child: Text('${s.myName}${u['age'] != null ? ', ${u['age']}' : ''}', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900))),
                if (verified) Padding(padding: EdgeInsets.only(left: 6), child: Icon(Icons.verified, color: ZColors.blue)),
                if (s.isPremium) Padding(padding: EdgeInsets.only(left: 8), child: PremiumBadge()),
              ]),
              SizedBox(height: 4),
              Text(trf('Profile {0}% complete · {1} views', [completeness, asInt(u['profile_views']) ?? 0]), style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600)),
              SizedBox(height: 10),
              Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                _FollowStat(n: asInt(u['followers_count']) ?? 0, one: tr('Follower'), many: tr('Followers'), onTap: () => push(context, FollowsScreen(userId: s.myId, name: s.myName, isMe: true)).then((_) => s.refreshMe())),
                Container(width: 1, height: 26, margin: EdgeInsets.symmetric(horizontal: 18), color: ZColors.line),
                _FollowStat(n: asInt(u['following_count']) ?? 0, one: trc('following_count', 'Following'), many: trc('following_count', 'Following'), onTap: () => push(context, FollowsScreen(userId: s.myId, name: s.myName, isMe: true, following: true)).then((_) => s.refreshMe())),
              ]),
              SizedBox(height: 14),
              Row(children: [
                Expanded(child: OutlinedButton.icon(onPressed: () => push(context, ProfileScreen(userId: s.myId)), icon: Icon(Icons.visibility_outlined), label: Text(tr('Preview')))),
                SizedBox(width: 10),
                Expanded(child: FilledButton.icon(onPressed: () => push(context, EditProfileScreen()), icon: Icon(Icons.edit_outlined), label: Text(tr('Edit profile')))),
              ]),
            ]),
          ),
          ZCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              SectionTitle(tr("Today's vibe"), icon: Icons.mood_rounded),
              Text(tr('Tell people what you are up for. Lasts 24 hours — others can filter Discover by vibe.'), style: TextStyle(color: ZColors.muted, fontSize: 13)),
              SizedBox(height: 12),
              Wrap(spacing: 8, runSpacing: 8, children: [
                ...s.vibes.entries.map((e) => ChoiceChip(
                      label: Text(tr(e.value)),
                      selected: vibe == e.key,
                      onSelected: (_) => _setVibe(context, vibe == e.key ? 'none' : e.key),
                    )),
              ]),
            ]),
          ),
          _AutoMatchCard(),
          if (asBool(kind['badge']) || asInt(kind['reply_rate']) != null)
            ZCard(
              color: ZColors.tint(Color(0xFFE7F8EE)),
              child: Row(children: [
                Text('💚', style: TextStyle(fontSize: 28)),
                SizedBox(width: 12),
                Expanded(
                  child: Text(
                    asBool(kind['badge'])
                        ? trf('You have the Kind Replier badge! You reply to {0}% of first messages.', [asInt(kind['reply_rate'])])
                        : trf('You reply to {0}% of first messages. Reach 70% to earn the Kind Replier badge.', [asInt(kind['reply_rate'])]),
                    style: TextStyle(fontWeight: FontWeight.w600, color: ZColors.greenText),
                  ),
                ),
              ]),
            ),
          _tile(context, Icons.science_rounded, tr('Values DNA'), dnaDone == 0 ? tr('Take the 1-minute quiz to unlock match %') : trf('{0} of {1} answered', [dnaDone, s.dnaQuestions.isEmpty ? 12 : s.dnaQuestions.length]),
              () => push(context, DnaScreen())),
          _tile(context, Icons.card_giftcard_rounded, tr('Gifts & coins'), _walletLine(s), () => push(context, const WalletScreen()), color: ZColors.brand),
          _tile(context, Icons.shopping_bag_rounded, tr('Extras'), tr('Verified badge, Boosts, Super Likes and message packs'), () => push(context, ShopScreen()), color: ZColors.violet),
          _tile(context, Icons.bolt_rounded, tr('Daily Spark'), tr('Answer today’s question and see everyone else’s'), () => push(context, SparkScreen()), color: ZColors.gold),
          _tile(context, Icons.workspace_premium_rounded, tr('Premium'),
              s.isPremium
                  ? trf('Active until {0}', [_date(u['premium_until'])])
                  : s.messagesLeft >= 0
                      ? trf('{0} of {1} free messages left · unlimited chats with Premium', [s.messagesLeft, s.freeMessageLimit])
                      : tr('Unlimited messages, see who likes you & more'),
              () => push(context, PremiumScreen()), color: ZColors.gold),
          _tile(context, Icons.verified_rounded, tr('Get verified'), verified ? tr('Verified ✓') : verification == 'pending' ? tr('Your selfie is being reviewed') : tr('Earn the blue badge with a quick selfie'),
              verified ? null : () => push(context, VerifyScreen()), color: ZColors.blue),
          _tile(context, Icons.shield_moon_rounded, tr('Safe Date'), tr('Share your date plans with someone you trust'), () => push(context, SafeDatesScreen()), color: ZColors.ok),
          _tile(context, Icons.notifications_none_rounded, tr('Notifications'), s.unreadNotifications > 0 ? '${s.unreadNotifications} new' : tr('Likes, matches and visitors'),
              () => push(context, NotificationsScreen())),
          _tile(context, Icons.health_and_safety_outlined, tr('Safety tips'), tr('How to date safely online'), () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=safety'), mode: LaunchMode.externalApplication)),
          _tile(context, Icons.call_rounded, tr('Call history'), tr('Voice and video calls with your matches'), () => push(context, CallHistoryScreen())),
          _tile(context, Icons.translate_rounded, tr('Language'), I18n.nameOf(I18n.lang), () => push(context, LanguageScreen())),
          _tile(context, Icons.settings_outlined, tr('Settings & privacy'), tr('Soul First, incognito, password, blocked members'), () => push(context, SettingsScreen())),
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
      showSnack(context, key == 'none' ? tr('Vibe cleared') : tr('Vibe set for 24 hours ✨'));
    } on ApiException catch (e) {
      if (context.mounted) showSnack(context, e.message, error: true);
    }
  }

  String _walletLine(AppState s) {
    final w = asMap(s.user?['wallet']);
    final coins = asInt(w['coins']) ?? 0, pts = asInt(w['points']) ?? 0;
    return coins == 0 && pts == 0 ? tr('Send gifts in calls and lives, use the gifts you receive') : trf('🪙 {0} coins · 🎁 {1} gift points', [coins, pts]);
  }

  Widget _tile(BuildContext context, IconData icon, String title, String sub, VoidCallback? onTap, {Color color = ZColors.brand}) {
    return ZCard(
      padding: EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      margin: EdgeInsets.only(bottom: 10),
      onTap: onTap,
      child: Row(children: [
        Container(
          width: 44,
          height: 44,
          decoration: BoxDecoration(color: color.withValues(alpha: .12), borderRadius: BorderRadius.circular(14)),
          child: Icon(icon, color: color),
        ),
        SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
            SizedBox(height: 2),
            Text(sub, style: TextStyle(color: ZColors.muted, fontSize: 13)),
          ]),
        ),
        if (onTap != null) Icon(Icons.chevron_right_rounded, color: ZColors.muted),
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
      final faces = await Faces.count(x.path);
      if (!mounted) return;
      if (faces == 0) {
        showSnack(context, tr('We could not see your face. Take the selfie in good light, looking at the camera.'), error: true);
        return;
      }
      final r = await Api.upload('me/verify', 'selfie', File(x.path), {if (faces > 0) 'face': '$faces'});
      if (!mounted) return;
      context.read<AppState>().setUser(r['user']);
      showSnack(context, r['message']?.toString() ?? tr('Sent!'));
      Navigator.pop(context);
    } on ApiException catch (e) {
      if (!mounted) return;
      showSnack(context, e.message, error: true);
      if (e.code == 'verify_payment') push(context, ShopScreen());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(tr('Get verified')), actions: [NotifBell()]),
      body: ListView(padding: EdgeInsets.all(22), children: [
        Center(
          child: Container(
            width: 120,
            height: 120,
            decoration: BoxDecoration(color: ZColors.blue.withValues(alpha: .12), shape: BoxShape.circle),
            child: Center(child: Text('✌️', style: TextStyle(fontSize: 60))),
          ),
        ),
        SizedBox(height: 22),
        Text(tr('Show us it’s really you'), textAlign: TextAlign.center, style: TextStyle(fontSize: 24, fontWeight: FontWeight.w900)),
        SizedBox(height: 10),
        Text(
          tr('Take a selfie while showing two fingers (✌️) next to your face. A moderator compares it with your profile photos. The selfie is never shown on your profile and is deleted after review.'),
          textAlign: TextAlign.center,
          style: TextStyle(color: ZColors.muted, height: 1.45),
        ),
        SizedBox(height: 28),
        if (context.watch<AppState>().user?['verify_allowed'] == false) ...[
          Container(
            padding: EdgeInsets.all(14),
            decoration: BoxDecoration(color: ZColors.blue.withValues(alpha: .08), borderRadius: BorderRadius.circular(16)),
            child: Text(tr('Verification is part of the Verified badge — a one-time payment, or free with Premium. Get it first, then take your selfie.'),
                textAlign: TextAlign.center, style: TextStyle(fontWeight: FontWeight.w600, height: 1.4)),
          ),
          SizedBox(height: 14),
          GradientButton(label: tr('Get the Verified badge'), icon: Icons.verified_rounded, onPressed: () => push(context, ShopScreen())),
        ] else
          GradientButton(label: tr('Take my selfie'), icon: Icons.camera_alt_rounded, loading: _busy, onPressed: _take),
      ]),
    );
  }
}

/// "Auto-match nearby": when two members who both switched this on are close to each other
/// and fit each other's preferences, ZAVENTRA matches them automatically.
class _AutoMatchCard extends StatefulWidget {
  const _AutoMatchCard();
  @override
  State<_AutoMatchCard> createState() => _AutoMatchCardState();
}

class _AutoMatchCardState extends State<_AutoMatchCard> {
  bool _busy = false;
  double? _km;

  Future<void> _save(bool enabled, double km) async {
    final s = context.read<AppState>();
    setState(() => _busy = true);
    try {
      if (enabled) {
        final ok = await s.updateLocation(prompt: true);
        if (!ok) {
          if (mounted) showSnack(context, tr('Turn on location so we can find people near you.'), error: true);
          return;
        }
      }
      final r = await Api.post('me/automatch', {'enabled': enabled, 'km': km.round()});
      if (!mounted) return;
      s.setUser(r['user']);
      s.addAutoMatches(r['auto_matches']);
      showSnack(context, enabled ? tr('📍 Auto-match is on — we will match you with people nearby who fit your preferences.') : tr('Auto-match turned off'));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final u = context.watch<AppState>().user ?? {};
    final on = asBool(u['auto_match']);
    final km = _km ?? (asInt(u['auto_km']) ?? 25).toDouble().clamp(1, 300).toDouble();
    return ZCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Text('📍', style: TextStyle(fontSize: 24)),
          SizedBox(width: 10),
          Expanded(child: Text(tr('Auto-match nearby'), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16.5))),
          if (_busy) SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)),
          Switch(value: on, onChanged: _busy ? null : (v) => _save(v, km)),
        ]),
        Text(tr('When someone near you also has this on and you fit each other’s age, gender and country preferences, we match you automatically — no swiping needed.'),
            style: TextStyle(color: ZColors.muted, fontSize: 13, height: 1.35)),
        if (on) ...[
          SizedBox(height: 8),
          Text(trf('Within {0} km', [km.round()]), style: TextStyle(fontWeight: FontWeight.w700)),
          Slider(
            value: km,
            min: 1,
            max: 300,
            divisions: 299,
            label: '${km.round()} km',
            onChanged: (v) => setState(() => _km = v),
            onChangeEnd: (v) => _save(true, v),
          ),
        ],
      ]),
    );
  }
}

class _GuestMe extends StatelessWidget {
  const _GuestMe();

  @override
  Widget build(BuildContext context) {
    final features = [
      ['📍', tr('Auto-match nearby'), tr('Get matched automatically with compatible people close to you.')],
      ['💬', tr('Chat with anyone'), tr('Message any member — no need to wait for a match.')],
      ['✨', tr('Daily Spark'), tr('One question a day for the whole world. Answer to unlock everyone else’s.')],
      ['🧬', tr('Values DNA'), tr('See how much you really have in common before you say hello.')],
      ['🛡', tr('Safe & screened'), tr('Every photo is checked — nudity never gets through. Scam Shield watches chats.')],
    ];
    return Scaffold(
      body: Container(
        decoration: BoxDecoration(gradient: zNightGradient),
        child: SafeArea(
          child: ListView(padding: EdgeInsets.fromLTRB(24, 28, 24, 24), children: [
            Row(children: [
              ClipRRect(borderRadius: BorderRadius.circular(14), child: Image.asset('assets/images/logo.png', width: 46, height: 46)),
              SizedBox(width: 12),
              Text(tr('ZAVENTRA'), style: TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w900, letterSpacing: 3)),
            ]),
            SizedBox(height: 30),
            Text(tr('Meet someone\nworth meeting.'), style: TextStyle(color: Colors.white, fontSize: 36, height: 1.1, fontWeight: FontWeight.w900)),
            SizedBox(height: 12),
            Text(tr('Create your free profile to like, match and chat with real people around the world.'),
                style: TextStyle(color: Colors.white.withValues(alpha: .85), fontSize: 15.5, height: 1.45)),
            SizedBox(height: 26),
            ...features.map((f) => Padding(
                  padding: EdgeInsets.only(bottom: 14),
                  child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(f[0], style: TextStyle(fontSize: 26)),
                    SizedBox(width: 14),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(f[1], style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15.5)),
                        Text(f[2], style: TextStyle(color: Colors.white.withValues(alpha: .75), fontSize: 13.5, height: 1.35)),
                      ]),
                    ),
                  ]),
                )),
            SizedBox(height: 18),
            GoogleSignInButton(),
            if (asStr(context.watch<AppState>().config['google_client_id']) != null) SizedBox(height: 12),
            GradientButton(label: tr('Create free account'), icon: Icons.favorite_rounded, onPressed: () => push(context, RegisterScreen())),
            SizedBox(height: 12),
            SizedBox(
              height: 54,
              child: OutlinedButton(
                style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: BorderSide(color: Colors.white.withValues(alpha: .5), width: 1.5)),
                onPressed: () => push(context, LoginScreen()),
                child: Text(tr('Log in')),
              ),
            ),
            SizedBox(height: 16),
            Wrap(alignment: WrapAlignment.center, spacing: 6, children: [
              TextButton(onPressed: () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=safety'), mode: LaunchMode.externalApplication), child: Text(tr('Safety tips'), style: TextStyle(color: Colors.white70))),
              TextButton(onPressed: () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=terms'), mode: LaunchMode.externalApplication), child: Text(tr('Terms'), style: TextStyle(color: Colors.white70))),
              TextButton(onPressed: () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=child_safety'), mode: LaunchMode.externalApplication), child: Text(tr('Child safety'), style: TextStyle(color: Colors.white70))),
              TextButton(onPressed: () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=privacy'), mode: LaunchMode.externalApplication), child: Text(tr('Privacy'), style: TextStyle(color: Colors.white70))),
            ]),
          ]),
        ),
      ),
    );
  }
}


class _FollowStat extends StatelessWidget {
  final int n;
  final String one, many;
  final VoidCallback onTap;
  const _FollowStat({required this.n, required this.one, required this.many, required this.onTap});
  @override
  Widget build(BuildContext context) => InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: 10, vertical: 4),
          child: Column(children: [
            Text('$n', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
            Text(n == 1 ? one : many, style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600, fontSize: 13)),
          ]),
        ),
      );
}
