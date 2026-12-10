package com.movieboxtv.app.ui.player;

import android.app.Activity;
import androidx.databinding.BaseObservable;
import androidx.databinding.Bindable;
import androidx.databinding.ObservableBoolean;

import android.media.MediaFormat;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.util.Log;
import android.view.View;
import android.widget.ImageView;
import android.widget.RelativeLayout;

import com.google.android.exoplayer2.C;
import com.google.android.exoplayer2.DefaultLoadControl;
import com.google.android.exoplayer2.ExoPlaybackException;
import com.google.android.exoplayer2.ExoPlayer;
import com.google.android.exoplayer2.ExoPlayerFactory;
import com.google.android.exoplayer2.Format;
import com.google.android.exoplayer2.LoadControl;
import com.google.android.exoplayer2.PlaybackParameters;
import com.google.android.exoplayer2.Player;
import com.google.android.exoplayer2.SimpleExoPlayer;
import com.google.android.exoplayer2.Timeline;
import com.google.android.exoplayer2.extractor.DefaultExtractorsFactory;
import com.google.android.exoplayer2.extractor.ExtractorsFactory;
import com.google.android.exoplayer2.source.MediaSource;
import com.google.android.exoplayer2.source.MergingMediaSource;
import com.google.android.exoplayer2.source.ProgressiveMediaSource;
import com.google.android.exoplayer2.source.SingleSampleMediaSource;
import com.google.android.exoplayer2.source.TrackGroupArray;
import com.google.android.exoplayer2.source.dash.DashMediaSource;
import com.google.android.exoplayer2.source.hls.HlsMediaSource;
import com.google.android.exoplayer2.trackselection.AdaptiveTrackSelection;
import com.google.android.exoplayer2.trackselection.DefaultTrackSelector;
import com.google.android.exoplayer2.trackselection.TrackSelection;
import com.google.android.exoplayer2.trackselection.TrackSelectionArray;
import com.google.android.exoplayer2.trackselection.TrackSelector;
import com.google.android.exoplayer2.ui.AspectRatioFrameLayout;
import com.google.android.exoplayer2.ui.SimpleExoPlayerView;
import com.google.android.exoplayer2.upstream.BandwidthMeter;
import com.google.android.exoplayer2.upstream.DataSource;
import com.google.android.exoplayer2.upstream.DefaultBandwidthMeter;
import com.google.android.exoplayer2.upstream.DefaultDataSourceFactory;
import com.google.android.exoplayer2.util.MimeTypes;
import com.google.android.exoplayer2.util.Util;
import com.google.android.gms.cast.MediaInfo;
import com.google.android.gms.cast.MediaLoadRequestData;
import com.google.android.gms.cast.MediaMetadata;
import com.google.android.gms.cast.MediaStatus;
import com.google.android.gms.cast.MediaTrack;
import com.google.android.gms.cast.framework.CastSession;
import com.google.android.gms.cast.framework.SessionManager;
import com.google.android.gms.cast.framework.media.RemoteMediaClient;
import com.google.android.gms.common.images.WebImage;

import com.movieboxtv.app.entity.Subtitle;

import com.movieboxtv.app.BR;
import com.movieboxtv.app.R;

import com.movieboxtv.app.ui.activities.PlayerActivity;

import java.util.ArrayList;
import java.util.List;

public class CustomPlayerViewModel extends BaseObservable implements ExoPlayer.EventListener {
    private ArrayList<Subtitle> subtitlesForCast= new ArrayList<>();

    private Activity mActivity;
    private String mUrl;
    private boolean regionAuthorized;
    private boolean regionForeground;
    private boolean regionChecking;
    private boolean regionPrepared;
    private boolean resumeChoicePending;
    private boolean resumeOnForeground = true;
    private androidx.appcompat.app.AlertDialog resumeDialog;
    private int regionGeneration;
    private long regionResumePosition;
    private long regionLastCheck;
    private android.net.Network regionNetwork;
    private androidx.appcompat.app.AlertDialog regionDialog;
    private final Handler regionHandler = new Handler(android.os.Looper.getMainLooper());
    private final Runnable regionMonitor = new Runnable() {
        @Override public void run() {
            if (!regionForeground || mExoPlayer == null) return;
            if (regionAuthorized && !regionChecking) {
                if (!java.util.Objects.equals(regionNetwork, currentRegionNetwork())) {
                    // Stop the old stream immediately; verify the new route before loading again.
                    boolean wasPlaying = mExoPlayer.getPlayWhenReady();
                    if (regionPrepared) {
                        regionResumePosition = Math.max(0L, mExoPlayer.getCurrentPosition());
                        savePlaybackPosition();
                    }
                    if (resumeDialog != null) { resumeDialog.dismiss(); resumeDialog = null; }
                    regionAuthorized = false;
                    regionPrepared = false;
                    mExoPlayer.setPlayWhenReady(false);
                    mExoPlayer.stop(true);
                    verifyRegion(wasPlaying);
                } else if (android.os.SystemClock.elapsedRealtime() - regionLastCheck >= 30000L) {
                    verifyRegion(false);
                }
            }
            regionHandler.postDelayed(this, 1000L);
        }
    };

    private android.net.Network currentRegionNetwork() {
        if (android.os.Build.VERSION.SDK_INT < 23) return null;
        try {
            android.net.ConnectivityManager cm = (android.net.ConnectivityManager)
                    mActivity.getSystemService(android.content.Context.CONNECTIVITY_SERVICE);
            return cm == null ? null : cm.getActiveNetwork();
        } catch (RuntimeException ignored) { return null; }
    }

    public void enterRegionForeground() {
        regionForeground = true;
        regionHandler.removeCallbacks(regionMonitor);
        if (!regionChecking && regionDialog == null && mExoPlayer != null) {
            // Foreground return always requires a fresh decision before playback.
            regionAuthorized = false;
            verifyRegion(resumeOnForeground || !regionPrepared);
        }
        regionHandler.postDelayed(regionMonitor, 1000L);
    }

    public void leaveRegionForeground() {
        regionForeground = false;
        regionGeneration++;
        regionChecking = false;
        regionHandler.removeCallbacks(regionMonitor);
        if (regionDialog != null) { regionDialog.dismiss(); regionDialog = null; }
        if (resumeDialog != null) { resumeDialog.dismiss(); resumeDialog = null; }
        if (mExoPlayer != null) {
            resumeOnForeground = !regionPrepared || mExoPlayer.getPlayWhenReady();
            pause();
        }
    }

    private void verifyRegion(boolean startPlayback) {
        if (regionChecking || !regionForeground || mExoPlayer == null) return;
        regionChecking = true;
        final int generation = ++regionGeneration;
        final android.net.Network network = currentRegionNetwork();
        com.movieboxtv.app.security.PlaybackRegion.check(mActivity, state -> {
            if (generation != regionGeneration || !regionForeground || mExoPlayer == null) return;
            regionChecking = false;
            if (!java.util.Objects.equals(network, currentRegionNetwork())) {
                suspendForRegion(com.movieboxtv.app.security.PlaybackRegion.State.UNKNOWN);
                return;
            }
            if (state != com.movieboxtv.app.security.PlaybackRegion.State.ALLOWED) {
                suspendForRegion(state);
                return;
            }
            regionAuthorized = true;
            regionLastCheck = android.os.SystemClock.elapsedRealtime();
            regionNetwork = network;
            if (!regionPrepared) {
                if (resumeChoicePending) showResumeChoice();
                else startAuthorizedPlayback(startPlayback);
            } else if (startPlayback) {
                mExoPlayer.setPlayWhenReady(true);
            }
        });
    }

    private void startAuthorizedPlayback(boolean startPlayback) {
        if (!regionAuthorized || !regionForeground || mExoPlayer == null || mActivity.isFinishing()) return;
        regionPrepared = true;
        preparePlayer(currentExternalSubtitle, regionResumePosition);
        mExoPlayer.setPlayWhenReady(startPlayback);
    }

    private void showResumeChoice() {
        if (resumeDialog != null || !regionForeground || !regionAuthorized || mActivity.isFinishing()) return;
        String time = ResumePolicy.formatPosition(regionResumePosition);
        resumeDialog = new androidx.appcompat.app.AlertDialog.Builder(mActivity)
                .setTitle("ادامه تماشا")
                .setMessage("قبلاً تا " + time + " تماشا کردید. ادامه می‌دهید؟")
                .setCancelable(false)
                .setPositiveButton("بله حتماً", (d,w) -> {
                    resumeDialog = null;
                    resumeChoicePending = false;
                    startAuthorizedPlayback(true);
                })
                .setNegativeButton("شروع از ابتدا", (d,w) -> {
                    resumeDialog = null;
                    resumeChoicePending = false;
                    regionResumePosition = 0L;
                    startAuthorizedPlayback(true);
                })
                .setNeutralButton("بازگشت", (d,w) -> mActivity.finish()).create();
        resumeDialog.show();
    }

    private void suspendForRegion(com.movieboxtv.app.security.PlaybackRegion.State state) {
        if (mExoPlayer == null) return;
        if (resumeDialog != null) { resumeDialog.dismiss(); resumeDialog = null; }
        regionGeneration++;
        regionChecking = false;
        if (regionPrepared) {
            regionResumePosition = Math.max(0L, mExoPlayer.getCurrentPosition());
            savePlaybackPosition();
        }
        regionAuthorized = false;
        regionPrepared = false;
        mExoPlayer.setPlayWhenReady(false);
        mExoPlayer.stop(true);
        isLoadingNow = false;
        notifyPropertyChanged(BR.loaidingNow);
        if (!regionForeground || regionDialog != null || mActivity.isFinishing()) return;
        regionDialog = new androidx.appcompat.app.AlertDialog.Builder(mActivity)
                .setTitle("محدودیت پخش")
                .setMessage(state == com.movieboxtv.app.security.PlaybackRegion.State.BLOCKED
                        ? com.movieboxtv.app.security.PlaybackRegion.MESSAGE
                        : "امکان بررسی موقعیت اینترنت وجود ندارد. اتصال اینترنت را بررسی کنید.")
                .setCancelable(false)
                .setPositiveButton("بررسی مجدد", (d,w) -> {
                    regionDialog = null;
                    verifyRegion(true);
                })
                .setNegativeButton("بازگشت", (d,w) -> mActivity.finish()).create();
        regionDialog.show();
    }
    private DefaultTrackSelector qualitySelector;
    private int qualityLimit = 0;
    private Subtitle currentExternalSubtitle;
    private long subtitleOffsetMs;
    private boolean subtitlesEnabled;
    private android.content.SharedPreferences resumePreferences;
    private String resumeKey;
    private boolean loadingComplete = false;
    private static final boolean SHOULD_AUTO_PLAY = true;
    private ObservableBoolean controlsVisible = new ObservableBoolean(true);
    private boolean mPausable = true;
    private boolean isInProgress = false;
    private boolean isLoadingNow = false;

    private CastSession mCastSession;
    private SessionManager mSessionManager;

    private SimpleExoPlayerView mSimpleExoPlayerView;
    public SimpleExoPlayer mExoPlayer;
    private ImageView ic_media_stop;
    private RelativeLayout payer_pause_play;
    private Boolean isLive = false;
    private String videoType;
    private String videoImage;
    private String videoTitle;
    private String videoSubTile;

    public CustomPlayerViewModel(Activity activity) {
        mActivity = activity;
    }

    public void onStart(SimpleExoPlayerView simpleExoPlayerView, Bundle bundle) {
        mSimpleExoPlayerView = simpleExoPlayerView;
        mUrl = bundle.getString("videoUrl");
        isLive = bundle.getBoolean("isLive");
        videoType = bundle.getString("videoType");
        videoTitle = bundle.getString("videoTitle");
        videoSubTile = bundle.getString("videoSubTile");
        videoImage = bundle.getString("videoImage");
        initPlayer();
        mSimpleExoPlayerView.setPlayer(mExoPlayer);

        resumePreferences = mActivity.getSharedPreferences("vod_resume_v1", android.content.Context.MODE_PRIVATE);
        String account = new com.movieboxtv.app.Provider.PrefManager(mActivity).getString("ID_USER");
        resumeKey = ResumePolicy.key(account, bundle.getString("videoKind"), bundle.getInt("videoId", 0), isLive);
        long resumePosition = resumeKey == null ? 0L : resumePreferences.getLong(resumeKey, 0L);
        updateCastSessionAndSessionManager();
        regionAuthorized = false;
        regionPrepared = false;
        regionResumePosition = Math.max(0L, resumePosition);
        resumeChoicePending = regionResumePosition >= ResumePolicy.MIN_POSITION_MS;

    }

    public void setPayerPausePlay(RelativeLayout payer_pause_play) {
            this.payer_pause_play =  payer_pause_play;
    }
    public void setMediaFull() {
        mSimpleExoPlayerView.setResizeMode(AspectRatioFrameLayout.RESIZE_MODE_FILL);
        mExoPlayer.setVideoScalingMode(C.VIDEO_SCALING_MODE_SCALE_TO_FIT_WITH_CROPPING);
    }
    public void setMediaNormal() {
        mSimpleExoPlayerView.setResizeMode(AspectRatioFrameLayout.RESIZE_MODE_FIT);
    }
    private void initPlayer() {
        // 1. Create a default TrackSelector
        Handler mainHandler = new Handler();
        BandwidthMeter bandwidthMeter = new DefaultBandwidthMeter();
        TrackSelection.Factory videoTrackSelectionFactory = new AdaptiveTrackSelection.Factory(bandwidthMeter);
        qualitySelector = new DefaultTrackSelector(videoTrackSelectionFactory);
        TrackSelector trackSelector = qualitySelector;

        // 2. Create a default LoadControl
        LoadControl loadControl = new DefaultLoadControl();

        // 3. Create the player
        mExoPlayer = ExoPlayerFactory.newSimpleInstance(mActivity,
                trackSelector, loadControl);
    }

    /** Adaptive quality ceiling, not a forced resolution. Single-quality sources can fall back. */
    public void setQualityLimit(int height) {
        if (qualitySelector == null) return;
        if (height != 0 && height != 360 && height != 480 && height != 720 && height != 1080 && height != 2160) return;
        DefaultTrackSelector.ParametersBuilder parameters = qualitySelector.buildUponParameters();
        if (height == 0) {
            parameters.clearVideoSizeConstraints();
        } else {
            parameters.setMaxVideoSize(Integer.MAX_VALUE, height);
        }
        parameters.setExceedVideoConstraintsIfNecessary(true);
        qualitySelector.setParameters(parameters);
        qualityLimit = height;
    }

    public void showAudioTracks() {
        if (qualitySelector == null || mExoPlayer == null || mActivity.isFinishing()) return;
        com.google.android.exoplayer2.trackselection.MappingTrackSelector.MappedTrackInfo info =
                qualitySelector.getCurrentMappedTrackInfo();
        if (info == null) {
            android.widget.Toast.makeText(mActivity, "ابتدا منتظر بارگذاری ویدئو بمانید", android.widget.Toast.LENGTH_SHORT).show();
            return;
        }
        for (int renderer = 0; renderer < info.getRendererCount(); renderer++) {
            if (info.getRendererType(renderer) != C.TRACK_TYPE_AUDIO) continue;
            final int audioRenderer = renderer;
            final TrackGroupArray groups = info.getTrackGroups(renderer);
            if (groups.length == 0) continue;
            ArrayList<String> names = new ArrayList<>();
            ArrayList<int[]> indices = new ArrayList<>();
            names.add("خودکار");
            indices.add(null);
            int selected = 0;
            DefaultTrackSelector.SelectionOverride override =
                    qualitySelector.getParameters().getSelectionOverride(renderer, groups);
            for (int g = 0; g < groups.length; g++) {
                com.google.android.exoplayer2.source.TrackGroup group = groups.get(g);
                for (int t = 0; t < group.length; t++) {
                    if (info.getTrackSupport(renderer, g, t) != com.google.android.exoplayer2.RendererCapabilities.FORMAT_HANDLED) continue;
                    Format format = group.getFormat(t);
                    String language = format.language;
                    String name = language == null || language.isEmpty() || "und".equals(language)
                            ? "صدای " + names.size()
                            : new java.util.Locale(language).getDisplayLanguage(new java.util.Locale("fa"));
                    if (format.channelCount > 0) name += " • " + format.channelCount + " کانال";
                    names.add(name);
                    indices.add(new int[]{g, t});
                    if (override != null && override.groupIndex == g && override.containsTrack(t)) selected = names.size() - 1;
                }
            }
            if (names.size() <= 1) continue;
            new androidx.appcompat.app.AlertDialog.Builder(mActivity)
                    .setTitle("انتخاب زبان و صدای فیلم")
                    .setSingleChoiceItems(names.toArray(new String[0]), selected, (dialog, which) -> {
                        if (qualitySelector != null && mExoPlayer != null &&
                                qualitySelector.getCurrentMappedTrackInfo() == info) {
                            DefaultTrackSelector.ParametersBuilder parameters = qualitySelector.buildUponParameters()
                                    .clearSelectionOverrides(audioRenderer);
                            if (which > 0) {
                                int[] track = indices.get(which);
                                parameters.setSelectionOverride(audioRenderer, groups,
                                        new DefaultTrackSelector.SelectionOverride(track[0], track[1]));
                            }
                            qualitySelector.setParameters(parameters);
                        }
                        dialog.dismiss();
                    }).setNegativeButton("بستن", null).show();
            return;
        }
        android.widget.Toast.makeText(mActivity, "صدای قابل انتخاب دیگری موجود نیست", android.widget.Toast.LENGTH_SHORT).show();
    }

    private Runnable playbackEndedListener;
    public void setPlaybackEndedListener(Runnable listener) { playbackEndedListener = listener; }

    public int getQualityLimit() {
        return qualityLimit;
    }

    public long getSubtitleOffsetMs() { return subtitleOffsetMs; }
    public boolean hasExternalSubtitle() { return currentExternalSubtitle != null; }

    public void setSubtitleEnabled(boolean enabled) {
        subtitlesEnabled = enabled;
        applyTextSelection(null, -1, -1, -1);
    }

    private void applyTextSelection(TrackGroupArray chosen, int renderer, int group, int track) {
        if (qualitySelector == null) return;
        DefaultTrackSelector.ParametersBuilder parameters = qualitySelector.buildUponParameters();
        for (int i = 0; mExoPlayer != null && i < mExoPlayer.getRendererCount(); i++) {
            if (mExoPlayer.getRendererType(i) == C.TRACK_TYPE_TEXT) {
                parameters.clearSelectionOverrides(i).setRendererDisabled(i, !subtitlesEnabled);
            }
        }
        if (chosen != null) parameters.setSelectionOverride(renderer, chosen,
                new DefaultTrackSelector.SelectionOverride(group, track));
        qualitySelector.setParameters(parameters);
    }

    public void selectExternalSubtitle(Subtitle subtitle) {
        if (mExoPlayer == null || subtitle == null) return;
        subtitleOffsetMs = 0;
        subtitlesEnabled = true;
        applyTextSelection(null, -1, -1, -1);
        if (regionPrepared && !resumeChoicePending) preparePlayer(subtitle, mExoPlayer.getCurrentPosition());
        else currentExternalSubtitle = subtitle;
    }

    public void setSubtitleOffsetMs(long offsetMs) {
        if (mExoPlayer == null || currentExternalSubtitle == null) return;
        subtitleOffsetMs = Math.max(-30000L, Math.min(30000L, offsetMs));
        if (regionPrepared && !resumeChoicePending) preparePlayer(currentExternalSubtitle, mExoPlayer.getCurrentPosition());
    }

    public void showTextTracks(Runnable onEnabled) {
        if (qualitySelector == null || mExoPlayer == null || mActivity.isFinishing()) return;
        com.google.android.exoplayer2.trackselection.MappingTrackSelector.MappedTrackInfo info =
                qualitySelector.getCurrentMappedTrackInfo();
        if (info == null) {
            android.widget.Toast.makeText(mActivity, "ابتدا منتظر بارگذاری ویدئو بمانید", android.widget.Toast.LENGTH_SHORT).show();
            return;
        }
        for (int renderer = 0; renderer < info.getRendererCount(); renderer++) {
            if (info.getRendererType(renderer) != C.TRACK_TYPE_TEXT) continue;
            final int textRenderer = renderer;
            final TrackGroupArray groups = info.getTrackGroups(renderer);
            ArrayList<String> names = new ArrayList<>();
            ArrayList<int[]> indices = new ArrayList<>();
            for (int g = 0; g < groups.length; g++) {
                com.google.android.exoplayer2.source.TrackGroup group = groups.get(g);
                for (int t = 0; t < group.length; t++) {
                    if (info.getTrackSupport(renderer, g, t) != com.google.android.exoplayer2.RendererCapabilities.FORMAT_HANDLED) continue;
                    Format format = group.getFormat(t);
                    String lang = format.language;
                    String label = lang == null || lang.isEmpty() || "und".equals(lang) ? "زیرنویس" :
                            new java.util.Locale(lang).getDisplayLanguage(new java.util.Locale("fa"));
                    names.add(label + " • " + (names.size() + 1));
                    indices.add(new int[]{g,t});
                }
            }
            if (names.isEmpty()) continue;
            new androidx.appcompat.app.AlertDialog.Builder(mActivity)
                    .setTitle("زیرنویس‌های جریان پخش")
                    .setItems(names.toArray(new String[0]), (dialog, which) -> {
                        if (mExoPlayer == null || qualitySelector.getCurrentMappedTrackInfo() != info) return;
                        int[] index = indices.get(which);
                        subtitlesEnabled = true;
                        applyTextSelection(groups, textRenderer, index[0], index[1]);
                        if (onEnabled != null) onEnabled.run();
                    }).setNegativeButton("بستن", null).show();
            return;
        }
        android.widget.Toast.makeText(mActivity, "ترک زیرنویس قابل پخش پیدا نشد", android.widget.Toast.LENGTH_SHORT).show();
    }

    public void preparePlayer(Subtitle subtitle,long seekTo) {
        if (mExoPlayer == null) return;
        boolean autoPlay = mExoPlayer.getPlaybackState() == Player.STATE_IDLE || mExoPlayer.getPlayWhenReady();
        currentExternalSubtitle = subtitle;
        if (!regionAuthorized || !regionForeground || resumeChoicePending) return;





    // Produces Extractor instances for parsing the media data.
//    ExtractorsFactory extractorsFactory = new DefaultExtractorsFactory();
//    Handler mainHandler = new Handler();
//    MediaSource mediaSource = new HlsMediaSource(Uri.parse(
//    "https://live3-mediaset-it.akamaized.net/content/hls_clr_xo/live/channel(ch09)/Stream(02)/index.m3u8"),
//        dataSourceFactory, null, null);

        // Measures bandwidth during playback. Can be null if not required.
        DefaultBandwidthMeter bandwidthMeter = new DefaultBandwidthMeter();
        // Produces DataSource instances through which media data is loaded.
        DataSource.Factory dataSourceFactory = new DefaultDataSourceFactory(mActivity,
                Util.getUserAgent(mActivity, "ExoPlayer2"), bandwidthMeter);
        // Produces Extractor instances for parsing the media data.
        // This is the MediaSource representing the media to be played.
        Uri videoUri = Uri.parse(mUrl);
        MediaSource mediaSource1;
        int sourceSize = 0;

        if ("mp4".equals(videoType)){
            ExtractorsFactory extractorsFactory = new DefaultExtractorsFactory();
            //  mediaSource1 = new ExtractorMediaSource(videoUri, dataSourceFactory, extractorsFactory, null, null);
            mediaSource1 =  new ProgressiveMediaSource.Factory(dataSourceFactory)
                    .setExtractorsFactory(extractorsFactory)
                    .createMediaSource(videoUri);
            sourceSize++;
        }else if ("dash".equals(videoType)){
           // mediaSource1 = new DashMediaSource(videoUri,dataSourceFactory, new DefaultDashChunkSource.Factory(dataSourceFactory),null,null);
            mediaSource1=  new DashMediaSource.Factory(dataSourceFactory)
                    .createMediaSource(videoUri);
            sourceSize++;
        }else if ("m3u8".equals(videoType)){

            mediaSource1 = new HlsMediaSource.Factory(dataSourceFactory)
                     .createMediaSource(videoUri);
            // mediaSource1 = new HlsMediaSource(videoUri, dataSourceFactory,  new DefaultDashChunkSource.Factory(dataSourceFactory), null,null);
            sourceSize++;
        }else{
            ExtractorsFactory extractorsFactory = new DefaultExtractorsFactory();
            //  mediaSource1 = new ExtractorMediaSource(videoUri, dataSourceFactory, extractorsFactory, null, null);
            mediaSource1 =  new ProgressiveMediaSource.Factory(dataSourceFactory)
                    .setExtractorsFactory(extractorsFactory)
                    .createMediaSource(videoUri);
            sourceSize++;
        }
        SingleSampleMediaSource subtitleSource = null;
        if (subtitle != null && subtitle.getUrl() != null && !subtitle.getUrl().trim().isEmpty()) {
            String type = subtitle.getType() == null ? "" : subtitle.getType().toLowerCase(java.util.Locale.ROOT);
            String mime = "srt".equals(type) ? MimeTypes.APPLICATION_SUBRIP :
                    "vtt".equals(type) ? MimeTypes.TEXT_VTT :
                    ("ass".equals(type) || "ssa".equals(type)) ? MimeTypes.TEXT_SSA : null;
            if (mime != null) {
                Format textFormat = Format.createTextSampleFormat("filmaro-external", mime, C.SELECTION_FLAG_DEFAULT,
                        subtitle.getLanguage(), null).copyWithSubsampleOffsetUs(subtitleOffsetMs * 1000L);
                subtitleSource = new SingleSampleMediaSource.Factory(dataSourceFactory)
                        .setTreatLoadErrorsAsEndOfStream(true)
                        .createMediaSource(Uri.parse(subtitle.getUrl()), textFormat, C.TIME_UNSET);
                sourceSize++;
            }
        }

        MediaSource[] mediaSources = new MediaSource[sourceSize]; //The Size must change depending on the Uris
        mediaSources[0]=mediaSource1;

        if (subtitleSource!=null){
            mediaSources[1]=subtitleSource;
        }

        MediaSource mediaSource = new MergingMediaSource(mediaSources);



        // Prepare the player with the source.
        mExoPlayer.prepare(mediaSource,false,false);
        mExoPlayer.seekTo(Math.max(0L, seekTo));
        mExoPlayer.removeListener(this);
        mExoPlayer.addListener(this);
        mExoPlayer.setPlayWhenReady(autoPlay);
       // mExoPlayer.setPlayWhenReady(true);

    }

    public void onPlayerClicked(final View view) {
        controlsVisible.set(true);
    }

    @Bindable
    public int getPlaybackImageRes() {
        if (!isPlaying()) {
            return R.drawable.ic_media_play;
        }
        if (!isPausable()) {
            return R.drawable.ic_media_stop;
        } else {
            return R.drawable.ic_media_pause;
        }
    }


    public void onPlayPauseClicked(final View view) {
        if (mExoPlayer == null) {
            return;
        }
        if (isPlaying()) {
            pause();
        } else {
            play();
        }
    }
    public void play() {
        if (mExoPlayer == null || !regionForeground || regionDialog != null || resumeChoicePending) return;
        if (!regionAuthorized || !regionPrepared) { verifyRegion(true); return; }
        mExoPlayer.setPlayWhenReady(true);
    }

    public void pause() {
        if (mExoPlayer == null) {
            return;
        }
        savePlaybackPosition();
        mExoPlayer.setPlayWhenReady(false);
    }

    private void updateCastSessionAndSessionManager() {
        if (mActivity instanceof PlayerActivity) {
            mCastSession = ((PlayerActivity) mActivity).getCastSession();
            mSessionManager = ((PlayerActivity) mActivity).getSessionManager();
        }
    }

    private void loadRemoteMedia(int position, boolean autoPlay) {
        final RemoteMediaClient remoteMediaClient = mCastSession.getRemoteMediaClient();
        if (remoteMediaClient == null) {
            Log.d("MYAPP","remoteMediaClient == null");
            return;
        }

        remoteMediaClient.registerCallback(new RemoteMediaClient.Callback() {
            @Override
            public void onStatusUpdated() {
                Log.d("MYAPP","onStatusUpdated");
                if (remoteMediaClient.getMediaStatus() != null) {
                    if (remoteMediaClient.getMediaStatus().getPlayerState() == MediaStatus.PLAYER_STATE_PLAYING || remoteMediaClient.getMediaStatus().getPlayerState() == MediaStatus.PLAYER_STATE_BUFFERING) {
                        if (mSimpleExoPlayerView != null) mSimpleExoPlayerView.setUseController(false);
                    } else {
                        if (mSimpleExoPlayerView != null) mSimpleExoPlayerView.setUseController(true);
                    }
                    if (mExoPlayer != null && remoteMediaClient.getMediaStatus().getIdleReason() == MediaStatus.IDLE_REASON_FINISHED) {
                        mExoPlayer.seekToDefaultPosition();
                        mExoPlayer.setPlayWhenReady(false);
                    }
                }
            }
        });
        remoteMediaClient.load(new MediaLoadRequestData.Builder()
                .setMediaInfo(getMediaInfo())
                .setAutoplay(autoPlay)
                .setCurrentTime(position).build());
       /* remoteMediaClient.addListener(new RemoteMediaClient.Listener() {
            @Override
            public void onStatusUpdated() {
                Log.d("MYAPP","onStatusUpdated");
                if (remoteMediaClient.getMediaStatus() != null) {
                    if (remoteMediaClient.getMediaStatus().getPlayerState() == MediaStatus.PLAYER_STATE_PLAYING ||
                            remoteMediaClient.getMediaStatus().getPlayerState() == MediaStatus.PLAYER_STATE_BUFFERING) {
                        mSimpleExoPlayerView.setUseController(false);
                    } else {
                        mSimpleExoPlayerView.setUseController(true);
                    }
                    if (remoteMediaClient.getMediaStatus().getIdleReason() == MediaStatus.IDLE_REASON_FINISHED) {
                        mExoPlayer.seekToDefaultPosition();
                        mExoPlayer.setPlayWhenReady(false);
                    }
                }
            }

            @Override
            public void onMetadataUpdated() {
                Log.d("MYAPP","onMetadataUpdated");
            }

            @Override
            public void onQueueStatusUpdated() {
                Log.d("MYAPP","onQueueStatusUpdated");
            }

            @Override
            public void onPreloadStatusUpdated() {
                Log.d("MYAPP","onPreloadStatusUpdated");
            }

            @Override
            public void onSendingRemoteMediaRequest() {
                Log.d("MYAPP","onSendingRemoteMediaRequest");
            }

            @Override
            public void onAdBreakStatusUpdated() {

            }
        });
        remoteMediaClient.load(getMediaInfo(), autoPlay, position);*/
    }

    public void loadMedia(int position, boolean autoPlay) {
        if (!regionAuthorized || !regionForeground || mExoPlayer == null) return;
        updateCastSessionAndSessionManager();

        if (mCastSession == null && mSessionManager != null) {
            mCastSession = mSessionManager.getCurrentCastSession();
        }
        if (mCastSession != null) {
            mSimpleExoPlayerView.setUseController(false);
            mExoPlayer.setPlayWhenReady(false);
            loadRemoteMedia(position, autoPlay);
        } else {
            mExoPlayer.setPlayWhenReady(true);
        }
    }

    private MediaInfo getMediaInfo() {
        MediaMetadata movieMetadata = new MediaMetadata(MediaMetadata.MEDIA_TYPE_MOVIE);
        movieMetadata.putString(MediaMetadata.KEY_TITLE, videoTitle);
        movieMetadata.putString(MediaMetadata.KEY_SUBTITLE, videoSubTile);
        movieMetadata.addImage(new WebImage(Uri.parse(videoImage)));
        movieMetadata.addImage(new WebImage(Uri.parse(videoImage)));
        List<MediaTrack> tracks =  new ArrayList<>();

        for (int i = 0; i < subtitlesForCast.size(); i++) {
            tracks.add(buildTrack(i+1,"text","captions",subtitlesForCast.get(i).getUrl(),subtitlesForCast.get(i).getLanguage(),"en-US"));
        }
        MediaInfo mediaInfo = new MediaInfo.Builder(mUrl)
                .setStreamType(getStramType())
               // .setContentType("application/x-mpegurl")
                .setStreamDuration(getStramType())
                .setMetadata(movieMetadata)
                .setMediaTracks(tracks)
                .build();
        return mediaInfo;
    }

    public int getStramType(){
        if (isLive)
            return MediaInfo.STREAM_TYPE_LIVE;
        else
            return MediaInfo.STREAM_TYPE_BUFFERED;

    }
    private static MediaTrack buildTrack(long id, String type, String subType, String contentId,
                                         String name, String language) {

        int trackType = MediaTrack.TYPE_UNKNOWN;
        if ("text".equals(type)) {
            trackType = MediaTrack.TYPE_TEXT;
        } else if ("video".equals(type)) {
            trackType = MediaTrack.TYPE_VIDEO;
        } else if ("audio".equals(type)) {
            trackType = MediaTrack.TYPE_AUDIO;
        }

        int trackSubType = MediaTrack.SUBTYPE_NONE;
        if (subType != null) {
            if ("captions".equals(type)) {
                trackSubType = MediaTrack.SUBTYPE_CAPTIONS;
            } else if ("subtitle".equals(type)) {
                trackSubType = MediaTrack.SUBTYPE_SUBTITLES;
            }
        }

        return new MediaTrack.Builder(id, trackType)
                .setContentType(MediaFormat.MIMETYPE_TEXT_VTT)
                .setName(name)
                .setSubtype(trackSubType)
                .setContentId(contentId)
                .setLanguage(language).build();
    }
    private boolean isPlaying() {
        return mExoPlayer != null && mExoPlayer.getPlayWhenReady();
    }

    private boolean isPausable() {
        return mPausable;
    }

    public void setPausable(boolean pausable) {
        mPausable = pausable;
//        notifyPropertyChanged(BR.pausable);
    }

    public SimpleExoPlayer getExoPlayer() {
        return mExoPlayer;
    }

    public SimpleExoPlayerView getSimpleExoPlayerView() {
        return mSimpleExoPlayerView;
    }

    public void setIsInProgress(boolean isInProgress) {
        this.isInProgress = isInProgress;
    }

    @Bindable
    public boolean getLoadingComplete() {
        return loadingComplete;
    }
    @Bindable
    public boolean isLoaidingNow() {
        Log.i("TEST", "ExoPlayer Changed ");
        if (isLoadingNow)
            payer_pause_play.setVisibility(View.GONE);
        else
            payer_pause_play.setVisibility(View.VISIBLE);

        return isLoadingNow;
    }
    private void setLoadingComplete(boolean complete) {
        loadingComplete = complete;
        notifyPropertyChanged(BR.loadingComplete);
    }

    @Bindable
    public boolean getControlsVisible() {
        return controlsVisible.get();
    }




    @Override
    public void onTimelineChanged(Timeline timeline, Object manifest, int reason) {

    }

    @Override
    public void onTracksChanged(TrackGroupArray trackGroups, TrackSelectionArray trackSelections) {

    }

    @Override
    public void onLoadingChanged(boolean isLoading) {
        setLoadingComplete(!isLoading);
    }

    @Override
    public void onPlayerStateChanged(boolean playWhenReady, int playbackState) {
        if (playbackState == ExoPlayer.STATE_READY && playWhenReady && !isInProgress) {
            loadMedia((int) Math.min(Integer.MAX_VALUE, Math.max(0L, mExoPlayer.getCurrentPosition())), true);
        } else if (playbackState == ExoPlayer.STATE_ENDED) {
            if (resumeKey != null && resumePreferences != null) resumePreferences.edit().remove(resumeKey).apply();
            mExoPlayer.seekToDefaultPosition();
            mExoPlayer.setPlayWhenReady(false);
            isInProgress = false;
            if (playbackEndedListener != null) playbackEndedListener.run();
        }
        if (playbackState ==  Player.STATE_BUFFERING ){
            isLoadingNow =  true;
            notifyPropertyChanged(BR.loaidingNow);
        }
        if (playbackState ==  Player.STATE_READY){
            isLoadingNow =  false;
            notifyPropertyChanged(BR.loaidingNow);
        }

    }

    @Override
    public void onRepeatModeChanged(int repeatMode) {

    }

    @Override
    public void onShuffleModeEnabledChanged(boolean shuffleModeEnabled) {

    }


    @Override
    public void onPlayerError(ExoPlaybackException error) {
        isLoadingNow = false;
        notifyPropertyChanged(BR.loaidingNow);
        android.widget.Toast.makeText(mActivity, "پخش ویدئو ناموفق بود. اتصال و منبع پخش را بررسی کنید.", android.widget.Toast.LENGTH_LONG).show();
    }

    private void savePlaybackPosition() {
        if (!regionPrepared || resumeChoicePending || mExoPlayer == null || resumePreferences == null || resumeKey == null || (mCastSession != null && mCastSession.isConnected())) return;
        long position = mExoPlayer.getCurrentPosition();
        long duration = mExoPlayer.getDuration();
        if (ResumePolicy.finished(position, duration)) resumePreferences.edit().remove(resumeKey).apply();
        else if (ResumePolicy.shouldSave(position, duration)) resumePreferences.edit().putLong(resumeKey, position).apply();
    }

    public void release() {
        leaveRegionForeground();
        regionAuthorized = false;
        regionPrepared = false;
        playbackEndedListener = null;
        if (mSimpleExoPlayerView != null) mSimpleExoPlayerView.setPlayer(null);
        if (mExoPlayer != null) {
            mExoPlayer.removeListener(this);
            mExoPlayer.release();
            mExoPlayer = null;
        }
        mSimpleExoPlayerView = null;
    }

    @Override
    public void onPositionDiscontinuity(int reason) {

    }




    @Override
    public void onPlaybackParametersChanged(PlaybackParameters playbackParameters) {

    }

    @Override
    public void onSeekProcessed() {

    }


    public void setSubtitilesList(ArrayList<Subtitle> _subtitlesForCast) {
        subtitlesForCast =  _subtitlesForCast;
    }
}
