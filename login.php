
<?php
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';

$pageTitle = 'User Login';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $identity = trim($_POST['identity'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    $q = $pdo->prepare("
        SELECT *
        FROM users
        WHERE (user_id = ? OR email = ?)
        AND role = 'user'
        LIMIT 1
    ");

    $q->execute([$identity, $identity]);
    $u = $q->fetch();

    if ($u && password_verify($password, $u['password_hash'])) {

        session_regenerate_id(true);

        $_SESSION['auth_user'] = [
            'id'         => (int)$u['id'],
            'user_id'    => $u['user_id'],
            'first_name' => $u['first_name'],
            'last_name'  => $u['last_name'],
            'role'       => 'user'
        ];

        redirect('user/dashboard.php');

    } else {
        $error = 'Invalid user ID/email or password.';
    }
}

require __DIR__.'/includes/header.php';
?>

<style>
/* =========================================
   SMART ATTEND PREMIUM LOGIN
========================================= */

.login-wrapper {
    position: relative;
    min-height: 76vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 55px 18px;
    overflow: hidden;
    isolation: isolate;
}

.login-wrapper::before,
.login-wrapper::after {
    content: "";
    position: absolute;
    width: 320px;
    height: 320px;
    border-radius: 50%;
    filter: blur(90px);
    opacity: .24;
    z-index: -1;
    pointer-events: none;
    animation: floatingGlow 9s ease-in-out infinite alternate;
}

.login-wrapper::before {
    background: #2563eb;
    top: 0;
    left: -100px;
}

.login-wrapper::after {
    background: #9333ea;
    bottom: -100px;
    right: -80px;
    animation-delay: 2s;
}

.login-card {
    width: 100%;
    max-width: 460px;
    position: relative;
    padding: 42px 38px;
    border: 1px solid rgba(148, 163, 184, .22);
    border-radius: 25px;
    background: linear-gradient(
        145deg,
        rgba(20, 30, 52, .96),
        rgba(12, 20, 39, .94)
    );
    box-shadow:
        0 25px 70px rgba(0, 0, 0, .30),
        inset 0 1px 0 rgba(255, 255, 255, .07);
    backdrop-filter: blur(20px);
    animation: loginEntrance .8s cubic-bezier(.2,.8,.2,1) both;
    transition: transform .35s ease, box-shadow .35s ease;
}

.login-card:hover {
    transform: translateY(-5px);
    box-shadow:
        0 32px 85px rgba(0, 0, 0, .38),
        0 0 35px rgba(59, 130, 246, .10);
}

.login-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 12%;
    width: 76%;
    height: 2px;
    background: linear-gradient(
        90deg,
        transparent,
        #38bdf8,
        #a78bfa,
        transparent
    );
    border-radius: 50%;
}

.login-brand {
    text-align: center;
    margin-bottom: 30px;
}

.login-logo {
    width: 66px;
    height: 66px;
    margin: 0 auto 19px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 20px;
    font-size: 25px;
    font-weight: 900;
    color: #fff;
    background: linear-gradient(135deg, #2563eb, #9333ea);
    box-shadow: 0 10px 30px rgba(59, 130, 246, .35);
    animation: logoFloat 4s ease-in-out infinite;
}

.login-eyebrow {
    display: inline-block;
    color: #7dd3fc;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 3px;
    margin-bottom: 11px;
}

.login-title {
    color: #f8fafc;
    font-size: clamp(26px, 5vw, 32px);
    font-weight: 850;
    letter-spacing: -.8px;
    margin: 0 0 9px;
}

.login-subtitle {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
    margin: 0;
}

.login-form {
    display: grid;
    gap: 21px;
}

.login-field {
    display: grid;
    gap: 9px;
}

.login-field label {
    color: #dbeafe;
    font-size: 13px;
    font-weight: 700;
}

.login-input-wrap {
    position: relative;
}

.login-input {
    width: 100%;
    min-height: 53px;
    padding: 0 16px;
    border: 1px solid rgba(148, 163, 184, .25);
    border-radius: 12px;
    outline: none;
    color: #f8fafc;
    background: rgba(15, 23, 42, .75);
    font-size: 14px;
    transition: border-color .25s ease,
                box-shadow .25s ease,
                background .25s ease,
                transform .25s ease;
}

.login-input::placeholder {
    color: #64748b;
}

.login-input:hover {
    border-color: rgba(96, 165, 250, .55);
}

.login-input:focus {
    border-color: #38bdf8;
    background: rgba(15, 23, 42, .95);
    box-shadow: 0 0 0 4px rgba(56, 189, 248, .12);
    transform: translateY(-1px);
}

.password-input {
    padding-right: 65px;
}

.password-toggle {
    position: absolute;
    top: 50%;
    right: 12px;
    transform: translateY(-50%);
    border: 0;
    background: transparent;
    color: #94a3b8;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    padding: 7px;
    transition: color .2s ease;
}

.password-toggle:hover {
    color: #7dd3fc;
}

.login-error {
    padding: 13px 15px;
    border: 1px solid rgba(248, 113, 113, .30);
    border-radius: 11px;
    background: rgba(127, 29, 29, .18);
    color: #fca5a5;
    font-size: 13px;
    line-height: 1.5;
    animation: shakeError .4s ease;
}

.login-submit {
    width: 100%;
    min-height: 54px;
    margin-top: 3px;
    border: 0;
    border-radius: 12px;
    color: #fff;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: .3px;
    cursor: pointer;
    background: linear-gradient(110deg, #2563eb, #7c3aed);
    box-shadow: 0 9px 25px rgba(79, 70, 229, .28);
    position: relative;
    overflow: hidden;
    transition: transform .25s ease, box-shadow .25s ease, filter .25s ease;
}

.login-submit::before {
    content: "";
    position: absolute;
    top: 0;
    left: -120%;
    width: 70%;
    height: 100%;
    background: linear-gradient(
        90deg,
        transparent,
        rgba(255, 255, 255, .25),
        transparent
    );
    transform: skewX(-20deg);
    transition: left .65s ease;
}

.login-submit:hover::before {
    left: 150%;
}

.login-submit:hover {
    transform: translateY(-3px);
    filter: brightness(1.12);
    box-shadow: 0 14px 32px rgba(79, 70, 229, .42);
}

.login-submit:active {
    transform: scale(.98);
}

.login-submit:disabled {
    opacity: .75;
    cursor: wait;
    transform: none;
}

.login-footer {
    text-align: center;
    margin-top: 26px;
    padding-top: 21px;
    border-top: 1px solid rgba(148, 163, 184, .15);
}

.login-footer p {
    color: #94a3b8;
    font-size: 13px;
    margin: 0;
}

.login-footer a {
    color: #7dd3fc;
    font-weight: 800;
    text-decoration: none;
    transition: color .2s ease;
}

.login-footer a:hover {
    color: #c4b5fd;
    text-decoration: underline;
}

.login-security {
    margin-top: 22px;
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    color: #64748b;
    font-size: 11px;
}

.login-security span {
    color: #4ade80;
}

@keyframes loginEntrance {
    from {
        opacity: 0;
        transform: translateY(28px) scale(.97);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes floatingGlow {
    from { transform: translate(0, 0) scale(1); }
    to { transform: translate(35px, -25px) scale(1.15); }
}

@keyframes logoFloat {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-5px); }
}

@keyframes shakeError {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-5px); }
    75% { transform: translateX(5px); }
}

/* Responsive */
@media (max-width: 600px) {
    .login-wrapper {
        min-height: 70vh;
        padding: 35px 14px;
    }

    .login-card {
        padding: 32px 23px;
        border-radius: 20px;
    }

    .login-logo {
        width: 58px;
        height: 58px;
        border-radius: 17px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .login-card,
    .login-logo,
    .login-wrapper::before,
    .login-wrapper::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>

<section class="login-wrapper">

    <div class="login-card">

        <div class="login-brand">

            <div class="login-logo">SA</div>

            <div class="login-eyebrow">SMART ATTEND · USER PORTAL</div>

            <h2 class="login-title">Welcome Back</h2>

            <p class="login-subtitle">
                Sign in to access your Smart Attend account
                and manage your attendance.
            </p>

        </div>

        <?php if ($error): ?>
            <div class="login-error" role="alert">
                <?= h($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="login-form" id="loginForm">

            <div class="login-field">

                <label for="identity">User ID or Email Address</label>

                <div class="login-input-wrap">
                    <input
                        type="text"
                        id="identity"
                        name="identity"
                        class="login-input"
                        placeholder="Enter your user ID or email"
                        required
                        autocomplete="username"
                        value="<?= h($_POST['identity'] ?? '') ?>"
                    >
                </div>

            </div>

            <div class="login-field">

                <label for="password">Password</label>

                <div class="login-input-wrap">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="login-input password-input"
                        placeholder="Enter your password"
                        required
                        autocomplete="current-password"
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        id="passwordToggle"
                        aria-label="Show password"
                        aria-pressed="false"
                    >
                        Show
                    </button>

                </div>

            </div>

            <button type="submit" class="login-submit" id="loginButton">
                <span id="buttonText">Sign In&nbsp; →</span>
            </button>

        </form>

        <div class="login-footer">

            <p>
                New to Smart Attend?
                <a href="register.php">Create an account</a>
            </p>

        </div>

        <div class="login-security">
            <span>●</span>
            Secure User Authentication
        </div>

    </div>

</section>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('loginForm');
    const password = document.getElementById('password');
    const toggle = document.getElementById('passwordToggle');
    const button = document.getElementById('loginButton');
    const buttonText = document.getElementById('buttonText');

    // Show / Hide Password
    toggle.addEventListener('click', function () {

        const isPassword = password.type === 'password';

        password.type = isPassword ? 'text' : 'password';
        toggle.textContent = isPassword ? 'Hide' : 'Show';

        toggle.setAttribute(
            'aria-label',
            isPassword ? 'Hide password' : 'Show password'
        );

        toggle.setAttribute('aria-pressed', String(isPassword));
    });

    // Login Loading Animation
    form.addEventListener('submit', function (event) {

        if (!form.checkValidity()) {
            return;
        }

        button.disabled = true;
        buttonText.textContent = 'Signing In...';
    });

});
</script>

<?php require __DIR__.'/includes/footer.php'; ?>
