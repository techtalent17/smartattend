
<?php
/*
|--------------------------------------------------------------------------
| SmartAttend - Secure Initial Admin Setup
|--------------------------------------------------------------------------
| Run once locally.
| Delete this file after successful setup.
|--------------------------------------------------------------------------
*/

session_start();

require_once __DIR__ . '/../config/database.php';

/* Security headers */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Referrer-Policy: no-referrer');

$error = '';
$success = '';

/* Setup lock */
$lockFile = __DIR__ . '/.admin_setup.lock';

if (file_exists($lockFile)) {
    http_response_code(403);
    exit('Admin setup has already been completed. Access denied.');
}

/* CSRF token */
if (empty($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));
}

/* Escape output */
function setup_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* Process form */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['setup_csrf'], $token)
    ) {
        $error = 'Invalid security token. Refresh the page and try again.';

    } else {

        $userId = trim($_POST['user_id'] ?? '');
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));

        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        /* Validation */
        if (
            !preg_match('/^[A-Za-z0-9_-]{3,20}$/', $userId) ||
            $first === '' ||
            $last === '' ||
            strlen($first) > 50 ||
            strlen($last) > 50 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 ||
            !is_string($password) ||
            strlen($password) < 12 ||
            strlen($password) > 72 ||
            !is_string($confirm) ||
            $password !== $confirm
        ) {
            $error = 'Please check all fields. Password must be 12-72 characters and both passwords must match.';

        } else {

            $lockCreated = false;

            try {

                $pdo->beginTransaction();

                /* Check existing admin */
                $checkAdmin = $pdo->query("
                    SELECT id
                    FROM users
                    WHERE role = 'admin'
                    LIMIT 1
                ");

                if ($checkAdmin->fetch(PDO::FETCH_ASSOC)) {

                    $pdo->rollBack();
                    $error = 'An administrator already exists. Initial setup is disabled.';

                } else {

                    /* Check duplicate ID and email */
                    $duplicate = $pdo->prepare("
                        SELECT id
                        FROM users
                        WHERE user_id = ? OR email = ?
                        LIMIT 1
                    ");

                    $duplicate->execute([$userId, $email]);

                    if ($duplicate->fetch(PDO::FETCH_ASSOC)) {

                        $pdo->rollBack();
                        $error = 'This Admin ID or email is already registered.';

                    } else {

                        /* Hash password */
                        $hash = password_hash($password, PASSWORD_DEFAULT);

                        if ($hash === false) {
                            throw new RuntimeException('Password hashing failed.');
                        }

                        /* Create administrator */
                        $insert = $pdo->prepare("
                            INSERT INTO users (
                                user_id,
                                first_name,
                                last_name,
                                email,
                                password_hash,
                                face_photo,
                                role
                            )
                            VALUES (?, ?, ?, ?, ?, '', 'admin')
                        ");

                        $insert->execute([
                            $userId,
                            $first,
                            $last,
                            $email,
                            $hash
                        ]);

                        /* Create setup lock */
                        $lockResult = file_put_contents(
                            $lockFile,
                            'completed',
                            LOCK_EX
                        );

                        if ($lockResult === false) {
                            throw new RuntimeException('Unable to create setup lock file.');
                        }

                        $lockCreated = true;

                        $pdo->commit();

                        unset($_SESSION['setup_csrf']);

                        $success = 'Administrator created successfully. Setup is now locked. Delete setup_admin.php immediately.';
                    }
                }

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if ($lockCreated && file_exists($lockFile)) {
                    @unlink($lockFile);
                }

                error_log('SmartAttend Admin Setup: ' . $e->getMessage());

                $error = 'Setup failed. Check the server error log.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SmartAttend | Admin Setup</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: linear-gradient(135deg, #111827, #312e81);
    font-family: Arial, sans-serif;
}

.setup-card {
    width: 100%;
    max-width: 520px;
    padding: 35px;
    background: #fff;
    border-radius: 20px;
    box-shadow: 0 25px 70px rgba(0,0,0,.25);
}

.logo {
    text-align: center;
    color: #4338ca;
    font-size: 29px;
    font-weight: 800;
    margin-bottom: 8px;
}

.subtitle {
    text-align: center;
    color: #64748b;
    font-size: 14px;
    margin-bottom: 28px;
}

.form-group {
    margin-bottom: 16px;
}

label {
    display: block;
    margin-bottom: 7px;
    color: #334155;
    font-size: 13px;
    font-weight: 700;
}

input {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    font-size: 14px;
    outline: none;
}

input:focus {
    border-color: #6366f1;
    box-shadow: 0 0 0 3px rgba(99,102,241,.12);
}

button {
    width: 100%;
    padding: 14px;
    margin-top: 10px;
    border: none;
    border-radius: 10px;
    background: #4f46e5;
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
}

button:hover {
    background: #4338ca;
}

.alert {
    padding: 14px;
    margin-bottom: 18px;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.5;
}

.error {
    color: #991b1b;
    background: #fee2e2;
    border: 1px solid #fecaca;
}

.success {
    color: #065f46;
    background: #d1fae5;
    border: 1px solid #a7f3d0;
}

.warning {
    margin-top: 20px;
    padding: 13px;
    border-radius: 10px;
    background: #fef3c7;
    color: #92400e;
    font-size: 12px;
    line-height: 1.6;
}

.footer-text {
    text-align: center;
    margin-top: 22px;
    color: #94a3b8;
    font-size: 11px;
}

@media(max-width: 480px) {
    .setup-card {
        padding: 25px 19px;
    }
}
</style>
</head>

<body>

<div class="setup-card">

    <div class="logo">SmartAttend</div>

    <div class="subtitle">Initial Administrator Setup</div>

    <?php if ($error !== ''): ?>
        <div class="alert error">
            <?= setup_h($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>

        <div class="alert success">
            ✓ <?= setup_h($success) ?>
        </div>

        <p>
            Your administrator account is ready.
            Go to the Admin Login page to sign in.
        </p>

    <?php else: ?>

        <form method="POST" autocomplete="off">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= setup_h($_SESSION['setup_csrf']) ?>"
            >

            <div class="form-group">
                <label>Admin ID</label>
                <input
                    type="text"
                    name="user_id"
                    maxlength="20"
                    pattern="[A-Za-z0-9_-]{3,20}"
                    placeholder="ADMIN001"
                    required
                >
            </div>

            <div class="form-group">
                <label>First Name</label>
                <input
                    type="text"
                    name="first_name"
                    maxlength="50"
                    placeholder="First name"
                    required
                >
            </div>

            <div class="form-group">
                <label>Last Name</label>
                <input
                    type="text"
                    name="last_name"
                    maxlength="50"
                    placeholder="Last name"
                    required
                >
            </div>

            <div class="form-group">
                <label>Email Address</label>
                <input
                    type="email"
                    name="email"
                    maxlength="190"
                    placeholder="admin@example.com"
                    required
                >
            </div>

            <div class="form-group">
                <label>Password (12-72 characters)</label>
                <input
                    type="password"
                    name="password"
                    minlength="12"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >
            </div>

            <div class="form-group">
                <label>Confirm Password</label>
                <input
                    type="password"
                    name="confirm_password"
                    minlength="12"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >
            </div>

            <button type="submit">
                Create Administrator →
            </button>

        </form>

        <div class="warning">
            <strong>Security Notice</strong><br>
            Run this setup only once. After successful creation,
            delete setup_admin.php. Keep the .admin_setup.lock file.
        </div>

    <?php endif; ?>

    <div class="footer-text">
        SmartAttend Security Setup
    </div>

</div>

</body>
</html>
