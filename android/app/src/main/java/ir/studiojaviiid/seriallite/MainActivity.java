package ir.studiojaviiid.seriallite;
import android.app.*;import android.os.*;import android.content.*;import android.graphics.Color;import android.graphics.Bitmap;import android.graphics.BitmapFactory;import android.graphics.drawable.GradientDrawable;import android.net.Uri;import android.view.*;import android.widget.*;
import com.adivery.sdk.AdiveryAdListener;
import com.adivery.sdk.AdiveryBannerAdView;
import org.json.*;import java.util.*;import java.util.concurrent.*;import java.net.*;import java.io.*;

public final class MainActivity extends Activity {
 private AdiveryBannerAdView banner;
 private final ExecutorService io=Executors.newSingleThreadExecutor();private final ExecutorService images=Executors.newFixedThreadPool(2);private JSONObject data;private LinearLayout root,rows;private TextView status, vpnNotice;private int season=1;private boolean loading, freshCatalog;private int accent=0xffa78bfa;
 int dp(float x){return (int)(x*getResources().getDisplayMetrics().density+.5f);}
 TextView text(String s,int size){TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(Color.WHITE);t.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);t.setGravity(Gravity.START|Gravity.CENTER_VERTICAL);return t;}
 GradientDrawable bg(int c){GradientDrawable d=new GradientDrawable();d.setColor(c);d.setCornerRadius(dp(14));return d;}
 Button button(String s,Runnable run){Button b=new Button(this);b.setText(s);b.setAllCaps(false);b.setMinWidth(0);b.setMinimumWidth(0);b.setBackground(SerialUi.control(this,SerialUi.PANEL,14));b.setOnClickListener(v->run.run());return b;}
 @Override public void onCreate(Bundle b){super.onCreate(b);try{data=Catalog.cached(this);Catalog.validate(data);}catch(Exception e){data=null;}render();load();}
 @Override protected void onResume(){super.onResume();updateVpnNotice();if(data!=null)renderRows();}
 @Override protected void onDestroy(){removeBanner();io.shutdownNow();images.shutdownNow();super.onDestroy();}
 void load(){if(loading)return;loading=true;status.setText("در حال دریافت اطلاعات…");io.execute(()->{try{JSONObject result=Catalog.fetch(this);runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=true;data=result;render();status.setText("اطلاعات به‌روز است");});}catch(Exception e){runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=false;removeBanner();status.setText(data==null?"اتصال برقرار نشد؛ دوباره تلاش کنید":"ارتباط برقرار نشد؛ اطلاعات ذخیره‌شده نمایش داده می‌شود");});}});}
 void render(){removeBanner();root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);root.setPadding(dp(16),dp(14),dp(16),dp(12));root.setBackgroundColor(SerialUi.BACKGROUND);root.setOnApplyWindowInsetsListener((v,i)->{v.setPadding(dp(16)+i.getSystemWindowInsetLeft(),dp(14)+i.getSystemWindowInsetTop(),dp(16)+i.getSystemWindowInsetRight(),dp(12)+i.getSystemWindowInsetBottom());return i;});setContentView(root);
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
    new int[] {0xff402861, 0xff241936, 0xff171425});
  gradient.setCornerRadius(dp(22));
  hero.setBackground(gradient);
  addSection(content, hero, -2, 12);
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
  TextView episodesHeading = text("قسمت‌ها", 20);
  episodesHeading.setTypeface(null, android.graphics.Typeface.BOLD);
  addSection(content, episodesHeading, -2, 20);
  promotion();TreeSet<Integer> seasons=new TreeSet<>();for(JSONObject e:Catalog.episodes(data))seasons.add(e.optInt("season",1));if(!seasons.contains(season)&&!seasons.isEmpty())season=seasons.first();List<Integer> ids=new ArrayList<>(seasons);List<String> labels=new ArrayList<>();for(int n:ids)labels.add("فصل "+n);if(!ids.isEmpty()){Spinner s=new Spinner(this);s.setAdapter(new ArrayAdapter<>(this,android.R.layout.simple_spinner_dropdown_item,labels));s.setSelection(ids.indexOf(season));s.setOnItemSelectedListener(new android.widget.AdapterView.OnItemSelectedListener(){public void onNothingSelected(android.widget.AdapterView<?> a){}public void onItemSelected(android.widget.AdapterView<?> a,View v,int i,long l){season=ids.get(i);renderRows();}});LinearLayout selector = new LinearLayout(this);selector.setBackground(SerialUi.panel(this,SerialUi.PANEL,14));selector.setPadding(dp(12),0,dp(12),0);selector.addView(s,new LinearLayout.LayoutParams(-1,-1));addSection(content,selector,dp(48),8);}
  addSection(content, rows, -2, 12);
  renderRows();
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
  for (JSONObject episode : Catalog.episodes(data)) {
   if (episode.optInt("season", 1) != season) continue;
   long id = episode.optLong("id");
   String imageUrl = episode.optString("image");
   boolean hasImage = Catalog.https(imageUrl);

   LinearLayout card = new LinearLayout(this);
   card.setOrientation(hasImage ? LinearLayout.VERTICAL : LinearLayout.HORIZONTAL);
   card.setGravity(Gravity.CENTER_VERTICAL);
   card.setPadding(dp(12), dp(12), dp(12), dp(12));
   card.setBackground(SerialUi.control(this, SerialUi.PANEL, 18));
   card.setFocusable(true);
   LinearLayout.LayoutParams cardParams = new LinearLayout.LayoutParams(-1, -2);
   cardParams.bottomMargin = dp(8);
   rows.addView(card, cardParams);

   LinearLayout.LayoutParams imageParams = new LinearLayout.LayoutParams(
     hasImage ? -1 : dp(48), hasImage ? -2 : dp(48));
   if (hasImage) imageParams.bottomMargin = dp(12);
   else imageParams.setMarginEnd(dp(12));
   card.addView(episodeThumbnail(imageUrl, hasImage), imageParams);

   LinearLayout info = new LinearLayout(this);
   info.setOrientation(LinearLayout.VERTICAL);
   info.addView(text(Catalog.label(episode), 17));
   TextView status = text(Catalog.done(this, id) ? "تماشا شده ✓"
     : Catalog.pos(this, id) > 0 ? "ادامه تماشا" : "تماشای آنلاین", 12);
   status.setTextColor(SerialUi.MUTED);
   status.setPadding(0, dp(5), 0, 0);
   info.addView(status);
   info.setLayoutParams(hasImage ? new LinearLayout.LayoutParams(-1, -2)
     : new LinearLayout.LayoutParams(0, -2, 1));
   card.addView(info);
   card.setOnClickListener(v -> startActivity(new Intent(this, PlayerActivity.class)
     .putExtra("id", id).putExtra("freshAds", freshCatalog)));
  }
  if (rows.getChildCount() == 0) rows.addView(text("هنوز قسمتی منتشر نشده است.", 16));
 }

 private FrameLayout episodeThumbnail(String url, boolean hasImage) {
  FrameLayout thumbnail = new FrameLayout(this) {
   @Override protected void onMeasure(int widthSpec, int heightSpec) {
    if (hasImage && View.MeasureSpec.getMode(widthSpec) == View.MeasureSpec.EXACTLY) {
     int height = Math.round(View.MeasureSpec.getSize(widthSpec) * 9f / 16);
     heightSpec = View.MeasureSpec.makeMeasureSpec(height, View.MeasureSpec.EXACTLY);
    }
    super.onMeasure(widthSpec, heightSpec);
   }
  };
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
