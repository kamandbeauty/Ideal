package ir.studiojaviiid.seriallite;
import android.app.*;import android.os.*;import android.content.*;import android.graphics.Color;import android.graphics.Bitmap;import android.graphics.BitmapFactory;import android.graphics.drawable.GradientDrawable;import android.net.Uri;import android.view.*;import android.widget.*;
import com.adivery.sdk.AdiveryAdListener;
import com.adivery.sdk.AdiveryBannerAdView;
import org.json.*;import java.util.*;import java.util.concurrent.*;import java.net.*;import java.io.*;

public final class MainActivity extends Activity {
 private AdiveryBannerAdView banner;
 private final ExecutorService io=Executors.newSingleThreadExecutor();private final ExecutorService images=Executors.newFixedThreadPool(2);private JSONObject data;private LinearLayout root,rows;private TextView status;private int season=1;private boolean loading, freshCatalog;private int accent=0xffa78bfa;
 int dp(float x){return (int)(x*getResources().getDisplayMetrics().density+.5f);}
 TextView text(String s,int size){TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(Color.WHITE);t.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);t.setGravity(Gravity.START|Gravity.CENTER_VERTICAL);return t;}
 GradientDrawable bg(int c){GradientDrawable d=new GradientDrawable();d.setColor(c);d.setCornerRadius(dp(14));return d;}
 Button button(String s,Runnable run){Button b=new Button(this);b.setText(s);b.setAllCaps(false);b.setOnClickListener(v->run.run());return b;}
 @Override public void onCreate(Bundle b){super.onCreate(b);try{data=Catalog.cached(this);Catalog.validate(data);}catch(Exception e){data=null;}render();load();}
 @Override protected void onResume(){super.onResume();if(data!=null)renderRows();}
 @Override protected void onDestroy(){removeBanner();io.shutdownNow();images.shutdownNow();super.onDestroy();}
 void load(){if(loading)return;loading=true;status.setText("در حال دریافت اطلاعات…");io.execute(()->{try{JSONObject result=Catalog.fetch(this);runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=true;data=result;render();status.setText("اطلاعات به‌روز است");});}catch(Exception e){runOnUiThread(()->{if(isDestroyed())return;loading=false;freshCatalog=false;removeBanner();status.setText(data==null?"اتصال برقرار نشد؛ دوباره تلاش کنید":"ارتباط برقرار نشد؛ اطلاعات ذخیره‌شده نمایش داده می‌شود");});}});}
 void render(){removeBanner();root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);root.setPadding(dp(16),dp(14),dp(16),dp(12));root.setBackgroundColor(0xff10131a);root.setOnApplyWindowInsetsListener((v,i)->{v.setPadding(dp(16)+i.getSystemWindowInsetLeft(),dp(14)+i.getSystemWindowInsetTop(),dp(16)+i.getSystemWindowInsetRight(),dp(12)+i.getSystemWindowInsetBottom());return i;});setContentView(root);
  LinearLayout header=new LinearLayout(this);header.setGravity(Gravity.CENTER_VERTICAL);TextView title=text(data==null?getString(ir.studiojaviiid.seriallite.R.string.app_name):data.optString("title"),24);header.addView(title,new LinearLayout.LayoutParams(0,-2,1));header.addView(button("↻",this::load));header.addView(button("⋮",this::menu));root.addView(header);status=text("",12);status.setTextColor(0xffb5b8c5);root.addView(status);
  rows=new LinearLayout(this);rows.setOrientation(LinearLayout.VERTICAL);if(data==null){root.addView(text("برای دریافت قسمت‌ها به اینترنت متصل شوید.",16));return;}
  if(Catalog.blocked(data)){root.addView(text(data.optBoolean("maintenance")?"برنامه موقتاً در حال تعمیر است.":"نسخه جدید برنامه را نصب کنید.",18));String u=data.optString("update_url");if(Catalog.https(u))root.addView(button("به‌روزرسانی",()->{try{startActivity(new Intent(Intent.ACTION_VIEW,Uri.parse(u)));}catch(Exception ignored){}}));return;}
  try{accent=Color.parseColor(data.optString("accent"));}catch(Exception ignored){}
  String poster=data.optString("poster");if(Catalog.https(poster)){ImageView im=new ImageView(this);im.setScaleType(ImageView.ScaleType.CENTER_CROP);im.setVisibility(View.GONE);root.addView(im,new LinearLayout.LayoutParams(-1,dp(140)));image(poster,im);}
  String desc=data.optString("description");if(!desc.isEmpty()){TextView d=text(desc,14);d.setMaxLines(3);root.addView(d);}
  promotion();TreeSet<Integer> seasons=new TreeSet<>();for(JSONObject e:Catalog.episodes(data))seasons.add(e.optInt("season",1));if(!seasons.contains(season)&&!seasons.isEmpty())season=seasons.first();List<Integer> ids=new ArrayList<>(seasons);List<String> labels=new ArrayList<>();for(int n:ids)labels.add("فصل "+n);if(!ids.isEmpty()){Spinner s=new Spinner(this);s.setAdapter(new ArrayAdapter<>(this,android.R.layout.simple_spinner_dropdown_item,labels));s.setSelection(ids.indexOf(season));s.setOnItemSelectedListener(new android.widget.AdapterView.OnItemSelectedListener(){public void onNothingSelected(android.widget.AdapterView<?> a){}public void onItemSelected(android.widget.AdapterView<?> a,View v,int i,long l){season=ids.get(i);renderRows();}});root.addView(s);}
  ScrollView scroll=new ScrollView(this);scroll.addView(rows);root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));renderRows();}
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
 void renderRows(){if(rows==null||data==null||Catalog.blocked(data))return;rows.removeAllViews();int count=0;for(JSONObject e:Catalog.episodes(data)){if(e.optInt("season",1)!=season)continue;count++;long id=e.optLong("id");LinearLayout r=new LinearLayout(this);r.setGravity(Gravity.CENTER_VERTICAL);r.setPadding(dp(12),dp(9),dp(12),dp(9));r.setBackground(bg(0xff202532));LinearLayout.LayoutParams rp=new LinearLayout.LayoutParams(-1,-2);rp.bottomMargin=dp(8);rows.addView(r,rp);
   TextView play=text("▶",23);play.setGravity(Gravity.CENTER);play.setTextColor(accent);r.addView(play,new LinearLayout.LayoutParams(dp(42),dp(48)));String url=e.optString("image");if(Catalog.https(url)){ImageView im=new ImageView(this);im.setVisibility(View.GONE);im.setScaleType(ImageView.ScaleType.CENTER_CROP);r.addView(im,new LinearLayout.LayoutParams(dp(86),dp(52)));image(url,im);}
   LinearLayout info=new LinearLayout(this);info.setOrientation(LinearLayout.VERTICAL);info.addView(text(Catalog.label(e),17));TextView sub=text(Catalog.done(this,id)?"تماشا شده ✓":Catalog.pos(this,id)>0?"ادامه تماشا":"تماشای آنلاین",12);sub.setTextColor(0xffc2c4cf);info.addView(sub);r.addView(info,new LinearLayout.LayoutParams(0,-2,1));r.setOnClickListener(v->startActivity(new Intent(this,PlayerActivity.class).putExtra("id",id).putExtra("freshAds",freshCatalog)));}
  if(count==0)rows.addView(text("هنوز قسمتی منتشر نشده است.",16));}
 void image(String url,ImageView target){images.execute(()->{try{HttpURLConnection h=(HttpURLConnection)new URL(url).openConnection();h.setInstanceFollowRedirects(false);h.setConnectTimeout(5000);h.setReadTimeout(5000);try{if(h.getResponseCode()!=200)return;ByteArrayOutputStream b=new ByteArrayOutputStream();try(InputStream in=h.getInputStream()){byte[] a=new byte[4096];int n;while((n=in.read(a))!=-1){if(b.size()+n>1024*1024)return;b.write(a,0,n);}}byte[] bytes=b.toByteArray();BitmapFactory.Options o=new BitmapFactory.Options();o.inJustDecodeBounds=true;BitmapFactory.decodeByteArray(bytes,0,bytes.length,o);if(o.outWidth<=0||o.outHeight<=0)return;int sample=1;while(o.outWidth/sample>800||o.outHeight/sample>800)sample*=2;o.inJustDecodeBounds=false;o.inSampleSize=sample;Bitmap bitmap=BitmapFactory.decodeByteArray(bytes,0,bytes.length,o);if(bitmap!=null)runOnUiThread(()->{if(!isDestroyed()){target.setImageBitmap(bitmap);target.setVisibility(View.VISIBLE);}});}finally{h.disconnect();}}catch(Exception ignored){}});}
}
