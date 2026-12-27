package tz.co.salesmaster.zaventra

import android.app.NotificationChannel
import android.app.NotificationManager
import android.media.AudioAttributes
import android.media.RingtoneManager
import android.os.Build
import android.os.Bundle
import io.flutter.embedding.android.FlutterActivity

class MainActivity : FlutterActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        createNotificationChannels()
    }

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
