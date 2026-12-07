package com.kamandbeauty.apartmentyar;

import java.io.IOException;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;
import java.util.List;
import java.util.zip.ZipEntry;
import java.util.zip.ZipOutputStream;

final class NativeSpreadsheet {
    static final String MIME = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";
    private static final String NS = "http://schemas.openxmlformats.org/spreadsheetml/2006/main";
    private static final String REL = "http://schemas.openxmlformats.org/officeDocument/2006/relationships";
    private static final String PACKAGE_REL = "http://schemas.openxmlformats.org/package/2006/relationships";
    private static final String XML = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>";

    private NativeSpreadsheet() { }

    static void write(OutputStream output, List<? extends List<?>> rows) throws IOException {
        try (ZipOutputStream zip = new ZipOutputStream(output)) {
            add(zip, "[Content_Types].xml",
                "<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\">"
                + "<Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/>"
                + "<Default Extension=\"xml\" ContentType=\"application/xml\"/>"
                + "<Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/>"
                + "<Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>"
                + "</Types>");
            add(zip, "_rels/.rels", relationship("officeDocument", "xl/workbook.xml"));
            add(zip, "xl/workbook.xml", "<workbook xmlns=\"" + NS + "\" xmlns:r=\"" + REL
                + "\"><bookViews><workbookView/></bookViews><sheets><sheet name=\"مانده تفصیلی\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
            add(zip, "xl/_rels/workbook.xml.rels", relationship("worksheet", "worksheets/sheet1.xml"));

            zip.putNextEntry(new ZipEntry("xl/worksheets/sheet1.xml"));
            writeText(zip, XML + "<worksheet xmlns=\"" + NS + "\"><sheetViews><sheetView workbookViewId=\"0\" rightToLeft=\"1\"/></sheetViews><sheetData>");
            int rowNumber = 0;
            for (List<?> row : rows) {
                StringBuilder line = new StringBuilder("<row r=\"").append(++rowNumber).append("\">");
                for (int i = 0; i < row.size(); i++) {
                    Object value = row.get(i);
                    line.append("<c r=\"").append(column(i)).append(rowNumber).append('"');
                    if (value instanceof Number) {
                        line.append("><v>").append(value).append("</v></c>");
                    } else {
                        String text = value == null ? "" : value.toString();
                        line.append(" t=\"inlineStr\"><is><t xml:space=\"preserve\">")
                            .append(escape(text)).append("</t></is></c>");
                    }
                }
                line.append("</row>");
                writeText(zip, line.toString());
            }
            writeText(zip, "</sheetData></worksheet>");
            zip.closeEntry();
        }
    }

    private static String column(int index) {
        StringBuilder name = new StringBuilder();
        for (int n = index + 1; n > 0; n = (n - 1) / 26) name.append((char) ('A' + (n - 1) % 26));
        return name.reverse().toString();
    }

    private static String escape(String text) {
        return text.replaceAll("[^\\x09\\x0a\\x0d\\x20-\\x{d7ff}\\x{e000}-\\x{fffd}\\x{10000}-\\x{10ffff}]", "")
            .replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;");
    }

    private static String relationship(String type, String target) {
        return "<Relationships xmlns=\"" + PACKAGE_REL + "\"><Relationship Id=\"rId1\" Type=\""
            + REL + "/" + type + "\" Target=\"" + target + "\"/></Relationships>";
    }

    private static void add(ZipOutputStream zip, String path, String content) throws IOException {
        zip.putNextEntry(new ZipEntry(path));
        writeText(zip, XML + content);
        zip.closeEntry();
    }

    private static void writeText(OutputStream output, String value) throws IOException {
        output.write(value.getBytes(StandardCharsets.UTF_8));
    }
}
