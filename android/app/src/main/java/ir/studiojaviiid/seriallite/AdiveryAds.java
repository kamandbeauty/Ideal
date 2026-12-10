package ir.studiojaviiid.seriallite;

import android.app.Activity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.LinearLayout;
import com.adivery.sdk.Adivery;
import com.adivery.sdk.AdiveryBannerAdView;
import com.adivery.sdk.BannerSize;
import com.adivery.sdk.AdiveryAdListener;
import org.json.JSONObject;

/** One non-blocking banner; no ads inside the playback activity. */
final class AdiveryAds {
 private static String configuredApp="";
 private AdiveryBannerAdView banner;
 private String placement="";
 private static boolean valid(String id){return id!=null&&id.matches("[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}");}
 void hide(){if(banner!=null){banner.setVisibility(View.GONE);if(banner.getParent() instanceof ViewGroup)((ViewGroup)banner.getParent()).removeView(banner);}}
 void attach(Activity activity,LinearLayout host,JSONObject cfg){
  if(cfg==null||!cfg.optBoolean("enabled")||!cfg.optBoolean("adult_only")||!Catalog.prefs(activity).getBoolean("ad_consent",false))return;
  String id=cfg.optString("app_id"),p=cfg.optString("banner_id");
  if(!valid(id)||!valid(p))return;
  try{
   if(configuredApp.isEmpty()){Adivery.setLoggingEnabled(false);Adivery.configure(activity.getApplication(),id);configuredApp=id;}
   if(!configuredApp.equalsIgnoreCase(id))return; // SDK initializes once per process; new app ID needs restart.
   if(banner!=null&&!placement.equals(p)){hide();banner=null;}
   if(banner!=null){hide();host.addView(banner,new LinearLayout.LayoutParams(-1,-2));if(loaded)banner.setVisibility(View.VISIBLE);return;}
   loaded=false;placement=p;
   AdiveryBannerAdView view=new AdiveryBannerAdView(activity);banner=view;
   view.setVisibility(View.GONE);view.setPlacementId(p);view.setBannerSize(BannerSize.BANNER);
   view.setBannerAdListener(new AdiveryAdListener(){
    @Override public void onAdLoaded(){activity.runOnUiThread(()->{if(banner==view&&!activity.isDestroyed()){loaded=true;if(view.getParent()!=null&&Catalog.prefs(activity).getBoolean("ad_consent",false))view.setVisibility(View.VISIBLE);}});}
    @Override public void onAdShown(){}
    @Override public void onAdClicked(){}
    @Override public void onError(String reason){activity.runOnUiThread(()->{if(banner==view){loaded=false;view.setVisibility(View.GONE);}});}
   });
   host.addView(view,new LinearLayout.LayoutParams(-1,-2));view.loadAd();
  }catch(RuntimeException|LinkageError failure){hide();banner=null;}
 }
 private boolean loaded;
}
