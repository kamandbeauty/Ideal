package com.kamandbeauty.apartmentyar;

import android.content.Context;
import android.print.PrintAttributes;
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
                manager.print(name, getBridge().getWebView().createPrintDocumentAdapter(name), attributes);
                call.resolve();
            } catch (Exception ex) {
                call.reject("Unable to open Android print service", ex);
            }
        });
    }
}
