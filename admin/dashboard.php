
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$pageTitle = 'SmartAttend Control Center';

$error = '';
$students = [];
$recentActivity = [];

$chartLabels = [];
$chartPresent = [];
$chartLate = [];
$chartAbsent = [];

$totalStudents = $totalAdmins = $totalAttendance = $todayAttendance = 0;
$todayPresent = $todayLate = $todayAbsent = 0;
$faceRegistered = 0;

try {

    // ==========================================
    // DASHBOARD STATISTICS
    // ==========================================

    $totalStudents = (int)$pdo->query(
        "SELECT COUNT(*) FROM users WHERE role='user'"
    )->fetchColumn();

    $totalAdmins = (int)$pdo->query(
        "SELECT COUNT(*) FROM users WHERE role='admin'"
    )->fetchColumn();

    $totalAttendance = (int)$pdo->query(
        "SELECT COUNT(*) FROM attendance"
    )->fetchColumn();

    $todayAttendance = (int)$pdo->query(
        "SELECT COUNT(*) FROM attendance WHERE attendance_date=CURDATE()"
    )->fetchColumn();

    $faceRegistered = (int)$pdo->query(
        "SELECT COUNT(*) FROM users
         WHERE role='user'
         AND face_photo IS NOT NULL
         AND face_photo <> ''"
    )->fetchColumn();


    // ==========================================
    // TODAY'S ATTENDANCE STATUS
    // A missing record on a scheduled class date is Absent.
    // ==========================================

    $todayHasClass = (int)$pdo->query("
        SELECT COUNT(*)
        FROM class_sessions
        WHERE class_date = CURDATE()
          AND status = 'scheduled'
    ")->fetchColumn() > 0;

    if ($todayHasClass) {
        $todayStudents = $totalStudents;
        $todayStatusRows = $pdo->query("
            SELECT
                SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count
            FROM attendance
            WHERE attendance_date = CURDATE()
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        $todayPresent = (int)($todayStatusRows['present_count'] ?? 0);
        $todayLate = (int)($todayStatusRows['late_count'] ?? 0);
        $todayAbsent = max(0, $todayStudents - $todayPresent - $todayLate);
        $todayAttendance = $todayPresent + $todayLate;
    } else {
        $todayPresent = 0;
        $todayLate = 0;
        $todayAbsent = 0;
        $todayAttendance = 0;
    }


    // ==========================================
    // RECENT STUDENTS
    // ==========================================

    $students = $pdo->query("
        SELECT
            id,
            user_id,
            first_name,
            last_name,
            email,
            face_photo,
            created_at
        FROM users
        WHERE role='user'
        ORDER BY id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC);


    // ==========================================
    // RECENT ATTENDANCE ACTIVITY
    // ==========================================

    $recentActivity = $pdo->query("
        SELECT
            a.id,
            a.user_id,
            a.attendance_date,
            a.status,
            a.created_at,
            u.first_name,
            u.last_name,
            u.email
        FROM attendance a
        LEFT JOIN users u ON u.user_id=a.user_id
        ORDER BY a.created_at DESC, a.id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC);


    // ==========================================
    // LAST 7 DAYS CHART DATA
    // ==========================================

    $chartRows = $pdo->query("
        SELECT
            cs.class_date AS attendance_date,
            COUNT(DISTINCT CASE WHEN a.status = 'Present' THEN u.id END) AS present_count,
            COUNT(DISTINCT CASE WHEN a.status = 'Late' THEN u.id END) AS late_count,
            GREATEST(
                COUNT(DISTINCT u.id) -
                COUNT(DISTINCT CASE WHEN a.status IN ('Present', 'Late') THEN u.id END),
                0
            ) AS absent_count
        FROM class_sessions cs
        CROSS JOIN users u
        LEFT JOIN attendance a
            ON a.attendance_date = cs.class_date
           AND a.user_id = u.user_id
        WHERE cs.status = 'scheduled'
          AND cs.class_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
          AND cs.class_date <= CURDATE()
          AND u.role = 'user'
        GROUP BY cs.class_date
        ORDER BY cs.class_date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $chartMap = [];

    foreach ($chartRows as $r) {
        $chartMap[$r['attendance_date']] = $r;
    }

    for ($i = 6; $i >= 0; $i--) {

        $day = date('Y-m-d', strtotime('-' . $i . ' days'));

        $chartLabels[] = date('D', strtotime($day));

        $chartPresent[] = isset($chartMap[$day])
            ? (int)$chartMap[$day]['present_count'] : 0;

        $chartLate[] = isset($chartMap[$day])
            ? (int)$chartMap[$day]['late_count'] : 0;

        $chartAbsent[] = isset($chartMap[$day])
            ? (int)$chartMap[$day]['absent_count'] : 0;
    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = 'Dashboard data could not be loaded. Please verify the database connection and schema.';
}


// ==========================================
// ADMIN PROFILE
// ==========================================

$adminName = $_SESSION['auth_user']['first_name'] ?? 'Administrator';
$adminEmail = $_SESSION['auth_user']['email'] ?? '';

$adminInitial = strtoupper(substr(trim((string)$adminName), 0, 1));

if ($adminInitial === '') {
    $adminInitial = 'A';
}

require __DIR__ . '/../includes/header.php';
?>

<style>

/* ==========================================
   SMARTATTEND PREMIUM GLASS DASHBOARD
========================================== */

:root {
    --sa-sidebar: #101828;
    --sa-sidebar-hover: #26354d;
    --sa-primary: #4f46e5;
    --sa-primary-dark: #4338ca;
    --sa-bg: #f1f5f9;
    --sa-card: #ffffff;
    --sa-text: #172033;
    --sa-muted: #64748b;
    --sa-border: #e2e8f0;
    --sa-glass: rgba(255,255,255,.76);
    --sa-shadow: 0 12px 35px rgba(15,23,42,.065);
}

.sa-admin,
.sa-admin * {
    box-sizing: border-box;
}

.sa-admin {
    display: flex;
    max-width: 1600px;
    min-height: 900px;
    margin: 0 auto;
    border: 1px solid #e8edf4;
    border-radius: 22px;
    overflow: hidden;
    background: var(--sa-bg);
    color: var(--sa-text);
    font-family: Inter, Arial, sans-serif;
}


/* ==========================================
   ANIMATIONS
========================================== */

@keyframes saEntrance {
    0% {
        opacity: 0;
        transform: translateY(35px) scale(.95);
    }

    75% {
        opacity: 1;
        transform: translateY(-4px) scale(1.01);
    }

    100% {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes saFloat {
    0%, 100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-6px);
    }
}

@keyframes saPulse {
    0%, 100% {
        box-shadow: 0 0 0 0 rgba(34,197,94,.15);
    }

    50% {
        box-shadow: 0 0 0 6px rgba(34,197,94,.06);
    }
}

@keyframes saShimmer {
    0% {
        left: -120%;
    }

    100% {
        left: 150%;
    }
}

@keyframes saHeroEntry {
    from {
        opacity: 0;
        transform: translateY(22px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}


/* ==========================================
   SIDEBAR
========================================== */

.sa-sidebar {
    width: 250px;
    flex: 0 0 250px;
    background: var(--sa-sidebar);
    color: #fff;
    padding: 25px 15px;
    display: flex;
    flex-direction: column;
}

.sa-brand {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 0 10px 30px;
    font-size: 19px;
    font-weight: 900;
}

.sa-brand-mark {
    height: 42px;
    width: 42px;
    border-radius: 14px;
    display: grid;
    place-items: center;
    background: linear-gradient(135deg,#7770ff,#22b8cf);
    font-size: 21px;
    box-shadow: 0 8px 24px #6366f155;
}

.sa-brand small {
    display: block;
    color: #9aa8bd;
    font-size: 9px;
    letter-spacing: 1.5px;
    margin-top: 3px;
}

.sa-nav-label {
    font-size: 9px;
    letter-spacing: 1.7px;
    color: #8190a7;
    font-weight: 900;
    padding: 12px;
}

.sa-nav {
    display: grid;
    gap: 5px;
}

.sa-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 13px;
    border-radius: 11px;
    color: #c4cede !important;
    text-decoration: none !important;
    font-size: 12px;
    font-weight: 700;
    transition: .25s ease;
}

.sa-link:hover,
.sa-link.active {
    background: var(--sa-sidebar-hover);
    color: #fff !important;
    transform: translateX(3px);
}

.sa-link.active {
    background: linear-gradient(90deg,#5146b84d,#26354d);
    box-shadow: inset 3px 0 #928bff;
}

.sa-link-icon {
    width: 20px;
    text-align: center;
    color: #a5b4fc;
    font-size: 17px;
}

.sa-side-spacer {
    flex: 1;
    min-height: 30px;
}

.sa-side-user {
    border-top: 1px solid #344055;
    padding: 17px 8px 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.sa-side-avatar {
    width: 35px;
    height: 35px;
    border-radius: 12px;
    background: #343b69;
    display: grid;
    place-items: center;
    font-weight: 900;
}

.sa-side-user b {
    display: block;
    font-size: 11px;
}

.sa-side-user small {
    display: block;
    color: #91a0b6;
    font-size: 9px;
    margin-top: 3px;
}


/* ==========================================
   MAIN CONTENT
========================================== */

.sa-main {
    flex: 1;
    min-width: 0;
    padding: 26px 29px;
    background: var(--sa-bg);
}

.sa-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 23px;
    animation: saHeroEntry .6s ease both;
}

.sa-kicker {
    font-size: 9px;
    font-weight: 900;
    letter-spacing: 1.5px;
    color: var(--sa-muted);
}

.sa-topbar h1 {
    font-size: 25px;
    letter-spacing: -.7px;
    margin: 5px 0 0;
    font-weight: 900;
    color: var(--sa-text);
}

.sa-top-right {
    display: flex;
    align-items: center;
    gap: 13px;
}

.sa-date {
    background: var(--sa-glass);
    border: 1px solid #fff;
    border-radius: 11px;
    padding: 10px 13px;
    font-size: 10px;
    font-weight: 800;
    color: #475569;
    box-shadow: 0 4px 15px #0f172a08;
    backdrop-filter: blur(12px);
}

.sa-admin-profile {
    display: flex;
    align-items: center;
    gap: 9px;
}

.sa-admin-avatar {
    width: 40px;
    height: 40px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    background: #e8eaff;
    color: #4f46e5;
    font-weight: 900;
    border: 2px solid #fff;
    box-shadow: 0 4px 12px #0f172a10;
}

.sa-admin-profile b {
    display: block;
    font-size: 11px;
}

.sa-admin-profile small {
    display: block;
    color: var(--sa-muted);
    font-size: 9px;
    margin-top: 3px;
}


/* ==========================================
   HERO
========================================== */

.sa-hero {
    position: relative;
    overflow: hidden;
    border-radius: 19px;
    padding: 25px 27px;
    margin-bottom: 17px;
    color: #fff;
    background: linear-gradient(115deg,#4338ca,#6366f1 58%,#818cf8);
    box-shadow: 0 14px 32px #4f46e526;
    animation: saHeroEntry .75s ease both;
}

.sa-hero:before,
.sa-hero:after {
    content: "";
    position: absolute;
    border: 1px solid #ffffff28;
    border-radius: 50%;
    pointer-events: none;
}

.sa-hero:before {
    width: 250px;
    height: 250px;
    right: 45px;
    top: -155px;
    box-shadow: 0 0 0 28px #ffffff0c,0 0 0 58px #ffffff09;
}

.sa-hero:after {
    width: 100px;
    height: 100px;
    right: 220px;
    bottom: -75px;
}

.sa-hero h2 {
    position: relative;
    z-index: 1;
    margin: 0 0 7px;
    font-size: 20px;
    font-weight: 900;
    color: #fff;
}

.sa-hero p {
    position: relative;
    z-index: 1;
    margin: 0;
    max-width: 650px;
    font-size: 11px;
    line-height: 1.7;
    color: #e7e9ff;
}

.sa-quick-actions {
    position: relative;
    z-index: 2;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 17px;
}

.sa-action {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    border-radius: 9px;
    padding: 9px 12px;
    text-decoration: none !important;
    font-size: 10px;
    font-weight: 900;
    transition: .3s ease;
}

.sa-action.primary {
    background: #fff;
    color: #4338ca !important;
}

.sa-action.ghost {
    background: #ffffff20;
    color: #fff !important;
    border: 1px solid #ffffff40;
}

.sa-action:hover {
    transform: translateY(-4px) scale(1.03);
    box-shadow: 0 9px 20px #10182830;
}


/* ==========================================
   PREMIUM STATISTIC CARDS
========================================== */


/* ==========================================
   SMARTATTEND — PREMIUM COLORFUL STAT CARDS
========================================== */

.sa-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}

.sa-stat {
    --accent: #7158f5;
    --accent2: #a78bfa;
    --glow: rgba(113, 88, 245, .25);

    position: relative;
    isolation: isolate;
    overflow: hidden;

    min-height: 155px;
    padding: 21px;

    border: 1px solid rgba(255,255,255,.65);
    border-radius: 21px;

    background:
        linear-gradient(135deg,
            rgba(255,255,255,.98),
            rgba(245,247,255,.92));

    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);

    box-shadow:
        0 8px 25px rgba(31,41,55,.055),
        0 2px 8px rgba(31,41,55,.035);

    opacity: 0;
    animation: saEntrance .8s cubic-bezier(.2,.8,.2,1) forwards;

    transition:
        transform .35s ease,
        box-shadow .35s ease,
        border-color .35s ease;
}

/* Individual card colors */

.sa-stat:nth-child(1) {
    --accent: #7554ed;
    --accent2: #ad72ff;
    --glow: rgba(117,84,237,.28);
    animation-delay: .10s;
}

.sa-stat:nth-child(2) {
    --accent: #1688ed;
    --accent2: #40c5ff;
    --glow: rgba(22,136,237,.27);
    animation-delay: .22s;
}

.sa-stat:nth-child(3) {
    --accent: #0caa78;
    --accent2: #45dfaa;
    --glow: rgba(12,170,120,.25);
    animation-delay: .34s;
}

.sa-stat:nth-child(4) {
    --accent: #ed8a28;
    --accent2: #ffc15c;
    --glow: rgba(237,138,40,.27);
    animation-delay: .46s;
}

/* Top accent line */

.sa-stat::after {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(
        90deg,
        var(--accent),
        var(--accent2)
    );
    z-index: 2;
}

/* Background glow */

.sa-stat::before {
    content: "";
    position: absolute;
    width: 175px;
    height: 175px;
    right: -75px;
    top: -85px;
    border-radius: 50%;
    background: var(--glow);
    filter: blur(28px);
    opacity: .7;
    z-index: -1;
    transition: transform .5s ease;
}

.sa-stat:hover::before {
    transform: scale(1.6);
}

/* Hover */

.sa-stat:hover {
    transform: translateY(-8px);
    border-color: var(--accent);
    box-shadow:
        0 18px 38px var(--glow),
        0 8px 18px rgba(15,23,42,.07);
}

/* Card header */

.sa-stat-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.sa-stat-label {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .65px;
    text-transform: uppercase;
    color: #64748b;
}

/* Icon */

.sa-stat-icon {
    width: 45px;
    height: 45px;
    flex-shrink: 0;

    display: grid;
    place-items: center;

    border-radius: 15px;
    font-size: 21px;

    color: white;
    background: linear-gradient(
        135deg,
        var(--accent),
        var(--accent2)
    );

    box-shadow: 0 7px 18px var(--glow);

    transition: transform .4s ease;
}

.sa-stat:hover .sa-stat-icon {
    transform: rotate(-8deg) scale(1.12);
}

/* Number */

.sa-stat-value {
    font-size: clamp(25px, 2.2vw, 32px);
    line-height: 1.15;
    font-weight: 900;
    letter-spacing: -1px;
    margin-top: 16px;

    color: var(--accent);

    transition: transform .35s ease;
}

.sa-stat:hover .sa-stat-value {
    transform: translateX(5px);
}

/* Note */

.sa-stat-note {
    font-size: 10px;
    font-weight: 600;
    color: #8995a8;
    margin-top: 6px;
}

/* Progress */

.sa-stat-progress {
    height: 5px;
    width: 100%;
    margin-top: 17px;
    overflow: hidden;
    border-radius: 20px;
    background: rgba(148,163,184,.17);
}

.sa-stat-progress span {
    display: block;
    height: 100%;
    width: 0;
    border-radius: inherit;

    background: linear-gradient(
        90deg,
        var(--accent),
        var(--accent2)
    );

    box-shadow: 0 0 12px var(--glow);
    transition: width 1.4s cubic-bezier(.2,.8,.2,1);
}

/* Entrance animation */

@keyframes saEntrance {
    from {
        opacity: 0;
        transform: translateY(25px) scale(.97);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* Responsive */

@media (max-width: 1100px) {
    .sa-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 560px) {
    .sa-stats {
        grid-template-columns: 1fr;
        gap: 13px;
    }

    .sa-stat {
        min-height: 140px;
        padding: 18px;
    }

    .sa-stat-value {
        font-size: 27px;
    }
}

/* Accessibility */

@media (prefers-reduced-motion: reduce) {
    .sa-stat {
        animation: none;
        opacity: 1;
        transition: none;
    }

    .sa-stat *,
    .sa-stat::before {
        transition: none !important;
    }
}


/* ==========================================
   CHART PANELS
========================================== */

.sa-grid-two {
    display: grid;
    grid-template-columns: minmax(0,1.45fr) minmax(280px,.85fr);
    gap: 15px;
    margin-bottom: 16px;
}

.sa-panel {
    background: var(--sa-glass);
    border: 1px solid #ffffffdc;
    border-radius: 16px;
    box-shadow: var(--sa-shadow);
    backdrop-filter: blur(16px);
    overflow: hidden;
    min-width: 0;
    transition: .35s ease;
}

.sa-panel:hover {
    transform: translateY(-4px);
    box-shadow: 0 18px 42px rgba(15,23,42,.10);
}

.sa-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 16px 18px;
    border-bottom: 1px solid #e7edf4;
}

.sa-panel-head h3 {
    font-size: 12px;
    margin: 0;
    font-weight: 900;
    color: #172033;
}

.sa-panel-head p {
    font-size: 9px;
    margin: 4px 0 0;
    color: #8491a4;
}

.sa-live {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 9px;
    font-weight: 900;
    color: #168a59;
    background: #e4f8ee;
    padding: 6px 8px;
    border-radius: 20px;
}

.sa-live i {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #22c55e;
    display: inline-block;
    animation: saPulse 1.8s infinite;
}

.sa-chart-box {
    padding: 13px 16px 16px;
    height: 245px;
    position: relative;
}

.sa-chart-box canvas {
    width: 100% !important;
    height: 100% !important;
}

.sa-donut-wrap {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 18px;
    padding: 20px 16px 13px;
    min-height: 190px;
}

.sa-donut {
    width: 142px;
    height: 142px;
    position: relative;
    flex: 0 0 142px;
}

.sa-donut canvas {
    width: 100% !important;
    height: 100% !important;
}

.sa-donut-center {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}

.sa-donut-center b {
    font-size: 24px;
    color: #172033;
}

.sa-donut-center small {
    font-size: 8px;
    color: #8793a5;
    font-weight: 800;
    letter-spacing: .6px;
}

.sa-legend {
    display: grid;
    gap: 12px;
}

.sa-legend-row {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 9px;
    color: #64748b;
    font-weight: 800;
}

.sa-legend-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.sa-legend-row b {
    margin-left: auto;
    color: #172033;
    font-size: 11px;
}

.sa-mini-kpis {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 8px;
    padding: 0 15px 16px;
}

.sa-mini-kpi {
    border-radius: 10px;
    padding: 9px;
    background: #ffffffa8;
    border: 1px solid #edf1f6;
    text-align: center;
}

.sa-mini-kpi b {
    display: block;
    font-size: 15px;
    color: #172033;
}

.sa-mini-kpi span {
    font-size: 8px;
    color: #8491a4;
    font-weight: 800;
}


/* ==========================================
   BOTTOM PANELS
========================================== */

.sa-bottom-grid {
    display: grid;
    grid-template-columns: minmax(0,1.15fr) minmax(290px,.85fr);
    gap: 15px;
    margin-bottom: 16px;
}

.sa-panel-link {
    font-size: 9px;
    font-weight: 900;
    color: #4f46e5 !important;
    text-decoration: none !important;
    white-space: nowrap;
}

.sa-panel-link:hover {
    color: #312e81 !important;
}

.sa-table-wrap {
    overflow-x: auto;
}

.sa-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 10px;
}

.sa-table th {
    padding: 11px 13px;
    text-align: left;
    background: #f8fafc;
    color: #8491a4;
    font-size: 8px;
    letter-spacing: .7px;
    text-transform: uppercase;
    white-space: nowrap;
}

.sa-table td {
    padding: 11px 13px;
    border-bottom: 1px solid #edf1f6;
    color: #334155;
    white-space: nowrap;
}

.sa-table tr:last-child td {
    border-bottom: 0;
}

.sa-table tbody tr {
    transition: background .2s ease;
}

.sa-table tbody tr:hover {
    background: #f3f4ff;
}

.sa-student {
    display: flex;
    align-items: center;
    gap: 8px;
}

.sa-student-avatar {
    width: 29px;
    height: 29px;
    border-radius: 9px;
    display: grid;
    place-items: center;
    background: #eeedff;
    color: #5b50e8;
    font-size: 10px;
    font-weight: 900;
}

.sa-student b {
    display: block;
    font-size: 10px;
    color: #172033;
}

.sa-student small {
    display: block;
    font-size: 8px;
    color: #8491a4;
    margin-top: 2px;
}

.sa-pill {
    display: inline-block;
    padding: 4px 7px;
    border-radius: 20px;
    font-size: 8px;
    font-weight: 900;
}

.sa-pill.present {
    background: #e4f8ee;
    color: #168a59;
}

.sa-pill.late {
    background: #fff4df;
    color: #b7791f;
}

.sa-pill.absent {
    background: #fff0f0;
    color: #d14b4b;
}

.sa-pill.neutral {
    background: #f1f5f9;
    color: #64748b;
}


/* ==========================================
   ACTIVITY TIMELINE
========================================== */

.sa-timeline {
    padding: 5px 17px 13px;
}

.sa-event {
    display: flex;
    gap: 11px;
    padding: 12px 0;
    border-bottom: 1px solid #edf1f6;
    transition: transform .25s ease;
}

.sa-event:hover {
    transform: translateX(4px);
}

.sa-event:last-child {
    border-bottom: 0;
}

.sa-event-icon {
    width: 30px;
    height: 30px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    flex: 0 0 30px;
    background: #e8f3ff;
    color: #2584d8;
    font-size: 13px;
}

.sa-event-copy {
    min-width: 0;
    flex: 1;
}

.sa-event-copy b {
    display: block;
    font-size: 10px;
    color: #263247;
    line-height: 1.5;
}

.sa-event-copy small {
    display: block;
    font-size: 8px;
    color: #8a96a8;
    margin-top: 3px;
}

.sa-empty {
    padding: 25px 15px;
    text-align: center;
    color: #8793a5;
    font-size: 10px;
}

.sa-footer {
    text-align: center;
    color: #9aa5b5;
    font-size: 8px;
    padding: 2px 0 8px;
}

.sa-error {
    padding: 11px 14px;
    border: 1px solid #fecdd3;
    background: #fff1f2;
    color: #b42335;
    border-radius: 10px;
    font-size: 11px;
    margin-bottom: 15px;
}


/* ==========================================
   RESPONSIVE
========================================== */

@media(max-width:1100px) {

    .sa-stats {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    .sa-grid-two,
    .sa-bottom-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width:760px) {

    .sa-admin {
        display: block;
        border-radius: 0;
        border: 0;
    }

    .sa-sidebar {
        width: auto;
        padding: 13px;
        display: block;
    }

    .sa-brand {
        padding: 0 5px 12px;
    }

    .sa-nav-label,
    .sa-side-spacer,
    .sa-side-user {
        display: none;
    }

    .sa-nav {
        display: flex;
        overflow-x: auto;
        gap: 5px;
    }

    .sa-link {
        white-space: nowrap;
        padding: 9px 10px;
    }

    .sa-main {
        padding: 18px 12px;
    }

    .sa-topbar {
        align-items: flex-start;
    }

    .sa-topbar h1 {
        font-size: 21px;
    }

    .sa-date {
        display: none;
    }

    .sa-admin-profile small {
        display: none;
    }
}

@media(max-width:480px) {

    .sa-stats {
        gap: 9px;
    }

    .sa-stat {
        padding: 12px;
    }

    .sa-stat-value {
        font-size: 23px;
    }

    .sa-stat-label {
        font-size: 9px;
    }

    .sa-hero {
        padding: 21px 18px;
    }

    .sa-hero h2 {
        font-size: 18px;
    }

    .sa-donut-wrap {
        gap: 10px;
    }

    .sa-donut {
        width: 120px;
        height: 120px;
        flex-basis: 120px;
    }

    .sa-mini-kpis {
        gap: 5px;
    }

    .sa-mini-kpi {
        padding: 8px 4px;
    }
}

@media(prefers-reduced-motion:reduce) {

    .sa-admin *,
    .sa-admin *::before,
    .sa-admin *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }

    .sa-stat {
        opacity: 1;
    }
}

</style>


<div class="sa-admin">

    <!-- =====================================
         SIDEBAR
    ====================================== -->

    <aside class="sa-sidebar">

        <div class="sa-brand">
            <span class="sa-brand-mark">✦</span>

            <span>
                SA<span style="color:#918aff">SMART</span>
                <small>ATTEND CONTROL CENTER</small>
            </span>
        </div>

        <div class="sa-nav-label">WORKSPACE</div>

        <nav class="sa-nav">

            <a class="sa-link active" href="dashboard.php">
                <span class="sa-link-icon">▦</span>
                Dashboard
            </a>

            <a class="sa-link" href="create_user.php">
                <span class="sa-link-icon">♙</span>
                Student Management
            </a>

            <a class="sa-link" href="attendance.php">
                <span class="sa-link-icon">◷</span>
                Attendance Records
            </a>

            <a class="sa-link" href="class_sessions.php">
                <span class="sa-link-icon">▦</span>
                Class Schedule
            </a>

            <a class="sa-link" href="face_registration.php">
                <span class="sa-link-icon">◎</span>
                Face Registration
            </a>

            <a class="sa-link" href="reports.php">
                <span class="sa-link-icon">▤</span>
                Reports & Analytics
            </a>

        </nav>

        <div class="sa-nav-label" style="margin-top:16px">
            ADMINISTRATION
        </div>

        <nav class="sa-nav">

            <a class="sa-link" href="admins.php">
                <span class="sa-link-icon">♧</span>
                Admin Management
            </a>

            <a class="sa-link" href="activity_log.php">
                <span class="sa-link-icon">⌁</span>
                Activity Logs
            </a>

        </nav>

        <div class="sa-side-spacer"></div>

        <a class="sa-link" href="logout.php">
            <span class="sa-link-icon">⇥</span>
            Logout
        </a>

        <div class="sa-side-user">

            <div class="sa-side-avatar">
                <?= h($adminInitial) ?>
            </div>

            <div>
                <b><?= h($adminName) ?></b>
                <small>System Administrator</small>
            </div>

        </div>

    </aside>


    <!-- =====================================
         MAIN DASHBOARD
    ====================================== -->

    <main class="sa-main">

        <!-- TOPBAR -->

        <header class="sa-topbar">

            <div>
                <div class="sa-kicker">
                    SMART ATTEND / CONTROL CENTER
                </div>

                <h1>Dashboard Overview</h1>
            </div>

            <div class="sa-top-right">

                <div class="sa-date">
                    ▣ <?= h(date('D, d M Y')) ?>
                </div>

                <div class="sa-admin-profile">

                    <div class="sa-admin-avatar">
                        <?= h($adminInitial) ?>
                    </div>

                    <div>
                        <b><?= h($adminName) ?></b>
                        <small><?= h($adminEmail) ?></small>
                    </div>

                </div>

            </div>

        </header>


        <?php if ($error !== ''): ?>

            <div class="sa-error">
                <?= h($error) ?>
            </div>

        <?php endif; ?>


        <!-- HERO SECTION -->

        <section class="sa-hero">

            <h2>
                Welcome back, <?= h($adminName) ?> ✨
            </h2>

            <p>
                Your identity and attendance workspace at a glance.
                Track today's activity, manage student profiles and
                launch the SmartAttend verification workflow.
            </p>

            <div class="sa-quick-actions">

                <a class="sa-action primary" href="attendance/scan.php">
                    ▦ Launch QR Scanner
                </a>

                <a class="sa-action ghost" href="create_user.php">
                    ＋ Add Student
                </a>

                <a class="sa-action ghost" href="qr_generator.php">
                    ⌗ Generate Student QR
                </a>

                <a class="sa-action ghost" href="reports.php">
                    ↗ Open Reports
                </a>

            </div>

        </section>


        <!-- =================================
             ANIMATED STATISTICS
        ================================== -->

        <section class="sa-stats">

            <!-- TOTAL STUDENTS -->

            <div class="sa-stat">

                <div class="sa-stat-head">

                    <span class="sa-stat-label">
                        Total Students
                    </span>

                    <span class="sa-stat-icon sa-purple">
                        ♙
                    </span>

                </div>

                <div class="sa-stat-value"
                     data-count="<?= (int)$totalStudents ?>">
                    0
                </div>

                <div class="sa-stat-note">
                    Registered student accounts
                </div>

                <div class="sa-stat-progress">
                    <span data-width="75"></span>
                </div>

            </div>


            <!-- TODAY'S ATTENDANCE -->

            <div class="sa-stat">

                <div class="sa-stat-head">

                    <span class="sa-stat-label">
                        Today's Attendance
                    </span>

                    <span class="sa-stat-icon sa-blue">
                        ◷
                    </span>

                </div>

                <div class="sa-stat-value"
                     data-count="<?= (int)$todayAttendance ?>">
                    0
                </div>

                <div class="sa-stat-note">
                    Attendance entries recorded today
                </div>

                <div class="sa-stat-progress">
                    <span data-width="55"></span>
                </div>

            </div>


            <!-- TOTAL RECORDS -->

            <div class="sa-stat">

                <div class="sa-stat-head">

                    <span class="sa-stat-label">
                        Total Records
                    </span>

                    <span class="sa-stat-icon sa-green">
                        ✓
                    </span>

                </div>

                <div class="sa-stat-value"
                     data-count="<?= (int)$totalAttendance ?>">
                    0
                </div>

                <div class="sa-stat-note">
                    All-time attendance entries
                </div>

                <div class="sa-stat-progress">
                    <span data-width="90"></span>
                </div>

            </div>


            <!-- FACE PROFILES -->

            <div class="sa-stat">

                <div class="sa-stat-head">

                    <span class="sa-stat-label">
                        Face Profiles
                    </span>

                    <span class="sa-stat-icon sa-orange">
                        ◎
                    </span>

                </div>

                <div class="sa-stat-value"
                     data-count="<?= (int)$faceRegistered ?>">
                    0
                </div>

                <div class="sa-stat-note">
                    <?= number_format($totalAdmins) ?>
                    administrator account(s)
                </div>

                <div class="sa-stat-progress">
                    <span data-width="65"></span>
                </div>

            </div>

        </section>


        <!-- =================================
             ATTENDANCE CHARTS
        ================================== -->

        <section class="sa-grid-two">

            <!-- PERFORMANCE CHART -->

            <div class="sa-panel">

                <div class="sa-panel-head">

                    <div>
                        <h3>Attendance Performance</h3>

                        <p>
                            Daily attendance status · last 7 days
                        </p>
                    </div>

                    <span class="sa-live">
                        <i></i> LIVE DATA
                    </span>

                </div>

                <div class="sa-chart-box">

                    <canvas
                        id="attendanceTrend"
                        aria-label="Attendance performance chart">
                    </canvas>

                </div>

            </div>


            <!-- ATTENDANCE MIX -->

            <div class="sa-panel">

                <div class="sa-panel-head">

                    <div>
                        <h3>Today's Attendance Mix</h3>

                        <p>
                            Present, late and absent records
                        </p>
                    </div>

                    <span class="sa-live">
                        <i></i> TODAY
                    </span>

                </div>

                <div class="sa-donut-wrap">

                    <div class="sa-donut">

                        <canvas id="attendanceMix"></canvas>

                        <div class="sa-donut-center">

                            <b><?= number_format($todayAttendance) ?></b>

                            <small>RECORDS</small>

                        </div>

                    </div>

                    <div class="sa-legend">

                        <div class="sa-legend-row">

                            <i class="sa-legend-dot"
                               style="background:#22c55e"></i>

                            Present

                            <b><?= number_format($todayPresent) ?></b>

                        </div>

                        <div class="sa-legend-row">

                            <i class="sa-legend-dot"
                               style="background:#f59e0b"></i>

                            Late

                            <b><?= number_format($todayLate) ?></b>

                        </div>

                        <div class="sa-legend-row">

                            <i class="sa-legend-dot"
                               style="background:#ef4444"></i>

                            Absent

                            <b><?= number_format($todayAbsent) ?></b>

                        </div>

                    </div>

                </div>


                <div class="sa-mini-kpis">

                    <div class="sa-mini-kpi">
                        <b><?= number_format($todayPresent) ?></b>
                        <span>PRESENT</span>
                    </div>

                    <div class="sa-mini-kpi">
                        <b><?= number_format($todayLate) ?></b>
                        <span>LATE</span>
                    </div>

                    <div class="sa-mini-kpi">
                        <b><?= number_format($todayAbsent) ?></b>
                        <span>ABSENT</span>
                    </div>

                </div>

            </div>

        </section>


        <!-- =================================
             STUDENTS AND RECENT ACTIVITY
        ================================== -->

        <section class="sa-bottom-grid">


            <!-- STUDENT QUICK VIEW -->

            <div class="sa-panel">

                <div class="sa-panel-head">

                    <div>
                        <h3>Student Profile Quick View</h3>

                        <p>
                            Recently registered student accounts
                        </p>
                    </div>

                    <a class="sa-panel-link" href="create_user.php">
                        MANAGE ALL ↗
                    </a>

                </div>


                <div class="sa-table-wrap">

                    <table class="sa-table">

                        <thead>

                            <tr>
                                <th>STUDENT</th>
                                <th>STUDENT ID</th>
                                <th>FACE PROFILE</th>
                                <th>JOINED</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!$students): ?>

                            <tr>
                                <td colspan="4" class="sa-empty">
                                    No student profiles found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($students as $student):

                                $fullName = trim(
                                    ($student['first_name'] ?? '') . ' ' .
                                    ($student['last_name'] ?? '')
                                );

                                $initial = strtoupper(
                                    substr(
                                        $fullName !== '' ? $fullName : 'S',
                                        0,
                                        1
                                    )
                                );

                                $hasFace = trim(
                                    (string)($student['face_photo'] ?? '')
                                ) !== '';

                            ?>

                                <tr>

                                    <td>

                                        <div class="sa-student">

                                            <span class="sa-student-avatar">
                                                <?= h($initial) ?>
                                            </span>

                                            <span>

                                                <b>
                                                    <?= h(
                                                        $fullName !== ''
                                                        ? $fullName
                                                        : 'Unnamed Student'
                                                    ) ?>
                                                </b>

                                                <small>
                                                    <?= h($student['email'] ?? '') ?>
                                                </small>

                                            </span>

                                        </div>

                                    </td>

                                    <td>
                                        <?= h($student['user_id'] ?? '—') ?>
                                    </td>

                                    <td>

                                        <span class="sa-pill <?= $hasFace ? 'present' : 'neutral' ?>">

                                            <?= $hasFace ? 'Registered' : 'Pending' ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= !empty($student['created_at'])
                                            ? h(date(
                                                'd M Y',
                                                strtotime($student['created_at'])
                                            ))
                                            : '—'
                                        ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>


            <!-- RECENT ACTIVITY -->

            <div class="sa-panel">

                <div class="sa-panel-head">

                    <div>
                        <h3>Recent Activity Timeline</h3>

                        <p>
                            Latest attendance events
                        </p>
                    </div>

                    <a class="sa-panel-link" href="attendance.php">
                        VIEW ALL ↗
                    </a>

                </div>


                <div class="sa-timeline">

                    <?php if (!$recentActivity): ?>

                        <div class="sa-empty">
                            No recent attendance activity.
                        </div>

                    <?php else: ?>

                        <?php foreach ($recentActivity as $event):

                            $eventName = trim(
                                ($event['first_name'] ?? '') . ' ' .
                                ($event['last_name'] ?? '')
                            );

                            $eventStatus = strtolower(
                                trim((string)($event['status'] ?? ''))
                            );

                            $eventClass = in_array(
                                $eventStatus,
                                ['present','late','absent'],
                                true
                            ) ? $eventStatus : 'neutral';

                            $eventTime = !empty($event['created_at'])
                                ? date(
                                    'd M, h:i A',
                                    strtotime($event['created_at'])
                                )
                                : '';

                        ?>

                            <div class="sa-event">

                                <div class="sa-event-icon">

                                    <?= $eventClass === 'present'
                                        ? '✓'
                                        : ($eventClass === 'late'
                                            ? '◷'
                                            : ($eventClass === 'absent'
                                                ? '−'
                                                : '•'))
                                    ?>

                                </div>


                                <div class="sa-event-copy">

                                    <b>

                                        <?= h(
                                            $eventName !== ''
                                            ? $eventName
                                            : 'Student ' . $event['user_id']
                                        ) ?>

                                        ·

                                        <?= h(
                                            ucfirst(
                                                $eventStatus !== ''
                                                ? $eventStatus
                                                : 'Unknown'
                                            )
                                        ) ?>

                                    </b>

                                    <small>

                                        <?= h($event['user_id']) ?>

                                        &nbsp;·&nbsp;

                                        <?= h($eventTime) ?>

                                    </small>

                                </div>


                                <span class="sa-pill <?= h($eventClass) ?>">

                                    <?= h(ucfirst($eventClass)) ?>

                                </span>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </div>

        </section>


        <div class="sa-footer">
            SMART ATTEND CONTROL CENTER
            · IDENTITY · ATTENDANCE · INSIGHT
        </div>

    </main>

</div>


<!-- ==========================================
     CHART.JS
========================================== -->

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>


<script>

/* ==========================================
   SMARTATTEND DASHBOARD JAVASCRIPT
========================================== */

(function () {

    'use strict';


    // ======================================
    // ANIMATED NUMBER COUNTER
    // ======================================

    const statNumbers = document.querySelectorAll(
        '.sa-stat-value[data-count]'
    );

    function animateCounter(element, delay) {

        const target = Number(element.dataset.count);

        if (!Number.isFinite(target)) return;

        const duration = 1400;
        const startTime = performance.now() + delay;

        function update(currentTime) {

            if (currentTime < startTime) {
                requestAnimationFrame(update);
                return;
            }

            const progress = Math.min(
                (currentTime - startTime) / duration,
                1
            );

            const eased = 1 - Math.pow(1 - progress, 4);

            const current = Math.floor(target * eased);

            element.textContent = current.toLocaleString();

            if (progress < 1) {

                requestAnimationFrame(update);

            } else {

                element.textContent = target.toLocaleString();

            }

        }

        requestAnimationFrame(update);
    }


    statNumbers.forEach(function (element, index) {

        animateCounter(element, 450 + (index * 130));

    });


    // ======================================
    // ANIMATED PROGRESS BARS
    // ======================================

    document.querySelectorAll(
        '.sa-stat-progress span'
    ).forEach(function (bar, index) {

        const width = bar.dataset.width || 0;

        setTimeout(function () {

            bar.style.width = width + '%';

        }, 800 + (index * 150));

    });


    // ======================================
    // CHART DATA FROM PHP
    // ======================================

    const labels = <?= json_encode(
        $chartLabels,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const present = <?= json_encode(
        $chartPresent,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const late = <?= json_encode(
        $chartLate,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const absent = <?= json_encode(
        $chartAbsent,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;


    if (typeof Chart === 'undefined') {

        console.error('Chart.js could not be loaded.');

        return;

    }


    // ======================================
    // ATTENDANCE PERFORMANCE LINE CHART
    // ======================================

    const trend = document.getElementById(
        'attendanceTrend'
    );

    if (trend) {

        new Chart(trend, {

            type: 'line',

            data: {

                labels: labels,

                datasets: [

                    {
                        label: 'Present',
                        data: present,
                        borderColor: '#22c55e',
                        backgroundColor: 'rgba(34,197,94,.10)',
                        fill: true,
                        tension: .38,
                        borderWidth: 2.5,
                        pointRadius: 3,
                        pointHoverRadius: 5
                    },

                    {
                        label: 'Late',
                        data: late,
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245,158,11,.06)',
                        fill: false,
                        tension: .38,
                        borderWidth: 2,
                        pointRadius: 3
                    },

                    {
                        label: 'Absent',
                        data: absent,
                        borderColor: '#ef4444',
                        backgroundColor: 'rgba(239,68,68,.05)',
                        fill: false,
                        tension: .38,
                        borderWidth: 2,
                        pointRadius: 3
                    }

                ]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                interaction: {
                    mode: 'index',
                    intersect: false
                },

                animation: {
                    duration: 1500,
                    easing: 'easeOutQuart'
                },

                plugins: {

                    legend: {

                        position: 'bottom',

                        labels: {
                            usePointStyle: true,
                            boxWidth: 7,
                            boxHeight: 7,
                            padding: 16,
                            font: {
                                size: 9,
                                family: 'Arial'
                            }
                        }

                    },

                    tooltip: {

                        backgroundColor: '#101828',
                        padding: 10,

                        titleFont: {
                            size: 10
                        },

                        bodyFont: {
                            size: 10
                        }

                    }

                },

                scales: {

                    x: {

                        grid: {
                            display: false
                        },

                        ticks: {
                            color: '#8491a4',
                            font: {
                                size: 9
                            }
                        }

                    },

                    y: {

                        beginAtZero: true,

                        grid: {
                            color: 'rgba(148,163,184,.16)'
                        },

                        ticks: {
                            precision: 0,
                            color: '#8491a4',
                            font: {
                                size: 9
                            }
                        }

                    }

                }

            }

        });

    }


    // ======================================
    // TODAY'S ATTENDANCE DOUGHNUT CHART
    // ======================================

    const mix = document.getElementById(
        'attendanceMix'
    );

    if (mix) {

        new Chart(mix, {

            type: 'doughnut',

            data: {

                labels: [
                    'Present',
                    'Late',
                    'Absent'
                ],

                datasets: [{

                    data: [
                        <?= (int)$todayPresent ?>,
                        <?= (int)$todayLate ?>,
                        <?= (int)$todayAbsent ?>
                    ],

                    backgroundColor: [
                        '#22c55e',
                        '#f59e0b',
                        '#ef4444'
                    ],

                    borderWidth: 0,

                    hoverOffset: 7

                }]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                cutout: '76%',

                animation: {
                    animateRotate: true,
                    animateScale: true,
                    duration: 1500
                },

                plugins: {

                    legend: {
                        display: false
                    },

                    tooltip: {

                        backgroundColor: '#101828',
                        padding: 10

                    }

                }

            }

        });

    }

})();

</script>


<?php require __DIR__ . '/../includes/footer.php'; ?>
```