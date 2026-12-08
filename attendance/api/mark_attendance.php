
<?php

date_default_timezone_set('Asia/Dhaka');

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

if (!function_exists('curl_init')) {
    json_response(false, 'PHP cURL extension is disabled.', 500);
}

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!is_array($data)) {
    json_response(false, 'Invalid JSON request.', 400);
}

/* STUDENT ID AND TOKEN */

$studentId = strtoupper(trim(
    (string)($data['student_id'] ?? '')
));

$verificationToken = trim(
    (string)(
        $data['verification_token']
        ?? $data['face_token']
        ?? $data['token']
        ?? ''
    )
);

if (!preg_match('/^[A-Z0-9_-]{4,30}$/', $studentId)) {
    json_response(false, 'Invalid Student ID.', 400);
}

if ($verificationToken === '' || strlen($verificationToken) > 128) {
    json_response(false, 'Verification token is missing or invalid.', 400);
}

/* VERIFY STUDENT */

try {

    $studentStmt = $pdo->prepare(
        'SELECT user_id FROM users
         WHERE user_id = :user_id LIMIT 1'
    );

    $studentStmt->execute([
        ':user_id' => $studentId
    ]);

    if (!$studentStmt->fetch(PDO::FETCH_ASSOC)) {
        json_response(false, 'Student not found.', 404);
    }

} catch (Throwable $error) {

    error_log('Student Check Error: ' . $error->getMessage());

    json_response(false, 'Unable to verify student in database.', 500);
}

/* FLASK TOKEN VERIFICATION */

$flaskUrl = 'http://127.0.0.1:5000/api/attendance/consume';

$requestBody = json_encode([
    'student_id' => $studentId,
    'verification_token' => $verificationToken
]);

$ch = curl_init($flaskUrl);

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Accept: application/json'
    ],
    CURLOPT_POSTFIELDS => $requestBody,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 20
]);

$flaskBody = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

if ($flaskBody === false) {

    error_log('Flask Connection Error: ' . $curlError);

    json_response(false, 'Cannot connect to Flask server.', 503);
}

$flaskResult = json_decode($flaskBody, true);

if (!is_array($flaskResult)) {

    error_log('Invalid Flask Response: ' . substr($flaskBody, 0, 1000));

    json_response(false, 'Flask returned invalid JSON.', 502);
}

if ($httpCode !== 200 || ($flaskResult['ok'] ?? false) !== true) {

    json_response(
        false,
        (string)($flaskResult['message'] ?? 'Flask verification failed.'),
        401
    );
}

$verifiedStudentId = strtoupper(trim(
    (string)($flaskResult['student_id'] ?? '')
));

if ($verifiedStudentId !== $studentId) {
    json_response(false, 'Verification token student mismatch.', 403);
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
