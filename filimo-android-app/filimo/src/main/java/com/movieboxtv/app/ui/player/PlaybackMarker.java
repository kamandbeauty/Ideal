package com.movieboxtv.app.ui.player;

import com.movieboxtv.app.BuildConfig;
import java.io.IOException;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.TimeUnit;
import okhttp3.*;
import org.json.*;

final class PlaybackMarker {
    final String kind;
    final long startMs;
    final long endMs;

    PlaybackMarker(String kind, long startMs, long endMs) {
        this.kind = kind;
        this.startMs = startMs;
        this.endMs = endMs;
    }

    boolean valid() {
        return ("intro".equals(kind) || "recap".equals(kind))
                && startMs >= 0 && endMs > startMs && endMs <= 86400000L
                && endMs - startMs <= 600000L;
    }

    boolean active(long position, long duration) {
        return valid() && duration > 0 && endMs < duration
                && position >= startMs && position < endMs;
    }

    interface Result { void loaded(List<PlaybackMarker> markers); }

    private static final OkHttpClient CLIENT = new OkHttpClient.Builder()
            .followRedirects(false).followSslRedirects(false)
            .connectTimeout(5, TimeUnit.SECONDS).readTimeout(5, TimeUnit.SECONDS)
            .callTimeout(8, TimeUnit.SECONDS).build();

    static Call load(String kind, int id, Result result) {
        if (id <= 0 || !("movie".equals(kind) || "episode".equals(kind))) return null;
        HttpUrl base = HttpUrl.parse(BuildConfig.VOD_REGION_URL);
        if (base == null || !base.isHttps()) return null;
        List<String> segments = base.pathSegments();
        int last = segments.size()-1;
        if (!"playback-region".equals(segments.get(last))) return null;
        HttpUrl url = base.newBuilder().removePathSegment(last)
                .addPathSegment("playback-markers").addPathSegment(kind)
                .addPathSegment(String.valueOf(id)).build();
        Call call = CLIENT.newCall(new Request.Builder().url(url).get().build());
        call.enqueue(new Callback() {
            public void onFailure(Call c, IOException e) { result.loaded(new ArrayList<>()); }
            public void onResponse(Call c, Response response) {
                List<PlaybackMarker> markers = new ArrayList<>();
                try (Response close = response) {
                    if (close.isSuccessful() && close.body() != null) {
                        // The API has at most two markers. Bound the response before parsing.
                        JSONArray items = new JSONObject(close.peekBody(16384).string()).optJSONArray("items");
                        if (items != null && items.length() <= 2) {
                            for (int i=0;i<items.length();i++) {
                                JSONObject item = items.getJSONObject(i);
                                PlaybackMarker marker = new PlaybackMarker(item.getString("kind"),item.getLong("start_ms"),item.getLong("end_ms"));
                                if (marker.valid()) markers.add(marker);
                            }
                        }
                    }
                } catch (Exception ignored) { markers.clear(); }
                if (markers.size()==2) {
                    PlaybackMarker a=markers.get(0), b=markers.get(1);
                    if (a.kind.equals(b.kind) || (a.startMs < b.endMs && b.startMs < a.endMs)) markers.clear();
                }
                result.loaded(markers);
            }
        });
        return call;
    }
}
