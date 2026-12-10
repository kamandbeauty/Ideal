package com.movieboxtv.app.ui.activities;

import java.text.Normalizer;
import java.util.Locale;

/** Keep the original spelling for the legacy server, normalize comparison keys locally. */
final class SearchQuery {
    private SearchQuery() {}

    static String clean(String value) {
        if (value == null) return "";
        return value.replaceAll("[\\s\\p{Z}]+", " ").trim();
    }

    static String key(String value) {
        String normalized = Normalizer.normalize(clean(value), Normalizer.Form.NFKC)
                .replace('\u064a', '\u06cc')
                .replace('\u0649', '\u06cc')
                .replace('\u0643', '\u06a9')
                .replace("\u0640", "")
                .replace("\u200c", " ")
                .replaceAll("[\\u064B-\\u065F\\u0670]", "");
        StringBuilder result = new StringBuilder(normalized.length());
        for (int i = 0; i < normalized.length(); i++) {
            char ch = normalized.charAt(i);
            if (ch >= '\u0660' && ch <= '\u0669') ch = (char) ('0' + ch - '\u0660');
            else if (ch >= '\u06f0' && ch <= '\u06f9') ch = (char) ('0' + ch - '\u06f0');
            result.append(ch);
        }
        return clean(result.toString()).toLowerCase(Locale.ROOT);
    }
}
