package com.movieboxtv.app.ui.player;

import androidx.appcompat.widget.SwitchCompat;
import androidx.core.app.ActivityCompat;
import androidx.core.content.ContextCompat;
import androidx.databinding.DataBindingUtil;

import android.annotation.SuppressLint;
import android.content.ContentResolver;
import android.content.Context;
import android.content.Intent;
import android.content.pm.ActivityInfo;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.media.AudioManager;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import androidx.annotation.Nullable;
import androidx.fragment.app.Fragment;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import abak.tr.com.boxedverticalseekbar.BoxedVertical;
import com.movieboxtv.app.api.apiClient;
import com.movieboxtv.app.api.apiRest;
import com.movieboxtv.app.entity.Language;
import com.movieboxtv.app.entity.Subtitle;
import com.movieboxtv.app.event.CastSessionEndedEvent;
import com.movieboxtv.app.event.CastSessionStartedEvent;
import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;
import retrofit2.Retrofit;
import top.defaults.colorpicker.ColorPickerPopup;

import android.os.PowerManager;
import android.provider.Settings;
import android.util.Log;
import android.util.TypedValue;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.view.Window;
import android.view.WindowManager;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.RelativeLayout;
import android.widget.SeekBar;
import android.widget.TextView;

import com.google.android.exoplayer2.ExoPlayer;
import com.google.android.exoplayer2.SimpleExoPlayer;
import com.google.android.exoplayer2.text.CaptionStyleCompat;
import com.google.android.exoplayer2.ui.SimpleExoPlayerView;
import com.google.android.gms.cast.framework.CastButtonFactory;
import com.movieboxtv.app.Provider.PrefManager;
import com.movieboxtv.app.R;
import com.movieboxtv.app.databinding.FragmentPlayerBinding;


import com.squareup.picasso.Picasso;

import org.greenrobot.eventbus.EventBus;
import org.greenrobot.eventbus.Subscribe;

import java.lang.reflect.Field;
import java.util.ArrayList;
import java.util.List;

import static com.facebook.FacebookSdk.getApplicationContext;


public class CustomPlayerFragment extends Fragment {

    private static final int PICK_SUBTITLE = 4086;
    private static final int EXPORT_SUBTITLE = 4087;
    private Subtitle exportPending;
    private boolean exportBusy;

    private void chooseSubtitleExport() {
        if (exportBusy || exportPending != null) return;
        final java.util.ArrayList<Subtitle> eligible = new java.util.ArrayList<>();
        final java.util.ArrayList<String> labels = new java.util.ArrayList<>();
        for (Subtitle item : subtitlesForCast) {
            if (!SubtitleExport.eligible(item)) continue;
            eligible.add(item);
            labels.add((item.getLanguage() == null ? "زیرنویس" : item.getLanguage()) + " • " + SubtitleExport.type(item).toUpperCase(java.util.Locale.ROOT) + " • " + eligible.size());
        }
        if (eligible.isEmpty()) {
            android.widget.Toast.makeText(requireContext(), "زیرنویس دارای مجوز دانلود موجود نیست.", android.widget.Toast.LENGTH_SHORT).show();
            return;
        }
        new androidx.appcompat.app.AlertDialog.Builder(requireContext())
                .setTitle("انتخاب زیرنویس برای دانلود")
                .setItems(labels.toArray(new String[0]), (dialog, index) -> {
                    exportPending = eligible.get(index);
                    Intent intent = new Intent(Intent.ACTION_CREATE_DOCUMENT);
                    intent.addCategory(Intent.CATEGORY_OPENABLE);
                    intent.setType("application/octet-stream");
                    intent.putExtra(Intent.EXTRA_TITLE, "filmaro-" + (videoId == null ? 0 : videoId) + "-" + index + "." + SubtitleExport.type(exportPending));
                    try { startActivityForResult(intent, EXPORT_SUBTITLE); }
                    catch (android.content.ActivityNotFoundException e) { exportPending = null; }
                }).setNegativeButton("بستن", null).show();
    }

    private void exportSubtitleResult(int resultCode, Intent data) {
        final Subtitle selected = exportPending;
        exportPending = null;
        if (selected == null || exportBusy || resultCode != android.app.Activity.RESULT_OK || data == null || data.getData() == null || !isAdded()) return;
        final Uri target = data.getData();
        final Context context = requireContext().getApplicationContext();
        exportBusy = true;
        com.movieboxtv.app.security.PlaybackRegion.check(requireActivity(), state -> {
            if (!isAdded() || getView() == null) { exportBusy = false; return; }
            if (state != com.movieboxtv.app.security.PlaybackRegion.State.ALLOWED) {
                exportBusy = false;
                android.widget.Toast.makeText(context, "دانلود زیرنویس با اتصال فعلی مجاز نیست.", android.widget.Toast.LENGTH_LONG).show();
                return;
            }
            android.widget.Toast.makeText(context, "در حال دانلود زیرنویس", android.widget.Toast.LENGTH_SHORT).show();
            new Thread(() -> {
                java.io.File temporary = null;
                boolean success = false;
                try {
                    temporary = SubtitleExport.fetch(context, selected);
                    SubtitleExport.write(context, temporary, target);
                    success = true;
                } catch (Exception ignored) {
                    // Never delete a user-selected document on a provider/write error.
                } finally { if (temporary != null) temporary.delete(); }
                final boolean saved = success;
                new android.os.Handler(android.os.Looper.getMainLooper()).post(() -> {
                    exportBusy = false;
                    android.widget.Toast.makeText(context, saved ? "زیرنویس ذخیره شد" : "دانلود زیرنویس ناموفق بود", android.widget.Toast.LENGTH_LONG).show();
                });
            }, "filmaro-subtitle-export").start();
        });
    }
    private LocalSubtitleFile localSubtitle;
    private boolean localSubtitleSelected;
    private int localSubtitleGeneration;
    private final java.util.ArrayList<LocalSubtitleFile> importedSubtitles = new java.util.ArrayList<>();

    private void pickLocalSubtitle() {
        Intent intent = new Intent(Intent.ACTION_OPEN_DOCUMENT);
        intent.addCategory(Intent.CATEGORY_OPENABLE);
        intent.setType("*/*");
        intent.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        try { startActivityForResult(intent, PICK_SUBTITLE); }
        catch (android.content.ActivityNotFoundException e) {
            android.widget.Toast.makeText(requireContext(), "انتخاب فایل در این دستگاه در دسترس نیست", android.widget.Toast.LENGTH_SHORT).show();
        }
    }

    @Override
    public void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode == EXPORT_SUBTITLE) { exportSubtitleResult(resultCode, data); return; }
        if (requestCode != PICK_SUBTITLE || resultCode != android.app.Activity.RESULT_OK || data == null || data.getData() == null || !isAdded()) return;
        final Uri uri = data.getData();
        final Context context = requireContext().getApplicationContext();
        final int generation = ++localSubtitleGeneration;
        new Thread(() -> {
            LocalSubtitleFile loaded = null;
            try { loaded = LocalSubtitleFile.read(context, uri); } catch (Exception ignored) {}
            final LocalSubtitleFile result = loaded;
            new android.os.Handler(android.os.Looper.getMainLooper()).post(() -> {
                if (generation != localSubtitleGeneration || !isAdded() || getView() == null) {
                    if (result != null) result.delete();
                    return;
                }
                if (result == null) {
                    android.widget.Toast.makeText(requireContext(), "فایل نامعتبر است. زیرنویس SRT، VTT، ASS یا SSA تا ۵ مگابایت انتخاب کنید.", android.widget.Toast.LENGTH_LONG).show();
                    return;
                }
                importedSubtitles.add(result);
                localSubtitle = result;
                localSubtitleSelected = true;
                switch_button_dialog_subtitle.setChecked(true);
                pref.setString("subtitle_enabled", "TRUE");
                mCustomPlayerViewModel.selectExternalSubtitle(result.subtitle);
                TextView name = view.findViewById(R.id.subtitle_local_name);
                name.setText("زیرنویس گوشی: " + result.name);
                name.setVisibility(View.VISIBLE);
                for (Subtitle item : subtitles) if (item != null) item.setSelected(false);
                subtitleAdapter.notifyDataSetChanged();
                setSubtitleView();
            });
        }, "filmaro-subtitle-import").start();
    }

    private final android.os.Handler markerHandler = new android.os.Handler(android.os.Looper.getMainLooper());
    private java.util.List<PlaybackMarker> playbackMarkers = java.util.Collections.emptyList();
    private okhttp3.Call markerCall;
    private int markerGeneration;
    private final Runnable markerTicker = new Runnable() {
        @Override public void run() {
            if (!isResumed() || getView() == null) return;
            refreshMarkerButton();
            markerHandler.postDelayed(this, 250L);
        }
    };

    private PlaybackMarker activeMarker() {
        if (mCustomPlayerViewModel == null || mCustomPlayerViewModel.getExoPlayer() == null) return null;
        ExoPlayer player = mCustomPlayerViewModel.getExoPlayer();
        if (player.getPlaybackState() != ExoPlayer.STATE_READY || !player.isCurrentWindowSeekable()) return null;
        for (PlaybackMarker marker : playbackMarkers) {
            if (marker.active(player.getCurrentPosition(), player.getDuration())) return marker;
        }
        return null;
    }

    private void refreshMarkerButton() {
        if (view == null) return;
        TextView skip = view.findViewById(R.id.player_skip_marker);
        PlaybackMarker marker = activeMarker();
        boolean visible = marker != null && !subtitleDragging
                && relative_layout_subtitles_dialog.getVisibility() != View.VISIBLE;
        skip.setVisibility(visible ? View.VISIBLE : View.GONE);
        if (visible) skip.setText("recap".equals(marker.kind) ? "رد کردن خلاصه قسمت قبل" : "رد کردن تیتراژ");
    }

    private void loadPlaybackMarkers() {
        Bundle args = getUrlExtra();
        if (args == null || args.getBoolean("isLive") || videoId == null || videoId <= 0) return;
        final int generation = ++markerGeneration;
        markerCall = PlaybackMarker.load(videoKind, videoId, markers -> markerHandler.post(() -> {
            if (generation != markerGeneration || !isAdded() || getView() == null) return;
            playbackMarkers = markers;
            refreshMarkerButton();
        }));
    }

    private String videoKind;
    private CustomPlayerViewModel mCustomPlayerViewModel;
    private SimpleExoPlayerView mSimpleExoPlayerView;
    private ImageView ic_media_stop;
    private RelativeLayout payer_pause_play;
    private View view;
    private Boolean done =  false;
    private android.os.CountDownTimer nextEpisodeTimer;
    private androidx.appcompat.app.AlertDialog nextEpisodeDialog;

    private void cancelNextEpisodeCountdown() {
        if (nextEpisodeTimer != null) {
            nextEpisodeTimer.cancel();
            nextEpisodeTimer = null;
        }
        if (nextEpisodeDialog != null) {
            nextEpisodeDialog.dismiss();
            nextEpisodeDialog = null;
        }
    }

    private void showNextEpisodeCountdown() {
        if (!isResumed() || !(getActivity() instanceof com.movieboxtv.app.ui.activities.PlayerActivity)) return;
        com.movieboxtv.app.ui.activities.PlayerActivity host =
                (com.movieboxtv.app.ui.activities.PlayerActivity) getActivity();
        if (!host.hasNextEpisode() || nextEpisodeDialog != null || host.isFinishing()) return;
        if (!host.getSharedPreferences("vod_player_settings", android.content.Context.MODE_PRIVATE).getBoolean("autoplay_next", true)) return;
        nextEpisodeDialog = new androidx.appcompat.app.AlertDialog.Builder(host)
                .setTitle("قسمت بعد")
                .setMessage("پخش قسمت بعد تا ۱۰ ثانیه دیگر")
                .setPositiveButton("پخش اکنون", (dialog, which) -> {
                    cancelNextEpisodeCountdown();
                    host.requestNextEpisode();
                })
                .setNegativeButton("لغو", (dialog, which) -> cancelNextEpisodeCountdown())
                .setOnCancelListener(dialog -> cancelNextEpisodeCountdown())
                .create();
        nextEpisodeDialog.show();
        nextEpisodeTimer = new android.os.CountDownTimer(10000L, 1000L) {
            @Override public void onTick(long remaining) {
                if (nextEpisodeDialog != null) nextEpisodeDialog.setMessage("پخش قسمت بعد تا " + ((remaining + 999) / 1000) + " ثانیه دیگر");
            }
            @Override public void onFinish() {
                cancelNextEpisodeCountdown();
                if (isResumed() && !host.isFinishing()) host.requestNextEpisode();
            }
        }.start();
    }
    private Boolean isLive =  false;
    private TextView text_view_exo_player_live;
    private TextView exo_duration;
    private TextView exo_live;
    private ImageView image_view_exo_player_rotation;

    // new
    private AudioManager mAudioManager;
    private SeekBar  brightnessSeekbar;
    private int brightness;
    private ContentResolver cResolver;
    //Window object, that will store a reference to the current window
    private Window window;

    private Boolean isLandscape =  true;
    private ImageView image_view_exo_player_subtitles;
    private RelativeLayout relative_layout_subtitles_dialog;
    private ImageView image_view_dialog_source_close;

    // lists
    private ArrayList<Subtitle> subtitlesForCast= new ArrayList<>();
    private ArrayList<Subtitle> subtitles= new ArrayList<>();
    private ArrayList<Language> languages= new ArrayList<>();
    private RecyclerView recycler_view_comment_dialog_languages;
    private ProgressBar progress_bar_comment_dialog_subtitles;
    private LanguageAdapter languageAdapter;
    private LinearLayoutManager linearLayoutManagerLanguages;
    private LinearLayoutManager linearLayoutManagerSubtitles;
    private SubtitleAdapter subtitleAdapter;
    private RecyclerView recycler_view_comment_dialog_subtitles;
    private SwitchCompat switch_button_dialog_subtitle;
    private TextView text_view_dialog_subtitles_on_off;
    private RelativeLayout relative_layout_dialog_source_text_color_picker;
    private RelativeLayout relative_layout_dialog_source_background_color_picker;
    private PrefManager pref;
    private ImageView image_view_dialog_source_plus;
    private ImageView image_view_dialog_source_less;
    private TextView text_view_dialog_source_size_text;
    private Integer selectedLanguage = -1;
    private Integer SetedSelectedLanguage = -1;
    private Integer videoId;
    private TextView text_view_exo_player_loading_subtitles;
    private ImageView image_view_exo_player_replay_10;
    private ImageView image_view_exo_player_forward_10;
    private ImageView image_view_exo_player_back;
    int maxBrightness;

    @Override
    public void onResume() {
        super.onResume();
        markerHandler.removeCallbacks(markerTicker);
        markerHandler.post(markerTicker);
        if (mCustomPlayerViewModel != null) mCustomPlayerViewModel.enterRegionForeground();
    }

    @Override
    public void onPause() {
        cancelNextEpisodeCountdown();
        markerHandler.removeCallbacks(markerTicker);
        finishSubtitleDrag(false);
        super.onPause();
        if (mCustomPlayerViewModel != null) mCustomPlayerViewModel.leaveRegionForeground();
    }
    public static CustomPlayerFragment newInstance(String videoUrl, Boolean isLive, String videoType, String videoTitle, String videoSubTile, String videoImage, Integer videoId_, String _videoKind) {
        CustomPlayerFragment customPlayerFragment = new CustomPlayerFragment();
        Bundle args = new Bundle();
        args.putString("videoUrl", videoUrl);
        args.putString("videoType", videoType);
        args.putString("videoTitle", videoTitle);
        args.putString("videoSubTile", videoSubTile);
        args.putString("videoImage", videoImage);
        args.putBoolean("isLive", isLive);
        args.putString("videoKind", _videoKind);
        args.putInt("videoId", videoId_ == null ? 0 : videoId_);
        customPlayerFragment.setArguments(args);
        return customPlayerFragment;
    }

    @Nullable
    @Override
    public View onCreateView(LayoutInflater inflater, @Nullable ViewGroup container, @Nullable Bundle savedInstanceState) {
        FragmentPlayerBinding binding = DataBindingUtil.inflate(inflater, R.layout.fragment_player, container, false);
        view = (View) binding.getRoot();
        this.pref =new  PrefManager(getActivity());
        Bundle args = getArguments();
        videoId = args == null ? 0 : args.getInt("videoId", 0);
        videoKind = args == null ? null : args.getString("videoKind");

        selectedLanguage = pref.getInt("subtitle_default_language");
        initView(binding);
        initAction();
        loadSubtitles();

        mAudioManager = (AudioManager) getApplicationContext().getSystemService(Context.AUDIO_SERVICE);
        cResolver = getActivity().getContentResolver();
        window = getActivity().getWindow();


        BoxedVertical volume1 = view.findViewById(R.id.volume);
        BoxedVertical brightness = view.findViewById(R.id.brightness);
        mAudioManager = (AudioManager) getApplicationContext().getSystemService(Context.AUDIO_SERVICE);

        if (mAudioManager != null) {
            int maximom = mAudioManager.getStreamMaxVolume(AudioManager.STREAM_MUSIC);
            volume1.setMax(maximom*10);
            int currentVolumn = mAudioManager.getStreamVolume(AudioManager.STREAM_MUSIC);
            volume1.setValue(currentVolumn*10);
        }


        volume1.setOnBoxedPointsChangeListener(new BoxedVertical.OnValuesChangeListener() {
            @Override
            public void onPointsChanged(BoxedVertical boxedPoints, final int value) {
                if (mAudioManager == null) return;
                int s = Math.max(0, Math.min(mAudioManager.getStreamMaxVolume(AudioManager.STREAM_MUSIC), Math.round(value / 10f)));
                mAudioManager.setStreamVolume(AudioManager.STREAM_MUSIC, s, 0);
            }

            @Override
            public void onStartTrackingTouch(BoxedVertical boxedPoints) {
            }

            @Override
            public void onStopTrackingTouch(BoxedVertical boxedPoints) {
            }
        });

        maxBrightness = getMaxBrightness(getContext(), 1000);
        brightness.setMax(maxBrightness);
        brightness.setValue(getBrightness(getContext()));
        setBrightness(getContext(), getBrightness(getContext()));
        brightness.setOnBoxedPointsChangeListener(new BoxedVertical.OnValuesChangeListener() {
            @Override
            public void onPointsChanged(BoxedVertical boxedPoints, int points) {
                setBrightness(getContext(), boxedPoints.getValue());
            }

            @Override
            public void onStartTrackingTouch(BoxedVertical boxedPoints) {

            }

            @Override
            public void onStopTrackingTouch(BoxedVertical boxedPoints) {

            }
        });

        return view;
    }
    int getMaxBrightness(Context context, int defaultValue){
        PowerManager powerManager = (PowerManager) context.getSystemService(Context.POWER_SERVICE);
        if(powerManager != null) {
            Field[] fields = powerManager.getClass().getDeclaredFields();
            for (Field field: fields) {
                if(field.getName().equals("BRIGHTNESS_ON")) {
                    field.setAccessible(true);
                    try {
                        return (int) field.get(powerManager);
                    } catch (IllegalAccessException e) {
                        return defaultValue;
                    }
                }
            }
        }
        return defaultValue;
    }

    public static int getBrightness(Context context) {
        ContentResolver cResolver = context.getContentResolver();
        try {
            return Settings.System.getInt(cResolver,  Settings.System.SCREEN_BRIGHTNESS);
        } catch (Settings.SettingNotFoundException e) {
            return 0;
        }
    }

    public void setBrightness(Context context, int brightness){
        //ContentResolver cResolver = context.getContentResolver();
        //Settings.System.putInt(cResolver,  Settings.System.SCREEN_BRIGHTNESS,brightness);

        WindowManager.LayoutParams layout = getActivity().getWindow().getAttributes();
        layout.screenBrightness = (float) brightness/maxBrightness;
        getActivity().getWindow().setAttributes(layout);

    }

    private android.content.SharedPreferences subtitleAppearance() {
        return requireContext().getSharedPreferences("filmaro_subtitle_appearance", Context.MODE_PRIVATE);
    }

    public void setSubtitleView() {
        if (!isAdded() || mSimpleExoPlayerView == null || mSimpleExoPlayerView.getSubtitleView() == null) return;
        android.content.SharedPreferences appearance = subtitleAppearance();
        int textColor = appearance.getInt("foreground", Color.WHITE);
        int background = appearance.getInt("background", 0x66000000);
        int size = Math.max(12, Math.min(48, appearance.getInt("size", 18)));
        int font = appearance.getInt("font", 0);
        int style = Math.max(0, Math.min(3, appearance.getInt("style", 1)));
        int[] edges = {CaptionStyleCompat.EDGE_TYPE_NONE, CaptionStyleCompat.EDGE_TYPE_OUTLINE,
                CaptionStyleCompat.EDGE_TYPE_DROP_SHADOW, CaptionStyleCompat.EDGE_TYPE_RAISED};
        android.graphics.Typeface face = android.graphics.Typeface.DEFAULT;
        if (font == 1) face = androidx.core.content.res.ResourcesCompat.getFont(requireContext(), R.font.yekan);
        if (font == 2) face = androidx.core.content.res.ResourcesCompat.getFont(requireContext(), R.font.sans);
        if (font == 3) face = android.graphics.Typeface.DEFAULT_BOLD;
        com.google.android.exoplayer2.ui.SubtitleView captions = mSimpleExoPlayerView.getSubtitleView();
        captions.setApplyEmbeddedStyles(false);
        captions.setApplyEmbeddedFontSizes(false);
        captions.setStyle(new CaptionStyleCompat(textColor, background, Color.TRANSPARENT, edges[style], Color.BLACK, face));
        captions.setFixedTextSize(TypedValue.COMPLEX_UNIT_SP, size);
        captions.setBottomPaddingFraction(Math.max(0.02f, Math.min(0.65f, appearance.getFloat("position", 0.08f))));
        captions.setVisibility("TRUE".equals(pref.getString("subtitle_enabled")) ? View.VISIBLE : View.INVISIBLE);
        relative_layout_dialog_source_background_color_picker.setBackgroundColor(background);
        relative_layout_dialog_source_text_color_picker.setBackgroundColor(textColor);
        text_view_dialog_source_size_text.setText("اندازه " + size + " sp");
    }

    private void setSubtitleAppearanceChoice(String key, String title, String[] choices, int fallback) {
        android.content.SharedPreferences settings = subtitleAppearance();
        int current = Math.max(0, Math.min(choices.length - 1, settings.getInt(key, fallback)));
        new androidx.appcompat.app.AlertDialog.Builder(requireContext()).setTitle(title)
                .setSingleChoiceItems(choices, current, (dialog, index) -> {
                    settings.edit().putInt(key, index).apply();
                    setSubtitleView();
                    dialog.dismiss();
                }).setNegativeButton("بستن", null).show();
    }

    private void changeSubtitlePosition(float change) {
        android.content.SharedPreferences settings = subtitleAppearance();
        float value = Math.max(0.02f, Math.min(0.65f, settings.getFloat("position", 0.08f) + change));
        settings.edit().putFloat("position", value).apply();
        setSubtitleView();
    }

    private float subtitleDragFraction;
    private boolean subtitleDragging;

    private void updateSubtitleDrag(float fraction) {
        subtitleDragFraction = Math.max(0.02f, Math.min(0.65f, fraction));
        if (mSimpleExoPlayerView == null || mSimpleExoPlayerView.getSubtitleView() == null) return;
        mSimpleExoPlayerView.getSubtitleView().setBottomPaddingFraction(subtitleDragFraction);
        View overlay = view.findViewById(R.id.subtitle_drag_overlay);
        View preview = view.findViewById(R.id.subtitle_drag_preview);
        if (overlay.getHeight() > 0) {
            android.widget.FrameLayout.LayoutParams lp = (android.widget.FrameLayout.LayoutParams) preview.getLayoutParams();
            lp.bottomMargin = Math.round(overlay.getHeight() * subtitleDragFraction);
            preview.setLayoutParams(lp);
        }
    }

    @SuppressLint("ClickableViewAccessibility")
    private void openSubtitleDrag() {
        View overlay = view.findViewById(R.id.subtitle_drag_overlay);
        subtitleDragging = true;
        subtitleDragFraction = subtitleAppearance().getFloat("position", 0.08f);
        relative_layout_subtitles_dialog.setVisibility(View.GONE);
        overlay.setVisibility(View.VISIBLE);
        overlay.post(() -> { if (subtitleDragging && getView() != null) updateSubtitleDrag(subtitleDragFraction); });
        overlay.setOnTouchListener((v, event) -> {
            if (!subtitleDragging || v.getHeight() <= 0) return false;
            int action = event.getActionMasked();
            if (action == android.view.MotionEvent.ACTION_DOWN || action == android.view.MotionEvent.ACTION_MOVE || action == android.view.MotionEvent.ACTION_UP) {
                updateSubtitleDrag(1f - event.getY() / v.getHeight());
                return true;
            }
            return action == android.view.MotionEvent.ACTION_CANCEL;
        });
    }

    private void finishSubtitleDrag(boolean save) {
        if (!subtitleDragging || view == null) return;
        subtitleDragging = false;
        if (save) subtitleAppearance().edit().putFloat("position", subtitleDragFraction).apply();
        View overlay = view.findViewById(R.id.subtitle_drag_overlay);
        overlay.setOnTouchListener(null);
        overlay.setVisibility(View.GONE);
        setSubtitleView();
        if (save) relative_layout_subtitles_dialog.setVisibility(View.VISIBLE);
    }

    private void showSubtitleSync() {
        if (mCustomPlayerViewModel == null || !mCustomPlayerViewModel.hasExternalSubtitle()) {
            android.widget.Toast.makeText(requireContext(), "همگام‌سازی زمانی برای زیرنویس خارجی در دسترس است.", android.widget.Toast.LENGTH_SHORT).show();
            return;
        }
        final int[] pending = {(int) mCustomPlayerViewModel.getSubtitleOffsetMs()};
        android.widget.LinearLayout content = new android.widget.LinearLayout(requireContext());
        content.setOrientation(android.widget.LinearLayout.VERTICAL);
        int pad = (int) (20 * getResources().getDisplayMetrics().density);
        content.setPadding(pad, pad, pad, pad);
        TextView value = new TextView(requireContext());
        value.setGravity(android.view.Gravity.CENTER);
        android.widget.SeekBar bar = new android.widget.SeekBar(requireContext());
        bar.setMax(120);
        bar.setProgress((pending[0] + 30000) / 500);
        value.setText(String.format(java.util.Locale.US, "%+.1f s", pending[0] / 1000f));
        content.addView(value);
        content.addView(bar);
        bar.setOnSeekBarChangeListener(new android.widget.SeekBar.OnSeekBarChangeListener() {
            public void onProgressChanged(android.widget.SeekBar seek, int progress, boolean fromUser) {
                pending[0] = progress * 500 - 30000;
                value.setText(String.format(java.util.Locale.US, "%+.1f s", pending[0] / 1000f));
            }
            public void onStartTrackingTouch(android.widget.SeekBar seek) {}
            public void onStopTrackingTouch(android.widget.SeekBar seek) {}
        });
        new androidx.appcompat.app.AlertDialog.Builder(requireContext()).setTitle("همگام‌سازی زیرنویس (مثبت = دیرتر)")
                .setView(content).setPositiveButton("اعمال", (dialog, which) -> mCustomPlayerViewModel.setSubtitleOffsetMs(pending[0]))
                .setNeutralButton("صفر", (dialog, which) -> mCustomPlayerViewModel.setSubtitleOffsetMs(0))
                .setNegativeButton("لغو", null).show();
    }

    private void initView(FragmentPlayerBinding binding) {
        mCustomPlayerViewModel = new CustomPlayerViewModel(getActivity());

        image_view_exo_player_back = view.findViewById(R.id.image_view_exo_player_back);
        text_view_exo_player_loading_subtitles = view.findViewById(R.id.text_view_exo_player_loading_subtitles);
        image_view_exo_player_replay_10 = view.findViewById(R.id.image_view_exo_player_replay_10);
        image_view_exo_player_forward_10 = view.findViewById(R.id.image_view_exo_player_forward_10);
        payer_pause_play = view.findViewById(R.id.payer_pause_play);
        relative_layout_subtitles_dialog = view.findViewById(R.id.relative_layout_subtitles_dialog);
        text_view_exo_player_live = view.findViewById(R.id.text_view_exo_player_live);
        image_view_exo_player_rotation = view.findViewById(R.id.image_view_exo_player_rotation);
        image_view_exo_player_subtitles = view.findViewById(R.id.image_view_exo_player_subtitles);
        image_view_dialog_source_plus = view.findViewById(R.id.image_view_dialog_source_plus);
        image_view_dialog_source_less = view.findViewById(R.id.image_view_dialog_source_less);
        text_view_dialog_source_size_text = view.findViewById(R.id.text_view_dialog_source_size_text);
        image_view_dialog_source_close = view.findViewById(R.id.image_view_dialog_source_close);
        switch_button_dialog_subtitle = view.findViewById(R.id.switch_button_dialog_subtitle);
        text_view_dialog_subtitles_on_off = view.findViewById(R.id.text_view_dialog_subtitles_on_off);
        relative_layout_dialog_source_text_color_picker = view.findViewById(R.id.relative_layout_dialog_source_text_color_picker);
        relative_layout_dialog_source_background_color_picker = view.findViewById(R.id.relative_layout_dialog_source_background_color_picker);
        exo_duration = view.findViewById(com.google.android.exoplayer2.ui.R.id.exo_duration);
        exo_live = view.findViewById(R.id.exo_live);

        brightnessSeekbar = view.findViewById(R.id.brightnessSeekbar);

        isLive  =  getUrlExtra().getBoolean("isLive");
        mCustomPlayerViewModel.setPayerPausePlay(payer_pause_play);
        binding.setPlayerVm(mCustomPlayerViewModel);
        mSimpleExoPlayerView = binding.videoView;
        switch_button_dialog_subtitle.setChecked("TRUE".equals(pref.getString("subtitle_enabled")));
        text_view_dialog_subtitles_on_off.setText(switch_button_dialog_subtitle.isChecked() ? R.string.on : R.string.off);
        android.view.View panel = view.findViewById(R.id.subtitle_panel);
        if (panel != null) {
            android.util.DisplayMetrics metrics = getResources().getDisplayMetrics();
            android.view.ViewGroup.LayoutParams lp = panel.getLayoutParams();
            lp.width = Math.min((int)(380 * metrics.density), (int)(metrics.widthPixels * (metrics.widthPixels > metrics.heightPixels ? 0.48f : 0.92f)));
            panel.setLayoutParams(lp);
        }
        image_view_exo_player_subtitles.setVisibility(View.VISIBLE);
        setSubtitleView();
        mSimpleExoPlayerView.setShutterBackgroundColor(Color.TRANSPARENT);
        if (isLive) {
            text_view_exo_player_live.setVisibility(View.VISIBLE);
            exo_duration.setVisibility(View.GONE);
            exo_live.setVisibility(View.VISIBLE);
        }else{
            text_view_exo_player_live.setVisibility(View.GONE);
            exo_duration.setVisibility(View.VISIBLE);
            exo_live.setVisibility(View.GONE);
        }
        recycler_view_comment_dialog_languages =  view.findViewById(R.id.recycler_view_comment_dialog_languages);
        recycler_view_comment_dialog_subtitles =  view.findViewById(R.id.recycler_view_comment_dialog_subtitles);
        progress_bar_comment_dialog_subtitles =  view.findViewById(R.id.progress_bar_comment_dialog_subtitles);

        languageAdapter =new LanguageAdapter();
        recycler_view_comment_dialog_languages.setHasFixedSize(true);
        recycler_view_comment_dialog_languages.setAdapter(languageAdapter);
        linearLayoutManagerLanguages =  new LinearLayoutManager(getActivity(),RecyclerView.VERTICAL,false);
        recycler_view_comment_dialog_languages.setLayoutManager(linearLayoutManagerLanguages);

        subtitleAdapter =new SubtitleAdapter();
        recycler_view_comment_dialog_subtitles.setHasFixedSize(true);
        recycler_view_comment_dialog_subtitles.setAdapter(subtitleAdapter);
        linearLayoutManagerSubtitles =  new LinearLayoutManager(getActivity(),RecyclerView.HORIZONTAL,false);
        recycler_view_comment_dialog_subtitles.setLayoutManager(linearLayoutManagerSubtitles);


        //view.findViewById(R.id.view1).setOnTouchListener(new PlayerTouchListener(1) {
        //    @Override
        //    public void Top() {
        //        super.Top();
        //        mSimpleExoPlayerView.showController();
        //        mAudioManager.adjustVolume(AudioManager.ADJUST_RAISE, AudioManager.FLAG_PLAY_SOUND);
        //        int currentVolumn = mAudioManager.getStreamVolume(AudioManager.STREAM_MUSIC);
        //        volumnSeekbar.setProgress(currentVolumn);
        //        volumnControlLayout.setVisibility(VISIBLE);
        //    }
//
        //    @Override
        //    public void Down() {
        //        super.Down();
        //        mSimpleExoPlayerView.showController();
        //        mAudioManager.adjustVolume(AudioManager.ADJUST_LOWER, AudioManager.FLAG_PLAY_SOUND);
        //        volumnControlLayout.setVisibility(VISIBLE);
        //        int currentVolumn = mAudioManager.getStreamVolume(AudioManager.STREAM_MUSIC);
        //        volumnSeekbar.setProgress(currentVolumn);
        //    }
//
        //    @Override
        //    public void DoubleTap() {
        //        super.DoubleTap();
        //        if (mCustomPlayerViewModel.mExoPlayer.getCurrentPosition()<10000) {
        //            mCustomPlayerViewModel.mExoPlayer.seekTo(0);
        //        }else{
        //            mCustomPlayerViewModel.mExoPlayer.seekTo(mCustomPlayerViewModel.mExoPlayer.getCurrentPosition() - 10000);
        //        }
        //    }
//
        //    @Override
        //    public void OneTap() {
        //            mSimpleExoPlayerView.hideController();
        //    }
        //});
//
        //view.findViewById(R.id.view2).setOnTouchListener(new PlayerTouchListener(10) {
        //    @Override
        //    public void Top() {
        //        super.Top();
        //        mAudioManager.adjustVolume(AudioManager.ADJUST_RAISE, AudioManager.FLAG_PLAY_SOUND);
        //        int currentVolumn = mAudioManager.getStreamVolume(AudioManager.STREAM_MUSIC);
        //        volumnSeekbar.setProgress(currentVolumn);
        //        volumnControlLayout.setVisibility(VISIBLE);
        //    }
//
        //    @Override
        //    public void Down() {
        //        super.Down();
        //        mAudioManager.adjustVolume(AudioManager.ADJUST_LOWER, AudioManager.FLAG_PLAY_SOUND);
        //        volumnControlLayout.setVisibility(VISIBLE);
        //        int currentVolumn = mAudioManager.getStreamVolume(AudioManager.STREAM_MUSIC);
        //        volumnSeekbar.setProgress(currentVolumn);
        //    }
//
        //    @Override
        //    public void DoubleTap() {
        //        super.DoubleTap();
        //        if ((mCustomPlayerViewModel.mExoPlayer.getCurrentPosition() + 10000 ) > mCustomPlayerViewModel.mExoPlayer.getDuration() ) {
        //            mCustomPlayerViewModel.mExoPlayer.seekTo(mCustomPlayerViewModel.mExoPlayer.getDuration());
        //        }else{
        //            mCustomPlayerViewModel.mExoPlayer.seekTo(mCustomPlayerViewModel.mExoPlayer.getCurrentPosition() + 10000);
        //        }
        //    }
//
        //    @Override
        //    public void OneTap() {
        //        if (mSimpleExoPlayerView.isControllerVisible())
        //            mSimpleExoPlayerView.hideController();
        //        else
        //            mSimpleExoPlayerView.showController();
        //    }
        //});
    }




    private void loadSubtitles() {
        if (videoKind == null || videoId == null || videoId <= 0) {
            progress_bar_comment_dialog_subtitles.setVisibility(View.GONE);
            return;
        }
        text_view_exo_player_loading_subtitles.setVisibility(View.VISIBLE);
        Retrofit retrofit = apiClient.getClient();
        apiRest service = retrofit.create(apiRest.class);
        Call<List<Language>> call;

        if (videoKind.equals("episode")){
            call = service.getSubtitlesByEpisode(videoId);
        }else{
            call = service.getSubtitlesByPoster(videoId);
        }
        call.enqueue(new Callback<List<Language>>() {
            @Override
            public void onResponse(Call<List<Language>> call, Response<List<Language>> response) {
                if (!isAdded() || getView() == null) return;
                text_view_exo_player_loading_subtitles.setVisibility(View.GONE);
                if (response.isSuccessful() && response.body() != null){
                    if (response.body().size()>0) {
                        image_view_exo_player_subtitles.setVisibility(View.VISIBLE);
                        languages.clear();
                        subtitlesForCast.clear();
                        subtitles.clear();
                        for (int i = 0; i < response.body().size(); i++){
                            if (response.body().get(i) == null || response.body().get(i).getSubtitles() == null) continue;
                            languages.add(response.body().get(i));
                            for (int l = 0; l < languages.get(languages.size()-1).getSubtitles().size(); l++) {
                                Subtitle subtitletocast =  languages.get(languages.size()-1).getSubtitles().get(l);
                                if (subtitletocast == null) continue;
                                subtitletocast.setLanguage(languages.get(languages.size()-1).getLanguage());
                                subtitlesForCast.add(subtitletocast);
                            }
                            if (selectedLanguage == -1){
                                if (i == 0){
                                    languages.get(languages.size()-1).setSelected(true);
                                    subtitles.clear();
                                    for (int j = 0; j <  languages.get(languages.size()-1).getSubtitles().size(); j++) {
                                        subtitles.add(languages.get(languages.size()-1).getSubtitles().get(j));
                                    }
                                    subtitleAdapter.notifyDataSetChanged();
                                }else{
                                    languages.get(languages.size()-1).setSelected(false);
                                }
                            }else{
                                if (java.util.Objects.equals(languages.get(languages.size()-1).getId(), selectedLanguage) ){
                                    languages.get(languages.size()-1).setSelected(true);
                                    subtitles.clear();
                                    for (int j = 0; j <  languages.get(languages.size()-1).getSubtitles().size(); j++) {
                                        subtitles.add(languages.get(languages.size()-1).getSubtitles().get(j));
                                    }
                                    subtitleAdapter.notifyDataSetChanged();
                                }else{
                                    languages.get(languages.size()-1).setSelected(false);
                                }
                            }
                        }
                        if (subtitles.isEmpty() && !languages.isEmpty()) {
                            languages.get(0).setSelected(true);
                            selectedLanguage = languages.get(0).getId() == null ? -1 : languages.get(0).getId();
                            subtitles.addAll(languages.get(0).getSubtitles());
                            subtitleAdapter.notifyDataSetChanged();
                        }
                        languageAdapter.notifyDataSetChanged();
                        SelectCurrentSubtitle();
                        recycler_view_comment_dialog_languages.setVisibility(View.VISIBLE);
                        progress_bar_comment_dialog_subtitles.setVisibility(View.GONE);
                    }else{
                        recycler_view_comment_dialog_languages.setVisibility(View.GONE);
                        progress_bar_comment_dialog_subtitles.setVisibility(View.GONE);
                    }
                    mCustomPlayerViewModel.setSubtitilesList(subtitlesForCast);
                }else{
                    recycler_view_comment_dialog_languages.setVisibility(View.GONE);
                    progress_bar_comment_dialog_subtitles.setVisibility(View.GONE);
                }
            }

            @Override
            public void onFailure(Call<List<Language>> call, Throwable t) {
                if (!isAdded() || getView() == null) return;
                text_view_exo_player_loading_subtitles.setVisibility(View.GONE);
                recycler_view_comment_dialog_languages.setVisibility(View.GONE);
                progress_bar_comment_dialog_subtitles.setVisibility(View.GONE);
            }
        });
    }
    @SuppressLint("SourceLockedOrientationActivity")
    private void initAction(){
        TextView nextEpisode = view.findViewById(R.id.player_next_episode);
        if (nextEpisode != null && getActivity() instanceof com.movieboxtv.app.ui.activities.PlayerActivity) {
            com.movieboxtv.app.ui.activities.PlayerActivity host =
                    (com.movieboxtv.app.ui.activities.PlayerActivity) getActivity();
            nextEpisode.setVisibility(host.hasNextEpisode() ? View.VISIBLE : View.GONE);
            nextEpisode.setOnClickListener(v -> host.requestNextEpisode());
        }
        View playerOptions = view.findViewById(R.id.player_options);
        if (playerOptions != null) playerOptions.setOnClickListener(v -> {
            if (!isAdded()) return;
            android.content.SharedPreferences prefs = requireContext().getSharedPreferences(
                    "vod_player_settings", android.content.Context.MODE_PRIVATE);
            boolean[] autoplay = {prefs.getBoolean("autoplay_next", true)};
            new androidx.appcompat.app.AlertDialog.Builder(requireContext())
                    .setTitle("تنظیمات پخش")
                    .setMultiChoiceItems(new String[]{"پخش خودکار قسمت بعد"}, autoplay,
                            (dialog, index, enabled) -> autoplay[index] = enabled)
                    .setPositiveButton("ذخیره", (dialog, index) -> prefs.edit().putBoolean("autoplay_next", autoplay[0]).apply())
                    .setNegativeButton("لغو", null).show();
        });
        TextView audioButton = view.findViewById(R.id.player_audio);
        if (audioButton != null) audioButton.setOnClickListener(v -> {
            if (isAdded() && mCustomPlayerViewModel != null) mCustomPlayerViewModel.showAudioTracks();
        });
        TextView qualityButton = view.findViewById(R.id.player_quality);
        if (qualityButton != null) {
            qualityButton.setOnClickListener(v -> {
                if (!isAdded() || mCustomPlayerViewModel == null || mCustomPlayerViewModel.getExoPlayer() == null) return;
                int[] limits = {0, 360, 480, 720, 1080, 2160};
                String[] choices = {"خودکار", "تا 360p", "تا 480p", "تا 720p", "تا 1080p", "تا 2160p"};
                int selected = 0;
                for (int i = 0; i < limits.length; i++) {
                    if (limits[i] == mCustomPlayerViewModel.getQualityLimit()) selected = i;
                }
                new androidx.appcompat.app.AlertDialog.Builder(requireContext())
                        .setTitle("حداکثر کیفیت پخش")
                        .setSingleChoiceItems(choices, selected, (dialog, which) -> {
                            if (mCustomPlayerViewModel != null && mCustomPlayerViewModel.getExoPlayer() != null) {
                                mCustomPlayerViewModel.setQualityLimit(limits[which]);
                                qualityButton.setText(which == 0 ? choices[0] : limits[which] + "p");
                            }
                            dialog.dismiss();
                        })
                        .setNegativeButton("بستن", null).show();
            });
        }
        TextView speedButton = view.findViewById(R.id.player_speed);
        if (speedButton != null) {
            speedButton.setVisibility(getArguments() != null && getArguments().getBoolean("isLive") ? View.GONE : View.VISIBLE);
            speedButton.setOnClickListener(v -> {
                if (!isAdded() || mCustomPlayerViewModel == null || mCustomPlayerViewModel.getExoPlayer() == null) return;
                float[] speeds = {0.5f, 0.75f, 1f, 1.25f, 1.5f, 2f};
                String[] labels = {"0.5×", "0.75×", "1×", "1.25×", "1.5×", "2×"};
                int selected = 2;
                float current = mCustomPlayerViewModel.getExoPlayer().getPlaybackParameters().speed;
                for (int i = 0; i < speeds.length; i++) {
                    if (Math.abs(current - speeds[i]) < 0.01f) selected = i;
                }
                new androidx.appcompat.app.AlertDialog.Builder(requireContext())
                        .setTitle("سرعت پخش")
                        .setSingleChoiceItems(labels, selected, (dialog, which) -> {
                            if (mCustomPlayerViewModel != null && mCustomPlayerViewModel.getExoPlayer() != null) {
                                mCustomPlayerViewModel.getExoPlayer().setPlaybackParameters(
                                        new com.google.android.exoplayer2.PlaybackParameters(speeds[which], 1f));
                                speedButton.setText(labels[which]);
                            }
                            dialog.dismiss();
                        })
                        .setNegativeButton("بستن", null).show();
            });
        }
        this.image_view_exo_player_back.setOnClickListener(new View.OnClickListener() {
            @Override
            public void onClick(View v) {
                getActivity().finish();
            }
        });
        this.image_view_dialog_source_plus.setOnClickListener(v->{
            subtitleAppearance().edit().putInt("size", Math.min(48, subtitleAppearance().getInt("size", 18) + 1)).apply();
            setSubtitleView();
        });
        this.image_view_exo_player_forward_10.setOnClickListener(v -> {
            if ((mCustomPlayerViewModel.mExoPlayer.getCurrentPosition() + 10000 ) > mCustomPlayerViewModel.mExoPlayer.getDuration() ) {
                mCustomPlayerViewModel.mExoPlayer.seekTo(mCustomPlayerViewModel.mExoPlayer.getDuration());
            }else{
                mCustomPlayerViewModel.mExoPlayer.seekTo(mCustomPlayerViewModel.mExoPlayer.getCurrentPosition() + 10000);
            }
        });
        this.image_view_exo_player_replay_10.setOnClickListener(v -> {
            if (mCustomPlayerViewModel.mExoPlayer.getCurrentPosition()<10000) {
                mCustomPlayerViewModel.mExoPlayer.seekTo(0);
            }else{
                mCustomPlayerViewModel.mExoPlayer.seekTo(mCustomPlayerViewModel.mExoPlayer.getCurrentPosition() - 10000);
            }
        });
        this.image_view_dialog_source_less.setOnClickListener(v->{
            subtitleAppearance().edit().putInt("size", Math.max(12, subtitleAppearance().getInt("size", 18) - 1)).apply();
            setSubtitleView();
        });
        this.relative_layout_dialog_source_text_color_picker.setOnClickListener(new View.OnClickListener() {
            @Override
            public void onClick(View v) {
                new ColorPickerPopup.Builder(getActivity().getApplicationContext())
                        .initialColor(Color.RED) // Set initial color
                        .enableBrightness(true) // Enable brightness slider or not
                        .enableAlpha(true) // Enable alpha slider or not
                        .okTitle("انتخاب")
                        .cancelTitle("لغو")
                        .showIndicator(true)
                        .showValue(true)
                        .build()
                        .show(v, new ColorPickerPopup.ColorPickerObserver() {
                            @Override
                            public void onColorPicked(int color) {
                                v.setBackgroundColor(color);
                                subtitleAppearance().edit().putInt("foreground", color).apply();
                                setSubtitleView();
                            }
                        });


            }
        });
        this.relative_layout_dialog_source_background_color_picker.setOnClickListener(new View.OnClickListener() {
            @Override
            public void onClick(View v) {
                new ColorPickerPopup.Builder(getActivity().getApplicationContext())
                        .initialColor(Color.RED) // Set initial color
                        .enableBrightness(true) // Enable brightness slider or not
                        .enableAlpha(true) // Enable alpha slider or not
                        .okTitle("انتخاب")
                        .cancelTitle("لغو")
                        .showIndicator(true)
                        .showValue(true)
                        .build()
                        .show(v, new ColorPickerPopup.ColorPickerObserver() {
                            @Override
                            public void onColorPicked(int color) {
                                v.setBackgroundColor(color);
                                subtitleAppearance().edit().putInt("background", color).apply();
                                setSubtitleView();
                            }
                        });
            }
        });
        this.switch_button_dialog_subtitle.setOnCheckedChangeListener((buttonView, isChecked) -> {
            pref.setString("subtitle_enabled", isChecked ? "TRUE" : "FALSE");
            text_view_dialog_subtitles_on_off.setText(isChecked ? R.string.on : R.string.off);
            if (mCustomPlayerViewModel != null) mCustomPlayerViewModel.setSubtitleEnabled(isChecked);
            setSubtitleView();
        });
        view.findViewById(R.id.subtitle_stream_tracks).setOnClickListener(v -> {
            mCustomPlayerViewModel.showTextTracks(() -> {
                localSubtitleSelected = false;
                pref.setString("subtitle_enabled", "TRUE");
                // Do not trigger the switch listener, which would clear the chosen track override.
                switch_button_dialog_subtitle.setOnCheckedChangeListener(null);
                switch_button_dialog_subtitle.setChecked(true);
                switch_button_dialog_subtitle.setOnCheckedChangeListener((buttonView, checked) -> {
                    pref.setString("subtitle_enabled", checked ? "TRUE" : "FALSE");
                    text_view_dialog_subtitles_on_off.setText(checked ? R.string.on : R.string.off);
                    mCustomPlayerViewModel.setSubtitleEnabled(checked);
                    setSubtitleView();
                });
                text_view_dialog_subtitles_on_off.setText(R.string.on);
                setSubtitleView();
            });
        });
        view.findViewById(R.id.subtitle_position_up).setOnClickListener(v -> changeSubtitlePosition(0.04f));
        view.findViewById(R.id.subtitle_position_down).setOnClickListener(v -> changeSubtitlePosition(-0.04f));
        view.findViewById(R.id.subtitle_position_reset).setOnClickListener(v -> {
            subtitleAppearance().edit().remove("position").apply(); setSubtitleView();
        });
        view.findViewById(R.id.subtitle_font).setOnClickListener(v -> setSubtitleAppearanceChoice("font", "قلم زیرنویس",
                new String[]{"پیش‌فرض دستگاه", "یکان", "سنس", "ضخیم"}, 0));
        view.findViewById(R.id.subtitle_style).setOnClickListener(v -> setSubtitleAppearanceChoice("style", "سبک زیرنویس",
                new String[]{"ساده", "دورخط", "سایه", "برجسته"}, 1));
        view.findViewById(R.id.subtitle_drag).setOnClickListener(v -> openSubtitleDrag());
        view.findViewById(R.id.subtitle_drag_done).setOnClickListener(v -> finishSubtitleDrag(true));
        view.findViewById(R.id.subtitle_local).setOnClickListener(v -> pickLocalSubtitle());
        view.findViewById(R.id.subtitle_local_name).setOnClickListener(v -> {
            if (localSubtitle == null) return;
            localSubtitleSelected = true;
            switch_button_dialog_subtitle.setChecked(true);
            mCustomPlayerViewModel.selectExternalSubtitle(localSubtitle.subtitle);
            setSubtitleView();
        });
        view.findViewById(R.id.subtitle_export).setOnClickListener(v -> chooseSubtitleExport());
        view.findViewById(R.id.subtitle_sync).setOnClickListener(v -> showSubtitleSync());
        view.findViewById(R.id.subtitle_reset).setOnClickListener(v -> {
            subtitleAppearance().edit().clear().apply(); setSubtitleView();
        });
        this.image_view_exo_player_rotation.setOnClickListener(v->{
            if (isLandscape){
                getActivity().setRequestedOrientation(ActivityInfo.SCREEN_ORIENTATION_LANDSCAPE);
                isLandscape = false;
            }else{
                getActivity().setRequestedOrientation(ActivityInfo.SCREEN_ORIENTATION_PORTRAIT);
                isLandscape = true;
            }
        });
        this.image_view_exo_player_subtitles.setOnClickListener(v -> {
            relative_layout_subtitles_dialog.setVisibility(relative_layout_subtitles_dialog.getVisibility() == View.VISIBLE ? View.GONE : View.VISIBLE);
        });
        this.image_view_dialog_source_close.setOnClickListener(v -> relative_layout_subtitles_dialog.setVisibility(View.GONE));
    }

    private void getCurrentSubtitle() {
        if (mCustomPlayerViewModel == null || mCustomPlayerViewModel.getExoPlayer() == null || subtitles.isEmpty()) return;
        Subtitle selected = subtitles.get(0);
        for (Subtitle item : subtitles) if (Boolean.TRUE.equals(item.getSelected())) { selected = item; break; }
        for (Subtitle item : subtitles) item.setSelected(item == selected);
        subtitleAdapter.notifyDataSetChanged();
        mCustomPlayerViewModel.selectExternalSubtitle(selected);
    }

    private void SelectCurrentSubtitle() {
        if (!localSubtitleSelected && "TRUE".equals(pref.getString("subtitle_enabled"))) getCurrentSubtitle();
    }

    @Override
    public void onActivityCreated(@Nullable Bundle savedInstanceState) {
        super.onActivityCreated(savedInstanceState);
        mCustomPlayerViewModel.setPlaybackEndedListener(this::showNextEpisodeCountdown);
        mCustomPlayerViewModel.onStart(mSimpleExoPlayerView, getUrlExtra());
        mCustomPlayerViewModel.setSubtitleEnabled("TRUE".equals(pref.getString("subtitle_enabled")));
        SelectCurrentSubtitle();
        loadPlaybackMarkers();
        view.findViewById(R.id.player_skip_marker).setOnClickListener(v -> {
            PlaybackMarker marker = activeMarker();
            if (marker != null && mCustomPlayerViewModel.getExoPlayer() != null) {
                mCustomPlayerViewModel.getExoPlayer().seekTo(marker.endMs);
                v.setVisibility(View.GONE);
            }
        });
        if (!done)
            setUpMediaRouteButton();
    }
    private void setUpMediaRouteButton() {
        androidx.mediarouter.app.MediaRouteButton mediaRouteButton = view.findViewById(R.id.media_route_button);
        try {
            CastButtonFactory.setUpMediaRouteButton(getActivity().getApplicationContext(),mediaRouteButton);
        } catch (RuntimeException e) {
            if (mediaRouteButton != null) mediaRouteButton.setVisibility(View.GONE);
        }
        done =  true;
    }

    public void setFull(){
        mCustomPlayerViewModel.setMediaFull();
    }
    public void setNormal(){
        mCustomPlayerViewModel.setMediaNormal();

    }

    public static SimpleExoPlayer player;

    @Override
    public void onStart() {
        super.onStart();
        if (!EventBus.getDefault().isRegistered(this)) {
            EventBus.getDefault().register(this);
        }



        brightness =
                Settings.System.getInt(getActivity().getContentResolver(),
                        Settings.System.SCREEN_BRIGHTNESS, 0);
        brightnessSeekbar.setProgress(brightness);
        brightnessSeekbar.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener() {
            @Override
            public void onProgressChanged(SeekBar seekBar, int progress, boolean fromUser) {

                if(checkSystemWritePermission()) {
                    int screenBrightnessValue = progress*225/100;
                    Settings.System.putInt(getActivity().getContentResolver(),
                            Settings.System.SCREEN_BRIGHTNESS, screenBrightnessValue);
                }
            }
            @Override
            public void onStartTrackingTouch(SeekBar seekBar) { }
            @Override
            public void onStopTrackingTouch(SeekBar seekBar) { }
        });

    }

    @Override
    public void onStop() {
        EventBus.getDefault().unregister(this);
        super.onStop();
    }

    @Override
    public void onDestroyView() {
        cancelNextEpisodeCountdown();
        if (mCustomPlayerViewModel != null) mCustomPlayerViewModel.release();
        markerGeneration++;
        markerHandler.removeCallbacks(markerTicker);
        if (markerCall != null) markerCall.cancel();
        markerCall = null;
        playbackMarkers = java.util.Collections.emptyList();
        localSubtitleGeneration++;
        for (LocalSubtitleFile file : importedSubtitles) file.delete();
        importedSubtitles.clear();
        localSubtitle = null;
        localSubtitleSelected = false;
        done = false;
        super.onDestroyView();
    }

    @Subscribe
    public void onCastSessionStartedEvent(CastSessionStartedEvent event) {
        Log.v("V","onCastSessionStartedEvent");
        ExoPlayer mExoPlayer = mCustomPlayerViewModel.getExoPlayer();
        if (mExoPlayer != null) {

            long currentPosition = mExoPlayer.getCurrentPosition();
            if (currentPosition > 0) {
                int position = (int) currentPosition;
                mCustomPlayerViewModel.loadMedia(position, true);
            }
        }
    }

    @Subscribe
    public void onCastSessionEndedEvent(CastSessionEndedEvent event) {
        ExoPlayer mExoPlayer = mCustomPlayerViewModel.getExoPlayer();
        SimpleExoPlayerView mSimpleExoPlayerView = mCustomPlayerViewModel.getSimpleExoPlayerView();
        if (mExoPlayer != null) {
            long time = mExoPlayer.getDuration() - event.getSessionRemainingTime();
            if (time > 0) {
                mCustomPlayerViewModel.setIsInProgress(true);
                mExoPlayer.seekTo(time);
                mExoPlayer.setPlayWhenReady(true);
            }
        }
        if (mSimpleExoPlayerView != null) {
            if (!mSimpleExoPlayerView.getUseController()) {
                mSimpleExoPlayerView.setUseController(true);
            }
        }
    }


    @Nullable
    private Bundle getUrlExtra() {
        Bundle bundle = getArguments();
        if (bundle != null) {
            return bundle;
        }
        return null;
    }
    public class LanguageAdapter extends  RecyclerView.Adapter<LanguageAdapter.LanguageHolder>{

        @Override
        public LanguageHolder onCreateViewHolder(ViewGroup parent, int viewType) {
            View v = LayoutInflater.from(parent.getContext()).inflate(R.layout.item_language ,parent, false);
            LanguageHolder mh = new LanguageHolder(v);
            return mh;
        }
        @Override
        public void onBindViewHolder(LanguageHolder holder, final int position) {
            holder.text_view_item_language.setText(languages.get(position).getLanguage());
            Picasso.with(getActivity()).load(languages.get(position).getImage()).into(holder.image_view_item_language);
            if (languages.get(position).getSelected()==null){
                languages.get(position).setSelected(false);
            }
            /*if ( selectedLanguage == languages.get(position).getId()){
                for (int i = 0; i <languages.size(); i++) {
                    languages.get(i).setSelected(false);
                }
                languages.get(position).setSelected(true);
                subtitles.clear();
                for (int i = 0; i <  languages.get(position).getSubtitles().size(); i++) {
                    subtitles.add(languages.get(position).getSubtitles().get(i));
                }
               // subtitleAdapter.notifyDataSetChanged();
                //SelectCurrentSubtitle();
            }*/
            if (languages.get(position).getSelected()){
                holder.linear_layout_item_language.setBackgroundColor(Color.parseColor("#101e33"));
                holder.relative_layout_item_language_indector.setVisibility(View.VISIBLE);
            }else{
                holder.linear_layout_item_language.setBackgroundColor(Color.parseColor("#081528"));
                holder.relative_layout_item_language_indector.setVisibility(View.GONE);
            }
            holder.linear_layout_item_language.setOnClickListener(v->{
                for (int i = 0; i <languages.size(); i++) {
                    languages.get(i).setSelected(false);
                }
                languages.get(position).setSelected(true);
                notifyDataSetChanged();
                subtitles.clear();
                for (int i = 0; i <  languages.get(position).getSubtitles().size(); i++) {
                    subtitles.add(languages.get(position).getSubtitles().get(i));
                }
                selectedLanguage =languages.get(position).getId();
                subtitleAdapter.notifyDataSetChanged();
            });
        }
        @Override
        public int getItemCount() {
            return languages.size();
        }
        public class LanguageHolder extends RecyclerView.ViewHolder {
            private final ImageView image_view_item_language;
            private final TextView text_view_item_language;
            private final LinearLayout linear_layout_item_language;
            private final RelativeLayout relative_layout_item_language_indector;

            public LanguageHolder(View itemView) {
                super(itemView);
                this.text_view_item_language =  (TextView) itemView.findViewById(R.id.text_view_item_language);
                this.image_view_item_language =  (ImageView) itemView.findViewById(R.id.image_view_item_language);
                this.linear_layout_item_language =  (LinearLayout) itemView.findViewById(R.id.linear_layout_item_language);
                this.relative_layout_item_language_indector =  (RelativeLayout) itemView.findViewById(R.id.relative_layout_item_language_indector);
            }
        }
    }
    public class SubtitleAdapter extends  RecyclerView.Adapter<SubtitleAdapter.SubtitleHolder>{

        @Override
        public SubtitleHolder onCreateViewHolder(ViewGroup parent, int viewType) {
            View v = LayoutInflater.from(parent.getContext()).inflate(R.layout.item_subtitle ,parent, false);
            SubtitleHolder mh = new SubtitleHolder(v);
            return mh;
        }
        @Override
        public void onBindViewHolder(SubtitleHolder holder, final int position) {
            holder.text_view_item_subtitle.setText("زیرنویس " + (position + 1) + " • " + String.valueOf(subtitles.get(position).getType()).toUpperCase(java.util.Locale.ROOT));
            if (subtitles.get(position).getSelected()==null){
                subtitles.get(position).setSelected(false);
            }
            if (subtitles.get(position).getSelected()){
                holder.text_view_item_subtitle.setTextColor(Color.parseColor("#081528"));
                holder.text_view_item_subtitle.setBackgroundColor(Color.parseColor("#FFFFFF"));
            }else{
                holder.text_view_item_subtitle.setTextColor(Color.parseColor("#FFFFFF"));
                holder.text_view_item_subtitle.setBackgroundColor(Color.parseColor("#081528"));
            }
            holder.linear_layout_item_subtitle.setOnClickListener(v -> {
                for (int i = 0; i <subtitles.size(); i++) {
                    subtitles.get(i).setSelected(false);
                }
                switch_button_dialog_subtitle.setChecked(true);
                pref.setString("subtitle_enabled", "TRUE");
                localSubtitleSelected = false;
                mCustomPlayerViewModel.selectExternalSubtitle(subtitles.get(position));
                setSubtitleView();
                subtitles.get(position).setSelected(true);
                pref.setInt("subtitle_default_language",selectedLanguage);
                notifyDataSetChanged();
            });
        }
        @Override
        public int getItemCount() {
            return subtitles.size();
        }
        public class SubtitleHolder extends RecyclerView.ViewHolder {
            private final TextView text_view_item_subtitle;
            private final LinearLayout linear_layout_item_subtitle;

            public SubtitleHolder(View itemView) {
                super(itemView);
                this.text_view_item_subtitle =  (TextView) itemView.findViewById(R.id.text_view_item_subtitle);
                this.linear_layout_item_subtitle =  (LinearLayout) itemView.findViewById(R.id.linear_layout_item_subtitle);
            }
        }
    }
    private boolean checkSystemWritePermission() {
        boolean permission;
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            permission = Settings.System.canWrite(getActivity());
        } else {
            permission = ContextCompat.checkSelfPermission(getActivity(), android.Manifest.permission.WRITE_SETTINGS) == PackageManager.PERMISSION_GRANTED;
        }
        if (!permission) {
            if (android.os.Build.VERSION.SDK_INT >= android.os.Build.VERSION_CODES.M) {
                Intent intent = new Intent(Settings.ACTION_MANAGE_WRITE_SETTINGS);
                intent.setData(Uri.parse("package:" + getActivity().getPackageName()));
                startActivityForResult(intent, 45638);
            } else {
                ActivityCompat.requestPermissions(getActivity(), new String[]{android.Manifest.permission.WRITE_SETTINGS}, 45638);
            }
        }
        return permission;
    }
}
