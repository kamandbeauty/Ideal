package ir.studiojaviiid.seriallite;

import android.app.Activity;
import android.app.Dialog;
import android.content.res.ColorStateList;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.ColorDrawable;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.RippleDrawable;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.View;
import android.view.Window;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONObject;

import java.net.HttpURLConnection;
import java.net.URL;
import java.util.List;
import java.util.Locale;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

final class QualityDialog {
 private static final int ACCENT = 0xffffa43a;
 private static final int MUTED = 0xffc7bac7;

 private QualityDialog() {}

 static void show(Activity activity, JSONObject episode, List<String> keys, String selected,
                  PlayerActivity.QualitySelection selection) {
  Dialog dialog = new Dialog(activity);
  dialog.requestWindowFeature(Window.FEATURE_NO_TITLE);
  ExecutorService requests = Executors.newFixedThreadPool(Math.min(3, keys.size()));
  dialog.setOnDismissListener(ignored -> requests.shutdownNow());

  ScrollView scroll = new ScrollView(activity);
  scroll.setBackground(panel(activity, 0xff1a171f, 24));
  scroll.setClipToOutline(true);
  LinearLayout body = new LinearLayout(activity);
  body.setOrientation(LinearLayout.VERTICAL);
  body.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
  body.setPadding(dp(activity, 16), dp(activity, 16), dp(activity, 16), dp(activity, 8));
  scroll.addView(body);

  LinearLayout header = new LinearLayout(activity);
  header.setOrientation(LinearLayout.VERTICAL);
  header.setPadding(dp(activity, 16), dp(activity, 12), dp(activity, 16), dp(activity, 14));
  GradientDrawable gradient = new GradientDrawable(
      GradientDrawable.Orientation.RIGHT_LEFT, new int[]{0xff583425, 0xff302332});
  gradient.setCornerRadius(dp(activity, 16));
  header.setBackground(gradient);
  heading(activity, header, "انتخاب کیفیت پخش", 21, ACCENT, true);
  TextView subtitle = heading(activity, header, Catalog.label(episode), 14, Color.WHITE, false);
  subtitle.setMaxLines(2);
  subtitle.setEllipsize(TextUtils.TruncateAt.END);
  body.addView(header, new LinearLayout.LayoutParams(-1, -2));

  JSONObject qualities = episode.optJSONObject("qualities");
  for (String key : keys) {
   String label = "auto".equals(key) ? "خودکار / اصلی" : PlayerActivity.qualityLabel(key);
   Button quality = new Button(activity);
   quality.setAllCaps(false);
   quality.setText(label);
   quality.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG);
   quality.setTextColor(key.equals(selected) ? 0xff24170c : Color.WHITE);
   quality.setTypeface(Typeface.DEFAULT_BOLD);
   quality.setBackground(new RippleDrawable(ColorStateList.valueOf(0x33ffffff),
       panel(activity, key.equals(selected) ? ACCENT : 0xff342939, 14), null));
   quality.setOnClickListener(ignored -> {
    dialog.dismiss();
    selection.select(key);
   });

   LinearLayout row = new LinearLayout(activity);
   row.setGravity(Gravity.CENTER_VERTICAL);
   LinearLayout.LayoutParams rowParams = new LinearLayout.LayoutParams(-1, -2);
   rowParams.topMargin = dp(activity, 8);
   body.addView(row, rowParams);
   row.addView(quality, new LinearLayout.LayoutParams(0, dp(activity, 52), 1));

   TextView size = new TextView(activity);
   size.setTextColor(MUTED);
   size.setTextSize(13);
   size.setGravity(Gravity.CENTER);
   size.setText("در حال بررسی…");
   row.addView(size, new LinearLayout.LayoutParams(dp(activity, 112), -2));
   String url = "auto".equals(key) ? episode.optString("url")
       : qualities == null ? "" : qualities.optString(key);
   requests.execute(() -> {
    long bytes = mediaSize(url);
    activity.runOnUiThread(() -> {
     if (!dialog.isShowing() || activity.isDestroyed()) return;
     size.setText(bytes > 0 ? displaySize(bytes) : "حجم نامشخص");
    });
   });
  }

  Button cancel = new Button(activity);
  cancel.setText("انصراف");
  cancel.setTextColor(MUTED);
  cancel.setBackgroundColor(Color.TRANSPARENT);
  cancel.setOnClickListener(ignored -> dialog.dismiss());
  LinearLayout.LayoutParams cancelParams = new LinearLayout.LayoutParams(dp(activity, 100), dp(activity, 48));
  cancelParams.gravity = Gravity.END;
  body.addView(cancel, cancelParams);
  dialog.setContentView(scroll);
  Window window = dialog.getWindow();
  if (window != null) {
   window.setBackgroundDrawable(new ColorDrawable(Color.TRANSPARENT));
   window.addFlags(android.view.WindowManager.LayoutParams.FLAG_DIM_BEHIND);
   window.setDimAmount(.65f);
  }
  dialog.show();
  if (window != null) {
   int available = activity.getResources().getDisplayMetrics().widthPixels - dp(activity, 32);
   window.setLayout(Math.min(available, dp(activity, 440)), -2);
  }
 }

 private static TextView heading(Activity activity, LinearLayout header, String label,
                                 int size, int color, boolean bold) {
  TextView text = new TextView(activity);
  text.setText(label);
  text.setTextSize(size);
  text.setTextColor(color);
  if (bold) text.setTypeface(Typeface.DEFAULT_BOLD);
  header.addView(text, new LinearLayout.LayoutParams(-1, -2));
  return text;
 }

 private static GradientDrawable panel(Activity activity, int color, int radius) {
  GradientDrawable drawable = new GradientDrawable();
  drawable.setColor(color);
  drawable.setCornerRadius(dp(activity, radius));
  return drawable;
 }

 private static int dp(Activity activity, float value) {
  return Math.round(value * activity.getResources().getDisplayMetrics().density);
 }

 private static String displaySize(long bytes) {
  double megabytes = bytes / 1_000_000.0;
  if (megabytes < 1) return String.format(Locale.US, "%.0f کیلوبایت", bytes / 1_000.0);
  if (megabytes < 1000) return String.format(Locale.US, "%.0f مگابایت", megabytes);
  return String.format(Locale.US, "%.1f گیگابایت", megabytes / 1000);
 }

 private static long mediaSize(String url) {
  long length = responseSize(url, false);
  return length > 0 || Thread.currentThread().isInterrupted() ? length : responseSize(url, true);
 }

 private static long responseSize(String url, boolean range) {
  for (int redirects = 0; redirects < 4 && Catalog.https(url) && !Thread.currentThread().isInterrupted(); redirects++) {
   HttpURLConnection connection = null;
   try {
    URL source = new URL(url);
    if (source.getPath().toLowerCase(Locale.ROOT).endsWith(".m3u8")) return -1;
    connection = (HttpURLConnection) source.openConnection();
    connection.setInstanceFollowRedirects(false);
    connection.setConnectTimeout(3500);
    connection.setReadTimeout(3500);
    connection.setRequestProperty("Accept-Encoding", "identity");
    connection.setRequestMethod(range ? "GET" : "HEAD");
    if (range) connection.setRequestProperty("Range", "bytes=0-0");
    int status = connection.getResponseCode();
    if (status == 301 || status == 302 || status == 303 || status == 307 || status == 308) {
     String location = connection.getHeaderField("Location");
     if (location == null) return -1;
     url = new URL(source, location).toExternalForm();
     continue;
    }
    String type = connection.getContentType();
    if (type != null) {
     String normalizedType = type.toLowerCase(Locale.ROOT);
     if (normalizedType.contains("mpegurl") || normalizedType.startsWith("text/")) return -1;
    }
    if (status == 200) return Long.parseLong(connection.getHeaderField("Content-Length"));
    if (status == 206 && range) {
     String contentRange = connection.getHeaderField("Content-Range");
     if (contentRange != null && contentRange.startsWith("bytes 0-0/")) {
      return Long.parseLong(contentRange.substring("bytes 0-0/".length()));
     }
    }
    return -1;
   } catch (java.io.IOException | IllegalArgumentException ignored) {
    return -1;
   } finally {
    if (connection != null) connection.disconnect();
   }
  }
  return -1;
 }
}
