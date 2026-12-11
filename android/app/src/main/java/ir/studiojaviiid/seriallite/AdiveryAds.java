package ir.studiojaviiid.seriallite;

import android.app.Activity;
import android.os.Handler;
import android.os.Looper;
import com.adivery.sdk.Adivery;
import com.adivery.sdk.AdiveryBannerAdView;
import com.adivery.sdk.BannerSize;
import com.adivery.sdk.AdiveryListener;
import org.json.JSONObject;

/** SDK adapter for banner and non-rewarded interstitial/VAST placements. */
final class AdiveryAds {
 interface Result { void finish(); }
 private static String configured="";
 private static String preparedMid="",preparedPre="";
 private final Activity host;
 private final Handler ui=new Handler(Looper.getMainLooper());
 private final JSONObject config;
 private String pending="";
 private Result callback;
 private boolean closed;
 private final Runnable timeout=this::complete;
 private final AdiveryListener listener=new AdiveryListener(){
  @Override public void onInterstitialAdClosed(String placement){ui.post(()->{if(placement.equals(pending))complete();});}
 };
 AdiveryAds(Activity a,JSONObject c){host=a;config=c;}
 private static boolean valid(String s){return s!=null&&s.matches("[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}");}
 private static boolean allowed(JSONObject c){return c!=null&&c.optBoolean("enabled")&&c.optBoolean("adult_only")&&valid(c.optString("app_id"));}
 static void preload(Activity a,JSONObject c){
  if(!allowed(c))return;
  try{
   String app=c.optString("app_id");
   if(configured.isEmpty()){Adivery.setLoggingEnabled(false);Adivery.configure(a.getApplication(),app);configured=app;}
   if(!configured.equals(app))return;
   String m=c.optString("mid_id"),p=c.optString("pre_id");
   if(c.optBoolean("pre_enabled")&&valid(p)&&!p.equals(m)&&!p.equals(c.optString("banner_id"))&&!p.equals(preparedPre)){Adivery.prepareInterstitialAd(a,p);preparedPre=p;}
   if(c.optBoolean("mid_enabled")&&valid(m)&&!m.equals(c.optString("banner_id"))&&!m.equals(preparedMid)){Adivery.prepareInterstitialAd(a,m);preparedMid=m;}
  }catch(RuntimeException|LinkageError ignored){}
 }
 static AdiveryBannerAdView createBanner(Activity activity, JSONObject config) {
  if (!allowed(config) || !config.optBoolean("banner_enabled")) return null;
  String placement = config.optString("banner_id");
  if (!valid(placement) || placement.equals(config.optString("mid_id"))
      || placement.equals(config.optString("pre_id"))) return null;
  if (!configured.equals(config.optString("app_id"))) return null;
  try {
   AdiveryBannerAdView view = new AdiveryBannerAdView(activity);
   view.setBannerSize(BannerSize.BANNER);
   view.setPlacementId(placement);
   return view;
  } catch (RuntimeException | LinkageError unavailable) {
   return null;
  }
 }
 private String midId(){return config==null?"":config.optString("mid_id");}
 boolean midReady(){
  if(closed||!allowed(config)||!configured.equals(config.optString("app_id"))||!config.optBoolean("mid_enabled")||!valid(midId())||midId().equals(config.optString("pre_id")))return false;
  try{return Adivery.isLoaded(midId());}catch(RuntimeException|LinkageError ignored){return false;}
 }
 boolean hasVast() {
  return allowed(config) && configured.equals(config.optString("app_id"))
      && (valid(config.optString("vast_pre_id")) || valid(config.optString("vast_mid_id")));
 }
 String vastUrl(boolean mid) {
  if (!hasVast()) return "";
  String placement = config.optString(mid ? "vast_mid_id" : "vast_pre_id");
  if (!valid(placement)) return "";
  try {
   String url = Adivery.getVastUrl(placement);
   return Catalog.https(url) ? url : "";
  } catch (RuntimeException | LinkageError ignored) {
   return "";
  }
 }
 private String preId() { return config == null ? "" : config.optString("pre_id"); }
 boolean preReady() {
  if (closed || !allowed(config) || !configured.equals(config.optString("app_id"))
      || !config.optBoolean("pre_enabled") || !valid(preId()) || preId().equals(midId())
      || preId().equals(config.optString("banner_id"))) return false;
  try { return Adivery.isLoaded(preId()); }
  catch (RuntimeException | LinkageError ignored) { return false; }
 }
 boolean showPre(Result done) { return preReady() && showPlacement(preId(), done); }
 int midpoint(){return config==null?50:Math.max(25,Math.min(75,config.optInt("mid_percent",50)));}
 boolean showing(){return !pending.isEmpty();}
 boolean showMid(Result done){return midReady()&&showPlacement(midId(),done);}
 private boolean showPlacement(String placement, Result done) {
  if(showing()||host.isFinishing()||host.isDestroyed()||!host.hasWindowFocus())return false;
  pending=placement;callback=done;
  try{Adivery.addPlacementListener(pending,listener);ui.postDelayed(timeout,120000);Adivery.showAd(pending);return true;}
  catch(RuntimeException|LinkageError ignored){detach();callback=null;return false;}
 }
 private void detach(){ui.removeCallbacks(timeout);String p=pending;pending="";if(!p.isEmpty())try{Adivery.removePlacementListener(p);}catch(RuntimeException|LinkageError ignored){}}
 private void complete(){Result r=callback;callback=null;detach();if(!closed&&r!=null)r.finish();}
 void close(){closed=true;callback=null;detach();ui.removeCallbacksAndMessages(null);}
}
