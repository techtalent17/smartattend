<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function redirect($path) {
    header('Location: ' . $path);
    exit;
}
function require_user() {
    if (empty($_SESSION['auth_user']) || $_SESSION['auth_user']['role'] !== 'user') {
        redirect('login.php');
    }
}
function require_admin() {
    if (empty($_SESSION['auth_user']) || $_SESSION['auth_user']['role'] !== 'admin') {
        redirect('admin/login.php');
    }
}

function csrf_token() {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf($token) {
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return is_string($token)
        && $token !== ''
        && is_string($sessionToken)
        && $sessionToken !== ''
        && hash_equals($sessionToken, $token);
}

function app_base_url() {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = rtrim(dirname($script), '/');
    if (preg_match('~/(admin|attendance|user)$~', $dir)) {
        $dir = dirname($dir);
    }
    return ($dir === '/' || $dir === '.') ? '' : $dir;
}
function app_url($path = '') {
    return app_base_url() . '/' . ltrim($path, '/');
}
