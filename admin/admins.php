
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$pageTitle = 'Admin Management';

$error = '';
$success = '';

/* CSRF TOKEN FOR DELETE */
if (empty($_SESSION['delete_admin_csrf'])) {
    $_SESSION['delete_admin_csrf'] = bin2hex(random_bytes(32));
}

/* FLASH MESSAGE */
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}

if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}

/* FLASH MESSAGE FROM delete_admin.php */
if (isset($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

if (isset($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

/* CURRENT ADMIN */
$currentAdminId = 0;

if (!empty($_SESSION['auth_user']['id'])) {
    $currentAdminId = (int) $_SESSION['auth_user']['id'];
}

/* LOAD ADMINS */
$admins = [];

try {
    $stmt = $pdo->query("
        SELECT
            id,
            user_id,
            first_name,
            last_name,
            email,
            created_at
        FROM users
        WHERE role = 'admin'
        ORDER BY id DESC
    ");

    $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = 'Unable to load admin accounts.';
}

$totalAdmins = count($admins);

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.admin-management-page {
    max-width: 1250px;
    margin: 0 auto;
    padding: 30px 20px 50px;
}

.am-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 28px;
}

.am-title-area {
    display: flex;
    align-items: center;
    gap: 15px;
}

.am-title-icon {
    width: 58px;
    height: 58px;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eef2ff;
    color: #4f46e5;
    font-size: 25px;
    font-weight: 700;
}

.am-title-area h1 {
    margin: 0;
    font-size: 28px;
    font-weight: 750;
}

.am-title-area p {
    margin: 5px 0 0;
    color: #718096;
    font-size: 14px;
}

.am-dashboard-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    padding: 11px 17px;
    border-radius: 10px;
    background: #f8fafc;
    color: #334155;
    border: 1px solid #e2e8f0;
    font-weight: 600;
}

.am-dashboard-btn:hover {
    background: #f1f5f9;
}

.am-alert {
    padding: 14px 17px;
    border-radius: 11px;
    margin-bottom: 20px;
    font-size: 14px;
    font-weight: 600;
}

.am-alert-success {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}

.am-alert-error {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}

.am-stat-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 16px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
    box-shadow: 0 4px 18px rgba(15,23,42,.05);
}

.am-stat-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eef2ff;
    color: #4f46e5;
    font-size: 23px;
}

.am-stat-card span {
    display: block;
    color: #64748b;
    font-size: 13px;
    margin-bottom: 3px;
}

.am-stat-card strong {
    font-size: 24px;
    color: #0f172a;
}

.am-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 17px;
    box-shadow: 0 4px 18px rgba(15,23,42,.05);
    margin-bottom: 25px;
    overflow: hidden;
}

.am-card-header {
    padding: 21px 23px;
    border-bottom: 1px solid #edf0f3;
}

.am-card-header h2 {
    margin: 0;
    font-size: 18px;
    color: #111827;
}

.am-card-header p {
    margin: 5px 0 0;
    color: #64748b;
    font-size: 13px;
}

.am-card-body {
    padding: 23px;
}

.am-form-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 18px;
}

.am-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.am-field label {
    font-size: 13px;
    font-weight: 650;
    color: #334155;
}

.am-field input {
    width: 100%;
    box-sizing: border-box;
    padding: 12px 13px;
    border-radius: 10px;
    border: 1px solid #dbe2ea;
    background: #fff;
    color: #111827;
    outline: none;
    font-size: 14px;
}

.am-field input:focus {
    border-color: #6366f1;
    box-shadow: 0 0 0 3px rgba(99,102,241,.10);
}

.am-form-actions {
    margin-top: 20px;
    display: flex;
    justify-content: flex-end;
}

.am-add-btn {
    border: 0;
    border-radius: 10px;
    padding: 12px 19px;
    background: #4f46e5;
    color: #fff;
    font-weight: 650;
    cursor: pointer;
}

.am-add-btn:hover {
    background: #4338ca;
}

.am-table-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 21px 23px;
    border-bottom: 1px solid #edf0f3;
}

.am-table-title {
    display: flex;
    align-items: center;
    gap: 10px;
}

.am-table-title h2 {
    margin: 0;
    font-size: 18px;
}

.am-count-badge {
    padding: 4px 9px;
    border-radius: 20px;
    background: #eef2ff;
    color: #4f46e5;
    font-size: 12px;
    font-weight: 700;
}

.am-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.am-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.am-table th {
    text-align: left;
    padding: 13px 18px;
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .05em;
    font-weight: 750;
}

.am-table td {
    padding: 15px 18px;
    border-top: 1px solid #edf0f3;
    color: #334155;
    font-size: 14px;
    vertical-align: middle;
}

.am-table tbody tr:hover {
    background: #fafbff;
}

.am-user {
    display: flex;
    align-items: center;
    gap: 11px;
}

.am-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: #eef2ff;
    color: #4f46e5;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 750;
    flex-shrink: 0;
}

.am-user-name {
    font-weight: 650;
    color: #111827;
}

.am-user-email {
    color: #94a3b8;
    font-size: 12px;
    margin-top: 2px;
}

.am-id {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 7px;
    background: #f1f5f9;
    color: #475569;
    font-family: monospace;
    font-size: 12px;
}

.am-role {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 9px;
    border-radius: 20px;
    background: #ecfdf5;
    color: #047857;
    font-size: 11px;
    font-weight: 700;
}

.am-role-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #10b981;
}

.am-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.am-edit-btn,
.am-delete-btn {
    border: 0;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 11px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
}

.am-edit-btn {
    background: #eef2ff;
    color: #4f46e5;
}

.am-edit-btn:hover {
    background: #e0e7ff;
}

.am-delete-btn {
    background: #fef2f2;
    color: #dc2626;
}

.am-delete-btn:hover {
    background: #fee2e2;
}

.am-current {
    display: inline-flex;
    padding: 7px 10px;
    border-radius: 8px;
    background: #f1f5f9;
    color: #64748b;
    font-size: 11px;
    font-weight: 650;
}

.am-empty {
    text-align: center;
    padding: 55px 20px !important;
}

.am-empty-icon {
    width: 58px;
    height: 58px;
    margin: 0 auto 12px;
    border-radius: 16px;
    background: #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
}

.am-empty strong {
    display: block;
    color: #334155;
    margin-bottom: 5px;
}

.am-empty span {
    color: #94a3b8;
    font-size: 13px;
}

@media(max-width:768px) {
    .admin-management-page {
        padding: 20px 13px 40px;
    }

    .am-topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .am-title-area h1 {
        font-size: 23px;
    }

    .am-form-grid {
        grid-template-columns: 1fr;
    }

    .am-card-body {
        padding: 18px;
    }

    .am-table-header {
        padding: 18px;
    }

    .am-form-actions {
        justify-content: stretch;
    }

    .am-add-btn {
        width: 100%;
    }
}
</style>

<div class="admin-management-page">

    <!-- PAGE HEADER -->
    <div class="am-topbar">

        <div class="am-title-area">
            <div class="am-title-icon">👤</div>

            <div>
                <h1>Admin Management</h1>
                <p>Manage administrator accounts and access.</p>
            </div>
        </div>

        <a href="dashboard.php" class="am-dashboard-btn">
            ← Dashboard
        </a>

    </div>

    <!-- ALERTS -->
    <?php if ($success !== ''): ?>
        <div class="am-alert am-alert-success">
            ✓ <?= h($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="am-alert am-alert-error">
            ⚠ <?= h($error) ?>
        </div>
    <?php endif; ?>

    <!-- STAT -->
    <div class="am-stat-card">
        <div class="am-stat-icon">👥</div>
        <div>
            <span>Total Administrators</span>
            <strong><?= (int)$totalAdmins ?></strong>
        </div>
    </div>

    <!-- ADD ADMIN -->
    <div class="am-card">

        <div class="am-card-header">
            <h2>Add New Administrator</h2>
            <p>Create a new administrator account.</p>
        </div>

        <div class="am-card-body">

            <form method="POST" action="create_admin.php">

                <div class="am-form-grid">

                    <div class="am-field">
                        <label>Admin ID</label>
                        <input
                            type="text"
                            name="user_id"
                            maxlength="20"
                            placeholder="e.g. ADMIN002"
                            required
                        >
                    </div>

                    <div class="am-field">
                        <label>First Name</label>
                        <input
                            type="text"
                            name="first_name"
                            maxlength="50"
                            placeholder="First name"
                            required
                        >
                    </div>

                    <div class="am-field">
                        <label>Last Name</label>
                        <input
                            type="text"
                            name="last_name"
                            maxlength="50"
                            placeholder="Last name"
                            required
                        >
                    </div>

                    <div class="am-field">
                        <label>Email Address</label>
                        <input
                            type="email"
                            name="email"
                            maxlength="190"
                            placeholder="admin@example.com"
                            required
                        >
                    </div>

                    <div class="am-field">
                        <label>Password</label>
                        <input
                            type="password"
                            name="password"
                            minlength="12"
                            maxlength="72"
                            placeholder="Minimum 12 characters"
                            required
                        >
                    </div>

                </div>

                <div class="am-form-actions">
                    <button type="submit" class="am-add-btn">
                        + Create Administrator
                    </button>
                </div>

            </form>

        </div>
    </div>

    <!-- ADMIN LIST -->
    <div class="am-card">

        <div class="am-table-header">
            <div class="am-table-title">
                <h2>Administrator Accounts</h2>
                <span class="am-count-badge">
                    <?= (int)$totalAdmins ?>
                </span>
            </div>
        </div>

        <div class="am-table-wrap">

            <table class="am-table">

                <thead>
                    <tr>
                        <th>#</th>
                        <th>Administrator</th>
                        <th>Admin ID</th>
                        <th>Role</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($admins)): ?>

                    <tr>
                        <td colspan="6" class="am-empty">
                            <div class="am-empty-icon">👤</div>
                            <strong>No administrators found</strong>
                            <span>Create your first administrator above.</span>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($admins as $index => $admin): ?>

                        <?php
                        $fullName = trim(
                            ($admin['first_name'] ?? '') . ' ' .
                            ($admin['last_name'] ?? '')
                        );

                        $initial = strtoupper(
                            substr($admin['first_name'] ?? 'A', 0, 1)
                        );
                        ?>

                        <tr>

                            <td><?= (int)($index + 1) ?></td>

                            <td>
                                <div class="am-user">

                                    <div class="am-avatar">
                                        <?= h($initial) ?>
                                    </div>

                                    <div>
                                        <div class="am-user-name">
                                            <?= h($fullName) ?>
                                        </div>

                                        <div class="am-user-email">
                                            <?= h($admin['email']) ?>
                                        </div>
                                    </div>

                                </div>
                            </td>

                            <td>
                                <span class="am-id">
                                    <?= h($admin['user_id']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="am-role">
                                    <span class="am-role-dot"></span>
                                    Administrator
                                </span>
                            </td>

                            <td>
                                <?php if (!empty($admin['created_at'])): ?>
                                    <?= h(date(
                                        'd M Y',
                                        strtotime($admin['created_at'])
                                    )) ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="am-actions">

                                    <!-- EDIT -->
                                    <a
                                        href="edit_admin.php?id=<?= (int)$admin['id'] ?>"
                                        class="am-edit-btn"
                                    >
                                        ✎ Edit
                                    </a>

                                    <!-- DELETE -->
                                    <?php if ((int)$admin['id'] !== $currentAdminId): ?>

                                        <form
                                            method="POST"
                                            action="delete_admin.php"
                                            style="display:inline;"
                                            onsubmit="return confirm('Are you sure you want to delete this administrator?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$admin['id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= h($_SESSION['delete_admin_csrf']) ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="am-delete-btn"
                                            >
                                                🗑 Delete
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="am-current">
                                            Current Account
                                        </span>

                                    <?php endif; ?>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>
    </div>

</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
