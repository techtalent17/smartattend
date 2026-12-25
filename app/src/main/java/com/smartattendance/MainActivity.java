package com.smartattendance;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.view.View;
import android.webkit.PermissionRequest;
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
import android.widget.Toast;

import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class MainActivity extends Activity {
    private static final int CAMERA_PERMISSION_REQUEST = 4102;
    private static final String CAMERA_RESOURCE = PermissionRequest.RESOURCE_VIDEO_CAPTURE;

    private WebView webView;
    private ProgressBar progress;
    private LinearLayout errorPanel;
    private final Handler mainHandler = new Handler(Looper.getMainLooper());
    private final ExecutorService updateExecutor = Executors.newSingleThreadExecutor();
    private PermissionRequest pendingCameraRequest;
    private boolean updateDialogVisible = false;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Color.rgb(16, 29, 58));
        getWindow().setNavigationBarColor(Color.rgb(16, 29, 58));

        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.rgb(16, 29, 58));
        WindowCompat.setDecorFitsSystemWindows(getWindow(), false);
        ViewCompat.setOnApplyWindowInsetsListener(root, (view, windowInsets) -> {
            Insets bars = windowInsets.getInsets(WindowInsetsCompat.Type.systemBars());
            view.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return windowInsets;
        });
        WindowInsetsControllerCompat bars = WindowCompat.getInsetsController(getWindow(), root);
        if (bars != null) {
            bars.setAppearanceLightStatusBars(false);
            bars.setAppearanceLightNavigationBars(false);
        }

        webView = new WebView(this);
        webView.setBackgroundColor(Color.WHITE);
        progress = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progress.setMax(100);

        errorPanel = new LinearLayout(this);
        errorPanel.setOrientation(LinearLayout.VERTICAL);
        errorPanel.setPadding(36, 36, 36, 36);
        errorPanel.setGravity(android.view.Gravity.CENTER);

        TextView message = new TextView(this);
        message.setText("SmartAttend could not connect. Check your internet connection and try again.");
        message.setTextSize(17);
        message.setTextColor(Color.rgb(30, 45, 60));

        Button retry = new Button(this);
        retry.setText("Retry");
        retry.setOnClickListener(v -> {
            if (BuildConfig.ALLOW_SELF_UPDATE) checkForUpdatesThenLoad();
            else loadApp();
        });

        errorPanel.addView(message);
        errorPanel.addView(retry);
        errorPanel.setVisibility(View.GONE);

        root.addView(webView, new FrameLayout.LayoutParams(-1, -1));
        FrameLayout.LayoutParams progressParams =
            new FrameLayout.LayoutParams(-1, 8, android.view.Gravity.TOP);
        root.addView(progress, progressParams);
        root.addView(errorPanel, new FrameLayout.LayoutParams(-1, -1));
        setContentView(root);

        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        android.webkit.CookieManager.getInstance().setAcceptCookie(true);
        settings.setDomStorageEnabled(true);
        settings.setDatabaseEnabled(true);
        settings.setLoadWithOverviewMode(true);
        settings.setUseWideViewPort(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(false);
        settings.setJavaScriptCanOpenWindowsAutomatically(false);
        settings.setSupportMultipleWindows(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            settings.setSafeBrowsingEnabled(true);
        }

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                return routeNavigation(request.getUrl());
            }

            @SuppressWarnings("deprecation")
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, String url) {
                return routeNavigation(Uri.parse(url));
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                errorPanel.setVisibility(View.GONE);
                progress.setVisibility(View.GONE);
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    progress.setVisibility(View.GONE);
                    errorPanel.setVisibility(View.VISIBLE);
                }
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onProgressChanged(WebView view, int newProgress) {
                progress.setProgress(newProgress);
                progress.setVisibility(newProgress >= 100 ? View.GONE : View.VISIBLE);
            }

            @Override
            public void onPermissionRequest(PermissionRequest request) {
                runOnUiThread(() -> handleWebPermissionRequest(request));
            }

            @Override
            public void onPermissionRequestCanceled(PermissionRequest request) {
                if (pendingCameraRequest == request) pendingCameraRequest = null;
            }
        });

        if (state == null) {
            if (BuildConfig.ALLOW_SELF_UPDATE) checkForUpdatesThenLoad();
            else loadApp();
        } else {
            webView.restoreState(state);
            if (BuildConfig.ALLOW_SELF_UPDATE) checkForUpdatesOnly();
        }
    }

    private boolean routeNavigation(Uri uri) {
        String scheme = uri.getScheme() == null ? "" : uri.getScheme().toLowerCase();
        if (!"https".equals(scheme)) return true;

        String host = uri.getHost();
        if (isTrustedHost(host)) return false;

        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (Exception ignored) {
            Toast.makeText(this, "No app is available to open this link.", Toast.LENGTH_SHORT).show();
        }
        return true;
    }

    private boolean isTrustedHost(String host) {
        if (host == null) return false;
        String trustedHost = Uri.parse(BuildConfig.API_BASE_URL).getHost();
        if (trustedHost == null) return false;
        return host.equalsIgnoreCase(trustedHost)
            || host.toLowerCase().endsWith("." + trustedHost.toLowerCase());
    }

    private void handleWebPermissionRequest(PermissionRequest request) {
        if (request == null || !isTrustedHost(request.getOrigin().getHost())) {
            request.deny();
            return;
        }

        boolean asksForCamera = false;
        for (String resource : request.getResources()) {
            if (CAMERA_RESOURCE.equals(resource)) asksForCamera = true;
        }
        if (!asksForCamera) {
            request.deny();
            return;
        }

        if (checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            request.grant(new String[]{CAMERA_RESOURCE});
            return;
        }

        if (pendingCameraRequest != null) pendingCameraRequest.deny();
        pendingCameraRequest = request;
        requestPermissions(new String[]{Manifest.permission.CAMERA}, CAMERA_PERMISSION_REQUEST);
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] grantResults) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults);
        if (requestCode != CAMERA_PERMISSION_REQUEST || pendingCameraRequest == null) return;

        PermissionRequest request = pendingCameraRequest;
        pendingCameraRequest = null;
        boolean granted = grantResults.length > 0
            && grantResults[0] == PackageManager.PERMISSION_GRANTED
            && isTrustedHost(request.getOrigin().getHost());

        if (granted) request.grant(new String[]{CAMERA_RESOURCE});
        else request.deny();
    }

    private int installedVersionCode() {
        try {
            PackageInfo info = getPackageManager().getPackageInfo(getPackageName(), 0);
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                return (int) info.getLongVersionCode();
            }
            //noinspection deprecation
            return info.versionCode;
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
                connection.setUseCaches(false);
                connection.setRequestProperty("Accept", "application/json");

                int status = connection.getResponseCode();
                InputStream stream = status >= 200 && status < 300
                    ? connection.getInputStream() : connection.getErrorStream();

                if (stream != null && status >= 200 && status < 300) {
                    StringBuilder body = new StringBuilder();
                    try (BufferedReader reader =
                             new BufferedReader(new InputStreamReader(stream, "UTF-8"))) {
                        String line;
                        while ((line = reader.readLine()) != null) body.append(line);
                    }
                    JSONObject json = new JSONObject(body.toString());
                    if (json.optBoolean("available", false)) release = json;
                }
            } catch (Exception ignored) {
                // The update service is optional for app startup; keep the portal available.
            } finally {
                if (connection != null) connection.disconnect();
            }

            final JSONObject result = release;
            mainHandler.post(() -> handleUpdateResult(result));
        });
    }

    private void handleUpdateResult(JSONObject release) {
        if (isFinishing() || isDestroyed()) return;

        if (release == null) {
            if (webView.getUrl() == null) loadApp();
            return;
        }

        int installed = installedVersionCode();
        int latest = release.optInt("version_code", 0);
        int minimum = release.optInt("min_supported_version_code", 1);
        boolean force = release.optBoolean("force_update", false);
        String apkUrl = release.optString("apk_url", "");
        String version = release.optString("version_name", "new version");
        String notes = release.optString("update_notes", "A new version is available.");

        if (latest <= installed) {
            if (webView.getUrl() == null) loadApp();
            return;
        }

        if (!isHttpsUrl(apkUrl)) {
            if (webView.getUrl() == null) loadApp();
            return;
        }

        boolean mandatory = force && installed < minimum;
        showUpdateDialog(version, notes, apkUrl, mandatory);
    }

    private boolean isHttpsUrl(String value) {
        try {
            Uri uri = Uri.parse(value);
            return "https".equalsIgnoreCase(uri.getScheme()) && uri.getHost() != null;
        } catch (Exception ignored) {
            return false;
        }
    }

    private void showUpdateDialog(String version, String notes, String apkUrl, boolean mandatory) {
        if (updateDialogVisible) return;
        updateDialogVisible = true;

        AlertDialog.Builder builder = new AlertDialog.Builder(this)
            .setTitle(mandatory ? "Update required" : "SmartAttend update available")
            .setMessage("Version " + version + "\n\n" + notes)
            .setCancelable(!mandatory)
            .setPositiveButton("Download Update", (dialog, which) -> {
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(apkUrl)));
                    if (mandatory) finish();
                } catch (Exception ignored) {
                    Toast.makeText(this, "Unable to open the update link.", Toast.LENGTH_LONG).show();
                    if (!mandatory && webView.getUrl() == null) loadApp();
                }
            });

        if (!mandatory) {
            builder.setNegativeButton("Later", (dialog, which) -> {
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
        webView.loadUrl(BuildConfig.API_BASE_URL + BuildConfig.START_PATH);
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        if (webView != null) webView.saveState(outState);
        super.onSaveInstanceState(outState);
    }

    @Override
    public void onBackPressed() {
        if (webView != null && webView.canGoBack()) webView.goBack();
        else super.onBackPressed();
    }

    @Override
    protected void onDestroy() {
        updateExecutor.shutdownNow();
        if (pendingCameraRequest != null) {
            pendingCameraRequest.deny();
            pendingCameraRequest = null;
        }
        if (webView != null) {
            webView.loadUrl("about:blank");
            webView.stopLoading();
            webView.destroy();
        }
        super.onDestroy();
    }
}
