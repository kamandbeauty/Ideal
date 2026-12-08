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
        getActivity().runOnUiThread(() -> {
            try {
                PrintManager manager = (PrintManager) getActivity().getSystemService(Context.PRINT_SERVICE);
                if (manager == null) { call.reject("Printing service is unavailable"); return; }
                PrintAttributes attributes = new PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.ISO_A4).build();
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
