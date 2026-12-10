package com.movieboxtv.app.ui.player;

import android.content.Context;
import android.net.Uri;
import android.database.Cursor;
import android.provider.OpenableColumns;
import com.movieboxtv.app.entity.Subtitle;
import java.io.*;
import java.util.Locale;

final class LocalSubtitleFile {
    static final long MAX_BYTES = 5L * 1024 * 1024;
    final File file;
    final String name;
    final Subtitle subtitle;

    private LocalSubtitleFile(File file, String name, String type) {
        this.file = file;
        this.name = name;
        this.subtitle = Subtitle.local(Uri.fromFile(file).toString(), type);
    }

    static String extension(String name) {
        if (name == null) return "";
        int dot = name.lastIndexOf('.');
        if (dot < 0) return "";
        String ext = name.substring(dot + 1).toLowerCase(Locale.ROOT);
        return "srt".equals(ext) || "vtt".equals(ext) || "ass".equals(ext) || "ssa".equals(ext) ? ext : "";
    }

    static LocalSubtitleFile read(Context context, Uri uri) throws IOException {
        if (uri == null || !"content".equals(uri.getScheme())) throw new IOException("Invalid document URI");
        String name = null;
        try (Cursor cursor = context.getContentResolver().query(uri, new String[]{OpenableColumns.DISPLAY_NAME}, null, null, null)) {
            if (cursor != null && cursor.moveToFirst()) name = cursor.getString(0);
        }
        String type = extension(name);
        if (type.isEmpty()) throw new IOException("Unsupported subtitle extension");
        File file = File.createTempFile("filmaro_caption_", "." + type, context.getCacheDir());
        boolean complete = false;
        try (InputStream input = context.getContentResolver().openInputStream(uri);
             OutputStream output = new FileOutputStream(file)) {
            if (input == null) throw new IOException("Document unavailable");
            byte[] bytes = new byte[8192];
            long total = 0;
            int read;
            while ((read = input.read(bytes)) != -1) {
                if (Thread.currentThread().isInterrupted()) throw new InterruptedIOException();
                total += read;
                if (total > MAX_BYTES) throw new IOException("Subtitle too large");
                output.write(bytes, 0, read);
            }
            if (total == 0) throw new IOException("Empty subtitle");
            complete = true;
            return new LocalSubtitleFile(file, name, type);
        } finally {
            if (!complete) file.delete();
        }
    }

    void delete() { file.delete(); }
}
