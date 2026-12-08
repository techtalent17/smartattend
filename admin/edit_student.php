<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pageTitle = 'Edit Student';
if (empty($_SESSION['sa_student_csrf'])) $_SESSION['sa_student_csrf'] = bin2hex(random_bytes(32));
$csrfToken = $_SESSION['sa_student_csrf'];

$id = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) { $_SESSION['error'] = 'Invalid student reference.'; redirect('students.php'); exit; }

$stmt = $pdo->prepare("SELECT id,user_id,first_name,last_name,email,face_photo FROM users WHERE id=? AND role='user' LIMIT 1");
$stmt->execute([$id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$student) { $_SESSION['error'] = 'Student not found.'; redirect('students.php'); exit; }

$error = '';
$first_name = $student['first_name'];
$last_name = $student['last_name'];
$email = $student['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPhotoPath = null;
    try {
        if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) throw new Exception('Security token expired. Refresh and try again.');
        $first_name = trim((string)($_POST['first_name'] ?? ''));
        $last_name = trim((string)($_POST['last_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if (!preg_match('/^[A-Za-z]{3,15}$/', $first_name)) throw new Exception('First name must contain 3-15 English letters.');
        if (!preg_match('/^[A-Za-z]{3,9}$/', $last_name)) throw new Exception('Last name must contain 3-9 English letters.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Enter a valid email address.');
        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 64)) throw new Exception('New password must be 8-64 characters.');

        $dup = $pdo->prepare("SELECT id FROM users WHERE email=? AND id<>? LIMIT 1");
        $dup->execute([$email, $id]);
        if ($dup->fetch()) throw new Exception('This email address is already used by another account.');

        $photoPath = $student['face_photo'];
        if (isset($_FILES['face_photo']) && $_FILES['face_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $photo = $_FILES['face_photo'];
            if ($photo['error'] !== UPLOAD_ERR_OK || $photo['size'] > 5 * 1024 * 1024 || !is_uploaded_file($photo['tmp_name'])) throw new Exception('Photo upload failed or exceeds 5 MB.');
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($photo['tmp_name']);
            $types = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
            if (!isset($types[$mime]) || getimagesize($photo['tmp_name']) === false) throw new Exception('Only valid JPG and PNG images are allowed.');

            $dir = __DIR__ . '/../uploads/faces';
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new Exception('Could not create face upload directory.');
            if (!is_writable($dir)) throw new Exception('Face upload directory is not writable.');
            $filename = $student['user_id'] . '_' . bin2hex(random_bytes(5)) . '.' . $types[$mime];
            $absolute = $dir . '/' . $filename;
            if (!move_uploaded_file($photo['tmp_name'], $absolute)) throw new Exception('Could not save the new face photo.');
            $newPhotoPath = $absolute;
            $photoPath = 'uploads/faces/' . $filename;
        }

        $pdo->beginTransaction();
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            if (!$hash) throw new Exception('Could not secure the new password.');
            $update = $pdo->prepare("UPDATE users SET first_name=?,last_name=?,email=?,password_hash=?,face_photo=? WHERE id=? AND role='user'");
            $update->execute([$first_name,$last_name,$email,$hash,$photoPath,$id]);
        } else {
            $update = $pdo->prepare("UPDATE users SET first_name=?,last_name=?,email=?,face_photo=? WHERE id=? AND role='user'");
            $update->execute([$first_name,$last_name,$email,$photoPath,$id]);
        }
        $pdo->commit();

        if ($newPhotoPath && !empty($student['face_photo'])) {
            $root = realpath(__DIR__ . '/..');
            $old = $root ? realpath($root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $student['face_photo'])) : false;
            $faces = $root ? realpath($root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'faces') : false;
            if ($old && $faces && strpos($old, $faces . DIRECTORY_SEPARATOR) === 0 && is_file($old)) @unlink($old);
        }
        $_SESSION['success'] = 'Student information updated successfully.';
        redirect('students.php'); exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($newPhotoPath && is_file($newPhotoPath)) @unlink($newPhotoPath);
        error_log($e->getMessage());
        $error = 'Database error. Student information could not be updated.';
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($newPhotoPath && is_file($newPhotoPath)) @unlink($newPhotoPath);
        $error = $e->getMessage();
    }
}
require __DIR__ . '/../includes/header.php';
?>
<style>
.sa-form-page{max-width:1050px;margin:auto;padding:26px 20px 45px;color:#292744}.sa-form-hero{padding:28px 32px;border-radius:18px;background:linear-gradient(120deg,#24175f,#5940c7 60%,#8b70f2);color:#fff;margin-bottom:22px;display:flex;justify-content:space-between;align-items:center;gap:15px}.sa-form-hero h1{margin:0 0 7px;color:#fff;font-size:27px;font-weight:850}.sa-form-hero p{margin:0;color:#e5deff;font-size:12px}.sa-form-hero a{color:#5b43c5;background:#fff;padding:11px 15px;border-radius:9px;text-decoration:none;font-size:11px;font-weight:800}.sa-form-card{background:#fff;border:1px solid #eceaf5;border-radius:17px;box-shadow:0 10px 30px #231e530d;overflow:hidden}.sa-form-head{padding:21px 25px;border-bottom:1px solid #efedf6}.sa-form-head h2{margin:0 0 5px;font-size:16px}.sa-form-head p{margin:0;color:#9291a5;font-size:11px}.sa-form{padding:26px}.sa-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}.sa-field{display:flex;flex-direction:column;gap:8px}.sa-field.full{grid-column:1/-1}.sa-field label{font-size:11px;font-weight:800;color:#393650}.sa-field input{height:45px;border:1px solid #e5e3ef;border-radius:9px;padding:0 12px;background:#fbfaff;font-size:12px;outline:none}.sa-field input:focus{border-color:#8061e9;box-shadow:0 0 0 3px #8061e918}.sa-help{font-size:10px;color:#9694a8}.sa-error{padding:12px 14px;margin-bottom:20px;border-radius:9px;background:#fff2f3;border:1px solid #ffd6dc;color:#b6384e;font-size:12px;font-weight:700}.sa-actions{display:flex;gap:10px;margin-top:25px;padding-top:20px;border-top:1px solid #efedf6}.sa-submit,.sa-cancel{border:0;border-radius:9px;padding:13px 19px;font-size:11px;font-weight:800;text-decoration:none;cursor:pointer}.sa-submit{background:linear-gradient(120deg,#7655df,#5940c4);color:#fff}.sa-cancel{background:#f3f1f8;color:#66617d}.sa-current-photo{width:75px;height:75px;object-fit:cover;border-radius:12px;border:1px solid #eee}@media(max-width:650px){.sa-form-page{padding:16px 12px}.sa-form-hero{align-items:flex-start;flex-direction:column;padding:23px}.sa-form{padding:19px}.sa-grid{grid-template-columns:1fr}.sa-field.full{grid-column:auto}}
</style>
<section class="sa-form-page">
<div class="sa-form-hero"><div><h1>✎ Edit Student</h1><p>Update account details and replace the registered face photo.</p></div><a href="<?= h(app_url('admin/students.php')) ?>">← All Students</a></div>
<div class="sa-form-card"><div class="sa-form-head"><h2><?= h($student['first_name'].' '.$student['last_name']) ?></h2><p>Student ID: <?= h($student['user_id']) ?> · Student ID is kept unchanged.</p></div>
<form class="sa-form" method="post" enctype="multipart/form-data" autocomplete="off">
<?php if ($error): ?><div class="sa-error"><?= h($error) ?></div><?php endif; ?>
<input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
<div class="sa-grid">
<div class="sa-field"><label>Student ID</label><input value="<?= h($student['user_id']) ?>" disabled></div>
<div class="sa-field"><label>First Name *</label><input name="first_name" minlength="3" maxlength="15" pattern="[A-Za-z]{3,15}" value="<?= h($first_name) ?>" required></div>
<div class="sa-field"><label>Last Name *</label><input name="last_name" minlength="3" maxlength="9" pattern="[A-Za-z]{3,9}" value="<?= h($last_name) ?>" required></div>
<div class="sa-field"><label>Email Address *</label><input type="email" name="email" maxlength="190" value="<?= h($email) ?>" required></div>
<div class="sa-field full"><label>New Password (optional)</label><input type="password" name="password" minlength="8" maxlength="64" autocomplete="new-password" placeholder="Leave blank to keep current password"><span class="sa-help">If entered, password must be 8-64 characters.</span></div>
<div class="sa-field full"><label>Replace Face Photo (optional)</label>
<?php if (!empty($student['face_photo'])): ?><img class="sa-current-photo" src="<?= h(app_url($student['face_photo'])) ?>" alt="Current face photo"><?php endif; ?>
<input type="file" name="face_photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png"><span class="sa-help">JPG or PNG only, maximum 5 MB. Leave empty to keep the existing photo.</span></div>
</div>
<div class="sa-actions"><button class="sa-submit" type="submit">Save Changes →</button><a class="sa-cancel" href="<?= h(app_url('admin/students.php')) ?>">Cancel</a></div>
</form></div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
