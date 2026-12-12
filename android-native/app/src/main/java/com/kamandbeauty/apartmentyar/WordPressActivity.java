package com.kamandbeauty.apartmentyar;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.view.Gravity;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.TextView;

// Keep WordPress credentials in the user's trusted browser during migration.
public final class WordPressActivity extends Activity {
    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        getSharedPreferences("secure-session", MODE_PRIVATE).edit().clear().apply();
        LinearLayout layout = new LinearLayout(this);
        layout.setOrientation(LinearLayout.VERTICAL);
        layout.setGravity(Gravity.CENTER);
        TextView heading = new TextView(this);
        heading.setText("آپارتمان‌یار");
        heading.setTextSize(25);
        layout.addView(heading);
        Button open = new Button(this);
        open.setText("باز کردن پنل جاوید در مرورگر");
        open.setOnClickListener(v -> {
            try {
                startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse("https://javiiid.ir/?ideal_app=1")));
            } catch (ActivityNotFoundException missing) {
                heading.setText("مرورگر در دسترس نیست");
            }
        });
        layout.addView(open);
        setContentView(layout);
    }
}
