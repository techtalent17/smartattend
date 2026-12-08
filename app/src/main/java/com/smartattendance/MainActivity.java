package com.smartattendance;

import android.app.Activity;
import android.graphics.Color;
import android.os.Bundle;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import com.google.firebase.auth.FirebaseAuth;
import com.google.firebase.auth.FirebaseUser;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class MainActivity extends Activity {
    private final ExecutorService executor = Executors.newSingleThreadExecutor();
    private FirebaseAuth auth;
    private LinearLayout root;
    private EditText emailInput, passwordInput;
    private TextView statusView, profileView, attendanceView;
    private Button loginButton, refreshButton, logoutButton;

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Color.rgb(18, 52, 86));
        auth = FirebaseAuth.getInstance();
        buildUi();
        if (auth.getCurrentUser() != null) showDashboard();
        else showLogin();
    }

    private void buildUi() {
        ScrollView scroll = new ScrollView(this);
        root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(24), dp(28), dp(24), dp(24));
        root.setBackgroundColor(Color.rgb(246, 248, 252));
        scroll.addView(root);
        setContentView(scroll);
    }

    private TextView text(String value, int size, boolean bold) {
        TextView v = new TextView(this);
        v.setText(value);
        v.setTextSize(size);
        v.setTextColor(Color.rgb(28, 39, 56));
        if (bold) v.setTypeface(null, android.graphics.Typeface.BOLD);
        v.setPadding(0, dp(8), 0, dp(8));
        return v;
    }

    private EditText field(String hint, int inputType) {
        EditText e = new EditText(this);
        e.setSingleLine(true);
        e.setHint(hint);
        e.setInputType(inputType);
        e.setTextSize(16);
        e.setPadding(dp(14), dp(10), dp(14), dp(10));
        LinearLayout.LayoutParams p = new LinearLayout.LayoutParams(-1, -2);
        p.bottomMargin = dp(12);
        root.addView(e, p);
        return e;
    }

    private Button button(String label, Runnable action) {
        Button b = new Button(this);
        b.setText(label);
        b.setOnClickListener(v -> action.run());
        LinearLayout.LayoutParams p = new LinearLayout.LayoutParams(-1, -2);
        p.bottomMargin = dp(10);
        root.addView(b, p);
        return b;
    }

    private void showLogin() {
        root.removeAllViews();
        root.addView(text("SMART ATTENDANCE", 25, true));
        root.addView(text("Sign in with your registered account", 15, false));
        emailInput = field("Email address", 33);
        passwordInput = field("Password", 129);
        statusView = text("", 14, false);
        root.addView(statusView);
        loginButton = button("Sign in", this::login);
    }

    private void showDashboard() {
        root.removeAllViews();
        root.addView(text("SMART ATTENDANCE", 24, true));
        root.addView(text("Your account", 18, true));
        profileView = text("Loading profile…", 15, false);
        attendanceView = text("Loading today's attendance…", 15, false);
        root.addView(profileView);
        root.addView(text("TODAY'S ATTENDANCE", 17, true));
        root.addView(attendanceView);
        refreshButton = button("Refresh", this::loadDashboard);
        logoutButton = button("Sign out", () -> {
            auth.signOut();
            showLogin();
        });
        loadDashboard();
    }

    private void login() {
        String email = emailInput.getText().toString().trim();
        String password = passwordInput.getText().toString();
        if (email.isEmpty() || password.isEmpty()) {
            statusView.setText("Enter your email and password.");
            return;
        }
        loginButton.setEnabled(false);
        statusView.setText("Signing in…");
        auth.signInWithEmailAndPassword(email, password).addOnCompleteListener(this, task -> {
            loginButton.setEnabled(true);
            if (task.isSuccessful()) showDashboard();
            else statusView.setText(task.getException() != null ? task.getException().getMessage() : "Sign in failed.");
        });
    }

    private void loadDashboard() {
        FirebaseUser user = auth.getCurrentUser();
        if (user == null) { showLogin(); return; }
        if (refreshButton != null) refreshButton.setEnabled(false);
        user.getIdToken(false).addOnCompleteListener(this, tokenTask -> {
            if (!tokenTask.isSuccessful() || tokenTask.getResult() == null) {
                setStatus("Could not get Firebase session. Please sign in again.");
                if (refreshButton != null) refreshButton.setEnabled(true);
                return;
            }
            String token = tokenTask.getResult().getToken();
            executor.execute(() -> {
                try {
                    JSONObject me = request("GET", "/api/me", token, null);
                    String today = new SimpleDateFormat("yyyy-MM-dd", Locale.US).format(new Date());
                    JSONObject attendance = request("GET", "/api/attendance?date=" + URLEncoder.encode(today, "UTF-8"), token, null);
                    JSONObject profile = me.optJSONObject("profile");
                    String who = profile == null ? user.getEmail() :
                        (profile.optString("first_name") + " " + profile.optString("last_name")
                        + "\nStudent ID: " + profile.optString("student_id")
                        + "\nRole: " + profile.optString("role"));
                    JSONArray rows = attendance.optJSONArray("attendance");
                    String record = (rows == null || rows.length() == 0) ? "No attendance record for today." : rows.toString(2);
                    runOnUiThread(() -> {
                        profileView.setText(who);
                        attendanceView.setText(record);
                        if (refreshButton != null) refreshButton.setEnabled(true);
                    });
                } catch (Exception ex) {
                    runOnUiThread(() -> {
                        setStatus("API error: " + ex.getMessage());
                        if (refreshButton != null) refreshButton.setEnabled(true);
                    });
                }
            });
        });
    }

    private JSONObject request(String method, String path, String token, JSONObject body) throws Exception {
        URL url = new URL(BuildConfig.API_BASE_URL + path);
        HttpURLConnection c = (HttpURLConnection) url.openConnection();
        c.setRequestMethod(method);
        c.setConnectTimeout(15000);
        c.setReadTimeout(15000);
        c.setRequestProperty("Accept", "application/json");
        c.setRequestProperty("Authorization", "Bearer " + token);
        if (body != null) {
            c.setDoOutput(true);
            c.setRequestProperty("Content-Type", "application/json");
            try (OutputStream out = c.getOutputStream()) { out.write(body.toString().getBytes("UTF-8")); }
        }
        int code = c.getResponseCode();
        InputStream stream = code >= 200 && code < 400 ? c.getInputStream() : c.getErrorStream();
        StringBuilder result = new StringBuilder();
        try (BufferedReader reader = new BufferedReader(new InputStreamReader(stream, "UTF-8"))) {
            String line;
            while ((line = reader.readLine()) != null) result.append(line);
        } finally { c.disconnect(); }
        JSONObject json = new JSONObject(result.toString());
        if (code < 200 || code >= 300 || !json.optBoolean("ok", false))
            throw new Exception(json.optString("error", "HTTP " + code));
        return json;
    }

    private void setStatus(String message) {
        if (statusView != null) statusView.setText(message);
        else Toast.makeText(this, message, Toast.LENGTH_LONG).show();
    }

    private int dp(int value) { return (int) (value * getResources().getDisplayMetrics().density + 0.5f); }

    @Override protected void onDestroy() {
        super.onDestroy();
        executor.shutdown();
    }
}
