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
             'android.permission.ACCESS_FINE_LOCATION']
    add = ''.join('    <uses-permission android:name="%s"/>\n' % x for x in perms if x not in s)
    if add:
        s = re.sub(r'(<manifest[^>]*>\s*\n)', lambda m: m.group(1) + add, s, count=1)
    s = re.sub(r'android:label="[^"]*"', 'android:label="ZAVENTRA"', s, count=1)
    write(p, s)
    print('manifest patched')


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
    patch_gradle()
    verify()
