package ir.studiojaviiid.seriallite;

import android.content.Context;
import android.content.res.ColorStateList;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.RippleDrawable;
import android.net.ConnectivityManager;
import android.net.Network;
import android.net.NetworkCapabilities;

final class SerialUi {
 static final int BACKGROUND = 0xff0d0b16;
 static final int PANEL = 0xff211c33;
 static final int MUTED = 0xffc8bfd7;
 static final int LAVENDER = 0xffd6c3ff;

 private SerialUi() {}

 static int dp(Context context, float value) {
  return Math.round(value * context.getResources().getDisplayMetrics().density);
 }

 static GradientDrawable panel(Context context, int color, int radius) {
  GradientDrawable background = new GradientDrawable();
  background.setColor(color);
  background.setCornerRadius(dp(context, radius));
  return background;
 }

 static RippleDrawable control(Context context, int color, int radius) {
  return new RippleDrawable(ColorStateList.valueOf(0x44ffffff),
    panel(context, color, radius), panel(context, 0xffffffff, radius));
 }

 static boolean vpnActive(Context context) {
  ConnectivityManager manager = context.getSystemService(ConnectivityManager.class);
  if (manager == null) return false;
  Network active = manager.getActiveNetwork();
  NetworkCapabilities capabilities = active == null ? null : manager.getNetworkCapabilities(active);
  return capabilities != null && capabilities.hasTransport(NetworkCapabilities.TRANSPORT_VPN);
 }
}
