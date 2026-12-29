package tz.co.salesmaster.zaventra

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
