package ir.studiojaviiid.seriallite;

import android.app.*;
import android.content.*;
import android.content.res.ColorStateList;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.text.TextUtils;
import android.media.AudioManager;
import android.net.Uri;
import android.os.*;
import android.view.*;
import android.widget.*;
import androidx.media3.common.*;
import androidx.media3.exoplayer.ExoPlayer;
import androidx.media3.datasource.HttpDataSource;
import androidx.media3.ui.PlayerView;
import androidx.media3.ui.AspectRatioFrameLayout;
import androidx.media3.ui.CaptionStyleCompat;
import org.json.*;
import java.util.*;

@androidx.annotation.OptIn(markerClass = androidx.media3.common.util.UnstableApi.class)
public final class PlayerActivity extends Activity {
 private ExoPlayer player;
 private PlayerView video;
 private FrameLayout root;
 private LinearLayout controls,bar;
 private TextView title,clock,message;
 private Button play,lock,intro;
 private SeekBar seek;
 private final Handler handler=new Handler(Looper.getMainLooper());
 private List<JSONObject> episodes=Collections.emptyList();
 private int index=-1,sourceIndex=0,ratio=0;
 private final ArrayList<String> urls=new ArrayList<>();
 private String selectedQuality="auto";
 private boolean locked,dragging,completed,visible=true,active;
 private long resumeMs=0,lastPosition=-1,watchMs=0,lastTick=0;
 private float speed=1f,downX,downY,startBrightness;
 private int startVolume;
 private AudioManager audio;
 private PlaybackStats stats; private AdiveryAds ads; private boolean offered,adFree,midDone,adPause,foreground,continueAfterAd; private long playedForAds; private AlertDialog adDialog;
 private final Runnable tick=new Runnable(){public void run(){
  if(!active)return;
  if(player!=null&&index>=0){
   long pos=Math.max(0,player.getCurrentPosition()),dur=player.getDuration(),now=SystemClock.elapsedRealtime();
   if(player.isPlaying()&&lastTick>0&&lastPosition>=0&&pos>lastPosition&&pos-lastPosition<5000){long delta=Math.min(2000,now-lastTick);watchMs+=delta;playedForAds+=delta;}
   if(player.isPlaying()&&!adPause&&!midDone&&!adFree&&ads!=null&&dur>=600000&&playedForAds>=120000&&pos>=dur*ads.midpoint()/100&&pos<dur*9/10)midroll();
   lastTick=now;lastPosition=pos;
   if(!dragging){seek.setProgress(dur>0?(int)Math.min(1000,pos*1000/dur):0);seek.setSecondaryProgress(dur>0?(int)Math.min(1000,player.getBufferedPosition()*1000/dur):0);}
   clock.setText(getString(R.string.playback_clock, format(pos), format(dur)));
   play.setText(player.isPlaying()?"Ⅱ":"▶");
   play.setContentDescription(player.isPlaying()?"مکث":"پخش");
   JSONObject e=episodes.get(index);long start=e.optLong("intro_start")*1000,end=e.optLong("intro_end")*1000;
   intro.setVisibility(!locked&&visible&&end>start&&pos>=start&&pos<end?View.VISIBLE:View.GONE);
   if(watchMs>=15000){persist();sendStats(false);}
  }
  handler.postDelayed(this,500);
 }};
 private final Runnable hide=()->{if(!locked&&player!=null&&player.isPlaying())show(false);};
 int dp(float n){return Math.round(n*getResources().getDisplayMetrics().density);}
 @Override public void onCreate(Bundle b){super.onCreate(b);getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);immersive();audio=(AudioManager)getSystemService(AUDIO_SERVICE);stats=new PlaybackStats(this);
  try{JSONObject c=Catalog.cached(this);if(Catalog.blocked(c)){finish();return;}episodes=Catalog.episodes(c);ads=new AdiveryAds(this,getIntent().getBooleanExtra("freshAds",false)?c.optJSONObject("adivery"):null);}catch(Exception e){finish();return;}
  long id=getIntent().getLongExtra("id",-1);for(int i=0;i<episodes.size();i++)if(episodes.get(i).optLong("id")==id){index=i;break;}
  if(index<0){finish();return;}if(b!=null){int saved=b.getInt("episode",index);if(saved>=0&&saved<episodes.size())index=saved;}
  build();resumeMs=b==null?Catalog.pos(this,episodes.get(index).optLong("id")):b.getLong("position",0);
 }
 @Override protected void onStart(){super.onStart();if(index<0)return;active=true;if(player!=null){handler.post(tick);return;}player=new ExoPlayer.Builder(this).build();video.setPlayer(player);player.addListener(new Player.Listener(){
  @Override public void onPlaybackStateChanged(int state){if(player==null)return;if(state==Player.STATE_ENDED){completed=true;persist();sendStats(true);if(index+1<episodes.size())open(index+1);else{show(true);message.setText("پایان سریال");message.setVisibility(View.VISIBLE);}}else if(state==Player.STATE_READY){message.setVisibility(View.GONE);scheduleHide();}else if(state==Player.STATE_BUFFERING){message.setText("در حال دریافت ویدیو…");message.setVisibility(View.VISIBLE);}}
  @Override public void onPlayerError(PlaybackException error){if(player==null)return;resumeMs=Math.max(0,player.getCurrentPosition());stats.error();if(sourceIndex+1<urls.size()){sourceIndex++;stats.fallback();prepare(resumeMs);}else{showPlaybackError(error);}}
 });if(stats==null)stats=new PlaybackStats(this);startEpisode(resumeMs);handler.post(tick);}
 @Override protected void onStop(){active=false;handler.removeCallbacksAndMessages(null);if(player!=null&&adPause){player.pause();persist();sendStats(false);super.onStop();return;}if(player!=null){resumeMs=player.getCurrentPosition();persist();sendStats(false);video.setPlayer(null);player.release();player=null;}super.onStop();}
 @Override protected void onDestroy(){if(adDialog!=null)adDialog.dismiss();if(ads!=null)ads.close();if(player!=null){video.setPlayer(null);player.release();player=null;}if(stats!=null)stats.close();super.onDestroy();}
 @Override protected void onResume(){super.onResume();foreground=true;resumeAfterAd();}
 @Override protected void onPause(){foreground=false;if(player!=null&&adPause)player.pause();super.onPause();}
 @Override protected void onSaveInstanceState(Bundle out){super.onSaveInstanceState(out);out.putInt("episode",index);out.putLong("position",player!=null?player.getCurrentPosition():resumeMs);}
 void immersive(){getWindow().getDecorView().setSystemUiVisibility(5894|View.SYSTEM_UI_FLAG_LAYOUT_STABLE|View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN|View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION);}
 @Override public void onWindowFocusChanged(boolean f){super.onWindowFocusChanged(f);if(f){immersive();resumeAfterAd();if(!offered&&player!=null)offerReward();}}
 TextView text(String s,int size){TextView v=new TextView(this);v.setTextColor(0xffffffff);v.setTextSize(size);v.setText(s);v.setGravity(Gravity.CENTER);return v;}
 Button button(String s,Runnable r){Button b=new Button(this);b.setText(s);b.setTextColor(0xffffffff);b.setAllCaps(false);b.setTextSize(13);b.setMinWidth(0);b.setMinimumWidth(0);b.setPadding(dp(12),0,dp(12),0);b.setBackground(SerialUi.control(this,0xd82a2339,14));b.setOnClickListener(v->{r.run();scheduleHide();});return b;}
 LinearLayout line(){LinearLayout l=new LinearLayout(this);l.setGravity(Gravity.CENTER_VERTICAL);return l;}
 @android.annotation.SuppressLint("ClickableViewAccessibility")
 void build(){
  root=new FrameLayout(this);root.setBackgroundColor(0xff000000);setContentView(root);
  video=new PlayerView(this);video.setUseController(false);video.setResizeMode(AspectRatioFrameLayout.RESIZE_MODE_FIT);root.addView(video,new FrameLayout.LayoutParams(-1,-1));
  if(video.getSubtitleView()!=null){video.getSubtitleView().setApplyEmbeddedStyles(false);video.getSubtitleView().setStyle(CaptionStyleCompat.DEFAULT);}
  video.setOnClickListener(v -> show(!visible));
  GestureDetector gestures=new GestureDetector(this,new GestureDetector.SimpleOnGestureListener(){
   @Override public boolean onDown(android.view.MotionEvent e){return true;}
   @Override public boolean onSingleTapConfirmed(android.view.MotionEvent e){return video.performClick();}
   @Override public boolean onDoubleTap(android.view.MotionEvent e){if(!locked&&player!=null){jump(e.getX()<root.getWidth()/2f?-10000:10000);}return true;}
  });
  video.setOnTouchListener((v,e)->{if(e.getActionMasked()==MotionEvent.ACTION_DOWN){downX=e.getX();downY=e.getY();startVolume=audio==null?0:audio.getStreamVolume(AudioManager.STREAM_MUSIC);startBrightness=getWindow().getAttributes().screenBrightness;if(startBrightness<0)startBrightness=.5f;}
   if(e.getActionMasked()==MotionEvent.ACTION_MOVE&&!locked&&Math.abs(e.getY()-downY)>dp(25)&&Math.abs(e.getY()-downY)>Math.abs(e.getX()-downX)*1.5f){float delta=(downY-e.getY())/Math.max(1,root.getHeight());if(downX<root.getWidth()/2f){float brightness=Math.max(.02f,Math.min(1,startBrightness+delta));WindowManager.LayoutParams p=getWindow().getAttributes();p.screenBrightness=brightness;getWindow().setAttributes(p);}else if(audio!=null){int max=audio.getStreamMaxVolume(AudioManager.STREAM_MUSIC);audio.setStreamVolume(AudioManager.STREAM_MUSIC,Math.max(0,Math.min(max,startVolume+Math.round(delta*max))),0);}return true;}
   return gestures.onTouchEvent(e);});
  controls=new LinearLayout(this);controls.setOrientation(LinearLayout.VERTICAL);controls.setPadding(dp(16),dp(10),dp(16),dp(10));controls.setBackground(new GradientDrawable(GradientDrawable.Orientation.TOP_BOTTOM,new int[]{0xd50d0b16,0,0xe80d0b16}));root.addView(controls,new FrameLayout.LayoutParams(-1,-1));
  LinearLayout top = line();
  top.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
  Button back = button("‹", this::finish);
  back.setContentDescription("بازگشت");
  back.setTextSize(24);
  top.addView(back, new LinearLayout.LayoutParams(dp(48), dp(44)));
  title = text("", 16);
  title.setTypeface(null, Typeface.BOLD);
  title.setSingleLine(true);
  title.setEllipsize(TextUtils.TruncateAt.END);
  title.setGravity(Gravity.START | Gravity.CENTER_VERTICAL);
  title.setTextDirection(View.TEXT_DIRECTION_RTL);
  title.setPadding(dp(12), 0, dp(12), 0);
  top.addView(title, new LinearLayout.LayoutParams(0, dp(44), 1));
  top.addView(button("تنظیمات", this::settings), new LinearLayout.LayoutParams(-2, dp(44)));
  controls.addView(top);

  controls.addView(new Space(this), new LinearLayout.LayoutParams(1, 0, 1));
  LinearLayout middle = line();
  middle.setGravity(Gravity.CENTER);
  addPlayerControl(middle, button("قبلی", () -> open(index - 1)), 58, 44);
  addPlayerControl(middle, button("۱۰−", () -> jump(-10000)), 52, 44);
  play = button("▶", () -> {
   if (player != null && !adPause) {
    if (player.isPlaying()) player.pause();
    else player.play();
   }
  });
  play.setContentDescription("پخش");
  play.setTextSize(27);
  play.setTextColor(SerialUi.BACKGROUND);
  play.setBackground(SerialUi.control(this, SerialUi.LAVENDER, 32));
  addPlayerControl(middle, play, 62, 62);
  addPlayerControl(middle, button("۱۰+", () -> jump(10000)), 52, 44);
  addPlayerControl(middle, button("بعدی", () -> open(index + 1)), 58, 44);
  controls.addView(middle);
  controls.addView(new Space(this), new LinearLayout.LayoutParams(1, 0, 1));

  intro = button("رد کردن تیتراژ", () -> {
   if (player != null) player.seekTo(episodes.get(index).optLong("intro_end") * 1000);
  });
  intro.setVisibility(View.GONE);
  LinearLayout.LayoutParams introParams = new LinearLayout.LayoutParams(-2, dp(44));
  introParams.gravity = Gravity.END;
  controls.addView(intro, introParams);

  bar = line();
  bar.setLayoutDirection(View.LAYOUT_DIRECTION_LTR);
  clock = text("00:00", 12);
  clock.setPadding(dp(10), 0, dp(4), 0);
  bar.addView(clock);
  seek = new SeekBar(this);
  seek.setMax(1000);
  seek.setContentDescription("موقعیت پخش");
  seek.setProgressTintList(ColorStateList.valueOf(SerialUi.LAVENDER));
  seek.setThumbTintList(ColorStateList.valueOf(SerialUi.LAVENDER));
  bar.addView(seek, new LinearLayout.LayoutParams(0, dp(36), 1));
  controls.addView(bar);
  seek.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener(){public void onStartTrackingTouch(SeekBar s){dragging=true;handler.removeCallbacks(hide);}public void onProgressChanged(SeekBar s,int p,boolean from){if(from&&player!=null&&player.getDuration()>0)clock.setText(getString(R.string.playback_clock, format(player.getDuration()*p/1000), format(player.getDuration())));}public void onStopTrackingTouch(SeekBar s){if(player!=null&&player.getDuration()>0)player.seekTo(player.getDuration()*s.getProgress()/1000);dragging=false;scheduleHide();}});
  HorizontalScrollView scroll = new HorizontalScrollView(this);
  scroll.setHorizontalScrollBarEnabled(false);
  scroll.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
  LinearLayout tools = line();
  addPlayerControl(tools, button("قسمت‌ها", this::chooseEpisode), -2, 44);
  addPlayerControl(tools, button("کیفیت", this::quality), -2, 44);
  addPlayerControl(tools, button("زیرنویس", () -> tracks(C.TRACK_TYPE_TEXT, "زیرنویس")), -2, 44);
  addPlayerControl(tools, button("صدا", () -> tracks(C.TRACK_TYPE_AUDIO, "زبان صدا")), -2, 44);
  addPlayerControl(tools, button("سرعت", this::speed), -2, 44);
  addPlayerControl(tools, button("اندازه تصویر", this::resize), -2, 44);
  scroll.addView(tools);
  controls.addView(scroll);

  lock = button("قفل", () -> {
   locked = !locked;
   lock.setText(locked ? "باز کردن قفل" : "قفل");
   show(true);
  });
  FrameLayout.LayoutParams lockParams = new FrameLayout.LayoutParams(-2, dp(44),
    Gravity.CENTER_VERTICAL | Gravity.END);
  lockParams.setMarginEnd(dp(16));
  root.addView(lock, lockParams);

  message = text("", 14);
  message.setPadding(dp(16), dp(9), dp(16), dp(9));
  message.setVisibility(View.GONE);
  message.setBackground(SerialUi.control(this, 0xee211c33, 16));
  FrameLayout.LayoutParams messageParams = new FrameLayout.LayoutParams(-2, -2,
    Gravity.TOP | Gravity.CENTER_HORIZONTAL);
  messageParams.topMargin = dp(58);
  messageParams.leftMargin = dp(18);
  messageParams.rightMargin = dp(18);
  root.addView(message, messageParams);
  message.setOnClickListener(v -> {
   if (player != null && player.getPlayerError() != null) {
    sourceIndex = 0;
    prepare(resumeMs);
   }
  });
 }

 private void addPlayerControl(LinearLayout row, Button button, int width, int height) {
  LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(
    width < 0 ? width : dp(width), dp(height));
  params.setMarginEnd(dp(6));
  row.addView(button, params);
 }

 private void showPlaybackError(PlaybackException error) {
  boolean refused = error.getCause() instanceof HttpDataSource.InvalidResponseCodeException response
    && (response.responseCode == 403 || response.responseCode == 451);
  String detail = SerialUi.vpnActive(this) ? getString(R.string.vpn_warning)
    : refused ? "سرویس ویدیو پخش را رد کرد. اگر VPN روشن است، آن را خاموش کنید."
    : "پخش ویدیو ممکن نیست.";
  message.setText(detail + "\n" + getString(R.string.playback_retry));
  message.setVisibility(View.VISIBLE);
  show(true);
 }

 void show(boolean v){visible=v;controls.setVisibility(v&&!locked?View.VISIBLE:View.GONE);lock.setVisibility(v||locked?View.VISIBLE:View.GONE);if(v)scheduleHide();}
 void scheduleHide(){handler.removeCallbacks(hide);if(!locked&&visible)handler.postDelayed(hide,3500);}
 void startEpisode(long pos){offered=pos>0;adFree=false;midDone=false;playedForAds=0;adPause=!offered&&ads!=null&&ads.ready(true);if(!adPause)offered=true;completed=false;watchMs=0;lastPosition=-1;lastTick=0;JSONObject e=episodes.get(index);stats.begin(e.optLong("id"));title.setText(getString(R.string.playback_title, e.optInt("season",1), Catalog.label(e)));selectedQuality="auto";sources();prepare(pos);if(adPause&&hasWindowFocus())offerReward();}
 void sources(){JSONObject e=episodes.get(index);urls.clear();JSONObject q=e.optJSONObject("qualities");String u=q!=null&&!selectedQuality.equals("auto")?q.optString(selectedQuality):e.optString("url");add(u);add(e.optString("url"));add(e.optString("backup"));sourceIndex=0;}
 void add(String s){if(Catalog.https(s)&&!urls.contains(s))urls.add(s);}
 void prepare(long pos){if(player==null||urls.isEmpty())return;String url=urls.get(sourceIndex);MediaItem.Builder item=new MediaItem.Builder().setUri(url);if(Uri.parse(url).getPath()!=null&&Uri.parse(url).getPath().endsWith(".m3u8"))item.setMimeType(MimeTypes.APPLICATION_M3U8);
  String sub=episodes.get(index).optString("subtitle");if(Catalog.https(sub)){String path=Uri.parse(sub).getPath();String mime=path!=null&&path.toLowerCase(Locale.ROOT).endsWith(".srt")?MimeTypes.APPLICATION_SUBRIP:MimeTypes.TEXT_VTT;item.setSubtitleConfigurations(Collections.singletonList(new MediaItem.SubtitleConfiguration.Builder(Uri.parse(sub)).setMimeType(mime).setLanguage("fa").build()));}
  player.setMediaItem(item.build(),Math.max(0,pos));player.setPlaybackSpeed(speed);player.prepare();if(!adPause)player.play();else player.pause();scheduleHide();}
 void open(int i){if(player==null||adPause||i<0||i>=episodes.size())return;persist();sendStats(completed);index=i;resumeMs=Catalog.pos(this,episodes.get(i).optLong("id"));startEpisode(resumeMs);show(true);}
 void offerReward(){
  if(offered||!adPause||player==null||isFinishing()||!foreground||!hasWindowFocus())return;offered=true;
  if(ads==null||!ads.ready(true)||!ads.ready(false)){finishAd(false);return;}
  adDialog=new AlertDialog.Builder(this).setTitle("تبلیغ جایزه‌دار").setMessage("با تماشای کامل تبلیغ، این قسمت بدون تبلیغ میان‌پخش خواهد بود. یا مستقیماً تماشا کنید.")
   .setPositiveButton("تماشای تبلیغ", (d,n)->{adDialog=null;handler.post(()->showAdWhenFocused(true));})
   .setNegativeButton("شروع پخش",(d,n)->{adDialog=null;finishAd(false);})
   .setOnCancelListener(d->{adDialog=null;finishAd(false);}).create();adDialog.show();
 }
 void midroll(){
  if(midDone||adPause||ads==null)return;midDone=true;if(!ads.ready(false)||!foreground||!hasWindowFocus())return;
  adPause=true;player.pause();persist();showAdWhenFocused(false);
 }
 void showAdWhenFocused(boolean reward){
  if(isFinishing()||isDestroyed()){return;}
  if(!foreground||!hasWindowFocus()){handler.postDelayed(()->{if(adPause&&!isFinishing()&&!isDestroyed()){if(foreground&&hasWindowFocus())showAdWhenFocused(reward);else finishAd(false);}},300);return;}
  if(ads==null||!ads.show(reward,this::finishAd))finishAd(false);
 }
 void finishAd(boolean earned){if(earned)adFree=true;adPause=false;continueAfterAd=true;resumeAfterAd();}
 void resumeAfterAd(){if(continueAfterAd&&foreground&&hasWindowFocus()&&player!=null){continueAfterAd=false;player.play();scheduleHide();}}
 void persist(){if(player!=null&&index>=0)Catalog.save(this,episodes.get(index).optLong("id"),completed?0:player.getCurrentPosition(),completed);}
 void sendStats(boolean end){if(stats!=null&&index>=0){stats.report(watchMs,end);watchMs=0;}}
 void jump(long delta){if(player==null)return;long dur=player.getDuration(),p=Math.max(0,player.getCurrentPosition()+delta);player.seekTo(dur>0?Math.min(dur,p):p);}
 void chooseEpisode(){String[] a=new String[episodes.size()];for(int i=0;i<a.length;i++){JSONObject e=episodes.get(i);a[i]="فصل "+e.optInt("season",1)+" - "+Catalog.label(e);}new AlertDialog.Builder(this).setTitle("قسمت‌ها").setSingleChoiceItems(a,index,(d,n)->{d.dismiss();open(n);}).setNegativeButton("بستن",null).show();}
 static int qualityRank(String key){switch(key){case "1080hq":return 1081;case "bluray":return 10000;default:try{return Integer.parseInt(key);}catch(NumberFormatException e){return Integer.MAX_VALUE;}}}
 static String qualityLabel(String key){switch(key){case "1080hq":return "1080p HQ";case "bluray":return "BluRay";default:return key.matches("[0-9]+")?key+"p":key;}}
 void quality(){JSONObject q=episodes.get(index).optJSONObject("qualities");ArrayList<String> keys=new ArrayList<>();keys.add("auto");if(q!=null){ArrayList<String> extra=new ArrayList<>();Iterator<String> it=q.keys();while(it.hasNext()){String k=it.next();if(Catalog.https(q.optString(k)))extra.add(k);}Collections.sort(extra,(a,b)->{int order=Integer.compare(qualityRank(a),qualityRank(b));return order!=0?order:a.compareTo(b);});keys.addAll(extra);}String[] labels=new String[keys.size()];for(int i=0;i<labels.length;i++)labels[i]=i==0?"خودکار / اصلی":qualityLabel(keys.get(i));new AlertDialog.Builder(this).setTitle("کیفیت").setSingleChoiceItems(labels,keys.indexOf(selectedQuality),(d,n)->{d.dismiss();if(player==null)return;long p=player.getCurrentPosition();selectedQuality=keys.get(n);sources();prepare(p);}).setNegativeButton("بستن",null).show();}
 void tracks(int type,String heading){if(player==null)return;ArrayList<TrackSelectionOverride> overrides=new ArrayList<>();ArrayList<String> labels=new ArrayList<>();labels.add(type==C.TRACK_TYPE_TEXT?"خاموش":"خودکار");overrides.add(null);for(Tracks.Group g:player.getCurrentTracks().getGroups()){if(g.getType()!=type)continue;for(int i=0;i<g.length;i++){if(!g.isTrackSupported(i))continue;Format f=g.getTrackFormat(i);labels.add(f.label!=null?f.label:f.language!=null?f.language:heading+" "+(labels.size()));overrides.add(new TrackSelectionOverride(g.getMediaTrackGroup(),i));}}new AlertDialog.Builder(this).setTitle(heading).setItems(labels.toArray(new String[0]),(d,n)->{if(player==null)return;TrackSelectionParameters.Builder b=player.getTrackSelectionParameters().buildUpon().clearOverridesOfType(type).setTrackTypeDisabled(type,n==0&&type==C.TRACK_TYPE_TEXT);if(n>0)b.addOverride(overrides.get(n));player.setTrackSelectionParameters(b.build());}).show();}
 void speed(){float[] values={.5f,.75f,1f,1.25f,1.5f,2f};String[] labels={"0.5x","0.75x","1x","1.25x","1.5x","2x"};new AlertDialog.Builder(this).setTitle("سرعت پخش").setItems(labels,(d,n)->{speed=values[n];if(player!=null)player.setPlaybackSpeed(speed);}).show();}
 void resize(){int[] modes={AspectRatioFrameLayout.RESIZE_MODE_FIT,AspectRatioFrameLayout.RESIZE_MODE_ZOOM,AspectRatioFrameLayout.RESIZE_MODE_FILL};ratio=(ratio+1)%modes.length;video.setResizeMode(modes[ratio]);}
 void settings(){new AlertDialog.Builder(this).setTitle("تنظیمات پخش").setItems(new String[]{"کیفیت تصویر","زیرنویس","زبان صدا","سرعت پخش","اندازه تصویر","اندازه زیرنویس"},(d,n)->{switch(n){case 0:quality();break;case 1:tracks(C.TRACK_TYPE_TEXT,"زیرنویس");break;case 2:tracks(C.TRACK_TYPE_AUDIO,"زبان صدا");break;case 3:speed();break;case 4:resize();break;case 5:new AlertDialog.Builder(this).setTitle("اندازه زیرنویس").setItems(new String[]{"کوچک","معمولی","بزرگ"},(x,k)->{if(video.getSubtitleView()!=null)video.getSubtitleView().setFractionalTextSize(new float[]{.04f,.055f,.075f}[k]);}).show();break;}}).show();}
 static String format(long ms){if(ms<0)return "--:--";long s=ms/1000;return s>=3600?String.format(Locale.ROOT,"%d:%02d:%02d",s/3600,(s/60)%60,s%60):String.format(Locale.ROOT,"%02d:%02d",s/60,s%60);}
}
