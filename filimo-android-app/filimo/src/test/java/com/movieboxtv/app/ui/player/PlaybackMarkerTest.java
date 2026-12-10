package com.movieboxtv.app.ui.player;

import org.junit.Test;
import static org.junit.Assert.*;

public class PlaybackMarkerTest {
    @Test public void onlyActiveInsideValidInterval() {
        PlaybackMarker intro = new PlaybackMarker("intro", 10000, 40000);
        assertFalse(intro.active(9999, 90000));
        assertTrue(intro.active(10000, 90000));
        assertTrue(intro.active(39999, 90000));
        assertFalse(intro.active(40000, 90000));
        assertFalse(intro.active(20000, 30000));
        assertFalse(intro.active(20000, -1));
    }

    @Test public void rejectsInvalidMarkers() {
        assertFalse(new PlaybackMarker("other",0,5000).valid());
        assertFalse(new PlaybackMarker("intro",-1,5000).valid());
        assertFalse(new PlaybackMarker("intro",5000,5000).valid());
        assertFalse(new PlaybackMarker("recap",0,600001).valid());
        assertTrue(new PlaybackMarker("recap",0,600000).valid());
    }
}
