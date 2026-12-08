package com.movieboxtv.app.security;

import android.app.Activity;
import android.content.Context;
import android.net.ConnectivityManager;
import android.net.Network;
import android.net.NetworkCapabilities;
import android.os.Build;
import androidx.appcompat.app.AlertDialog;
import com.movieboxtv.app.BuildConfig;
import okhttp3.*;
import org.json.JSONObject;
import java.io.IOException;
import java.util.concurrent.TimeUnit;

/** Region checks use our HTTPS endpoint; no third-party IP lookup. */
public final class PlaybackRegion {
    public static final String MESSAGE = "برای استفاده از امکانات برنامه لطفا vpn خود را خاموش کنید";
    private static final String UNAVAILABLE = "امکان بررسی موقعیت اینترنت وجود ندارد. اتصال اینترنت را بررسی کنید و دوباره تلاش کنید.";
    private static final OkHttpClient CLIENT = new OkHttpClient.Builder()
            .connectTimeout(6, TimeUnit.SECONDS).readTimeout(6, TimeUnit.SECONDS)
            .callTimeout(10, TimeUnit.SECONDS).followRedirects(false).followSslRedirects(false).build();
    private PlaybackRegion() {}

    public enum State { ALLOWED, BLOCKED, UNKNOWN }
    public interface Result { void accept(State state); }

    private static boolean vpnActive(Context context) {
        try {
            ConnectivityManager cm = (ConnectivityManager) context.getSystemService(Context.CONNECTIVITY_SERVICE);
            if (cm == null) return false;
            if (Build.VERSION.SDK_INT >= 23) {
                Network active = cm.getActiveNetwork();
                NetworkCapabilities caps = active == null ? null : cm.getNetworkCapabilities(active);
                return caps != null && caps.hasTransport(NetworkCapabilities.TRANSPORT_VPN);
            }
            for (Network network : cm.getAllNetworks()) {
                NetworkCapabilities caps = cm.getNetworkCapabilities(network);
                if (caps != null && caps.hasTransport(NetworkCapabilities.TRANSPORT_VPN)) return true;
            }
        } catch (RuntimeException ignored) {}
        return false;
    }

    public static void check(Activity activity, Result result) {
        Request request = new Request.Builder().url(BuildConfig.VOD_REGION_URL)
                .header("Cache-Control", "no-cache, no-store").get().build();
        CLIENT.newCall(request).enqueue(new Callback() {
            @Override public void onFailure(Call call, IOException exception) { deliver(State.UNKNOWN); }
            @Override public void onResponse(Call call, Response response) {
                State state = State.UNKNOWN;
                try (Response closeable = response) {
                    if (response.body() != null) {
                        String value = new JSONObject(response.body().string()).optString("state");
                        if (response.code() == 200 && "allowed".equals(value)) state = State.ALLOWED;
                        else if (response.code() == 403 && "blocked".equals(value)) state = State.BLOCKED;
                    }
                } catch (Exception ignored) {}
                deliver(state);
            }
            private void deliver(State state) {
                activity.runOnUiThread(() -> {
                    if (!activity.isFinishing() && !activity.isDestroyed())
                        result.accept(state);
                });
            }
        });
    }

    public static void requirePlayback(Activity activity, Runnable allowed) {
        check(activity, state -> {
            if (activity.isFinishing() || activity.isDestroyed()) return;
            if (state == State.ALLOWED) { allowed.run(); return; }
            new AlertDialog.Builder(activity).setTitle("محدودیت پخش")
                    .setMessage(state == State.BLOCKED ? MESSAGE : UNAVAILABLE)
                    .setPositiveButton("تلاش مجدد", (d,w) -> requirePlayback(activity, allowed))
                    .setNegativeButton("بستن", null).show();
        });
    }

    public static void atStartup(Activity activity, Runnable proceed) {
        if (vpnActive(activity)) {
            showStartupWarning(activity, State.BLOCKED, proceed);
            return;
        }
        check(activity, state -> {
            if (activity.isFinishing() || activity.isDestroyed()) return;
            if (state == State.ALLOWED) { proceed.run(); return; }
            showStartupWarning(activity, state, proceed);
        });
    }

    private static void showStartupWarning(Activity activity, State state, Runnable proceed) {
        if (activity.isFinishing() || activity.isDestroyed()) return;
        new AlertDialog.Builder(activity).setTitle("اتصال اینترنت")
                .setMessage(state == State.BLOCKED ? MESSAGE : UNAVAILABLE)
                .setCancelable(false)
                .setPositiveButton("بررسی مجدد", (d,w) -> atStartup(activity, proceed))
                .setNegativeButton("ادامه", (d,w) -> proceed.run()).show();
    }
}
