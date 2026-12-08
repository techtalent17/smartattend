
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

if (empty($_SESSION['sa_student_csrf'])) {
    $_SESSION['sa_student_csrf'] = bin2hex(random_bytes(32));
}

$pageTitle = 'Student Management';

function sa_student_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function sa_student_url($params = []) {
    $url = app_url('admin/students.php');
    return $params ? $url . '?' . http_build_query($params) : $url;
}

/* =====================================================
   FILTERS
===================================================== */

$search = trim((string)($_GET['q'] ?? ''));
$faceFilter = (string)($_GET['face'] ?? 'all');
$statusFilter = (string)($_GET['status'] ?? 'all');

$allowedFace = ['all', 'registered', 'missing'];
$allowedStatus = ['all', 'present', 'late', 'absent', 'no_record'];

if (!in_array($faceFilter, $allowedFace, true)) {
    $faceFilter = 'all';
}

if (!in_array($statusFilter, $allowedStatus, true)) {
    $statusFilter = 'all';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$conditions = ["u.role = 'user'"];
$params = [];

if ($search !== '') {
    $conditions[] = "(
        u.user_id LIKE ?
        OR u.first_name LIKE ?
        OR u.last_name LIKE ?
        OR u.email LIKE ?
    )";

    $term = '%' . $search . '%';

    array_push(
        $params,
        $term,
        $term,
        $term,
        $term
    );
}

if ($faceFilter === 'registered') {
    $conditions[] = "(u.face_photo IS NOT NULL AND u.face_photo <> '')";
} elseif ($faceFilter === 'missing') {
    $conditions[] = "(u.face_photo IS NULL OR u.face_photo = '')";
}

/* Today's attendance filter */

if ($statusFilter === 'present' || $statusFilter === 'late' || $statusFilter === 'absent') {
    $conditions[] = "
        EXISTS (
            SELECT 1
            FROM attendance af
            WHERE af.user_id = u.user_id
            AND af.attendance_date = CURDATE()
            AND af.status = ?
        )
    ";

    $params[] = ucfirst($statusFilter);

} elseif ($statusFilter === 'no_record') {

    $conditions[] = "
        NOT EXISTS (
            SELECT 1
            FROM attendance af
            WHERE af.user_id = u.user_id
            AND af.attendance_date = CURDATE()
        )
    ";
}

$where = implode(' AND ', $conditions);

/* =====================================================
   DATABASE
===================================================== */

try {

    $totalStudents = (int)$pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'user'
    ")->fetchColumn();

    $faceRegistered = (int)$pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'user'
        AND face_photo IS NOT NULL
        AND face_photo <> ''
    ")->fetchColumn();

    $todayPresent = (int)$pdo->query("
        SELECT COUNT(*)
        FROM attendance
        WHERE attendance_date = CURDATE()
        AND status = 'Present'
    ")->fetchColumn();

    $todayLate = (int)$pdo->query("
        SELECT COUNT(*)
        FROM attendance
        WHERE attendance_date = CURDATE()
        AND status = 'Late'
    ")->fetchColumn();

    $todayAbsent = (int)$pdo->query("
        SELECT COUNT(*)
        FROM attendance
        WHERE attendance_date = CURDATE()
        AND status = 'Absent'
    ")->fetchColumn();

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM users u
        WHERE $where
    ");

    $countStmt->execute($params);

    $filteredTotal = (int)$countStmt->fetchColumn();

    $pages = max(1, (int)ceil($filteredTotal / $perPage));

    $page = min($page, $pages);

    $offset = ($page - 1) * $perPage;

    /* =================================================
       CSV EXPORT
    ================================================= */

    if (isset($_GET['export']) && $_GET['export'] === 'csv') {

        $exportStmt = $pdo->prepare("
            SELECT
                u.user_id,
                u.first_name,
                u.last_name,
                u.email,
                u.face_photo,
                COALESCE(a.total_days, 0) AS total_days,
                COALESCE(a.present_days, 0) AS present_days,
                COALESCE(a.absent_days, 0) AS absent_days,
                COALESCE(a.late_days, 0) AS late_days
            FROM users u
            LEFT JOIN (
                SELECT
                    user_id,
                    COUNT(*) AS total_days,
                    SUM(status = 'Present') AS present_days,
                    SUM(status = 'Absent') AS absent_days,
                    SUM(status = 'Late') AS late_days
                FROM attendance
                GROUP BY user_id
            ) a ON a.user_id = u.user_id
            WHERE $where
            ORDER BY u.id DESC
        ");

        $exportStmt->execute($params);

        $exportRows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=smartattend-students-' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');

        // UTF-8 BOM for Excel
        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, [
            'Student ID',
            'First Name',
            'Last Name',
            'Email',
            'Face Registered',
            'Total Days',
            'Present',
            'Absent',
            'Late'
        ]);

        foreach ($exportRows as $row) {

            fputcsv($output, [
                $row['user_id'],
                $row['first_name'],
                $row['last_name'],
                $row['email'],
                !empty($row['face_photo']) ? 'Yes' : 'No',
                $row['total_days'],
                $row['present_days'],
                $row['absent_days'],
                $row['late_days']
            ]);
        }

        fclose($output);
        exit;
    }

    /* =================================================
       STUDENT LIST
    ================================================= */

    $sql = "
        SELECT
            u.id,
            u.user_id,
            u.first_name,
            u.last_name,
            u.email,
            u.face_photo,

            COALESCE(a.total_days, 0) AS total_days,
            COALESCE(a.present_days, 0) AS present_days,
            COALESCE(a.absent_days, 0) AS absent_days,
            COALESCE(a.late_days, 0) AS late_days,

            today.status AS today_status

        FROM users u

        LEFT JOIN (
            SELECT
                user_id,
                COUNT(*) AS total_days,
                SUM(status = 'Present') AS present_days,
                SUM(status = 'Absent') AS absent_days,
                SUM(status = 'Late') AS late_days
            FROM attendance
            GROUP BY user_id
        ) a ON a.user_id = u.user_id

        LEFT JOIN (
            SELECT user_id, MAX(status) AS status
            FROM attendance
            WHERE attendance_date = CURDATE()
            GROUP BY user_id
        ) today ON today.user_id = u.user_id

        WHERE $where

        ORDER BY u.id DESC

        LIMIT $perPage OFFSET $offset
    ";

    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);

    $students = $listStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);

    exit(
        'Student Management could not be loaded. ' .
        'Please check the database structure and PHP error log.'
    );
}

$success = (string)($_SESSION['success'] ?? '');
$error = (string)($_SESSION['error'] ?? '');

unset($_SESSION['success'], $_SESSION['error']);

$filterParams = [
    'q' => $search,
    'face' => $faceFilter,
    'status' => $statusFilter
];

function sa_student_page_url($pageNo, $filterParams) {
    $filterParams['page'] = $pageNo;
    return sa_student_url($filterParams);
}

require __DIR__ . '/../includes/header.php';
?>

<style>
.sa-students {
    --purple: #6d50d4;
    --dark: #292744;
    --muted: #9291a5;
    max-width: 1500px;
    margin: 0 auto;
    padding: 25px 22px 45px;
    color: var(--dark);
}

.sa-students * {
    box-sizing: border-box;
}

.sa-hero {
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 30px 34px;
    margin-bottom: 22px;
    border-radius: 20px;
    background: linear-gradient(120deg,#24175f,#5940c7 58%,#8b70f2);
    box-shadow: 0 15px 35px rgba(75,53,169,.18);
}

.sa-hero:before,
.sa-hero:after {
    content: "";
    position: absolute;
    border-radius: 50%;
    background: rgba(255,255,255,.07);
    pointer-events: none;
}

.sa-hero:before {
    width: 260px;
    height: 260px;
    right: -60px;
    top: -150px;
}

.sa-hero:after {
    width: 150px;
    height: 150px;
    right: 190px;
    bottom: -115px;
}

.sa-hero-main,
.sa-hero-actions {
    position: relative;
    z-index: 1;
}

.sa-hero-main {
    display: flex;
    align-items: center;
    gap: 17px;
}

.sa-hero-icon {
    width: 62px;
    height: 62px;
    display: grid;
    place-items: center;
    border-radius: 17px;
    background: rgba(255,255,255,.15);
    border: 1px solid rgba(255,255,255,.2);
    font-size: 28px;
    color: #fff;
}

.sa-hero small {
    display: block;
    color: #d8d0ff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 7px;
}

.sa-hero h1 {
    margin: 0 0 7px !important;
    color: #fff !important;
    font-size: 29px !important;
    font-weight: 850 !important;
}

.sa-hero p {
    margin: 0;
    color: #e4deff;
    font-size: 12px;
}

.sa-hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}

.sa-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 11px 15px;
    border-radius: 10px;
    text-decoration: none !important;
    font-size: 11px;
    font-weight: 800;
    transition: .22s;
}

.sa-btn:hover {
    transform: translateY(-3px);
}

.sa-btn-light {
    background: #fff;
    color: #5c43c7 !important;
}

.sa-btn-glass {
    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.28);
    color: #fff !important;
}

.sa-stats {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.sa-stat {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 19px 18px;
    border: 1px solid #eceaf5;
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 8px 25px rgba(35,30,83,.045);
    transition: .25s;
}

.sa-stat:hover {
    transform: translateY(-4px);
    box-shadow: 0 15px 30px rgba(35,30,83,.10);
}

.sa-stat-icon {
    width: 46px;
    height: 46px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    font-size: 20px;
    flex-shrink: 0;
}

.sa-stat:nth-child(1) .sa-stat-icon {
    background: #eeeaff;
    color: #7655df;
}

.sa-stat:nth-child(2) .sa-stat-icon {
    background: #e6f8f0;
    color: #159b68;
}

.sa-stat:nth-child(3) .sa-stat-icon {
    background: #fff4e5;
    color: #dc922d;
}

.sa-stat:nth-child(4) .sa-stat-icon {
    background: #eaf2ff;
    color: #4284d8;
}

.sa-stat strong {
    display: block;
    color: #282744;
    font-size: 25px;
    line-height: 1.1;
    font-weight: 850;
}

.sa-stat span {
    display: block;
    margin-top: 5px;
    color: #9291a5;
    font-size: 10px;
    font-weight: 750;
}

.sa-panel {
    overflow: hidden;
    border: 1px solid #eceaf5;
    border-radius: 17px;
    background: #fff;
    box-shadow: 0 10px 32px rgba(35,30,83,.055);
}

.sa-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 21px 23px;
    border-bottom: 1px solid #efedf6;
    background: linear-gradient(110deg,#fff,#faf9ff);
}

.sa-panel-head h2 {
    margin: 0 0 5px;
    color: #292744;
    font-size: 16px;
    font-weight: 850;
}

.sa-panel-head p {
    margin: 0;
    color: #9291a5;
    font-size: 11px;
}

.sa-export {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 13px;
    border-radius: 9px;
    background: #eaf8f0;
    color: #168354 !important;
    text-decoration: none !important;
    font-size: 10px;
    font-weight: 850;
    transition: .2s;
}

.sa-export:hover {
    transform: translateY(-2px);
    background: #d9f3e5;
}

.sa-filter {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
    padding: 17px 22px;
    border-bottom: 1px solid #f0eef6;
}

.sa-filter input,
.sa-filter select {
    height: 41px;
    padding: 0 12px;
    border: 1px solid #e6e4ef;
    border-radius: 9px;
    background: #fbfaff;
    color: #34334d;
    font-size: 11px;
    outline: none;
}

.sa-filter input {
    flex: 1;
    min-width: 200px;
}

.sa-filter input:focus,
.sa-filter select:focus {
    border-color: #8061e9;
    box-shadow: 0 0 0 3px rgba(128,97,233,.09);
}

.sa-filter button {
    height: 41px;
    padding: 0 17px;
    border: 0;
    border-radius: 9px;
    background: #6d50d4;
    color: #fff;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.sa-reset {
    font-size: 11px;
    color: #77748d;
    text-decoration: none;
    padding: 10px;
}

.sa-alert {
    margin: 15px 22px 0;
    padding: 12px 15px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
}

.sa-alert.success {
    background: #edfaf3;
    border: 1px solid #c9efda;
    color: #16784b;
}

.sa-alert.error {
    background: #fff2f3;
    border: 1px solid #ffd6dc;
    color: #b6384e;
}

.sa-table-wrap {
    overflow-x: auto;
}

.sa-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1000px;
}

.sa-table th {
    padding: 14px 15px;
    background: #faf9fd;
    color: #85839a;
    text-align: left;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .8px;
    text-transform: uppercase;
    white-space: nowrap;
}

.sa-table td {
    padding: 14px 15px;
    border-top: 1px solid #f0eef5;
    color: #4b4962;
    font-size: 11px;
    vertical-align: middle;
}

.sa-table tbody tr {
    transition: .18s;
}

.sa-table tbody tr:hover {
    background: #fcfbff;
}

.sa-person {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 190px;
}

.sa-avatar {
    width: 41px;
    height: 41px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 12px;
    background: #eeeaff;
    color: #6c50d2;
    font-size: 13px;
    font-weight: 850;
}

.sa-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.sa-person strong {
    display: block;
    color: #302e49;
    font-size: 11px;
    font-weight: 850;
}

.sa-person small {
    display: block;
    margin-top: 4px;
    color: #9694a8;
    font-size: 10px;
}

.sa-id {
    font-weight: 850;
    color: #5e48bd !important;
    letter-spacing: .2px;
}

.sa-pill {
    display: inline-flex;
    padding: 5px 8px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 850;
    white-space: nowrap;
}

.sa-face-yes,
.sa-status-present {
    background: #e9f8f0;
    color: #188457;
}

.sa-face-no,
.sa-status-absent {
    background: #fff3e3;
    color: #bd7b20;
}

.sa-status-late {
    background: #fff0e9;
    color: #d36b36;
}

.sa-status-none {
    background: #f0eff5;
    color: #77748d;
}

.sa-actions {
    display: flex;
    gap: 6px;
    align-items: center;
    white-space: nowrap;
}

.sa-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 10px;
    border-radius: 7px;
    background: #f2efff;
    color: #654acb !important;
    text-decoration: none !important;
    font-size: 9px;
    font-weight: 850;
}

.sa-action.edit {
    background: #edf4ff;
    color: #3974c7 !important;
}

.sa-action.delete {
    background: #fff0f1;
    color: #c64b5e !important;
    border: 0;
    cursor: pointer;
}

.sa-empty {
    text-align: center !important;
    padding: 45px 15px !important;
    color: #9291a5 !important;
}

.sa-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 17px 22px;
    border-top: 1px solid #f0eef5;
    color: #9291a5;
    font-size: 10px;
}

.sa-pages {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.sa-pages a,
.sa-pages span {
    min-width: 30px;
    height: 30px;
    display: grid;
    place-items: center;
    border-radius: 7px;
    text-decoration: none;
    color: #6c6884;
    font-weight: 800;
}

.sa-pages a {
    background: #f5f3fb;
}

.sa-pages .current {
    background: #6d50d4;
    color: #fff;
}

@media(max-width:950px) {
    .sa-stats {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media(max-width:600px) {
    .sa-students {
        padding: 16px 12px 30px;
    }

    .sa-hero {
        align-items: flex-start;
        flex-direction: column;
        padding: 23px 19px;
    }

    .sa-hero h1 {
        font-size: 23px !important;
    }

    .sa-stats {
        gap: 9px;
    }

    .sa-stat {
        padding: 13px 11px;
        gap: 9px;
    }

    .sa-stat-icon {
        width: 37px;
        height: 37px;
    }

    .sa-stat strong {
        font-size: 20px;
    }

    .sa-panel-head {
        padding: 17px;
        align-items: flex-start;
    }

    .sa-filter {
        padding: 13px;
        align-items: stretch;
    }

    .sa-filter input {
        min-width: 100%;
        flex-basis: 100%;
    }

    .sa-filter select {
        flex: 1;
        min-width: 130px;
    }

    .sa-pagination {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<section class="sa-students">

    <!-- HERO -->
    <div class="sa-hero">

        <div class="sa-hero-main">

            <div class="sa-hero-icon">🎓</div>

            <div>
                <small>SMART ATTEND · STUDENT MANAGEMENT</small>

                <h1>Student Overview</h1>

                <p>
                    Manage student records, face profiles and attendance performance.
                </p>
            </div>

        </div>

        <div class="sa-hero-actions">

            <a class="sa-btn sa-btn-glass"
               href="<?= sa_student_h(app_url('admin/dashboard.php')) ?>">
                ← Dashboard
            </a>

            <a class="sa-btn sa-btn-light"
               href="<?= sa_student_h(app_url('admin/create_user.php')) ?>">
                ＋ Add Student
            </a>

        </div>

    </div>

    <!-- STATISTICS -->
    <div class="sa-stats">

        <div class="sa-stat">
            <div class="sa-stat-icon">👨‍🎓</div>
            <div>
                <strong><?= number_format($totalStudents) ?></strong>
                <span>TOTAL STUDENTS</span>
            </div>
        </div>

        <div class="sa-stat">
            <div class="sa-stat-icon">📷</div>
            <div>
                <strong><?= number_format($faceRegistered) ?></strong>
                <span>FACE REGISTERED</span>
            </div>
        </div>

        <div class="sa-stat">
            <div class="sa-stat-icon">✓</div>
            <div>
                <strong><?= number_format($todayPresent) ?></strong>
                <span>TODAY PRESENT</span>
            </div>
        </div>

        <div class="sa-stat">
            <div class="sa-stat-icon">◷</div>
            <div>
                <strong><?= number_format($todayLate) ?></strong>
                <span>LATE · <?= number_format($todayAbsent) ?> ABSENT</span>
            </div>
        </div>

    </div>

    <!-- STUDENT TABLE -->
    <div class="sa-panel">

        <div class="sa-panel-head">

            <div>
                <h2>All Students</h2>
                <p>
                    <?= number_format($filteredTotal) ?> student record(s) found
                </p>
            </div>

            <a class="sa-export"
               href="<?= sa_student_h(sa_student_url(array_merge($filterParams, ['export' => 'csv']))) ?>">
                ↓ Export CSV
            </a>

        </div>

        <?php if ($success !== ''): ?>
            <div class="sa-alert success">
                ✓ <?= sa_student_h($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="sa-alert error">
                ! <?= sa_student_h($error) ?>
            </div>
        <?php endif; ?>

        <!-- FILTERS -->
        <form class="sa-filter"
              method="get"
              action="<?= sa_student_h(sa_student_url()) ?>">

            <input
                type="search"
                name="q"
                value="<?= sa_student_h($search) ?>"
                placeholder="Search Student ID, name or email..."
            >

            <select name="face">
                <option value="all" <?= $faceFilter === 'all' ? 'selected' : '' ?>>
                    All Face Status
                </option>

                <option value="registered" <?= $faceFilter === 'registered' ? 'selected' : '' ?>>
                    Face Registered
                </option>

                <option value="missing" <?= $faceFilter === 'missing' ? 'selected' : '' ?>>
                    Face Not Registered
                </option>
            </select>

            <select name="status">
                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>
                    All Attendance
                </option>

                <option value="present" <?= $statusFilter === 'present' ? 'selected' : '' ?>>
                    Present Today
                </option>

                <option value="late" <?= $statusFilter === 'late' ? 'selected' : '' ?>>
                    Late Today
                </option>

                <option value="absent" <?= $statusFilter === 'absent' ? 'selected' : '' ?>>
                    Absent Today
                </option>

                <option value="no_record" <?= $statusFilter === 'no_record' ? 'selected' : '' ?>>
                    No Record Today
                </option>
            </select>

            <button type="submit">⌕ Search</button>

            <a class="sa-reset" href="<?= sa_student_h(sa_student_url()) ?>">
                Reset
            </a>

        </form>

        <!-- TABLE -->
        <div class="sa-table-wrap">

            <table class="sa-table">

                <thead>
                    <tr>
                        <th>Student Profile</th>
                        <th>Student ID</th>
                        <th>Face Profile</th>
                        <th>Today's Status</th>
                        <th>Total Days</th>
                        <th>Present / Absent / Late</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$students): ?>

                    <tr>
                        <td class="sa-empty" colspan="7">
                            <div style="font-size:30px;margin-bottom:10px">📂</div>
                            <strong>No student records found.</strong>
                            <br>
                            Try another search or add a student.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($students as $student): ?>

                        <?php
                        $photo = trim((string)($student['face_photo'] ?? ''));

                        $photoUrl = '';

                        if (
                            $photo !== '' &&
                            strpos($photo, '..') === false &&
                            preg_match(
                                '#^uploads/faces/[A-Za-z0-9_.-]+\.(jpg|jpeg|png)$#i',
                                $photo
                            )
                        ) {
                            $photoUrl = app_url($photo);
                        }

                        $first = (string)$student['first_name'];
                        $last = (string)$student['last_name'];

                        $initials = strtoupper(
                            substr($first, 0, 1) .
                            substr($last, 0, 1)
                        );

                        $todayStatus = (string)($student['today_status'] ?? '');

                        $statusClass = 'sa-status-none';
                        $statusLabel = 'No Record';

                        if ($todayStatus === 'Present') {
                            $statusClass = 'sa-status-present';
                            $statusLabel = 'Present';
                        } elseif ($todayStatus === 'Late') {
                            $statusClass = 'sa-status-late';
                            $statusLabel = 'Late';
                        } elseif ($todayStatus === 'Absent') {
                            $statusClass = 'sa-status-absent';
                            $statusLabel = 'Absent';
                        }
                        ?>

                        <tr>

                            <td>
                                <div class="sa-person">

                                    <div class="sa-avatar">

                                        <?php if ($photoUrl): ?>

                                            <img
                                                src="<?= sa_student_h($photoUrl) ?>"
                                                alt="Student photo"
                                                onerror="this.style.display='none';this.parentNode.textContent='<?= sa_student_h($initials) ?>';"
                                            >

                                        <?php else: ?>

                                            <?= sa_student_h($initials) ?>

                                        <?php endif; ?>

                                    </div>

                                    <div>
                                        <strong>
                                            <?= sa_student_h($first . ' ' . $last) ?>
                                        </strong>

                                        <small>
                                            <?= sa_student_h($student['email']) ?>
                                        </small>
                                    </div>

                                </div>
                            </td>

                            <td class="sa-id">
                                <?= sa_student_h($student['user_id']) ?>
                            </td>

                            <td>

                                <?php if ($photo !== ''): ?>

                                    <span class="sa-pill sa-face-yes">
                                        ✓ Registered
                                    </span>

                                <?php else: ?>

                                    <span class="sa-pill sa-face-no">
                                        Not Registered
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>
                                <span class="sa-pill <?= sa_student_h($statusClass) ?>">
                                    <?= sa_student_h($statusLabel) ?>
                                </span>
                            </td>

                            <td>
                                <strong>
                                    <?= number_format((int)$student['total_days']) ?>
                                </strong>
                                <span style="color:#9291a5"> days</span>
                            </td>

                            <td>
                                <strong><?= number_format((int)$student['present_days']) ?></strong>
                                /
                                <strong><?= number_format((int)$student['absent_days']) ?></strong>
                                /
                                <strong><?= number_format((int)$student['late_days']) ?></strong>
                            </td>

                            <td>

                                <div class="sa-actions">

                                    <a
                                        class="sa-action edit"
                                        href="<?= sa_student_h(app_url('admin/edit_student.php?id=' . (int)$student['id'])) ?>"
                                    >
                                        ✎ Edit
                                    </a>

                                    <form
                                        method="post"
                                        action="<?= sa_student_h(app_url('admin/delete_student.php')) ?>"
                                        onsubmit="return confirm('Delete this student and their attendance history? This action cannot be undone.');"
                                        style="display:inline"
                                    >

                                        <input
                                            type="hidden"
                                            name="student_id"
                                            value="<?= (int)$student['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= sa_student_h($_SESSION['sa_student_csrf']) ?>"
                                        >

                                        <button
                                            class="sa-action delete"
                                            type="submit"
                                        >
                                            ✕ Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- PAGINATION -->
        <div class="sa-pagination">

            <span>
                Showing
                <?= $filteredTotal ? ($offset + 1) : 0 ?>
                –
                <?= min($offset + $perPage, $filteredTotal) ?>
                of
                <?= number_format($filteredTotal) ?>
            </span>

            <div class="sa-pages">

                <?php if ($page > 1): ?>

                    <a href="<?= sa_student_h(sa_student_page_url($page - 1, $filterParams)) ?>">
                        ‹
                    </a>

                <?php endif; ?>

                <?php for (
                    $p = max(1, $page - 2);
                    $p <= min($pages, $page + 2);
                    $p++
                ): ?>

                    <?php if ($p === $page): ?>

                        <span class="current"><?= $p ?></span>

                    <?php else: ?>

                        <a href="<?= sa_student_h(sa_student_page_url($p, $filterParams)) ?>">
                            <?= $p ?>
                        </a>

                    <?php endif; ?>

                <?php endfor; ?>

                <?php if ($page < $pages): ?>

                    <a href="<?= sa_student_h(sa_student_page_url($page + 1, $filterParams)) ?>">
                        ›
                    </a>

                <?php endif; ?>

            </div>

        </div>

    </div>

</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
