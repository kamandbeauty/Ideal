package ir.studiojaviiid.seriallite;

import android.app.Activity;
import android.os.Handler;
import android.os.Looper;
import com.adivery.sdk.Adivery;
import com.adivery.sdk.AdiveryBannerAdView;
import com.adivery.sdk.BannerSize;
import com.adivery.sdk.AdiveryListener;
import org.json.JSONObject;

/** SDK adapter. All callbacks are confined to the activity main thread. */
final class AdiveryAds {
 interface Result { void finish(boolean rewarded); }
 private static String configured="";
 private static String preparedReward="",preparedMid="";
 private final Activity host;
 private final Handler ui=new Handler(Looper.getMainLooper());
 private final JSONObject config;
 private String pending="";
 private Result callback;
 private boolean closed;
 private final Runnable timeout=()->complete(false);
 private final AdiveryListener listener=new AdiveryListener(){
  @Override public void onRewardedAdClosed(String placement,boolean earned){ui.post(()->{if(placement.equals(pending))complete(earned);});}
  @Override public void onInterstitialAdClosed(String placement){ui.post(()->{if(placement.equals(pending))complete(false);});}
 };
 AdiveryAds(Activity a,JSONObject c){host=a;config=c;}
 private static boolean valid(String s){return s!=null&&s.matches("[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}");}
 private static boolean allowed(Activity a,JSONObject c){return c!=null&&c.optBoolean("enabled")&&c.optBoolean("adult_only")&&valid(c.optString("app_id"))&&Catalog.prefs(a).getBoolean("ad_consent",false);}
 static void preload(Activity a,JSONObject c){
  if(!allowed(a,c))return;
  try{
   String app=c.optString("app_id");
   if(configured.isEmpty()){Adivery.setLoggingEnabled(false);Adivery.configure(a.getApplication(),app);configured=app;}
   if(!configured.equals(app))return;
   String r=c.optString("reward_id"),m=c.optString("mid_id");
   if(c.optBoolean("reward_enabled")&&valid(r)&&!r.equals(preparedReward)){Adivery.prepareRewardedAd(a,r);preparedReward=r;}
   if(c.optBoolean("mid_enabled")&&valid(m)&&!m.equals(r)&&!m.equals(preparedMid)){Adivery.prepareInterstitialAd(a,m);preparedMid=m;}
  }catch(RuntimeException|LinkageError ignored){}
 }
 static AdiveryBannerAdView createBanner(Activity activity, JSONObject config) {
  if (!allowed(activity, config) || !config.optBoolean("banner_enabled")) return null;
  String placement = config.optString("banner_id");
  if (!valid(placement) || placement.equals(config.optString("reward_id"))
      || placement.equals(config.optString("mid_id"))) return null;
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
 private String id(boolean reward){return config==null?"":config.optString(reward?"reward_id":"mid_id");}
 boolean ready(boolean reward){
  if(closed||!allowed(host,config)||!configured.equals(config.optString("app_id"))||!config.optBoolean(reward?"reward_enabled":"mid_enabled")||!valid(id(reward))||(!reward&&id(false).equals(id(true))))return false;
  try{return Adivery.isLoaded(id(reward));}catch(RuntimeException|LinkageError ignored){return false;}
 }
 int midpoint(){return config==null?50:Math.max(25,Math.min(75,config.optInt("mid_percent",50)));}
 boolean showing(){return !pending.isEmpty();}
 boolean show(boolean reward,Result done){
  if(showing()||!ready(reward)||host.isFinishing()||host.isDestroyed()||!host.hasWindowFocus())return false;
  pending=id(reward);callback=done;
  try{Adivery.addPlacementListener(pending,listener);ui.postDelayed(timeout,120000);Adivery.showAd(pending);return true;}
  catch(RuntimeException|LinkageError ignored){detach();callback=null;return false;}
 }
 private void detach(){ui.removeCallbacks(timeout);String p=pending;pending="";if(!p.isEmpty())try{Adivery.removePlacementListener(p);}catch(RuntimeException|LinkageError ignored){}}
 private void complete(boolean reward){Result r=callback;callback=null;detach();if(!closed&&r!=null)r.finish(reward);}
 void close(){closed=true;callback=null;detach();ui.removeCallbacksAndMessages(null);}
}
