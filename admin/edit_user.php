```php
<?php

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$db = $pdo;


/*
|--------------------------------------------------------------------------
| Get Student ID
|--------------------------------------------------------------------------
*/

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    $_SESSION['error'] = 'Invalid student ID.';
    header('Location: dashboard.php');
    exit;
}


/*
|--------------------------------------------------------------------------
| Get Student
|--------------------------------------------------------------------------
*/

$stmt = $db->prepare("
    SELECT *
    FROM users
    WHERE id = ?
      AND role = 'user'
    LIMIT 1
");

$stmt->execute([$id]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    $_SESSION['error'] = 'Student not found.';
    header('Location: dashboard.php');
    exit;
}


/*
|--------------------------------------------------------------------------
| Update Student
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
    |--------------------------------------------------------------------------
    | CSRF Protection
    |--------------------------------------------------------------------------
    */

    if (function_exists('verify_csrf')) {

        if (!verify_csrf($_POST['csrf_token'] ?? '')) {

            $error = 'Invalid security token. Please try again.';

        }

    }


    if (empty($error)) {

        $user_id = trim($_POST['user_id'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';


        /*
        |--------------------------------------------------------------------------
        | Validation
        |--------------------------------------------------------------------------
        */

        if ($user_id === '') {

            $error = 'User ID is required.';

        } elseif ($first_name === '') {

            $error = 'First name is required.';

        } elseif ($last_name === '') {

            $error = 'Last name is required.';

        } elseif ($email === '') {

            $error = 'Email is required.';

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = 'Please enter a valid email address.';

        }


        /*
        |--------------------------------------------------------------------------
        | Check User ID
        |--------------------------------------------------------------------------
        */

        if (empty($error)) {

            $stmt = $db->prepare("
                SELECT id
                FROM users
                WHERE user_id = ?
                  AND id != ?
                LIMIT 1
            ");

            $stmt->execute([
                $user_id,
                $id
            ]);

            if ($stmt->fetch()) {

                $error = 'This User ID is already being used.';

            }

        }


        /*
        |--------------------------------------------------------------------------
        | Check Email
        |--------------------------------------------------------------------------
        */

        if (empty($error)) {

            $stmt = $db->prepare("
                SELECT id
                FROM users
                WHERE email = ?
                  AND id != ?
                LIMIT 1
            ");

            $stmt->execute([
                $email,
                $id
            ]);

            if ($stmt->fetch()) {

                $error = 'This email is already being used.';

            }

        }


        /*
        |--------------------------------------------------------------------------
        | Update
        |--------------------------------------------------------------------------
        */

        if (empty($error)) {

            try {

                /*
                |--------------------------------------------------------------------------
                | Password Provided
                |--------------------------------------------------------------------------
                */

                if ($password !== '') {

                    if (strlen($password) < 6) {

                        $error = 'Password must be at least 6 characters.';

                    } else {

                        $password_hash = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        $stmt = $db->prepare("
                            UPDATE users
                            SET
                                user_id = ?,
                                first_name = ?,
                                last_name = ?,
                                email = ?,
                                password_hash = ?
                            WHERE id = ?
                              AND role = 'user'
                        ");

                        $stmt->execute([
                            $user_id,
                            $first_name,
                            $last_name,
                            $email,
                            $password_hash,
                            $id
                        ]);

                    }

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Password Not Changed
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $db->prepare("
                        UPDATE users
                        SET
                            user_id = ?,
                            first_name = ?,
                            last_name = ?,
                            email = ?
                        WHERE id = ?
                          AND role = 'user'
                    ");

                    $stmt->execute([
                        $user_id,
                        $first_name,
                        $last_name,
                        $email,
                        $id
                    ]);

                }


                /*
                |--------------------------------------------------------------------------
                | Success
                |--------------------------------------------------------------------------
                */

                if (empty($error)) {

                    $_SESSION['success'] =
                        'Student information updated successfully.';

                    header('Location: dashboard.php');

                    exit;

                }

            } catch (PDOException $e) {

    error_log($e->getMessage());

    $error = 'Database error. Please try again.';
            }

        }

    }

}


/*
|--------------------------------------------------------------------------
| CSRF Token
|--------------------------------------------------------------------------
*/

$csrf_token = '';

if (function_exists('csrf_token')) {

    $csrf_token = csrf_token();

}

?>
<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Edit Student - SmartAttend</title>


    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f3f4f6;
            color: #111827;
        }

        .topbar {
            background: #111827;
            color: white;
            padding: 16px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .topbar h2 {
            margin: 0;
            font-size: 20px;
        }

        .back {
            color: white;
            background: #374151;
            padding: 8px 13px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
        }

        .back:hover {
            background: #4b5563;
        }

        .container {
            width: 95%;
            max-width: 700px;
            margin: 35px auto;
        }

        .card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07);
        }

        h1 {
            margin-top: 0;
            margin-bottom: 6px;
            font-size: 25px;
        }

        .subtitle {
            color: #6b7280;
            margin-bottom: 25px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 14px;
            outline: none;
        }

        input:focus {
            border-color: #2563eb;
        }

        .help {
            display: block;
            margin-top: 6px;
            color: #6b7280;
            font-size: 12px;
        }

        .buttons {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .btn {
            border: none;
            cursor: pointer;
            padding: 11px 18px;
            border-radius: 6px;
            font-size: 14px;
            text-decoration: none;
        }

        .save {
            background: #2563eb;
            color: white;
        }

        .save:hover {
            background: #1d4ed8;
        }

        .cancel {
            background: #e5e7eb;
            color: #111827;
        }

        .cancel:hover {
            background: #d1d5db;
        }

        .student-info {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 22px;
            font-size: 13px;
        }

        @media (max-width: 600px) {

            .topbar {
                padding: 14px;
            }

            .container {
                width: 92%;
            }

            .card {
                padding: 20px;
            }

            .buttons {
                flex-direction: column;
            }

            .btn {
                text-align: center;
            }

        }

    </style>

</head>


<body>


<div class="topbar">

    <h2>SmartAttend Admin</h2>

    <a
        href="dashboard.php"
        class="back"
    >
        ← Dashboard
    </a>

</div>


<div class="container">

    <div class="card">

        <h1>
            Edit Student
        </h1>

        <div class="subtitle">
            Update student account information.
        </div>


        <?php if (!empty($error)): ?>

            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <div class="student-info">

            Editing:

            <strong>
                <?= htmlspecialchars(
                    $student['first_name'] . ' ' . $student['last_name']
                ) ?>
            </strong>

            &nbsp; |

            User ID:

            <strong>
                <?= htmlspecialchars($student['user_id']) ?>
            </strong>

        </div>


        <form
            method="POST"
            action=""
        >

            <?php if ($csrf_token !== ''): ?>

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrf_token) ?>"
                >

            <?php endif; ?>


            <!-- User ID -->

            <div class="form-group">

                <label for="user_id">
                    User ID
                </label>

                <input
                    type="text"
                    id="user_id"
                    name="user_id"
                    maxlength="20"
                    value="<?= htmlspecialchars(
                        $_POST['user_id'] ?? $student['user_id']
                    ) ?>"
                    required
                >

            </div>


            <!-- First Name -->

            <div class="form-group">

                <label for="first_name">
                    First Name
                </label>

                <input
                    type="text"
                    id="first_name"
                    name="first_name"
                    maxlength="50"
                    value="<?= htmlspecialchars(
                        $_POST['first_name'] ?? $student['first_name']
                    ) ?>"
                    required
                >

            </div>


            <!-- Last Name -->

            <div class="form-group">

                <label for="last_name">
                    Last Name
                </label>

                <input
                    type="text"
                    id="last_name"
                    name="last_name"
                    maxlength="50"
                    value="<?= htmlspecialchars(
                        $_POST['last_name'] ?? $student['last_name']
                    ) ?>"
                    required
                >

            </div>


            <!-- Email -->

            <div class="form-group">

                <label for="email">
                    Email
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="190"
                    value="<?= htmlspecialchars(
                        $_POST['email'] ?? $student['email']
                    ) ?>"
                    required
                >

            </div>


            <!-- Password -->

            <div class="form-group">

                <label for="password">
                    New Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="6"
                    placeholder="Leave empty to keep current password"
                >

                <span class="help">
                    Only enter a password if you want to change it.
                </span>

            </div>


            <!-- Buttons -->

            <div class="buttons">

                <button
                    type="submit"
                    class="btn save"
                >
                    Save Changes
                </button>


                <a
                    href="dashboard.php"
                    class="btn cancel"
                >
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>


</body>

</html>
```