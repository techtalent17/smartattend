
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

/* Only POST requests allowed */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admins.php');
    exit;
}

/* Validate admin ID */
$adminId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$adminId || $adminId <= 0) {
    $_SESSION['flash_error'] = 'Invalid administrator ID.';
    header('Location: admins.php');
    exit;
}

/* CSRF validation */
$token = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['delete_admin_csrf'] ?? '';

if (
    !is_string($token) ||
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $token)
) {
    $_SESSION['flash_error'] = 'Invalid security token. Please try again.';
    header('Location: admins.php');
    exit;
}

try {

    /* Find administrator */
    $stmt = $pdo->prepare("
        SELECT id, first_name, last_name
        FROM users
        WHERE id = ? AND role = 'admin'
        LIMIT 1
    ");

    $stmt->execute([$adminId]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        $_SESSION['flash_error'] = 'Administrator not found.';
        header('Location: admins.php');
        exit;
    }

    /* Prevent deleting currently logged-in admin */
    $currentAdminId = $_SESSION['user_id']
        ?? $_SESSION['admin_id']
        ?? $_SESSION['user']['id']
        ?? $_SESSION['auth_user']['id']
        ?? null;

    if (
        $currentAdminId !== null &&
        (int)$currentAdminId === (int)$adminId
    ) {
        $_SESSION['flash_error'] = 'You cannot delete your own administrator account.';
        header('Location: admins.php');
        exit;
    }

    /* Keep at least one administrator */
    $countStmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'admin'
    ");

    $adminCount = (int)$countStmt->fetchColumn();

    if ($adminCount <= 1) {
        $_SESSION['flash_error'] = 'You cannot delete the last administrator account.';
        header('Location: admins.php');
        exit;
    }

    /* Delete administrator */
    $delete = $pdo->prepare("
        DELETE FROM users
        WHERE id = ? AND role = 'admin'
    ");

    $delete->execute([$adminId]);

    if ($delete->rowCount() > 0) {
        $_SESSION['flash_success'] = 'Administrator deleted successfully.';
    } else {
        $_SESSION['flash_error'] = 'Administrator could not be deleted.';
    }

} catch (PDOException $e) {

    error_log('SmartAttend Delete Admin: ' . $e->getMessage());

    $_SESSION['flash_error'] =
        'Database error. Administrator could not be deleted.';
}

header('Location: admins.php');
exit;
