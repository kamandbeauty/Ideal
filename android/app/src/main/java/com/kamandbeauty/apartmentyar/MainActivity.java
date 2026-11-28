package com.kamandbeauty.apartmentyar;

import android.os.Bundle;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(IdealPrinter.class);
        super.onCreate(savedInstanceState);
    }
}
