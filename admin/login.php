
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = 'Administrator Sign In';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    $q = $pdo->prepare("
        SELECT *
        FROM users
        WHERE email = ?
        AND role = 'admin'
        LIMIT 1
    ");

    $q->execute([$email]);
    $u = $q->fetch(PDO::FETCH_ASSOC);

    if ($u && password_verify($password, $u['password_hash'])) {

        session_regenerate_id(true);

        $_SESSION['auth_user'] = [
            'id'         => (int)$u['id'],
            'user_id'    => $u['user_id'],
            'first_name' => $u['first_name'],
            'last_name'  => $u['last_name'],
            'role'       => 'admin'
        ];

        redirect('dashboard.php');

    } else {

        $error = 'The email or password is incorrect. Please try again.';
    }
}

require __DIR__ . '/../includes/header.php';
?>

<style>

/* =====================================================
   SMARTATTEND — PREMIUM ADMIN LOGIN
   Professional UI | PHP 7.4 Compatible
   Scoped CSS | Existing Authentication Preserved
===================================================== */

.sa-admin-login {
    --sa-primary: #695cf6;
    --sa-primary-dark: #5045d8;
    --sa-dark: #171d39;
    --sa-muted: #8991aa;
    --sa-border: #e9ebf4;

    position: relative;
    isolation: isolate;
    overflow: hidden;

    display: grid;
    grid-template-columns: 1.05fr .95fr;

    max-width: 1120px;
    min-height: 620px;

    margin: 30px auto;
    border-radius: 28px;

    background: #fff;
    box-shadow: 0 25px 80px rgba(29, 35, 75, .12);

    animation: saLoginEntrance .8s ease both;
}

.sa-admin-login *,
.sa-admin-login *::before,
.sa-admin-login *::after {
    box-sizing: border-box;
}

.sa-admin-login a {
    text-decoration: none;
}

/* LEFT PANEL */

.sa-login-welcome {
    position: relative;
    isolation: isolate;
    overflow: hidden;

    display: flex;
    flex-direction: column;
    justify-content: center;

    padding: 55px 48px;

    color: #fff;

    background:
        radial-gradient(circle at 90% 10%, rgba(128,111,255,.48), transparent 35%),
        linear-gradient(145deg, #151b38 0%, #25245e 52%, #5144c8 100%);
}

.sa-login-welcome::before,
.sa-login-welcome::after {
    content: "";
    position: absolute;
    z-index: -1;
    border-radius: 50%;
    pointer-events: none;
}

.sa-login-welcome::before {
    width: 350px;
    height: 350px;
    top: -160px;
    right: -110px;
    border: 1px solid rgba(255,255,255,.15);
    box-shadow:
        0 0 0 35px rgba(255,255,255,.035),
        0 0 0 75px rgba(255,255,255,.025);
    animation: saOrbit 18s linear infinite;
}

.sa-login-welcome::after {
    width: 260px;
    height: 260px;
    bottom: -160px;
    left: -90px;
    background: rgba(111, 221, 255, .12);
    filter: blur(5px);
    animation: saFloat 8s ease-in-out infinite;
}

.sa-brand {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 48px;
}

.sa-brand-icon {
    display: grid;
    place-items: center;

    width: 46px;
    height: 46px;

    border: 1px solid rgba(255,255,255,.25);
    border-radius: 14px;

    background: rgba(255,255,255,.12);
    backdrop-filter: blur(10px);

    color: #fff;
    font-size: 23px;
    font-weight: 900;

    box-shadow: 0 8px 25px rgba(0,0,0,.15);
}

.sa-brand-text strong {
    display: block;
    color: #fff;
    font-size: 16px;
    font-weight: 850;
    letter-spacing: 1.4px;
}

.sa-brand-text span {
    display: block;
    margin-top: 4px;
    color: rgba(255,255,255,.57);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 2px;
}

.sa-login-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;

    width: fit-content;
    padding: 9px 14px;

    border: 1px solid rgba(255,255,255,.2);
    border-radius: 30px;

    background: rgba(255,255,255,.09);
    color: #dedcff;

    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.sa-live-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #65edb5;
    box-shadow: 0 0 12px #65edb5;
    animation: saPulse 1.8s infinite;
}

.sa-login-welcome h1 {
    margin: 25px 0 17px;
    color: #fff;
    font-size: clamp(34px, 4vw, 47px);
    font-weight: 850;
    line-height: 1.15;
    letter-spacing: -1.7px;
}

.sa-login-welcome h1 span {
    background: linear-gradient(90deg, #c5bcff, #83e6ff);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.sa-welcome-description {
    max-width: 430px;
    margin: 0;

    color: rgba(255,255,255,.69);
    font-size: 13px;
    line-height: 1.9;
}

/* BENEFITS */

.sa-benefits {
    display: grid;
    gap: 13px;
    margin-top: 38px;
}

.sa-benefit {
    display: flex;
    align-items: center;
    gap: 15px;

    padding: 13px 15px;

    border: 1px solid rgba(255,255,255,.11);
    border-radius: 14px;

    background: rgba(255,255,255,.065);
    backdrop-filter: blur(10px);

    transition: transform .3s ease, background .3s ease, border-color .3s ease;
}

.sa-benefit:hover {
    transform: translateX(7px);
    background: rgba(255,255,255,.13);
    border-color: rgba(255,255,255,.3);
}

.sa-benefit-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;

    width: 40px;
    height: 40px;

    border-radius: 12px;
    background: rgba(255,255,255,.12);

    color: #c9c2ff;
    font-size: 19px;
}

.sa-benefit strong {
    display: block;
    color: #fff;
    font-size: 12px;
    font-weight: 800;
}

.sa-benefit small {
    display: block;
    margin-top: 4px;
    color: rgba(255,255,255,.58);
    font-size: 10px;
}

/* RIGHT LOGIN PANEL */

.sa-login-form-side {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;

    padding: 45px 38px;
    background: #E0F2F1;
}

.sa-login-card {
    width: 100%;
    max-width: 380px;

    animation: saCardEntrance .9s ease both;
}

.sa-login-symbol {
    display: grid;
    place-items: center;

    width: 66px;
    height: 66px;

    margin-bottom: 27px;

    border: 1px solid #e9e5ff;
    border-radius: 20px;

    background: linear-gradient(145deg, #f1efff, #e8f4ff);

    color: var(--sa-primary);
    font-size: 29px;

    box-shadow: 0 9px 25px rgba(99,91,255,.11);

    transition: transform .4s ease, box-shadow .4s ease;
}

.sa-login-card:hover .sa-login-symbol {
    transform: translateY(-4px) rotate(-5deg);
    box-shadow: 0 15px 30px rgba(99,91,255,.2);
}

.sa-form-eyebrow {
    color: var(--sa-primary);
    font-size: 10px;
    font-weight: 850;
    letter-spacing: 2px;
}

.sa-login-card h2 {
    margin: 12px 0 9px;
    color: var(--sa-dark);
    font-size: 29px;
    font-weight: 850;
    letter-spacing: -.8px;
}

.sa-form-intro {
    margin: 0 0 29px;
    color: var(--sa-muted);
    font-size: 12px;
    line-height: 1.7;
}

/* FORM */

.sa-login-form {
    display: grid;
    gap: 19px;
}

.sa-login-form label {
    display: block;
    color: #343b57;
    font-size: 11px;
    font-weight: 800;
}

.sa-input-wrap {
    position: relative;
    margin-top: 9px;
}

.sa-input-icon {
    position: absolute;
    top: 50%;
    left: 15px;
    transform: translateY(-50%);
    color: #969db5;
    font-size: 16px;
    pointer-events: none;
    transition: color .25s ease;
}

.sa-login-form input {
    width: 100%;
    height: 52px;

    padding: 0 45px 0 44px;

    border: 1px solid #e6e8f1;
    border-radius: 12px;

    outline: none;

    background: #f9faff;
    color: #202744;

    font-size: 12px;
    font-weight: 600;

    transition:
        border-color .25s ease,
        box-shadow .25s ease,
        background .25s ease,
        transform .25s ease;
}

.sa-login-form input::placeholder {
    color: #a7aec1;
    font-weight: 400;
}

.sa-login-form input:hover {
    border-color: #c7c1ff;
}

.sa-login-form input:focus {
    border-color: var(--sa-primary);
    background: #fff;
    box-shadow: 0 0 0 4px rgba(105,92,246,.10);
}

.sa-input-wrap:focus-within .sa-input-icon {
    color: var(--sa-primary);
}

.sa-password-toggle {
    position: absolute;
    top: 50%;
    right: 13px;
    transform: translateY(-50%);

    display: grid;
    place-items: center;

    width: 30px;
    height: 30px;

    padding: 0;
    border: 0;
    border-radius: 8px;

    background: transparent;
    color: #939ab0;
    cursor: pointer;

    transition: background .2s ease, color .2s ease;
}

.sa-password-toggle:hover {
    background: #eeedff;
    color: var(--sa-primary);
}

/* ERROR */

.sa-login-error {
    padding: 13px 15px;
    border: 1px solid #ffd8dd;
    border-radius: 11px;
    background: #fff1f3;
    color: #d94a5d;
    font-size: 11px;
    line-height: 1.6;

    animation: saShake .4s ease;
}

/* BUTTON */

.sa-submit-btn {
    position: relative;
    overflow: hidden;

    display: flex;
    justify-content: center;
    align-items: center;
    gap: 10px;

    width: 100%;
    min-height: 53px;

    margin-top: 3px;
    padding: 13px 18px;

    border: 0;
    border-radius: 12px;

    background: linear-gradient(105deg, #6257ef, #8170ff);
    color: #fff;

    font-size: 12px;
    font-weight: 850;

    cursor: pointer;

    box-shadow: 0 10px 23px rgba(99,91,255,.25);

    transition: transform .3s ease, box-shadow .3s ease, filter .3s ease;
}

.sa-submit-btn:hover {
    transform: translateY(-3px);
    filter: brightness(1.07);
    box-shadow: 0 15px 30px rgba(99,91,255,.34);
}

.sa-submit-btn:active {
    transform: translateY(0) scale(.985);
}

.sa-submit-btn span {
    font-size: 17px;
    transition: transform .3s ease;
}

.sa-submit-btn:hover span {
    transform: translateX(5px);
}

/* FOOTER */

.sa-secure-note {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;

    margin-top: 24px;

    color: #9299ad;
    font-size: 10px;
}

.sa-secure-note span {
    color: #17a77c;
}

.sa-back-home {
    display: block;
    width: fit-content;

    margin: 24px auto 0;

    color: #747d99 !important;
    font-size: 11px;
    font-weight: 750;

    transition: color .25s ease, transform .25s ease;
}

.sa-back-home:hover {
    color: var(--sa-primary) !important;
    transform: translateX(-4px);
}

/* ANIMATIONS */

@keyframes saLoginEntrance {
    from {
        opacity: 0;
        transform: translateY(24px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes saCardEntrance {
    from {
        opacity: 0;
        transform: translateX(18px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes saFloat {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-22px); }
}

@keyframes saOrbit {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

@keyframes saPulse {
    0%, 100% { opacity: 1; }
    50% { opacity: .35; }
}

@keyframes saShake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-5px); }
    75% { transform: translateX(5px); }
}

/* RESPONSIVE */

@media(max-width:850px) {
    .sa-admin-login {
        grid-template-columns: 1fr;
        max-width: 570px;
    }

    .sa-login-welcome {
        padding: 38px 35px;
    }

    .sa-brand {
        margin-bottom: 30px;
    }

    .sa-login-welcome h1 {
        font-size: 35px;
    }

    .sa-benefits {
        grid-template-columns: 1fr;
        margin-top: 25px;
    }

    .sa-login-form-side {
        padding: 45px 35px;
    }
}

@media(max-width:520px) {
    .sa-admin-login {
        margin: 15px 10px;
        border-radius: 20px;
    }

    .sa-login-welcome {
        padding: 30px 23px;
    }

    .sa-login-welcome h1 {
        font-size: 31px;
    }

    .sa-welcome-description {
        font-size: 12px;
    }

    .sa-login-form-side {
        padding: 38px 23px;
    }

    .sa-login-card h2 {
        font-size: 26px;
    }

    .sa-benefit {
        padding: 11px;
    }
}

@media(prefers-reduced-motion: reduce) {
    .sa-admin-login *,
    .sa-admin-login *::before,
    .sa-admin-login *::after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
    }
}

</style>


<section class="sa-admin-login">

    <!-- LEFT WELCOME PANEL -->

    <div class="sa-login-welcome">

        <div class="sa-brand">

            <div class="sa-brand-icon">SA</div>

            <div class="sa-brand-text">
                <strong>SMARTATTEND</strong>
                <span>IDENTITY · ATTENDANCE · INSIGHT</span>
            </div>

        </div>

        <div class="sa-login-eyebrow">
            <span class="sa-live-dot"></span>
            SMART ATTEND CONTROL CENTER
        </div>

        <h1>
            One workspace.<br>
            <span>Complete oversight.</span>
        </h1>

        <p class="sa-welcome-description">
            Manage student accounts, review registration activity
            and oversee your SmartAttend environment from a
            secure administrator workspace.
        </p>

        <div class="sa-benefits">

            <div class="sa-benefit">
                <div class="sa-benefit-icon">⌂</div>
                <div>
                    <strong>Centralized Overview</strong>
                    <small>Keep student information organized</small>
                </div>
            </div>

            <div class="sa-benefit">
                <div class="sa-benefit-icon">◈</div>
                <div>
                    <strong>Protected Access</strong>
                    <small>Administrator-only controls</small>
                </div>
            </div>

            <div class="sa-benefit">
                <div class="sa-benefit-icon">◷</div>
                <div>
                    <strong>Attendance Insight</strong>
                    <small>Review activity in one place</small>
                </div>
            </div>

        </div>

    </div>


    <!-- RIGHT LOGIN PANEL -->

    <div class="sa-login-form-side">

        <div class="sa-login-card">

            <div class="sa-login-symbol">⌑</div>

            <div class="sa-form-eyebrow">
                RESTRICTED AREA
            </div>

            <h2>Welcome back</h2>

            <p class="sa-form-intro">
                Sign in with your administrator credentials
                to continue to your workspace.
            </p>


            <?php if ($error): ?>

                <div class="sa-login-error" role="alert">
                    <strong>Authentication failed</strong><br>
                    <?= h($error) ?>
                </div>

            <?php endif; ?>


            <form
                method="post"
                class="sa-login-form"
                autocomplete="on"
            >

                <label>
                    Admin Email

                    <div class="sa-input-wrap">

                        <span class="sa-input-icon">✉</span>

                        <input
                            type="email"
                            name="email"
                            placeholder="admin@example.com"
                            autocomplete="username"
                            maxlength="254"
                            required
                        >

                    </div>

                </label>


                <label>
                    Password

                    <div class="sa-input-wrap">

                        <span class="sa-input-icon">⌑</span>

                        <input
                            type="password"
                            id="saAdminPassword"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="sa-password-toggle"
                            id="saPasswordToggle"
                            aria-label="Show password"
                            title="Show password"
                        >
                            ◉
                        </button>

                    </div>

                </label>


                <button
                    type="submit"
                    class="sa-submit-btn"
                >
                    Access Admin Panel
                    <span>→</span>
                </button>

            </form>


            <div class="sa-secure-note">
                <span>◆</span>
                Secure administrator authentication
            </div>


            <a
                class="sa-back-home"
                href="<?= h(app_url('index.php')) ?>"
            >
                ← Return to homepage
            </a>

        </div>

    </div>

</section>


<script>
document.addEventListener('DOMContentLoaded', function () {

    // Password visibility toggle
    const password = document.getElementById('saAdminPassword');
    const toggle = document.getElementById('saPasswordToggle');

    if (password && toggle) {

        toggle.addEventListener('click', function () {

            const isHidden = password.type === 'password';

            password.type = isHidden ? 'text' : 'password';

            toggle.textContent = isHidden ? '◎' : '◉';

            toggle.setAttribute(
                'aria-label',
                isHidden ? 'Hide password' : 'Show password'
            );

            toggle.setAttribute(
                'title',
                isHidden ? 'Hide password' : 'Show password'
            );

        });

    }

    // Button loading feedback after valid form submission
    const form = document.querySelector('.sa-login-form');
    const button = document.querySelector('.sa-submit-btn');

    if (form && button) {

        form.addEventListener('submit', function (event) {

            if (!form.checkValidity()) {
                return;
            }

            button.style.opacity = '.8';
            button.style.pointerEvents = 'none';

            button.innerHTML = 'Authenticating... <span>◌</span>';

        });

    }

});
</script>


<?php require __DIR__ . '/../includes/footer.php'; ?>
