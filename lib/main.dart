import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import 'core/app_state.dart';
import 'core/push.dart';
import 'screens/home_shell.dart';
import 'screens/permissions_screen.dart';
import 'ui/theme.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  final state = AppState();
  runApp(ChangeNotifierProvider<AppState>.value(value: state, child: ZaventraApp()));
  state.init();
}

class ZaventraApp extends StatefulWidget {
  const ZaventraApp({super.key});
  @override
  State<ZaventraApp> createState() => _ZaventraAppState();
}

class _ZaventraAppState extends State<ZaventraApp> with WidgetsBindingObserver {
  bool? _wasDark;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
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
    final dark = mode == 'dark' || (mode == 'system' && platformDark);
    final theme = buildTheme(dark: dark);
    if (_wasDark != null && _wasDark != dark) WidgetsBinding.instance.addPostFrameCallback((_) => _rebuildAll());
    _wasDark = dark;
    SystemChrome.setSystemUIOverlayStyle(zOverlay(dark));
    return MaterialApp(
      title: 'ZAVENTRA',
      debugShowCheckedModeBanner: false,
      navigatorKey: navigatorKey,
      scaffoldMessengerKey: messengerKey,
      theme: theme,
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
    // First launch: ask for location and notifications (each can be skipped).
    if (!s.permOnboarded) return PermissionsScreen();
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
            Text('ZAVENTRA', style: TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w900, letterSpacing: 4)),
            SizedBox(height: 28),
            SizedBox(width: 26, height: 26, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2.5)),
          ]),
        ),
      ),
    );
  }
}
