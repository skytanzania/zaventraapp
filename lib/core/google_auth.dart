import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:google_sign_in/google_sign_in.dart';

import 'api.dart';
import 'i18n.dart';
import 'monitor.dart';

/// Google sign-in is not set up for this copy of the app (usually: its signing SHA-1 is missing
/// from the Android OAuth client in Google Cloud). Carries what the owner needs to fix it.
class GoogleSetupException implements Exception {
  final String code;
  final String details;
  final Map<String, String> app;
  GoogleSetupException(this.code, this.details, this.app);
  String get message => tr('Google sign-in is not ready on this version of the app yet. Please sign in with email for now.');
  @override
  String toString() => message;
}

/// "Continue with Google" — gets a Google ID token that the server verifies.
/// The server's web client ID comes from api.php → config (GOOGLE_WEB_CLIENT_ID).
class GoogleAuth {
  static bool _initialized = false;
  static const _ch = MethodChannel('zaventra/app');

  /// Package name, signing SHA-1/SHA-256 and who installed this copy (Play Store or a file).
  static String lastError = '';
  static Future<Map<String, String>> appInfo() async {
    try {
      final m = await _ch.invokeMethod<Object?>('signingInfo');
      if (m is! Map) {
        lastError = 'signingInfo returned ${m.runtimeType}';
        return {};
      }
      return {for (final e in m.entries) if (e.key != null && e.value != null) '${e.key}': '${e.value}'};
    } catch (e) {
      lastError = e.toString();
      return {};
    }
  }

  static Future<GoogleSetupException> _setup(String code, String details) async {
    final app = await appInfo();
    final from = app['installer'] == 'com.android.vending' ? 'Google Play' : (app['installer'] ?? 'an APK file');
    // Shows up in admin.php → System (Google sign-in) and App insights → errors, with the SHA-1 to add.
    Monitor.report('google_setup',
        'Google sign-in setup: add SHA-1 ${app['sha1'] ?? '? ($lastError)'} for ${app['package'] ?? '?'} (installed from $from) to an Android OAuth client. Google said: $code ${details.trim()}',
        null);
    await Monitor.flush();
    return GoogleSetupException(code, details, app);
  }

  /// A "canceled" answer is only a real cancel when the person closed the account picker.
  /// When the app's SHA-1 is not registered, Android also answers "canceled" ("[16] Account reauth failed").
  @visibleForTesting
  static bool isUserClosed(String d) {
    final s = d.toLowerCase();
    if (s.contains('reauth') || s.contains('[16]') || s.contains('28444') || s.contains('developer console')) return false;
    return s.isEmpty || s.contains('cancel') || s.contains('closed') || s.contains('dismiss');
  }

  /// Returns the ID token, or null if the person closed the Google account picker.
  static Future<String?> idToken(String serverClientId) async {
    final g = GoogleSignIn.instance;
    if (!_initialized) {
      await g.initialize(serverClientId: serverClientId);
      _initialized = true;
    }
    if (!g.supportsAuthenticate()) throw ApiException(tr('Google sign-in is not available on this device.'));
    try {
      // Sign out first so the account chooser always appears.
      await g.signOut();
    } catch (_) {}
    try {
      final account = await g.authenticate();
      final t = account.authentication.idToken;
      if (t == null || t.isEmpty) throw await _setup('no_id_token', 'Google returned no ID token for the web client $serverClientId');
      return t;
    } on GoogleSignInException catch (e) {
      final d = e.description ?? '';
      switch (e.code) {
        case GoogleSignInExceptionCode.canceled:
          if (isUserClosed(d)) return null;
          throw await _setup('canceled', d);
        case GoogleSignInExceptionCode.interrupted:
          throw ApiException(tr('Google sign-in was interrupted. Please try again.'));
        case GoogleSignInExceptionCode.uiUnavailable:
          throw ApiException(tr('Google sign-in could not open. Please try again.'));
        case GoogleSignInExceptionCode.clientConfigurationError:
        case GoogleSignInExceptionCode.providerConfigurationError:
          throw await _setup(e.code.name, d);
        default:
          final s = d.toLowerCase();
          if (s.contains('28444') || s.contains('developer console') || s.contains('no credential')) throw await _setup(e.code.name, d);
          Monitor.report('google_signin', 'Google sign-in failed: ${e.code.name} $d', null);
          throw ApiException(tr('Google sign-in failed. Please try again.'));
      }
    }
  }
}
