
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = 'Attendance Reports';
require_admin();

$error = '';

/* =========================================================
   FILTERS
========================================================= */

$fromDate = trim($_GET['from_date'] ?? '');
$toDate   = trim($_GET['to_date'] ?? '');
$search   = trim($_GET['search'] ?? '');
$status   = trim($_GET['status'] ?? '');

$allowedStatuses = ['Present', 'Absent', 'Late'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

/* =========================================================
   DEFAULT DATES
========================================================= */

if ($fromDate === '') {
    $fromDate = date('Y-m-01');
}

if ($toDate === '') {
    $toDate = date('Y-m-d');
}

function validReportDate($date)
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

if (!validReportDate($fromDate)) {
    $fromDate = date('Y-m-01');
}

if (!validReportDate($toDate)) {
    $toDate = date('Y-m-d');
}

if ($fromDate > $toDate) {
    $temp = $fromDate;
    $fromDate = $toDate;
    $toDate = $temp;
}

/* =========================================================
   REPORT DATA
========================================================= */

$records = [];

$totalRecords = 0;
$totalPresent = 0;
$totalAbsent = 0;
$totalLate = 0;
$selectedStudents = 0;
$scheduledSessions = 0;

try {
    $studentSql = "SELECT COUNT(*) FROM users u WHERE u.role = 'user'";
    $studentParams = [];
    if ($search !== '') {
        $studentSql .= " AND (u.user_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
        $term = '%' . $search . '%';
        $studentParams = [$term, $term, $term, $term];
    }
    $studentStmt = $pdo->prepare($studentSql);
    $studentStmt->execute($studentParams);
    $selectedStudents = (int)$studentStmt->fetchColumn();

    $sessionStmt = $pdo->prepare("
        SELECT COUNT(*) FROM class_sessions
        WHERE status = 'scheduled'
          AND class_date BETWEEN ? AND ?
          AND class_date <= CURDATE()
    ");
    $sessionStmt->execute([$fromDate, $toDate]);
    $scheduledSessions = (int)$sessionStmt->fetchColumn();
    $totalRecords = $selectedStudents * $scheduledSessions;

    $summarySql = "
        SELECT
            SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) AS late_count
        FROM attendance a
        INNER JOIN users u ON u.user_id = a.user_id
        INNER JOIN class_sessions cs ON cs.class_date = a.attendance_date AND cs.status = 'scheduled'
        WHERE a.attendance_date BETWEEN ? AND ?
          AND a.attendance_date <= CURDATE()
    ";
    $summaryParams = [$fromDate, $toDate];
    if ($search !== '') {
        $summarySql .= " AND (u.user_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
        $term = '%' . $search . '%';
        array_push($summaryParams, $term, $term, $term, $term);
    }
    $summaryStmt = $pdo->prepare($summarySql);
    $summaryStmt->execute($summaryParams);
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $totalPresent = (int)($summary['present_count'] ?? 0);
    $totalLate = (int)($summary['late_count'] ?? 0);
    $totalAbsent = max(0, $totalRecords - $totalPresent - $totalLate);

    $where = ['a.attendance_date BETWEEN ? AND ?', 'a.attendance_date <= CURDATE()'];
    $params = [$fromDate, $toDate];
    if ($search !== '') {
        $where[] = "(u.user_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
        $term = '%' . $search . '%';
        array_push($params, $term, $term, $term, $term);
    }
    if ($status !== '') {
        $where[] = 'a.status = ?';
        $params[] = $status;
    }
    $whereSql = implode(' AND ', $where);

    $stmt = $pdo->prepare("
        SELECT a.id, a.attendance_date, a.status,
               u.user_id AS student_id, u.first_name, u.last_name, u.email
        FROM attendance a
        INNER JOIN users u ON u.user_id = a.user_id
        INNER JOIN class_sessions cs ON cs.class_date = a.attendance_date AND cs.status = 'scheduled'
        WHERE $whereSql
        ORDER BY a.attendance_date DESC, u.first_name ASC, u.last_name ASC
    ");
    $stmt->execute($params);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = 'Unable to generate attendance report. Please verify that the class schedule migration has been applied.';
}

/* =========================================================
   PERFORMANCE CALCULATIONS
========================================================= */

$presentPercentage = 0;
$absentPercentage  = 0;
$latePercentage    = 0;

if ($totalRecords > 0) {

    $presentPercentage = round((($totalPresent + $totalLate) / $totalRecords) * 100, 1);
    $absentPercentage  = round(($totalAbsent / $totalRecords) * 100, 1);
    $latePercentage    = round(($totalLate / $totalRecords) * 100, 1);
}

$performanceLabel = 'No Data Yet';
$performanceColor = '#8290a5';

if ($totalRecords > 0) {

    if ($presentPercentage >= 90) {
        $performanceLabel = 'Excellent Performance';
        $performanceColor = '#13b981';
    } elseif ($presentPercentage >= 75) {
        $performanceLabel = 'Good Performance';
        $performanceColor = '#2588ed';
    } elseif ($presentPercentage >= 50) {
        $performanceLabel = 'Average Performance';
        $performanceColor = '#e99a36';
    } else {
        $performanceLabel = 'Needs Improvement';
        $performanceColor = '#ed6075';
    }
}

require __DIR__ . '/../includes/header.php';
?>

<style>
/* =========================================================
   SMARTATTEND PREMIUM REPORTS V2
   Animated Dashboard / Glass UI / Responsive
========================================================= */

.ar-page {
    --purple: #7657ed;
    --blue: #2588ed;
    --green: #13ad7b;
    --orange: #e99a36;
    --red: #ed6075;
    --text: #202d45;
    --muted: #8995a9;

    width: 100%;
    max-width: 1550px;
    margin: auto;
    padding: 27px;
    color: var(--text);
    box-sizing: border-box;
}

.ar-page *,
.ar-page *::before,
.ar-page *::after {
    box-sizing: border-box;
}

/* GLOBAL ANIMATIONS */

@keyframes arFadeUp {
    from {
        opacity: 0;
        transform: translateY(22px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes arFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes arFloat {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-9px); }
}

@keyframes arGlow {
    0%, 100% { opacity: .35; transform: scale(1); }
    50% { opacity: .7; transform: scale(1.12); }
}

@keyframes arRing {
    from { stroke-dashoffset: 283; }
}

@keyframes arShine {
    from { background-position: -200% 0; }
    to { background-position: 200% 0; }
}

.ar-animate {
    animation: arFadeUp .65s cubic-bezier(.2,.7,.2,1) both;
}

.ar-delay-1 { animation-delay: .08s; }
.ar-delay-2 { animation-delay: .16s; }
.ar-delay-3 { animation-delay: .24s; }
.ar-delay-4 { animation-delay: .32s; }
.ar-delay-5 { animation-delay: .40s; }

/* HEADER */

.ar-header {
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 25px;
    padding: 34px;
    margin-bottom: 25px;
    border-radius: 23px;
    color: white;
    background: linear-gradient(115deg, #17243c, #293d63 55%, #55448f);
    box-shadow: 0 18px 45px rgba(28,42,75,.18);
    animation: arFadeUp .65s ease both;
}

.ar-header::before {
    content: "";
    position: absolute;
    width: 320px;
    height: 320px;
    right: 8%;
    top: -210px;
    border-radius: 50%;
    background: rgba(139,112,255,.2);
    filter: blur(2px);
    animation: arGlow 7s ease-in-out infinite;
}

.ar-header::after {
    content: "";
    position: absolute;
    width: 200px;
    height: 200px;
    right: -50px;
    bottom: -130px;
    border-radius: 50%;
    background: rgba(43,178,255,.17);
    animation: arGlow 6s ease-in-out infinite reverse;
}

.ar-header-content,
.ar-header-actions {
    position: relative;
    z-index: 2;
}

.ar-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 13px;
    color: #c0c9ff;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: 2px;
}

.ar-eyebrow::before {
    content: "";
    width: 22px;
    height: 2px;
    background: #a28cff;
    border-radius: 10px;
}

.ar-header h1 {
    margin: 0 0 10px;
    color: #fff;
    font-size: clamp(26px, 3vw, 36px);
    font-weight: 850;
    letter-spacing: -.8px;
}

.ar-header p {
    margin: 0;
    color: rgba(255,255,255,.7);
    font-size: 13px;
    line-height: 1.8;
}

.ar-btn {
    min-height: 43px;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 9px;
    padding: 11px 18px;
    border: 0;
    border-radius: 11px;
    text-decoration: none !important;
    font-family: inherit;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: all .25s ease;
}

.ar-btn:hover {
    transform: translateY(-3px);
    filter: brightness(1.04);
}

.ar-btn:active {
    transform: scale(.97);
}

.ar-btn-light {
    color: #26344e !important;
    background: white;
    box-shadow: 0 8px 20px rgba(0,0,0,.13);
}

.ar-btn-primary {
    color: white !important;
    background: linear-gradient(110deg, #7657ed, #4c83ed);
    box-shadow: 0 8px 20px rgba(102,91,225,.25);
}

.ar-btn-export {
    color: white !important;
    background: linear-gradient(110deg, #0eae83, #16bd9a);
    box-shadow: 0 8px 20px rgba(19,173,123,.2);
}

.ar-btn-reset {
    color: #65738a !important;
    background: #eef1f8;
}

/* GLASS CARDS */

.ar-card {
    position: relative;
    padding: 25px;
    margin-bottom: 23px;
    border: 1px solid rgba(130,145,180,.16);
    border-radius: 20px;
    background: rgba(255,255,255,.88);
    box-shadow: 0 9px 30px rgba(36,51,85,.055);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    animation: arFadeUp .7s ease both;
    transition: box-shadow .3s ease, border-color .3s ease;
}

.ar-card:hover {
    border-color: rgba(118,87,237,.2);
    box-shadow: 0 15px 38px rgba(36,51,85,.085);
}

.ar-section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 23px;
}

.ar-section-title {
    display: flex;
    align-items: center;
    gap: 13px;
}

.ar-section-icon {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    color: var(--purple);
    background: linear-gradient(145deg, #f0edff, #e9edff);
    font-size: 20px;
    font-weight: 850;
    box-shadow: inset 0 1px 2px rgba(255,255,255,.9);
}

.ar-section-heading h2 {
    margin: 0;
    color: var(--text);
    font-size: 17px;
    font-weight: 850;
}

.ar-section-heading p {
    margin: 5px 0 0;
    color: var(--muted);
    font-size: 11px;
}

/* FILTERS */

.ar-filter-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0,1fr));
    gap: 18px;
}

.ar-field {
    display: flex;
    flex-direction: column;
    gap: 9px;
    min-width: 0;
}

.ar-field label {
    color: #526078;
    font-size: 11px;
    font-weight: 800;
}

.ar-field input,
.ar-field select {
    width: 100%;
    height: 47px;
    padding: 0 13px;
    border: 1px solid #e1e6f0;
    border-radius: 11px;
    outline: none;
    color: #27354d;
    background: #fbfcff;
    font-family: inherit;
    font-size: 12px;
    transition: all .25s ease;
}

.ar-field input:hover,
.ar-field select:hover {
    border-color: #c4b8ff;
}

.ar-field input:focus,
.ar-field select:focus {
    border-color: var(--purple);
    background: #fff;
    box-shadow: 0 0 0 4px rgba(118,87,237,.11);
}

.ar-filter-actions {
    grid-column: 1 / -1;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 11px;
    padding-top: 5px;
}

.ar-alert {
    padding: 15px 18px;
    margin-bottom: 20px;
    border: 1px solid #ffd2d8;
    border-radius: 12px;
    color: #a72e45;
    background: #fff0f2;
    font-size: 13px;
    font-weight: 700;
}

/* =========================================================
   OVERALL PERFORMANCE HERO
========================================================= */

.ar-performance {
    position: relative;
    overflow: hidden;
    display: grid;
    grid-template-columns: 230px minmax(0,1fr);
    align-items: center;
    gap: 30px;
    padding: 28px;
    margin-bottom: 23px;
    border: 1px solid rgba(119,135,170,.12);
    border-radius: 21px;
    background: linear-gradient(120deg, #17253e, #263b60 65%, #3d4e82);
    color: white;
    box-shadow: 0 16px 38px rgba(29,43,75,.15);
    animation: arFadeUp .75s ease both;
}

.ar-performance::before {
    content: "";
    position: absolute;
    width: 260px;
    height: 260px;
    top: -170px;
    right: 10%;
    border-radius: 50%;
    background: rgba(116,95,255,.17);
    animation: arGlow 7s infinite;
}

.ar-performance::after {
    content: "";
    position: absolute;
    width: 180px;
    height: 180px;
    bottom: -125px;
    right: -40px;
    border-radius: 50%;
    background: rgba(36,175,255,.13);
}

.ar-performance-ring,
.ar-performance-details {
    position: relative;
    z-index: 1;
}

.ar-performance-ring {
    display: flex;
    align-items: center;
    justify-content: center;
}

.ar-ring-wrap {
    position: relative;
    width: 190px;
    height: 190px;
}

.ar-ring-svg {
    width: 100%;
    height: 100%;
    transform: rotate(-90deg);
    overflow: visible;
}

.ar-ring-track {
    fill: none;
    stroke: rgba(255,255,255,.12);
    stroke-width: 11;
}

.ar-ring-progress {
    fill: none;
    stroke: #48d6a2;
    stroke-width: 11;
    stroke-linecap: round;
    stroke-dasharray: 283;
    stroke-dashoffset: 283;
    filter: drop-shadow(0 0 7px rgba(72,214,162,.5));
    transition: stroke-dashoffset 1.5s cubic-bezier(.2,.7,.2,1);
}

.ar-ring-center {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
}

.ar-ring-number {
    color: white;
    font-size: 34px;
    font-weight: 900;
    letter-spacing: -1px;
}

.ar-ring-label {
    margin-top: 4px;
    color: rgba(255,255,255,.62);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.ar-performance-details h2 {
    margin: 0 0 9px;
    color: white;
    font-size: 23px;
    font-weight: 850;
}

.ar-performance-details > p {
    margin: 0 0 19px;
    color: rgba(255,255,255,.65);
    font-size: 12px;
    line-height: 1.8;
}

.ar-performance-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 13px;
    margin-bottom: 18px;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 9px;
    color: #bdf8df;
    background: rgba(255,255,255,.09);
    font-size: 11px;
    font-weight: 850;
}

.ar-performance-badge::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #48d6a2;
    box-shadow: 0 0 9px #48d6a2;
}

.ar-performance-metrics {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 12px;
}

.ar-performance-metric {
    padding: 13px;
    border: 1px solid rgba(255,255,255,.1);
    border-radius: 12px;
    background: rgba(255,255,255,.065);
    transition: background .25s, transform .25s;
}

.ar-performance-metric:hover {
    transform: translateY(-3px);
    background: rgba(255,255,255,.12);
}

.ar-performance-metric strong {
    display: block;
    margin-bottom: 5px;
    color: white;
    font-size: 19px;
    font-weight: 850;
}

.ar-performance-metric span {
    color: rgba(255,255,255,.57);
    font-size: 10px;
    font-weight: 750;
}

/* STAT CARDS */

.ar-summary-grid {
    display: grid;
    grid-template-columns: repeat(5,minmax(0,1fr));
    gap: 15px;
}

.ar-stat {
    --stat-color: #7657ed;
    --stat-soft: #f0edff;

    position: relative;
    overflow: hidden;
    min-width: 0;
    padding: 20px 17px;
    border: 1px solid rgba(120,135,170,.13);
    border-radius: 17px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(36,51,85,.035);
    transition: transform .35s cubic-bezier(.2,.7,.2,1),
                box-shadow .35s ease,
                border-color .35s ease;
    animation: arFadeUp .7s ease both;
}

.ar-stat:nth-child(1) { animation-delay: .05s; }
.ar-stat:nth-child(2) { animation-delay: .12s; }
.ar-stat:nth-child(3) { animation-delay: .19s; }
.ar-stat:nth-child(4) { animation-delay: .26s; }
.ar-stat:nth-child(5) { animation-delay: .33s; }

.ar-stat::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 3px;
    background: var(--stat-color);
    transform: scaleX(.25);
    transform-origin: left;
    transition: transform .35s ease;
}

.ar-stat::after {
    content: "";
    position: absolute;
    width: 105px;
    height: 105px;
    right: -42px;
    bottom: -55px;
    border-radius: 50%;
    background: var(--stat-soft);
    transition: transform .4s ease;
}

.ar-stat:hover {
    transform: translateY(-7px);
    border-color: color-mix(in srgb, var(--stat-color) 25%, white);
    box-shadow: 0 16px 30px rgba(36,51,85,.1);
}

.ar-stat:hover::before {
    transform: scaleX(1);
}

.ar-stat:hover::after {
    transform: scale(1.5);
}

.ar-stat-total { --stat-color:#7657ed; --stat-soft:#f0edff; }
.ar-stat-present { --stat-color:#13ad7b; --stat-soft:#e6f8f1; }
.ar-stat-absent { --stat-color:#ed6075; --stat-soft:#fff0f2; }
.ar-stat-late { --stat-color:#e99a36; --stat-soft:#fff5e7; }
.ar-stat-rate { --stat-color:#2588ed; --stat-soft:#eaf4ff; }

.ar-stat-top {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 18px;
}

.ar-stat-icon {
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    color: var(--stat-color);
    background: var(--stat-soft);
    font-size: 19px;
    font-weight: 900;
    transition: transform .3s ease;
}

.ar-stat:hover .ar-stat-icon {
    transform: rotate(-8deg) scale(1.1);
}

.ar-stat-label {
    color: #8490a5;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: .5px;
    text-transform: uppercase;
}

.ar-stat-value {
    position: relative;
    z-index: 1;
    display: block;
    color: #202d45;
    font-size: 28px;
    font-weight: 900;
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}

.ar-stat-note {
    position: relative;
    z-index: 1;
    display: block;
    margin-top: 8px;
    color: #98a2b4;
    font-size: 10px;
}

/* DISTRIBUTION CHART */

.ar-distribution {
    display: grid;
    grid-template-columns: minmax(0,1fr) minmax(0,1fr);
    gap: 25px;
    margin-top: 23px;
}

.ar-distribution-panel {
    padding: 21px;
    border: 1px solid #edf0f6;
    border-radius: 15px;
    background: #fafbfe;
}

.ar-distribution-panel h3 {
    margin: 0 0 20px;
    color: #34415a;
    font-size: 13px;
    font-weight: 850;
}

.ar-dist-row {
    margin-bottom: 17px;
}

.ar-dist-row:last-child {
    margin-bottom: 0;
}

.ar-dist-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 8px;
}

.ar-dist-name {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #637087;
    font-size: 11px;
    font-weight: 750;
}

.ar-dist-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.ar-dist-value {
    color: #35425a;
    font-size: 11px;
    font-weight: 850;
}

.ar-dist-track {
    height: 9px;
    overflow: hidden;
    border-radius: 20px;
    background: #e9edf4;
}

.ar-dist-fill {
    width: 0;
    height: 100%;
    border-radius: inherit;
    transition: width 1.25s cubic-bezier(.2,.7,.2,1);
}

.ar-fill-present { background: linear-gradient(90deg,#0fa878,#4bd5a5); }
.ar-fill-absent { background: linear-gradient(90deg,#e4556b,#ff8b9a); }
.ar-fill-late { background: linear-gradient(90deg,#e4932d,#ffc16c); }

/* INFO PANEL */

.ar-report-info {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
    padding: 16px 20px;
    margin-bottom: 22px;
    border: 1px solid #e6e9f3;
    border-radius: 14px;
    background: linear-gradient(110deg,#f8f7ff,#f4f8ff);
    animation: arFadeUp .7s ease both;
}

.ar-report-info-main {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    color: #68758b;
    font-size: 11px;
}

.ar-report-info strong {
    color: #35425a;
}

.ar-info-chip {
    display: inline-flex;
    align-items: center;
    padding: 7px 11px;
    border-radius: 8px;
    color: #6553c7;
    background: #eeebff;
    font-size: 10px;
    font-weight: 850;
}

/* TABLE */

.ar-table-card {
    padding: 0;
    overflow: hidden;
}

.ar-table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 23px 25px;
    border-bottom: 1px solid #edf0f6;
}

.ar-table-header h2 {
    margin: 0;
    color: #202d45;
    font-size: 16px;
    font-weight: 850;
}

.ar-table-count {
    padding: 8px 12px;
    border-radius: 9px;
    color: #6653ca;
    background: #f0edff;
    font-size: 10px;
    font-weight: 850;
}

.ar-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.ar-table {
    width: 100%;
    min-width: 850px;
    border-collapse: separate;
    border-spacing: 0;
}

.ar-table thead th {
    padding: 15px 17px;
    color: #8490a5;
    background: #fafbfe;
    border-bottom: 1px solid #edf0f6;
    text-align: left;
    white-space: nowrap;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: .7px;
    text-transform: uppercase;
}

.ar-table tbody td {
    padding: 16px 17px;
    border-bottom: 1px solid #f0f2f7;
    color: #56637a;
    font-size: 11px;
    vertical-align: middle;
}

.ar-table tbody tr {
    animation: arFadeIn .45s ease both;
    transition: background .2s ease;
}

.ar-table tbody tr:hover {
    background: #f8f8ff;
}

.ar-table tbody tr:last-child td {
    border-bottom: 0;
}

.ar-row-number {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    border-radius: 9px;
    color: #6e5bd4;
    background: #f0edff;
    font-size: 10px;
    font-weight: 850;
}

.ar-student-id {
    color: #5365c7;
    font-weight: 850;
    white-space: nowrap;
}

.ar-student-name {
    color: #27354d;
    font-weight: 800;
}

.ar-email {
    color: #8994a7;
}

.ar-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 850;
    white-space: nowrap;
}

.ar-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.ar-status-present { color:#0e9b70; background:#e5f8f0; }
.ar-status-absent { color:#dc5268; background:#fff0f2; }
.ar-status-late { color:#cb8428; background:#fff5e7; }

/* EMPTY STATE */

.ar-empty {
    padding: 55px 20px !important;
    text-align: center !important;
}

.ar-empty-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 60px;
    height: 60px;
    margin: 0 auto 15px;
    border-radius: 18px;
    color: #8875e9;
    background: #f0edff;
    font-size: 25px;
}

.ar-empty strong {
    display: block;
    margin-bottom: 7px;
    color: #39465e;
    font-size: 14px;
}

.ar-empty span {
    color: #929db0;
    font-size: 12px;
}

.ar-bottom-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .ar-summary-grid {
        grid-template-columns: repeat(3,minmax(0,1fr));
    }

    .ar-filter-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media (max-width: 700px) {
    .ar-page {
        padding: 14px;
    }

    .ar-header {
        align-items: flex-start;
        flex-direction: column;
        padding: 24px 20px;
        border-radius: 17px;
    }

    .ar-header-actions {
        width: 100%;
    }

    .ar-header-actions .ar-btn {
        width: 100%;
    }

    .ar-performance {
        grid-template-columns: 1fr;
        gap: 15px;
        padding: 23px 17px;
        text-align: center;
    }

    .ar-ring-wrap {
        width: 165px;
        height: 165px;
    }

    .ar-performance-details h2 {
        font-size: 20px;
    }

    .ar-performance-metrics {
        gap: 8px;
    }

    .ar-performance-metric {
        padding: 11px 7px;
    }

    .ar-performance-metric strong {
        font-size: 16px;
    }

    .ar-card {
        padding: 18px;
        border-radius: 16px;
    }

    .ar-summary-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 10px;
    }

    .ar-stat {
        padding: 15px 13px;
    }

    .ar-stat-value {
        font-size: 23px;
    }

    .ar-stat-top {
        margin-bottom: 13px;
    }

    .ar-filter-grid {
        grid-template-columns: 1fr;
    }

    .ar-filter-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
    }

    .ar-filter-actions .ar-btn-primary {
        grid-column: 1/-1;
    }

    .ar-filter-actions .ar-btn {
        width: 100%;
    }

    .ar-distribution {
        grid-template-columns: 1fr;
        gap: 13px;
    }

    .ar-report-info {
        align-items: flex-start;
        flex-direction: column;
    }

    .ar-table-header {
        padding: 18px;
    }
}

@media (max-width: 390px) {
    .ar-summary-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    .ar-stat-label {
        font-size: 9px;
    }

    .ar-stat-value {
        font-size: 21px;
    }

    .ar-filter-actions {
        grid-template-columns: 1fr;
    }

    .ar-filter-actions .ar-btn-primary {
        grid-column: auto;
    }
}

/* ACCESSIBILITY */

@media (prefers-reduced-motion: reduce) {
    .ar-page *,
    .ar-page *::before,
    .ar-page *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}

/* PRINT */

@media print {
    body {
        background: #fff !important;
    }

    .ar-page {
        max-width: 100%;
        padding: 0;
    }

    .ar-header {
        color: #111;
        background: #fff !important;
        border: 1px solid #ddd;
        box-shadow: none;
    }

    .ar-header h1,
    .ar-header p,
    .ar-eyebrow {
        color: #111 !important;
    }

    .ar-header-actions,
    .ar-filter-card,
    .ar-bottom-actions {
        display: none !important;
    }

    .ar-card,
    .ar-stat,
    .ar-performance {
        box-shadow: none;
        break-inside: avoid;
    }

    .ar-performance {
        color: #111;
        background: #fff !important;
        border: 1px solid #ddd;
    }

    .ar-performance-details h2,
    .ar-performance-metric strong,
    .ar-ring-number {
        color: #111 !important;
    }

    .ar-performance-details > p,
    .ar-performance-metric span,
    .ar-ring-label {
        color: #555 !important;
    }

    .ar-table-wrap {
        overflow: visible;
    }

    .ar-table {
        min-width: 0;
    }

    .ar-table thead th,
    .ar-table tbody td {
        padding: 7px;
        color: #111 !important;
    }

    .ar-status {
        border: 1px solid #ccc;
        background: #fff !important;
        color: #111 !important;
    }
}
</style>

<section class="ar-page">

    <!-- HEADER -->

    <div class="ar-header">

        <div class="ar-header-content">

            <div class="ar-eyebrow">
                SMARTATTEND CONTROL CENTER
            </div>

            <h1>Attendance Analytics</h1>

            <p>
                Advanced attendance insights, student performance
                monitoring and detailed reporting.
            </p>

        </div>

        <div class="ar-header-actions">

            <a
                href="<?= h(app_url('admin/dashboard.php')) ?>"
                class="ar-btn ar-btn-light"
            >
                ← Dashboard
            </a>

        </div>

    </div>


    <!-- ERROR -->

    <?php if ($error): ?>
        <div class="ar-alert">
            ⚠ <?= h($error) ?>
        </div>
    <?php endif; ?>


    <!-- FILTERS -->

    <div class="ar-card ar-filter-card">

        <div class="ar-section-heading">

            <div class="ar-section-title">

                <div class="ar-section-icon">⌕</div>

                <div>
                    <h2>Report Filters</h2>
                    <p>Customize your attendance report</p>
                </div>

            </div>

        </div>

        <form method="get" action="">

            <div class="ar-filter-grid">

                <div class="ar-field">
                    <label for="ar-from-date">From Date</label>
                    <input
                        type="date"
                        id="ar-from-date"
                        name="from_date"
                        value="<?= h($fromDate) ?>"
                        required
                    >
                </div>

                <div class="ar-field">
                    <label for="ar-to-date">To Date</label>
                    <input
                        type="date"
                        id="ar-to-date"
                        name="to_date"
                        value="<?= h($toDate) ?>"
                        required
                    >
                </div>

                <div class="ar-field">
                    <label for="ar-search">Search Student</label>
                    <input
                        type="text"
                        id="ar-search"
                        name="search"
                        maxlength="100"
                        value="<?= h($search) ?>"
                        placeholder="Student ID, name or email"
                    >
                </div>

                <div class="ar-field">
                    <label for="ar-status">Attendance Status</label>
                    <select id="ar-status" name="status">
                        <option value="">All Status</option>

                        <option value="Present"
                            <?= $status === 'Present' ? 'selected' : '' ?>>
                            Present
                        </option>

                        <option value="Absent"
                            <?= $status === 'Absent' ? 'selected' : '' ?>>
                            Absent
                        </option>

                        <option value="Late"
                            <?= $status === 'Late' ? 'selected' : '' ?>>
                            Late
                        </option>
                    </select>
                </div>

                <div class="ar-filter-actions">

                    <button type="submit" class="ar-btn ar-btn-primary">
                        Generate Report →
                    </button>

                    <a
                        href="<?= h(app_url('admin/reports.php')) ?>"
                        class="ar-btn ar-btn-reset"
                    >
                        ↻ Reset
                    </a>

                    <a
                        href="<?= h(app_url(
                            'admin/export.php?' .
                            http_build_query([
                                'from_date' => $fromDate,
                                'to_date'   => $toDate,
                                'search'    => $search,
                                'status'    => $status
                            ])
                        )) ?>"
                        class="ar-btn ar-btn-export"
                    >
                        ↓ Export CSV
                    </a>

                </div>

            </div>

        </form>

    </div>


    <!-- OVERALL PERFORMANCE -->

    <div class="ar-performance">

        <div class="ar-performance-ring">

            <div class="ar-ring-wrap">

                <svg class="ar-ring-svg" viewBox="0 0 100 100">

                    <circle
                        class="ar-ring-track"
                        cx="50"
                        cy="50"
                        r="45"
                    />

                    <circle
                        class="ar-ring-progress"
                        id="ar-performance-circle"
                        cx="50"
                        cy="50"
                        r="45"
                    />

                </svg>

                <div class="ar-ring-center">

                    <span
                        class="ar-ring-number"
                        data-count="<?= h($presentPercentage) ?>"
                        data-decimals="1"
                    >
                        0%
                    </span>

                    <span class="ar-ring-label">
                        Attendance Rate
                    </span>

                </div>

            </div>

        </div>


        <div class="ar-performance-details">

            <div class="ar-eyebrow">
                OVERALL PERFORMANCE
            </div>

            <h2>Attendance Performance</h2>

            <p>
                Your attendance performance overview based on
                the selected report period and filters.
            </p>

            <div class="ar-performance-badge">
                <?= h($performanceLabel) ?>
            </div>

            <div class="ar-performance-metrics">

                <div class="ar-performance-metric">
                    <strong><?= number_format($totalRecords) ?></strong>
                    <span>Expected Attendance</span>
                </div>

                <div class="ar-performance-metric">
                    <strong><?= number_format($totalPresent) ?></strong>
                    <span>Present Students</span>
                </div>

                <div class="ar-performance-metric">
                    <strong><?= number_format($totalAbsent + $totalLate) ?></strong>
                    <span>Absent + Late</span>
                </div>

            </div>

        </div>

    </div>


    <!-- SUMMARY CARDS -->

    <div class="ar-card">

        <div class="ar-section-heading">

            <div class="ar-section-title">

                <div class="ar-section-icon">▦</div>

                <div>
                    <h2>Attendance Overview</h2>
                    <p>Live summary of filtered attendance records</p>
                </div>

            </div>

        </div>


        <div class="ar-summary-grid">

            <div class="ar-stat ar-stat-total">

                <div class="ar-stat-top">
                    <div class="ar-stat-icon">#</div>
                    <span class="ar-stat-label">Total Records</span>
                </div>

                <strong class="ar-stat-value" data-count="<?= $totalRecords ?>">
                    0
                </strong>

                <span class="ar-stat-note">Attendance entries</span>

            </div>


            <div class="ar-stat ar-stat-present">

                <div class="ar-stat-top">
                    <div class="ar-stat-icon">✓</div>
                    <span class="ar-stat-label">Present</span>
                </div>

                <strong class="ar-stat-value" data-count="<?= $totalPresent ?>">
                    0
                </strong>

                <span class="ar-stat-note">
                    <?= h($presentPercentage) ?>% of records
                </span>

            </div>


            <div class="ar-stat ar-stat-absent">

                <div class="ar-stat-top">
                    <div class="ar-stat-icon">×</div>
                    <span class="ar-stat-label">Absent</span>
                </div>

                <strong class="ar-stat-value" data-count="<?= $totalAbsent ?>">
                    0
                </strong>

                <span class="ar-stat-note">
                    <?= h($absentPercentage) ?>% of records
                </span>

            </div>


            <div class="ar-stat ar-stat-late">

                <div class="ar-stat-top">
                    <div class="ar-stat-icon">◷</div>
                    <span class="ar-stat-label">Late</span>
                </div>

                <strong class="ar-stat-value" data-count="<?= $totalLate ?>">
                    0
                </strong>

                <span class="ar-stat-note">
                    <?= h($latePercentage) ?>% of records
                </span>

            </div>


            <div class="ar-stat ar-stat-rate">

                <div class="ar-stat-top">
                    <div class="ar-stat-icon">%</div>
                    <span class="ar-stat-label">Attendance Rate</span>
                </div>

                <strong
                    class="ar-stat-value"
                    data-count="<?= h($presentPercentage) ?>"
                    data-decimals="1"
                    data-suffix="%"
                >
                    0%
                </strong>

                <span class="ar-stat-note">
                    Overall attendance rate
                </span>

            </div>

        </div>


        <!-- DISTRIBUTION -->

        <div class="ar-distribution">

            <div class="ar-distribution-panel">

                <h3>Attendance Distribution</h3>

                <div class="ar-dist-row">

                    <div class="ar-dist-top">
                        <span class="ar-dist-name">
                            <span class="ar-dist-dot" style="background:#13ad7b;"></span>
                            Attended (Present + Late)
                        </span>

                        <span class="ar-dist-value">
                            <?= h($presentPercentage) ?>%
                        </span>
                    </div>

                    <div class="ar-dist-track">
                        <div
                            class="ar-dist-fill ar-fill-present"
                            data-width="<?= h($presentPercentage) ?>"
                        ></div>
                    </div>

                </div>


                <div class="ar-dist-row">

                    <div class="ar-dist-top">
                        <span class="ar-dist-name">
                            <span class="ar-dist-dot" style="background:#ed6075;"></span>
                            Absent
                        </span>

                        <span class="ar-dist-value">
                            <?= h($absentPercentage) ?>%
                        </span>
                    </div>

                    <div class="ar-dist-track">
                        <div
                            class="ar-dist-fill ar-fill-absent"
                            data-width="<?= h($absentPercentage) ?>"
                        ></div>
                    </div>

                </div>


                <div class="ar-dist-row">

                    <div class="ar-dist-top">
                        <span class="ar-dist-name">
                            <span class="ar-dist-dot" style="background:#e99a36;"></span>
                            Late
                        </span>

                        <span class="ar-dist-value">
                            <?= h($latePercentage) ?>%
                        </span>
                    </div>

                    <div class="ar-dist-track">
                        <div
                            class="ar-dist-fill ar-fill-late"
                            data-width="<?= h($latePercentage) ?>"
                        ></div>
                    </div>

                </div>

            </div>


            <div class="ar-distribution-panel">

                <h3>Performance Details</h3>

                <div class="ar-dist-row">
                    <div class="ar-dist-top">
                        <span class="ar-dist-name">Total Attendance</span>
                        <span class="ar-dist-value">
                            <?= number_format($totalRecords) ?>
                        </span>
                    </div>
                </div>

                <div class="ar-dist-row">
                    <div class="ar-dist-top">
                        <span class="ar-dist-name">Attendance Rate</span>
                        <span class="ar-dist-value">
                            <?= h($presentPercentage) ?>%
                        </span>
                    </div>
                </div>

                <div class="ar-dist-row">
                    <div class="ar-dist-top">
                        <span class="ar-dist-name">Absent Rate</span>
                        <span class="ar-dist-value">
                            <?= h($absentPercentage) ?>%
                        </span>
                    </div>
                </div>

                <div class="ar-dist-row">
                    <div class="ar-dist-top">
                        <span class="ar-dist-name">Late Rate</span>
                        <span class="ar-dist-value">
                            <?= h($latePercentage) ?>%
                        </span>
                    </div>
                </div>

            </div>

        </div>

    </div>


    <!-- REPORT PERIOD -->

    <div class="ar-report-info">

        <div class="ar-report-info-main">

            <span class="ar-info-chip">◷ Report Period</span>

            <strong><?= h($fromDate) ?></strong>

            <span>→</span>

            <strong><?= h($toDate) ?></strong>

        </div>

        <div class="ar-report-info-main">

            <?php if ($search !== ''): ?>
                <span class="ar-info-chip">
                    Search: <?= h($search) ?>
                </span>
            <?php endif; ?>

            <?php if ($status !== ''): ?>
                <span class="ar-info-chip">
                    Status: <?= h($status) ?>
                </span>
            <?php endif; ?>

            <?php if ($search === '' && $status === ''): ?>
                <span class="ar-info-chip">
                    All Students · All Status
                </span>
            <?php endif; ?>

        </div>

    </div>


    <!-- ATTENDANCE TABLE -->

    <div class="ar-card ar-table-card">

        <div class="ar-table-header">

            <div>
                <h2>Detailed Attendance Records</h2>
            </div>

            <span class="ar-table-count">
                <?= number_format(count($records)) ?> Records
            </span>

        </div>


        <div class="ar-table-wrap">

            <table class="ar-table">

                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Email Address</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$records): ?>

                    <tr>
                        <td colspan="6" class="ar-empty">

                            <div class="ar-empty-icon">⌕</div>

                            <strong>No Attendance Records Found</strong>

                            <span>
                                Try changing your date range or search filters.
                            </span>

                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($records as $index => $record): ?>

                        <?php
                        $recordStatus = $record['status'];
                        $statusClass = 'ar-status-absent';

                        if ($recordStatus === 'Present') {
                            $statusClass = 'ar-status-present';
                        } elseif ($recordStatus === 'Late') {
                            $statusClass = 'ar-status-late';
                        }

                        $studentName = trim(
                            $record['first_name'] . ' ' . $record['last_name']
                        );
                        ?>

                        <tr>

                            <td>
                                <span class="ar-row-number">
                                    <?= $index + 1 ?>
                                </span>
                            </td>

                            <td>
                                <?= h($record['attendance_date']) ?>
                            </td>

                            <td>
                                <span class="ar-student-id">
                                    <?= h($record['student_id']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="ar-student-name">
                                    <?= h($studentName) ?>
                                </span>
                            </td>

                            <td>
                                <span class="ar-email">
                                    <?= h($record['email']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="ar-status <?= h($statusClass) ?>">
                                    <?= h($recordStatus) ?>
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- PRINT -->

    <?php if ($records): ?>

        <div class="ar-bottom-actions">

            <button
                type="button"
                class="ar-btn ar-btn-primary"
                onclick="window.print()"
            >
                ⎙ Print Report
            </button>

        </div>

    <?php endif; ?>

</section>


<script>
(function () {
    'use strict';

    function animateCounter(element) {

        var target = parseFloat(element.getAttribute('data-count')) || 0;
        var decimals = parseInt(element.getAttribute('data-decimals') || '0', 10);
        var suffix = element.getAttribute('data-suffix') || '';
        var duration = 1300;
        var startTime = null;

        function formatNumber(value) {
            return value.toLocaleString(undefined, {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals
            });
        }

        function step(timestamp) {

            if (!startTime) {
                startTime = timestamp;
            }

            var progress = Math.min((timestamp - startTime) / duration, 1);

            /* Smooth ease-out */
            var eased = 1 - Math.pow(1 - progress, 4);

            var current = target * eased;

            element.textContent = formatNumber(current) + suffix;

            if (progress < 1) {
                window.requestAnimationFrame(step);
            } else {
                element.textContent = formatNumber(target) + suffix;
            }
        }

        window.requestAnimationFrame(step);
    }


    function initializeReportAnimations() {

        /* Animated statistic counters */

        var counters = document.querySelectorAll(
            '.ar-page [data-count]'
        );

        counters.forEach(function (counter, index) {

            window.setTimeout(function () {
                animateCounter(counter);
            }, index * 90);

        });


        /* Circular performance ring */

        var circle = document.getElementById(
            'ar-performance-circle'
        );

        if (circle) {

            var percentage = parseFloat(
                circle.closest('.ar-performance')
                    .querySelector('[data-count]')
                    .getAttribute('data-count')
            ) || 0;

            percentage = Math.max(0, Math.min(100, percentage));

            var circumference = 283;
            var offset = circumference - (
                circumference * percentage / 100
            );

            window.setTimeout(function () {
                circle.style.strokeDashoffset = offset;
            }, 150);
        }


        /* Animated distribution bars */

        var bars = document.querySelectorAll(
            '.ar-page .ar-dist-fill'
        );

        bars.forEach(function (bar, index) {

            var width = parseFloat(
                bar.getAttribute('data-width')
            ) || 0;

            width = Math.max(0, Math.min(100, width));

            window.setTimeout(function () {
                bar.style.width = width + '%';
            }, 250 + (index * 160));

        });

    }


    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initializeReportAnimations
        );
    } else {
        initializeReportAnimations();
    }

})();
</script>

<?php
require __DIR__ . '/../includes/footer.php';
?>
