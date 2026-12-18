import 'package:google_sign_in/google_sign_in.dart';

import 'api.dart';
import 'i18n.dart';

/// "Continue with Google" — gets a Google ID token that the server verifies.
/// The server's web client ID comes from api.php → config (GOOGLE_WEB_CLIENT_ID).
class GoogleAuth {
  static bool _initialized = false;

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
      if (t == null || t.isEmpty) throw ApiException(tr('Google did not return a sign-in token. Please try again.'));
      return t;
    } on GoogleSignInException catch (e) {
      if (e.code == GoogleSignInExceptionCode.canceled || e.code == GoogleSignInExceptionCode.interrupted) return null;
      throw ApiException(e.code == GoogleSignInExceptionCode.clientConfigurationError || e.code == GoogleSignInExceptionCode.providerConfigurationError
          ? tr('Google sign-in is not fully set up for this app yet. Please use email for now.')
          : tr('Google sign-in failed. Please try again.'));
    }
  }
}
