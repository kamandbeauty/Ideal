package com.movieboxtv.app.ui.player;

/** Local VOD resume policy. Negative duration denotes unknown duration. */
final class ResumePolicy {
    static final long MIN_POSITION_MS = 5000L;
    static final long END_MARGIN_MS = 30000L;

    private ResumePolicy() {}

    static String formatPosition(long positionMs) {
        long seconds = Math.max(0L, positionMs) / 1000L;
        return String.format(java.util.Locale.ROOT, "%02d:%02d:%02d",
                seconds / 3600L, (seconds / 60L) % 60L, seconds % 60L);
    }

    static boolean finished(long position, long duration) {
        return duration > 0 && position >= duration - Math.min(END_MARGIN_MS, duration / 10);
    }

    static boolean shouldSave(long position, long duration) {
        return position >= MIN_POSITION_MS && !finished(position, duration);
    }

    static String key(String account, String kind, int id, boolean live) {
        if (live || id <= 0 || kind == null || kind.trim().isEmpty()) return null;
        return (account == null || account.trim().isEmpty() ? "guest" : account)
                + ":" + kind + ":" + id;
    }
}
