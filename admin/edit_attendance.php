
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

/* ==========================================
   SECURITY
========================================== */

function ea_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : (int)($_POST['id'] ?? 0);

if ($id <= 0) {
    $_SESSION['error'] = 'Invalid attendance ID.';
    header('Location: dashboard.php');
    exit;
}

/* ==========================================
   FETCH ATTENDANCE
========================================== */

try {

    $stmt = $pdo->prepare("
        SELECT
            a.id,
            a.user_id,
            a.attendance_date,
            a.status,
            u.first_name,
            u.last_name,
            u.email
        FROM attendance a
        LEFT JOIN users u ON a.user_id = u.user_id
        WHERE a.id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $attendance = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());
    die('Unable to load attendance record.');
}

if (!$attendance) {
    $_SESSION['error'] = 'Attendance record not found.';
    header('Location: dashboard.php');
    exit;
}

$error = '';

/* ==========================================
   CSRF TOKEN
========================================== */

$csrfToken = '';

if (function_exists('csrf_token')) {
    $csrfToken = csrf_token();
}

/* ==========================================
   UPDATE ATTENDANCE
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $attendanceDate = trim($_POST['attendance_date'] ?? '');
    $status = trim($_POST['status'] ?? '');

    /* CSRF validation */

    if (function_exists('verify_csrf')) {

        if (!verify_csrf($_POST['csrf_token'] ?? '')) {
            $error = 'Security token expired. Please refresh and try again.';
        }
    }

    /* Validate date */

    if ($error === '' && $attendanceDate === '') {
        $error = 'Attendance date is required.';
    }

    if ($error === '') {

        $dateCheck = DateTime::createFromFormat(
            '!Y-m-d',
            $attendanceDate
        );

        if (
            !$dateCheck ||
            $dateCheck->format('Y-m-d') !== $attendanceDate
        ) {
            $error = 'Invalid attendance date.';
        }
    }

    /* Validate status */

    $allowedStatuses = [
        'Present',
        'Absent',
        'Late'
    ];

    if (
        $error === '' &&
        !in_array($status, $allowedStatuses, true)
    ) {
        $error = 'Invalid attendance status.';
    }

    /* Duplicate check */

    if ($error === '') {

        try {

            $stmt = $pdo->prepare("
                SELECT id
                FROM attendance
                WHERE user_id = ?
                  AND attendance_date = ?
                  AND id != ?
                LIMIT 1
            ");

            $stmt->execute([
                $attendance['user_id'],
                $attendanceDate,
                $id
            ]);

            if ($stmt->fetch()) {
                $error = 'This student already has attendance for this date.';
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());
            $error = 'Unable to validate duplicate attendance.';
        }
    }

    /* Save changes */

    if ($error === '') {

        try {

            $stmt = $pdo->prepare("
                UPDATE attendance
                SET attendance_date = ?,
                    status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $attendanceDate,
                $status,
                $id
            ]);

            $_SESSION['success'] = 'Attendance updated successfully.';

            header('Location: dashboard.php');
            exit;

        } catch (PDOException $e) {

            error_log($e->getMessage());
            $error = 'Database error. Please try again.';
        }
    }
}

/* ==========================================
   CURRENT FORM VALUES
========================================== */

$currentStatus = $_POST['status'] ?? $attendance['status'];
$currentDate = $_POST['attendance_date'] ?? $attendance['attendance_date'];

$studentName = trim(
    ($attendance['first_name'] ?? '') . ' ' .
    ($attendance['last_name'] ?? '')
);

$studentInitial = strtoupper(
    substr($studentName !== '' ? $studentName : 'S', 0, 1)
);

$statusClass = 'status-default';

if ($currentStatus === 'Present') {
    $statusClass = 'status-present';
} elseif ($currentStatus === 'Late') {
    $statusClass = 'status-late';
} elseif ($currentStatus === 'Absent') {
    $statusClass = 'status-absent';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Attendance | SmartAttend</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>

/* =====================================================
   SMARTATTEND PREMIUM EDIT ATTENDANCE
   Dashboard Matching Design System
===================================================== */

:root {
    --ea-sidebar: #101828;
    --ea-primary: #4f46e5;
    --ea-purple: #7554ed;
    --ea-blue: #1688ed;
    --ea-green: #0caa78;
    --ea-orange: #ed8a28;

    --ea-bg: #f1f5f9;
    --ea-text: #172033;
    --ea-muted: #64748b;

    --ea-shadow: 0 12px 35px rgba(15,23,42,.065);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    font-family: 'Inter', Arial, sans-serif;
    color: var(--ea-text);
    background: var(--ea-bg);
    overflow-x: hidden;
}

/* =====================================================
   BACKGROUND GLOW
===================================================== */

body::before,
body::after {
    content: "";
    position: fixed;
    width: 360px;
    height: 360px;
    border-radius: 50%;
    filter: blur(95px);
    opacity: .13;
    pointer-events: none;
    z-index: -1;
}

body::before {
    background: #8067ff;
    top: 100px;
    left: -160px;
}

body::after {
    background: #20b9e8;
    right: -160px;
    bottom: 10px;
}

/* =====================================================
   ANIMATIONS
===================================================== */

@keyframes eaEntrance {
    from {
        opacity: 0;
        transform: translateY(28px) scale(.97);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes eaFloat {
    0%, 100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-6px);
    }
}

@keyframes eaPulse {
    0%, 100% {
        box-shadow: 0 0 0 0 rgba(12,170,120,.12);
    }
    50% {
        box-shadow: 0 0 0 6px rgba(12,170,120,.06);
    }
}

@keyframes eaShimmer {
    from { left: -120%; }
    to { left: 150%; }
}

/* =====================================================
   TOPBAR
===================================================== */

.topbar {
    min-height: 76px;
    padding: 0 5%;

    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;

    background: linear-gradient(110deg,#101828,#1e293b);
    color: white;

    box-shadow: 0 8px 30px rgba(15,23,42,.15);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-icon {
    width: 43px;
    height: 43px;

    display: grid;
    place-items: center;

    border-radius: 14px;
    font-size: 21px;

    background: linear-gradient(135deg,#7770ff,#22b8cf);
    box-shadow: 0 8px 24px rgba(99,102,241,.35);
}

.brand h2 {
    font-size: 17px;
    font-weight: 900;
    letter-spacing: .4px;
}

.brand small {
    display: block;
    margin-top: 3px;

    font-size: 9px;
    color: #a5b4fc;
    letter-spacing: 1.5px;
    font-weight: 700;
}

.back {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    padding: 10px 16px;
    border-radius: 10px;

    color: white !important;
    text-decoration: none !important;

    font-size: 11px;
    font-weight: 800;

    background: rgba(255,255,255,.10);
    border: 1px solid rgba(255,255,255,.12);

    transition: .3s ease;
}

.back:hover {
    background: rgba(255,255,255,.2);
    transform: translateY(-3px);
    box-shadow: 0 8px 18px rgba(0,0,0,.15);
}

/* =====================================================
   MAIN CONTAINER
===================================================== */

.container {
    width: min(94%, 900px);
    margin: 38px auto 55px;
}

/* =====================================================
   PAGE HEADING
===================================================== */

.page-heading {
    margin-bottom: 24px;
    animation: eaEntrance .6s ease both;
}

.page-heading .eyebrow {
    color: var(--ea-primary);
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.8px;
    text-transform: uppercase;
    margin-bottom: 9px;
}

.page-heading h1 {
    font-size: clamp(25px,4vw,34px);
    font-weight: 900;
    letter-spacing: -1.2px;
    color: #172033;
}

.page-heading p {
    margin-top: 8px;
    color: var(--ea-muted);
    font-size: 12px;
    line-height: 1.8;
}

/* =====================================================
   MAIN PREMIUM CARD
===================================================== */

.card {
    --card-color: #7554ed;
    --card-glow: rgba(117,84,237,.23);
    --card-light: rgba(117,84,237,.07);

    position: relative;
    isolation: isolate;
    overflow: hidden;

    padding: 30px;
    border-radius: 22px;

    background: linear-gradient(
        135deg,
        rgba(255,255,255,.98),
        rgba(245,247,255,.94)
    );

    border: 1px solid rgba(255,255,255,.8);
    border-top: 4px solid var(--card-color);

    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);

    box-shadow:
        0 8px 25px rgba(31,41,55,.055),
        0 2px 8px rgba(31,41,55,.035);

    animation: eaEntrance .8s cubic-bezier(.2,.8,.2,1) both;

    transition: transform .35s ease, box-shadow .35s ease;
}

.card::before {
    content: "";
    position: absolute;
    z-index: -1;

    width: 210px;
    height: 210px;
    top: -110px;
    right: -80px;

    border-radius: 50%;
    background: var(--card-glow);
    filter: blur(28px);

    transition: transform .5s ease;
}

.card::after {
    content: "";
    position: absolute;
    z-index: -1;
    inset: 0;

    background: linear-gradient(
        125deg,
        transparent 40%,
        var(--card-light)
    );

    pointer-events: none;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow:
        0 18px 38px var(--card-glow),
        0 8px 18px rgba(15,23,42,.07);
}

.card:hover::before {
    transform: scale(1.5);
}

/* =====================================================
   CARD TITLE
===================================================== */

.card-title {
    position: relative;
    z-index: 1;

    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;

    margin-bottom: 25px;
}

.card-title h2 {
    font-size: 17px;
    font-weight: 900;
    color: #172033;
}

.record-id {
    font-size: 10px;
    font-weight: 900;

    color: #6957e8;
    background: #efedff;

    padding: 8px 12px;
    border-radius: 20px;
    border: 1px solid #e3ddff;
}

/* =====================================================
   STUDENT INFORMATION CARD
===================================================== */

.info {
    --info-color: #1688ed;
    --info-glow: rgba(22,136,237,.18);

    position: relative;
    z-index: 1;
    overflow: hidden;

    padding: 21px;
    border-radius: 17px;
    margin-bottom: 28px;

    background: linear-gradient(120deg,#edf6ff,#f4f7ff);
    border: 1px solid #dcecff;

    transition: .35s ease;
}

.info::after {
    content: "";
    position: absolute;

    width: 140px;
    height: 140px;

    right: -55px;
    top: -75px;

    border-radius: 50%;
    background: var(--info-glow);
    filter: blur(25px);
    pointer-events: none;
}

.info:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(22,136,237,.12);
}

.info-header {
    position: relative;
    z-index: 1;

    display: flex;
    align-items: center;
    gap: 14px;

    margin-bottom: 19px;
}

.student-avatar {
    width: 52px;
    height: 52px;
    min-width: 52px;

    display: grid;
    place-items: center;

    border-radius: 16px;

    color: white;
    font-size: 21px;
    font-weight: 900;

    background: linear-gradient(135deg,#1688ed,#40c5ff);
    box-shadow: 0 7px 18px rgba(22,136,237,.25);

    transition: transform .35s ease;
}

.info:hover .student-avatar {
    transform: rotate(-8deg) scale(1.08);
}

.student-name {
    font-size: 15px;
    font-weight: 900;
    color: #263348;
}

.student-caption {
    font-size: 10px;
    color: #8b93a8;
    margin-top: 5px;
}

.info-grid {
    position: relative;
    z-index: 1;

    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 12px;
}

.info-item {
    padding: 14px;
    min-width: 0;

    border-radius: 12px;
    background: rgba(255,255,255,.82);
    border: 1px solid rgba(255,255,255,.95);

    transition: .3s ease;
}

.info-item:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 17px rgba(22,136,237,.09);
}

.info-item small {
    display: block;
    font-size: 9px;
    color: #8b93a8;
    font-weight: 900;
    letter-spacing: .8px;
    text-transform: uppercase;
    margin-bottom: 7px;
}

.info-item strong {
    display: block;
    font-size: 12px;
    font-weight: 800;
    overflow-wrap: anywhere;
    color: #263348;
}

/* =====================================================
   FORM SECTION
===================================================== */

.section-label {
    position: relative;
    z-index: 1;

    display: flex;
    align-items: center;
    gap: 10px;

    font-size: 11px;
    font-weight: 900;
    color: #64748b;
    letter-spacing: 1.2px;
    text-transform: uppercase;

    margin-bottom: 19px;
}

.section-label::before {
    content: "";
    width: 4px;
    height: 19px;
    border-radius: 10px;
    background: linear-gradient(180deg,#7554ed,#a78bfa);
}

.form-group {
    position: relative;
    z-index: 1;
    margin-bottom: 22px;
}

label {
    display: block;
    margin-bottom: 9px;

    font-size: 12px;
    font-weight: 800;
    color: #344054;
}

.input-wrap {
    position: relative;
}

.input-icon {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);

    font-size: 16px;
    pointer-events: none;
}

input,
select {
    width: 100%;
    min-height: 52px;
    padding: 13px 15px 13px 45px;

    border: 1px solid #e0e5ef;
    border-radius: 12px;

    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    color: #263348;

    background: linear-gradient(110deg,#fbfcff,#f7f8ff);
    outline: none;

    transition: .25s ease;
}

input:hover,
select:hover {
    border-color: #b9b0f5;
    box-shadow: 0 5px 14px rgba(117,84,237,.06);
}

input:focus,
select:focus {
    border-color: #8068f2;
    background: white;
    box-shadow: 0 0 0 4px rgba(128,104,242,.12);
}

/* Status colors */

select option[value="Present"] {
    color: #079669;
}

select option[value="Late"] {
    color: #d97706;
}

select option[value="Absent"] {
    color: #dc4444;
}

/* =====================================================
   ERROR ALERT
===================================================== */

.error {
    position: relative;
    z-index: 1;

    display: flex;
    align-items: flex-start;
    gap: 11px;

    padding: 14px 16px;
    border-radius: 13px;
    margin-bottom: 22px;

    color: #b42318;
    background: linear-gradient(110deg,#fff0ef,#fff8f7);
    border: 1px solid #ffd0cb;

    font-size: 12px;
    font-weight: 700;
    line-height: 1.7;

    box-shadow: 0 5px 15px rgba(180,35,24,.05);
    animation: eaEntrance .4s ease both;
}

.error-icon {
    font-size: 17px;
}

/* =====================================================
   ACTION BUTTONS
===================================================== */

.buttons {
    position: relative;
    z-index: 1;

    display: flex;
    gap: 12px;

    margin-top: 29px;
    padding-top: 22px;

    border-top: 1px solid #edf0f5;
}

.btn {
    min-height: 49px;
    padding: 13px 23px;

    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;

    border: none;
    border-radius: 12px;

    font-family: inherit;
    font-size: 12px;
    font-weight: 900;

    text-decoration: none !important;
    cursor: pointer;

    transition: all .3s cubic-bezier(.2,.8,.2,1);
}

.save {
    color: white !important;
    background: linear-gradient(110deg,#6957e8,#9365f5);

    box-shadow: 0 7px 18px rgba(105,87,232,.25);
}

.save:hover {
    color: white !important;
    transform: translateY(-4px) scale(1.02);
    box-shadow: 0 12px 24px rgba(105,87,232,.35);
}

.cancel {
    color: #526075 !important;
    background: #eef1f6;
    border: 1px solid #e3e8f0;
}

.cancel:hover {
    color: #374151 !important;
    background: #e1e6ef;
    transform: translateY(-3px);
}

/* =====================================================
   FOOTER
===================================================== */

.footer-note {
    margin-top: 21px;
    text-align: center;

    color: #9aa4b5;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1px;

    animation: eaEntrance .9s ease both;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media(max-width:650px) {

    .topbar {
        padding: 12px 4%;
        min-height: 67px;
    }

    .brand h2 {
        font-size: 14px;
    }

    .brand small {
        font-size: 8px;
    }

    .back {
        padding: 9px 11px;
        font-size: 10px;
    }

    .container {
        margin-top: 25px;
    }

    .card {
        padding: 21px 17px;
        border-radius: 18px;
    }

    .card-title {
        align-items: flex-start;
        flex-direction: column;
    }

    .info {
        padding: 15px;
    }

    .info-grid {
        grid-template-columns: 1fr;
    }

    .buttons {
        flex-direction: column;
    }

    .btn {
        width: 100%;
    }
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

@media(prefers-reduced-motion:reduce) {
    *,
    *::before,
    *::after {
        animation: none !important;
        transition: none !important;
    }
}

</style>

</head>

<body>

<!-- TOPBAR -->

<header class="topbar">

    <div class="brand">

        <div class="brand-icon">✦</div>

        <div>
            <h2>SMART ATTEND</h2>
            <small>ADMIN CONTROL CENTER</small>
        </div>

    </div>

    <a href="dashboard.php" class="back">
        ← Dashboard
    </a>

</header>


<main class="container">

    <!-- PAGE HEADING -->

    <div class="page-heading">

        <div class="eyebrow">
            SMARTATTEND · ATTENDANCE MANAGEMENT
        </div>

        <h1>Edit Attendance ✦</h1>

        <p>
            Update student attendance information with accuracy and ease.
        </p>

    </div>


    <!-- MAIN CARD -->

    <section class="card">

        <div class="card-title">

            <h2>Attendance Details</h2>

            <span class="record-id">
                RECORD #<?= ea_h($attendance['id']) ?>
            </span>

        </div>


        <?php if ($error !== ''): ?>

            <div class="error">
                <span class="error-icon">⚠</span>
                <span><?= ea_h($error) ?></span>
            </div>

        <?php endif; ?>


        <!-- STUDENT INFORMATION -->

        <div class="info">

            <div class="info-header">

                <div class="student-avatar">
                    <?= ea_h($studentInitial) ?>
                </div>

                <div>
                    <div class="student-name">
                        <?= ea_h($studentName !== '' ? $studentName : 'Unknown Student') ?>
                    </div>

                    <div class="student-caption">
                        Student Information
                    </div>
                </div>

            </div>


            <div class="info-grid">

                <div class="info-item">
                    <small>Student ID</small>
                    <strong><?= ea_h($attendance['user_id']) ?></strong>
                </div>

                <div class="info-item">
                    <small>Email Address</small>
                    <strong><?= ea_h($attendance['email'] ?? 'Not available') ?></strong>
                </div>

            </div>

        </div>


        <!-- EDIT FORM -->

        <div class="section-label">
            Update Attendance
        </div>


        <form method="POST" action="">

            <input
                type="hidden"
                name="id"
                value="<?= (int)$attendance['id'] ?>"
            >

            <?php if ($csrfToken !== ''): ?>
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= ea_h($csrfToken) ?>"
                >
            <?php endif; ?>


            <div class="form-group">

                <label for="attendance_date">
                    Attendance Date
                </label>

                <div class="input-wrap">

                    <span class="input-icon">📅</span>

                    <input
                        type="date"
                        id="attendance_date"
                        name="attendance_date"
                        value="<?= ea_h($currentDate) ?>"
                        required
                    >

                </div>

            </div>


            <div class="form-group">

                <label for="status">
                    Attendance Status
                </label>

                <div class="input-wrap">

                    <span class="input-icon">✦</span>

                    <select
                        id="status"
                        name="status"
                        required
                    >

                        <option
                            value="Present"
                            <?= $currentStatus === 'Present' ? 'selected' : '' ?>
                        >
                            🟢 Present
                        </option>

                        <option
                            value="Late"
                            <?= $currentStatus === 'Late' ? 'selected' : '' ?>
                        >
                            🟠 Late
                        </option>

                        <option
                            value="Absent"
                            <?= $currentStatus === 'Absent' ? 'selected' : '' ?>
                        >
                            🔴 Absent
                        </option>

                    </select>

                </div>

            </div>


            <!-- ACTION BUTTONS -->

            <div class="buttons">

                <button type="submit" class="btn save" id="save-button">
                    <span>✓</span>
                    Save Changes
                </button>

                <a href="dashboard.php" class="btn cancel">
                    <span>←</span>
                    Cancel
                </a>

            </div>

        </form>

    </section>


    <div class="footer-note">
        SMART ATTEND · IDENTITY · ATTENDANCE · INSIGHT
    </div>

</main>

<script>
(function () {

    var form = document.querySelector('form');
    var saveButton = document.getElementById('save-button');

    if (!form || !saveButton) {
        return;
    }

    form.addEventListener('submit', function () {

        saveButton.disabled = true;
        saveButton.style.opacity = '.75';
        saveButton.innerHTML = '⏳ Saving Changes...';

    });

})();
</script>

</body>
</html>
