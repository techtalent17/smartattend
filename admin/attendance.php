
<?php
/**
 * SmartAttend - Attendance Management
 * Compatible with PHP 7.4 / existing users + attendance schema.
 * Existing QR / Face attendance API is not changed by this page.
 */
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

date_default_timezone_set('Asia/Dhaka');

if (empty($_SESSION['sa_attendance_csrf'])) {
    $_SESSION['sa_attendance_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['sa_attendance_csrf'];

function sa_att_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function sa_att_redirect($query = '') {
    $url = app_url('admin/attendance.php');
    if ($query !== '') $url .= '?' . $query;
    header('Location: ' . $url);
    exit;
}
function sa_att_valid_date($date) {
    if (!is_string($date) || $date === '') return false;
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

$allowedStatuses = ['Present', 'Absent', 'Late'];
$success = '';
$error = '';

/* ---------------- POST actions ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf, $postedToken)) {
        $_SESSION['error'] = 'Security token expired. Please try again.';
        sa_att_redirect();
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'edit') {
            $id = (int)($_POST['attendance_id'] ?? 0);
            $date = trim((string)($_POST['attendance_date'] ?? ''));
            $status = trim((string)($_POST['status'] ?? ''));

            if ($id <= 0 || !sa_att_valid_date($date) || !in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException('Please provide a valid date and attendance status.');
            }

            $find = $pdo->prepare("SELECT user_id FROM attendance WHERE id = ? LIMIT 1");
            $find->execute([$id]);
            $record = $find->fetch(PDO::FETCH_ASSOC);
            if (!$record) throw new RuntimeException('Attendance record not found.');

            $dup = $pdo->prepare("SELECT id FROM attendance WHERE user_id = ? AND attendance_date = ? AND id <> ? LIMIT 1");
            $dup->execute([$record['user_id'], $date, $id]);
            if ($dup->fetch()) throw new RuntimeException('This student already has an attendance record for the selected date.');

            $update = $pdo->prepare("UPDATE attendance SET attendance_date = ?, status = ? WHERE id = ?");
            $update->execute([$date, $status, $id]);
            $_SESSION['success'] = 'Attendance record updated successfully.';
            sa_att_redirect();
        }

        if ($action === 'delete') {
            $id = (int)($_POST['attendance_id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Invalid attendance record.');
            $stmt = $pdo->prepare("DELETE FROM attendance WHERE id = ?");
            $stmt->execute([$id]);
            $_SESSION['success'] = $stmt->rowCount() ? 'Attendance record deleted.' : 'Attendance record was not found.';
            sa_att_redirect();
        }

        if ($action === 'bulk_delete') {
            $ids = isset($_POST['selected_ids']) && is_array($_POST['selected_ids']) ? $_POST['selected_ids'] : [];
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function($v) { return $v > 0; })));
            if (!$ids) throw new RuntimeException('Select at least one attendance record.');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM attendance WHERE id IN ($placeholders)");
            $stmt->execute($ids);
            $_SESSION['success'] = $stmt->rowCount() . ' attendance record(s) deleted.';
            sa_att_redirect();
        }

        if ($action === 'manual_add') {
            $studentId = trim((string)($_POST['student_user_id'] ?? ''));
            $date = trim((string)($_POST['attendance_date'] ?? ''));
            $status = trim((string)($_POST['status'] ?? ''));

            if ($studentId === '' || !sa_att_valid_date($date) || !in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException('Choose a student, valid date and status.');
            }

            $student = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'user' LIMIT 1");
            $student->execute([$studentId]);
            if (!$student->fetch()) throw new RuntimeException('Student account not found.');

            $dup = $pdo->prepare("SELECT id FROM attendance WHERE user_id = ? AND attendance_date = ? LIMIT 1");
            $dup->execute([$studentId, $date]);
            if ($dup->fetch()) throw new RuntimeException('This student already has an attendance record for this date.');

            $insert = $pdo->prepare("INSERT INTO attendance (user_id, attendance_date, status) VALUES (?, ?, ?)");
            $insert->execute([$studentId, $date, $status]);
            $_SESSION['success'] = 'Manual attendance added successfully.';
            sa_att_redirect();
        }

        throw new RuntimeException('Unknown action.');
    } catch (RuntimeException $e) {
        $_SESSION['error'] = $e->getMessage();
        sa_att_redirect();
    } catch (PDOException $e) {
        error_log('SmartAttend attendance action: ' . $e->getMessage());
        $_SESSION['error'] = 'Database operation failed. Please try again.';
        sa_att_redirect();
    }
}

/* ---------------- Filters ---------------- */
$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? 'all');
$dateFrom = trim((string)($_GET['from'] ?? ''));
$dateTo = trim((string)($_GET['to'] ?? ''));
$perPage = (int)($_GET['per_page'] ?? 10);
$page = max(1, (int)($_GET['page'] ?? 1));

if (!in_array($statusFilter, ['all', 'Present', 'Absent', 'Late'], true)) $statusFilter = 'all';
if (!in_array($perPage, [10, 25, 50, 100], true)) $perPage = 10;
if ($dateFrom !== '' && !sa_att_valid_date($dateFrom)) $dateFrom = '';
if ($dateTo !== '' && !sa_att_valid_date($dateTo)) $dateTo = '';
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $tmp = $dateFrom; $dateFrom = $dateTo; $dateTo = $tmp;
}

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(a.user_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
}
if ($statusFilter !== 'all') {
    $where[] = "a.status = ?";
    $params[] = $statusFilter;
}
if ($dateFrom !== '') {
    $where[] = "a.attendance_date >= ?";
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = "a.attendance_date <= ?";
    $params[] = $dateTo;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$records = [];
$students = [];
$totalRecords = $totalPages = 0;
$totalAll = $todayTotal = $todayPresent = $todayAbsent = $todayLate = 0;
$dbError = '';

try {
    $totalAll = (int)$pdo->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
    $todayStmt = $pdo->query("SELECT status, COUNT(*) AS total FROM attendance WHERE attendance_date = CURDATE() GROUP BY status");
    foreach ($todayStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $s = strtolower(trim((string)$row['status']));
        $n = (int)$row['total'];
        $todayTotal += $n;
        if ($s === 'present') $todayPresent = $n;
        if ($s === 'absent') $todayAbsent = $n;
        if ($s === 'late') $todayLate = $n;
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM attendance a LEFT JOIN users u ON u.user_id = a.user_id $whereSql");
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRecords / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql = "
        SELECT a.id, a.user_id, a.attendance_date, a.status, a.created_at,
               u.first_name, u.last_name, u.email, u.face_photo
        FROM attendance a
        LEFT JOIN users u ON u.user_id = a.user_id
        $whereSql
        ORDER BY a.attendance_date DESC, a.id DESC
        LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);
    $records = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    $students = $pdo->query("SELECT user_id, first_name, last_name FROM users WHERE role='user' ORDER BY first_name ASC, last_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('SmartAttend attendance page: ' . $e->getMessage());
    $dbError = 'Attendance data could not be loaded. Please verify the database connection and table columns.';
}

/* ---------------- CSV export (uses same filters) ---------------- */
if (isset($_GET['export']) && $_GET['export'] === 'csv' && $dbError === '') {
    $exportSql = "
        SELECT a.id, a.user_id, u.first_name, u.last_name, u.email,
               a.attendance_date, a.status, a.created_at
        FROM attendance a
        LEFT JOIN users u ON u.user_id = a.user_id
        $whereSql
        ORDER BY a.attendance_date DESC, a.id DESC
    ";
    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute($params);
    $filename = 'smartattend-attendance-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Record ID', 'Student ID', 'Student Name', 'Email', 'Attendance Date', 'Status', 'Recorded At']);
    while ($r = $exportStmt->fetch(PDO::FETCH_ASSOC)) {
        $name = trim((string)($r['first_name'] ?? '') . ' ' . (string)($r['last_name'] ?? ''));
        fputcsv($out, [$r['id'], $r['user_id'], $name, $r['email'], $r['attendance_date'], $r['status'], $r['created_at']]);
    }
    fclose($out);
    exit;
}

$success = (string)($_SESSION['success'] ?? '');
$error = (string)($_SESSION['error'] ?? '');
unset($_SESSION['success'], $_SESSION['error']);

function sa_att_query_url($overrides = []) {
    $values = [
        'q' => (string)($_GET['q'] ?? ''),
        'status' => (string)($_GET['status'] ?? 'all'),
        'from' => (string)($_GET['from'] ?? ''),
        'to' => (string)($_GET['to'] ?? ''),
        'per_page' => (string)($_GET['per_page'] ?? '10')
    ];
    foreach ($overrides as $key => $value) $values[$key] = $value;
    return 'attendance.php?' . http_build_query($values);
}

$pageTitle = 'Attendance Management';
require __DIR__ . '/../includes/header.php';
?>

<style>
.sa-att-page{--att-bg:#f1f5f9;--att-card:#fff;--att-text:#172033;--att-muted:#64748b;--att-border:#e2e8f0;--att-primary:#4f46e5;color:var(--att-text);font-family:inherit;padding:18px 0 34px}
.sa-att-page *{box-sizing:border-box}
.sa-att-wrap{max-width:1500px;margin:0 auto;padding:0 18px}
.sa-att-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:20px}
.sa-att-kicker{font-size:11px;font-weight:800;letter-spacing:1.5px;color:var(--att-primary);text-transform:uppercase}
.sa-att-head h1{font-size:clamp(25px,3vw,34px);margin:5px 0;color:var(--att-text);font-weight:800}
.sa-att-head p{margin:0;color:var(--att-muted);font-size:14px}
.sa-att-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border:0;border-radius:10px;padding:10px 14px;font-size:13px;font-weight:700;text-decoration:none;cursor:pointer;transition:.18s ease}
.sa-att-btn:hover{transform:translateY(-1px);filter:brightness(.97)}
.sa-att-primary{background:var(--att-primary);color:#fff}
.sa-att-light{background:#fff;color:#334155;border:1px solid var(--att-border)}
.sa-att-danger{background:#fee2e2;color:#b91c1c}
.sa-att-success{background:#dcfce7;color:#166534}
.sa-att-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}
.sa-att-stat{background:var(--att-card);border:1px solid var(--att-border);border-radius:15px;padding:17px;box-shadow:0 4px 15px rgba(15,23,42,.035)}
.sa-att-stat-top{display:flex;justify-content:space-between;align-items:center;color:var(--att-muted);font-size:12px;font-weight:700}
.sa-att-stat-icon{width:36px;height:36px;border-radius:11px;display:grid;place-items:center;font-size:17px;background:#eef2ff;color:#4f46e5}
.sa-att-stat strong{display:block;font-size:27px;margin-top:9px;line-height:1.2}
.sa-att-stat small{display:block;color:var(--att-muted);margin-top:5px;font-size:11px}
.sa-att-alert{padding:12px 15px;border-radius:11px;margin:0 0 15px;font-size:13px;font-weight:600}
.sa-att-alert.ok{background:#dcfce7;color:#166534;border:1px solid #bbf7d0}
.sa-att-alert.bad{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
.sa-att-panel{background:#fff;border:1px solid var(--att-border);border-radius:16px;box-shadow:0 5px 18px rgba(15,23,42,.035);overflow:hidden}
.sa-att-filter{padding:17px;border-bottom:1px solid var(--att-border)}
.sa-att-filter-grid{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:10px;align-items:end}
.sa-att-field label{display:block;font-size:11px;font-weight:800;color:#475569;margin:0 0 6px}
.sa-att-field input,.sa-att-field select,.sa-att-modal input,.sa-att-modal select{width:100%;height:40px;border:1px solid #dbe2ea;border-radius:9px;padding:0 11px;background:#fff;color:#172033;font:inherit;font-size:13px;outline:none}
.sa-att-field input:focus,.sa-att-field select:focus,.sa-att-modal input:focus,.sa-att-modal select:focus{border-color:#818cf8;box-shadow:0 0 0 3px rgba(99,102,241,.12)}
.sa-att-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:13px 17px}
.sa-att-toolbar-left,.sa-att-toolbar-right{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.sa-att-count{font-size:12px;color:var(--att-muted);font-weight:700}
.sa-att-table-wrap{width:100%;overflow-x:auto}
.sa-att-table{width:100%;border-collapse:collapse;min-width:980px}
.sa-att-table th{background:#f8fafc;color:#64748b;font-size:10px;letter-spacing:.7px;text-transform:uppercase;text-align:left;padding:13px 12px;border-top:1px solid var(--att-border);border-bottom:1px solid var(--att-border);white-space:nowrap}
.sa-att-table td{padding:13px 12px;border-bottom:1px solid #edf1f5;font-size:12px;color:#334155;vertical-align:middle}
.sa-att-table tr:hover td{background:#fafbff}
.sa-att-student{display:flex;align-items:center;gap:10px;min-width:180px}
.sa-att-avatar{width:36px;height:36px;border-radius:50%;display:grid;place-items:center;flex-shrink:0;background:#eef2ff;color:#4f46e5;font-weight:800;overflow:hidden}
.sa-att-avatar img{width:100%;height:100%;object-fit:cover}
.sa-att-student strong{display:block;color:#172033;font-size:12px}
.sa-att-student small{display:block;color:#94a3b8;font-size:10px;margin-top:3px}
.sa-att-pill{display:inline-flex;border-radius:30px;padding:5px 9px;font-size:10px;font-weight:800;white-space:nowrap}
.sa-att-pill.present{background:#dcfce7;color:#166534}
.sa-att-pill.absent{background:#fee2e2;color:#991b1b}
.sa-att-pill.late{background:#fef3c7;color:#92400e}
.sa-att-actions{display:flex;gap:6px;align-items:center}
.sa-att-iconbtn{border:1px solid var(--att-border);background:#fff;color:#475569;border-radius:7px;padding:6px 8px;font-size:11px;font-weight:700;cursor:pointer}
.sa-att-iconbtn.edit{color:#4338ca;background:#eef2ff;border-color:#e0e7ff}
.sa-att-iconbtn.del{color:#b91c1c;background:#fff1f2;border-color:#ffe4e6}
.sa-att-empty{text-align:center!important;padding:42px 15px!important;color:#94a3b8!important}
.sa-att-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 17px;flex-wrap:wrap}
.sa-att-pages{display:flex;gap:5px;align-items:center}
.sa-att-pages a,.sa-att-pages span{min-width:30px;height:30px;padding:0 8px;display:grid;place-items:center;border-radius:8px;text-decoration:none;font-size:11px;font-weight:700;color:#475569;background:#f1f5f9}
.sa-att-pages .current{background:var(--att-primary);color:#fff}
.sa-att-modal{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:9999;align-items:center;justify-content:center;padding:18px}
.sa-att-modal.open{display:flex}
.sa-att-modal-card{background:#fff;border-radius:16px;width:min(100%,480px);padding:22px;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.sa-att-modal-card h3{margin:0 0 5px;font-size:19px;color:#172033}
.sa-att-modal-card p{margin:0 0 18px;color:#64748b;font-size:12px}
.sa-att-modal-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.sa-att-modal-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}
.sa-att-note{font-size:11px;color:#64748b;padding:0 17px 14px}
@media(max-width:900px){.sa-att-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.sa-att-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.sa-att-filter-grid .search-wide{grid-column:1/-1}}
@media(max-width:560px){.sa-att-wrap{padding:0 10px}.sa-att-page{padding-top:12px}.sa-att-stats{gap:9px}.sa-att-stat{padding:13px}.sa-att-stat strong{font-size:23px}.sa-att-filter-grid{grid-template-columns:1fr}.sa-att-filter-grid .search-wide{grid-column:auto}.sa-att-head .sa-att-btn{width:100%}.sa-att-toolbar-left,.sa-att-toolbar-right{width:100%}.sa-att-toolbar-right .sa-att-btn{flex:1}.sa-att-modal-grid{grid-template-columns:1fr}}
/* ===== SmartAttend Modern Attendance UI ===== */
.sa-att-page{
 --att-primary:#4f46e5;
 --att-primary-dark:#3730a3;
 --att-text:#172033;
 --att-muted:#64748b;
 --att-border:#e7eaf2;
 background:
   radial-gradient(ellipse at 8% 0%,rgba(99,102,241,.09),transparent 34%),
   radial-gradient(ellipse at 95% 12%,rgba(14,165,233,.07),transparent 30%),
   #f5f7fc;
 padding:26px 0 46px;
}
.sa-att-wrap{max-width:1540px}
.sa-att-head{
 position:relative;
 padding:25px 27px;
 margin-bottom:22px;
 border:1px solid rgba(255,255,255,.85);
 border-radius:20px;
 background:linear-gradient(120deg,rgba(255,255,255,.96),rgba(248,250,255,.88));
 box-shadow:0 12px 35px rgba(30,41,59,.055);
 animation:saFadeUp .55s ease both;
}
.sa-att-kicker{display:inline-flex;align-items:center;gap:8px;font-size:10px;letter-spacing:1.8px}
.sa-att-kicker:before{content:"";width:23px;height:3px;border-radius:5px;background:linear-gradient(90deg,#4f46e5,#06b6d4)}
.sa-att-head h1{font-size:clamp(27px,3vw,36px);letter-spacing:-1.2px;margin:8px 0 6px}
.sa-att-head p{font-size:13px}
.sa-att-btn{min-height:40px;padding:10px 15px;border-radius:11px;box-shadow:0 2px 5px rgba(15,23,42,.035);transition:transform .22s ease,box-shadow .22s ease,background .22s ease}
.sa-att-btn:hover{transform:translateY(-2px);box-shadow:0 8px 18px rgba(79,70,229,.13);filter:none}
.sa-att-primary{background:linear-gradient(135deg,#4f46e5,#6366f1);box-shadow:0 5px 13px rgba(79,70,229,.2)}
.sa-att-light{background:rgba(255,255,255,.9)}
.sa-att-stats{gap:16px;margin-bottom:22px}
.sa-att-stat{
 position:relative;overflow:hidden;
 border:1px solid rgba(226,232,240,.85);
 border-radius:18px;padding:20px;
 box-shadow:0 7px 22px rgba(15,23,42,.045);
 transition:transform .25s ease,box-shadow .25s ease,border-color .25s ease;
 animation:saFadeUp .55s ease both;
}
.sa-att-stat:nth-child(2){animation-delay:.07s}
.sa-att-stat:nth-child(3){animation-delay:.14s}
.sa-att-stat:nth-child(4){animation-delay:.21s}
.sa-att-stat:after{content:"";position:absolute;width:105px;height:105px;border-radius:50%;right:-40px;bottom:-53px;background:rgba(99,102,241,.055);transition:transform .3s ease}
.sa-att-stat:hover{transform:translateY(-5px);box-shadow:0 15px 30px rgba(15,23,42,.09);border-color:#c7d2fe}
.sa-att-stat:hover:after{transform:scale(1.55)}
.sa-att-stat-icon{width:40px;height:40px;border-radius:13px;font-size:18px;box-shadow:inset 0 0 0 1px rgba(79,70,229,.05)}
.sa-att-stat strong{font-size:30px;letter-spacing:-.8px;font-variant-numeric:tabular-nums}
.sa-att-stat small{font-size:11px}
.sa-att-panel{border:1px solid rgba(226,232,240,.9);border-radius:19px;box-shadow:0 10px 32px rgba(15,23,42,.055);animation:saFadeUp .65s ease both;animation-delay:.12s}
.sa-att-filter{padding:20px;background:linear-gradient(180deg,#fff,#fbfcff)}
.sa-att-field label{letter-spacing:.35px}
.sa-att-field input,.sa-att-field select,.sa-att-modal input,.sa-att-modal select{
 height:43px;border-color:#e2e8f0;border-radius:11px;transition:border-color .2s,box-shadow .2s,background .2s
}
.sa-att-field input:hover,.sa-att-field select:hover{border-color:#c7d2fe}
.sa-att-field input:focus,.sa-att-field select:focus,.sa-att-modal input:focus,.sa-att-modal select:focus{background:#fff;border-color:#818cf8;box-shadow:0 0 0 4px rgba(99,102,241,.11)}
.sa-att-toolbar{padding:16px 20px;background:#fff}
.sa-att-count{font-size:12px}
.sa-att-table{min-width:1000px}
.sa-att-table th{padding:15px 13px;background:#f7f8fd;color:#64748b;font-size:10px;letter-spacing:1px}
.sa-att-table td{padding:14px 13px;font-size:12px}
.sa-att-table tbody tr{transition:background .18s ease,transform .18s ease}
.sa-att-table tbody tr:hover td{background:#f7f8ff}
.sa-att-avatar{width:40px;height:40px;border:2px solid #fff;box-shadow:0 2px 8px rgba(15,23,42,.12)}
.sa-att-student strong{font-size:12px;font-weight:800}
.sa-att-pill{padding:6px 11px;letter-spacing:.2px;border:1px solid transparent}
.sa-att-pill.present{border-color:#bbf7d0}
.sa-att-pill.absent{border-color:#fecaca}
.sa-att-pill.late{border-color:#fde68a}
.sa-att-iconbtn{border-radius:8px;padding:7px 10px;transition:all .18s ease}
.sa-att-iconbtn:hover{transform:translateY(-1px);box-shadow:0 4px 10px rgba(15,23,42,.08)}
.sa-att-pagination{padding:16px 20px;background:#fff}
.sa-att-pages a,.sa-att-pages span{min-width:34px;height:34px;border-radius:9px;transition:all .18s}
.sa-att-pages a:hover{background:#e0e7ff;color:#3730a3}
.sa-att-pages .current{box-shadow:0 4px 10px rgba(79,70,229,.22)}
.sa-att-modal{backdrop-filter:blur(5px);opacity:0;transition:opacity .22s ease}
.sa-att-modal.open{opacity:1}
.sa-att-modal-card{border:1px solid rgba(255,255,255,.7);border-radius:20px;transform:translateY(16px) scale(.98);transition:transform .25s cubic-bezier(.2,.8,.2,1);box-shadow:0 25px 80px rgba(15,23,42,.25)}
.sa-att-modal.open .sa-att-modal-card{transform:translateY(0) scale(1)}
.sa-att-modal-card h3{letter-spacing:-.5px}
.sa-att-alert{border-radius:12px;animation:saFadeUp .35s ease both}
.sa-att-note{padding-top:3px}
@keyframes saFadeUp{from{opacity:0;transform:translateY(13px)}to{opacity:1;transform:translateY(0)}}
@keyframes saSoftPulse{0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,0)}50%{box-shadow:0 0 0 5px rgba(99,102,241,.07)}}
.sa-att-primary:focus-visible,.sa-att-light:focus-visible,.sa-att-iconbtn:focus-visible{outline:3px solid rgba(99,102,241,.28);outline-offset:2px}
@media(max-width:900px){
 .sa-att-head{padding:21px}
 .sa-att-stat{padding:17px}
}
@media(max-width:560px){
 .sa-att-page{padding:12px 0 28px}
 .sa-att-head{padding:18px;border-radius:16px}
 .sa-att-stats{gap:9px}
 .sa-att-stat{border-radius:14px;padding:13px}
 .sa-att-stat-top{font-size:10px}
 .sa-att-stat-icon{width:32px;height:32px}
 .sa-att-stat strong{font-size:24px}
 .sa-att-panel{border-radius:15px}
 .sa-att-filter{padding:14px}
 .sa-att-toolbar{padding:13px}
 .sa-att-pagination{padding:13px}
}
@media(prefers-reduced-motion:reduce){
 .sa-att-page *, .sa-att-page *:before, .sa-att-page *:after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important;scroll-behavior:auto!important}
}
</style>

<section class="sa-att-page">
<div class="sa-att-wrap">
    <div class="sa-att-head">
        <div>
            <div class="sa-att-kicker">Attendance Management</div>
            <h1>Attendance</h1>
            <p>View, search, filter and manage student attendance records.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="sa-att-btn sa-att-light" href="<?= sa_att_h(app_url('admin/dashboard.php')) ?>">&#8592; Dashboard</a>
            <button class="sa-att-btn sa-att-primary" type="button" onclick="saOpenAdd()">&#43; Manual Attendance</button>
        </div>
    </div>

    <?php if ($success !== ''): ?><div class="sa-att-alert ok"><?= sa_att_h($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="sa-att-alert bad"><?= sa_att_h($error) ?></div><?php endif; ?>
    <?php if ($dbError !== ''): ?><div class="sa-att-alert bad"><?= sa_att_h($dbError) ?></div><?php endif; ?>

    <div class="sa-att-stats">
        <div class="sa-att-stat"><div class="sa-att-stat-top"><span>Total Records</span><span class="sa-att-stat-icon">&#9632;</span></div><strong><?= number_format($totalAll) ?></strong><small>All attendance records</small></div>
        <div class="sa-att-stat"><div class="sa-att-stat-top"><span>Today's Present</span><span class="sa-att-stat-icon" style="background:#dcfce7;color:#15803d">&#10003;</span></div><strong><?= number_format($todayPresent) ?></strong><small>Present today</small></div>
        <div class="sa-att-stat"><div class="sa-att-stat-top"><span>Today's Absent</span><span class="sa-att-stat-icon" style="background:#fee2e2;color:#b91c1c">&#215;</span></div><strong><?= number_format($todayAbsent) ?></strong><small>Absent today</small></div>
        <div class="sa-att-stat"><div class="sa-att-stat-top"><span>Today's Late</span><span class="sa-att-stat-icon" style="background:#fef3c7;color:#b45309">&#9675;</span></div><strong><?= number_format($todayLate) ?></strong><small>Late today &middot; <?= number_format($todayTotal) ?> total today</small></div>
    </div>

    <div class="sa-att-panel">
        <form method="get" class="sa-att-filter">
            <div class="sa-att-filter-grid">
                <div class="sa-att-field search-wide"><label>Search Student</label><input type="search" name="q" value="<?= sa_att_h($search) ?>" placeholder="Student ID, name or email..."></div>
                <div class="sa-att-field"><label>From Date</label><input type="date" name="from" value="<?= sa_att_h($dateFrom) ?>"></div>
                <div class="sa-att-field"><label>To Date</label><input type="date" name="to" value="<?= sa_att_h($dateTo) ?>"></div>
                <div class="sa-att-field"><label>Status</label><select name="status"><option value="all" <?= $statusFilter==='all'?'selected':'' ?>>All Status</option><option value="Present" <?= $statusFilter==='Present'?'selected':'' ?>>Present</option><option value="Absent" <?= $statusFilter==='Absent'?'selected':'' ?>>Absent</option><option value="Late" <?= $statusFilter==='Late'?'selected':'' ?>>Late</option></select></div>
                <div style="display:flex;gap:7px"><button class="sa-att-btn sa-att-primary" type="submit">Search / Filter</button><a class="sa-att-btn sa-att-light" href="<?= sa_att_h(app_url('admin/attendance.php')) ?>">Clear</a></div>
            </div>
        </form>

        <div class="sa-att-toolbar">
            <div class="sa-att-toolbar-left">
                <span class="sa-att-count"><?= number_format($totalRecords) ?> attendance record(s) found</span>
                <form method="post" id="saBulkForm" onsubmit="return confirm('Delete all selected attendance records?');" style="display:inline">
                    <input type="hidden" name="csrf_token" value="<?= sa_att_h($csrf) ?>">
                    <input type="hidden" name="action" value="bulk_delete">
                    <button class="sa-att-btn sa-att-danger" type="submit">Delete Selected</button>
                </form>
            </div>
            <div class="sa-att-toolbar-right">
                <label class="sa-att-count">Show
                    <select onchange="location.href=this.value" style="height:32px;border:1px solid #e2e8f0;border-radius:7px;margin:0 4px;padding:0 6px">
                        <?php foreach ([10,25,50,100] as $n): ?><option value="<?= sa_att_h(sa_att_query_url(['per_page'=>$n,'page'=>1])) ?>" <?= $perPage===$n?'selected':'' ?>><?= $n ?></option><?php endforeach; ?>
                    </select> entries
                </label>
                <a class="sa-att-btn sa-att-success" href="<?= sa_att_h(sa_att_query_url(['export'=>'csv'])) ?>">&#8595; Export CSV</a>
                <button class="sa-att-btn sa-att-light" type="button" onclick="window.print()">Print</button>
            </div>
        </div>

        <div class="sa-att-table-wrap">
            <table class="sa-att-table">
                <thead><tr>
                    <th><input type="checkbox" id="saSelectAll" aria-label="Select all"></th>
                    <th>#</th><th>Student</th><th>Student ID</th><th>Email</th><th>Date</th><th>Status</th><th>Recorded At</th><th>Actions</th>
                </tr></thead>
                <tbody>
                <?php if (!$records): ?>
                    <tr><td colspan="9" class="sa-att-empty">No attendance records found. Try changing your search or filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($records as $i => $r):
                        $fullName = trim((string)($r['first_name'] ?? '') . ' ' . (string)($r['last_name'] ?? ''));
                        $fullName = $fullName !== '' ? $fullName : 'Unknown Student';
                        $initial = strtoupper(substr($fullName, 0, 1));
                        $statusClass = strtolower((string)$r['status']);
                        if (!in_array($statusClass, ['present','absent','late'], true)) $statusClass = '';
                        $photo = trim((string)($r['face_photo'] ?? ''));
                        $photoUrl = $photo !== '' ? app_url('uploads/faces/' . rawurlencode(basename($photo))) : '';
                    ?>
                    <tr>
                        <td><input class="saRowCheck" type="checkbox" name="selected_ids[]" value="<?= (int)$r['id'] ?>" form="saBulkForm"></td>
                        <td><?= (int)($offset + $i + 1) ?></td>
                        <td><div class="sa-att-student"><span class="sa-att-avatar"><?php if ($photoUrl !== ''): ?><img src="<?= sa_att_h($photoUrl) ?>" alt=""><?php else: ?><?= sa_att_h($initial) ?><?php endif; ?></span><span><strong><?= sa_att_h($fullName) ?></strong><small>Record #<?= (int)$r['id'] ?></small></span></div></td>
                        <td><strong><?= sa_att_h($r['user_id']) ?></strong></td>
                        <td><?= sa_att_h($r['email'] ?? '&mdash;') ?></td>
                        <td><?= !empty($r['attendance_date']) ? sa_att_h(date('d M Y', strtotime($r['attendance_date']))) : '&mdash;' ?></td>
                        <td><span class="sa-att-pill <?= sa_att_h($statusClass) ?>"><?= sa_att_h($r['status']) ?></span></td>
                        <td><?= !empty($r['created_at']) ? sa_att_h(date('d M Y, h:i A', strtotime($r['created_at']))) : '&mdash;' ?></td>
                        <td><div class="sa-att-actions">
                            <button class="sa-att-iconbtn edit" type="button"
                                data-id="<?= (int)$r['id'] ?>"
                                data-student="<?= sa_att_h($fullName . ' (' . $r['user_id'] . ')') ?>"
                                data-date="<?= sa_att_h($r['attendance_date']) ?>"
                                data-status="<?= sa_att_h($r['status']) ?>"
                                onclick="saOpenEdit(this)">Edit</button>
                            <form method="post" onsubmit="return confirm('Permanently delete this attendance record?');">
                                <input type="hidden" name="csrf_token" value="<?= sa_att_h($csrf) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="attendance_id" value="<?= (int)$r['id'] ?>">
                                <button class="sa-att-iconbtn del" type="submit">Delete</button>
                            </form>
                        </div></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="sa-att-pagination">
            <span class="sa-att-count">Showing <?= $totalRecords ? ($offset + 1) : 0 ?>&ndash;<?= min($offset + $perPage, $totalRecords) ?> of <?= number_format($totalRecords) ?> records</span>
            <div class="sa-att-pages">
                <?php if ($page > 1): ?><a href="<?= sa_att_h(sa_att_query_url(['page'=>$page-1])) ?>">&#8249;</a><?php endif; ?>
                <?php for ($p=max(1,$page-2); $p<=min($totalPages,$page+2); $p++): ?>
                    <?php if ($p===$page): ?><span class="current"><?= $p ?></span><?php else: ?><a href="<?= sa_att_h(sa_att_query_url(['page'=>$p])) ?>"><?= $p ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?><a href="<?= sa_att_h(sa_att_query_url(['page'=>$page+1])) ?>">&#8250;</a><?php endif; ?>
            </div>
        </div>
        <div class="sa-att-note">Attendance records created by QR Scan and Face Verification remain stored in the same attendance table.</div>
    </div>
</div>
</section>

<!-- Add Attendance Modal -->
<div class="sa-att-modal" id="saAddModal" role="dialog" aria-modal="true" aria-labelledby="saAddTitle">
 <div class="sa-att-modal-card">
  <h3 id="saAddTitle">Add Manual Attendance</h3><p>Record attendance for a registered student. Duplicate student/date entries are blocked.</p>
  <form method="post">
   <input type="hidden" name="csrf_token" value="<?= sa_att_h($csrf) ?>"><input type="hidden" name="action" value="manual_add">
   <div class="sa-att-field"><label>Student</label><select name="student_user_id" required><option value="">Select student</option><?php foreach ($students as $s): ?><option value="<?= sa_att_h($s['user_id']) ?>"><?= sa_att_h(trim($s['first_name'].' '.$s['last_name']) . ' &mdash; ' . $s['user_id']) ?></option><?php endforeach; ?></select></div>
   <div class="sa-att-modal-grid" style="margin-top:12px">
    <div class="sa-att-field"><label>Date</label><input type="date" name="attendance_date" value="<?= sa_att_h(date('Y-m-d')) ?>" required></div>
    <div class="sa-att-field"><label>Status</label><select name="status" required><option value="Present">Present</option><option value="Absent">Absent</option><option value="Late">Late</option></select></div>
   </div>
   <div class="sa-att-modal-actions"><button class="sa-att-btn sa-att-light" type="button" onclick="saCloseModals()">Cancel</button><button class="sa-att-btn sa-att-primary" type="submit">Save Attendance</button></div>
  </form>
 </div>
</div>

<!-- Edit Attendance Modal -->
<div class="sa-att-modal" id="saEditModal" role="dialog" aria-modal="true" aria-labelledby="saEditTitle">
 <div class="sa-att-modal-card">
  <h3 id="saEditTitle">Edit Attendance</h3><p id="saEditStudent">Update the selected attendance record.</p>
  <form method="post">
   <input type="hidden" name="csrf_token" value="<?= sa_att_h($csrf) ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="attendance_id" id="saEditId">
   <div class="sa-att-modal-grid">
    <div class="sa-att-field"><label>Attendance Date</label><input type="date" name="attendance_date" id="saEditDate" required></div>
    <div class="sa-att-field"><label>Status</label><select name="status" id="saEditStatus" required><option value="Present">Present</option><option value="Absent">Absent</option><option value="Late">Late</option></select></div>
   </div>
   <div class="sa-att-modal-actions"><button class="sa-att-btn sa-att-light" type="button" onclick="saCloseModals()">Cancel</button><button class="sa-att-btn sa-att-primary" type="submit">Update Record</button></div>
  </form>
 </div>
</div>

<script>
function saOpenAdd(){document.getElementById('saAddModal').classList.add('open');}
function saOpenEdit(button){
 document.getElementById('saEditId').value=button.dataset.id;
 document.getElementById('saEditDate').value=button.dataset.date;
 document.getElementById('saEditStatus').value=button.dataset.status;
 document.getElementById('saEditStudent').textContent=button.dataset.student;
 document.getElementById('saEditModal').classList.add('open');
}
function saCloseModals(){
    document.querySelectorAll('.sa-att-modal').forEach(function(modal){
        modal.classList.remove('open');
    });
}

document.querySelectorAll('.sa-att-modal').forEach(function(modal){
    modal.addEventListener('click', function(event){
        if (event.target === modal) saCloseModals();
    });
});

document.addEventListener('keydown', function(event){
    if (event.key === 'Escape') saCloseModals();
});

var selectAll = document.getElementById('saSelectAll');
if (selectAll) {
    selectAll.addEventListener('change', function(){
        document.querySelectorAll('.saRowCheck').forEach(function(box){
            box.checked = selectAll.checked;
        });
    });
}
// ===== SmartAttend UI micro-interactions =====
(function(){
    'use strict';

    // Count-up animation for dashboard figures
    function animateCounters(){
        document.querySelectorAll('.sa-att-stat strong').forEach(function(el){
            if(el.dataset.countAnimated === '1') return;
            el.dataset.countAnimated = '1';
            var target = parseInt((el.textContent || '0').replace(/,/g,''),10);
            if(!Number.isFinite(target) || target < 0) return;
            var duration = 850, start = null;
            function frame(timestamp){
                if(!start) start = timestamp;
                var progress = Math.min((timestamp-start)/duration,1);
                var eased = 1-Math.pow(1-progress,3);
                el.textContent = Math.round(target*eased).toLocaleString();
                if(progress < 1) requestAnimationFrame(frame);
            }
            requestAnimationFrame(frame);
        });
    }

    // Stagger table rows gently as they enter the page
    document.querySelectorAll('.sa-att-table tbody tr').forEach(function(row,index){
        row.style.opacity = '0';
        row.style.animation = 'saFadeUp .32s ease forwards';
        row.style.animationDelay = Math.min(index*22,260)+'ms';
    });

    // Bulk selection feedback and safe empty-selection guard
    var selectAll = document.getElementById('saSelectAll');
    var bulkForm = document.getElementById('saBulkForm');
    var rowChecks = Array.prototype.slice.call(document.querySelectorAll('.saRowCheck'));

    function syncSelection(){
        var checked = rowChecks.filter(function(box){return box.checked;}).length;
        if(selectAll){
            selectAll.checked = rowChecks.length > 0 && checked === rowChecks.length;
            selectAll.indeterminate = checked > 0 && checked < rowChecks.length;
        }
        var bulkButton = bulkForm ? bulkForm.querySelector('button[type="submit"]') : null;
        if(bulkButton){
            bulkButton.disabled = checked === 0;
            bulkButton.style.opacity = checked === 0 ? '.55' : '1';
            bulkButton.style.cursor = checked === 0 ? 'not-allowed' : 'pointer';
        }
    }

    if(selectAll){
        selectAll.addEventListener('change',function(){
            rowChecks.forEach(function(box){box.checked = selectAll.checked;});
            syncSelection();
        });
    }
    rowChecks.forEach(function(box){box.addEventListener('change',syncSelection);});
    if(bulkForm){
        bulkForm.addEventListener('submit',function(event){
            var count = rowChecks.filter(function(box){return box.checked;}).length;
            if(count === 0){
                event.preventDefault();
                alert('Please select at least one attendance record.');
                return;
            }
            if(!window.confirm('Delete '+count+' selected attendance record(s)? This cannot be undone.')){
                event.preventDefault();
            }
        });
    }
    syncSelection();
    animateCounters();

    // Close modal with accessible focus return
    var lastTrigger = null;
    var originalOpenEdit = window.saOpenEdit;
    window.saOpenAdd = function(){
        lastTrigger = document.activeElement;
        var modal = document.getElementById('saAddModal');
        if(modal){
            modal.classList.add('open');
            var first = modal.querySelector('select,input,button');
            if(first) setTimeout(function(){first.focus();},80);
        }
    };
    window.saOpenEdit = function(button){
        lastTrigger = button;
        if(typeof originalOpenEdit === 'function') originalOpenEdit(button);
        var modal = document.getElementById('saEditModal');
        if(modal){
            var first = modal.querySelector('input[type="date"]');
            if(first) setTimeout(function(){first.focus();},80);
        }
    };
    var originalClose = window.saCloseModals;
    window.saCloseModals = function(){
        if(typeof originalClose === 'function') originalClose();
        if(lastTrigger && typeof lastTrigger.focus === 'function') lastTrigger.focus();
    };

    // Escape and backdrop closing remain supported by the existing page script.
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>

