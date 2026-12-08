<?php

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    $_SESSION['error'] = 'Invalid student ID.';
    header('Location: dashboard.php');
    exit;
}

try {

    // Find student
    $stmt = $pdo->prepare(
        "SELECT user_id, face_photo FROM users WHERE id = ? AND role = 'user' LIMIT 1"
    );

    $stmt->execute([$id]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        $_SESSION['error'] = 'Student not found.';
        header('Location: dashboard.php');
        exit;
    }

    // Delete student
    $stmt = $pdo->prepare(
        "DELETE FROM users WHERE id = ? AND role = 'user'"
    );

    $stmt->execute([$id]);

    if ($stmt->rowCount() <= 0) {
        $_SESSION['error'] = 'Student could not be deleted.';
        header('Location: dashboard.php');
        exit;
    }

    // Delete face photo if it exists
    if (!empty($student['face_photo'])) {

        $photo = $student['face_photo'];

        if (is_file($photo)) {
            @unlink($photo);
        } else {

            $photoPath = __DIR__ . '/../' . ltrim($photo, '/\\');

            if (is_file($photoPath)) {
                @unlink($photoPath);
            }
        }
    }

    $_SESSION['success'] =
        'Student ' . $student['user_id'] . ' deleted successfully.';

} catch (PDOException $e) {

    error_log($e->getMessage());

    $_SESSION['error'] =
        'Unable to delete student. Please try again.';
}

header('Location: dashboard.php');
exit;