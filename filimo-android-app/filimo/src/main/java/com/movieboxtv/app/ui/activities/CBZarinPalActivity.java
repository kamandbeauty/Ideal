package com.movieboxtv.app.ui.activities;

import android.os.Bundle;
import androidx.appcompat.app.AppCompatActivity;
import com.movieboxtv.app.Provider.PrefManager;
import com.movieboxtv.app.services.ToastMsg;

/** Legacy deep link cannot prove payment; never activate subscription from client callback. */
public class CBZarinPalActivity extends AppCompatActivity {
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        new PrefManager(getApplicationContext()).remove("SUBSCRIBED_DAYS_PURCHASE");
        new ToastMsg(getApplicationContext()).toastIconError("تأیید پرداخت از این مسیر امکان‌پذیر نیست. وضعیت سفارش را از پشتیبانی پیگیری کنید.");
        finish();
    }
}
