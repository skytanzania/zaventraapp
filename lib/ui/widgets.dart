import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/app_state.dart';
import '../core/models.dart';
import '../screens/auth_screens.dart';
import '../screens/chat_screen.dart';
import '../screens/premium_screen.dart';
import 'theme.dart';

void showSnack(BuildContext context, String msg, {bool error = false}) {
  final m = ScaffoldMessenger.maybeOf(context);
  if (m == null) return;
  m.hideCurrentSnackBar();
  m.showSnackBar(SnackBar(
    content: Text(msg, style: const TextStyle(fontWeight: FontWeight.w600)),
    backgroundColor: error ? const Color(0xFFB91C1C) : ZColors.ink,
  ));
}

Future<T?> push<T>(BuildContext context, Widget page) => Navigator.of(context).push<T>(MaterialPageRoute(builder: (_) => page));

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
              boxShadow: [BoxShadow(color: ZColors.brand.withValues(alpha: .28), blurRadius: 18, offset: const Offset(0, 8))],
            ),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 22),
              child: Center(
                widthFactor: 1,
                child: loading
                    ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                    : Row(mainAxisSize: MainAxisSize.min, children: [
                        if (icon != null) ...[Icon(icon, color: Colors.white, size: 20), const SizedBox(width: 8)],
                        Flexible(child: Text(label, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 16))),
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
  const NetImg({super.key, this.url, this.name, this.seed = 0, this.fit = BoxFit.cover, this.initialsSize = 56});

  @override
  Widget build(BuildContext context) {
    final u = url;
    if (u == null || u.isEmpty) return InitialsBox(name: name, seed: seed, fontSize: initialsSize);
    return CachedNetworkImage(
      imageUrl: u,
      fit: fit,
      fadeInDuration: const Duration(milliseconds: 180),
      placeholder: (c, _) => Container(color: ZColors.line),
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
    Widget img = ClipOval(child: SizedBox(width: size, height: size, child: NetImg(url: url, name: name, seed: seed, initialsSize: size * .42)));
    if (ring) {
      img = Container(
        padding: const EdgeInsets.all(2.5),
        decoration: const BoxDecoration(shape: BoxShape.circle, gradient: zGradient),
        child: Container(padding: const EdgeInsets.all(2), decoration: const BoxDecoration(shape: BoxShape.circle, color: Colors.white), child: img),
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
          decoration: BoxDecoration(color: const Color(0xFF22C55E), shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 2)),
        ),
      ),
    ]);
  }
}

class Pill extends StatelessWidget {
  final String text;
  final IconData? icon;
  final Color color;
  final Color bg;
  final double fontSize;
  const Pill(this.text, {super.key, this.icon, this.color = const Color(0xFF5B2A86), this.bg = ZColors.soft, this.fontSize = 12.5});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(30)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (icon != null) ...[Icon(icon, size: fontSize + 2, color: color), const SizedBox(width: 5)],
        Flexible(child: Text(text, overflow: TextOverflow.ellipsis, style: TextStyle(color: color, fontWeight: FontWeight.w700, fontSize: fontSize))),
      ]),
    );
  }
}

class PremiumBadge extends StatelessWidget {
  const PremiumBadge({super.key});
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
        decoration: BoxDecoration(gradient: zGoldGradient, borderRadius: BorderRadius.circular(20)),
        child: const Text('PREMIUM', style: TextStyle(color: Colors.white, fontSize: 10.5, fontWeight: FontWeight.w900, letterSpacing: .5)),
      );
}

class ZCard extends StatelessWidget {
  final Widget child;
  final EdgeInsets padding;
  final EdgeInsets margin;
  final Color color;
  final Gradient? gradient;
  final VoidCallback? onTap;
  const ZCard({super.key, required this.child, this.padding = const EdgeInsets.all(18), this.margin = const EdgeInsets.only(bottom: 14), this.color = Colors.white, this.gradient, this.onTap});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: margin,
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          borderRadius: BorderRadius.circular(22),
          onTap: onTap,
          child: Ink(
            decoration: BoxDecoration(
              color: gradient == null ? color : null,
              gradient: gradient,
              borderRadius: BorderRadius.circular(22),
              border: gradient == null ? Border.all(color: ZColors.line) : null,
            ),
            child: Padding(padding: padding, child: child),
          ),
        ),
      ),
    );
  }
}

class SectionTitle extends StatelessWidget {
  final String text;
  final IconData? icon;
  final Widget? trailing;
  const SectionTitle(this.text, {super.key, this.icon, this.trailing});
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Row(children: [
          if (icon != null) ...[Icon(icon, color: ZColors.brand, size: 20), const SizedBox(width: 8)],
          Expanded(child: Text(text, style: const TextStyle(fontSize: 16.5, fontWeight: FontWeight.w800, color: ZColors.ink))),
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
        padding: const EdgeInsets.all(32),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Container(
            width: 84,
            height: 84,
            decoration: BoxDecoration(color: const Color(0xFFFBEAF3), borderRadius: BorderRadius.circular(28)),
            child: Icon(icon, color: ZColors.brand, size: 38),
          ),
          const SizedBox(height: 18),
          Text(title, textAlign: TextAlign.center, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: ZColors.ink)),
          const SizedBox(height: 8),
          Text(text, textAlign: TextAlign.center, style: const TextStyle(color: ZColors.muted, height: 1.4)),
          if (action != null) ...[const SizedBox(height: 20), action!],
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
        title: 'Something went wrong',
        text: message,
        action: FilledButton.icon(onPressed: onRetry, icon: const Icon(Icons.refresh), label: const Text('Try again')),
      );
}

class Loading extends StatelessWidget {
  const Loading({super.key});
  @override
  Widget build(BuildContext context) => const Center(child: CircularProgressIndicator(color: ZColors.brand));
}

/// Grid card for a member (search, likes, matches).
class MemberCard extends StatelessWidget {
  final Member m;
  final VoidCallback? onTap;
  final Widget? footer;
  final Widget? tag;
  const MemberCard({super.key, required this.m, this.onTap, this.footer, this.tag});

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(20), border: Border.all(color: ZColors.line)),
        clipBehavior: Clip.antiAlias,
        child: Column(children: [
          Expanded(
            child: Stack(fit: StackFit.expand, children: [
              NetImg(url: m.photo, name: m.name, seed: m.id),
              const Positioned.fill(
                child: IgnorePointer(
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(begin: Alignment.center, end: Alignment.bottomCenter, colors: [Colors.transparent, Color(0xD9120620)]),
                    ),
                  ),
                ),
              ),
              if (m.online && !m.gated)
                Positioned(
                  top: 10,
                  right: 10,
                  child: Container(
                      width: 12,
                      height: 12,
                      decoration: BoxDecoration(color: const Color(0xFF22C55E), shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 2))),
                ),
              if (tag != null) Positioned(top: 8, left: 8, child: tag!),
              Positioned(
                left: 12,
                right: 12,
                bottom: 10,
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                  Row(children: [
                    Flexible(
                        child: Text(m.gated ? 'Someone special' : m.nameAge,
                            maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15.5))),
                    if (m.verified) const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, color: Color(0xFF60B8FF), size: 16)),
                  ]),
                  const SizedBox(height: 2),
                  Text(m.gated ? 'Premium to reveal' : m.place + (m.distance != null ? ' · ${m.distance} km' : ''),
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withValues(alpha: .9), fontSize: 12)),
                ]),
              ),
              if (m.gated) const Center(child: Icon(Icons.lock_rounded, color: Colors.white, size: 34)),
            ]),
          ),
          if (footer != null) footer!,
        ]),
      ),
    );
  }
}

/// "It's a Match!" celebration.
Future<void> showMatchDialog(BuildContext context, Member other) {
  final me = context.read<AppState>();
  return showDialog(
    context: context,
    builder: (ctx) => Dialog(
      backgroundColor: Colors.transparent,
      insetPadding: const EdgeInsets.all(22),
      child: Container(
        padding: const EdgeInsets.fromLTRB(22, 30, 22, 18),
        decoration: BoxDecoration(gradient: zGradient, borderRadius: BorderRadius.circular(30)),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          const Text("It's a Match!", style: TextStyle(color: Colors.white, fontSize: 36, fontWeight: FontWeight.w900, fontStyle: FontStyle.italic)),
          const SizedBox(height: 6),
          Text('You and ${other.name} like each other.', textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 15)),
          const SizedBox(height: 24),
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Container(
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 4)),
                child: ZAvatar(url: me.myPhoto, name: me.myName, seed: me.myId, size: 104)),
            Transform.translate(
              offset: const Offset(0, 0),
              child: Container(
                width: 48,
                height: 48,
                margin: const EdgeInsets.symmetric(horizontal: 6),
                decoration: const BoxDecoration(color: Colors.white, shape: BoxShape.circle),
                child: const Icon(Icons.favorite, color: ZColors.brand),
              ),
            ),
            Container(
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 4)),
                child: ZAvatar(url: other.photo, name: other.name, seed: other.id, size: 104)),
          ]),
          const SizedBox(height: 26),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: ZColors.brand),
              onPressed: () {
                Navigator.pop(ctx);
                push(context, ChatScreen(userId: other.id, preview: other));
              },
              icon: const Icon(Icons.chat_bubble_rounded),
              label: const Text('Send a message'),
            ),
          ),
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Keep exploring', style: TextStyle(color: Colors.white))),
        ]),
      ),
    ),
  );
}

/// Premium upsell when a limit is reached or a feature is locked.
Future<void> showPremiumUpsell(BuildContext context, String message) {
  return showModalBottomSheet(
    context: context,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(24, 26, 24, 16),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Container(
              width: 70,
              height: 70,
              decoration: BoxDecoration(gradient: zGoldGradient, borderRadius: BorderRadius.circular(22)),
              child: const Icon(Icons.workspace_premium_rounded, color: Colors.white, size: 38)),
          const SizedBox(height: 16),
          const Text('Go further with Premium', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900)),
          const SizedBox(height: 8),
          Text(message, textAlign: TextAlign.center, style: const TextStyle(color: ZColors.muted, height: 1.4)),
          const SizedBox(height: 20),
          GradientButton(
              label: 'See Premium plans',
              icon: Icons.workspace_premium_rounded,
              gradient: zGoldGradient,
              onPressed: () {
                Navigator.pop(ctx);
                push(context, const PremiumScreen());
              }),
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Maybe later')),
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
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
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
          padding: const EdgeInsets.fromLTRB(20, 20, 20, 8),
          child: Text(widget.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
          child: TextField(
            autofocus: false,
            decoration: const InputDecoration(prefixIcon: Icon(Icons.search), hintText: 'Search'),
            onChanged: (v) => setState(() => q = v),
          ),
        ),
        if (widget.clearLabel != null)
          ListTile(leading: const Icon(Icons.public), title: Text(widget.clearLabel!), onTap: () => Navigator.pop(context, '')),
        Expanded(
          child: ListView.builder(
            itemCount: list.length,
            itemBuilder: (_, i) => ListTile(
              title: Text(list[i]),
              trailing: list[i] == widget.current ? const Icon(Icons.check_circle, color: ZColors.brand) : null,
              onTap: () => Navigator.pop(context, list[i]),
            ),
          ),
        ),
      ]),
    );
  }
}

/// Returns true when signed in; otherwise shows the "join or log in" sheet.
bool requireAuth(BuildContext context, [String reason = 'Create a free account or log in to continue.']) {
  if (context.read<AppState>().loggedIn) return true;
  showAuthSheet(context, reason);
  return false;
}

Future<void> showAuthSheet(BuildContext context, String reason) {
  return showModalBottomSheet(
    context: context,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(24, 26, 24, 14),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          ClipRRect(borderRadius: BorderRadius.circular(20), child: Image.asset('assets/images/logo.png', width: 68, height: 68)),
          const SizedBox(height: 14),
          const Text('Join ZAVENTRA', style: TextStyle(fontSize: 23, fontWeight: FontWeight.w900)),
          const SizedBox(height: 8),
          Text(reason, textAlign: TextAlign.center, style: const TextStyle(color: ZColors.muted, height: 1.4)),
          const SizedBox(height: 22),
          GradientButton(
            label: 'Create free account',
            icon: Icons.favorite_rounded,
            onPressed: () {
              Navigator.pop(ctx);
              push(context, const RegisterScreen());
            },
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            height: 52,
            child: OutlinedButton(
              onPressed: () {
                Navigator.pop(ctx);
                push(context, const LoginScreen());
              },
              child: const Text('I already have an account'),
            ),
          ),
          const SizedBox(height: 6),
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Keep browsing')),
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
        SizedBox(width: 260, child: GradientButton(label: 'Create free account', onPressed: () => push(context, const RegisterScreen()))),
        const SizedBox(height: 8),
        TextButton(onPressed: () => push(context, const LoginScreen()), child: const Text('Log in')),
      ]),
    );
  }
}
