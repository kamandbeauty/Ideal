package ir.studiojaviiid.seriallite;
import android.app.*;import android.os.*;import android.content.*;import android.graphics.Color;import android.graphics.Bitmap;import android.graphics.BitmapFactory;import android.graphics.drawable.GradientDrawable;import android.net.Uri;import android.view.*;import android.widget.*;
import com.adivery.sdk.AdiveryAdListener;
import com.adivery.sdk.AdiveryBannerAdView;
import org.json.*;import java.util.*;import java.util.concurrent.*;import java.net.*;import java.io.*;

@androidx.annotation.OptIn(markerClass = androidx.media3.common.util.UnstableApi.class)
public final class MainActivity extends Activity {
 private AdiveryBannerAdView banner;
 private final ExecutorService io=Executors.newSingleThreadExecutor();private final ExecutorService images=Executors.newFixedThreadPool(2);private JSONObject data;private LinearLayout root,rows;private TextView status, vpnNotice;private int season=1;
 private static final int HOME_ACCENT = 0xffff9200;
 private static final int HOME_SURFACE = 0xff222222;
 private ScrollView page;
 private androidx.media3.ui.PlayerView playerView;
 private androidx.media3.exoplayer.ExoPlayer inlinePlayer;
 private TextView playbackError, inlineStart;
 private JSONObject selectedEpisode;
 private long selectedId;
 private boolean usingBackup;
private boolean loading, freshCatalog;private int accent=0xffa78bfa;
 int dp(float x){return (int)(x*getResources().getDisplayMetrics().density+.5f);}
 TextView text(String s,int size){TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(Color.WHITE);t.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);t.setGravity(Gravity.START|Gravity.CENTER_VERTICAL);return t;}
 GradientDrawable bg(int c){GradientDrawable d=new GradientDrawable();d.setColor(c);d.setCornerRadius(dp(14));return d;}
 Button button(String s,Runnable run){Button b=new Button(this);b.setText(s);b.setAllCaps(false);b.setMinWidth(0);b.setMinimumWidth(0);b.setBackground(SerialUi.control(this,SerialUi.PANEL,14));b.setOnClickListener(v->run.run());return b;}
 @Override public void onCreate(Bundle b){super.onCreate(b);try{data=Catalog.cached(this);Catalog.validate(data);}catch(Exception e){data=null;}render();load();}
 @Override protected void onResume(){super.onResume();updateVpnNotice();if(data!=null)renderRows();}
 @Override protected void onStop(){releaseInlinePlayer();super.onStop();}
 @Override protected void onDestroy(){removeBanner();io.shutdownNow();images.shutdownNow();super.onDestroy();}
 void load(){if(loading)return;loading=true;status.setText("در حال دریافت اطلاعات…");io.execute(()->{try{JSONObject result=Catalog.fetch(this);runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=true;data=result;render();status.setText("اطلاعات به‌روز است");});}catch(Exception e){runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=false;removeBanner();status.setText(data==null?"اتصال برقرار نشد؛ دوباره تلاش کنید":"ارتباط برقرار نشد؛ اطلاعات ذخیره‌شده نمایش داده می‌شود");});}});}
 void render(){releaseInlinePlayer();removeBanner();root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);root.setPadding(dp(16),dp(14),dp(16),dp(12));root.setBackgroundColor(0xff000000);root.setOnApplyWindowInsetsListener((v,i)->{v.setPadding(dp(16)+i.getSystemWindowInsetLeft(),dp(14)+i.getSystemWindowInsetTop(),dp(16)+i.getSystemWindowInsetRight(),dp(12)+i.getSystemWindowInsetBottom());return i;});setContentView(root);
  LinearLayout header = new LinearLayout(this);
  header.setGravity(Gravity.CENTER_VERTICAL);
  TextView heading = text("سریال لایت", 19);
  heading.setTypeface(null, android.graphics.Typeface.BOLD);
  header.addView(heading, new LinearLayout.LayoutParams(0, dp(48), 1));
  addHeaderButton(header, "↻", "به‌روزرسانی اطلاعات", this::load);
  addHeaderButton(header, "⋮", "گزینه‌های بیشتر", this::menu);
  root.addView(header);

  vpnNotice = text(getString(R.string.vpn_warning), 14);
  vpnNotice.setPadding(dp(14), dp(9), dp(14), dp(9));
  vpnNotice.setTextColor(0xffffddb0);
  vpnNotice.setBackground(SerialUi.panel(this, 0xff3a2a28, 14));
  addSection(root, vpnNotice, -2, 10);
  updateVpnNotice();

  ScrollView scroll = new ScrollView(this);
  page = scroll;
  scroll.setFillViewport(true);
  scroll.setVerticalScrollBarEnabled(false);
  LinearLayout content = new LinearLayout(this);
  content.setOrientation(LinearLayout.VERTICAL);
  scroll.addView(content);
  root.addView(scroll, new LinearLayout.LayoutParams(-1, 0, 1));

  LinearLayout hero = new LinearLayout(this);
  hero.setOrientation(LinearLayout.VERTICAL);
  hero.setPadding(dp(18), dp(18), dp(18), dp(18));
  GradientDrawable gradient = new GradientDrawable(GradientDrawable.Orientation.TR_BL,
    new int[] {0xff272727, 0xff181818, 0xff121212});
  gradient.setCornerRadius(dp(22));
  hero.setBackground(gradient);

  if (data != null) {
   String poster = data.optString("poster");
   if (Catalog.https(poster)) {
    ImageView imageView = new ImageView(this);
    imageView.setScaleType(ImageView.ScaleType.CENTER_CROP);
    imageView.setBackground(SerialUi.panel(this, SerialUi.PANEL, 14));
    imageView.setClipToOutline(true);
    imageView.setVisibility(View.GONE);
    hero.addView(imageView, new LinearLayout.LayoutParams(-1, dp(155)));
    image(poster, imageView);
   }
  }
  TextView title = text(data == null ? getString(R.string.app_name)
    : data.optString("title", getString(R.string.app_name)), 25);
  title.setTypeface(null, android.graphics.Typeface.BOLD);
  addSection(hero, title, -2, 8);
  TextView description = text(data == null ? "برای دریافت قسمت‌ها به اینترنت متصل شوید."
    : data.optString("description"), 14);
  description.setTextColor(SerialUi.MUTED);
  description.setLineSpacing(dp(3), 1f);
  if (description.length() > 0) addSection(hero, description, -2, 8);
  status = text(freshCatalog ? "اطلاعات به‌روز است" : "", 12);
  status.setTextColor(SerialUi.LAVENDER);
  addSection(hero, status, -2, 10);

  boolean available = data != null && !Catalog.blocked(data);
  if (available) addInlinePlayer(content);
  else addSection(content, hero, -2, 12);

  rows = new LinearLayout(this);
  rows.setOrientation(LinearLayout.VERTICAL);
  if (data == null) return;
  if (Catalog.blocked(data)) {
   addSection(content, text(data.optBoolean("maintenance") ? "برنامه موقتاً در حال تعمیر است."
     : "نسخه جدید برنامه را نصب کنید.", 18), -2, 16);
   String url = data.optString("update_url");
   if (Catalog.https(url)) addSection(content, button("به‌روزرسانی", () -> external(url)), -2, 8);
   return;
  }
  try { accent = Color.parseColor(data.optString("accent")); }
  catch (IllegalArgumentException ignored) { accent = SerialUi.LAVENDER; }
  promotion();
  addSection(content, rows, -2, 10);
  renderRows();
  addSection(content, hero, -2, 16);
 }

 private void addInlinePlayer(LinearLayout content) {
  FrameLayout stage = new FrameLayout(this) {
   @Override protected void onMeasure(int widthSpec, int heightSpec) {
    int height = Math.round(View.MeasureSpec.getSize(widthSpec) * 9f / 16);
    super.onMeasure(widthSpec, View.MeasureSpec.makeMeasureSpec(height, View.MeasureSpec.EXACTLY));
   }
  };
  stage.setBackgroundColor(0xff000000);
  playerView = new androidx.media3.ui.PlayerView(this);
  playerView.setLayoutDirection(View.LAYOUT_DIRECTION_LTR);
  playerView.setShowBuffering(androidx.media3.ui.PlayerView.SHOW_BUFFERING_WHEN_PLAYING);
  playerView.setControllerShowTimeoutMs(3000);
  playerView.setShowRewindButton(true);
  playerView.setShowFastForwardButton(true);
  playerView.setFullscreenButtonClickListener(fullscreen -> openFullscreen());
  stage.addView(playerView, new FrameLayout.LayoutParams(-1, -1));

  TextView start = text("▶", 30);
  inlineStart = start;
  start.setGravity(Gravity.CENTER);
  start.setTextColor(0xff15100a);
  start.setBackground(SerialUi.control(this, HOME_ACCENT, 32));
  start.setContentDescription("پخش قسمت انتخاب‌شده");
  stage.addView(start, new FrameLayout.LayoutParams(dp(60), dp(60), Gravity.CENTER));
  start.setOnClickListener(v -> {
   JSONObject episode = selectedEpisode;
   if (episode == null) {
    List<JSONObject> episodes = Catalog.episodes(data);
    if (episodes.isEmpty()) return;
    episode = episodes.get(0);
   }
   playInline(episode);
  });
  playbackError = text("", 13);
  playbackError.setGravity(Gravity.CENTER);
  playbackError.setPadding(dp(8), dp(8), dp(8), dp(8));
  playbackError.setBackground(SerialUi.control(this, 0xee392918, 12));
  playbackError.setVisibility(View.GONE);
  stage.addView(playbackError, new FrameLayout.LayoutParams(-1, -2, Gravity.TOP));
  playbackError.setOnClickListener(v -> {
   if (selectedEpisode != null) playInline(selectedEpisode);
  });
  addSection(content, stage, -2, 6);
 }

 private void playInline(JSONObject episode) {
  releaseInlinePlayer();
  selectedEpisode = episode;
  selectedId = episode.optLong("id");
  JSONObject adConfig = data.optJSONObject("adivery");
  if (data.optBoolean("stats_enabled") || (adConfig != null && adConfig.optBoolean("enabled"))) {
   openFullscreen();
   return;
  }
  String url = episode.optString("url");
  String backup = episode.optString("backup");
  usingBackup = !Catalog.https(url);
  if (usingBackup) url = backup;
  if (!Catalog.https(url)) return;
  playbackError.setVisibility(View.GONE);
  inlinePlayer = new androidx.media3.exoplayer.ExoPlayer.Builder(this)
    .setSeekBackIncrementMs(10000).setSeekForwardIncrementMs(10000).build();
  playerView.setPlayer(inlinePlayer);
  inlineStart.setVisibility(View.GONE);
  inlinePlayer.addListener(new androidx.media3.common.Player.Listener() {
   @Override public void onPlayerError(androidx.media3.common.PlaybackException error) {
    if (!usingBackup && Catalog.https(backup) && !backup.equals(episode.optString("url"))) {
     usingBackup = true;
     prepareInline(backup, inlinePlayer.getCurrentPosition());
     return;
    }
    String detail = SerialUi.vpnActive(MainActivity.this) || error.getCause()
      instanceof androidx.media3.datasource.HttpDataSource.InvalidResponseCodeException response
      && (response.responseCode == 403 || response.responseCode == 451)
      ? getString(R.string.vpn_warning) : "پخش ویدیو ممکن نیست.";
    playbackError.setText(detail + "\n" + getString(R.string.playback_retry));
    playbackError.setVisibility(View.VISIBLE);
   }
  });
  prepareInline(url, Catalog.pos(this, selectedId));
  page.smoothScrollTo(0, 0);
 }

 private void prepareInline(String url, long position) {
  androidx.media3.common.MediaItem.Builder item = new androidx.media3.common.MediaItem.Builder().setUri(url);
  String path = Uri.parse(url).getPath();
  if (path != null && path.endsWith(".m3u8")) item.setMimeType(androidx.media3.common.MimeTypes.APPLICATION_M3U8);
  String subtitle = selectedEpisode.optString("subtitle");
  if (Catalog.https(subtitle)) {
   String subtitlePath = Uri.parse(subtitle).getPath();
   String mime = subtitlePath != null && subtitlePath.endsWith(".srt")
     ? androidx.media3.common.MimeTypes.APPLICATION_SUBRIP : androidx.media3.common.MimeTypes.TEXT_VTT;
   item.setSubtitleConfigurations(java.util.Collections.singletonList(
     new androidx.media3.common.MediaItem.SubtitleConfiguration.Builder(Uri.parse(subtitle)).setMimeType(mime).build()));
  }
  inlinePlayer.setMediaItem(item.build(), position);
  inlinePlayer.prepare();
  inlinePlayer.play();
 }

 private void releaseInlinePlayer() {
  if (inlinePlayer == null) return;
  boolean ended = inlinePlayer.getPlaybackState() == androidx.media3.common.Player.STATE_ENDED;
  Catalog.save(this, selectedId, ended ? 0 : inlinePlayer.getCurrentPosition(), ended);
  androidx.media3.exoplayer.ExoPlayer oldPlayer = inlinePlayer;
  inlinePlayer = null;
  playerView.setPlayer(null);
  inlineStart.setVisibility(View.VISIBLE);
  oldPlayer.release();
 }

 private void openFullscreen() {
  if (selectedEpisode == null) return;
  releaseInlinePlayer();
  startActivity(new Intent(this, PlayerActivity.class)
    .putExtra("id", selectedId).putExtra("freshAds", freshCatalog));
 }

 private void updateVpnNotice() {
  if (vpnNotice != null) vpnNotice.setVisibility(SerialUi.vpnActive(this) ? View.VISIBLE : View.GONE);
 }

 private void addSection(LinearLayout parent, View child, int height, int spacing) {
  LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(-1, height);
  params.topMargin = dp(spacing);
  parent.addView(child, params);
 }

 private void addHeaderButton(LinearLayout header, String icon, String label, Runnable action) {
  Button control = button(icon, action);
  control.setContentDescription(label);
  control.setTextSize(22);
  control.setPadding(0, 0, 0, 0);
  LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(dp(48), dp(48));
  params.setMarginStart(dp(8));
  header.addView(control, params);
 }
 void external(String url){if(!Catalog.https(url))return;try{startActivity(new Intent(Intent.ACTION_VIEW,Uri.parse(url)));}catch(ActivityNotFoundException e){Toast.makeText(this,"برنامه مناسب برای باز کردن لینک نصب نیست.",Toast.LENGTH_SHORT).show();}}
 void menu(){if(data==null)return;String market=data.optString("market_url");ArrayList<String> labels=new ArrayList<>();labels.add("اشتراک‌گذاری");if(Catalog.https(market))labels.add("امتیازدهی در بازار");labels.add("تنظیمات تبلیغات");labels.add("به‌روزرسانی اطلاعات");new AlertDialog.Builder(this).setItems(labels.toArray(new String[0]),(d,n)->{String choice=labels.get(n);if(choice.equals("اشتراک‌گذاری")){if(!Catalog.https(market)){Toast.makeText(this,"لینک انتشار هنوز ثبت نشده است.",Toast.LENGTH_SHORT).show();return;}Intent send=new Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT,data.optString("title")+"\n"+market);startActivity(Intent.createChooser(send,"اشتراک‌گذاری"));}else if(choice.equals("امتیازدهی در بازار"))external(market);else if(choice.equals("تنظیمات تبلیغات")){new AlertDialog.Builder(this).setTitle("تبلیغات ادیوری").setMessage("بنر، تبلیغ جایزه‌دار اختیاری پیش از قسمت و تبلیغ میان‌پخش ممکن است با پردازش اطلاعات دستگاه و اتصال همراه باشد. فعال‌سازی فقط برای کاربران بزرگسال مجاز است. بدون موافقت هم می‌توانید تماشا کنید.").setPositiveButton("موافقم و بزرگسال هستم",(x,y)->{Catalog.prefs(this).edit().putBoolean("ad_consent",true).apply();render();}).setNegativeButton("غیرفعال",(x,y)->{Catalog.prefs(this).edit().putBoolean("ad_consent",false).apply();render();}).show();}else load();}).show();}
 void promotion() {
  if (!freshCatalog || !Catalog.prefs(this).getBoolean("ad_consent", false)) return;
  JSONObject config = data.optJSONObject("adivery");
  AdiveryAds.preload(this, config);
  AdiveryBannerAdView view = AdiveryAds.createBanner(this, config);
  if (view == null) return;
  banner = view;
  view.setVisibility(View.GONE);
  root.addView(view, new LinearLayout.LayoutParams(-1, -2));
  try {
   view.setBannerAdListener(new AdiveryAdListener() {
    @Override public void onAdLoaded() {
     runOnUiThread(() -> {
      if (banner == view && !isDestroyed() && freshCatalog) view.setVisibility(View.VISIBLE);
     });
    }
    @Override public void onError(String reason) {
     runOnUiThread(() -> {
      if (banner == view) view.setVisibility(View.GONE);
     });
    }
   });
   view.loadAd(config.optString("banner_id"));
  } catch (RuntimeException | LinkageError unavailable) {
   removeBanner();
  }
 }

 private void removeBanner() {
  AdiveryBannerAdView view = banner;
  banner = null;
  if (view != null && view.getParent() instanceof ViewGroup parent) parent.removeView(view);
 }
 void renderRows() {
  if (rows == null || data == null || Catalog.blocked(data)) return;
  rows.removeAllViews();
  TreeMap<Integer, List<JSONObject>> seasons = new TreeMap<>();
  for (JSONObject episode : Catalog.episodes(data)) {
   int number = episode.optInt("season", 1);
   if (!seasons.containsKey(number)) seasons.put(number, new ArrayList<>());
   seasons.get(number).add(episode);
  }
  if (seasons.isEmpty()) {
   rows.addView(text("هنوز قسمتی منتشر نشده است.", 16));
   return;
  }
  if (season != 0 && !seasons.containsKey(season)) season = seasons.firstKey();
  for (Map.Entry<Integer, List<JSONObject>> entry : seasons.entrySet()) {
   int number = entry.getKey();
   boolean expanded = number == season;
   Button heading = button("فصل " + number + (expanded ? "     −" : "     +"), () -> {
    season = number == season ? 0 : number;
    renderRows();
   });
   heading.setGravity(Gravity.START | Gravity.CENTER_VERTICAL);
   heading.setPadding(dp(14), 0, dp(14), 0);
   heading.setTextColor(expanded ? 0xff16100a : Color.WHITE);
   heading.setBackground(SerialUi.control(this, expanded ? HOME_ACCENT : HOME_SURFACE, 9));
   addSection(rows, heading, dp(48), 7);
   if (!expanded) continue;
   HorizontalScrollView scroller = new HorizontalScrollView(this);
   scroller.setHorizontalScrollBarEnabled(false);
   scroller.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
   LinearLayout cards = new LinearLayout(this);
   cards.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
   scroller.addView(cards);
   for (JSONObject episode : entry.getValue()) {
    LinearLayout card = new LinearLayout(this);
    card.setOrientation(LinearLayout.VERTICAL);
    card.setPadding(dp(7), dp(7), dp(7), dp(7));
    card.setBackground(SerialUi.panel(this, HOME_SURFACE, 10));
    LinearLayout.LayoutParams cardParams = new LinearLayout.LayoutParams(dp(138), -1);
    cardParams.setMarginEnd(dp(8));
    cards.addView(card, cardParams);
    String imageUrl = episode.optString("image");
    FrameLayout cover = episodeThumbnail(imageUrl, Catalog.https(imageUrl));
    cover.setContentDescription(Catalog.label(episode));
    cover.setOnClickListener(v -> playInline(episode));
    card.addView(cover, new LinearLayout.LayoutParams(-1, dp(171)));
    TextView title = text(Catalog.label(episode), 13);
    title.setMaxLines(2);
    title.setMinLines(2);
    title.setEllipsize(android.text.TextUtils.TruncateAt.END);
    addSection(card, title, -2, 6);
    Button watch = button("تماشا", () -> playInline(episode));
    watch.setBackground(SerialUi.control(this, 0xffac493f, 8));
    addSection(card, watch, dp(44), 4);
   }
   addSection(rows, scroller, -2, 8);
  }
 }

 private FrameLayout episodeThumbnail(String url, boolean hasImage) {
  FrameLayout thumbnail = new FrameLayout(this);
  thumbnail.setBackground(SerialUi.panel(this, accent, 15));
  thumbnail.setClipToOutline(true);
  if (hasImage) {
   ImageView picture = new ImageView(this);
   picture.setScaleType(ImageView.ScaleType.CENTER_CROP);
   thumbnail.addView(picture, new FrameLayout.LayoutParams(-1, -1));
   image(url, picture);
  }
  TextView play = text("▶", 18);
  play.setGravity(Gravity.CENTER);
  play.setBackground(SerialUi.panel(this, 0x990d0b16, 20));
  thumbnail.addView(play, new FrameLayout.LayoutParams(dp(hasImage ? 48 : 32), dp(hasImage ? 48 : 32), Gravity.CENTER));
  return thumbnail;
 }
 void image(String url,ImageView target){images.execute(()->{try{HttpURLConnection h=(HttpURLConnection)new URL(url).openConnection();h.setInstanceFollowRedirects(false);h.setConnectTimeout(5000);h.setReadTimeout(5000);try{if(h.getResponseCode()!=200)return;ByteArrayOutputStream b=new ByteArrayOutputStream();try(InputStream in=h.getInputStream()){byte[] a=new byte[4096];int n;while((n=in.read(a))!=-1){if(b.size()+n>1024*1024)return;b.write(a,0,n);}}byte[] bytes=b.toByteArray();BitmapFactory.Options o=new BitmapFactory.Options();o.inJustDecodeBounds=true;BitmapFactory.decodeByteArray(bytes,0,bytes.length,o);if(o.outWidth<=0||o.outHeight<=0)return;int sample=1;while(o.outWidth/sample>800||o.outHeight/sample>800)sample*=2;o.inJustDecodeBounds=false;o.inSampleSize=sample;Bitmap bitmap=BitmapFactory.decodeByteArray(bytes,0,bytes.length,o);if(bitmap!=null)runOnUiThread(()->{if(!isDestroyed()){target.setImageBitmap(bitmap);target.setVisibility(View.VISIBLE);}});}finally{h.disconnect();}}catch(Exception ignored){}});}
}
