<?php
// Public, read-only endpoint consumed by the Android application.
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

try {
    $stmt = $pdo->query("SELECT version_name, version_code, apk_url, update_notes,
        force_update, min_supported_version_code
        FROM app_updates WHERE is_active = 1
        ORDER BY version_code DESC, id DESC LIMIT 1");
    $release = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$release) {
        echo json_encode(['available' => false, 'message' => 'No app release is published yet.']);
        exit;
    }

    $apkUrl = (string)$release['apk_url'];
    if (!filter_var($apkUrl, FILTER_VALIDATE_URL) || strtolower((string)parse_url($apkUrl, PHP_URL_SCHEME)) !== 'https') {
        http_response_code(500);
        echo json_encode(['error' => 'The published APK URL is invalid.']);
        exit;
    }

    echo json_encode([
        'available' => true,
        'version_name' => (string)$release['version_name'],
        'version_code' => (int)$release['version_code'],
        'apk_url' => $apkUrl,
        'update_notes' => (string)$release['update_notes'],
        'force_update' => (bool)$release['force_update'],
        'min_supported_version_code' => (int)$release['min_supported_version_code']
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('SmartAttend app version API: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Update service is temporarily unavailable.']);
}
