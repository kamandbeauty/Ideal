package com.movieboxtv.app.ui.player;

import org.junit.Test;
import static org.junit.Assert.*;

public class LocalSubtitleFileTest {
    @Test public void acceptsSupportedSubtitleExtensions() {
        assertEquals("srt", LocalSubtitleFile.extension("movie.SRT"));
        assertEquals("vtt", LocalSubtitleFile.extension("movie.vtt"));
        assertEquals("ass", LocalSubtitleFile.extension("movie.ass"));
        assertEquals("ssa", LocalSubtitleFile.extension("movie.ssa"));
    }
    @Test public void rejectsOtherFiles() {
        assertEquals("", LocalSubtitleFile.extension("movie.srt.exe"));
        assertEquals("", LocalSubtitleFile.extension("movie.mp4"));
        assertEquals("", LocalSubtitleFile.extension("movie"));
        assertEquals("", LocalSubtitleFile.extension(null));
    }
}
