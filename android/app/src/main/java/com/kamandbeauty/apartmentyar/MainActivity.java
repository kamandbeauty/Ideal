package com.kamandbeauty.apartmentyar;

import android.app.AlertDialog;
import android.os.Bundle;
import android.widget.Toast;
import com.getcapacitor.BridgeActivity;
import com.farsitel.bazaar.updater.BazaarUpdater;
import com.farsitel.bazaar.updater.NewVersionState;

public class MainActivity extends BridgeActivity {
    private boolean updateChecked = false;

    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(IdealPrinter.class);
        super.onCreate(savedInstanceState);
    }

    @Override
    public void onResume() {
        super.onResume();
        if (updateChecked) return;
        updateChecked = true;
        try {
            BazaarUpdater.getNewVersionState(this, result -> runOnUiThread(() -> {
                if (isFinishing() || isDestroyed() || !getLifecycle().getCurrentState().isAtLeast(androidx.lifecycle.Lifecycle.State.RESUMED)) {
                    updateChecked = false;
                    return;
                }
                NewVersionState state = result.getState();
                if (state == NewVersionState.UNKNOWN) {
                    BazaarUpdater.getLastUpdateState(this, legacy -> runOnUiThread(() -> {
                        if (isFinishing() || isDestroyed() || !getLifecycle().getCurrentState().isAtLeast(androidx.lifecycle.Lifecycle.State.RESUMED)) {
                            updateChecked = false;
                            return;
                        }
                        if (legacy.isUpdateNeeded()) new AlertDialog.Builder(this)
                            .setTitle("نسخه جدید آپارتمان‌یار")
                            .setMessage("نسخه جدید در بازار در دسترس است. آیا برنامه را به‌روزرسانی می‌کنید؟")
                            .setNegativeButton("بعداً", (dialog, which) -> {})
                            .setPositiveButton("به‌روزرسانی", (dialog, which) -> openBazaarUpdate())
                            .show();
                    }));
                    return;
                }
                if (state != NewVersionState.NEW_VERSION_AVAILABLE && state != NewVersionState.NEW_VERSION_DOWNLOADED) return;
                new AlertDialog.Builder(this)
                    .setTitle("نسخه جدید آپارتمان‌یار")
                    .setMessage(state == NewVersionState.NEW_VERSION_DOWNLOADED
                        ? "نسخه جدید آماده نصب است. آیا نصب شود؟"
                        : "نسخه جدید در بازار در دسترس است. آیا برنامه را به‌روزرسانی می‌کنید؟")
                    .setNegativeButton("بعداً", (dialog, which) -> {})
                    .setPositiveButton("به‌روزرسانی", (dialog, which) -> {
                        try {
                            if (state == NewVersionState.NEW_VERSION_DOWNLOADED) {
                                BazaarUpdater.installDownloadedUpdate(this, install -> {
                                    if (!install.isSuccess()) runOnUiThread(() -> {
                                        if (!isFinishing() && !isDestroyed()) openBazaarUpdate();
                                    });
                                });
                            } else openBazaarUpdate();
                        } catch (RuntimeException error) { showUpdateError(); }
                    }).show();
            }));
        } catch (RuntimeException error) {
            // Updating is optional; the apartment management portal remains usable.
        }
    }

    private void openBazaarUpdate() {
        try { BazaarUpdater.updateApplication(this); }
        catch (RuntimeException error) { showUpdateError(); }
    }

    private void showUpdateError() {
        Toast.makeText(this, "بازار در دسترس نیست؛ بعداً دوباره امتحان کنید.", Toast.LENGTH_SHORT).show();
    }
}
