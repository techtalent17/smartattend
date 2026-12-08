```php
<?php

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    $_SESSION['error'] = 'Invalid attendance ID.';
    header('Location: dashboard.php');
    exit;
}

try {

    /*
    |--------------------------------------------------------------------------
    | Check Attendance
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id, user_id, attendance_date, status
        FROM attendance
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $attendance = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$attendance) {

        $_SESSION['error'] = 'Attendance record not found.';
        header('Location: dashboard.php');
        exit;
    }


    /*
    |--------------------------------------------------------------------------
    | Delete Attendance
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM attendance
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);


    /*
    |--------------------------------------------------------------------------
    | Check Delete
    |--------------------------------------------------------------------------
    */

    if ($stmt->rowCount() !== 1) {

        $_SESSION['error'] =
            'Attendance could not be deleted.';

        header('Location: dashboard.php');
        exit;
    }


    /*
    |--------------------------------------------------------------------------
    | Success
    |--------------------------------------------------------------------------
    */

    $_SESSION['success'] =
        'Attendance for ' .
        $attendance['user_id'] .
        ' on ' .
        $attendance['attendance_date'] .
        ' deleted successfully.';



} catch (PDOException $e) {

    error_log($e->getMessage());

    $_SESSION['error'] =
        'Unable to delete attendance record. Please try again.';
}

/*
|--------------------------------------------------------------------------
| Return Dashboard
|--------------------------------------------------------------------------
*/

header('Location: dashboard.php');
exit;
```