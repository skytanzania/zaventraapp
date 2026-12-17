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
             'android.permission.ACCESS_FINE_LOCATION', 'android.permission.POST_NOTIFICATIONS']
    add = ''.join('    <uses-permission android:name="%s"/>\n' % x for x in perms if x not in s)
    if add:
        s = re.sub(r'(<manifest[^>]*>\s*\n)', lambda m: m.group(1) + add, s, count=1)
    s = re.sub(r'android:label="[^"]*"', 'android:label="ZAVENTRA"', s, count=1)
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
import android.os.Build
import android.os.Bundle
import io.flutter.embedding.android.FlutterActivity

class MainActivity : FlutterActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val nm = getSystemService(NotificationManager::class.java)
            if (nm != null && nm.getNotificationChannel("zaventra_main") == null) {
                val ch = NotificationChannel("zaventra_main", "Messages & matches", NotificationManager.IMPORTANCE_HIGH)
                ch.description = "New messages, likes, matches, duels and time capsules"
                nm.createNotificationChannel(ch)
            }
        }
    }
}
''')
    print('MainActivity patched')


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
    patch_gradle()
    verify()
