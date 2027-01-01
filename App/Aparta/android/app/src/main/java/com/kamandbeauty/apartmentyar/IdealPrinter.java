package com.kamandbeauty.apartmentyar;

import android.content.Context;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PageRange;
import android.os.CancellationSignal;
import android.os.ParcelFileDescriptor;
import android.os.Bundle;
import android.print.PrintManager;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

@CapacitorPlugin(name = "IdealPrinter")
public class IdealPrinter extends Plugin {
    @PluginMethod
    public void print(PluginCall call) {
        String name = call.getString("name", "Apartment-yar");
        String format = call.getString("format", "a4");
        getActivity().runOnUiThread(() -> {
            try {
                PrintManager manager = (PrintManager) getActivity().getSystemService(Context.PRINT_SERVICE);
                if (manager == null) { call.reject("Printing service is unavailable"); return; }
                PrintAttributes.MediaSize media = PrintAttributes.MediaSize.ISO_A4;
                if ("thermal58".equals(format)) media = new PrintAttributes.MediaSize("ROLL58", "58 mm receipt", 2283, 7874);
                if ("thermal80".equals(format)) media = new PrintAttributes.MediaSize("ROLL80", "80 mm receipt", 3150, 7874);
                PrintAttributes attributes = new PrintAttributes.Builder().setMediaSize(media).setColorMode("a4".equals(format) ? PrintAttributes.COLOR_MODE_COLOR : PrintAttributes.COLOR_MODE_MONOCHROME).build();
                PrintDocumentAdapter delegate = getBridge().getWebView().createPrintDocumentAdapter(name);
                PrintDocumentAdapter adapter = new PrintDocumentAdapter() {
                    @Override public void onStart() { delegate.onStart(); }
                    @Override public void onLayout(PrintAttributes oldAttributes, PrintAttributes newAttributes, CancellationSignal cancellationSignal, LayoutResultCallback callback, Bundle extras) {
                        delegate.onLayout(oldAttributes, newAttributes, cancellationSignal, callback, extras);
                    }
                    @Override public void onWrite(PageRange[] pages, ParcelFileDescriptor destination, CancellationSignal cancellationSignal, WriteResultCallback callback) {
                        delegate.onWrite(pages, destination, cancellationSignal, callback);
                    }
                    @Override public void onFinish() {
                        try { delegate.onFinish(); } finally { call.resolve(); }
                    }
                };
                manager.print(name, adapter, attributes);
            } catch (Exception ex) {
                call.reject("Unable to open Android print service", ex);
            }
        });
    }
}
