package com.movieboxtv.app.ui.player;
import com.movieboxtv.app.entity.Subtitle;
import org.junit.Test;
import java.io.*;
import static org.junit.Assert.*;

public class SubtitleExportTest {
    @Test public void defaultLocalModelCannotBeExported() {
        assertFalse(SubtitleExport.eligible(Subtitle.local("https://example.invalid/file.srt", "srt")));
        assertFalse(SubtitleExport.eligible(null));
    }
    @Test public void copiesSmallFile() throws IOException {
        ByteArrayOutputStream out = new ByteArrayOutputStream();
        assertEquals(3L, SubtitleExport.copyBounded(new ByteArrayInputStream(new byte[]{1,2,3}),out));
        assertArrayEquals(new byte[]{1,2,3},out.toByteArray());
    }
    @Test(expected=IOException.class) public void rejectsEmptyFile() throws IOException {
        SubtitleExport.copyBounded(new ByteArrayInputStream(new byte[0]),new ByteArrayOutputStream());
    }
    @Test(expected=IOException.class) public void rejectsOversizeFile() throws IOException {
        SubtitleExport.copyBounded(new ByteArrayInputStream(new byte[(int) LocalSubtitleFile.MAX_BYTES+1]),new ByteArrayOutputStream());
    }
}
