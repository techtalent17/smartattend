

<?php
$pageTitle = 'Welcome';

date_default_timezone_set('Asia/Dhaka');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';

/*
 * Current visitor / account context
 * Supports the existing SmartAttend auth_user session.
 */
$authUser = $_SESSION['auth_user'] ?? null;
$isLoggedIn = is_array($authUser) && !empty($authUser);
$currentRole = strtolower(trim((string)($authUser['role'] ?? '')));
$currentUserId = trim((string)($authUser['user_id'] ?? ''));
$currentDatabaseId = (int)($authUser['id'] ?? 0);
$currentFacePhoto = '';
$currentStudentName = trim(
    (string)($authUser['first_name'] ?? '') . ' ' .
    (string)($authUser['last_name'] ?? '')
);

if ($isLoggedIn && $currentRole === 'user') {
    try {
        if ($currentUserId !== '') {
            $profileStmt = $pdo->prepare("
                SELECT face_photo, first_name, last_name
                FROM users
                WHERE user_id = ? AND role = 'user'
                LIMIT 1
            ");
            $profileStmt->execute([$currentUserId]);
        } elseif ($currentDatabaseId > 0) {
            $profileStmt = $pdo->prepare("
                SELECT face_photo, first_name, last_name
                FROM users
                WHERE id = ? AND role = 'user'
                LIMIT 1
            ");
            $profileStmt->execute([$currentDatabaseId]);
        } else {
            $profileStmt = null;
        }

        if ($profileStmt) {
            $profile = $profileStmt->fetch(PDO::FETCH_ASSOC);
            if ($profile) {
                $currentFacePhoto = trim((string)($profile['face_photo'] ?? ''));
                $currentStudentName = trim(
                    (string)($profile['first_name'] ?? '') . ' ' .
                    (string)($profile['last_name'] ?? '')
                );
            }
        }
    } catch (PDOException $e) {
        error_log('SmartAttend Home Profile: ' . $e->getMessage());
    }
}

$hasFaceProfile = ($currentFacePhoto !== '');
$isAdmin = ($isLoggedIn && $currentRole === 'admin');
$isStudent = ($isLoggedIn && $currentRole === 'user');

$dashboardStats = [
    'students' => 0,
    'today' => 0,
    'faces' => 0,
    'records' => 0
];

$recentAttendance = [];
$dashboardError = false;

try {
    // Total registered students, excluding admin
    $dashboardStats['students'] = (int) $pdo
        ->query("SELECT COUNT(*) FROM users WHERE role = 'user'")
        ->fetchColumn();

    // Today's attendance
    $today = date('Y-m-d');

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM attendance
        WHERE attendance_date = ?
        AND status = 'Present'
    ");
    $stmt->execute([$today]);

    $dashboardStats['today'] = (int) $stmt->fetchColumn();

    // Registered face profiles
    $dashboardStats['faces'] = (int) $pdo
        ->query("
            SELECT COUNT(*)
            FROM users
            WHERE role = 'user'
            AND TRIM(COALESCE(face_photo, '')) <> ''
        ")
        ->fetchColumn();

    // Total attendance records
    $dashboardStats['records'] = (int) $pdo
        ->query("SELECT COUNT(*) FROM attendance")
        ->fetchColumn();

    // Latest attendance activity
    $stmt = $pdo->query("
        SELECT
            a.user_id,
            a.status,
            a.attendance_date,
            a.created_at,
            u.first_name,
            u.last_name
        FROM attendance a
        INNER JOIN users u ON u.user_id = a.user_id
        ORDER BY a.created_at DESC
        LIMIT 3
    ");

    $recentAttendance = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $dashboardError = true;
    error_log('SmartAttend Dashboard: ' . $e->getMessage());
}

// Safe HTML output
function saEscape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

require __DIR__ . '/includes/header.php';
?>


<style>
/* ==========================================
   SMARTATTEND | PREMIUM AI SAAS EXPERIENCE
   Header and Footer are not modified
========================================== */

.sa-home {
    --sa-ink: #17182f;
    --sa-muted: #737b96;
    --sa-purple: #7967ff;
    --sa-cyan: #4bd6e8;
    --sa-border: #e9eaf3;

    width: 100%;
    overflow: hidden;
    padding: 14px 0 25px;
    color: var(--sa-ink);
    font-family: inherit;
}

.sa-home *,
.sa-home *::before,
.sa-home *::after {
    box-sizing: border-box;
}

/* ================= HERO ================= */

.sa-hero {
    position: relative;
    isolation: isolate;
    overflow: hidden;

    display: grid;
    grid-template-columns: 1.05fr .95fr;
    align-items: center;
    gap: 25px;

    min-height: 510px;
    padding: 65px clamp(25px, 5vw, 65px);

    color: white;
    background:
        radial-gradient(
            circle at 75% 45%,
            rgba(103, 80, 255, .28),
            transparent 35%
        ),
        radial-gradient(
            circle at 15% 100%,
            rgba(39, 183, 220, .13),
            transparent 35%
        ),
        linear-gradient(
            125deg,
            #11152e 0%,
            #171936 48%,
            #222052 100%
        );

    border-radius: 26px;
    box-shadow: 0 20px 55px rgba(23, 24, 58, .16);

    animation: saHeroIn .8s ease both;
}

/* Background grid */

.sa-hero::before {
    content: "";
    position: absolute;
    inset: 0;
    z-index: -2;
    pointer-events: none;

    background-image:
        linear-gradient(rgba(255,255,255,.035) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,.035) 1px, transparent 1px);

    background-size: 42px 42px;

    mask-image: linear-gradient(
        90deg,
        transparent,
        black 40%,
        black
    );
}

/* Ambient glow */

.sa-hero::after {
    content: "";
    position: absolute;
    z-index: -1;
    width: 430px;
    height: 430px;
    top: -220px;
    right: 8%;

    border-radius: 50%;
    border: 1px solid rgba(153, 137, 255, .16);

    box-shadow:
        0 0 0 35px rgba(153,137,255,.025),
        0 0 0 75px rgba(153,137,255,.018);

    animation: saOrbit 25s linear infinite;
    pointer-events: none;
}

/* Background particles */

.sa-particle {
    position: absolute;
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: #8c80ff;
    box-shadow: 0 0 14px #8c80ff;
    opacity: .65;
    pointer-events: none;
}

.sa-particle-one {
    top: 18%;
    left: 44%;
    animation: saParticle 5s ease-in-out infinite;
}

.sa-particle-two {
    bottom: 18%;
    left: 10%;
    animation: saParticle 7s ease-in-out infinite reverse;
}

.sa-particle-three {
    top: 30%;
    right: 8%;
    background: #50d7e7;
    box-shadow: 0 0 14px #50d7e7;
    animation: saParticle 6s ease-in-out infinite;
}

/* ================= HERO TEXT ================= */

.sa-hero-content {
    position: relative;
    z-index: 3;
    max-width: 550px;
}

.sa-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;

    padding: 9px 14px;
    border-radius: 50px;

    border: 1px solid rgba(164, 154, 255, .27);
    background: rgba(255,255,255,.055);
    backdrop-filter: blur(12px);

    color: #c7c0ff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.3px;
}

.sa-live-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #50e0b1;
    box-shadow: 0 0 12px rgba(80,224,177,.9);
    animation: saPulse 2s infinite;
}

.sa-hero h1 {
    margin: 27px 0 18px;

    color: #fff;
    font-size: clamp(37px, 4.5vw, 57px);
    font-weight: 850;
    line-height: 1.13;
    letter-spacing: -2px;
}

.sa-gradient-text {
    display: inline-block;

    background: linear-gradient(
        100deg,
        #9b8bff,
        #62c8fa,
        #6de2d3,
        #9b8bff
    );

    background-size: 220% auto;
    background-clip: text;
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;

    animation: saTextGradient 6s linear infinite;
}

.sa-hero-description {
    max-width: 470px;
    margin: 0;

    color: #b4b8d0;
    font-size: 14px;
    line-height: 1.9;
}

/* CTA buttons */

.sa-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 13px;
    margin-top: 30px;
}

.sa-btn {
    position: relative;
    isolation: isolate;
    overflow: hidden;

    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 11px;

    min-height: 49px;
    min-width: 158px;
    padding: 13px 22px;

    border-radius: 12px;
    text-decoration: none !important;

    font-size: 12px;
    font-weight: 800;

    transition:
        transform .3s ease,
        box-shadow .3s ease,
        background .3s ease;
}

.sa-btn:hover {
    transform: translateY(-4px);
}

.sa-btn-primary {
    color: #fff !important;
    background: linear-gradient(
        110deg,
        #7967ff,
        #5e65ed
    );

    box-shadow: 0 9px 25px rgba(107, 94, 255, .32);
}

.sa-btn-primary:hover {
    color: white !important;
    box-shadow: 0 13px 32px rgba(107, 94, 255, .45);
}

.sa-btn-secondary {
    color: #e8e7ff !important;
    background: rgba(255,255,255,.065);
    border: 1px solid rgba(255,255,255,.18);
}

.sa-btn-secondary:hover {
    color: white !important;
    background: rgba(255,255,255,.12);
}

.sa-btn::before {
    content: "";
    position: absolute;
    z-index: -1;
    top: 0;
    left: -130%;
    width: 80%;
    height: 100%;

    background: linear-gradient(
        100deg,
        transparent,
        rgba(255,255,255,.3),
        transparent
    );

    transform: skewX(-20deg);
    transition: left .65s ease;
}

.sa-btn:hover::before {
    left: 150%;
}

.sa-arrow {
    font-size: 17px;
    transition: transform .25s ease;
}

.sa-btn:hover .sa-arrow {
    transform: translateX(4px);
}

.sa-hint {
    margin-top: 21px;
    color: #9298b5;
    font-size: 11px;
}

.sa-hint a {
    color: #b8afff;
    font-weight: 800;
    text-decoration: none;
}

.sa-hint a:hover {
    color: #fff;
    text-decoration: underline;
}

/* ================= DASHBOARD PREVIEW ================= */

.sa-visual {
    position: relative;
    z-index: 2;
    width: 100%;
    max-width: 470px;
    margin: auto;

    perspective: 1000px;
}

.sa-dashboard {
    position: relative;
    padding: 19px;

    border: 1px solid rgba(255,255,255,.16);
    border-radius: 20px;

    background: linear-gradient(
        145deg,
        rgba(255,255,255,.13),
        rgba(255,255,255,.045)
    );

    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);

    box-shadow:
        0 25px 65px rgba(0,0,0,.25),
        inset 0 1px 0 rgba(255,255,255,.12);

    transform: rotateY(-7deg) rotateX(3deg);
    transition: transform .5s ease;
    animation: saDashboardFloat 6s ease-in-out infinite;
}

.sa-visual:hover .sa-dashboard {
    transform: rotateY(0deg) rotateX(0deg) translateY(-4px);
    animation-play-state: paused;
}

.sa-dashboard-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 20px;
}

.sa-dashboard-title {
    color: #fff;
    font-size: 13px;
    font-weight: 800;
}

.sa-dashboard-subtitle {
    margin-top: 4px;
    color: #a8acc6;
    font-size: 9px;
}

.sa-preview-label {
    padding: 6px 9px;
    border-radius: 20px;
    color: #a9a0ff;
    background: rgba(132,117,255,.15);
    border: 1px solid rgba(132,117,255,.2);
    font-size: 8px;
    font-weight: 800;
    letter-spacing: .7px;
}

/* Dashboard metric boxes */

.sa-metrics {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 11px;
}

.sa-metric {
    padding: 14px;
    min-width: 0;

    border-radius: 13px;
    border: 1px solid rgba(255,255,255,.1);
    background: rgba(255,255,255,.065);

    transition: transform .3s ease, background .3s ease;
}

.sa-metric:hover {
    transform: translateY(-4px);
    background: rgba(255,255,255,.11);
}

.sa-metric-label {
    display: flex;
    align-items: center;
    gap: 7px;

    color: #aeb2ca;
    font-size: 9px;
}

.sa-metric-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    width: 25px;
    height: 25px;
    border-radius: 8px;

    color: #c7bfff;
    background: rgba(135,119,255,.18);
    font-size: 13px;
}

.sa-metric-number {
    display: block;
    margin-top: 12px;
    color: #fff;
    font-size: 27px;
    font-weight: 850;
    letter-spacing: -.7px;
}

.sa-metric-caption {
    margin-top: 3px;
    color: #9299b7;
    font-size: 9px;
}

/* Dashboard activity */

.sa-activity {
    margin-top: 13px;
    padding: 14px;

    border-radius: 13px;
    border: 1px solid rgba(255,255,255,.1);
    background: rgba(255,255,255,.045);
}

.sa-activity-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}

.sa-activity-head strong {
    color: #fff;
    font-size: 10px;
}

.sa-activity-head span {
    color: #9299b7;
    font-size: 8px;
}

.sa-activity-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 0;
    border-top: 1px solid rgba(255,255,255,.07);
}

.sa-avatar {
    display: flex;
    align-items: center;
    justify-content: center;

    width: 29px;
    height: 29px;
    flex-shrink: 0;

    border-radius: 9px;
    color: #d8d3ff;
    background: linear-gradient(135deg,#7768e9,#438cbf);
    font-size: 10px;
    font-weight: 800;
}

.sa-avatar-two {
    background: linear-gradient(135deg,#299b9f,#45c7a4);
}

.sa-avatar-three {
    background: linear-gradient(135deg,#a46acb,#e18da8);
}

.sa-person {
    flex: 1;
    min-width: 0;
}

.sa-person strong {
    display: block;
    color: #e8e9f7;
    font-size: 9px;
}

.sa-person small {
    display: block;
    margin-top: 3px;
    color: #9299b7;
    font-size: 8px;
}

.sa-status {
    padding: 5px 8px;
    border-radius: 20px;

    color: #6de0b6;
    background: rgba(52,202,148,.12);

    font-size: 8px;
    font-weight: 800;
}

.sa-status-late {
    color: #ffd18a;
    background: rgba(245, 166, 35, .14);
}

.sa-status-absent {
    color: #ffaaaa;
    background: rgba(239, 91, 91, .14);
}

/* Floating notification */

.sa-float-card {
    position: absolute;
    z-index: 4;
    left: -28px;
    bottom: 34px;

    display: flex;
    align-items: center;
    gap: 10px;

    padding: 12px 15px;

    border: 1px solid rgba(255,255,255,.55);
    border-radius: 13px;

    color: #242642;
    background: rgba(255,255,255,.94);

    box-shadow: 0 13px 35px rgba(0,0,0,.17);

    animation: saFloatCard 4s ease-in-out infinite;
}

.sa-float-icon {
    display: flex;
    align-items: center;
    justify-content: center;

    width: 32px;
    height: 32px;

    border-radius: 10px;
    background: #e7f9f2;
    color: #159c72;
    font-size: 16px;
}

.sa-float-card strong {
    display: block;
    font-size: 10px;
}

.sa-float-card small {
    display: block;
    margin-top: 3px;
    color: #858ba0;
    font-size: 8px;
}


/* ================= DYNAMIC FEATURE CARD STATUS ================= */

.sa-feature-status {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 17px;
    color: var(--sa-muted);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .01em;
}

.sa-status-dot {
    width: 8px;
    height: 8px;
    flex: 0 0 8px;
    border-radius: 50%;
    background: #9aa2b8;
    box-shadow: 0 0 0 4px rgba(154,162,184,.12);
}

.sa-status-dot.is-active {
    background: #16b981;
    box-shadow: 0 0 0 4px rgba(22,185,129,.13);
}

.sa-status-dot.is-pending {
    background: #f0a43a;
    box-shadow: 0 0 0 4px rgba(240,164,58,.14);
}

.sa-status-dot.is-admin {
    background: #7967ff;
    box-shadow: 0 0 0 4px rgba(121,103,255,.14);
}

.sa-feature-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
    color: var(--sa-purple);
    font-size: 13px;
    font-weight: 800;
    text-decoration: none;
    transition: gap .25s ease, color .25s ease;
}

.sa-feature-link:hover {
    gap: 13px;
    color: #5140df;
}

/* ================= FEATURES ================= */

.sa-section-heading {
    margin: 48px 0 22px;
    text-align: center;
}

.sa-section-tag {
    color: #6c62e5;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: 1.6px;
}

.sa-section-heading h2 {
    margin: 9px 0 8px;
    color: #242841;
    font-size: clamp(23px, 3vw, 32px);
    font-weight: 850;
    letter-spacing: -.8px;
}

.sa-section-heading p {
    max-width: 520px;
    margin: auto;
    color: #83899b;
    font-size: 12px;
    line-height: 1.8;
}

.sa-features {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.sa-card {
    position: relative;
    overflow: hidden;

    padding: 26px 24px;

    background: #fff;
    border: 1px solid #e9eaf2;
    border-radius: 17px;

    box-shadow: 0 5px 20px rgba(34,39,83,.035);

    transition:
        transform .35s ease,
        box-shadow .35s ease,
        border-color .35s ease;
}

.sa-card:hover {
    transform: translateY(-7px);
    border-color: #d9d5ff;
    box-shadow: 0 17px 38px rgba(48,45,110,.09);
}

.sa-card::after {
    content: "";
    position: absolute;
    width: 100px;
    height: 100px;
    top: -65px;
    right: -65px;
    border-radius: 50%;
    background: var(--card-glow, rgba(115,100,255,.09));
    transition: transform .4s ease;
}

.sa-card:hover::after {
    transform: scale(2.3);
}

.sa-card-icon {
    position: relative;
    z-index: 1;

    display: flex;
    align-items: center;
    justify-content: center;

    width: 52px;
    height: 52px;
    border-radius: 15px;

    color: var(--card-color, #685de7);
    background: var(--card-bg, #f0efff);

    font-size: 24px;
    transition: transform .3s ease;
}

.sa-card:hover .sa-card-icon {
    transform: scale(1.1) rotate(-7deg);
}

.sa-card h3 {
    position: relative;
    z-index: 1;
    margin: 18px 0 8px;

    color: #282c45;
    font-size: 16px;
    font-weight: 850;
}

.sa-card p {
    position: relative;
    z-index: 1;
    margin: 0;

    color: #7b8297;
    font-size: 12px;
    line-height: 1.85;
}

.sa-card:nth-child(2) {
    --card-color: #278ec7;
    --card-bg: #eaf6fc;
    --card-glow: rgba(39,142,199,.10);
}

.sa-card:nth-child(3) {
    --card-color: #159b7c;
    --card-bg: #eaf8f3;
    --card-glow: rgba(21,155,124,.10);
}

/* Bottom branding */

.sa-bottom-brand {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 11px;

    margin: 34px 0 5px;

    color: #a1a5b5;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: 1.5px;
}

.sa-bottom-brand span {
    width: 25px;
    height: 1px;
    background: #d9d9e8;
}

/* ================= REVEAL ================= */

.sa-reveal {
    opacity: 0;
    transform: translateY(24px);
    transition: opacity .7s ease, transform .7s ease;
}

.sa-reveal.sa-visible {
    opacity: 1;
    transform: translateY(0);
}

/* ================= ANIMATIONS ================= */

@keyframes saHeroIn {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes saOrbit {
    to {
        transform: rotate(360deg);
    }
}

@keyframes saParticle {
    0%,100% {
        transform: translateY(0);
        opacity: .35;
    }
    50% {
        transform: translateY(-17px);
        opacity: .9;
    }
}

@keyframes saPulse {
    0%,100% {
        opacity: 1;
        transform: scale(1);
    }
    50% {
        opacity: .45;
        transform: scale(.78);
    }
}

@keyframes saTextGradient {
    to {
        background-position: 220% center;
    }
}

@keyframes saDashboardFloat {
    0%,100% {
        translate: 0 0;
    }
    50% {
        translate: 0 -9px;
    }
}

@keyframes saFloatCard {
    0%,100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-9px);
    }
}

/* ================= TABLET ================= */

@media (max-width: 900px) {
    .sa-hero {
        grid-template-columns: 1fr;
        gap: 45px;
        padding: 55px 30px 65px;
    }

    .sa-hero-content {
        max-width: 650px;
        text-align: center;
        margin: auto;
    }

    .sa-hero-description {
        margin: auto;
    }

    .sa-actions {
        justify-content: center;
    }

    .sa-visual {
        max-width: 460px;
    }

    .sa-dashboard {
        transform: none;
    }

    .sa-features {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .sa-card:last-child {
        grid-column: 1 / -1;
    }
}

/* ================= MOBILE ================= */

@media (max-width: 580px) {
    .sa-home {
        padding-top: 7px;
    }

    .sa-hero {
        min-height: auto;
        padding: 42px 17px 52px;
        border-radius: 19px;
        gap: 40px;
    }

    .sa-hero h1 {
        margin-top: 23px;
        font-size: clamp(33px, 9vw, 45px);
        letter-spacing: -1.3px;
    }

    .sa-eyebrow {
        font-size: 8px;
        letter-spacing: .8px;
        padding: 8px 10px;
    }

    .sa-hero-description {
        font-size: 12px;
    }

    .sa-actions {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }

    .sa-btn {
        width: 100%;
    }

    .sa-hint {
        font-size: 10px;
        line-height: 1.8;
    }

    .sa-visual {
        width: calc(100% - 8px);
    }

    .sa-dashboard {
        padding: 13px;
        border-radius: 16px;
    }

    .sa-metric {
        padding: 11px;
    }

    .sa-metric-number {
        font-size: 23px;
    }

    .sa-float-card {
        left: -8px;
        bottom: 20px;
        padding: 9px 11px;
    }

    .sa-section-heading {
        margin-top: 37px;
    }

    .sa-features {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .sa-card:last-child {
        grid-column: auto;
    }

    .sa-card {
        padding: 22px;
    }

    .sa-bottom-brand {
        font-size: 8px;
        letter-spacing: .8px;
    }
}

@media (max-width: 360px) {
    .sa-hero {
        padding-left: 13px;
        padding-right: 13px;
    }

    .sa-hero h1 {
        font-size: 31px;
    }

    .sa-person strong {
        font-size: 8px;
    }
}

/* ACCESSIBILITY */

@media (prefers-reduced-motion: reduce) {
    .sa-home *,
    .sa-home *::before,
    .sa-home *::after {
        animation: none !important;
        transition: none !important;
    }

    .sa-reveal {
        opacity: 1;
        transform: none;
    }
}
</style>

<main class="sa-home">

    <!-- HERO -->

    <section class="sa-hero">

        <span class="sa-particle sa-particle-one"></span>
        <span class="sa-particle sa-particle-two"></span>
        <span class="sa-particle sa-particle-three"></span>

        <div class="sa-hero-content">

            <div class="sa-eyebrow">
                <span class="sa-live-dot"></span>
                SMART CAMPUS · ATTENDANCE SYSTEM
            </div>

            <h1>
                Smart Attendance.
                <br>
                <span class="sa-gradient-text">
                    Smarter Identity.
                </span>
            </h1>

            <p class="sa-hero-description">
                Experience a smarter way to manage student identity
                and attendance. Bring face recognition, QR scanning
                and intelligent verification together in one platform.
            </p>

            <div class="sa-actions">

                <a href="attendance/scan.php"
                   class="sa-btn sa-btn-primary">
                    <span>▦</span>
                    Smart Launch
                    <span class="sa-arrow">→</span>
                </a>

                <a href="register.php"
                   class="sa-btn sa-btn-secondary">
                    <span>＋</span>
                    Create Account
                </a>

            </div>

            <div class="sa-hint">
                New to SmartAttend?
                <a href="register.php">Create your account</a>
            </div>

        </div>

        <!-- DASHBOARD PREVIEW -->

        <div class="sa-visual">

            <div class="sa-dashboard">

                <div class="sa-dashboard-top">
                    <div>
                        <div class="sa-dashboard-title">
                            SmartAttend Overview
                        </div>
                        <div class="sa-dashboard-subtitle">
                            Live MySQL Database · <?php echo date('d M Y'); ?>
                        </div>
                    </div>

                    <span class="sa-preview-label">
                        LIVE DATA
                    </span>
                </div>

                <div class="sa-metrics">

                    <div class="sa-metric">
                        <div class="sa-metric-label">
                            <span class="sa-metric-icon">◎</span>
                            Total Students
                        </div>
                        <span class="sa-metric-number">
                            <?php echo number_format($dashboardStats['students']); ?>
                        </span>
                        <div class="sa-metric-caption">
                            Registered students
                        </div>
                    </div>

                    <div class="sa-metric">
                        <div class="sa-metric-label">
                            <span class="sa-metric-icon">▦</span>
                            Today's Attendance
                        </div>
                        <span class="sa-metric-number">
                            <?php echo number_format($dashboardStats['today']); ?>
                        </span>
                        <div class="sa-metric-caption">
                            Present today
                        </div>
                    </div>

                    <div class="sa-metric">
                        <div class="sa-metric-label">
                            <span class="sa-metric-icon">◉</span>
                            Face Recognition
                        </div>
                        <span class="sa-metric-number">
                            <?php echo number_format($dashboardStats['faces']); ?>
                        </span>
                        <div class="sa-metric-caption">
                            Registered face profiles
                        </div>
                    </div>

                    <div class="sa-metric">
                        <div class="sa-metric-label">
                            <span class="sa-metric-icon">⌁</span>
                            Attendance Records
                        </div>
                        <span class="sa-metric-number">
                            <?php echo number_format($dashboardStats['records']); ?>
                        </span>
                        <div class="sa-metric-caption">
                            Total records
                        </div>
                    </div>

                </div>

                <div class="sa-activity">

                    <div class="sa-activity-head">
                        <strong>Recent Activity</strong>
                        <span>LIVE ATTENDANCE</span>
                    </div>

                    <?php if (!empty($recentAttendance)): ?>

                        <?php foreach ($recentAttendance as $index => $activity): ?>

                            <?php
                            $firstName = isset($activity['first_name'])
                                ? (string) $activity['first_name']
                                : '';

                            $lastName = isset($activity['last_name'])
                                ? (string) $activity['last_name']
                                : '';

                            $fullName = trim($firstName . ' ' . $lastName);
                            $initial = $firstName !== ''
                                ? strtoupper(substr($firstName, 0, 1))
                                : 'S';

                            $avatarClass = '';
                            if ($index === 1) {
                                $avatarClass = 'sa-avatar-two';
                            } elseif ($index === 2) {
                                $avatarClass = 'sa-avatar-three';
                            }

                            $activityTime = !empty($activity['created_at'])
                                ? date('d M, h:i A', strtotime($activity['created_at']))
                                : '';

                            $statusText = strtoupper((string) $activity['status']);
                            $statusClass = strtolower((string) $activity['status']);
                            ?>

                            <div class="sa-activity-row">

                                <div class="sa-avatar <?php echo saEscape($avatarClass); ?>">
                                    <?php echo saEscape($initial); ?>
                                </div>

                                <div class="sa-person">
                                    <strong>
                                        <?php echo saEscape($fullName !== '' ? $fullName : 'Student'); ?>
                                    </strong>
                                    <small>
                                        ID: <?php echo saEscape($activity['user_id'] ?? ''); ?>
                                        <?php if ($activityTime !== ''): ?>
                                            · <?php echo saEscape($activityTime); ?>
                                        <?php endif; ?>
                                    </small>
                                </div>

                                <span class="sa-status sa-status-<?php echo saEscape($statusClass); ?>">
                                    <?php echo saEscape($statusText); ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="sa-activity-row">
                            <div class="sa-avatar">SA</div>
                            <div class="sa-person">
                                <strong>No attendance records yet</strong>
                                <small>New attendance records will appear here.</small>
                            </div>
                        </div>

                    <?php endif; ?>

                </div>

                <?php if ($dashboardError): ?>
                    <div style="margin-top:10px;color:#ffb7b7;font-size:10px;">
                        Unable to load some database statistics.
                    </div>
                <?php endif; ?>

            </div>

            <div class="sa-float-card">
                <div class="sa-float-icon">✓</div>
                <div>
                    <strong>Smart Verification</strong>
                    <small>Live database connected</small>
                </div>
            </div>

        </div>

    </section>

    <!-- FEATURES HEADING -->

    <section class="sa-section-heading sa-reveal">

        <div class="sa-section-tag">
            POWERFUL FEATURES
        </div>

        <h2>Everything in one smart workspace</h2>

        <p>
            A modern attendance experience with identity management,
            smart scanning and dedicated user workspaces.
        </p>

    </section>

    <!-- DYNAMIC FEATURE CARDS -->

    <section class="sa-features">

        <!-- FACE PROFILE -->
        <article class="sa-card sa-reveal">

            <div class="sa-card-icon">◎</div>

            <h3>Face Profile</h3>

            <?php if ($isAdmin): ?>

                <p>
                    Manage student face profiles and registration
                    from the administrator workspace.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-admin"></span>
                    Administrator access
                </div>

                <a class="sa-feature-link" href="admin/face_registration.php">
                    Manage Face Profiles <span aria-hidden="true">→</span>
                </a>

            <?php elseif ($isStudent && $hasFaceProfile): ?>

                <p>
                    Your student account already has a registered
                    face photo for identity verification.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-active"></span>
                    Face profile registered
                </div>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-active"></span>
                    Identity profile ready
                </div>

                <a class="sa-feature-link" href="user/dashboard.php">
                    View Student Profile <span aria-hidden="true">→</span>
                </a>

            <?php elseif ($isStudent): ?>

                <p>
                    Your account does not have a face photo yet.
                    Please contact an administrator to complete registration.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-pending"></span>
                    Face profile pending
                </div>

                <a class="sa-feature-link" href="user/dashboard.php">
                    Complete Student Profile <span aria-hidden="true">→</span>
                </a>

            <?php else: ?>

                <p>
                    Register a consented JPG or PNG face photo
                    with your student account.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-pending"></span>
                    Student login required
                </div>

                <a class="sa-feature-link" href="register.php">
                    Create Student Account <span aria-hidden="true">→</span>
                </a>

            <?php endif; ?>

        </article>

        <!-- SMART ATTENDANCE -->
        <article class="sa-card sa-reveal">

            <div class="sa-card-icon">▦</div>

            <h3>Smart Attendance</h3>

            <?php if ($isAdmin): ?>

                <p>
                    Open the attendance scanner or review attendance
                    operations from your administrator account.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-admin"></span>
                    Admin session active
                </div>

                <a class="sa-feature-link" href="attendance/scan.php">
                    Open Attendance Scanner <span aria-hidden="true">→</span>
                </a>

            <?php elseif ($isStudent): ?>

                <p>
                    Follow the QR and face identity verification steps
                    to mark your attendance.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-active"></span>
                    Student session active
                </div>

                <a class="sa-feature-link" href="attendance/scan.php">
                    Open Attendance Scanner <span aria-hidden="true">→</span>
                </a>

            <?php else: ?>

                <p>
                    Sign in with your student account, then open the
                    scanner and follow the identity verification steps.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-pending"></span>
                    Login required
                </div>

                <a class="sa-feature-link" href="attendance/scan.php">
                    Open Attendance Scanner <span aria-hidden="true">→</span>
                </a>

            <?php endif; ?>

        </article>

        <!-- ROLE-BASED PANELS -->
        <article class="sa-card sa-reveal">

            <div class="sa-card-icon">⌁</div>

            <h3>Separate Panels</h3>

            <?php if ($isAdmin): ?>

                <p>
                    You are signed in as an administrator.
                    Manage students, attendance, reports and system activity.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-admin"></span>
                    Administrator panel active
                </div>

                <a class="sa-feature-link" href="admin/dashboard.php">
                    Open Admin Control Center <span aria-hidden="true">→</span>
                </a>

            <?php elseif ($isStudent): ?>

                <p>
                    Welcome<?php echo $currentStudentName !== '' ? ', ' . saEscape($currentStudentName) : ''; ?>.
                    Your student access is separate from administrator controls.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-active"></span>
                    Student account active
                </div>

                <a class="sa-feature-link" href="user/dashboard.php">
                    Open Student Dashboard <span aria-hidden="true">→</span>
                </a>

            <?php else: ?>

                <p>
                    Student workspace and administrator controls
                    are separated by role for secure access.
                </p>

                <div class="sa-feature-status">
                    <span class="sa-status-dot is-pending"></span>
                    Choose your access
                </div>

                <a class="sa-feature-link" href="login.php">
                    Student / Admin Login <span aria-hidden="true">→</span>
                </a>

            <?php endif; ?>

        </article>

    </section>

    <div class="sa-bottom-brand">
        <span></span>
        IDENTITY · ATTENDANCE · INTELLIGENCE
        <span></span>
    </div>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* Scroll reveal */

    const revealItems = document.querySelectorAll('.sa-reveal');

    if ('IntersectionObserver' in window) {

        const observer = new IntersectionObserver(
            function (entries) {

                entries.forEach(function (entry) {

                    if (entry.isIntersecting) {
                        entry.target.classList.add('sa-visible');
                        observer.unobserve(entry.target);
                    }

                });

            },
            { threshold: 0.12 }
        );

        revealItems.forEach(function (item, index) {
            item.style.transitionDelay = (index * 100) + 'ms';
            observer.observe(item);
        });

    } else {

        revealItems.forEach(function (item) {
            item.classList.add('sa-visible');
        });

    }

    /* Desktop 3D dashboard interaction */

    const visual = document.querySelector('.sa-visual');
    const dashboard = document.querySelector('.sa-dashboard');

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    if (
        visual &&
        dashboard &&
        !reduceMotion &&
        window.matchMedia('(hover: hover) and (pointer: fine)').matches
    ) {

        visual.addEventListener('pointermove', function (event) {

            const rect = visual.getBoundingClientRect();

            const x = (event.clientX - rect.left) / rect.width;
            const y = (event.clientY - rect.top) / rect.height;

            const rotateY = (x - 0.5) * 9;
            const rotateX = (0.5 - y) * 6;

            dashboard.style.animationPlayState = 'paused';

            dashboard.style.transform =
                'rotateY(' + rotateY + 'deg) rotateX(' +
                rotateX + 'deg) translateY(-4px)';

        });

        visual.addEventListener('pointerleave', function () {

            dashboard.style.transform = '';
            dashboard.style.animationPlayState = '';

        });

    }

});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
