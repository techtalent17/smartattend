<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = 'Smart Launch';

if (empty($_SESSION['auth_user']) || ($_SESSION['auth_user']['role'] ?? '') !== 'admin') {
    header('Location: ../admin/login.php');
    exit;
}
if (empty($_SESSION['qr_attendance_csrf'])) {
    $_SESSION['qr_attendance_csrf'] = bin2hex(random_bytes(32));
}

require __DIR__ . '/../includes/header.php';
?>

<style>
/* =========================================================
   SMART ATTEND | SMART LAUNCH
   Self-contained styling. Existing scanner IDs and scripts
   are intentionally preserved for qr-scanner.js.
========================================================= */

.launch-page {
    --launch-bg: #07111f;
    --launch-panel: rgba(13, 27, 47, .78);
    --launch-border: rgba(148, 163, 184, .18);
    --launch-muted: #9aabc2;
    --launch-text: #f4f8ff;
    --launch-cyan: #38bdf8;
    --launch-violet: #a78bfa;
    position: relative;
    isolation: isolate;
    width: min(1240px, calc(100% - 36px));
    margin: 34px auto 58px;
    color: var(--launch-text);
    font-family: inherit;
}

.launch-page::before,
.launch-page::after {
    content: "";
    position: absolute;
    z-index: -1;
    width: 360px;
    height: 360px;
    border-radius: 50%;
    filter: blur(90px);
    opacity: .17;
    pointer-events: none;
    animation: launchGlow 10s ease-in-out infinite alternate;
}

.launch-page::before {
    top: 4%;
    left: -8%;
    background: #0ea5e9;
}

.launch-page::after {
    right: -7%;
    bottom: 0;
    background: #8b5cf6;
    animation-delay: -4s;
}

.launch-hero {
    position: relative;
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(360px, .88fr);
    gap: clamp(28px, 5vw, 72px);
    align-items: center;
    overflow: hidden;
    padding: clamp(26px, 5vw, 64px);
    border: 1px solid var(--launch-border);
    border-radius: 30px;
    background:
        radial-gradient(circle at 12% 8%, rgba(56, 189, 248, .12), transparent 32%),
        radial-gradient(circle at 92% 90%, rgba(167, 139, 250, .12), transparent 34%),
        linear-gradient(135deg, rgba(10, 25, 44, .97), rgba(8, 17, 32, .96));
    box-shadow: 0 28px 90px rgba(0, 0, 0, .32), inset 0 1px 0 rgba(255,255,255,.06);
    animation: launchRise .75s cubic-bezier(.2,.75,.25,1) both;
}

.launch-hero::before {
    content: "";
    position: absolute;
    inset: 0;
    pointer-events: none;
    background: linear-gradient(115deg, transparent 20%, rgba(255,255,255,.035) 48%, transparent 72%);
    transform: translateX(-100%);
    animation: launchShimmer 8s ease-in-out 1.2s infinite;
}

.launch-copy {
    position: relative;
    z-index: 1;
    min-width: 0;
}

.launch-eyebrow,
.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 22px;
    padding: 9px 14px;
    border: 1px solid rgba(56, 189, 248, .24);
    border-radius: 999px;
    background: rgba(14, 165, 233, .08);
    color: #b9eaff;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .17em;
}

.live-dot {
    position: relative;
    width: 8px;
    height: 8px;
    flex: 0 0 8px;
    border-radius: 50%;
    background: #34d399;
    box-shadow: 0 0 0 4px rgba(52, 211, 153, .12), 0 0 16px rgba(52, 211, 153, .8);
}

.live-dot::after {
    content: "";
    position: absolute;
    inset: -5px;
    border: 1px solid rgba(52, 211, 153, .65);
    border-radius: inherit;
    animation: launchPulse 2s ease-out infinite;
}

.launch-copy h1 {
    max-width: 650px;
    margin: 0;
    color: #f8fbff;
    font-size: clamp(36px, 5.1vw, 66px);
    font-weight: 850;
    line-height: 1.06;
    letter-spacing: -.055em;
}

.launch-copy h1 span {
    display: inline-block;
    padding-bottom: 5px;
    background: linear-gradient(100deg, #67d5ff 5%, #a78bfa 55%, #d8b4fe 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.launch-copy > p {
    max-width: 570px;
    margin: 24px 0 0;
    color: #a9bad0;
    font-size: clamp(14px, 1.3vw, 16px);
    line-height: 1.85;
}

.launch-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 13px;
    margin-top: 32px;
}

.launch-actions .btn {
    display: inline-flex;
    min-height: 50px;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 0 22px;
    border: 1px solid transparent;
    border-radius: 14px;
    background: linear-gradient(105deg, #0ea5e9, #6366f1 58%, #8b5cf6);
    box-shadow: 0 10px 28px rgba(59, 130, 246, .25);
    color: #fff;
    font-size: 14px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
    transition: transform .25s ease, box-shadow .25s ease, filter .25s ease, border-color .25s ease;
}

.launch-actions .btn:hover {
    transform: translateY(-3px);
    filter: brightness(1.1);
    box-shadow: 0 16px 34px rgba(59, 130, 246, .36);
}

.launch-actions .btn:active {
    transform: translateY(-1px) scale(.99);
}

.launch-actions .btn:focus-visible {
    outline: 3px solid rgba(125, 211, 252, .7);
    outline-offset: 4px;
}

.launch-actions .btn:disabled {
    opacity: .55;
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
}

.launch-actions .btn.secondary {
    border-color: rgba(148, 163, 184, .24);
    background: rgba(255,255,255,.045);
    box-shadow: none;
    color: #dbeafe;
    backdrop-filter: blur(12px);
}

.launch-actions .btn.secondary:hover {
    border-color: rgba(125, 211, 252, .5);
    background: rgba(56, 189, 248, .09);
    box-shadow: 0 12px 28px rgba(0,0,0,.2);
}

.launch-points {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 18px;
    margin-top: 30px;
    color: #8fa4bd;
    font-size: 12px;
}

.launch-points span {
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.launch-points i {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #38bdf8;
    box-shadow: 0 0 10px rgba(56,189,248,.7);
}

.launch-visual {
    position: relative;
    min-width: 0;
    perspective: 1200px;
}

.launch-visual::before {
    content: "";
    position: absolute;
    inset: 10% -5%;
    border-radius: 35px;
    background: linear-gradient(135deg, rgba(56,189,248,.2), rgba(139,92,246,.2));
    filter: blur(38px);
    opacity: .7;
}

.scan-card {
    position: relative;
    overflow: hidden;
    padding: 20px;
    border: 1px solid rgba(148, 163, 184, .22);
    border-radius: 25px;
    background: linear-gradient(155deg, rgba(19, 38, 62, .96), rgba(8, 19, 35, .98));
    box-shadow: 0 24px 65px rgba(0,0,0,.42), inset 0 1px 0 rgba(255,255,255,.07);
    transform: rotateY(-4deg) rotateX(2deg);
    transition: transform .45s ease, border-color .35s ease, box-shadow .35s ease;
}

.scan-card:hover {
    transform: rotateY(0) rotateX(0) translateY(-5px);
    border-color: rgba(125, 211, 252, .42);
    box-shadow: 0 30px 75px rgba(0,0,0,.48), 0 0 35px rgba(56,189,248,.09);
}

.scan-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.scan-mark {
    display: grid;
    width: 42px;
    height: 42px;
    place-items: center;
    border: 1px solid rgba(125, 211, 252, .28);
    border-radius: 13px;
    background: linear-gradient(135deg, rgba(14,165,233,.22), rgba(139,92,246,.22));
    color: #d9f4ff;
    font-size: 15px;
    font-weight: 900;
    letter-spacing: -.04em;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.1);
}

.scan-state {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #a8bdd5;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .15em;
}

.scan-state::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #34d399;
    box-shadow: 0 0 12px rgba(52,211,153,.75);
}

#camera {
    position: relative;
    z-index: 1;
    width: 100%;
    max-width: 100%;
    min-height: 300px;
    max-height: 390px;
    display: block;
    object-fit: cover;
    border: 1px solid rgba(125, 211, 252, .2);
    border-radius: 17px;
    background:
        radial-gradient(circle at center, rgba(56,189,248,.09), transparent 52%),
        #050b14;
    box-shadow: inset 0 0 35px rgba(0,0,0,.4);
}

#scanStatus {
    display: flex;
    min-height: 48px;
    align-items: center;
    gap: 10px;
    margin-top: 15px;
    padding: 12px 14px;
    border: 1px solid rgba(148,163,184,.15);
    border-radius: 13px;
    background: rgba(3, 10, 20, .52);
    color: #b9c9dc;
    font-size: 12px;
    line-height: 1.55;
}

#scanStatus::before {
    content: "";
    width: 7px;
    height: 7px;
    flex: 0 0 7px;
    border-radius: 50%;
    background: #38bdf8;
    box-shadow: 0 0 12px rgba(56,189,248,.75);
}

#challenge {
    display: block;
    margin-top: 15px;
    padding: 13px 14px;
    border: 1px solid rgba(167,139,250,.2);
    border-radius: 13px;
    background: linear-gradient(100deg, rgba(56,189,248,.07), rgba(167,139,250,.09));
    color: #d8d6ff;
    font-size: 12px;
    font-weight: 750;
    letter-spacing: .025em;
    text-align: center;
}

.launch-footnote {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    margin: 19px 0 0;
    color: #8094ad;
    font-size: 11px;
    text-align: center;
}

.launch-footnote svg {
    width: 14px;
    height: 14px;
    flex: 0 0 14px;
    color: #67d5ff;
}

@keyframes launchRise {
    from { opacity: 0; transform: translateY(22px); }
    to { opacity: 1; transform: translateY(0); }
}

@keyframes launchPulse {
    0% { transform: scale(.65); opacity: .9; }
    100% { transform: scale(1.7); opacity: 0; }
}

@keyframes launchGlow {
    from { transform: translate3d(0,0,0) scale(.92); }
    to { transform: translate3d(22px,-18px,0) scale(1.12); }
}

@keyframes launchShimmer {
    0%, 55% { transform: translateX(-100%); }
    85%, 100% { transform: translateX(100%); }
}

@media (max-width: 900px) {
    .launch-hero {
        grid-template-columns: 1fr;
        gap: 36px;
    }
    .launch-copy h1 {
        max-width: 760px;
    }
    .launch-visual {
        width: min(100%, 620px);
        margin-inline: auto;
    }
    .scan-card {
        transform: none;
    }
}

@media (max-width: 560px) {
    .launch-page {
        width: min(100% - 20px, 1240px);
        margin: 16px auto 34px;
    }
    .launch-hero {
        padding: 23px 16px;
        border-radius: 22px;
    }
    .launch-eyebrow,
    .eyebrow {
        margin-bottom: 17px;
        font-size: 9px;
        letter-spacing: .13em;
    }
    .launch-copy h1 {
        font-size: clamp(34px, 10vw, 46px);
    }
    .launch-copy > p {
        margin-top: 17px;
        font-size: 13px;
    }
    .launch-actions {
        display: grid;
        grid-template-columns: 1fr;
        margin-top: 24px;
    }
    .launch-actions .btn {
        width: 100%;
    }
    .launch-points {
        gap: 9px 13px;
        margin-top: 23px;
        font-size: 11px;
    }
    .scan-card {
        padding: 13px;
        border-radius: 19px;
    }
    #camera {
        min-height: 230px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .launch-page *,
    .launch-page *::before,
    .launch-page *::after {
        scroll-behavior: auto !important;
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }
}
</style>

<main class="launch-page">
    <section class="launch-hero">

        <div class="launch-copy">

            <div class="eyebrow">
                <span class="live-dot"></span>
                ATTENDANCE CHECKPOINT
            </div>

            <h1>
                Smart attendance.<br>
                <span>One secure checkpoint.</span>
            </h1>

            <p>
                Scan the student's QR code to record attendance. Each student can be marked once per day.
            </p>

            <div class="launch-actions">

                <button
                    type="button"
                    class="btn"
                    id="startScanner"
                >
                    Start scanner <span aria-hidden="true">→</span>
                </button>

                <a
                    class="btn secondary"
                    href="<?= h(app_url('index.php')) ?>"
                >
                    <span aria-hidden="true">←</span> Back to home
                </a>

            </div>

            <div class="launch-points" aria-label="Verification steps">
                <span><i></i> QR verification</span>
                <span><i></i> Student ID validation</span>
                <span><i></i> Duplicate attendance protection</span>
            </div>

        </div>

        <div class="launch-visual">

            <div class="scan-card">

                <div class="scan-card-top">

                    <span class="scan-mark">SA</span>

                    <span class="scan-state">
                        SECURE CHECKPOINT
                    </span>

                </div>

                <video
                    id="camera"
                    autoplay
                    playsinline
                    muted
                    aria-label="Camera preview for attendance verification"
                ></video>

                <canvas id="frame" hidden></canvas>

                <div
                    id="scanStatus"
                    role="status"
                    aria-live="polite"
                >
                    Ready. Press Start scanner.
                </div>

                <strong id="challenge">
                    QR scan · Student validation · Attendance
                </strong>

            </div>

            <p class="launch-footnote">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 3 5 6v5c0 4.7 2.9 8.1 7 10 4.1-1.9 7-5.3 7-10V6l-7-3Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                    <path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                Camera access is used to read student QR codes only.
            </p>

        </div>

    </section>
</main>

<!-- jsQR MUST LOAD FIRST -->
<script src="<?= h(app_url('assets/js/jsQR.min.js')) ?>"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    console.log('[SmartAttend] scan.php loaded');

    const video = document.getElementById('camera');
    const canvas = document.getElementById('frame');
    const button = document.getElementById('startScanner');
    const status = document.getElementById('scanStatus');

    if (!video || !canvas || !button || !status) {
        console.error('[SmartAttend] Required scanner elements missing');
        return;
    }

    if (typeof jsQR !== 'function') {
        console.error('[SmartAttend] jsQR library missing');
        status.textContent = 'ERROR: QR scanner library failed to load.';
        button.disabled = true;
        return;
    }

    console.log('[SmartAttend] jsQR loaded successfully');
    console.log('[SmartAttend] Scanner elements ready');

    video.addEventListener('loadedmetadata', function () {
        console.log(
            '[SmartAttend] Video metadata ready:',
            video.videoWidth,
            video.videoHeight
        );
    });

    video.addEventListener('playing', function () {
        console.log('[SmartAttend] Camera video playing');
    });

    video.addEventListener('error', function () {
        console.error('[SmartAttend] Camera video error:', video.error);
    });

});
</script>

<script>
window.SMARTATTEND_CSRF = <?= json_encode($_SESSION['qr_attendance_csrf']) ?>;
</script>

<!-- SMARTATTEND SCANNER -->
<script src="<?= h(app_url('assets/js/qr-scanner.js')) ?>"></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
