import 'dart:ui' as ui;

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/i18n.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../screens/auth_screens.dart';
import '../screens/chat_screen.dart';
import '../screens/premium_screen.dart';
import '../screens/shop_screen.dart';
import 'google_button.dart';
import 'theme.dart';

void showSnack(BuildContext context, String msg, {bool error = false}) {
  final m = ScaffoldMessenger.maybeOf(context);
  if (m == null) return;
  m.hideCurrentSnackBar();
  m.showSnackBar(SnackBar(
    content: Text(msg, style: TextStyle(fontWeight: FontWeight.w600)),
    backgroundColor: error ? Color(0xFFB91C1C) : ZColors.ink,
  ));
}

/// Shows why something could not be sent. Texts stopped by the contact shield (code 'shield') get a
/// clear dialog with the reason; everything else is a normal message at the bottom.
void showSendError(BuildContext context, String message, String? code) {
  if (code != 'shield') {
    showSnack(context, message, error: true);
    return;
  }
  showDialog<void>(
    context: context,
    builder: (c) => AlertDialog(
      icon: const Icon(Icons.gpp_bad_rounded, color: Color(0xFFB91C1C), size: 44),
      title: Text(tr('Message blocked'), textAlign: TextAlign.center),
      content: Text('$message\n\n${tr('Get to know each other safely here: calls and video calls with your matches are free.')}'),
      actions: [FilledButton(onPressed: () => Navigator.pop(c), child: Text(tr('I understand')))],
    ),
  );
}

Future<T?> push<T>(BuildContext context, Widget page) =>
    Navigator.of(context).push<T>(MaterialPageRoute(settings: RouteSettings(name: _screenName(page)), builder: (_) => page));

/// "ChatScreen" → "chat" (used for screen-view analytics).
String _screenName(Widget w) => w.runtimeType
    .toString()
    .replaceAll(RegExp(r'Screen$'), '')
    .replaceAllMapped(RegExp(r'(?<=[a-z0-9])([A-Z])'), (m) => '_${m[1]}')
    .toLowerCase()
    .replaceAll(RegExp(r'[^a-z0-9_]'), '');

class GradientButton extends StatelessWidget {
  final String label;
  final VoidCallback? onPressed;
  final IconData? icon;
  final bool loading;
  final bool expand;
  final Gradient gradient;
  final double height;
  const GradientButton({super.key, required this.label, this.onPressed, this.icon, this.loading = false, this.expand = true, this.gradient = zGradient, this.height = 54});

  @override
  Widget build(BuildContext context) {
    final disabled = onPressed == null || loading;
    return Opacity(
      opacity: onPressed == null ? .55 : 1,
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: disabled ? null : onPressed,
          child: Ink(
            height: height,
            width: expand ? double.infinity : null,
            decoration: BoxDecoration(
              gradient: gradient,
              borderRadius: BorderRadius.circular(16),
              boxShadow: [BoxShadow(color: ZColors.brand.withValues(alpha: .28), blurRadius: 18, offset: Offset(0, 8))],
            ),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: 22),
              child: Center(
                widthFactor: 1,
                child: loading
                    ? SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                    : Row(mainAxisSize: MainAxisSize.min, children: [
                        if (icon != null) ...[Icon(icon, color: Colors.white, size: 20), SizedBox(width: 8)],
                        Flexible(child: Text(label, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 16))),
                      ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class InitialsBox extends StatelessWidget {
  final String? name;
  final int seed;
  final double fontSize;
  const InitialsBox({super.key, this.name, this.seed = 0, this.fontSize = 56});

  static const _pal = [
    [Color(0xFFFF3D8B), Color(0xFF7C3AED)],
    [Color(0xFFF97316), Color(0xFFE11D74)],
    [Color(0xFF06B6D4), Color(0xFF7C3AED)],
    [Color(0xFF10B981), Color(0xFF0EA5E9)],
    [Color(0xFF8B5CF6), Color(0xFFEC4899)],
  ];

  @override
  Widget build(BuildContext context) {
    final c = _pal[seed.abs() % _pal.length];
    final n = (name ?? '').trim();
    return Container(
      decoration: BoxDecoration(gradient: LinearGradient(colors: c, begin: Alignment.topLeft, end: Alignment.bottomRight)),
      alignment: Alignment.center,
      child: Text(n.isEmpty ? '?' : n.substring(0, 1).toUpperCase(),
          style: TextStyle(color: Colors.white.withValues(alpha: .92), fontSize: fontSize, fontWeight: FontWeight.w800)),
    );
  }
}

class NetImg extends StatelessWidget {
  final String? url;
  final String? name;
  final int seed;
  final BoxFit fit;
  final double initialsSize;
  /// Decode width in physical pixels; keeps grids light and fast.
  final int? cacheWidth;
  const NetImg({super.key, this.url, this.name, this.seed = 0, this.fit = BoxFit.cover, this.initialsSize = 56, this.cacheWidth});

  @override
  Widget build(BuildContext context) {
    final u = url;
    if (u == null || u.isEmpty) return InitialsBox(name: name, seed: seed, fontSize: initialsSize);
    return CachedNetworkImage(
      imageUrl: u,
      fit: fit,
      memCacheWidth: cacheWidth,
      fadeInDuration: Duration(milliseconds: 150),
      fadeOutDuration: Duration.zero,
      placeholder: (c, _) => Container(color: ZColors.skeleton),
      errorWidget: (c, _, __) => InitialsBox(name: name, seed: seed, fontSize: initialsSize),
    );
  }
}

class ZAvatar extends StatelessWidget {
  final String? url;
  final String? name;
  final int seed;
  final double size;
  final bool online;
  final bool ring;
  const ZAvatar({super.key, this.url, this.name, this.seed = 0, this.size = 48, this.online = false, this.ring = false});

  @override
  Widget build(BuildContext context) {
    final dpr = MediaQuery.maybeDevicePixelRatioOf(context) ?? 2.5;
    Widget img = ClipOval(
        child: SizedBox(width: size, height: size, child: NetImg(url: url, name: name, seed: seed, initialsSize: size * .42, cacheWidth: (size * dpr).round())));
    if (ring) {
      img = Container(
        padding: EdgeInsets.all(2.5),
        decoration: BoxDecoration(shape: BoxShape.circle, gradient: zGradient),
        child: Container(padding: EdgeInsets.all(2), decoration: BoxDecoration(shape: BoxShape.circle, color: ZColors.card), child: img),
      );
    }
    if (!online) return img;
    return Stack(clipBehavior: Clip.none, children: [
      img,
      Positioned(
        right: 1,
        bottom: 1,
        child: Container(
          width: size * .26,
          height: size * .26,
          decoration: BoxDecoration(color: Color(0xFF22C55E), shape: BoxShape.circle, border: Border.all(color: ZColors.card, width: 2)),
        ),
      ),
    ]);
  }
}

class Pill extends StatelessWidget {
  final String text;
  final IconData? icon;
  final Color? _color;
  final Color? _bg;
  final double fontSize;
  const Pill(this.text, {super.key, this.icon, Color? color, Color? bg, this.fontSize = 12.5})
      : _color = color,
        _bg = bg;
  Color get color => _color ?? ZColors.pillText;
  Color get bg => _bg ?? ZColors.soft;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 11, vertical: 6),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(30)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (icon != null) ...[Icon(icon, size: fontSize + 2, color: color), SizedBox(width: 5)],
        Flexible(child: Text(text, overflow: TextOverflow.ellipsis, style: TextStyle(color: color, fontWeight: FontWeight.w700, fontSize: fontSize))),
      ]),
    );
  }
}

class PremiumBadge extends StatelessWidget {
  const PremiumBadge({super.key});
  @override
  Widget build(BuildContext context) => Container(
        padding: EdgeInsets.symmetric(horizontal: 8, vertical: 3),
        decoration: BoxDecoration(gradient: zGoldGradient, borderRadius: BorderRadius.circular(20)),
        child: Text(tr('PREMIUM'), style: TextStyle(color: Colors.white, fontSize: 10.5, fontWeight: FontWeight.w900, letterSpacing: .5)),
      );
}

class ZCard extends StatelessWidget {
  final Widget child;
  final EdgeInsets padding;
  final EdgeInsets margin;
  final Color? color;
  final Gradient? gradient;
  final VoidCallback? onTap;
  const ZCard({super.key, required this.child, this.padding = const EdgeInsets.all(18), this.margin = const EdgeInsets.only(bottom: 14), this.color, this.gradient, this.onTap});

  @override
  Widget build(BuildContext context) {
    Widget body = Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(22),
        onTap: onTap,
        child: Ink(
          decoration: BoxDecoration(
            color: gradient == null ? (color ?? ZColors.card) : null,
            gradient: gradient,
            borderRadius: BorderRadius.circular(22),
            border: gradient == null ? Border.all(color: ZColors.line) : null,
          ),
          child: Padding(padding: padding, child: child),
        ),
      ),
    );
    // Glow appearance: frosted glass.
    if (ZColors.glow && gradient == null) {
      body = ClipRRect(
        borderRadius: BorderRadius.circular(22),
        child: BackdropFilter(filter: ui.ImageFilter.blur(sigmaX: 16, sigmaY: 16), child: body),
      );
    }
    return Padding(padding: margin, child: body);
  }
}

class SectionTitle extends StatelessWidget {
  final String text;
  final IconData? icon;
  final Widget? trailing;
  const SectionTitle(this.text, {super.key, this.icon, this.trailing});
  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(bottom: 12),
        child: Row(children: [
          if (icon != null) ...[Icon(icon, color: ZColors.brand, size: 20), SizedBox(width: 8)],
          Expanded(child: Text(text, style: TextStyle(fontSize: 16.5, fontWeight: FontWeight.w800, color: ZColors.ink))),
          if (trailing != null) trailing!,
        ]),
      );
}

class EmptyState extends StatelessWidget {
  final IconData icon;
  final String title;
  final String text;
  final Widget? action;
  const EmptyState({super.key, required this.icon, required this.title, required this.text, this.action});

  @override
  Widget build(BuildContext context) {
    return Center(
      child: SingleChildScrollView(
        padding: EdgeInsets.all(32),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Container(
            width: 84,
            height: 84,
            decoration: BoxDecoration(color: ZColors.tint(Color(0xFFFBEAF3)), borderRadius: BorderRadius.circular(28)),
            child: Icon(icon, color: ZColors.brand, size: 38),
          ),
          SizedBox(height: 18),
          Text(title, textAlign: TextAlign.center, style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: ZColors.ink)),
          SizedBox(height: 8),
          Text(text, textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, height: 1.4)),
          if (action != null) ...[SizedBox(height: 20), action!],
        ]),
      ),
    );
  }
}

class ErrorRetry extends StatelessWidget {
  final String message;
  final VoidCallback onRetry;
  const ErrorRetry({super.key, required this.message, required this.onRetry});
  @override
  Widget build(BuildContext context) => EmptyState(
        icon: Icons.wifi_off_rounded,
        title: tr('Something went wrong'),
        text: message,
        action: FilledButton.icon(onPressed: onRetry, icon: Icon(Icons.refresh), label: Text(tr('Try again'))),
      );
}

class Loading extends StatelessWidget {
  const Loading({super.key});
  @override
  Widget build(BuildContext context) => Center(child: CircularProgressIndicator(color: ZColors.brand));
}

/// Grid card for a member: photo, name, age, country flag, distance and Smart Match score,
/// with optional one-tap Like and Chat buttons.
class MemberCard extends StatelessWidget {
  final Member m;
  final VoidCallback? onTap;
  final Widget? footer;
  final Widget? tag;
  final VoidCallback? onLike;
  final VoidCallback? onMessage;
  const MemberCard({super.key, required this.m, this.onTap, this.footer, this.tag, this.onLike, this.onMessage});

  @override
  Widget build(BuildContext context) {
    final dpr = MediaQuery.maybeDevicePixelRatioOf(context) ?? 2.5;
    final width = MediaQuery.sizeOf(context).width / 2;
    final place = m.city.isNotEmpty ? m.city : m.country;
    return GestureDetector(
      onTap: onTap,
      child: Container(
        decoration: BoxDecoration(color: ZColors.card, borderRadius: BorderRadius.circular(20), boxShadow: zShadow(.06)),
        clipBehavior: Clip.antiAlias,
        child: Column(children: [
          Expanded(
            child: Stack(fit: StackFit.expand, children: [
              NetImg(url: m.thumb, name: m.name, seed: m.id, cacheWidth: (width * dpr).round().clamp(200, 700)),
              Positioned.fill(
                child: IgnorePointer(
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(begin: Alignment(0, .05), end: Alignment.bottomCenter, colors: [Colors.transparent, Color(0xD90B0614)]),
                    ),
                  ),
                ),
              ),
              Positioned(
                top: 8,
                left: 8,
                right: 8,
                child: Row(children: [
                  if (tag != null) tag!,
                  Spacer(),
                  if (m.online && !m.gated)
                    Container(
                      width: 12,
                      height: 12,
                      decoration: BoxDecoration(color: Color(0xFF22C55E), shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 2)),
                    ),
                ]),
              ),
              Positioned(
                left: 11,
                right: 11,
                bottom: 10,
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                  Row(children: [
                    Flexible(
                      child: Text(m.gated ? tr('Someone special') : m.nameAge,
                          maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 16, letterSpacing: -.2)),
                    ),
                    if (m.verified && !m.gated) Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified_rounded, color: Color(0xFF60B8FF), size: 16)),
                  ]),
                  SizedBox(height: 3),
                  Text(m.gated ? tr('Premium to reveal') : '${m.flag}  ${place.isEmpty ? 'Somewhere on Earth' : place}',
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withValues(alpha: .92), fontSize: 12.5, fontWeight: FontWeight.w500)),
                  if (!m.gated && m.distanceText != null) ...[
                    SizedBox(height: 6),
                    GlassPill(icon: Icons.near_me_rounded, text: '${m.distanceText} away'),
                  ],
                ]),
              ),
              if (m.gated) Center(child: Icon(Icons.lock_rounded, color: Colors.white, size: 34)),
            ]),
          ),
          if (onLike != null || onMessage != null)
            Padding(
              padding: EdgeInsets.fromLTRB(8, 8, 8, 8),
              child: Row(children: [
                if (onLike != null)
                  Expanded(
                    child: _CardAction(
                      icon: m.liked ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                      label: m.liked ? tr('Liked') : tr('Like'),
                      color: ZColors.brand,
                      filled: m.liked,
                      onTap: m.liked ? null : onLike,
                    ),
                  ),
                if (onLike != null && onMessage != null) SizedBox(width: 8),
                if (onMessage != null) Expanded(child: _CardAction(icon: Icons.chat_bubble_outline_rounded, label: tr('Chat'), color: ZColors.violet, onTap: onMessage)),
              ]),
            ),
          if (footer != null) footer!,
        ]),
      ),
    );
  }
}

class _CardAction extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;
  final bool filled;
  final VoidCallback? onTap;
  const _CardAction({required this.icon, required this.label, required this.color, this.filled = false, this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: filled ? color : color.withValues(alpha: .08),
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: SizedBox(
          height: 38,
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(icon, size: 18, color: filled ? Colors.white : color),
            SizedBox(width: 6),
            Text(label, style: TextStyle(color: filled ? Colors.white : color, fontWeight: FontWeight.w700, fontSize: 13.5)),
          ]),
        ),
      ),
    );
  }
}

/// "92% match" badge (Smart Match score).
class ScoreBadge extends StatelessWidget {
  final int score;
  const ScoreBadge({super.key, required this.score});
  @override
  Widget build(BuildContext context) {
    final hot = score >= 80;
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        gradient: hot ? zGradient : null,
        color: hot ? null : Colors.black.withValues(alpha: .45),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(Icons.auto_awesome_rounded, color: Colors.white, size: 13),
        SizedBox(width: 4),
        Text(trf('{0}% match', [score]), style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 11.5)),
      ]),
    );
  }
}

/// Small translucent pill for text over photos.
class GlassPill extends StatelessWidget {
  final IconData icon;
  final String text;
  const GlassPill({super.key, required this.icon, required this.text});
  @override
  Widget build(BuildContext context) => Container(
        padding: EdgeInsets.symmetric(horizontal: 8, vertical: 4),
        decoration: BoxDecoration(color: Colors.white.withValues(alpha: .2), borderRadius: BorderRadius.circular(20)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          Icon(icon, color: Colors.white, size: 12),
          SizedBox(width: 4),
          Flexible(child: Text(text, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 11.5))),
        ]),
      );
}

/// A larger frosted label used on the call screen.
class GlassChip extends StatelessWidget {
  final IconData icon;
  final String text;
  const GlassChip({super.key, required this.icon, required this.text});
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
        decoration: BoxDecoration(color: Colors.white.withValues(alpha: .16), borderRadius: BorderRadius.circular(30), border: Border.all(color: Colors.white24)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          Icon(icon, color: Colors.white, size: 18),
          const SizedBox(width: 8),
          Flexible(child: Text(text, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 14))),
        ]),
      );
}

/// Placeholder grid shown while members load (feels faster than a spinner).
class SliverSkeletonGrid extends StatefulWidget {
  final int count;
  final double aspect;
  const SliverSkeletonGrid({super.key, this.count = 6, this.aspect = .62});
  @override
  State<SliverSkeletonGrid> createState() => _SliverSkeletonGridState();
}

class _SliverSkeletonGridState extends State<SliverSkeletonGrid> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: Duration(milliseconds: 900))..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return SliverPadding(
      padding: EdgeInsets.fromLTRB(14, 6, 14, 14),
      sliver: SliverGrid(
        gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 12, crossAxisSpacing: 12, childAspectRatio: widget.aspect),
        delegate: SliverChildBuilderDelegate(
          (_, i) => FadeTransition(
            opacity: Tween<double>(begin: .45, end: 1).animate(_c),
            child: Container(decoration: BoxDecoration(color: ZColors.skeleton, borderRadius: BorderRadius.circular(20))),
          ),
          childCount: widget.count,
        ),
      ),
    );
  }
}

/// One-tap Like from a grid card. [refresh] redraws the card.
Future<void> likeMember(BuildContext context, Member m, VoidCallback refresh) async {
  if (!requireAuth(context, trf('Create a free account to like {0} — if they like you back, it’s a match!', [m.name]))) return;
  if (m.liked) return;
  m.liked = true;
  refresh();
  HapticFeedback.lightImpact();
  try {
    final r = await Api.post('like', {'to': m.id, 'type': 'like'});
    if (!context.mounted) return;
    if (r['match'] == true) {
      HapticFeedback.mediumImpact();
      showMatchDialog(context, Member.from(r['user']));
    } else {
      showSnack(context, trf('You liked {0} 💗', [m.name]));
    }
  } on ApiException catch (e) {
    m.liked = false;
    refresh();
    if (!context.mounted) return;
    if (e.code == 'limit') {
      showPremiumUpsell(context, e.message);
    } else {
      showSnack(context, e.message, error: true);
    }
  }
}

/// Opens a chat with [m] (asks guests to sign up first).
void openChat(BuildContext context, Member m) {
  if (!requireAuth(context, trf('Create a free account to chat with {0}.', [m.name]))) return;
  push(context, ChatScreen(userId: m.id, preview: m));
}

/// "It's a Match!" celebration.
Future<void> showMatchDialog(BuildContext context, Member other) {
  final me = context.read<AppState>();
  return showDialog(
    context: context,
    builder: (ctx) => Dialog(
      backgroundColor: Colors.transparent,
      insetPadding: EdgeInsets.all(22),
      child: Container(
        padding: EdgeInsets.fromLTRB(22, 30, 22, 18),
        decoration: BoxDecoration(gradient: zGradient, borderRadius: BorderRadius.circular(30)),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(tr("It's a Match!"), style: TextStyle(color: Colors.white, fontSize: 36, fontWeight: FontWeight.w900, fontStyle: FontStyle.italic)),
          SizedBox(height: 6),
          Text(trf('You and {0} like each other.', [other.name]), textAlign: TextAlign.center, style: TextStyle(color: Colors.white, fontSize: 15)),
          SizedBox(height: 24),
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Container(
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 4)),
                child: ZAvatar(url: me.myPhoto, name: me.myName, seed: me.myId, size: 104)),
            Transform.translate(
              offset: Offset(0, 0),
              child: Container(
                width: 48,
                height: 48,
                margin: EdgeInsets.symmetric(horizontal: 6),
                decoration: BoxDecoration(color: Colors.white, shape: BoxShape.circle),
                child: Icon(Icons.favorite, color: ZColors.brand),
              ),
            ),
            Container(
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 4)),
                child: ZAvatar(url: other.photo, name: other.name, seed: other.id, size: 104)),
          ]),
          SizedBox(height: 26),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: ZColors.brand),
              onPressed: () {
                Navigator.pop(ctx);
                push(context, ChatScreen(userId: other.id, preview: other));
              },
              icon: Icon(Icons.chat_bubble_rounded),
              label: Text(tr('Send a message')),
            ),
          ),
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(tr('Keep exploring'), style: TextStyle(color: Colors.white))),
        ]),
      ),
    ),
  );
}

/// Premium upsell when a limit is reached or a feature is locked.
Future<void> showPremiumUpsell(BuildContext context, String message) {
  return showModalBottomSheet(
    context: context,
    backgroundColor: ZColors.sheet,
    shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(24, 26, 24, 16),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Container(
              width: 70,
              height: 70,
              decoration: BoxDecoration(gradient: zGoldGradient, borderRadius: BorderRadius.circular(22)),
              child: Icon(Icons.workspace_premium_rounded, color: Colors.white, size: 38)),
          SizedBox(height: 16),
          Text(tr('Go further with Premium'), style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900)),
          SizedBox(height: 8),
          Text(message, textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, height: 1.4)),
          SizedBox(height: 20),
          GradientButton(
              label: tr('See Premium plans'),
              icon: Icons.workspace_premium_rounded,
              gradient: zGoldGradient,
              onPressed: () {
                Navigator.pop(ctx);
                push(context, PremiumScreen());
              }),
          SizedBox(height: 4),
          TextButton.icon(
              onPressed: () {
                Navigator.pop(ctx);
                push(context, ShopScreen());
              },
              icon: Icon(Icons.shopping_bag_rounded),
              label: Text(tr('Or buy just what you need in Extras'))),
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(tr('Maybe later'))),
        ]),
      ),
    ),
  );
}

/// Searchable picker used for countries and long option lists.
Future<String?> pickFromList(BuildContext context, String title, List<String> items, {String? current, String? clearLabel}) {
  return showModalBottomSheet<String>(
    context: context,
    isScrollControlled: true,
    backgroundColor: ZColors.sheet,
    shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (ctx) => _SearchList(title: title, items: items, current: current, clearLabel: clearLabel),
  );
}

class _SearchList extends StatefulWidget {
  final String title;
  final List<String> items;
  final String? current;
  final String? clearLabel;
  const _SearchList({required this.title, required this.items, this.current, this.clearLabel});
  @override
  State<_SearchList> createState() => _SearchListState();
}

class _SearchListState extends State<_SearchList> {
  String q = '';
  @override
  Widget build(BuildContext context) {
    final list = widget.items.where((e) => e.toLowerCase().contains(q.toLowerCase())).toList();
    return SizedBox(
      height: MediaQuery.of(context).size.height * .8,
      child: Column(children: [
        Padding(
          padding: EdgeInsets.fromLTRB(20, 20, 20, 8),
          child: Text(widget.title, style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        ),
        Padding(
          padding: EdgeInsets.symmetric(horizontal: 16, vertical: 6),
          child: TextField(
            autofocus: false,
            decoration: InputDecoration(prefixIcon: Icon(Icons.search), hintText: tr('Search')),
            onChanged: (v) => setState(() => q = v),
          ),
        ),
        if (widget.clearLabel != null)
          ListTile(leading: Icon(Icons.public), title: Text(widget.clearLabel!), onTap: () => Navigator.pop(context, '')),
        Expanded(
          child: ListView.builder(
            itemCount: list.length,
            itemBuilder: (_, i) => ListTile(
              title: Text(tr(list[i])),
              trailing: list[i] == widget.current ? Icon(Icons.check_circle, color: ZColors.brand) : null,
              onTap: () => Navigator.pop(context, list[i]),
            ),
          ),
        ),
      ]),
    );
  }
}

/// Returns true when signed in; otherwise shows the "join or log in" sheet.
bool requireAuth(BuildContext context, [String? reason]) {
  if (context.read<AppState>().loggedIn) return true;
  showAuthSheet(context, reason ?? tr('Create a free account or log in to continue.'));
  return false;
}

Future<void> showAuthSheet(BuildContext context, String reason) {
  return showModalBottomSheet(
    context: context,
    backgroundColor: ZColors.sheet,
    shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(24, 26, 24, 14),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          ClipRRect(borderRadius: BorderRadius.circular(20), child: Image.asset('assets/images/logo.png', width: 68, height: 68)),
          SizedBox(height: 14),
          Text(tr('Join ZAVENTRA'), style: TextStyle(fontSize: 23, fontWeight: FontWeight.w900)),
          SizedBox(height: 8),
          Text(reason, textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted, height: 1.4)),
          SizedBox(height: 22),
          GoogleSignInButton(onDone: () => Navigator.of(context).popUntil((r) => r.isFirst)),
          if (asStr(context.read<AppState>().config['google_client_id']) != null) SizedBox(height: 10),
          GradientButton(
            label: tr('Create free account'),
            icon: Icons.favorite_rounded,
            onPressed: () {
              Navigator.pop(ctx);
              push(context, RegisterScreen());
            },
          ),
          SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            height: 52,
            child: OutlinedButton(
              onPressed: () {
                Navigator.pop(ctx);
                push(context, LoginScreen());
              },
              child: Text(tr('I already have an account')),
            ),
          ),
          SizedBox(height: 6),
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(tr('Keep browsing'))),
        ]),
      ),
    ),
  );
}

/// Full-screen prompt for tabs that need an account.
class GuestPrompt extends StatelessWidget {
  final IconData icon;
  final String title;
  final String text;
  const GuestPrompt({super.key, required this.icon, required this.title, required this.text});

  @override
  Widget build(BuildContext context) {
    return EmptyState(
      icon: icon,
      title: title,
      text: text,
      action: Column(mainAxisSize: MainAxisSize.min, children: [
        SizedBox(width: 260, child: GradientButton(label: tr('Create free account'), onPressed: () => push(context, RegisterScreen()))),
        SizedBox(height: 8),
        TextButton(onPressed: () => push(context, LoginScreen()), child: Text(tr('Log in'))),
      ]),
    );
  }
}
