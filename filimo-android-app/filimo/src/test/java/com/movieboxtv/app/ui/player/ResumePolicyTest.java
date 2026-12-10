package com.movieboxtv.app.ui.player;

import org.junit.Test;
import static org.junit.Assert.*;

public class ResumePolicyTest {
    @Test public void resumeOnlyAfterFiveSeconds() {
        assertFalse(ResumePolicy.shouldSave(4999L, 600000L));
        assertTrue(ResumePolicy.shouldSave(5000L, 600000L));
    }
    @Test public void formatsResumeTime() {
        assertEquals("00:00:48", ResumePolicy.formatPosition(48000L));
        assertEquals("01:01:01", ResumePolicy.formatPosition(3661000L));
        assertEquals("00:00:00", ResumePolicy.formatPosition(-1L));
    }
    @Test public void nearEndClearsProgress() {
        assertTrue(ResumePolicy.finished(570000L, 600000L));
        assertFalse(ResumePolicy.shouldSave(590000L, 600000L));
        assertFalse(ResumePolicy.finished(12000L, -1L));
    }
    @Test public void liveAndMissingIdsAreExcluded() {
        assertNull(ResumePolicy.key("1","episode",42,true));
        assertNull(ResumePolicy.key("1","episode",0,false));
    }
    @Test public void accountsAndContentTypesAreIndependent() {
        assertNotEquals(ResumePolicy.key("1","episode",42,false), ResumePolicy.key("2","episode",42,false));
        assertNotEquals(ResumePolicy.key("1","episode",42,false), ResumePolicy.key("1","movie",42,false));
    }
}
