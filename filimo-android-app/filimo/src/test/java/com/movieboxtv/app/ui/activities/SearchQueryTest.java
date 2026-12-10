package com.movieboxtv.app.ui.activities;

import org.junit.Test;
import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertNotEquals;

public class SearchQueryTest {
    @Test public void arabicAndPersianLettersMatch() {
        assertEquals(SearchQuery.key("كيان"), SearchQuery.key("کیان"));
    }
    @Test public void digitsAndLatinCaseMatch() {
        assertEquals(SearchQuery.key("Film ۱۲"), SearchQuery.key("FILM ١٢"));
    }
    @Test public void spacingAndDiacriticsMatch() {
        assertEquals(SearchQuery.key("  سَریال\u00a0 جدید "), SearchQuery.key("سریال جدید"));
        assertEquals(SearchQuery.key("فیلم\u200cجدید"), SearchQuery.key("فیلم جدید"));
    }
    @Test public void originalServerSpellingPreserved() {
        assertEquals("كيان", SearchQuery.clean("  كيان "));
        assertEquals("", SearchQuery.clean(null));
        assertNotEquals(SearchQuery.key("فیلم ۱"), SearchQuery.key("فیلم ۲"));
    }
}
