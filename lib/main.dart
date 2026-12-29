import 'dart:async';

import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:provider/provider.dart';
import 'core/google_auth.dart';

import 'core/app_state.dart';
import 'core/i18n.dart';
import 'core/monitor.dart';
import 'core/push.dart';
import 'screens/home_shell.dart';
import 'screens/language_screen.dart';
import 'screens/permissions_screen.dart';
import 'ui/theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // The chosen language is ready before the first screen is drawn.
  await I18n.load().timeout(const Duration(seconds: 3), onTimeout: () {});
  unawaited(Monitor.init());
  final state = AppState();
  runApp(ChangeNotifierProvider<AppState>.value(value: state, child: ZaventraApp()));
  // One line in the phone's log: which certificate this copy is signed with (for Google sign-in setup).
  GoogleAuth.appInfo().then((m) => print('ZAVENTRA signing ${m.isEmpty ? 'unavailable: ${GoogleAuth.lastError}' : m}'));
  state.init();
  // Test builds only (--dart-define=SMOKE=true): a heartbeat proves the app is still responsive.
  if (const bool.fromEnvironment('SMOKE')) {
    Timer.periodic(const Duration(seconds: 5), (t) => debugPrint('ZAVENTRA tick ${t.tick * 5}s'));
    GestureBinding.instance.pointerRouter.addGlobalRoute((e) {
      if (e is PointerDownEvent || e is PointerUpEvent) debugPrint('ZAVENTRA touch ${e.runtimeType} at ${e.position}');
    });
  }
}

class ZaventraApp extends StatefulWidget {
  const ZaventraApp({super.key});
  @override
  State<ZaventraApp> createState() => _ZaventraAppState();
}

class _ZaventraAppState extends State<ZaventraApp> with WidgetsBindingObserver {
  String? _wasLook;
  final _observer = ScreenObserver();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    rebuildAppHook = () {
      if (!mounted) return;
      setState(() {});
      WidgetsBinding.instance.addPostFrameCallback((_) => _rebuildAll());
    };
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  // The phone switched between light and dark (matters when the app follows the system).
  @override
  void didChangePlatformBrightness() => setState(() {});

  // Back on screen: re-read the server settings (Google sign-in, push, limits can change any time).
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      final s = context.read<AppState>();
      s.loadConfig().then((_) => Push.init(s));
      s.refreshCounts();
    } else if (state == AppLifecycleState.paused) {
      Monitor.flush();
    }
  }

  /// Colours are read when widgets build, so after switching appearance every
  /// screen is rebuilt once (keeping its state and scroll position).
  void _rebuildAll() {
    void visit(Element e) {
      e.markNeedsBuild();
      e.visitChildren(visit);
    }

    (context as Element).visitChildren(visit);
  }

  @override
  Widget build(BuildContext context) {
    final mode = context.select<AppState, String>((s) => s.themeMode);
    final platformDark = WidgetsBinding.instance.platformDispatcher.platformBrightness == Brightness.dark;
    final glow = mode == 'glow';
    final dark = glow || mode == 'dark' || (mode == 'system' && platformDark);
    final theme = buildTheme(dark: dark, glow: glow);
    final look = '$dark|$glow';
    if (_wasLook != null && _wasLook != look) WidgetsBinding.instance.addPostFrameCallback((_) => _rebuildAll());
    _wasLook = look;
    SystemChrome.setSystemUIOverlayStyle(zOverlay(dark));
    // Material's own texts (date pickers, copy/paste menu) follow the language when Flutter has it.
    final locale = Locale(I18n.lang.split('-').first);
    final materialHasIt = GlobalMaterialLocalizations.delegate.isSupported(locale);
    return MaterialApp(
      title: tr('ZAVENTRA'),
      debugShowCheckedModeBanner: false,
      navigatorKey: navigatorKey,
      scaffoldMessengerKey: messengerKey,
      navigatorObservers: [_observer],
      theme: theme,
      locale: materialHasIt ? locale : const Locale('en'),
      supportedLocales: [if (materialHasIt) locale, const Locale('en')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      // Right-to-left layout for Arabic, Hebrew, Persian, Urdu…
      builder: (context, child) => Directionality(textDirection: I18n.rtl ? TextDirection.rtl : TextDirection.ltr, child: child ?? const SizedBox()),
      home: AuthGate(),
    );
  }
}

class AuthGate extends StatelessWidget {
  const AuthGate({super.key});

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    if (!s.ready) return SplashScreen();
    // First launch: choose the app language (English unless another is picked)…
    if (!I18n.chosen) return LanguageScreen(onDone: s.refresh);
    // …then location and notifications (each can be skipped).
    if (!s.permOnboarded || s.permsNeeded) return PermissionsScreen();
    // The app opens straight into the main interface; signing up is only asked for
    // when a member action needs an account.
    return HomeShell();
  }
}

class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Container(
        decoration: BoxDecoration(gradient: zGradient),
        child: Center(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            ClipRRect(borderRadius: BorderRadius.circular(26), child: Image.asset('assets/images/logo.png', width: 96, height: 96)),
            SizedBox(height: 18),
            Text(tr('ZAVENTRA'), style: TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w900, letterSpacing: 4)),
            SizedBox(height: 28),
            SizedBox(width: 26, height: 26, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2.5)),
          ]),
        ),
      ),
    );
  }
}
