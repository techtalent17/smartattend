<?php
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';

$pageTitle = 'Create account';

$errors = [];

$values = [
    'user_id'    => '',
    'first_name' => '',
    'last_name'  => '',
    'email'      => ''
];

$password = '';
$confirm = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($values as $key => $v) {
        $values[$key] = trim($_POST[$key] ?? '');
    }

    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');

    /*
    |--------------------------------------------------------------------------
    | Normalize User ID
    |--------------------------------------------------------------------------
    */
    $userId = strtoupper($values['user_id']);

    /*
    |--------------------------------------------------------------------------
    | Server-side validation
    |--------------------------------------------------------------------------
    */

    // User ID: 4-20, A-Z, 0-9, underscore, hyphen
    if (!preg_match('/^[A-Z0-9_-]{4,20}$/', $userId)) {
        $errors[] = 'User ID must be 4–20 characters using A-Z, 0-9, underscore (_) or hyphen (-).';
    }


    // First name: 2-15 English letters
    if (!preg_match('/^[\p{Bengali}A-Za-z\s-]{2,30}$/u', $values['first_name'])) {
    $errors[] = 'First name must contain 2-30 Bengali or English letters.';
}

    // Last name: 2-9 English letters
    if (!preg_match('/^[\p{Bengali}A-Za-z\s-]{2,30}$/u', $values['last_name'])) {
    $errors[] = 'Last name must contain 2-30 Bengali or English letters.';
}

    // Email
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    /*
    |--------------------------------------------------------------------------
    | Password validation
    |--------------------------------------------------------------------------
    */

    if (strlen($password) < 8) {
        $errors[] = 'Password must contain at least 8 characters.';
    }

    if (strlen($password) > 64) {
        $errors[] = 'Password must not exceed 64 characters.';
    }

    // Recommended password requirements
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter.';
    }

    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter.';
    }

    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number.';
    }

    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one special character.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Password confirmation does not match.';
    }

    /*
    |--------------------------------------------------------------------------
    | Face photo validation
    |--------------------------------------------------------------------------
    */

    if (
        !isset($_FILES['face_photo']) ||
        $_FILES['face_photo']['error'] !== UPLOAD_ERR_OK
    ) {
        $errors[] = 'Please select your face photo.';
    }

    $types = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png'
    ];

    $mime = null;
    $size = 0;

    if (!$errors) {

        $tmp  = $_FILES['face_photo']['tmp_name'];
        $size = (int)$_FILES['face_photo']['size'];

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);

        if (
            !isset($types[$mime]) ||
            $size < 1 ||
            $size > 5 * 1024 * 1024 ||
            !@getimagesize($tmp)
        ) {
            $errors[] =
                'Face photo must be a valid JPG or PNG image up to 5 MB.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Check duplicate User ID / Email
    |--------------------------------------------------------------------------
    */

    if (!$errors) {

        $check = $pdo->prepare(
            'SELECT id FROM users WHERE user_id = ? OR email = ? LIMIT 1'
        );

        $check->execute([
            $userId,
            $values['email']
        ]);

        if ($check->fetch()) {
            $errors[] = 'User ID or email is already registered.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Create account
    |--------------------------------------------------------------------------
    */

    if (!$errors) {

        $faceDir = __DIR__ . '/uploads/faces';

        if (!is_dir($faceDir)) {
            mkdir($faceDir, 0755, true);
        }

        $ext = $types[$mime];

        $filename = $userId . '.' . $ext;

        $destination = $faceDir . '/' . $filename;

        if (!move_uploaded_file(
            $_FILES['face_photo']['tmp_name'],
            $destination
        )) {

            $errors[] =
                'Could not save face photo. Check uploads/faces permissions.';

        } else {

            try {

                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (
                        user_id,
                        first_name,
                        last_name,
                        email,
                        password_hash,
                        face_photo,
                        role
                    )
                    VALUES (?, ?, ?, ?, ?, ?, 'user')"
                );

                $stmt->execute([
                    $userId,
                    $values['first_name'],
                    $values['last_name'],
                    $values['email'],
                    $passwordHash,
                    $filename
                ]);

                session_regenerate_id(true);

                $_SESSION['auth_user'] = [
                    'id'         => (int)$pdo->lastInsertId(),
                    'user_id'    => $userId,
                    'first_name' => $values['first_name'],
                    'last_name'  => $values['last_name'],
                    'role'       => 'user'
                ];

                redirect('user/dashboard.php');

            } catch (PDOException $e) {

                if (is_file($destination)) {
                    unlink($destination);
                }

                $errors[] =
                    'Registration could not be completed. Check if User ID or email is already used.';
            }
        }
    }
}

require __DIR__.'/includes/header.php';
?>

<style>
/* =========================================================
   SMART ATTEND | PREMIUM ACCOUNT REGISTRATION
   Self-contained page styling. Form IDs and PHP workflow
   are preserved for the existing validation and backend.
========================================================= */
.register-page {
    --reg-ink: #f4f7ff;
    --reg-muted: #9aabc2;
    --reg-line: rgba(148,163,184,.19);
    --reg-cyan: #38bdf8;
    --reg-violet: #a78bfa;
    width: min(1080px, calc(100% - 32px));
    margin: 34px auto 58px;
    color: var(--reg-ink);
    position: relative;
    isolation: isolate;
}
.register-page::before,
.register-page::after {
    content: "";
    position: absolute;
    z-index: -1;
    width: 300px;
    height: 300px;
    border-radius: 50%;
    filter: blur(90px);
    opacity: .15;
    pointer-events: none;
    animation: regGlow 11s ease-in-out infinite alternate;
}
.register-page::before { left: -7%; top: 5%; background: #0ea5e9; }
.register-page::after { right: -5%; bottom: 3%; background: #8b5cf6; animation-delay: -5s; }

.register-card {
    position: relative;
    overflow: hidden;
    padding: clamp(24px, 4vw, 48px);
    border: 1px solid var(--reg-line);
    border-radius: 28px;
    background:
        radial-gradient(circle at 5% 0%, rgba(56,189,248,.12), transparent 31%),
        radial-gradient(circle at 100% 100%, rgba(167,139,250,.12), transparent 32%),
        linear-gradient(140deg, rgba(11,25,44,.98), rgba(7,16,30,.98));
    box-shadow: 0 26px 80px rgba(0,0,0,.32), inset 0 1px 0 rgba(255,255,255,.055);
    animation: regEnter .65s cubic-bezier(.2,.75,.25,1) both;
}
.register-card::after {
    content: "";
    position: absolute;
    inset: 0;
    pointer-events: none;
    background: linear-gradient(115deg, transparent 20%, rgba(255,255,255,.035) 48%, transparent 72%);
    transform: translateX(-100%);
    animation: regShimmer 9s ease-in-out 1s infinite;
}
.register-heading { position: relative; z-index: 1; max-width: 700px; margin-bottom: 30px; }
.register-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 8px 13px;
    margin-bottom: 17px;
    border: 1px solid rgba(56,189,248,.25);
    border-radius: 999px;
    background: rgba(14,165,233,.08);
    color: #bceaff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .16em;
}
.register-eyebrow::before {
    content: "";
    width: 7px; height: 7px; border-radius: 50%;
    background: #34d399;
    box-shadow: 0 0 0 4px rgba(52,211,153,.12), 0 0 14px rgba(52,211,153,.8);
}
.register-heading h2 {
    margin: 0;
    color: #f8fbff;
    font-size: clamp(28px, 4vw, 42px);
    font-weight: 850;
    letter-spacing: -.045em;
    line-height: 1.12;
}
.register-heading h2 span {
    background: linear-gradient(100deg, #67d5ff, #a78bfa 70%, #d8b4fe);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}
.register-heading p {
    max-width: 650px;
    margin: 13px 0 0;
    color: var(--reg-muted);
    font-size: 14px;
    line-height: 1.75;
}
.register-security {
    display: flex;
    flex-wrap: wrap;
    gap: 9px 18px;
    margin-top: 19px;
    color: #91a6bf;
    font-size: 11px;
}
.register-security span { display: inline-flex; align-items: center; gap: 7px; }
.register-security i {
    width: 6px; height: 6px; border-radius: 50%;
    background: var(--reg-cyan);
    box-shadow: 0 0 10px rgba(56,189,248,.7);
}
.register-error {
    position: relative;
    z-index: 2;
    margin: 0 0 10px;
    padding: 12px 15px;
    border: 1px solid rgba(248,113,113,.3);
    border-radius: 12px;
    background: rgba(127,29,29,.2);
    color: #fecaca;
    font-size: 13px;
}
.register-form {
    position: relative;
    z-index: 1;
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 19px 22px;
}
.register-field { position: relative; min-width: 0; }
.register-field.full-width { grid-column: 1 / -1; }
.register-field > label {
    display: block;
    margin-bottom: 8px;
    color: #e5eefb;
    font-size: 12px;
    font-weight: 750;
    letter-spacing: .025em;
}
.register-field input[type="text"],
.register-field input[type="email"],
.register-field input[type="password"] {
    display: block;
    width: 100%;
    min-height: 48px;
    box-sizing: border-box;
    padding: 12px 14px;
    border: 1px solid rgba(148,163,184,.24);
    border-radius: 12px;
    outline: none;
    background: rgba(3,11,23,.62);
    color: #f8fbff;
    font: inherit;
    font-size: 14px;
    transition: border-color .22s ease, box-shadow .22s ease, background .22s ease, transform .22s ease;
}
.register-field input::placeholder { color: #6f829b; opacity: 1; }
.register-field input:hover { border-color: rgba(125,211,252,.42); }
.register-field input:focus {
    border-color: rgba(56,189,248,.8);
    background: rgba(5,17,33,.9);
    box-shadow: 0 0 0 4px rgba(56,189,248,.11), 0 8px 22px rgba(0,0,0,.12);
}
.register-field input.valid { border-color: rgba(52,211,153,.7); }
.register-field input.invalid { border-color: rgba(248,113,113,.85); box-shadow: 0 0 0 3px rgba(248,113,113,.08); }
.field-help { display: block; margin-top: 7px; color: #8498b2; font-size: 11px; line-height: 1.55; }
.field-error { display: block; min-height: 0; margin-top: 5px; color: #fca5a5; font-size: 11px; line-height: 1.45; }
.input-counter { position: relative; }
.input-counter input { padding-right: 65px !important; }
.input-counter > span {
    position: absolute; right: 13px; top: 50%;
    transform: translateY(-50%); color: #8194ac; font-size: 11px;
    font-variant-numeric: tabular-nums;
}
.password-box { position: relative; }
.password-box input { padding-right: 52px !important; }
.password-toggle {
    position: absolute; right: 7px; top: 50%; transform: translateY(-50%);
    display: grid; width: 36px; height: 36px; place-items: center;
    border: 0; border-radius: 9px; background: transparent;
    color: #a9bdd4; cursor: pointer; font-size: 16px;
    transition: background .2s ease, color .2s ease;
}
.password-toggle:hover { background: rgba(56,189,248,.1); color: #7dd3fc; }
.password-toggle:focus-visible { outline: 2px solid var(--reg-cyan); outline-offset: 2px; }
.password-strength { margin-top: 10px; }
.strength-track {
    width: 100%; height: 5px; overflow: hidden;
    border-radius: 20px; background: rgba(148,163,184,.17);
}
.strength-fill {
    display: block; width: 0%; height: 100%; border-radius: inherit;
    background: linear-gradient(90deg, #f87171, #fbbf24, #34d399, #38bdf8);
    transition: width .3s ease;
}
.strength-label { display: block; margin-top: 6px; color: #91a5bd; font-size: 11px; }
.password-rules {
    display: grid; grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 5px 12px; margin-top: 12px; color: #8296af;
    font-size: 11px; line-height: 1.6;
}
.password-rule { transition: color .2s ease; }
.password-rule span { display: inline-block; width: 17px; color: #73869d; }
.password-rule.valid { color: #6ee7b7; }
.password-rule.valid span { color: #34d399; }
.confirm-status { display: block; margin-top: 6px; color: #6ee7b7; font-size: 11px; }
.face-upload {
    grid-column: 1 / -1;
    padding: 18px;
    border: 1px dashed rgba(125,211,252,.34);
    border-radius: 16px;
    background: linear-gradient(120deg, rgba(56,189,248,.055), rgba(167,139,250,.055));
    transition: border-color .25s ease, background .25s ease, transform .25s ease;
}
.face-upload:hover {
    border-color: rgba(125,211,252,.72);
    background: linear-gradient(120deg, rgba(56,189,248,.09), rgba(167,139,250,.09));
    transform: translateY(-2px);
}
.face-upload input[type="file"] {
    display: block; width: 100%; margin-top: 12px;
    color: #b7c8dc; font-size: 12px;
}
.face-upload input[type="file"]::file-selector-button {
    margin-right: 12px; padding: 9px 13px;
    border: 1px solid rgba(125,211,252,.28); border-radius: 9px;
    background: rgba(56,189,248,.1); color: #c8efff;
    font: inherit; font-weight: 700; cursor: pointer;
    transition: background .2s ease;
}
.face-upload input[type="file"]::file-selector-button:hover { background: rgba(56,189,248,.2); }
.face-upload-preview {
    display: none; align-items: center; gap: 13px; margin-top: 14px;
    padding: 10px; border: 1px solid rgba(148,163,184,.15);
    border-radius: 12px; background: rgba(2,8,18,.4);
}
.face-upload-preview.visible { display: flex; }
.face-upload-preview img {
    width: 54px; height: 54px; object-fit: cover;
    border-radius: 10px; border: 1px solid rgba(125,211,252,.3);
}
.face-upload-preview span { color: #b8c9dc; font-size: 11px; overflow-wrap: anywhere; }
.register-submit-wrap { grid-column: 1 / -1; margin-top: 2px; }
.register-button {
    position: relative; overflow: hidden;
    display: inline-flex; width: 100%; min-height: 52px;
    align-items: center; justify-content: center; gap: 10px;
    padding: 13px 18px; border: 1px solid rgba(255,255,255,.12);
    border-radius: 13px;
    background: linear-gradient(105deg, #0ea5e9, #6366f1 58%, #8b5cf6);
    box-shadow: 0 12px 28px rgba(59,130,246,.24);
    color: #fff; font-size: 14px; font-weight: 800;
    cursor: pointer;
    transition: transform .24s ease, box-shadow .24s ease, filter .24s ease;
}
.register-button::before {
    content: ""; position: absolute; inset: 0;
    background: linear-gradient(110deg, transparent 25%, rgba(255,255,255,.2), transparent 70%);
    transform: translateX(-120%); transition: transform .65s ease;
}
.register-button:hover {
    transform: translateY(-3px); filter: brightness(1.08);
    box-shadow: 0 17px 34px rgba(59,130,246,.34);
}
.register-button:hover::before { transform: translateX(120%); }
.register-button:active { transform: translateY(-1px) scale(.995); }
.register-button:disabled { opacity: .58; cursor: wait; transform: none; box-shadow: none; }
.register-button:focus-visible { outline: 3px solid rgba(125,211,252,.65); outline-offset: 4px; }
.register-login {
    position: relative; z-index: 1; margin: 22px 0 0;
    color: #93a7bf; font-size: 12px; text-align: center;
}
.register-login a { color: #7dd3fc; font-weight: 750; text-decoration: none; }
.register-login a:hover { color: #c4b5fd; text-decoration: underline; }
@keyframes regEnter { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
@keyframes regGlow { from { transform: translate3d(0,0,0) scale(.92); } to { transform: translate3d(20px,-18px,0) scale(1.1); } }
@keyframes regShimmer { 0%,58% { transform: translateX(-100%); } 88%,100% { transform: translateX(100%); } }
@media (max-width: 680px) {
    .register-page { width: min(100% - 20px, 1080px); margin: 16px auto 34px; }
    .register-card { padding: 23px 17px; border-radius: 21px; }
    .register-form { grid-template-columns: 1fr; gap: 16px; }
    .register-field.full-width, .face-upload, .register-submit-wrap { grid-column: auto; }
    .register-heading { margin-bottom: 24px; }
    .register-heading p { font-size: 13px; }
    .password-rules { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 390px) {
    .password-rules { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) {
    .register-page *, .register-page *::before, .register-page *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}
</style>

<main class="register-page">
<section class="register-card">

    <header class="register-heading">
        <div class="register-eyebrow">SMART ATTEND · NEW ACCOUNT</div>
        <h2>Create your <span>Smart Attend</span> profile</h2>
        <p>
            Set up your student account with your personal details and a clear face photo.
            Your profile will be ready for secure attendance verification.
        </p>
        <div class="register-security" aria-label="Account setup features">
            <span><i></i> Secure account</span>
            <span><i></i> Face profile</span>
            <span><i></i> Quick registration</span>
        </div>
    </header>

    <?php foreach ($errors as $error): ?>
        <div class="alert error register-error">
            <?= h($error) ?>
        </div>
    <?php endforeach; ?>

    <form
        method="post"
        enctype="multipart/form-data"
        class="register-form"
        id="registerForm"
        novalidate
    >

        <div class="register-field">
            <label for="user_id">User ID</label>
            <div class="input-counter">
                <input
                    type="text"
                    id="user_id"
                    name="user_id"
                    required
                    minlength="4"
                    maxlength="20"
                    pattern="[A-Za-z0-9_-]{4,20}"
                    value="<?= h($values['user_id']) ?>"
                    placeholder="e.g. STU1001"
                    autocomplete="username"
                >
                <span id="userIdCounter">0/20</span>
            </div>
            <small class="field-help">4–20 characters: A-Z, 0-9, underscore (_) or hyphen (-)</small>
            <small class="field-error" id="userIdError"></small>
        </div>

        <div class="register-field">
            <label for="first_name">First name</label>
            <input
                type="text"
                id="first_name"
                name="first_name"
                required
                minlength="2"
                maxlength="30"
                value="<?= h($values['first_name']) ?>"
                placeholder="First name / প্রথম নাম"
                autocomplete="given-name"
            >
            <small class="field-help">2–30 Bengali or English letters</small>
            <small class="field-error" id="firstNameError"></small>
        </div>

        <div class="register-field">
            <label for="last_name">Last name</label>
            <input
                type="text"
                id="last_name"
                name="last_name"
                required
                minlength="2"
                maxlength="30"
                value="<?= h($values['last_name']) ?>"
                placeholder="Last name / শেষ নাম"
                autocomplete="family-name"
            >
            <small class="field-help">2–30 Bengali or English letters</small>
            <small class="field-error" id="lastNameError"></small>
        </div>

        <div class="register-field">
            <label for="email">Email</label>
            <input
                type="email"
                id="email"
                name="email"
                required
                value="<?= h($values['email']) ?>"
                placeholder="you@example.com"
                autocomplete="email"
            >
            <small class="field-error" id="emailError"></small>
        </div>

        <div class="register-field">
            <label for="password">Password</label>
            <div class="password-box">
                <input
                    type="password"
                    id="password"
                    name="password"
                    required
                    minlength="8"
                    maxlength="64"
                    autocomplete="new-password"
                    placeholder="Create a strong password"
                >
                <button type="button" class="password-toggle" data-target="password" aria-label="Show password">👁</button>
            </div>
            <div class="password-strength">
                <div class="strength-track"><span class="strength-fill" id="strengthFill"></span></div>
                <span class="strength-label" id="strengthLabel">Enter a password</span>
            </div>
            <div class="password-rules">
                <div class="password-rule" id="ruleLength"><span>○</span> At least 8 characters</div>
                <div class="password-rule" id="ruleUpper"><span>○</span> Uppercase letter</div>
                <div class="password-rule" id="ruleLower"><span>○</span> Lowercase letter</div>
                <div class="password-rule" id="ruleNumber"><span>○</span> Number</div>
                <div class="password-rule" id="ruleSpecial"><span>○</span> Special character</div>
            </div>
            <small class="field-error" id="passwordError"></small>
        </div>

        <div class="register-field">
            <label for="confirm_password">Confirm password</label>
            <div class="password-box">
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    required
                    minlength="8"
                    maxlength="64"
                    autocomplete="new-password"
                    placeholder="Re-enter your password"
                >
                <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show password">👁</button>
            </div>
            <small class="confirm-status" id="confirmPasswordStatus"></small>
            <small class="field-error" id="confirmPasswordError"></small>
        </div>

        <div class="register-field face-upload">
            <label for="face_photo">Face photo</label>
            <small class="field-help">
                Upload a clear, front-facing JPG or PNG photo. Maximum file size: 5 MB.
            </small>
            <input
                type="file"
                id="face_photo"
                name="face_photo"
                accept="image/jpeg,image/png,.jpg,.jpeg,.png"
                required
            >
            <div class="face-upload-preview" id="faceUploadPreview">
                <img id="facePhotoPreview" src="" alt="Selected face photo preview">
                <span id="facePhotoName"></span>
            </div>
            <small class="field-error" id="facePhotoError"></small>
        </div>

        <div class="register-submit-wrap">
            <button class="register-button" id="registerButton" type="submit">
                <span>Register and sign in</span> <span aria-hidden="true">→</span>
            </button>
        </div>
    </form>

    <p class="register-login">
        Already registered? <a href="login.php">Sign in</a>
    </p>

</section>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('registerForm');

    const firstName =
        document.getElementById('first_name');

    const lastName =
        document.getElementById('last_name');

    const userId =
        document.getElementById('user_id');

    const email =
        document.getElementById('email');

    const password =
        document.getElementById('password');

    const confirmPassword =
        document.getElementById('confirm_password');

    const facePhoto =
        document.getElementById('face_photo');

    const registerButton =
        document.getElementById('registerButton');


    /*
    |--------------------------------------------------------------------------
    | Regex
    |--------------------------------------------------------------------------
    */

   

    const firstNameRegex = /^[\u0980-\u09FFA-Za-z\s-]{2,30}$/u;
    const lastNameRegex = /^[\u0980-\u09FFA-Za-z\s-]{2,30}$/u;

    const userIdRegex = /^[A-Za-z0-9_-]{4,20}$/;


    /*
    |--------------------------------------------------------------------------
    | Input state
    |--------------------------------------------------------------------------
    */

    function valid(input) {

        input.classList.remove('invalid');
        input.classList.add('valid');

    }


    function invalid(input) {

        input.classList.remove('valid');
        input.classList.add('invalid');

    }


    function clearState(input) {

        input.classList.remove('valid', 'invalid');

    }


    /*
    |--------------------------------------------------------------------------
    | User ID
    |--------------------------------------------------------------------------
    */

    function validateUserId() {

        const value = userId.value;

        document.getElementById('userIdCounter')
            .textContent = value.length + '/20';

        const error =
            document.getElementById('userIdError');

        if (!userIdRegex.test(value)) {

            invalid(userId);

            error.textContent =
                'Use 4–20 characters: A-Z, 0-9, _ or -.';

            return false;
        }

        valid(userId);

        error.textContent = '';

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | First name
    |--------------------------------------------------------------------------
    */

    function validateFirstName() {

        const value = firstName.value.trim();

        const error =
            document.getElementById('firstNameError');

        if (!firstNameRegex.test(value)) {

            invalid(firstName);

            error.textContent =
                'Use 2–30 Bengali or English letters.';

            return false;
        }

        valid(firstName);

        error.textContent = '';

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Last name
    |--------------------------------------------------------------------------
    */

    function validateLastName() {

        const value = lastName.value.trim();

        const error =
            document.getElementById('lastNameError');

        if (!lastNameRegex.test(value)) {

            invalid(lastName);

            error.textContent =
                'Use 2–30 Bengali or English letters.';

            return false;
        }

        valid(lastName);

        error.textContent = '';

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Email
    |--------------------------------------------------------------------------
    */

    function validateEmail() {

        const value = email.value.trim();

        const error =
            document.getElementById('emailError');

        if (!email.checkValidity()) {

            invalid(email);

            error.textContent =
                'Please enter a valid email address.';

            return false;
        }

        valid(email);

        error.textContent = '';

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Password rules
    |--------------------------------------------------------------------------
    */

    function updateRule(id, condition) {

        const rule =
            document.getElementById(id);

        const icon =
            rule.querySelector('span');

        if (condition) {

            rule.classList.add('valid');

            icon.textContent = '✓';

        } else {

            rule.classList.remove('valid');

            icon.textContent = '○';
        }
    }


    function validatePassword() {

        const value = password.value;

        const lengthOK =
            value.length >= 8;

        const upperOK =
            /[A-Z]/.test(value);

        const lowerOK =
            /[a-z]/.test(value);

        const numberOK =
            /[0-9]/.test(value);

        const specialOK =
            /[^A-Za-z0-9]/.test(value);


        updateRule(
            'ruleLength',
            lengthOK
        );

        updateRule(
            'ruleUpper',
            upperOK
        );

        updateRule(
            'ruleLower',
            lowerOK
        );

        updateRule(
            'ruleNumber',
            numberOK
        );

        updateRule(
            'ruleSpecial',
            specialOK
        );


        let score = 0;

        if (lengthOK) score++;
        if (upperOK) score++;
        if (lowerOK) score++;
        if (numberOK) score++;
        if (specialOK) score++;


        const fill =
            document.getElementById('strengthFill');

        const label =
            document.getElementById('strengthLabel');

        const error =
            document.getElementById('passwordError');


        if (value.length === 0) {

            fill.style.width = '0%';

            label.textContent =
                'Enter a password';

            error.textContent = '';

            clearState(password);

            return false;
        }


        if (score <= 2) {

            fill.style.width = '30%';

            label.textContent =
                'Weak';

            invalid(password);

        } else if (score === 3) {

            fill.style.width = '55%';

            label.textContent =
                'Medium';

            invalid(password);

        } else if (score === 4) {

            fill.style.width = '80%';

            label.textContent =
                'Good';

            valid(password);

        } else {

            fill.style.width = '100%';

            label.textContent =
                'Strong';

            valid(password);
        }


        if (!lengthOK) {

            error.textContent =
                'Password must contain at least 8 characters.';

            return false;
        }


        if (!upperOK) {

            error.textContent =
                'Add at least one uppercase letter.';

            return false;
        }


        if (!lowerOK) {

            error.textContent =
                'Add at least one lowercase letter.';

            return false;
        }


        if (!numberOK) {

            error.textContent =
                'Add at least one number.';

            return false;
        }


        if (!specialOK) {

            error.textContent =
                'Add at least one special character.';

            return false;
        }


        error.textContent = '';

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Confirm password
    |--------------------------------------------------------------------------
    */

    function validateConfirmPassword() {

        const status =
            document.getElementById(
                'confirmPasswordStatus'
            );

        const error =
            document.getElementById(
                'confirmPasswordError'
            );


        if (confirmPassword.value === '') {

            clearState(confirmPassword);

            status.textContent = '';

            error.textContent = '';

            return false;
        }


        if (
            password.value !==
            confirmPassword.value
        ) {

            invalid(confirmPassword);

            status.textContent = '';

            error.textContent =
                'Passwords do not match.';

            return false;
        }


        valid(confirmPassword);

        status.style.color = '#16a34a';

        status.textContent =
            '✓ Passwords match';

        error.textContent = '';

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Face photo
    |--------------------------------------------------------------------------
    */

    function validateFacePhoto() {

        const error =
            document.getElementById(
                'facePhotoError'
            );

        if (!facePhoto.files.length) {

            error.textContent =
                'Please select your face photo.';

            return false;
        }


        const file =
            facePhoto.files[0];

        const allowed =
            [
                'image/jpeg',
                'image/png'
            ];


        if (!allowed.includes(file.type)) {

            error.textContent =
                'Only JPG or PNG files are allowed.';

            facePhoto.value = '';

            return false;
        }


        if (file.size > 5 * 1024 * 1024) {

            error.textContent =
                'Face photo must be 5 MB or smaller.';

            facePhoto.value = '';

            return false;
        }


        error.textContent = '';

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Show / Hide password
    |--------------------------------------------------------------------------
    */

    document.querySelectorAll(
        '.password-toggle'
    ).forEach(function (button) {

        button.addEventListener(
            'click',
            function () {

                const target =
                    document.getElementById(
                        button.dataset.target
                    );


                if (target.type === 'password') {

                    target.type = 'text';

                    button.textContent = '🙈';

                    button.setAttribute(
                        'aria-label',
                        'Hide password'
                    );

                } else {

                    target.type = 'password';

                    button.textContent = '👁';

                    button.setAttribute(
                        'aria-label',
                        'Show password'
                    );
                }

            }
        );

    });


    /*
    |--------------------------------------------------------------------------
    | Live events
    |--------------------------------------------------------------------------
    */

    userId.addEventListener(
        'input',
        validateUserId
    );

    userId.addEventListener(
        'blur',
        validateUserId
    );


    firstName.addEventListener(
        'input',
        validateFirstName
    );

    firstName.addEventListener(
        'blur',
        validateFirstName
    );


    lastName.addEventListener(
        'input',
        validateLastName
    );

    lastName.addEventListener(
        'blur',
        validateLastName
    );


    email.addEventListener(
        'input',
        validateEmail
    );

    email.addEventListener(
        'blur',
        validateEmail
    );


    password.addEventListener(
        'input',
        function () {

            validatePassword();

            validateConfirmPassword();

        }
    );


    confirmPassword.addEventListener(
        'input',
        validateConfirmPassword
    );


    facePhoto.addEventListener(
        'change',
        validateFacePhoto
    );

    // Show a local preview of the selected face photo.
    facePhoto.addEventListener('change', function () {
        const preview = document.getElementById('faceUploadPreview');
        const image = document.getElementById('facePhotoPreview');
        const name = document.getElementById('facePhotoName');

        if (!facePhoto.files.length || !validateFacePhoto()) {
            preview.classList.remove('visible');
            image.removeAttribute('src');
            name.textContent = '';
            return;
        }

        const file = facePhoto.files[0];
        image.src = URL.createObjectURL(file);
        name.textContent = file.name;
        preview.classList.add('visible');
    });


    /*
    |--------------------------------------------------------------------------
    | Submit
    |--------------------------------------------------------------------------
    */

    form.addEventListener(
        'submit',
        function (event) {

            const validForm =
                validateUserId() &&
                validateFirstName() &&
                validateLastName() &&
                validateEmail() &&
                validatePassword() &&
                validateConfirmPassword() &&
                validateFacePhoto();


            if (!validForm) {

                event.preventDefault();

                const firstInvalid =
                    form.querySelector(
                        '.invalid'
                    );

                if (firstInvalid) {
                    firstInvalid.focus();
                }

                return false;
            }


            registerButton.disabled = true;

            registerButton.textContent =
                'Creating account...';

        }
    );


    /*
    |--------------------------------------------------------------------------
    | Initial User ID counter
    |--------------------------------------------------------------------------
    */

    document.getElementById(
        'userIdCounter'
    ).textContent =
        userId.value.length + '/20';

});


</script>

<?php require __DIR__.'/includes/footer.php'; ?>
