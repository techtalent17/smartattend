<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$pageTitle = 'Edit Admin';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    $_SESSION['error'] = 'Invalid admin ID.';
    header('Location: admins.php');
    exit;
}

$error = '';
$admin = null;


/*
|--------------------------------------------------------------------------
| Load Admin
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        SELECT
            id,
            user_id,
            first_name,
            last_name,
            email,
            role
        FROM users
        WHERE id = ?
          AND role = 'admin'
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        $_SESSION['error'] = 'Admin account not found.';
        header('Location: admins.php');
        exit;
    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = 'Unable to load admin account.';
}


/*
|--------------------------------------------------------------------------
| Update Admin
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $admin) {

    $userId = trim($_POST['user_id'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';


    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    if ($userId === '') {

        $error = 'Admin ID is required.';

    } elseif (strlen($userId) > 20) {

        $error = 'Admin ID must not exceed 20 characters.';

    } elseif ($firstName === '') {

        $error = 'First name is required.';

    } elseif (strlen($firstName) > 50) {

        $error = 'First name must not exceed 50 characters.';

    } elseif ($lastName === '') {

        $error = 'Last name is required.';

    } elseif (strlen($lastName) > 50) {

        $error = 'Last name must not exceed 50 characters.';

    } elseif ($email === '') {

        $error = 'Email is required.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Please enter a valid email address.';

    } elseif (strlen($email) > 190) {

        $error = 'Email address is too long.';

    } elseif ($password !== '' && strlen($password) < 6) {

        $error = 'Password must be at least 6 characters.';
    }


    /*
    |--------------------------------------------------------------------------
    | Duplicate Check
    |--------------------------------------------------------------------------
    */

    if ($error === '') {

        try {

            $stmt = $pdo->prepare("
                SELECT id
                FROM users
                WHERE (user_id = ? OR email = ?)
                  AND id != ?
                LIMIT 1
            ");

            $stmt->execute([
                $userId,
                $email,
                $id
            ]);

            if ($stmt->fetch()) {

                $error =
                    'Another account already uses this Admin ID or email.';
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error =
                'Database error. Please try again.';
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Update Database
    |--------------------------------------------------------------------------
    */

    if ($error === '') {

        try {

            if ($password !== '') {

                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        user_id = ?,
                        first_name = ?,
                        last_name = ?,
                        email = ?,
                        password_hash = ?
                    WHERE id = ?
                      AND role = 'admin'
                ");

                $stmt->execute([
                    $userId,
                    $firstName,
                    $lastName,
                    $email,
                    $passwordHash,
                    $id
                ]);

            } else {

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        user_id = ?,
                        first_name = ?,
                        last_name = ?,
                        email = ?
                    WHERE id = ?
                      AND role = 'admin'
                ");

                $stmt->execute([
                    $userId,
                    $firstName,
                    $lastName,
                    $email,
                    $id
                ]);
            }


            /*
            |--------------------------------------------------------------------------
            | Success
            |--------------------------------------------------------------------------
            */

            $_SESSION['success'] =
                'Admin account updated successfully.';

            header('Location: admins.php');
            exit;

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error =
                'Unable to update admin account. Please try again.';
        }
    }
}


require __DIR__ . '/../includes/header.php';
?>


<section class="admin-page">

    <div class="admin-page-header">

        <div>

            <div class="eyebrow">
                ADMIN MANAGEMENT
            </div>

            <h1>
                Edit Admin
            </h1>

            <p>
                Update administrator account information.
            </p>

        </div>

        <div>

            <a
                href="admins.php"
                class="btn"
            >
                ← Back to Admins
            </a>

        </div>

    </div>


    <?php if ($error): ?>

        <div class="alert error">
            <?= h($error) ?>
        </div>

    <?php endif; ?>


    <?php if ($admin): ?>

        <div class="admin-form-card">

            <h2>
                Admin Information
            </h2>


            <form
                method="post"
                action="edit_admin.php?id=<?= (int) $id ?>"
                class="form-grid"
            >


                <!-- Admin ID -->

                <label>

                    Admin ID

                    <input
                        type="text"
                        name="user_id"
                        maxlength="20"
                        required
                        value="<?= h(
                            $_POST['user_id']
                            ?? $admin['user_id']
                        ) ?>"
                    >

                </label>


                <!-- First Name -->

                <label>

                    First Name

                    <input
                        type="text"
                        name="first_name"
                        maxlength="50"
                        required
                        value="<?= h(
                            $_POST['first_name']
                            ?? $admin['first_name']
                        ) ?>"
                    >

                </label>


                <!-- Last Name -->

                <label>

                    Last Name

                    <input
                        type="text"
                        name="last_name"
                        maxlength="50"
                        required
                        value="<?= h(
                            $_POST['last_name']
                            ?? $admin['last_name']
                        ) ?>"
                    >

                </label>


                <!-- Email -->

                <label>

                    Email

                    <input
                        type="email"
                        name="email"
                        maxlength="190"
                        required
                        value="<?= h(
                            $_POST['email']
                            ?? $admin['email']
                        ) ?>"
                    >

                </label>


                <!-- Password -->

                <label>

                    New Password

                    <input
                        type="password"
                        name="password"
                        minlength="6"
                        autocomplete="new-password"
                        placeholder="Leave blank to keep current password"
                    >

                    <small>
                        Leave blank if you do not want to change the password.
                    </small>

                </label>


                <div class="full form-actions">

                    <button
                        type="submit"
                        class="btn"
                    >
                        Update Admin
                        <span>→</span>
                    </button>


                    <a
                        href="admins.php"
                        class="btn"
                    >
                        Cancel
                    </a>

                </div>

            </form>

        </div>

    <?php endif; ?>

</section>


<?php
require __DIR__ . '/../includes/footer.php';
?>