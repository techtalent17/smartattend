<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

if (!function_exists('h')) {
    function h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$pageTitle = 'Activity Logs | SmartAttend';
$perPage = 20;
$page = max(1, (int)($_GET['page'] ?? 1));

$search = trim((string)($_GET['search'] ?? ''));
$action = trim((string)($_GET['action'] ?? ''));
$fromDate = trim((string)($_GET['from_date'] ?? ''));
$toDate = trim((string)($_GET['to_date'] ?? ''));

$logs = [];
$actions = [];
$totalLogs = 0;
$totalPages = 1;
$todayLogs = 0;
$adminCount = 0;
$actionCount = 0;
$error = '';

/* Ensure the activity log table exists. */
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NULL,
            admin_name VARCHAR(150) NULL,
            action VARCHAR(100) NOT NULL,
            description TEXT NULL,
            ip_address VARCHAR(45) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_admin_id (admin_id),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    /* Validate dates before building SQL conditions. */
    $validDate = static function ($value) {
        if ($value === '') return true;
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    };

    if (!$validDate($fromDate)) $fromDate = '';
    if (!$validDate($toDate)) $toDate = '';

    if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
        [$fromDate, $toDate] = [$toDate, $fromDate];
    }

    $where = [];
    $params = [];

    if ($search !== '') {
        $where[] = "(admin_name LIKE ? OR action LIKE ? OR description LIKE ? OR ip_address LIKE ?)";
        $keyword = '%' . $search . '%';
        array_push($params, $keyword, $keyword, $keyword, $keyword);
    }

    if ($action !== '') {
        $where[] = "action = ?";
        $params[] = $action;
    }

    if ($fromDate !== '') {
        $where[] = "created_at >= ?";
        $params[] = $fromDate . ' 00:00:00';
    }

    if ($toDate !== '') {
        $where[] = "created_at < ?";
        $params[] = date('Y-m-d', strtotime($toDate . ' +1 day')) . ' 00:00:00';
    }

    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs $whereSQL");
    $countStmt->execute($params);
    $totalLogs = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($totalLogs / $perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT id, admin_id, admin_name, action, description, ip_address, created_at
        FROM activity_logs
        $whereSQL
        ORDER BY created_at DESC, id DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $actions = $pdo->query("
        SELECT DISTINCT action
        FROM activity_logs
        WHERE action IS NOT NULL AND action <> ''
        ORDER BY action ASC
    ")->fetchAll(PDO::FETCH_COLUMN);

    $todayLogs = (int)$pdo->query("
        SELECT COUNT(*) FROM activity_logs
        WHERE created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY
    ")->fetchColumn();

    $adminCount = (int)$pdo->query("
        SELECT COUNT(DISTINCT admin_id)
        FROM activity_logs
        WHERE admin_id IS NOT NULL
    ")->fetchColumn();

    $actionCount = count($actions);

} catch (Throwable $e) {
    error_log('SmartAttend activity log: ' . $e->getMessage());
    $error = 'Activity log data could not be loaded. Please verify the activity_logs table and database connection.';
}

$adminName = $_SESSION['auth_user']['first_name'] ?? 'Administrator';
$adminEmail = $_SESSION['auth_user']['email'] ?? '';
$adminInitial = strtoupper(substr(trim((string)$adminName), 0, 1));
if ($adminInitial === '') $adminInitial = 'A';

$queryParams = $_GET;
unset($queryParams['page']);

function activityPageUrl($pageNumber, $queryParams) {
    $queryParams['page'] = $pageNumber;
    return 'activity_log.php?' . http_build_query($queryParams);
}

require __DIR__ . '/../includes/header.php';
?>

<style>
:root {
    --al-sidebar:#101828;
    --al-sidebar-hover:#26354d;
    --al-primary:#4f46e5;
    --al-primary-dark:#4338ca;
    --al-bg:#f1f5f9;
    --al-card:#fff;
    --al-text:#172033;
    --al-muted:#64748b;
    --al-border:#e2e8f0;
    --al-shadow:0 12px 35px rgba(15,23,42,.065);
}
.al-page,.al-page *{box-sizing:border-box}
.al-page{max-width:1600px;margin:0 auto;padding:26px 29px 22px;background:var(--al-bg);border:1px solid #e8edf4;border-radius:22px;color:var(--al-text);font-family:Inter,Arial,sans-serif;min-height:750px}
.al-topbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:23px}
.al-kicker{font-size:9px;font-weight:900;letter-spacing:1.5px;color:var(--al-muted)}
.al-title{font-size:25px;letter-spacing:-.7px;margin:5px 0 0;font-weight:900;color:var(--al-text)}
.al-top-right{display:flex;align-items:center;gap:13px}
.al-date{background:rgba(255,255,255,.76);border:1px solid #fff;border-radius:11px;padding:10px 13px;font-size:10px;font-weight:800;color:#475569}
.al-profile{display:flex;align-items:center;gap:9px}
.al-avatar{width:40px;height:40px;border-radius:13px;display:grid;place-items:center;background:#e8eaff;color:#4f46e5;font-weight:900;border:2px solid #fff}
.al-profile b{display:block;font-size:11px}.al-profile small{display:block;color:var(--al-muted);font-size:9px;margin-top:3px}
.al-hero{position:relative;overflow:hidden;border-radius:19px;padding:24px 27px;margin-bottom:16px;color:#fff;background:linear-gradient(115deg,#4338ca,#6366f1 58%,#818cf8);box-shadow:0 14px 32px #4f46e526}
.al-hero:before{content:"";position:absolute;width:250px;height:250px;right:45px;top:-155px;border:1px solid #ffffff28;border-radius:50%;box-shadow:0 0 0 28px #ffffff0c,0 0 0 58px #ffffff09}
.al-hero h2{position:relative;margin:0 0 7px;font-size:20px;font-weight:900;color:#fff}
.al-hero p{position:relative;margin:0;max-width:700px;font-size:11px;line-height:1.7;color:#e7e9ff}
.al-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin-bottom:16px}
.al-stat{border:1px solid #ffffffd9;border-radius:16px;padding:17px;background:rgba(255,255,255,.76);box-shadow:var(--al-shadow);transition:.2s}
.al-stat:hover{transform:translateY(-3px)}
.al-stat-head{display:flex;align-items:center;justify-content:space-between;gap:7px}
.al-stat-label{font-size:10px;font-weight:800;color:#64748b}
.al-stat-icon{width:37px;height:37px;border-radius:12px;display:grid;place-items:center;font-size:17px}
.al-purple{background:#eeedff;color:#5b50e8}.al-blue{background:#e8f3ff;color:#2584d8}.al-green{background:#e4f8ee;color:#16a36a}.al-orange{background:#fff1e3;color:#e58a31}
.al-stat-value{font-size:27px;font-weight:900;letter-spacing:-.7px;margin-top:11px;color:#172033}
.al-stat-note{font-size:9px;color:#8190a5;margin-top:4px}
.al-panel{background:rgba(255,255,255,.82);border:1px solid #ffffffdc;border-radius:16px;box-shadow:var(--al-shadow);overflow:hidden;margin-bottom:16px}
.al-panel-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:16px 18px;border-bottom:1px solid #e7edf4}
.al-panel-head h3{font-size:12px;margin:0;font-weight:900;color:#172033}
.al-panel-head p{font-size:9px;margin:4px 0 0;color:#8491a4}
.al-filter-grid{display:grid;grid-template-columns:minmax(180px,1.5fr) repeat(3,minmax(140px,1fr)) auto;gap:11px;align-items:end;padding:17px 18px}
.al-field label{display:block;font-size:9px;font-weight:900;letter-spacing:.5px;color:#64748b;margin:0 0 7px}
.al-field input,.al-field select{width:100%;height:39px;padding:0 11px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#172033;font-size:10px;outline:none}
.al-field input:focus,.al-field select:focus{border-color:#818cf8;box-shadow:0 0 0 3px #6366f118}
.al-actions{display:flex;gap:7px;align-items:center}
.al-btn{display:inline-flex;align-items:center;justify-content:center;min-height:39px;padding:0 13px;border:0;border-radius:9px;font-size:10px;font-weight:900;text-decoration:none;cursor:pointer;white-space:nowrap;transition:.2s}
.al-btn-primary{background:#4f46e5;color:#fff}.al-btn-primary:hover{background:#4338ca;transform:translateY(-1px)}
.al-btn-light{background:#eef2f7;color:#475569}.al-btn-light:hover{background:#e2e8f0}
.al-table-wrap{overflow-x:auto}
.al-table{width:100%;border-collapse:collapse;min-width:850px;font-size:10px}
.al-table th{padding:12px 13px;text-align:left;background:#f8fafc;color:#8491a4;font-size:8px;letter-spacing:.7px;text-transform:uppercase;white-space:nowrap}
.al-table td{padding:13px;border-bottom:1px solid #edf1f6;color:#334155;vertical-align:middle}
.al-table tr:last-child td{border-bottom:0}
.al-table tbody tr:hover{background:#fafbff}
.al-number{color:#94a3b8;font-weight:800}
.al-admin{display:flex;align-items:center;gap:8px;min-width:125px}
.al-admin-avatar{width:29px;height:29px;border-radius:9px;display:grid;place-items:center;background:#eeedff;color:#5b50e8;font-size:10px;font-weight:900;flex:0 0 29px}
.al-admin b{display:block;font-size:10px;color:#172033}.al-admin small{display:block;font-size:8px;color:#8491a4;margin-top:2px}
.al-action{display:inline-flex;align-items:center;padding:5px 8px;border-radius:20px;background:#eeedff;color:#5548d8;font-size:8px;font-weight:900;white-space:nowrap}
.al-description{min-width:190px;max-width:360px;white-space:normal!important;line-height:1.55}
.al-ip{font-family:Consolas,monospace;color:#64748b!important;font-size:9px!important}
.al-time{white-space:nowrap;color:#64748b!important;font-size:9px!important}
.al-empty{padding:36px 15px!important;text-align:center;color:#8793a5!important}
.al-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 18px;border-top:1px solid #edf1f6;color:#8491a4;font-size:9px}
.al-pages{display:flex;gap:5px;align-items:center}
.al-pages a,.al-pages span{min-width:30px;height:30px;padding:0 9px;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;background:#f1f5f9;color:#475569;text-decoration:none;font-size:9px;font-weight:800}
.al-pages a:hover,.al-pages .active{background:#4f46e5;color:#fff}
.al-alert{padding:12px 15px;border:1px solid #fecdd3;background:#fff1f2;color:#b42335;border-radius:10px;font-size:11px;margin-bottom:15px}
.al-footer{text-align:center;color:#9aa5b5;font-size:8px;padding:2px 0 8px}
@media(max-width:1050px){.al-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.al-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.al-page{padding:18px 12px;border:0;border-radius:0}.al-topbar{align-items:flex-start}.al-title{font-size:21px}.al-date{display:none}.al-profile small{display:none}.al-filter-grid{grid-template-columns:1fr 1fr}.al-actions{grid-column:1/-1}}
@media(max-width:480px){.al-stats{gap:8px}.al-stat{padding:12px}.al-stat-value{font-size:22px}.al-hero{padding:21px 18px}.al-hero h2{font-size:18px}.al-filter-grid{grid-template-columns:1fr}.al-actions{grid-column:auto}.al-btn{flex:1}}
</style>

<div class="al-page">
    <header class="al-topbar">
        <div>
            <div class="al-kicker">SMART ATTEND / CONTROL CENTER</div>
            <h1 class="al-title">Activity Logs</h1>
        </div>
        <div class="al-top-right">
            <div class="al-date">▣ <?= h(date('D, d M Y')) ?></div>
            <div class="al-profile">
                <div class="al-avatar"><?= h($adminInitial) ?></div>
                <div><b><?= h($adminName) ?></b><small><?= h($adminEmail) ?></small></div>
            </div>
        </div>
    </header>

    <section class="al-hero">
        <h2>System Activity Monitor ✨</h2>
        <p>Review administrator actions and system events, search historical records, and filter activity by action type or date. All records are displayed with the latest activity first.</p>
    </section>

    <?php if ($error !== ''): ?>
        <div class="al-alert"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="al-stats">
        <div class="al-stat">
            <div class="al-stat-head"><span class="al-stat-label">Filtered Activities</span><span class="al-stat-icon al-purple">⌁</span></div>
            <div class="al-stat-value"><?= number_format($totalLogs) ?></div>
            <div class="al-stat-note">Records matching current filters</div>
        </div>
        <div class="al-stat">
            <div class="al-stat-head"><span class="al-stat-label">Today's Activities</span><span class="al-stat-icon al-blue">◷</span></div>
            <div class="al-stat-value"><?= number_format($todayLogs) ?></div>
            <div class="al-stat-note">All activity records created today</div>
        </div>
        <div class="al-stat">
            <div class="al-stat-head"><span class="al-stat-label">Active Admins</span><span class="al-stat-icon al-green">♙</span></div>
            <div class="al-stat-value"><?= number_format($adminCount) ?></div>
            <div class="al-stat-note">Admins represented in the log history</div>
        </div>
        <div class="al-stat">
            <div class="al-stat-head"><span class="al-stat-label">Action Types</span><span class="al-stat-icon al-orange">▤</span></div>
            <div class="al-stat-value"><?= number_format($actionCount) ?></div>
            <div class="al-stat-note">Distinct recorded action categories</div>
        </div>
    </section>

    <section class="al-panel">
        <div class="al-panel-head">
            <div><h3>Search & Filter Activities</h3><p>Find records by administrator, action, description, IP address or date</p></div>
        </div>
        <form method="GET" action="activity_log.php" class="al-filter-grid">
            <div class="al-field">
                <label for="al-search">SEARCH KEYWORD</label>
                <input id="al-search" type="search" name="search" value="<?= h($search) ?>" placeholder="Admin, action, description...">
            </div>
            <div class="al-field">
                <label for="al-action">ACTION TYPE</label>
                <select id="al-action" name="action">
                    <option value="">All Actions</option>
                    <?php foreach ($actions as $item): ?>
                        <option value="<?= h($item) ?>" <?= $action === $item ? 'selected' : '' ?>><?= h($item) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="al-field">
                <label for="al-from">FROM DATE</label>
                <input id="al-from" type="date" name="from_date" value="<?= h($fromDate) ?>">
            </div>
            <div class="al-field">
                <label for="al-to">TO DATE</label>
                <input id="al-to" type="date" name="to_date" value="<?= h($toDate) ?>">
            </div>
            <div class="al-actions">
                <button class="al-btn al-btn-primary" type="submit">Search</button>
                <a class="al-btn al-btn-light" href="activity_log.php">Reset</a>
            </div>
        </form>
    </section>

    <section class="al-panel">
        <div class="al-panel-head">
            <div><h3>Recent Activity Timeline</h3><p>Latest administrator and system activity records</p></div>
            <span class="al-action">LATEST FIRST</span>
        </div>
        <div class="al-table-wrap">
            <table class="al-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Administrator</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>IP Address</th>
                        <th>Date & Time</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$logs): ?>
                    <tr><td colspan="6" class="al-empty">No activity records found. Try changing or clearing your filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $index => $log):
                        $name = trim((string)($log['admin_name'] ?? ''));
                        $initial = strtoupper(substr($name !== '' ? $name : 'A', 0, 1));
                        $created = !empty($log['created_at']) ? strtotime($log['created_at']) : false;
                    ?>
                        <tr>
                            <td class="al-number"><?= (int)($offset + $index + 1) ?></td>
                            <td>
                                <div class="al-admin">
                                    <span class="al-admin-avatar"><?= h($initial) ?></span>
                                    <span><b><?= h($name !== '' ? $name : 'Unknown Admin') ?></b><small><?= !empty($log['admin_id']) ? 'Admin ID: ' . h($log['admin_id']) : 'System / unavailable' ?></small></span>
                                </div>
                            </td>
                            <td><span class="al-action"><?= h($log['action'] ?? 'Unknown') ?></span></td>
                            <td class="al-description"><?= h($log['description'] ?? 'No description provided') ?></td>
                            <td class="al-ip"><?= h($log['ip_address'] ?? '-') ?></td>
                            <td class="al-time"><?= $created ? h(date('d M Y, h:i A', $created)) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="al-pagination">
            <div>
                Showing <?= $logs ? (int)($offset + 1) : 0 ?>
                to <?= (int)min($offset + $perPage, $totalLogs) ?>
                of <?= number_format($totalLogs) ?> records
            </div>
            <nav class="al-pages" aria-label="Activity log pagination">
                <?php if ($page > 1): ?>
                    <a href="<?= h(activityPageUrl($page - 1, $queryParams)) ?>">‹ Prev</a>
                <?php endif; ?>
                <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    for ($p = $startPage; $p <= $endPage; $p++):
                ?>
                    <a class="<?= $p === $page ? 'active' : '' ?>" href="<?= h(activityPageUrl($p, $queryParams)) ?>"><?= $p ?></a>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="<?= h(activityPageUrl($page + 1, $queryParams)) ?>">Next ›</a>
                <?php endif; ?>
            </nav>
        </div>
    </section>

    <div class="al-footer">SMART ATTEND CONTROL CENTER · SYSTEM ACTIVITY · ADMINISTRATION</div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
