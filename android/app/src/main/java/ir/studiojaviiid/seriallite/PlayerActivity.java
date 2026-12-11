package ir.studiojaviiid.seriallite;

import android.app.*;
import android.content.*;
import android.media.AudioManager;
import android.net.Uri;
import android.os.*;
import android.view.*;
import android.widget.*;
import androidx.media3.common.*;
import androidx.media3.exoplayer.ExoPlayer;
import androidx.media3.ui.PlayerView;
import androidx.media3.ui.AspectRatioFrameLayout;
import androidx.media3.ui.CaptionStyleCompat;
import org.json.*;
import java.util.*;

@androidx.annotation.OptIn(markerClass = androidx.media3.common.util.UnstableApi.class)
public final class PlayerActivity extends Activity {
 private ExoPlayer player;
 private androidx.media3.exoplayer.ima.ImaAdsLoader vastLoader;
 private String pendingVast = "";
 private int vastSequence;
 private PlayerView video;
 private FrameLayout root;
 private LinearLayout controls,bar;
 private TextView title,clock,message;
 private Button play,lock,intro;
 private boolean playIconPaused;
 private static final int PLAYER_ACCENT = 0xffffa43a;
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
   long pos=Math.max(0,player.getContentPosition()),dur=player.getContentDuration(),now=SystemClock.elapsedRealtime();
   if(player.isPlaying()&&!player.isPlayingAd()&&lastTick>0&&lastPosition>=0&&pos>lastPosition&&pos-lastPosition<5000){long delta=Math.min(2000,now-lastTick);watchMs+=delta;playedForAds+=delta;}
   if(player.isPlaying()&&!player.isPlayingAd()&&!adPause&&!midDone&&!adFree&&ads!=null
       &&dur>0&&pos>=dur*ads.midpoint()/100&&pos<dur*9/10) {
    if(vastLoader!=null&&playedForAds>0) {
     String midVast=ads.vastUrl(true);
     if(!midVast.isEmpty()) {
      midDone=true;
      pendingVast=midVast;
      lastTick=0;
      prepare(pos);
     }
    }
    if(!midDone&&dur>=600000&&playedForAds>=120000)midroll();
   }
   lastTick=now;lastPosition=pos;
   seek.setEnabled(!player.isPlayingAd());
   if(!dragging){seek.setProgress(dur>0?(int)Math.min(1000,pos*1000/dur):0);seek.setSecondaryProgress(dur>0?(int)Math.min(1000,player.getBufferedPosition()*1000/dur):0);}
   clock.setText(getString(R.string.playback_clock, format(pos), format(dur)));
   if (playIconPaused != player.isPlaying()) {
    playIconPaused = player.isPlaying();
    setControlIcon(play, playIconPaused ? "pause" : "play", 0xff24170c, 28);
    play.setContentDescription(playIconPaused ? "مکث" : "پخش");
   }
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
  String requestedQuality = b == null ? getIntent().getStringExtra("quality") : b.getString("quality");
  selectedQuality = availableQualities(episodes.get(index)).contains(requestedQuality) ? requestedQuality : "auto";
  build();resumeMs=b==null?Catalog.pos(this,episodes.get(index).optLong("id")):b.getLong("position",0);
 }
 @Override protected void onStart(){super.onStart();if(index<0)return;active=true;if(player!=null){handler.post(tick);return;}player=buildPlayer();video.setPlayer(player);player.addListener(new Player.Listener(){
  @Override public void onPlaybackStateChanged(int state){if(player==null)return;if(state==Player.STATE_ENDED){completed=true;persist();sendStats(true);if(index+1<episodes.size())openEpisode(index+1, selectedQuality);else{show(true);playbackNotice("پایان سریال", false);}}else if(state==Player.STATE_READY){message.setVisibility(View.GONE);scheduleHide();}else if(state==Player.STATE_BUFFERING){playbackNotice("در حال دریافت ویدیو…", false);}}
  @Override public void onPlayerError(PlaybackException error){if(player==null)return;resumeMs=Math.max(0,player.getContentPosition());stats.error();if(sourceIndex+1<urls.size()){sourceIndex++;stats.fallback();prepare(resumeMs);}else{playbackNotice("لطفاً vpn خود را خاموش کنید\nبرای تلاش دوباره لمس کنید", true);show(true);}}
 });if(stats==null)stats=new PlaybackStats(this);startEpisode(resumeMs);handler.post(tick);}
 private ExoPlayer buildPlayer() {
  ExoPlayer.Builder builder = new ExoPlayer.Builder(this);
  if (ads == null || !ads.hasVast()) return builder.build();
  vastLoader = new androidx.media3.exoplayer.ima.ImaAdsLoader.Builder(this)
      .setPlayAdBeforeStartPosition(true).setVastLoadTimeoutMs(5000).setMediaLoadTimeoutMs(5000).build();
  androidx.media3.exoplayer.source.DefaultMediaSourceFactory factory =
      new androidx.media3.exoplayer.source.DefaultMediaSourceFactory(this);
  factory.setLocalAdInsertionComponents(config -> vastLoader, video);
  ExoPlayer result = builder.setMediaSourceFactory(factory).build();
  vastLoader.setPlayer(result);
  return result;
 }

 private void releasePlayer() {
  video.setPlayer(null);
  if (vastLoader != null) vastLoader.setPlayer(null);
  player.release();
  player = null;
  if (vastLoader != null) {
   vastLoader.release();
   vastLoader = null;
  }
 }

 @Override protected void onStop(){active=false;handler.removeCallbacksAndMessages(null);if(player!=null&&adPause){player.pause();persist();sendStats(false);super.onStop();return;}if(player!=null){resumeMs=player.getContentPosition();persist();sendStats(false);releasePlayer();}super.onStop();}
 @Override protected void onDestroy(){if(adDialog!=null)adDialog.dismiss();if(ads!=null)ads.close();if(player!=null){releasePlayer();}if(stats!=null)stats.close();super.onDestroy();}
 @Override protected void onResume(){super.onResume();foreground=true;resumeAfterAd();}
 @Override protected void onPause(){foreground=false;if(player!=null&&adPause)player.pause();super.onPause();}
 @Override protected void onSaveInstanceState(Bundle out){super.onSaveInstanceState(out);out.putInt("episode",index);out.putString("quality",selectedQuality);out.putLong("position",player!=null?player.getContentPosition():resumeMs);}
 void immersive(){getWindow().getDecorView().setSystemUiVisibility(5894|View.SYSTEM_UI_FLAG_LAYOUT_STABLE|View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN|View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION);}
 @Override public void onWindowFocusChanged(boolean f){super.onWindowFocusChanged(f);if(f){immersive();resumeAfterAd();if(!offered&&player!=null)offerReward();}}
 TextView text(String s,int size){TextView v=new TextView(this);v.setTextColor(0xffffffff);v.setTextSize(size);v.setText(s);v.setGravity(Gravity.CENTER);return v;}
 Button button(String s,Runnable r){Button b=new Button(this);b.setText(s);b.setTextColor(0xffffffff);b.setAllCaps(false);b.setTextSize(13);b.setMinWidth(0);b.setMinimumWidth(0);b.setPadding(dp(12),0,dp(12),0);b.setMinHeight(dp(48));b.setMinimumHeight(dp(48));b.setBackground(playerButtonBackground(0xd52b2631, 24));b.setOnClickListener(v->{r.run();scheduleHide();});return b;}
 private android.graphics.drawable.GradientDrawable surface(int color, int radius) {
  android.graphics.drawable.GradientDrawable background = new android.graphics.drawable.GradientDrawable();
  background.setColor(color);
  background.setCornerRadius(dp(radius));
  return background;
 }

 private android.graphics.drawable.RippleDrawable playerButtonBackground(int color, int radius) {
  return new android.graphics.drawable.RippleDrawable(
      android.content.res.ColorStateList.valueOf(0x44ffffff), surface(color, radius), null);
 }

 private LinearLayout.LayoutParams controlSize(int size) {
  return new LinearLayout.LayoutParams(dp(size), dp(size));
 }

 private Button iconControl(String icon, String label, Runnable action) {
  Button control = button("", action);
  control.setPadding(0, 0, 0, 0);
  control.setContentDescription(label);
  control.setBackground(playerButtonBackground(0x9e26232a, 28));
  setControlIcon(control, icon, 0xffffffff, 22);
  return control;
 }

 private void setControlIcon(Button button, String icon, int color, int size) {
  android.graphics.drawable.Drawable graphic = new android.graphics.drawable.Drawable() {
   private final android.graphics.Paint ink = new android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG);

   @Override public void draw(android.graphics.Canvas canvas) {
    canvas.save();
    canvas.translate(getBounds().left, getBounds().top);
    canvas.scale(getBounds().width() / 24f, getBounds().height() / 24f);
    ink.setColor(color);
    ink.setStyle(android.graphics.Paint.Style.STROKE);
    ink.setStrokeWidth(1.7f);
    ink.setStrokeCap(android.graphics.Paint.Cap.ROUND);
    ink.setStrokeJoin(android.graphics.Paint.Join.ROUND);
    switch (icon) {
     case "back":
      canvas.drawLine(18, 12, 6, 12, ink);
      canvas.drawLine(12, 6, 6, 12, ink);
      canvas.drawLine(6, 12, 12, 18, ink);
      break;
     case "menu":
      ink.setStyle(android.graphics.Paint.Style.FILL);
      for (int x = 5; x <= 19; x += 7) canvas.drawCircle(x, 12, 1.7f, ink);
      break;
     case "play":
      android.graphics.Path triangle = new android.graphics.Path();
      triangle.moveTo(8, 4);
      triangle.lineTo(20, 12);
      triangle.lineTo(8, 20);
      triangle.close();
      ink.setStyle(android.graphics.Paint.Style.FILL);
      canvas.drawPath(triangle, ink);
      break;
     case "pause":
      ink.setStyle(android.graphics.Paint.Style.FILL);
      canvas.drawRoundRect(6, 5, 10, 19, 1, 1, ink);
      canvas.drawRoundRect(14, 5, 18, 19, 1, 1, ink);
      break;
     case "rewind":
     case "forward":
      canvas.save();
      if ("forward".equals(icon)) canvas.scale(-1, 1, 12, 12);
      canvas.drawArc(4, 4, 20, 20, -135, 305, false, ink);
      canvas.drawLine(5, 6, 5, 2, ink);
      canvas.drawLine(5, 6, 9, 6, ink);
      canvas.restore();
      ink.setStyle(android.graphics.Paint.Style.FILL);
      ink.setTextSize(8);
      ink.setTextAlign(android.graphics.Paint.Align.CENTER);
      canvas.drawText("10", 12, 15, ink);
      break;
     case "episodes":
      for (int y = 6; y <= 18; y += 6) {
       canvas.drawCircle(5, y, 0.6f, ink);
       canvas.drawLine(9, y, 20, y, ink);
      }
      break;
     case "captions":
      canvas.drawRoundRect(3, 5, 21, 19, 2, 2, ink);
      canvas.drawLine(6, 12, 11, 12, ink);
      canvas.drawLine(14, 12, 18, 12, ink);
      canvas.drawLine(6, 15, 18, 15, ink);
      break;
     case "fit":
      canvas.drawRect(3, 6, 21, 18, ink);
      canvas.drawRect(7, 9, 17, 15, ink);
      break;
     case "lock":
     case "unlock":
      canvas.drawRoundRect(5, 10, 19, 20, 2, 2, ink);
      if ("lock".equals(icon)) canvas.drawArc(8, 3, 16, 13, 180, 180, false, ink);
      else canvas.drawArc(11, 3, 19, 13, 180, 180, false, ink);
      canvas.drawCircle(12, 15, 0.7f, ink);
      break;
    }
    canvas.restore();
   }
   @Override public void setAlpha(int alpha) {}
   @Override public void setColorFilter(android.graphics.ColorFilter filter) {}
   @Override public int getOpacity() { return android.graphics.PixelFormat.TRANSLUCENT; }
  };
  graphic.setBounds(0, 0, dp(size), dp(size));
  int buttonHeight = "play".equals(icon) || "pause".equals(icon) ? 72 :
      ("rewind".equals(icon) || "forward".equals(icon) ? 54 : 48);
  int padding = dp((buttonHeight - size) / 2f);
  button.setPadding(0, padding, 0, padding);
  button.setCompoundDrawables(null, graphic, null, null);
 }

 private void playbackNotice(String label, boolean retry) {
  message.setText(label);
  message.setClickable(retry);
  message.setFocusable(retry);
  message.setBackground(surface(retry ? 0xff613729 : 0xec25222b, 16));
  message.setVisibility(View.VISIBLE);
 }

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
  controls=new LinearLayout(this);controls.setOrientation(LinearLayout.VERTICAL);controls.setPadding(dp(16),dp(10),dp(16),dp(10));
  controls.setBackground(new android.graphics.drawable.GradientDrawable(
      android.graphics.drawable.GradientDrawable.Orientation.TOP_BOTTOM,
      new int[]{0xdb09080e, 0x0009080e, 0x0009080e, 0xeb09080e}));
  root.addView(controls,new FrameLayout.LayoutParams(-1,-1));
  LinearLayout top = line();
  top.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
  top.addView(iconControl("back", "بازگشت", this::finish), controlSize(48));
  title = text("", 16);
  title.setGravity(Gravity.RIGHT | Gravity.CENTER_VERTICAL);
  title.setTextDirection(View.TEXT_DIRECTION_RTL);
  title.setTypeface(android.graphics.Typeface.DEFAULT_BOLD);
  title.setMaxLines(2);
  title.setEllipsize(android.text.TextUtils.TruncateAt.END);
  title.setPadding(dp(12), 0, dp(12), 0);
  top.addView(title, new LinearLayout.LayoutParams(0, dp(48), 1));
  top.addView(iconControl("menu", "تنظیمات پخش", this::settings), controlSize(48));
  controls.addView(top);

  controls.addView(new Space(this), new LinearLayout.LayoutParams(1, 0, 1));
  LinearLayout middle = line();
  middle.setLayoutDirection(View.LAYOUT_DIRECTION_LTR);
  middle.setGravity(Gravity.CENTER);
  middle.addView(iconControl("rewind", "۱۰ ثانیه عقب", () -> jump(-10000)), controlSize(54));
  play = iconControl("play", "پخش", () -> {
   if (player == null || adPause) return;
   if (player.isPlaying()) player.pause();
   else player.play();
  });
  setControlIcon(play, "play", 0xff24170c, 28);
  play.setBackground(playerButtonBackground(PLAYER_ACCENT, 40));
  LinearLayout.LayoutParams playSize = controlSize(72);
  playSize.setMargins(dp(20), 0, dp(20), 0);
  middle.addView(play, playSize);
  middle.addView(iconControl("forward", "۱۰ ثانیه جلو", () -> jump(10000)), controlSize(54));
  controls.addView(middle);
  controls.addView(new Space(this),new LinearLayout.LayoutParams(1,0,1));
  intro=button("رد کردن تیتراژ",()->{if(player!=null)player.seekTo(episodes.get(index).optLong("intro_end")*1000);});intro.setVisibility(View.GONE);controls.addView(intro);
  bar=line();bar.setBackground(surface(0xe01a171f, 16));bar.setPadding(dp(12),0,dp(6),0);clock=text("00:00",12);clock.setTypeface(android.graphics.Typeface.MONOSPACE);bar.addView(clock);seek=new SeekBar(this);seek.setMax(1000);seek.setContentDescription("زمان پخش");seek.setProgressTintList(android.content.res.ColorStateList.valueOf(PLAYER_ACCENT));seek.setThumbTintList(android.content.res.ColorStateList.valueOf(PLAYER_ACCENT));bar.addView(seek,new LinearLayout.LayoutParams(0,dp(36),1));controls.addView(bar);
  seek.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener(){public void onStartTrackingTouch(SeekBar s){dragging=true;handler.removeCallbacks(hide);}public void onProgressChanged(SeekBar s,int p,boolean from){if(from&&player!=null&&player.getDuration()>0)clock.setText(getString(R.string.playback_clock, format(player.getDuration()*p/1000), format(player.getDuration())));}public void onStopTrackingTouch(SeekBar s){if(player!=null&&player.getDuration()>0)player.seekTo(player.getDuration()*s.getProgress()/1000);dragging=false;scheduleHide();}});
  LinearLayout shortcuts = line();
  shortcuts.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
  shortcuts.setPaddingRelative(0, 0, dp(54), 0);
  shortcuts.addView(iconControl("episodes", "فهرست قسمت‌ها", this::chooseEpisode), controlSize(48));
  shortcuts.addView(iconControl("captions", "زیرنویس", () -> tracks(C.TRACK_TYPE_TEXT, "زیرنویس")), controlSize(48));
  shortcuts.addView(iconControl("fit", "اندازه تصویر", this::resize), controlSize(48));
  shortcuts.addView(new Space(this), new LinearLayout.LayoutParams(0, 1, 1));
  if (episodes.size() > 1) {
   shortcuts.addView(button("قسمت قبل", () -> { if (index > 0) open(index - 1); }));
   shortcuts.addView(button("قسمت بعد", () -> { if (index + 1 < episodes.size()) open(index + 1); }));
  }
  controls.addView(shortcuts);

  lock = iconControl("lock", "قفل کنترل‌ها", () -> {
   locked = !locked;
   setControlIcon(lock, locked ? "unlock" : "lock", 0xffffffff, 22);
   lock.setContentDescription(locked ? "باز کردن قفل کنترل‌ها" : "قفل کنترل‌ها");
   show(true);
  });
  FrameLayout.LayoutParams lockPosition = new FrameLayout.LayoutParams(dp(48), dp(48), Gravity.BOTTOM | Gravity.LEFT);
  lockPosition.leftMargin = dp(16);
  lockPosition.bottomMargin = dp(10);
  root.addView(lock, lockPosition);
  message=text("",14);message.setPadding(dp(18),dp(12),dp(18),dp(12));message.setAccessibilityLiveRegion(View.ACCESSIBILITY_LIVE_REGION_POLITE);message.setVisibility(View.GONE);FrameLayout.LayoutParams mp=new FrameLayout.LayoutParams(-2,-2,Gravity.TOP|Gravity.CENTER_HORIZONTAL);mp.topMargin=dp(66);root.addView(message,mp);message.setOnClickListener(v->{if(player!=null){sourceIndex=0;prepare(resumeMs);}});message.setClickable(false);
 }
 void show(boolean v){visible=v;controls.setVisibility(v&&!locked?View.VISIBLE:View.GONE);lock.setVisibility(v||locked?View.VISIBLE:View.GONE);if(v)scheduleHide();}
 void scheduleHide(){handler.removeCallbacks(hide);if(!locked&&visible)handler.postDelayed(hide,3500);}
 void startEpisode(long pos){offered=pos>0;pendingVast=pos==0&&vastLoader!=null?ads.vastUrl(false):"";adFree=false;midDone=false;playedForAds=0;adPause=!offered&&pendingVast.isEmpty()&&ads!=null&&(ads.preReady()||ads.ready(true));if(!adPause)offered=true;completed=false;watchMs=0;lastPosition=-1;lastTick=0;JSONObject e=episodes.get(index);stats.begin(e.optLong("id"));title.setText(getString(R.string.playback_title, e.optInt("season",1), Catalog.label(e)));sources();prepare(pos);if(adPause&&hasWindowFocus())offerReward();}
 void sources(){JSONObject e=episodes.get(index);urls.clear();JSONObject q=e.optJSONObject("qualities");String u=q!=null&&!selectedQuality.equals("auto")?q.optString(selectedQuality):e.optString("url");add(u);add(e.optString("url"));add(e.optString("backup"));sourceIndex=0;}
 void add(String s){if(Catalog.https(s)&&!urls.contains(s))urls.add(s);}
 void prepare(long pos){if(player==null||urls.isEmpty())return;String url=urls.get(sourceIndex);MediaItem.Builder item=new MediaItem.Builder().setUri(url);if(Uri.parse(url).getPath()!=null&&Uri.parse(url).getPath().endsWith(".m3u8"))item.setMimeType(MimeTypes.APPLICATION_M3U8);
  String sub=episodes.get(index).optString("subtitle");if(Catalog.https(sub)){String path=Uri.parse(sub).getPath();String mime=path!=null&&path.toLowerCase(Locale.ROOT).endsWith(".srt")?MimeTypes.APPLICATION_SUBRIP:MimeTypes.TEXT_VTT;item.setSubtitleConfigurations(Collections.singletonList(new MediaItem.SubtitleConfiguration.Builder(Uri.parse(sub)).setMimeType(mime).setLanguage("fa").build()));}
  if (!pendingVast.isEmpty()) {
   item.setAdsConfiguration(new MediaItem.AdsConfiguration.Builder(Uri.parse(pendingVast))
       .setAdsId(++vastSequence).build());
   pendingVast = "";
  }
  player.setMediaItem(item.build(),Math.max(0,pos));player.setPlaybackSpeed(speed);player.prepare();if(!adPause)player.play();else player.pause();scheduleHide();}
 void open(int i) {
  if (player == null || player.isPlayingAd() || adPause || i < 0 || i >= episodes.size()) return;
  chooseInitialQuality(this, episodes.get(i), quality -> openEpisode(i, quality));
 }

 void openEpisode(int i, String quality) {
  if (player == null || player.isPlayingAd() || adPause || i < 0 || i >= episodes.size()) return;
  persist();
  sendStats(completed);
  index = i;
  JSONObject episode = episodes.get(i);
  selectedQuality = availableQualities(episode).contains(quality) ? quality : "auto";
  resumeMs = Catalog.pos(this, episode.optLong("id"));
  startEpisode(resumeMs);
  show(true);
 }
 void offerReward(){
  if(offered||!adPause||player==null||isFinishing()||!foreground||!hasWindowFocus())return;offered=true;
  if(ads!=null && ads.preReady()) {
   if(!ads.showPre(this::finishAd))finishAd(false);
   return;
  }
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
 void persist(){if(player!=null&&index>=0)Catalog.save(this,episodes.get(index).optLong("id"),completed?0:player.getContentPosition(),completed);}
 void sendStats(boolean end){if(stats!=null&&index>=0){stats.report(watchMs,end);watchMs=0;}}
 void jump(long delta){if(player==null||player.isPlayingAd())return;long dur=player.getDuration(),p=Math.max(0,player.getCurrentPosition()+delta);player.seekTo(dur>0?Math.min(dur,p):p);}
 void chooseEpisode(){String[] a=new String[episodes.size()];for(int i=0;i<a.length;i++){JSONObject e=episodes.get(i);a[i]="فصل "+e.optInt("season",1)+" - "+Catalog.label(e);}new AlertDialog.Builder(this).setTitle("قسمت‌ها").setSingleChoiceItems(a,index,(d,n)->{d.dismiss();open(n);}).setNegativeButton("بستن",null).show();}
 static int qualityRank(String key){switch(key){case "1080hq":return 1081;case "bluray":return 10000;default:try{return Integer.parseInt(key);}catch(NumberFormatException e){return Integer.MAX_VALUE;}}}
 static String qualityLabel(String key){switch(key){case "1080hq":return "1080p HQ";case "bluray":return "BluRay";default:return key.matches("[0-9]+")?key+"p":key;}}
 private static List<String> availableQualities(JSONObject episode) {
  List<String> keys = new ArrayList<>();
  JSONObject qualities = episode.optJSONObject("qualities");
  if (qualities == null) return keys;
  Iterator<String> iterator = qualities.keys();
  while (iterator.hasNext()) {
   String key = iterator.next();
   if (!"auto".equals(key) && Catalog.https(qualities.optString(key))) keys.add(key);
  }
  Collections.sort(keys, (left, right) -> {
   int order = Integer.compare(qualityRank(left), qualityRank(right));
   return order != 0 ? order : left.compareTo(right);
  });
  return keys;
 }

 interface QualitySelection {
  void select(String quality);
 }

 static void chooseInitialQuality(Activity activity, JSONObject episode, QualitySelection selection) {
  List<String> keys = availableQualities(episode);
  if (keys.isEmpty()) {
   selection.select("auto");
   return;
  }
  QualityDialog.show(activity, episode, keys, null, selection);
 }

 void quality() {
  JSONObject episode = episodes.get(index);
  List<String> keys = availableQualities(episode);
  keys.add(0, "auto");
  QualityDialog.show(this, episode, keys, selectedQuality, quality -> {
   if (player == null) return;
   long playbackPosition = player.getCurrentPosition();
   selectedQuality = quality;
   sources();
   prepare(playbackPosition);
  });
 }
 void tracks(int type,String heading){if(player==null)return;ArrayList<TrackSelectionOverride> overrides=new ArrayList<>();ArrayList<String> labels=new ArrayList<>();labels.add(type==C.TRACK_TYPE_TEXT?"خاموش":"خودکار");overrides.add(null);for(Tracks.Group g:player.getCurrentTracks().getGroups()){if(g.getType()!=type)continue;for(int i=0;i<g.length;i++){if(!g.isTrackSupported(i))continue;Format f=g.getTrackFormat(i);labels.add(f.label!=null?f.label:f.language!=null?f.language:heading+" "+(labels.size()));overrides.add(new TrackSelectionOverride(g.getMediaTrackGroup(),i));}}new AlertDialog.Builder(this).setTitle(heading).setItems(labels.toArray(new String[0]),(d,n)->{if(player==null)return;TrackSelectionParameters.Builder b=player.getTrackSelectionParameters().buildUpon().clearOverridesOfType(type).setTrackTypeDisabled(type,n==0&&type==C.TRACK_TYPE_TEXT);if(n>0)b.addOverride(overrides.get(n));player.setTrackSelectionParameters(b.build());}).show();}
 void speed(){float[] values={.5f,.75f,1f,1.25f,1.5f,2f};String[] labels={"0.5x","0.75x","1x","1.25x","1.5x","2x"};new AlertDialog.Builder(this).setTitle("سرعت پخش").setItems(labels,(d,n)->{speed=values[n];if(player!=null)player.setPlaybackSpeed(speed);}).show();}
 void resize(){int[] modes={AspectRatioFrameLayout.RESIZE_MODE_FIT,AspectRatioFrameLayout.RESIZE_MODE_ZOOM,AspectRatioFrameLayout.RESIZE_MODE_FILL};ratio=(ratio+1)%modes.length;video.setResizeMode(modes[ratio]);}
 void settings(){new AlertDialog.Builder(this).setTitle("تنظیمات پخش").setItems(new String[]{"کیفیت تصویر","زیرنویس","زبان صدا","سرعت پخش","اندازه تصویر","اندازه زیرنویس"},(d,n)->{switch(n){case 0:quality();break;case 1:tracks(C.TRACK_TYPE_TEXT,"زیرنویس");break;case 2:tracks(C.TRACK_TYPE_AUDIO,"زبان صدا");break;case 3:speed();break;case 4:resize();break;case 5:new AlertDialog.Builder(this).setTitle("اندازه زیرنویس").setItems(new String[]{"کوچک","معمولی","بزرگ"},(x,k)->{if(video.getSubtitleView()!=null)video.getSubtitleView().setFractionalTextSize(new float[]{.04f,.055f,.075f}[k]);}).show();break;}}).show();}
 static String format(long ms){if(ms<0)return "--:--";long s=ms/1000;return s>=3600?String.format(Locale.ROOT,"%d:%02d:%02d",s/3600,(s/60)%60,s%60):String.format(Locale.ROOT,"%02d:%02d",s/60,s%60);}
}
