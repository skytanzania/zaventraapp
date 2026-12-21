import 'package:geolocator/geolocator.dart';
import 'package:permission_handler/permission_handler.dart';

/// Every permission ZAVENTRA needs to work fully.
enum AppPerm { notifications, location, camera, microphone, nearby }

class Perms {
  static Permission? _handler(AppPerm p) => switch (p) {
        AppPerm.notifications => Permission.notification,
        AppPerm.camera => Permission.camera,
        AppPerm.microphone => Permission.microphone,
        AppPerm.nearby => Permission.bluetoothConnect, // headsets during calls (Android 12+; granted on older phones)
        AppPerm.location => null, // handled by geolocator, like the rest of the app
      };

  static Future<bool> granted(AppPerm p) async {
    try {
      if (p == AppPerm.location) {
        final l = await Geolocator.checkPermission();
        return l == LocationPermission.always || l == LocationPermission.whileInUse;
      }
      final st = await _handler(p)!.status;
      return st.isGranted || st.isLimited;
    } catch (_) {
      return true; // not available on this phone: nothing to ask for
    }
  }

  /// True when Android will no longer show the prompt (the member chose "Don't allow" twice).
  static Future<bool> blocked(AppPerm p) async {
    try {
      if (p == AppPerm.location) return await Geolocator.checkPermission() == LocationPermission.deniedForever;
      return (await _handler(p)!.status).isPermanentlyDenied;
    } catch (_) {
      return false;
    }
  }

  static Future<Map<AppPerm, bool>> all() async {
    final r = await Future.wait(AppPerm.values.map(granted)); // all at once, not one by one
    return {for (var i = 0; i < AppPerm.values.length; i++) AppPerm.values[i]: r[i]};
  }

  static Future<bool> allGranted() async => !(await all()).containsValue(false);

  /// Shows the system prompt (camera and microphone are asked together by Android only when needed).
  static Future<bool> request(AppPerm p) async {
    try {
      if (p == AppPerm.location) {
        final l = await Geolocator.requestPermission();
        return l == LocationPermission.always || l == LocationPermission.whileInUse;
      }
      final st = await _handler(p)!.request();
      return st.isGranted || st.isLimited;
    } catch (_) {
      return false;
    }
  }

  static Future<void> openSettings() => openAppSettings();
}
