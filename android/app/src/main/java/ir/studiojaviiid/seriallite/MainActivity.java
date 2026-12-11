package ir.studiojaviiid.seriallite;
import android.app.*;import android.os.*;import android.content.*;import android.graphics.Color;import android.graphics.Bitmap;import android.graphics.BitmapFactory;import android.graphics.drawable.GradientDrawable;import android.net.Uri;import android.view.*;import android.widget.*;
import com.adivery.sdk.AdiveryAdListener;
import com.adivery.sdk.AdiveryBannerAdView;
import org.json.*;import java.util.*;import java.util.concurrent.*;import java.net.*;import java.io.*;

public final class MainActivity extends Activity {
 private AdiveryBannerAdView banner;
 private final ExecutorService io=Executors.newSingleThreadExecutor();private final ExecutorService images=Executors.newFixedThreadPool(2);private JSONObject data;private LinearLayout root,rows;private TextView status;private Integer expandedSeason;
 private boolean seasonsInitialized, loading, freshCatalog;
 private static final int EPISODE_ACCENT = 0xfff18712;
 private final Map<ImageView, String> pendingPosters = new LinkedHashMap<>();
 private ScrollView catalogScroll;
 int dp(float x){return (int)(x*getResources().getDisplayMetrics().density+.5f);}
 TextView text(String s,int size){TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(Color.WHITE);t.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);t.setGravity(Gravity.START|Gravity.CENTER_VERTICAL);return t;}
 GradientDrawable bg(int c){GradientDrawable d=new GradientDrawable();d.setColor(c);d.setCornerRadius(dp(14));return d;}
 Button button(String s,Runnable run){Button b=new Button(this);b.setText(s);b.setAllCaps(false);b.setOnClickListener(v->run.run());return b;}
 @Override public void onCreate(Bundle b){super.onCreate(b);try{data=Catalog.cached(this);Catalog.validate(data);}catch(Exception e){data=null;}render();load();}
 @Override protected void onResume(){super.onResume();if(data!=null)renderRows();}
 @Override protected void onDestroy(){removeBanner();io.shutdownNow();images.shutdownNow();super.onDestroy();}
 void load(){if(loading)return;loading=true;status.setVisibility(View.VISIBLE);status.setText("در حال دریافت اطلاعات…");io.execute(()->{try{JSONObject result=Catalog.fetch(this);runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=true;data=result;render();status.setVisibility(View.GONE);});}catch(Exception e){runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=false;removeBanner();status.setText(data==null?"اتصال برقرار نشد؛ دوباره تلاش کنید":"ارتباط برقرار نشد؛ اطلاعات ذخیره‌شده نمایش داده می‌شود");});}});}
 void render(){removeBanner();root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);root.setPadding(dp(16),dp(14),dp(16),dp(12));root.setBackgroundColor(0xff0c0c0e);root.setOnApplyWindowInsetsListener((v,i)->{v.setPadding(dp(16)+i.getSystemWindowInsetLeft(),dp(14)+i.getSystemWindowInsetTop(),dp(16)+i.getSystemWindowInsetRight(),dp(12)+i.getSystemWindowInsetBottom());return i;});setContentView(root);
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
  String desc=data.optString("description");if(!desc.isEmpty()){TextView d=text(desc,14);d.setMaxLines(3);d.setTextColor(0xffc7c1c6);d.setPadding(dp(4), 0, dp(4), dp(12));root.addView(d);}
  promotion();
  catalogScroll = new ScrollView(this);
  catalogScroll.addView(rows);
  root.addView(catalogScroll, new LinearLayout.LayoutParams(-1, 0, 1));
  catalogScroll.setOnScrollChangeListener((view, x, y, oldX, oldY) -> loadVisiblePosters());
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
  int availableWidth = getResources().getConfiguration().screenWidthDp - 32;
  int columns = Math.max(1, Math.min(5, (availableWidth + 8) / 136));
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
   headingParams.bottomMargin = dp(8);
   rows.addView(heading, headingParams);
   if (!expanded) continue;
   List<JSONObject> episodes = season.getValue();
   Collections.sort(episodes, (left, right) -> Integer.compare(right.optInt("number"), left.optInt("number")));
   for (int first = 0; first < episodes.size(); first += columns) {
    LinearLayout row = new LinearLayout(this);
    row.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
    LinearLayout.LayoutParams rowParams = new LinearLayout.LayoutParams(-1, -2);
    rowParams.bottomMargin = dp(8);
    rows.addView(row, rowParams);
    for (int column = 0; column < columns; column++) {
     int index = first + column;
     View card = index < episodes.size() ? episodeCard(episodes.get(index)) : new Space(this);
     LinearLayout.LayoutParams cardParams = new LinearLayout.LayoutParams(0, -2, 1);
     if (column > 0) cardParams.setMarginStart(dp(8));
     row.addView(card, cardParams);
    }
   }
  }
  rows.post(this::loadVisiblePosters);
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
  card.addView(poster, new LinearLayout.LayoutParams(-1, dp(190)));
  String url = episode.optString("image");
  String mainPoster = data.optString("poster");
  if (!Catalog.https(url)) url = mainPoster;
  if (Catalog.https(url)) pendingPosters.put(poster, url);

  TextView label = text("قسمت " + number, 16);
  label.setPadding(dp(8), dp(6), dp(8), 0);
  card.addView(label);
  if (!title.isEmpty()) {
   TextView subtitle = text(title, 13);
   subtitle.setMaxLines(2);
   subtitle.setEllipsize(android.text.TextUtils.TruncateAt.END);
   subtitle.setPadding(dp(8), 0, dp(8), 0);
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
  watch.setBackground(bg(EPISODE_ACCENT));
  LinearLayout.LayoutParams watchParams = new LinearLayout.LayoutParams(-1, dp(48));
  watchParams.setMargins(dp(8), dp(8), dp(8), dp(8));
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
 void image(String url,ImageView target){images.execute(()->{try{HttpURLConnection h=(HttpURLConnection)new URL(url).openConnection();h.setInstanceFollowRedirects(false);h.setConnectTimeout(5000);h.setReadTimeout(5000);try{if(h.getResponseCode()!=200)return;ByteArrayOutputStream b=new ByteArrayOutputStream();try(InputStream in=h.getInputStream()){byte[] a=new byte[4096];int n;while((n=in.read(a))!=-1){if(b.size()+n>1024*1024)return;b.write(a,0,n);}}byte[] bytes=b.toByteArray();BitmapFactory.Options o=new BitmapFactory.Options();o.inJustDecodeBounds=true;BitmapFactory.decodeByteArray(bytes,0,bytes.length,o);if(o.outWidth<=0||o.outHeight<=0)return;int sample=1;while(o.outWidth/sample>800||o.outHeight/sample>800)sample*=2;o.inJustDecodeBounds=false;o.inSampleSize=sample;Bitmap bitmap=BitmapFactory.decodeByteArray(bytes,0,bytes.length,o);if(bitmap!=null)runOnUiThread(()->{if(!isDestroyed()){target.setImageBitmap(bitmap);target.setVisibility(View.VISIBLE);}});}finally{h.disconnect();}}catch(Exception ignored){}});}
}
