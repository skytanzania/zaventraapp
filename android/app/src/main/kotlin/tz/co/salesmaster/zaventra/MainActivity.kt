package tz.co.salesmaster.zaventra

import android.app.NotificationChannel
import android.app.NotificationManager
import android.content.pm.PackageManager
import android.media.AudioAttributes
import android.media.RingtoneManager
import android.os.Build
import android.os.Bundle
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.security.MessageDigest

class MainActivity : FlutterActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        createNotificationChannels()
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "zaventra/app").setMethodCallHandler { call, result ->
            when (call.method) {
                "signingInfo" -> result.success(signingInfo())
                else -> result.notImplemented()
            }
        }
    }

    /**
     * The certificate this installed copy is signed with. Google sign-in only works when its SHA-1 is in an
     * Android OAuth client (package + SHA-1) in Google Cloud. Google Play re-signs apps with its own key,
     * so the Play version has a different SHA-1 than an APK signed with the upload key.
     */
    private fun signingInfo(): Map<String, Any?> {
        val out = HashMap<String, Any?>()
        out["package"] = packageName
        try {
            val sigs = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                val info = packageManager.getPackageInfo(packageName, PackageManager.GET_SIGNING_CERTIFICATES)
                val si = info.signingInfo
                if (si == null) emptyArray() else if (si.hasMultipleSigners()) si.apkContentsSigners else si.signingCertificateHistory
            } else {
                @Suppress("DEPRECATION")
                packageManager.getPackageInfo(packageName, PackageManager.GET_SIGNATURES).signatures
            }
            val cert = sigs?.lastOrNull()?.toByteArray()
            if (cert != null) {
                out["sha1"] = fingerprint("SHA-1", cert)
                out["sha256"] = fingerprint("SHA-256", cert)
            }
            out["installer"] = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                packageManager.getInstallSourceInfo(packageName).installingPackageName
            } else {
                @Suppress("DEPRECATION")
                packageManager.getInstallerPackageName(packageName)
            }
        } catch (_: Throwable) {
        }
        return out
    }

    private fun fingerprint(alg: String, data: ByteArray): String =
        MessageDigest.getInstance(alg).digest(data).joinToString(":") { "%02X".format(it) }

    /**
     * The server sends messages, matches and likes on "zaventra_main" and calls on "zaventra_calls".
     * Without these channels Android files them under "Miscellaneous" at normal importance:
     * no pop-up banner, and some phones stay silent. High importance makes them pop up with sound.
     */
    private fun createNotificationChannels() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        try {
            val nm = getSystemService(NotificationManager::class.java) ?: return
            val main = NotificationChannel("zaventra_main", "Messages & matches", NotificationManager.IMPORTANCE_HIGH).apply {
                description = "New messages, matches, likes and followers"
                enableVibration(true)
                enableLights(true)
                lightColor = 0xFFE11D74.toInt()
                setShowBadge(true)
            }
            val calls = NotificationChannel("zaventra_calls", "Calls", NotificationManager.IMPORTANCE_HIGH).apply {
                description = "Incoming voice and video calls"
                enableVibration(true)
                vibrationPattern = longArrayOf(0, 600, 400, 600, 400, 600)
                setSound(
                    RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE),
                    AudioAttributes.Builder()
                        .setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
                        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                        .build()
                )
                setShowBadge(true)
            }
            nm.createNotificationChannels(listOf(main, calls))
        } catch (_: Throwable) {
            // never stop the app from opening because of notification settings
        }
    }
}
