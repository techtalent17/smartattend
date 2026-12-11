
<?php

date_default_timezone_set('Asia/Dhaka');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

ob_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

function json_response(
    bool $ok,
    string $message,
    int $code = 200,
    array $extra = []
): void {

    if (ob_get_level() > 0) {
        ob_clean();
    }

    http_response_code($code);

    echo json_encode(
        array_merge([
            'ok' => $ok,
            'success' => $ok,
            'message' => $message
        ], $extra),
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/* QR-only attendance is restricted to an authenticated administrator. */
if (empty($_SESSION['auth_user']) || ($_SESSION['auth_user']['role'] ?? '') !== 'admin') {
    json_response(false, 'Administrator login required.', 401);
}

/* DATABASE CONNECTION */

try {

    require_once __DIR__ . '/../../config/database.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        json_response(false, 'Database connection failed.', 500);
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (Throwable $error) {

    error_log('Database Error: ' . $error->getMessage());

    json_response(false, 'Unable to connect to database.', 500);
}

/* REQUEST VALIDATION */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(false, 'Only POST requests are allowed.', 405);
}

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!is_array($data)) {
    json_response(false, 'Invalid JSON request.', 400);
}

/* CSRF VALIDATION */
$sessionToken = (string)($_SESSION['qr_attendance_csrf'] ?? '');
$requestToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

if ($sessionToken === '' || $requestToken === '' || !hash_equals($sessionToken, $requestToken)) {
    json_response(false, 'Security token expired. Reload the scanner page.', 403);
}

/* STUDENT ID VALIDATION */
$studentId = strtoupper(trim((string)($data['student_id'] ?? '')));

if (!preg_match('/^[A-Z0-9_-]{4,20}$/', $studentId)) {
    json_response(false, 'Invalid Student ID.', 400);
}

/* VERIFY STUDENT EXISTS */
try {
    $studentStmt = $pdo->prepare(
        "SELECT user_id FROM users WHERE user_id = :user_id AND role = 'user' LIMIT 1"
    );
    $studentStmt->execute([':user_id' => $studentId]);

    if (!$studentStmt->fetch(PDO::FETCH_ASSOC)) {
        json_response(false, 'Student not found.', 404);
    }
} catch (Throwable $error) {
    error_log('Student Check Error: ' . $error->getMessage());
    json_response(false, 'Unable to verify student in database.', 500);
}

/* SAVE ATTENDANCE */

try {

    $today = date('Y-m-d');

    $pdo->beginTransaction();

    $existingStmt = $pdo->prepare(
        'SELECT id, status FROM attendance
         WHERE user_id = :user_id
         AND attendance_date = :attendance_date
         LIMIT 1'
    );

    $existingStmt->execute([
        ':user_id' => $studentId,
        ':attendance_date' => $today
    ]);

    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {

        $pdo->commit();

        json_response(
            true,
            'Attendance already recorded for today.',
            200,
            [
                'student_id' => $studentId,
                'status' => $existing['status'],
                'attendance_date' => $today,
                'already_recorded' => true
            ]
        );
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO attendance
        (user_id, attendance_date, status)
        VALUES
        (:user_id, :attendance_date, :status)'
    );

    $insertStmt->execute([
        ':user_id' => $studentId,
        ':attendance_date' => $today,
        ':status' => 'Present'
    ]);

    $attendanceId = (int)$pdo->lastInsertId();

    $pdo->commit();

    json_response(
        true,
        'Attendance recorded successfully.',
        201,
        [
            'student_id' => $studentId,
            'attendance_id' => $attendanceId,
            'status' => 'Present',
            'attendance_date' => $today,
            'already_recorded' => false
        ]
    );

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Attendance Save Error: ' . $error->getMessage());

    json_response(
        false,
        'Database error while saving attendance.',
        500
    );
}
