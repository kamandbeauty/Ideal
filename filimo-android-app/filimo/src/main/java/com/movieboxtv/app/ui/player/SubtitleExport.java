package com.movieboxtv.app.ui.player;

import android.content.Context;
import android.net.Uri;
import com.movieboxtv.app.entity.Subtitle;
import java.io.*;
import java.util.concurrent.TimeUnit;
import okhttp3.*;

final class SubtitleExport {
    private static final OkHttpClient CLIENT = new OkHttpClient.Builder()
            .followRedirects(false).followSslRedirects(false)
            .connectTimeout(10, TimeUnit.SECONDS).readTimeout(15, TimeUnit.SECONDS)
            .callTimeout(30, TimeUnit.SECONDS).build();
    private SubtitleExport() {}

    static String type(Subtitle item) {
        return item == null ? "" : LocalSubtitleFile.extension("subtitle." + item.getType());
    }

    static boolean eligible(Subtitle item) {
        if (item == null || !item.isDownloadAllowed() || type(item).isEmpty() || item.getUrl() == null) return false;
        HttpUrl url = HttpUrl.parse(item.getUrl());
        return url != null && url.isHttps() && url.username().isEmpty() && url.password().isEmpty();
    }

    static File fetch(Context context, Subtitle item) throws IOException {
        if (!eligible(item)) throw new IOException("Export unavailable");
        File temporary = File.createTempFile("filmaro_export_", "." + type(item), context.getCacheDir());
        boolean completed = false;
        try {
            try (Response response = CLIENT.newCall(new Request.Builder().url(item.getUrl()).get().build()).execute()) {
                ResponseBody body = response.body();
                if (!response.isSuccessful() || body == null || body.contentLength() > LocalSubtitleFile.MAX_BYTES)
                    throw new IOException("Subtitle unavailable");
                try (InputStream input = body.byteStream(); OutputStream output = new FileOutputStream(temporary)) {
                    copyBounded(input, output);
                }
            }
            completed = true;
            return temporary;
        } finally {
            if (!completed) temporary.delete();
        }
    }

    static void write(Context context, File temporary, Uri destination) throws IOException {
        if (destination == null || !"content".equals(destination.getScheme())) throw new IOException("Invalid destination");
        try (InputStream input = new FileInputStream(temporary);
             OutputStream output = context.getContentResolver().openOutputStream(destination, "w")) {
            if (output == null) throw new IOException("Destination unavailable");
            copyBounded(input, output);
        }
    }

    static long copyBounded(InputStream input, OutputStream output) throws IOException {
        byte[] buffer = new byte[8192];
        long total = 0;
        int read;
        while ((read = input.read(buffer)) != -1) {
            if (Thread.currentThread().isInterrupted()) throw new InterruptedIOException();
            total += read;
            if (total > LocalSubtitleFile.MAX_BYTES) throw new IOException("Subtitle too large");
            output.write(buffer, 0, read);
        }
        if (total == 0) throw new IOException("Empty subtitle");
        return total;
    }
}
