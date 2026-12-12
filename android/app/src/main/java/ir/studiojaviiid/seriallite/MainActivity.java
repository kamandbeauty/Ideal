package ir.studiojaviiid.seriallite;
import android.app.*;import android.os.*;import android.content.*;import android.graphics.Color;import android.graphics.Bitmap;import android.graphics.BitmapFactory;import android.graphics.drawable.GradientDrawable;import android.net.Uri;import android.view.*;import android.widget.*;
import com.adivery.sdk.AdiveryAdListener;
import com.adivery.sdk.AdiveryBannerAdView;
import org.json.*;import java.util.*;import java.util.concurrent.*;import java.net.*;import java.io.*;

public final class MainActivity extends Activity {
 private final Set<FrameLayout> bannerSlots = new LinkedHashSet<>();
 private final Set<FrameLayout> pendingBanners = new LinkedHashSet<>();
 private final ExecutorService io=Executors.newSingleThreadExecutor();private final ExecutorService images=Executors.newFixedThreadPool(2);private JSONObject data;private LinearLayout root,rows;private TextView status;private Integer expandedSeason;
 private boolean seasonsInitialized, loading, freshCatalog;
 private static final int EPISODE_ACCENT = 0xfff18712;
 private final Map<ImageView, String> pendingPosters = new LinkedHashMap<>();
 private ScrollView catalogScroll;
 private Dialog splash;
 private boolean splashRequested;
 private long splashDeadline;
 int dp(float x){return (int)(x*getResources().getDisplayMetrics().density+.5f);}
 TextView text(String s,int size){TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(Color.WHITE);t.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);t.setGravity(Gravity.START|Gravity.CENTER_VERTICAL);return t;}
 GradientDrawable bg(int c){GradientDrawable d=new GradientDrawable();d.setColor(c);d.setCornerRadius(dp(14));return d;}
 Button button(String s,Runnable run){Button b=new Button(this);b.setText(s);b.setAllCaps(false);b.setOnClickListener(v->run.run());return b;}
 @Override public void onCreate(Bundle b){super.onCreate(b);splashDeadline=b==null?SystemClock.elapsedRealtime()+2500:0;try{data=Catalog.cached(this);Catalog.validate(data);}catch(Exception e){data=null;}render();maybeSplash();load();}
 @Override protected void onResume(){super.onResume();if(data!=null)renderRows();}
 @Override protected void onDestroy(){if(splash!=null)splash.dismiss();clearBanners();io.shutdownNow();images.shutdownNow();super.onDestroy();}
 void load(){if(loading)return;loading=true;status.setVisibility(View.VISIBLE);status.setText("در حال دریافت اطلاعات…");io.execute(()->{try{JSONObject result=Catalog.fetch(this);runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=true;data=result;render();maybeSplash();status.setVisibility(View.GONE);});}catch(Exception e){runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=false;clearBanners();status.setText(data==null?"اتصال برقرار نشد؛ دوباره تلاش کنید":"ارتباط برقرار نشد؛ اطلاعات ذخیره‌شده نمایش داده می‌شود");});}});}
 void render(){clearBanners();root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);root.setPadding(dp(16),dp(14),dp(16),dp(12));root.setBackgroundColor(0xff0c0c0e);root.setOnApplyWindowInsetsListener((v,i)->{v.setPadding(dp(16)+i.getSystemWindowInsetLeft(),dp(14)+i.getSystemWindowInsetTop(),dp(16)+i.getSystemWindowInsetRight(),dp(12)+i.getSystemWindowInsetBottom());return i;});setContentView(root);
  LinearLayout header = new LinearLayout(this);
  header.setGravity(Gravity.CENTER_VERTICAL);
  header.setPadding(dp(12), dp(12), dp(8), dp(12));
  GradientDrawable headerBackground = new GradientDrawable(
      GradientDrawable.Orientation.RIGHT_LEFT, new int[]{0xff392221, 0xff171822});
  headerBackground.setCornerRadius(dp(20));
  header.setBackground(headerBackground);
  ImageView brand = new ImageView(this);
  brand.setImageResource(R.mipmap.ic_launcher_serial_lite);
  brand.setBackground(bg(0xff392221));
  brand.setClipToOutline(true);
  brand.setScaleType(ImageView.ScaleType.CENTER_CROP);
  brand.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_NO);
  header.addView(brand, new LinearLayout.LayoutParams(dp(46), dp(46)));
  TextView title = text(data == null ? getString(R.string.app_name) : data.optString("title"), 22);
  title.setTypeface(android.graphics.Typeface.DEFAULT_BOLD);
  title.setPaddingRelative(dp(10), 0, dp(4), 0);
  header.addView(title, new LinearLayout.LayoutParams(0, -2, 1));
  header.addView(headerAction("↻", "به‌روزرسانی قسمت‌ها", this::load), headerActionParams());
  header.addView(headerAction("⋮", "گزینه‌های سریال لایت", this::menu), headerActionParams());
  LinearLayout.LayoutParams headerParams = new LinearLayout.LayoutParams(-1, -2);
  headerParams.bottomMargin = dp(12);
  root.addView(header, headerParams);
  status = text("", 12);
  status.setTextColor(0xffe6c6ab);
  status.setVisibility(View.GONE);
  status.setPadding(dp(4), 0, dp(4), dp(8));
  root.addView(status);
  rows=new LinearLayout(this);rows.setOrientation(LinearLayout.VERTICAL);if(data==null){root.addView(text("برای دریافت قسمت‌ها به اینترنت متصل شوید.",16));return;}
  if(Catalog.blocked(data)){root.addView(text(data.optBoolean("maintenance")?"برنامه موقتاً در حال تعمیر است.":"نسخه جدید برنامه را نصب کنید.",18));String u=data.optString("update_url");if(Catalog.https(u))root.addView(button("به‌روزرسانی",()->{try{startActivity(new Intent(Intent.ACTION_VIEW,Uri.parse(u)));}catch(Exception ignored){}}));return;}
  String poster=data.optString("poster");if(Catalog.https(poster)){ImageView im=new ImageView(this);im.setScaleType(ImageView.ScaleType.CENTER_CROP);im.setVisibility(View.GONE);root.addView(im,new LinearLayout.LayoutParams(-1,dp(140)));image(poster,im);}
  TextView warning = text("لطفاً برای استفاده از برنامه فیلتر شکن را خاموش کنید", 17);
  warning.setTypeface(android.graphics.Typeface.DEFAULT_BOLD);
  warning.setTextColor(0xff211309);
  warning.setGravity(Gravity.CENTER);
  warning.setLineSpacing(dp(3), 1f);
  warning.setPadding(dp(16), dp(12), dp(16), dp(12));
  warning.setBackground(bg(EPISODE_ACCENT));
  LinearLayout.LayoutParams warningParams = new LinearLayout.LayoutParams(-1, -2);
  warningParams.bottomMargin = dp(16);
  root.addView(warning, warningParams);
  String description = data.optString("description").trim();
  if (!description.isEmpty()) {
   TextView summary = text(description, 15);
   summary.setTextColor(0xfff4e7e0);
   summary.setLineSpacing(dp(4), 1f);
   summary.setPadding(dp(16), dp(12), dp(16), dp(12));
   GradientDrawable summaryBackground = new GradientDrawable(
       GradientDrawable.Orientation.RIGHT_LEFT, new int[]{0xff392221, 0xff171822});
   summaryBackground.setCornerRadius(dp(14));
   summary.setBackground(summaryBackground);
   LinearLayout.LayoutParams summaryParams = new LinearLayout.LayoutParams(-1, -2);
   summaryParams.bottomMargin = dp(16);
   root.addView(summary, summaryParams);
  }
  if (freshCatalog) AdiveryAds.preload(this, data.optJSONObject("adivery"));
  catalogScroll = new ScrollView(this);
  catalogScroll.addView(rows);
  root.addView(catalogScroll, new LinearLayout.LayoutParams(-1, 0, 1));
  catalogScroll.setOnScrollChangeListener((view, x, y, oldX, oldY) -> loadVisibleContent());
  renderRows();
 }
 private LinearLayout.LayoutParams headerActionParams() {
  LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(dp(48), dp(48));
  params.setMarginStart(dp(6));
  return params;
 }

 private Button headerAction(String icon, String label, Runnable action) {
  Button control = button(icon, action);
  control.setTextSize(21);
  control.setTextColor(Color.WHITE);
  control.setPadding(0, 0, 0, 0);
  control.setContentDescription(label);
  control.setBackground(new android.graphics.drawable.RippleDrawable(
      android.content.res.ColorStateList.valueOf(0x33ffffff), bg(0xff332d38), null));
  return control;
 }

 void external(String url){if(!Catalog.https(url))return;try{startActivity(new Intent(Intent.ACTION_VIEW,Uri.parse(url)));}catch(ActivityNotFoundException e){Toast.makeText(this,"برنامه مناسب برای باز کردن لینک نصب نیست.",Toast.LENGTH_SHORT).show();}}
 void menu(){
  if(data==null)return;
  String market=data.optString("market_url");
  ArrayList<String> labels=new ArrayList<>();
  labels.add("اشتراک‌گذاری");
  if(Catalog.https(market))labels.add("امتیازدهی در بازار");
  labels.add("به‌روزرسانی اطلاعات");
  new AlertDialog.Builder(this).setItems(labels.toArray(new String[0]),(d,n)->{
   String choice=labels.get(n);
   if(choice.equals("اشتراک‌گذاری")){
    if(!Catalog.https(market)){Toast.makeText(this,"لینک انتشار هنوز ثبت نشده است.",Toast.LENGTH_SHORT).show();return;}
    Intent send=new Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT,data.optString("title")+"\n"+market);
    startActivity(Intent.createChooser(send,"اشتراک‌گذاری"));
   }else if(choice.equals("امتیازدهی در بازار"))external(market);else load();
  }).show();
 }
 private void addBannerSlot() {
  JSONObject config = data.optJSONObject("adivery");
  if (!freshCatalog || config == null || !config.optBoolean("enabled")
      || !config.optBoolean("adult_only") || !config.optBoolean("banner_enabled")
      || config.optString("banner_id").isEmpty()
      ) return;

  FrameLayout slot = new FrameLayout(this);
  slot.setMinimumHeight(dp(50));
  LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(-1, -2);
  params.bottomMargin = dp(14);
  rows.addView(slot, params);
  bannerSlots.add(slot);
  pendingBanners.add(slot);
 }

 private void clearBanners() {
  for (FrameLayout slot : bannerSlots) {
   slot.removeAllViews();
   slot.setVisibility(View.GONE);
  }
  bannerSlots.clear();
  pendingBanners.clear();
 }

 private void loadVisibleContent() {
  loadVisiblePosters();
  if (isDestroyed() || !freshCatalog) return;
  android.graphics.Rect visible = new android.graphics.Rect();
  Iterator<FrameLayout> iterator = pendingBanners.iterator();
  while (iterator.hasNext()) {
   FrameLayout slot = iterator.next();
   if (!slot.getLocalVisibleRect(visible)) continue;
   iterator.remove();
   loadBanner(slot);
  }
 }

 private void loadBanner(FrameLayout slot) {
  JSONObject config = data.optJSONObject("adivery");
  AdiveryBannerAdView banner = AdiveryAds.createBanner(this, config);
  if (banner == null) {
   slot.setVisibility(View.GONE);
   return;
  }
  slot.addView(banner, new FrameLayout.LayoutParams(-2, -2, Gravity.CENTER));
  try {
   banner.setBannerAdListener(new AdiveryAdListener() {
    @Override public void onAdLoaded() {
     runOnUiThread(() -> {
      if (bannerSlots.contains(slot) && freshCatalog && !isDestroyed()) slot.setVisibility(View.VISIBLE);
     });
    }

    @Override public void onError(String reason) {
     runOnUiThread(() -> {
      if (bannerSlots.contains(slot)) slot.setVisibility(View.GONE);
     });
    }
   });
   banner.loadAd(config.optString("banner_id"));
  } catch (RuntimeException | LinkageError unavailable) {
   slot.removeAllViews();
   slot.setVisibility(View.GONE);
  }
 }

 void renderRows() {
  if (rows == null || data == null || Catalog.blocked(data)) return;
  clearBanners();
  rows.removeAllViews();
  pendingPosters.clear();
  Map<Integer, List<JSONObject>> bySeason = new TreeMap<>();
  for (JSONObject episode : Catalog.episodes(data)) {
   int number = episode.optInt("season", 1);
   List<JSONObject> episodes = bySeason.get(number);
   if (episodes == null) {
    episodes = new ArrayList<>();
    bySeason.put(number, episodes);
   }
   episodes.add(episode);
  }
  if (bySeason.isEmpty()) {
   rows.addView(text("هنوز قسمتی منتشر نشده است.", 16));
   return;
  }
  if (!seasonsInitialized || (expandedSeason != null && !bySeason.containsKey(expandedSeason))) {
   expandedSeason = bySeason.keySet().iterator().next();
   seasonsInitialized = true;
  }
  for (Map.Entry<Integer, List<JSONObject>> season : bySeason.entrySet()) {
   int number = season.getKey();
   boolean expanded = Objects.equals(expandedSeason, number);
   Button heading = button((expanded ? "−  " : "+  ") + "فصل " + persianNumber(number), () -> {
    expandedSeason = expanded ? null : number;
    renderRows();
   });
   heading.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
   heading.setGravity(Gravity.START | Gravity.CENTER_VERTICAL);
   heading.setTextColor(expanded ? Color.BLACK : Color.WHITE);
   heading.setBackground(bg(expanded ? EPISODE_ACCENT : 0xff252527));
   LinearLayout.LayoutParams headingParams = new LinearLayout.LayoutParams(-1, dp(48));
   headingParams.bottomMargin = dp(expanded ? 16 : 10);
   rows.addView(heading, headingParams);
   if (!expanded) continue;
   List<JSONObject> episodes = season.getValue();
   Collections.sort(episodes, (left, right) -> Integer.compare(right.optInt("number"), left.optInt("number")));
   int totalRows = (episodes.size() + 2) / 3;
   for (int start = 0, rowIndex = 0; start < episodes.size(); start += 3, rowIndex++) {
    LinearLayout episodeRow = new LinearLayout(this);
    episodeRow.setOrientation(LinearLayout.HORIZONTAL);
    episodeRow.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
    episodeRow.setGravity(Gravity.TOP);
    LinearLayout.LayoutParams rowParams = new LinearLayout.LayoutParams(-1, -2);
    rowParams.bottomMargin = dp(12);
    rows.addView(episodeRow, rowParams);
    int end = Math.min(start + 3, episodes.size());
    for (int slot = 0; slot < 3; slot++) {
     int episodeIndex = start + slot;
     View card = episodeIndex < end
         ? episodeCard(episodes.get(episodeIndex)) : emptyEpisodeSlot();
     LinearLayout.LayoutParams cardParams = new LinearLayout.LayoutParams(0, -2, 1f);
     if (slot > 0) cardParams.setMarginStart(dp(6));
     episodeRow.addView(card, cardParams);
    }
    if ((rowIndex + 1) % 2 == 0 || totalRows == 1) addBannerSlot();
   }
  }
  rows.post(this::loadVisibleContent);
 }

 private View emptyEpisodeSlot() {
  LinearLayout slot = new LinearLayout(this);
  slot.setGravity(Gravity.CENTER);
  slot.setBackground(bg(0xff242426));
  slot.setMinimumHeight(dp(235));
  TextView label = text("قسمت دیگری ثبت نشده", 11);
  label.setTextColor(0xffaaa5ad);
  label.setGravity(Gravity.CENTER);
  label.setPadding(dp(6), dp(8), dp(6), dp(8));
  slot.addView(label, new LinearLayout.LayoutParams(-1, -2));
  return slot;
 }

 private View episodeCard(JSONObject episode) {
  long id = episode.optLong("id");
  String number = persianNumber(episode.optInt("number"));
  String title = episode.optString("title").trim();
  LinearLayout card = new LinearLayout(this);
  card.setOrientation(LinearLayout.VERTICAL);
  card.setBackground(bg(0xff242426));
  card.setClipToOutline(true);

  ImageView poster = new ImageView(this);
  poster.setBackgroundColor(0xff30242d);
  poster.setImageResource(R.mipmap.ic_launcher_serial_lite);
  poster.setScaleType(ImageView.ScaleType.CENTER_CROP);
  poster.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_NO);
  card.addView(poster, new LinearLayout.LayoutParams(-1, dp(140)));
  String url = episode.optString("image");
  String mainPoster = data.optString("poster");
  if (!Catalog.https(url)) url = mainPoster;
  if (Catalog.https(url)) pendingPosters.put(poster, url);

  TextView label = text("قسمت " + number, 13);
  label.setPadding(dp(4), dp(5), dp(4), 0);
  card.addView(label);
  if (!title.isEmpty()) {
   TextView subtitle = text(title, 10);
   subtitle.setMaxLines(2);
   subtitle.setMinHeight(dp(30));
   subtitle.setEllipsize(android.text.TextUtils.TruncateAt.END);
   subtitle.setPadding(dp(4), 0, dp(4), 0);
   card.addView(subtitle);
  }
  boolean watched = Catalog.done(this, id);
  String action = watched ? "تماشای دوباره" : Catalog.pos(this, id) > 0 ? "ادامه تماشا" : "تماشا";
  Button watch = button(action, () -> PlayerActivity.chooseInitialQuality(this, episode, quality ->
      startActivity(new Intent(this, PlayerActivity.class)
          .putExtra("id", id)
          .putExtra("freshAds", freshCatalog)
          .putExtra("quality", quality))));
  watch.setContentDescription(action + "، قسمت " + number);
  watch.setTextColor(Color.BLACK);
  watch.setTextSize(11);
  watch.setMinWidth(0);
  watch.setMinimumWidth(0);
  watch.setPadding(dp(2), 0, dp(2), 0);
  watch.setBackground(bg(EPISODE_ACCENT));
  LinearLayout.LayoutParams watchParams = new LinearLayout.LayoutParams(-1, dp(40));
  watchParams.setMargins(dp(4), dp(6), dp(4), dp(5));
  card.addView(watch, watchParams);
  return card;
 }

 private String persianNumber(int number) {
  return String.format(Locale.forLanguageTag("fa-IR-u-nu-arabext"), "%d", number);
 }

 private void loadVisiblePosters() {
  if (isDestroyed()) return;
  android.graphics.Rect visible = new android.graphics.Rect();
  Iterator<Map.Entry<ImageView, String>> iterator = pendingPosters.entrySet().iterator();
  while (iterator.hasNext()) {
   Map.Entry<ImageView, String> poster = iterator.next();
   if (poster.getKey().getLocalVisibleRect(visible)) {
    image(poster.getValue(), poster.getKey());
    iterator.remove();
   }
  }
 }
 private void maybeSplash() {
  if (splashRequested || data == null || Catalog.blocked(data)
      || SystemClock.elapsedRealtime() >= splashDeadline) return;
  String url = data.optString("splash_image");
  if (!Catalog.https(url)) return;
  splashRequested = true;
  ImageView artwork = new ImageView(this);
  artwork.setScaleType(ImageView.ScaleType.FIT_CENTER);
  artwork.setBackgroundColor(0xff0c0c0e);
  image(url, artwork, () -> {
   if (isFinishing() || !hasWindowFocus() || SystemClock.elapsedRealtime() >= splashDeadline) return;
   Dialog overlay = new Dialog(this, android.R.style.Theme_Material_NoActionBar_Fullscreen);
   overlay.setContentView(artwork);
   overlay.setOnDismissListener(ignored -> { if (splash == overlay) splash = null; });
   splash = overlay;
   overlay.show();
   artwork.postDelayed(() -> { if (overlay.isShowing()) overlay.dismiss(); }, 1000);
  });
 }

 void image(String url, ImageView target) {
  image(url, target, null);
 }

 private void image(String url, ImageView target, Runnable onLoaded) {
  images.execute(() -> {
   try {
    HttpURLConnection connection = (HttpURLConnection) new URL(url).openConnection();
    connection.setInstanceFollowRedirects(false);
    connection.setConnectTimeout(5000);
    connection.setReadTimeout(5000);
    try {
     if (connection.getResponseCode() != 200) return;
     ByteArrayOutputStream output = new ByteArrayOutputStream();
     try (InputStream source = connection.getInputStream()) {
      byte[] chunk = new byte[4096];
      int count;
      while ((count = source.read(chunk)) != -1) {
       if (output.size() + count > 1024 * 1024) return;
       output.write(chunk, 0, count);
      }
     }
     byte[] bytes = output.toByteArray();
     BitmapFactory.Options options = new BitmapFactory.Options();
     options.inJustDecodeBounds = true;
     BitmapFactory.decodeByteArray(bytes, 0, bytes.length, options);
     if (options.outWidth <= 0 || options.outHeight <= 0) return;
     int sample = 1;
     int maxSide = onLoaded == null ? 800 : 1440;
     while (options.outWidth / sample > maxSide || options.outHeight / sample > maxSide) sample *= 2;
     options.inJustDecodeBounds = false;
     options.inSampleSize = sample;
     Bitmap bitmap = BitmapFactory.decodeByteArray(bytes, 0, bytes.length, options);
     if (bitmap == null) return;
     runOnUiThread(() -> {
      if (isDestroyed()) return;
      target.setImageBitmap(bitmap);
      target.setVisibility(View.VISIBLE);
      if (onLoaded != null) onLoaded.run();
     });
    } finally {
     connection.disconnect();
    }
   } catch (IOException ignored) {
   }
  });
 }
}
