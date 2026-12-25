package com.smartattendance;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.graphics.Color;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.view.View;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class MainActivity extends Activity {
    private WebView webView;
    private ProgressBar progress;
    private LinearLayout errorPanel;
    private final Handler mainHandler = new Handler(Looper.getMainLooper());
    private final ExecutorService updateExecutor = Executors.newSingleThreadExecutor();
    private boolean updateDialogVisible = false;

    @Override protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Color.rgb(16, 42, 67));
        FrameLayout root = new FrameLayout(this);
        webView = new WebView(this);
        progress = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progress.setMax(100);
        errorPanel = new LinearLayout(this);
        errorPanel.setOrientation(LinearLayout.VERTICAL);
        errorPanel.setPadding(36, 36, 36, 36);
        errorPanel.setGravity(android.view.Gravity.CENTER);
        TextView message = new TextView(this);
        message.setText("Smart Attendance could not connect. Check your internet connection and try again.");
        message.setTextSize(17);
        message.setTextColor(Color.rgb(30, 45, 60));
        Button retry = new Button(this);
        retry.setText("Retry");
        retry.setOnClickListener(v -> checkForUpdatesThenLoad());
        errorPanel.addView(message);
        errorPanel.addView(retry);
        errorPanel.setVisibility(View.GONE);

        root.addView(webView, new FrameLayout.LayoutParams(-1, -1));
        FrameLayout.LayoutParams progressParams = new FrameLayout.LayoutParams(-1, 8, android.view.Gravity.TOP);
        root.addView(progress, progressParams);
        root.addView(errorPanel, new FrameLayout.LayoutParams(-1, -1));
        setContentView(root);

        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setDatabaseEnabled(true);
        settings.setLoadWithOverviewMode(true);
        settings.setUseWideViewPort(true);
        settings.setAllowFileAccess(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);

        webView.setWebViewClient(new WebViewClient() {
            @Override public void onPageFinished(WebView view, String url) {
                errorPanel.setVisibility(View.GONE);
                progress.setVisibility(View.GONE);
            }
            @Override public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    progress.setVisibility(View.GONE);
                    errorPanel.setVisibility(View.VISIBLE);
                }
            }
        });
        webView.setWebChromeClient(new WebChromeClient() {
            @Override public void onProgressChanged(WebView view, int newProgress) {
                progress.setProgress(newProgress);
                progress.setVisibility(newProgress >= 100 ? View.GONE : View.VISIBLE);
            }
        });

        if (state == null) {
            checkForUpdatesThenLoad();
        } else {
            webView.restoreState(state);
            checkForUpdatesOnly();
        }
    }

    private int installedVersionCode() {
        try {
            return getPackageManager().getPackageInfo(getPackageName(), 0).versionCode;
        } catch (Exception ignored) {
            return 0;
        }
    }

    private void checkForUpdatesThenLoad() {
        errorPanel.setVisibility(View.GONE);
        progress.setVisibility(View.VISIBLE);
        checkForUpdatesOnly();
    }

    private void checkForUpdatesOnly() {
        updateExecutor.execute(() -> {
            JSONObject release = null;
            HttpURLConnection connection = null;
            try {
                URL url = new URL(BuildConfig.API_BASE_URL + "/api/app-version.php");
                connection = (HttpURLConnection) url.openConnection();
                connection.setRequestMethod("GET");
                connection.setConnectTimeout(5000);
                connection.setReadTimeout(5000);
                connection.setRequestProperty("Accept", "application/json");
                int status = connection.getResponseCode();
                InputStream stream = status >= 200 && status < 300
                    ? connection.getInputStream() : connection.getErrorStream();
                if (stream != null && status >= 200 && status < 300) {
                    StringBuilder body = new StringBuilder();
                    try (BufferedReader reader = new BufferedReader(new InputStreamReader(stream, "UTF-8"))) {
                        String line;
                        while ((line = reader.readLine()) != null) body.append(line);
                    }
                    JSONObject json = new JSONObject(body.toString());
                    if (json.optBoolean("available", false)) release = json;
                }
            } catch (Exception ignored) {
                // Keep the app usable when the update service is temporarily unreachable.
            } finally {
                if (connection != null) connection.disconnect();
            }

            final JSONObject result = release;
            mainHandler.post(() -> handleUpdateResult(result));
        });
    }

    private void handleUpdateResult(JSONObject release) {
        if (isFinishing() || isDestroyed()) return;
        int installed = installedVersionCode();

        if (release == null) {
            if (webView.getUrl() == null) loadApp();
            return;
        }

        int latest = release.optInt("version_code", 0);
        int minimum = release.optInt("min_supported_version_code", 1);
        boolean force = release.optBoolean("force_update", false);
        String apkUrl = release.optString("apk_url", "");
        String version = release.optString("version_name", "new version");
        String notes = release.optString("update_notes", "A new version is available.");

        boolean belowMinimum = installed < minimum;
        boolean forcedRelease = force && installed < latest;
        boolean updateAvailable = latest > installed;

        if (belowMinimum || forcedRelease || updateAvailable) {
            boolean mandatory = belowMinimum || forcedRelease;
            showUpdateDialog(version, notes, apkUrl, mandatory);
        } else if (webView.getUrl() == null) {
            loadApp();
        }
    }

    private void showUpdateDialog(String version, String notes, String apkUrl, boolean mandatory) {
        if (updateDialogVisible) return;
        updateDialogVisible = true;
        AlertDialog.Builder builder = new AlertDialog.Builder(this)
            .setTitle(mandatory ? "Update required" : "SmartAttend update available")
            .setMessage("Version " + version + "\\n\\n" + notes)
            .setCancelable(!mandatory)
            .setPositiveButton("Download Update", (d, which) -> {
                try {
                    Intent intent = new Intent(Intent.ACTION_VIEW, Uri.parse(apkUrl));
                    startActivity(intent);
                } catch (Exception ignored) {
                    if (!mandatory) loadApp();
                }
                if (mandatory) finish();
                else if (webView.getUrl() == null) loadApp();
            });
        if (!mandatory) {
            builder.setNegativeButton("Later", (d, which) -> {
                if (webView.getUrl() == null) loadApp();
            });
        }
        AlertDialog dialog = builder.create();
        dialog.setOnDismissListener(d -> {
            updateDialogVisible = false;
            if (!mandatory && webView.getUrl() == null) loadApp();
        });
        dialog.show();
    }

    private void loadApp() {
        errorPanel.setVisibility(View.GONE);
        progress.setVisibility(View.VISIBLE);
        webView.loadUrl(BuildConfig.API_BASE_URL + "/");
    }

    @Override protected void onSaveInstanceState(Bundle outState) {
        webView.saveState(outState);
        super.onSaveInstanceState(outState);
    }

    @Override public void onBackPressed() {
        if (webView != null && webView.canGoBack()) webView.goBack();
        else super.onBackPressed();
    }

    @Override protected void onDestroy() {
        updateExecutor.shutdownNow();
        if (webView != null) {
            webView.loadUrl("about:blank");
            webView.stopLoading();
            webView.destroy();
        }
        super.onDestroy();
    }
}
