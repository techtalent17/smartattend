<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
$postedToken = (string)($_POST['csrf_token'] ?? '');
$sessionToken = (string)($_SESSION['sa_student_csrf'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $postedToken)) {
    $_SESSION['error'] = 'Security token expired. Please try again.';
    redirect('students.php');
    exit;
}
$studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
if (!$studentId || $studentId < 1) {
    $_SESSION['error'] = 'Invalid student reference.';
    redirect('students.php');
    exit;
}
try {
    $stmt = $pdo->prepare("SELECT id,user_id,face_photo FROM users WHERE id=? AND role='user' LIMIT 1");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$student) throw new Exception('Student not found, or this account cannot be deleted.');

    $pdo->beginTransaction();
    $attendanceDelete = $pdo->prepare("DELETE FROM attendance WHERE user_id=?");
    $attendanceDelete->execute([$student['user_id']]);
    $userDelete = $pdo->prepare("DELETE FROM users WHERE id=? AND role='user'");
    $userDelete->execute([$studentId]);
    if ($userDelete->rowCount() !== 1) throw new Exception('Student could not be deleted.');
    $pdo->commit();

    $projectRoot = realpath(__DIR__ . '/..');
    $photoRelative = (string)($student['face_photo'] ?? '');
    if ($projectRoot && $photoRelative !== '' && strpos($photoRelative, '..') === false) {
        $photoCandidate = $projectRoot . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $photoRelative), DIRECTORY_SEPARATOR);
        $photoReal = realpath($photoCandidate);
        $facesRoot = realpath($projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'faces');
        if ($photoReal && $facesRoot && strpos($photoReal, $facesRoot . DIRECTORY_SEPARATOR) === 0 && is_file($photoReal)) @unlink($photoReal);
    }

    $userCode = (string)$student['user_id'];
    if (preg_match('/^[A-Z0-9_-]{4,20}$/i', $userCode) && $projectRoot) {
        $captureRoot = realpath($projectRoot . DIRECTORY_SEPARATOR . 'flask' . DIRECTORY_SEPARATOR . 'captured_images');
        if ($captureRoot) {
            $studentCaptureDir = realpath($captureRoot . DIRECTORY_SEPARATOR . $userCode);
            if ($studentCaptureDir && strpos($studentCaptureDir, $captureRoot . DIRECTORY_SEPARATOR) === 0 && is_dir($studentCaptureDir)) {
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($studentCaptureDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($iterator as $item) {
                    if ($item->isDir()) @rmdir($item->getPathname());
                    else @unlink($item->getPathname());
                }
                @rmdir($studentCaptureDir);
            }
        }
    }
    $_SESSION['success'] = 'Student, attendance history, face photo and captured images were deleted.';
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    $_SESSION['error'] = 'Database could not delete this student. Check whether other tables reference this student.';
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['error'] = $e->getMessage();
}
redirect('students.php');
exit;
