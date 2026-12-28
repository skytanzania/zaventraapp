import 'package:flutter_test/flutter_test.dart';
import 'package:zaventra/core/google_auth.dart';

void main() {
  group('Google sign-in "canceled" answers', () {
    test('the person closing the account picker is a real cancel (stay quiet)', () {
      expect(GoogleAuth.isUserClosed(''), isTrue);
      expect(GoogleAuth.isUserClosed('activity is cancelled by the user.'), isTrue);
      expect(GoogleAuth.isUserClosed('User closed the dialog'), isTrue);
    });
    test('a missing SHA-1 is reported as canceled too — that must show a message', () {
      expect(GoogleAuth.isUserClosed('[16] Account reauth failed.'), isFalse);
      expect(GoogleAuth.isUserClosed('During begin sign in, failure response from one tap: 16: [16] Account reauth failed.'), isFalse);
      expect(GoogleAuth.isUserClosed('[28444] Developer console is not set up correctly.'), isFalse);
      expect(GoogleAuth.isUserClosed('Cannot find a matching credential.'), isFalse);
    });
  });
}
