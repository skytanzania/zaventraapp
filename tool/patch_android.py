#!/usr/bin/env python3
"""Idempotently configure the generated Android project for ZAVENTRA:
permissions, app name, release signing from android/key.properties.
Works with both Groovy (build.gradle) and Kotlin DSL (build.gradle.kts)."""
import os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
A = os.path.join(ROOT, 'android')
MARK = 'ZAVENTRA_SIGNING'


def read(p):
    with open(p, encoding='utf-8') as f:
        return f.read()


def write(p, s):
    with open(p, 'w', encoding='utf-8') as f:
        f.write(s)


def patch_manifest():
    p = os.path.join(A, 'app/src/main/AndroidManifest.xml')
    s = read(p)
    perms = ['android.permission.INTERNET', 'android.permission.ACCESS_COARSE_LOCATION',
             'android.permission.ACCESS_FINE_LOCATION', 'android.permission.POST_NOTIFICATIONS',
             # voice & video calls (WebRTC)
             'android.permission.CAMERA', 'android.permission.RECORD_AUDIO', 'android.permission.MODIFY_AUDIO_SETTINGS',
             'android.permission.ACCESS_NETWORK_STATE', 'android.permission.CHANGE_NETWORK_STATE',
             'android.permission.BLUETOOTH_CONNECT', 'android.permission.WAKE_LOCK', 'android.permission.VIBRATE']
    add = ''.join('    <uses-permission android:name="%s"/>\n' % x for x in perms if ('"%s"' % x) not in s)
    # Old Bluetooth permission for headsets on Android 11 and below
    if 'android.permission.BLUETOOTH"' not in s:
        add += '    <uses-permission android:name="android.permission.BLUETOOTH" android:maxSdkVersion="30"/>\n'
    for feat in ('android.hardware.camera', 'android.hardware.camera.autofocus', 'android.hardware.microphone'):
        if feat + '"' not in s:
            add += '    <uses-feature android:name="%s" android:required="false"/>\n' % feat
    if add:
        s = re.sub(r'(<manifest[^>]*>\s*\n)', lambda m: m.group(1) + add, s, count=1)
    s = re.sub(r'android:label="[^"]*"', 'android:label="ZAVENTRA"', s, count=1)
    # Keep the app running through every settings change (keyboard or touch devices, SIM/network,
    # dark mode, language, font size…). Without this Android restarts the screen right after
    # launch on some phones, and the app has to start all over again.
    cc = ('mcc|mnc|locale|touchscreen|keyboard|keyboardHidden|navigation|screenLayout|fontScale|uiMode|'
          'orientation|density|screenSize|smallestScreenSize|layoutDirection|colorMode|fontWeightAdjustment')
    if 'android:configChanges=' in s:
        s = re.sub(r'android:configChanges="[^"]*"', 'android:configChanges="%s"' % cc, s, count=1)
    else:
        s = re.sub(r'(<activity\b)', r'\1 android:configChanges="%s"' % cc, s, count=1)
    # Push notifications: default channel, small white icon and brand colour
    meta = [('com.google.firebase.messaging.default_notification_channel_id', 'android:value="zaventra_main"'),
            ('com.google.firebase.messaging.default_notification_icon', 'android:resource="@drawable/ic_stat_zaventra"'),
            ('com.google.firebase.messaging.default_notification_color', 'android:resource="@color/zaventra_brand"')]
    add = ''.join('        <meta-data android:name="%s" %s/>\n' % (n, v) for n, v in meta if n not in s)
    if add:
        s = re.sub(r'(<application[^>]*>\s*\n)', lambda m: m.group(1) + add, s, count=1)
    write(p, s)
    res = os.path.join(A, 'app/src/main/res')
    os.makedirs(os.path.join(res, 'drawable'), exist_ok=True)
    os.makedirs(os.path.join(res, 'values'), exist_ok=True)
    write(os.path.join(res, 'drawable/ic_stat_zaventra.xml'), '''<vector xmlns:android="http://schemas.android.com/apk/res/android"
    android:width="24dp" android:height="24dp" android:viewportWidth="24" android:viewportHeight="24">
    <path android:fillColor="#FFFFFFFF"
        android:pathData="M12,21.35l-1.45,-1.32C5.4,15.36 2,12.28 2,8.5 2,5.42 4.42,3 7.5,3c1.74,0 3.41,0.81 4.5,2.09C13.09,3.81 14.76,3 16.5,3 19.58,3 22,5.42 22,8.5c0,3.78 -3.4,6.86 -8.55,11.54L12,21.35z"/>
</vector>
''')
    write(os.path.join(res, 'values/zaventra_colors.xml'), '''<?xml version="1.0" encoding="utf-8"?>
<resources>
    <color name="zaventra_brand">#E11D74</color>
</resources>
''')
    print('manifest patched')


def patch_activity():
    # Creates the "Messages & matches" notification channel when the app starts.
    p = os.path.join(A, 'app/src/main/kotlin/tz/co/salesmaster/zaventra/MainActivity.kt')
    os.makedirs(os.path.dirname(p), exist_ok=True)
    write(p, '''package tz.co.salesmaster.zaventra

import android.app.NotificationChannel
import android.app.NotificationManager
import android.content.Context
import android.content.pm.PackageManager
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.Ringtone
import android.media.RingtoneManager
import android.media.ToneGenerator
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.VibrationEffect
import android.os.Vibrator
import android.os.VibratorManager
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.security.MessageDigest

class MainActivity : FlutterActivity() {
    private var ringtone: Ringtone? = null
    private var tone: ToneGenerator? = null
    private var vibrating = false
    private val handler = Handler(Looper.getMainLooper())
    private val ringLoop = object : Runnable {
        // Android 8 and older cannot loop a Ringtone, so restart it while the call rings.
        override fun run() {
            try {
                if (ringtone != null && ringtone?.isPlaying != true) ringtone?.play()
            } catch (e: Exception) {
            }
            handler.postDelayed(this, 1500)
        }
    }

    private fun vibrator(): Vibrator? = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S)
        (getSystemService(Context.VIBRATOR_MANAGER_SERVICE) as? VibratorManager)?.defaultVibrator
    else
        @Suppress("DEPRECATION") (getSystemService(Context.VIBRATOR_SERVICE) as? Vibrator)

    private fun startRinging() {
        val am = getSystemService(Context.AUDIO_SERVICE) as? AudioManager
        val mode = am?.ringerMode ?: AudioManager.RINGER_MODE_NORMAL
        if (mode == AudioManager.RINGER_MODE_SILENT) return // silent mode: the screen shows the call, no sound
        if (!vibrating) {
            try {
                val pattern = longArrayOf(0, 900, 700)
                val v = vibrator()
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) v?.vibrate(VibrationEffect.createWaveform(pattern, 0))
                else @Suppress("DEPRECATION") v?.vibrate(pattern, 0)
                vibrating = true
            } catch (e: Exception) {
            }
        }
        if (mode == AudioManager.RINGER_MODE_VIBRATE) return
        try {
            if (ringtone == null) {
                ringtone = RingtoneManager.getRingtone(applicationContext, RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE))
                    ?: RingtoneManager.getRingtone(applicationContext, RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION))
                ringtone?.audioAttributes = AudioAttributes.Builder()
                    .setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
                    .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                    .build()
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) ringtone?.isLooping = true
            }
            if (ringtone?.isPlaying != true) ringtone?.play()
            if (Build.VERSION.SDK_INT < Build.VERSION_CODES.P) {
                handler.removeCallbacks(ringLoop)
                handler.postDelayed(ringLoop, 1500)
            }
        } catch (e: Exception) {
        }
    }

    private fun stopRinging() {
        handler.removeCallbacks(ringLoop)
        try {
            ringtone?.stop()
        } catch (e: Exception) {
        }
        ringtone = null
        if (vibrating) {
            try {
                vibrator()?.cancel()
            } catch (e: Exception) {
            }
            vibrating = false
        }
    }

    // What the caller hears while the other phone is ringing.
    private fun startRingback() {
        try {
            if (tone == null) tone = ToneGenerator(AudioManager.STREAM_VOICE_CALL, 85)
            tone?.startTone(ToneGenerator.TONE_SUP_RINGTONE)
        } catch (e: Exception) {
        }
    }

    private fun stopRingback() {
        try {
            tone?.stopTone()
            tone?.release()
        } catch (e: Exception) {
        }
        tone = null
    }

    // zaventra/ringtone: play/stop = incoming ring + vibration, ringback_start/ringback_stop = outgoing tone.
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "zaventra/ringtone").setMethodCallHandler { call, result ->
            when (call.method) {
                "play" -> { startRinging(); result.success(null) }
                "stop" -> { stopRinging(); result.success(null) }
                "ringback_start" -> { startRingback(); result.success(null) }
                "ringback_stop" -> { stopRingback(); result.success(null) }
                else -> result.notImplemented()
            }
        }
        // zaventra/app: signingInfo = package + the certificate this copy is signed with (Google sign-in setup help).
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "zaventra/app").setMethodCallHandler { call, result ->
            when (call.method) {
                "signingInfo" -> result.success(signingInfo())
                else -> result.notImplemented()
            }
        }
    }

    // Google sign-in only works when this SHA-1 is in an Android OAuth client (package + SHA-1) in Google Cloud.
    // Google Play re-signs apps with its own key, so the Play copy has a different SHA-1 than an APK.
    private fun signingInfo(): Map<String, Any?> {
        val out = HashMap<String, Any?>()
        out["package"] = packageName
        try {
            val sigs = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                val si = packageManager.getPackageInfo(packageName, PackageManager.GET_SIGNING_CERTIFICATES).signingInfo
                if (si == null) null else if (si.hasMultipleSigners()) si.apkContentsSigners else si.signingCertificateHistory
            } else {
                @Suppress("DEPRECATION")
                packageManager.getPackageInfo(packageName, PackageManager.GET_SIGNATURES).signatures
            }
            val cert = sigs?.lastOrNull()?.toByteArray()
            if (cert != null) {
                out["sha1"] = fingerprint("SHA-1", cert)
                out["sha256"] = fingerprint("SHA-256", cert)
            }
        } catch (e: Exception) {
            out["error"] = e.toString()
        }
        try {
            out["installer"] = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) packageManager.getInstallSourceInfo(packageName).installingPackageName
            else @Suppress("DEPRECATION") packageManager.getInstallerPackageName(packageName)
        } catch (e: Exception) {
        }
        return out
    }

    private fun fingerprint(alg: String, data: ByteArray): String =
        MessageDigest.getInstance(alg).digest(data).joinToString(":") { "%02X".format(it) }

    override fun onDestroy() {
        stopRinging()
        stopRingback()
        super.onDestroy()
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val nm = getSystemService(NotificationManager::class.java)
            if (nm != null && nm.getNotificationChannel("zaventra_main") == null) {
                val ch = NotificationChannel("zaventra_main", "Messages & matches", NotificationManager.IMPORTANCE_HIGH)
                ch.description = "New messages, likes, matches, duels and time capsules"
                nm.createNotificationChannel(ch)
            }
            // Incoming calls ring with the phone's ringtone and vibrate.
            if (nm != null && nm.getNotificationChannel("zaventra_calls") == null) {
                val calls = NotificationChannel("zaventra_calls", "Incoming calls", NotificationManager.IMPORTANCE_HIGH)
                calls.description = "Voice and video calls from your matches"
                calls.enableVibration(true)
                calls.vibrationPattern = longArrayOf(0, 800, 600, 800, 600, 800)
                calls.setSound(
                    RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE),
                    AudioAttributes.Builder()
                        .setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
                        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                        .build()
                )
                calls.lockscreenVisibility = android.app.Notification.VISIBILITY_PUBLIC
                nm.createNotificationChannel(calls)
            }
        }
    }
}
''')
    print('MainActivity patched')


def patch_proguard():
    # Keep WebRTC's Java classes when the release build is shrunk (Flutter adds proguard-rules.pro automatically).
    p = os.path.join(A, 'app/proguard-rules.pro')
    s = read(p) if os.path.exists(p) else ''
    if 'org.webrtc' not in s:
        s += '\n# ZAVENTRA: voice & video calls\n-keep class org.webrtc.** { *; }\n-keep class com.cloudwebrtc.webrtc.** { *; }\n-dontwarn org.webrtc.**\n'
        write(p, s)
    if 'org.tensorflow' not in s:
        s += ('\n# ZAVENTRA: on-device safety checks (nudity model + face detector)\n'
              '-keep class org.tensorflow.** { *; }\n-dontwarn org.tensorflow.**\n'
              '-keep class com.google.mlkit.** { *; }\n-dontwarn com.google.mlkit.**\n')
        write(p, s)
    print('proguard rules written')


def patch_gradle_properties():
    # Some plugins (tflite_flutter) compile Java for 11 and Kotlin for the JDK's version; Android's
    # D8 handles both, so report the mismatch as a warning instead of failing the build.
    p = os.path.join(A, 'gradle.properties')
    s = read(p) if os.path.exists(p) else ''
    if 'kotlin.jvm.target.validation.mode' not in s:
        s = s.rstrip('\n') + '\nkotlin.jvm.target.validation.mode=warning\n'
        write(p, s)
    print('gradle.properties patched')


def patch_gradle():
    g = os.path.join(A, 'app/build.gradle')
    k = os.path.join(A, 'app/build.gradle.kts')
    if os.path.exists(k):
        s = read(k)
        if MARK not in s:
            head = ('// %s\nimport java.util.Properties\nimport java.io.FileInputStream\n' % MARK)
            s = head + s
            s = re.sub(r'(\n\s*android\s*\{\s*\n)', r'''\1    signingConfigs {
        create("release") {
            val kp = Properties()
            val kf = rootProject.file("key.properties")
            if (kf.exists()) {
                kp.load(FileInputStream(kf))
                keyAlias = kp["keyAlias"] as String
                keyPassword = kp["keyPassword"] as String
                storeFile = file(kp["storeFile"] as String)
                storePassword = kp["storePassword"] as String
            }
        }
    }
''', s, count=1)
            s = s.replace('signingConfig = signingConfigs.getByName("debug")',
                          'signingConfig = if (rootProject.file("key.properties").exists()) signingConfigs.getByName("release") else signingConfigs.getByName("debug")')
            write(k, s)
        s = read(k)
        if 'minSdk = flutter.minSdkVersion' in s:
            s = s.replace('minSdk = flutter.minSdkVersion', 'minSdk = maxOf(flutter.minSdkVersion, 23)')
        # permission_handler needs compileSdk 37+ (compile-time only; phones supported are set by minSdk)
        if 'compileSdk = flutter.compileSdkVersion' in s:
            s = s.replace('compileSdk = flutter.compileSdkVersion', 'compileSdk = maxOf(flutter.compileSdkVersion, 37)')
        write(k, s)
        print('build.gradle.kts patched')
    elif os.path.exists(g):
        s = read(g)
        if MARK not in s:
            props = ('// %s\ndef keystoreProperties = new Properties()\n'
                     'def keystorePropertiesFile = rootProject.file("key.properties")\n'
                     'if (keystorePropertiesFile.exists()) {\n'
                     '    keystoreProperties.load(new FileInputStream(keystorePropertiesFile))\n}\n\n' % MARK)
            m = re.search(r'\nandroid\s*\{', s)
            s = s[:m.start()] + '\n' + props + s[m.start() + 1:]
            s = re.sub(r'(\nandroid\s*\{\s*\n)', r'''\1    signingConfigs {
        release {
            if (keystorePropertiesFile.exists()) {
                keyAlias keystoreProperties['keyAlias']
                keyPassword keystoreProperties['keyPassword']
                storeFile file(keystoreProperties['storeFile'])
                storePassword keystoreProperties['storePassword']
            }
        }
    }
''', s, count=1)
            s = re.sub(r'signingConfig\s*=?\s*signingConfigs\.debug',
                       'signingConfig = keystorePropertiesFile.exists() ? signingConfigs.release : signingConfigs.debug', s)
            write(g, s)
        print('build.gradle patched')
    else:
        sys.exit('No app/build.gradle(.kts) found')


def verify():
    for f in ('app/build.gradle', 'app/build.gradle.kts'):
        p = os.path.join(A, f)
        if os.path.exists(p):
            s = read(p)
            if 'signingConfigs.getByName("release")' not in s and 'signingConfigs.release' not in s:
                sys.exit('Release signing was not wired into ' + f)
            print('release signing verified in', f)


if __name__ == '__main__':
    patch_manifest()
    patch_activity()
    patch_proguard()
    patch_gradle_properties()
    patch_gradle()
    verify()
