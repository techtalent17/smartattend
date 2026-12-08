
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$pageTitle = 'Add Student';

$error = '';
$user_id = '';
$first_name = '';
$last_name = '';
$email = '';

/* =====================================================
   CSRF SECURITY
===================================================== */

if (empty($_SESSION['sa_student_csrf'])) {
    $_SESSION['sa_student_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['sa_student_csrf'];

/* =====================================================
   FORM PROCESSING
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $uploadedPath = null;

    try {

        /* CSRF */

        if (
            !hash_equals(
                $csrfToken,
                (string)($_POST['csrf_token'] ?? '')
            )
        ) {
            throw new Exception(
                'Security token expired. Please refresh and try again.'
            );
        }

        /* Input */

        $user_id = strtoupper(trim((string)($_POST['user_id'] ?? '')));
        $first_name = trim((string)($_POST['first_name'] ?? ''));
        $last_name = trim((string)($_POST['last_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));

        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        /* Validation */

        if (!preg_match('/^[A-Z0-9_-]{4,20}$/', $user_id)) {
            throw new Exception(
                'Student ID must be 4-20 characters (A-Z, 0-9, _ or -).'
            );
        }

        if (!preg_match('/^[A-Za-z]{3,15}$/', $first_name)) {
            throw new Exception(
                'First name must contain 3-15 English letters.'
            );
        }

        if (!preg_match('/^[A-Za-z]{3,9}$/', $last_name)) {
            throw new Exception(
                'Last name must contain 3-9 English letters.'
            );
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Enter a valid email address.');
        }

        if (strlen($password) < 8 || strlen($password) > 64) {
            throw new Exception('Password must be 8-64 characters.');
        }

        if ($password !== $confirm) {
            throw new Exception('Passwords do not match.');
        }

        /* Duplicate check */

        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE user_id = ? OR email = ?
            LIMIT 1
        ");

        $check->execute([$user_id, $email]);

        if ($check->fetch(PDO::FETCH_ASSOC)) {
            throw new Exception(
                'Student ID or email is already registered.'
            );
        }

        /* Photo validation */

        if (
            !isset($_FILES['face_photo']) ||
            !isset($_FILES['face_photo']['error']) ||
            $_FILES['face_photo']['error'] !== UPLOAD_ERR_OK
        ) {
            throw new Exception(
                'Please upload a JPG or PNG face photo.'
            );
        }

        $photo = $_FILES['face_photo'];

        if (
            !is_uploaded_file($photo['tmp_name']) ||
            $photo['size'] <= 0 ||
            $photo['size'] > 5 * 1024 * 1024
        ) {
            throw new Exception(
                'Photo must be a valid upload up to 5 MB.'
            );
        }

        if (!class_exists('finfo')) {
            throw new Exception(
                'PHP Fileinfo extension is required for photo validation.'
            );
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($photo['tmp_name']);

        $types = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png'
        ];

        if (
            !isset($types[$mime]) ||
            @getimagesize($photo['tmp_name']) === false
        ) {
            throw new Exception(
                'Only valid JPG and PNG images are allowed.'
            );
        }

        /* Upload directory */

        $dir = __DIR__ . '/../uploads/faces';

        if (
            !is_dir($dir) &&
            !mkdir($dir, 0755, true)
        ) {
            throw new Exception(
                'Could not create face upload directory.'
            );
        }

        if (!is_writable($dir)) {
            throw new Exception(
                'Face upload directory is not writable.'
            );
        }

        /* Unique filename based on Student ID */

        $filename = $user_id . '.' . $types[$mime];

        $absolute = $dir . '/' . $filename;

        if (file_exists($absolute)) {
            throw new Exception(
                'A face photo with this Student ID already exists.'
            );
        }

        $databasePath = 'uploads/faces/' . $filename;

        /* Password hash */

        $hash = password_hash($password, PASSWORD_DEFAULT);

        if (!$hash) {
            throw new Exception(
                'Could not secure the password.'
            );
        }

        /* Database transaction + upload */

        $pdo->beginTransaction();

        if (!move_uploaded_file($photo['tmp_name'], $absolute)) {
            throw new Exception(
                'Could not save face photo.'
            );
        }

        $uploadedPath = $absolute;

        $stmt = $pdo->prepare("
            INSERT INTO users (
                user_id,
                first_name,
                last_name,
                email,
                password_hash,
                face_photo,
                role
            )
            VALUES (?, ?, ?, ?, ?, ?, 'user')
        ");

        $stmt->execute([
            $user_id,
            $first_name,
            $last_name,
            $email,
            $hash,
            $databasePath
        ]);

        $pdo->commit();

        /* Success */

        $_SESSION['success'] = 'Student created successfully.';

        redirect('students.php');
        exit;

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($uploadedPath && is_file($uploadedPath)) {
            @unlink($uploadedPath);
        }

        error_log($e->getMessage());

        $error = 'Database error. Student could not be created.';

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($uploadedPath && is_file($uploadedPath)) {
            @unlink($uploadedPath);
        }

        $error = $e->getMessage();
    }
}

require __DIR__ . '/../includes/header.php';
?>

<style>

/* =====================================================
   SMARTATTEND — PREMIUM STUDENT REGISTRATION
   PHP 7.4 Compatible
   Scoped CSS
===================================================== */

.sa-create {
    --sa-primary: #6d50d4;
    --sa-primary-dark: #4930a8;
    --sa-purple: #8b70f2;
    --sa-text: #292744;
    --sa-muted: #9291a5;
    --sa-border: #eceaf5;

    max-width: 1120px;
    margin: 0 auto;
    padding: 26px 22px 48px;
    color: var(--sa-text);
}

.sa-create * {
    box-sizing: border-box;
}

/* HERO */

.sa-create-hero {
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 30px 34px;
    margin-bottom: 23px;
    border-radius: 21px;
    background: linear-gradient(
        120deg,
        #24175f,
        #5940c7 58%,
        #8b70f2
    );
    box-shadow: 0 15px 35px rgba(75,53,169,.18);
}

.sa-create-hero:before,
.sa-create-hero:after {
    content: "";
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
}

.sa-create-hero:before {
    width: 270px;
    height: 270px;
    right: -70px;
    top: -170px;
    background: rgba(255,255,255,.08);
}

.sa-create-hero:after {
    width: 160px;
    height: 160px;
    right: 210px;
    bottom: -125px;
    background: rgba(255,255,255,.06);
}

.sa-hero-content,
.sa-hero-actions {
    position: relative;
    z-index: 2;
}

.sa-hero-content {
    display: flex;
    align-items: center;
    gap: 18px;
}

.sa-hero-icon {
    width: 64px;
    height: 64px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 18px;
    border: 1px solid rgba(255,255,255,.22);
    background: rgba(255,255,255,.14);
    color: #fff;
    font-size: 29px;
    transition: .35s;
}

.sa-create-hero:hover .sa-hero-icon {
    transform: rotate(-8deg) scale(1.07);
}

.sa-hero-content small {
    display: block;
    margin-bottom: 8px;
    color: #d8d0ff;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: 2px;
}

.sa-hero-content h1 {
    margin: 0 0 7px !important;
    color: #fff !important;
    font-size: 28px !important;
    font-weight: 850 !important;
    line-height: 1.2;
}

.sa-hero-content p {
    margin: 0;
    color: #e4deff;
    font-size: 12px;
    line-height: 1.6;
}

.sa-hero-actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.sa-hero-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 11px 15px;
    border-radius: 10px;
    background: #fff;
    color: #5c43c7 !important;
    text-decoration: none !important;
    font-size: 11px;
    font-weight: 850;
    transition: .25s;
}

.sa-hero-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 17px rgba(0,0,0,.16);
}

.sa-hero-btn.secondary {
    color: #fff !important;
    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.28);
}

/* INFO STRIP */

.sa-create-info {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 12px;
    margin-bottom: 22px;
}

.sa-info-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    border: 1px solid var(--sa-border);
    border-radius: 13px;
    background: #fff;
    transition: .25s;
}

.sa-info-item:hover {
    transform: translateY(-3px);
    box-shadow: 0 9px 23px rgba(35,30,83,.07);
}

.sa-info-icon {
    width: 39px;
    height: 39px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border-radius: 11px;
    background: #eeeaff;
    color: var(--sa-primary);
    font-size: 17px;
}

.sa-info-item:nth-child(2) .sa-info-icon {
    background: #e6f8f0;
    color: #159b68;
}

.sa-info-item:nth-child(3) .sa-info-icon {
    background: #fff4e5;
    color: #dc922d;
}

.sa-info-item strong {
    display: block;
    color: #393650;
    font-size: 11px;
    font-weight: 850;
}

.sa-info-item span {
    display: block;
    margin-top: 4px;
    color: var(--sa-muted);
    font-size: 10px;
}

/* MAIN CARD */

.sa-form-card {
    overflow: hidden;
    border: 1px solid var(--sa-border);
    border-radius: 19px;
    background: #fff;
    box-shadow: 0 10px 32px rgba(35,30,83,.055);
}

.sa-card-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 22px 26px;
    border-bottom: 1px solid #efedf6;
    background: linear-gradient(110deg,#fff,#faf9ff);
}

.sa-card-heading h2 {
    margin: 0 0 5px;
    color: #292744;
    font-size: 16px;
    font-weight: 850;
}

.sa-card-heading p {
    margin: 0;
    color: var(--sa-muted);
    font-size: 11px;
}

.sa-required {
    color: #d65a6d;
    font-size: 10px;
    font-weight: 800;
}

/* FORM */

.sa-create-form {
    padding: 27px;
}

.sa-section-title {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 0 0 19px;
}

.sa-section-number {
    width: 31px;
    height: 31px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    background: #eeeaff;
    color: var(--sa-primary);
    font-size: 12px;
    font-weight: 900;
}

.sa-section-title h3 {
    margin: 0;
    color: #393650;
    font-size: 13px;
    font-weight: 850;
}

.sa-section-title p {
    margin: 4px 0 0;
    color: var(--sa-muted);
    font-size: 10px;
}

.sa-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 21px;
}

.sa-field {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.sa-field.full {
    grid-column: 1/-1;
}

.sa-field label {
    color: #393650;
    font-size: 11px;
    font-weight: 850;
}

.sa-field label span {
    color: #d65a6d;
}

.sa-input-wrap {
    position: relative;
}

.sa-input-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #9995b2;
    font-size: 14px;
    pointer-events: none;
    transition: .2s;
}

.sa-field input {
    width: 100%;
    height: 47px;
    padding: 0 14px 0 40px;
    border: 1px solid #e5e3ef;
    border-radius: 10px;
    background: #fbfaff;
    color: #34334d;
    font-size: 12px;
    outline: none;
    transition: border-color .22s, box-shadow .22s, background .22s;
}

.sa-field input:focus {
    border-color: #8061e9;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(128,97,233,.10);
}

.sa-field input:focus + .sa-input-icon {
    color: var(--sa-primary);
}

.sa-field input::placeholder {
    color: #b0adc0;
}

.sa-help {
    color: #9694a8;
    font-size: 10px;
    line-height: 1.5;
}

.sa-field-error {
    color: #c64b5e;
    font-size: 10px;
}

/* PASSWORD */

.sa-password-wrap {
    position: relative;
}

.sa-password-wrap input {
    padding-right: 47px;
}

.sa-password-toggle {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    width: 30px;
    height: 30px;
    display: grid;
    place-items: center;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #8e8aa8;
    cursor: pointer;
    transition: .2s;
}

.sa-password-toggle:hover {
    background: #eeeaff;
    color: var(--sa-primary);
}

.sa-strength {
    height: 5px;
    overflow: hidden;
    margin-top: 2px;
    border-radius: 10px;
    background: #eeeef4;
}

.sa-strength span {
    display: block;
    width: 0;
    height: 100%;
    border-radius: 10px;
    transition: width .25s;
}

.sa-strength-label {
    display: block;
    margin-top: 5px;
    color: var(--sa-muted);
    font-size: 9px;
}

/* PHOTO UPLOAD */

.sa-photo-section {
    margin-top: 28px;
    padding-top: 25px;
    border-top: 1px solid #efedf6;
}

.sa-photo-layout {
    display: grid;
    grid-template-columns: 1fr 180px;
    gap: 22px;
    align-items: center;
}

.sa-dropzone {
    position: relative;
    min-height: 165px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 8px;
    padding: 22px;
    border: 2px dashed #dcd5f3;
    border-radius: 14px;
    background: #fbfaff;
    text-align: center;
    cursor: pointer;
    transition: .25s;
}

.sa-dropzone:hover,
.sa-dropzone.dragging {
    border-color: var(--sa-primary);
    background: #f5f1ff;
    transform: translateY(-2px);
}

.sa-drop-icon {
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    border-radius: 14px;
    background: #eeeaff;
    color: var(--sa-primary);
    font-size: 22px;
    transition: .25s;
}

.sa-dropzone:hover .sa-drop-icon {
    transform: scale(1.1);
}

.sa-dropzone strong {
    color: #403b63;
    font-size: 12px;
    font-weight: 850;
}

.sa-dropzone span {
    color: #9291a5;
    font-size: 10px;
}

.sa-dropzone input {
    display: none;
}

.sa-photo-preview {
    width: 150px;
    height: 150px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 5px solid #f0edfa;
    border-radius: 20px;
    background: #f7f5fc;
    color: #aaa5bd;
    font-size: 40px;
    transition: .25s;
}

.sa-photo-preview:hover {
    border-color: #d8cdfa;
    transform: scale(1.025);
}

.sa-photo-preview img {
    display: none;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.sa-photo-caption {
    margin-top: 9px;
    color: #9291a5;
    text-align: center;
    font-size: 10px;
}

/* ERROR */

.sa-error {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 13px 15px;
    margin-bottom: 23px;
    border: 1px solid #ffd6dc;
    border-radius: 10px;
    background: #fff2f3;
    color: #b6384e;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.6;
    animation: sa-shake .35s ease;
}

@keyframes sa-shake {
    0%,100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
}

/* BUTTONS */

.sa-form-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 28px;
    padding-top: 22px;
    border-top: 1px solid #efedf6;
}

.sa-action-left {
    color: #9291a5;
    font-size: 10px;
}

.sa-action-buttons {
    display: flex;
    gap: 10px;
}

.sa-submit,
.sa-cancel {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 43px;
    padding: 0 19px;
    border: 0;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 850;
    text-decoration: none !important;
    cursor: pointer;
    transition: .25s;
}

.sa-submit {
    background: linear-gradient(120deg,#7655df,#5940c4);
    color: #fff;
    box-shadow: 0 7px 17px rgba(109,80,212,.20);
}

.sa-submit:hover {
    transform: translateY(-3px);
    box-shadow: 0 11px 22px rgba(109,80,212,.28);
}

.sa-submit:active {
    transform: scale(.97);
}

.sa-submit:disabled {
    opacity: .65;
    cursor: not-allowed;
    transform: none;
}

.sa-cancel {
    background: #f3f1f8;
    color: #66617d;
}

.sa-cancel:hover {
    background: #e9e5f3;
    transform: translateY(-2px);
}

/* FOOTER NOTE */

.sa-security-note {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 17px;
    margin-top: 17px;
    border: 1px solid #e6f0e9;
    border-radius: 11px;
    background: #f5fbf7;
    color: #4e8164;
    font-size: 10px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media(max-width:850px) {
    .sa-create-info {
        grid-template-columns: 1fr;
    }

    .sa-photo-layout {
        grid-template-columns: 1fr 150px;
    }
}

@media(max-width:650px) {

    .sa-create {
        padding: 16px 12px 30px;
    }

    .sa-create-hero {
        align-items: flex-start;
        flex-direction: column;
        padding: 23px 19px;
    }

    .sa-hero-content {
        align-items: flex-start;
        gap: 13px;
    }

    .sa-hero-icon {
        width: 49px;
        height: 49px;
        border-radius: 13px;
        font-size: 22px;
    }

    .sa-hero-content h1 {
        font-size: 22px !important;
    }

    .sa-hero-content p {
        font-size: 11px;
    }

    .sa-hero-actions {
        width: 100%;
    }

    .sa-hero-btn {
        flex: 1;
    }

    .sa-card-heading {
        padding: 18px;
    }

    .sa-create-form {
        padding: 19px;
    }

    .sa-grid {
        grid-template-columns: 1fr;
        gap: 17px;
    }

    .sa-field.full {
        grid-column: auto;
    }

    .sa-photo-layout {
        grid-template-columns: 1fr;
    }

    .sa-photo-preview {
        width: 135px;
        height: 135px;
    }

    .sa-form-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .sa-action-buttons {
        width: 100%;
    }

    .sa-submit,
    .sa-cancel {
        flex: 1;
    }
}

@media(prefers-reduced-motion:reduce) {
    .sa-create *,
    .sa-create *:before,
    .sa-create *:after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
    }
}

</style>

<section class="sa-create">

    <!-- HERO -->
    <div class="sa-create-hero">

        <div class="sa-hero-content">

            <div class="sa-hero-icon">🎓</div>

            <div>
                <small>SMART ATTEND · STUDENT MANAGEMENT</small>

                <h1>Add New Student</h1>

                <p>
                    Create student login credentials and register a face profile.
                </p>
            </div>

        </div>

        <div class="sa-hero-actions">

            <a class="sa-hero-btn secondary"
               href="<?= h(app_url('admin/dashboard.php')) ?>">
                ← Dashboard
            </a>

            <a class="sa-hero-btn"
               href="<?= h(app_url('admin/students.php')) ?>">
                ☷ All Students
            </a>

        </div>

    </div>

    <!-- INFO -->
    <div class="sa-create-info">

        <div class="sa-info-item">
            <div class="sa-info-icon">👤</div>
            <div>
                <strong>Student Account</strong>
                <span>Create unique login credentials</span>
            </div>
        </div>

        <div class="sa-info-item">
            <div class="sa-info-icon">🔐</div>
            <div>
                <strong>Secure Password</strong>
                <span>Password is securely hashed</span>
            </div>
        </div>

        <div class="sa-info-item">
            <div class="sa-info-icon">📷</div>
            <div>
                <strong>Face Registration</strong>
                <span>Upload a clear student face photo</span>
            </div>
        </div>

    </div>

    <!-- FORM CARD -->
    <div class="sa-form-card">

        <div class="sa-card-heading">

            <div>
                <h2>Student Information</h2>
                <p>Enter the student's details to create a new account.</p>
            </div>

            <span class="sa-required">* Required Fields</span>

        </div>

        <form
            class="sa-create-form"
            method="post"
            enctype="multipart/form-data"
            autocomplete="off"
            id="saStudentForm"
        >

            <?php if ($error !== ''): ?>

                <div class="sa-error">
                    <span>⚠</span>
                    <span><?= h($error) ?></span>
                </div>

            <?php endif; ?>

            <input
                type="hidden"
                name="csrf_token"
                value="<?= h($csrfToken) ?>"
            >

            <!-- SECTION 1 -->
            <div class="sa-section-title">

                <div class="sa-section-number">01</div>

                <div>
                    <h3>Personal Information</h3>
                    <p>Basic student identity and contact details</p>
                </div>

            </div>

            <div class="sa-grid">

                <!-- STUDENT ID -->
                <div class="sa-field">

                    <label for="saUserId">
                        Student ID <span>*</span>
                    </label>

                    <div class="sa-input-wrap">

                        <span class="sa-input-icon">🆔</span>

                        <input
                            type="text"
                            id="saUserId"
                            name="user_id"
                            minlength="4"
                            maxlength="20"
                            pattern="[A-Za-z0-9_-]{4,20}"
                            value="<?= h($user_id) ?>"
                            placeholder="Example: SA2026001"
                            style="text-transform:uppercase"
                            required
                        >

                    </div>

                    <span class="sa-help">
                        4-20 characters. Letters, numbers, underscore or hyphen.
                    </span>

                </div>

                <!-- EMAIL -->
                <div class="sa-field">

                    <label for="saEmail">
                        Email Address <span>*</span>
                    </label>

                    <div class="sa-input-wrap">

                        <span class="sa-input-icon">✉</span>

                        <input
                            type="email"
                            id="saEmail"
                            name="email"
                            maxlength="190"
                            value="<?= h($email) ?>"
                            placeholder="student@example.com"
                            required
                        >

                    </div>

                    <span class="sa-help">
                        A unique email address is required.
                    </span>

                </div>

                <!-- FIRST NAME -->
                <div class="sa-field">

                    <label for="saFirstName">
                        First Name <span>*</span>
                    </label>

                    <div class="sa-input-wrap">

                        <span class="sa-input-icon">👤</span>

                        <input
                            type="text"
                            id="saFirstName"
                            name="first_name"
                            minlength="3"
                            maxlength="15"
                            pattern="[A-Za-z]{3,15}"
                            value="<?= h($first_name) ?>"
                            placeholder="Enter first name"
                            required
                        >

                    </div>

                    <span class="sa-help">
                        3-15 English letters.
                    </span>

                </div>

                <!-- LAST NAME -->
                <div class="sa-field">

                    <label for="saLastName">
                        Last Name <span>*</span>
                    </label>

                    <div class="sa-input-wrap">

                        <span class="sa-input-icon">👤</span>

                        <input
                            type="text"
                            id="saLastName"
                            name="last_name"
                            minlength="3"
                            maxlength="9"
                            pattern="[A-Za-z]{3,9}"
                            value="<?= h($last_name) ?>"
                            placeholder="Enter last name"
                            required
                        >

                    </div>

                    <span class="sa-help">
                        3-9 English letters.
                    </span>

                </div>

            </div>

            <!-- SECTION 2 -->
            <div class="sa-section-title"
                 style="margin-top:29px">

                <div class="sa-section-number">02</div>

                <div>
                    <h3>Login Security</h3>
                    <p>Create secure student login credentials</p>
                </div>

            </div>

            <div class="sa-grid">

                <!-- PASSWORD -->
                <div class="sa-field">

                    <label for="saPassword">
                        Password <span>*</span>
                    </label>

                    <div class="sa-password-wrap">

                        <input
                            type="password"
                            id="saPassword"
                            name="password"
                            minlength="8"
                            maxlength="64"
                            autocomplete="new-password"
                            placeholder="Create a strong password"
                            required
                        >

                        <button
                            type="button"
                            class="sa-password-toggle"
                            data-target="saPassword"
                            aria-label="Show password"
                        >
                            ◉
                        </button>

                    </div>

                    <div class="sa-strength">
                        <span id="saStrengthBar"></span>
                    </div>

                    <span class="sa-strength-label"
                          id="saStrengthText">
                        Minimum 8 characters.
                    </span>

                </div>

                <!-- CONFIRM -->
                <div class="sa-field">

                    <label for="saConfirm">
                        Confirm Password <span>*</span>
                    </label>

                    <div class="sa-password-wrap">

                        <input
                            type="password"
                            id="saConfirm"
                            name="confirm_password"
                            minlength="8"
                            maxlength="64"
                            autocomplete="new-password"
                            placeholder="Re-enter password"
                            required
                        >

                        <button
                            type="button"
                            class="sa-password-toggle"
                            data-target="saConfirm"
                            aria-label="Show confirm password"
                        >
                            ◉
                        </button>

                    </div>

                    <span class="sa-strength-label"
                          id="saMatchText">
                        Enter the password again.
                    </span>

                </div>

            </div>

            <!-- SECTION 3 -->
            <div class="sa-photo-section">

                <div class="sa-section-title">

                    <div class="sa-section-number">03</div>

                    <div>
                        <h3>Face Profile Registration</h3>
                        <p>Upload a clear front-facing student photo</p>
                    </div>

                </div>

                <div class="sa-photo-layout">

                    <label class="sa-dropzone" id="saDropzone">

                        <div class="sa-drop-icon">📸</div>

                        <strong id="saPhotoTitle">
                            Click to upload or drag & drop
                        </strong>

                        <span id="saPhotoInfo">
                            JPG or PNG · Maximum 5 MB
                        </span>

                        <span>
                            Use a clear front-facing photo.
                        </span>

                        <input
                            type="file"
                            name="face_photo"
                            id="saFacePhoto"
                            accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                            required
                        >

                    </label>

                    <div>

                        <div class="sa-photo-preview" id="saPhotoPreview">

                            <span id="saPhotoPlaceholder">👤</span>

                            <img
                                id="saPreviewImage"
                                src=""
                                alt="Student face preview"
                            >

                        </div>

                        <div class="sa-photo-caption">
                            Face Photo Preview
                        </div>

                    </div>

                </div>

            </div>

            <!-- ACTIONS -->
            <div class="sa-form-actions">

                <div class="sa-action-left">
                    🔒 Your student information is securely processed.
                </div>

                <div class="sa-action-buttons">

                    <a
                        class="sa-cancel"
                        href="<?= h(app_url('admin/students.php')) ?>"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="sa-submit"
                        id="saSubmitButton"
                    >
                        Create Student <span>→</span>
                    </button>

                </div>

            </div>

            <div class="sa-security-note">
                <span>🛡️</span>
                <span>
                    Student passwords are stored using secure password hashing.
                    Face photos are validated before being saved.
                </span>
            </div>

        </form>

    </div>

</section>

<script>
(function () {

    'use strict';

    const form = document.getElementById('saStudentForm');

    if (!form) {
        return;
    }

    /* =================================================
       STUDENT ID AUTO UPPERCASE
    ================================================= */

    const userId = document.getElementById('saUserId');

    userId.addEventListener('input', function () {
        this.value = this.value.toUpperCase();
    });

    /* =================================================
       PASSWORD SHOW / HIDE
    ================================================= */

    document.querySelectorAll('.sa-password-toggle').forEach(function (button) {

        button.addEventListener('click', function () {

            const target = document.getElementById(
                this.getAttribute('data-target')
            );

            if (!target) {
                return;
            }

            target.type = target.type === 'password'
                ? 'text'
                : 'password';

            this.textContent = target.type === 'password'
                ? '◉'
                : '◎';

        });

    });

    /* =================================================
       PASSWORD STRENGTH
    ================================================= */

    const password = document.getElementById('saPassword');
    const confirm = document.getElementById('saConfirm');

    const strengthBar = document.getElementById('saStrengthBar');
    const strengthText = document.getElementById('saStrengthText');
    const matchText = document.getElementById('saMatchText');

    function updateStrength() {

        const value = password.value;
        let score = 0;

        if (value.length >= 8) score++;
        if (/[A-Z]/.test(value)) score++;
        if (/[a-z]/.test(value)) score++;
        if (/[0-9]/.test(value)) score++;
        if (/[^A-Za-z0-9]/.test(value)) score++;

        const widths = ['0%', '20%', '40%', '60%', '80%', '100%'];

        strengthBar.style.width = widths[score];

        if (value.length === 0) {
            strengthText.textContent = 'Minimum 8 characters.';
        } else if (score <= 2) {
            strengthText.textContent = 'Weak password';
            strengthText.style.color = '#d65a6d';
            strengthBar.style.background = '#e66b7c';
        } else if (score <= 3) {
            strengthText.textContent = 'Medium password';
            strengthText.style.color = '#d18b30';
            strengthBar.style.background = '#e7a43f';
        } else {
            strengthText.textContent = 'Strong password';
            strengthText.style.color = '#159b68';
            strengthBar.style.background = '#20b47b';
        }

        if (score === 0) {
            strengthBar.style.background = 'transparent';
        }

    }

    password.addEventListener('input', function () {
        updateStrength();
        updateMatch();
    });

    /* =================================================
       CONFIRM PASSWORD
    ================================================= */

    function updateMatch() {

        if (!confirm.value) {
            matchText.textContent = 'Enter the password again.';
            matchText.style.color = '#9291a5';
            confirm.setCustomValidity('');
            return;
        }

        if (password.value === confirm.value) {
            matchText.textContent = '✓ Passwords match';
            matchText.style.color = '#159b68';
            confirm.setCustomValidity('');
        } else {
            matchText.textContent = '✕ Passwords do not match';
            matchText.style.color = '#d65a6d';
            confirm.setCustomValidity('Passwords do not match.');
        }

    }

    confirm.addEventListener('input', updateMatch);

    /* =================================================
       PHOTO PREVIEW
    ================================================= */

    const photoInput = document.getElementById('saFacePhoto');
    const previewImage = document.getElementById('saPreviewImage');
    const placeholder = document.getElementById('saPhotoPlaceholder');
    const photoTitle = document.getElementById('saPhotoTitle');
    const photoInfo = document.getElementById('saPhotoInfo');
    const dropzone = document.getElementById('saDropzone');

    let previewUrl = null;

    function clearPreview() {

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        previewImage.src = '';
        previewImage.style.display = 'none';
        placeholder.style.display = 'block';

        photoTitle.textContent = 'Click to upload or drag & drop';
        photoInfo.textContent = 'JPG or PNG · Maximum 5 MB';

    }

    function showPhoto(file) {

        const allowedTypes = ['image/jpeg', 'image/png'];

        if (!file) {
            clearPreview();
            return false;
        }

        if (allowedTypes.indexOf(file.type) === -1) {

            alert('Only JPG and PNG images are allowed.');

            photoInput.value = '';
            clearPreview();

            return false;
        }

        if (file.size <= 0 || file.size > 5 * 1024 * 1024) {

            alert('Photo must be up to 5 MB.');

            photoInput.value = '';
            clearPreview();

            return false;
        }

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = URL.createObjectURL(file);

        previewImage.src = previewUrl;
        previewImage.style.display = 'block';

        placeholder.style.display = 'none';

        photoTitle.textContent = file.name;

        photoInfo.textContent =
            (file.size / 1024 / 1024).toFixed(2) + ' MB · Selected';

        return true;

    }

    photoInput.addEventListener('change', function () {
        showPhoto(this.files[0]);
    });

    /* =================================================
       DRAG AND DROP
    ================================================= */

    ['dragenter', 'dragover'].forEach(function (eventName) {

        dropzone.addEventListener(eventName, function (event) {

            event.preventDefault();
            event.stopPropagation();

            dropzone.classList.add('dragging');

        });

    });

    ['dragleave', 'drop'].forEach(function (eventName) {

        dropzone.addEventListener(eventName, function (event) {

            event.preventDefault();
            event.stopPropagation();

            dropzone.classList.remove('dragging');

        });

    });

    dropzone.addEventListener('drop', function (event) {

        const files = event.dataTransfer.files;

        if (!files || !files.length) {
            return;
        }

        try {

            const transfer = new DataTransfer();

            transfer.items.add(files[0]);

            photoInput.files = transfer.files;

            showPhoto(files[0]);

        } catch (error) {

            alert('Please use the upload button to select your photo.');

        }

    });

    /* =================================================
       FORM SUBMIT
    ================================================= */

    let submitting = false;

    form.addEventListener('submit', function (event) {

        if (submitting) {
            event.preventDefault();
            return;
        }

        updateMatch();

        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
            return;
        }

        if (!photoInput.files.length) {

            event.preventDefault();

            alert('Please upload a student face photo.');

            return;
        }

        if (password.value !== confirm.value) {

            event.preventDefault();

            alert('Passwords do not match.');

            confirm.focus();

            return;
        }

        submitting = true;

        const button = document.getElementById('saSubmitButton');

        button.disabled = true;
        button.innerHTML = 'Creating Student...';

    });

})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
