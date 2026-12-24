
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = 'Face Registration';

require_admin();

$error = '';
$success = '';

$selectedStudent = null;
$students = [];

/* ==========================================
   LOAD STUDENTS
========================================== */

try {

    $stmt = $pdo->prepare("
        SELECT
            id,
            user_id,
            first_name,
            last_name,
            email
        FROM users
        WHERE role = 'user'
        ORDER BY first_name ASC, last_name ASC
    ");

    $stmt->execute();

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());
    $error = 'Unable to load students.';
}

/* ==========================================
   SELECTED STUDENT
========================================== */

$studentId = (int)($_GET['student_id'] ?? $_POST['student_id'] ?? 0);

if ($studentId > 0) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                id,
                user_id,
                first_name,
                last_name,
                email
            FROM users
            WHERE id = ?
              AND role = 'user'
            LIMIT 1
        ");

        $stmt->execute([$studentId]);

        $selectedStudent = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedStudent) {
            $error = 'Student not found.';
        }

    } catch (PDOException $e) {

        error_log($e->getMessage());
        $error = 'Unable to load student information.';
    }
}

/* ==========================================
   SAVE FACE REGISTRATION
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_face'])) {

    $savedPhotoPath = '';

    try {

        if (!verify_csrf($_POST['csrf_token'] ?? '')) {
            throw new Exception('Invalid security token. Please refresh and try again.');
        }

        $studentId = (int)($_POST['student_id'] ?? 0);
        $faceData = trim((string)($_POST['face_data'] ?? ''));

        if ($studentId <= 0) {
            throw new Exception('Please select a student.');
        }

        if ($faceData === '' || strlen($faceData) > 7 * 1024 * 1024) {
            throw new Exception('Please capture a valid face image up to 5 MB.');
        }

        if (!preg_match('/^data:image\\/jpeg;base64,/', $faceData)) {
            throw new Exception('Invalid face image format. Please capture the image again.');
        }

        $imageContent = substr($faceData, strpos($faceData, ',') + 1);
        $decodedImage = base64_decode($imageContent, true);

        if ($decodedImage === false || strlen($decodedImage) < 1 || strlen($decodedImage) > 5 * 1024 * 1024) {
            throw new Exception('Invalid or oversized face image.');
        }

        $imageInfo = @getimagesizefromstring($decodedImage);

        if (!$imageInfo || ($imageInfo['mime'] ?? '') !== 'image/jpeg') {
            throw new Exception('The captured face image is not a valid JPEG.');
        }

        $check = $pdo->prepare("
            SELECT id, user_id
            FROM users
            WHERE id = ?
              AND role = 'user'
            LIMIT 1
        ");
        $check->execute([$studentId]);
        $student = $check->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            throw new Exception('Student not found.');
        }

        $faceDirectory = __DIR__ . '/../uploads/faces';

        if (!is_dir($faceDirectory) && !mkdir($faceDirectory, 0750, true) && !is_dir($faceDirectory)) {
            throw new Exception('Face image directory could not be created.');
        }

        if (!is_writable($faceDirectory)) {
            throw new Exception('Face image directory is not writable.');
        }

        $filename = 'student-' . $studentId . '-' . bin2hex(random_bytes(8)) . '.jpg';
        $targetPath = $faceDirectory . DIRECTORY_SEPARATOR . $filename;
        $temporaryPath = $targetPath . '.tmp';

        $written = file_put_contents($temporaryPath, $decodedImage, LOCK_EX);

        if ($written !== strlen($decodedImage)) {
            @unlink($temporaryPath);
            throw new Exception('Face image could not be saved.');
        }

        if (!rename($temporaryPath, $targetPath)) {
            @unlink($temporaryPath);
            throw new Exception('Face image could not be finalized.');
        }

        $savedPhotoPath = $targetPath;

        $stmt = $pdo->prepare("
            UPDATE users
            SET face_photo = ?
            WHERE id = ?
              AND role = 'user'
        ");
        $stmt->execute([$filename, $studentId]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception('Student face profile could not be updated.');
        }

        $savedPhotoPath = '';
        $_SESSION['success'] = 'Face registered successfully.';

        redirect('face_registration.php?student_id=' . $studentId);

    } catch (PDOException $e) {

        if ($savedPhotoPath !== '' && is_file($savedPhotoPath)) {
            @unlink($savedPhotoPath);
        }

        error_log('SmartAttend face registration: ' . $e->getMessage());
        $error = 'Database error. Please check the face registration setup.';

    } catch (Exception $e) {

        if ($savedPhotoPath !== '' && is_file($savedPhotoPath)) {
            @unlink($savedPhotoPath);
        }

        $error = $e->getMessage();
    }
}

/* ==========================================
   CSRF
========================================== */

$csrfToken = csrf_token();

require __DIR__ . '/../includes/header.php';

?>

<style> 

/* =====================================================
   SMARTATTEND — PREMIUM DASHBOARD STYLE FACE REGISTRATION
   Dashboard Matching | Glass Cards | Color Glow
   Responsive | PHP 7.4 Compatible
===================================================== */

.fr-page {
    --fr-purple: #7554ed;
    --fr-blue: #1688ed;
    --fr-green: #0caa78;
    --fr-orange: #ed8a28;
    --fr-dark: #182238;
    --fr-muted: #8490a5;

    padding: 22px 0 45px;
    color: var(--fr-dark);
    font-family: Inter, Arial, sans-serif;
}

.fr-page *,
.fr-page *::before,
.fr-page *::after {
    box-sizing: border-box;
}

/* =====================================================
   ANIMATIONS
===================================================== */

@keyframes frCardEnter {
    0% {
        opacity: 0;
        transform: translateY(28px) scale(.96);
    }
    75% {
        opacity: 1;
        transform: translateY(-3px) scale(1.005);
    }
    100% {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes frHeroEnter {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes frFloat {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-7px); }
}

@keyframes frPulse {
    0%, 100% {
        box-shadow: 0 0 0 0 rgba(22,185,129,.12);
    }
    50% {
        box-shadow: 0 0 0 6px rgba(22,185,129,.07);
    }
}

@keyframes frGuidePulse {
    0%, 100% {
        border-color: rgba(255,255,255,.9);
    }
    50% {
        border-color: #62b5ff;
    }
}

@keyframes frShimmer {
    from { left: -120%; }
    to { left: 150%; }
}

/* =====================================================
   HERO
===================================================== */

.fr-hero {
    position: relative;
    isolation: isolate;
    overflow: hidden;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;

    padding: 30px;
    margin-bottom: 24px;

    border-radius: 22px;
    color: #fff;

    background:
        radial-gradient(circle at 85% 10%, rgba(168,85,247,.4), transparent 34%),
        radial-gradient(circle at 5% 100%, rgba(37,136,237,.22), transparent 40%),
        linear-gradient(115deg, #151b35, #28245b 55%, #4939a1);

    box-shadow: 0 14px 32px rgba(43,36,113,.18);
    animation: frHeroEnter .7s ease both;
}

.fr-hero::before,
.fr-hero::after {
    content: "";
    position: absolute;
    z-index: -1;
    border-radius: 50%;
    pointer-events: none;
}

.fr-hero::before {
    width: 230px;
    height: 230px;
    right: 100px;
    top: -165px;
    border: 35px solid rgba(255,255,255,.07);
    box-shadow: 0 0 0 25px rgba(255,255,255,.025);
}

.fr-hero::after {
    width: 150px;
    height: 150px;
    right: 25%;
    bottom: -120px;
    border: 24px solid rgba(255,255,255,.06);
}

.fr-eyebrow {
    color: #c4b5fd;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 2px;
    margin-bottom: 10px;
}

.fr-hero h1 {
    color: #fff;
    font-size: clamp(23px, 3vw, 32px);
    font-weight: 900;
    letter-spacing: -.8px;
    margin: 0;
}

.fr-hero p {
    color: #d2d4ee;
    font-size: 12px;
    line-height: 1.8;
    margin: 9px 0 0;
}

.fr-hero-icon {
    width: 76px;
    height: 76px;
    min-width: 76px;

    display: grid;
    place-items: center;

    border-radius: 22px;
    font-size: 34px;
    color: #fff;

    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.22);
    box-shadow: 0 8px 25px rgba(0,0,0,.12);

    animation: frFloat 3.5s ease-in-out infinite;
}

.fr-dashboard-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    padding: 11px 16px;
    margin-top: 16px;

    border-radius: 11px;
    text-decoration: none !important;

    font-size: 11px;
    font-weight: 800;

    color: #fff !important;
    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.22);

    transition: .3s ease;
}

.fr-dashboard-btn:hover {
    color: #fff !important;
    background: rgba(255,255,255,.25);
    transform: translateY(-3px);
    box-shadow: 0 8px 18px rgba(0,0,0,.13);
}

/* =====================================================
   ALERTS
===================================================== */

.fr-alert {
    padding: 14px 17px;
    margin-bottom: 19px;
    border-radius: 13px;

    font-size: 12px;
    font-weight: 700;
    line-height: 1.7;

    animation: frHeroEnter .45s ease both;
}

.fr-alert-error {
    color: #b42318;
    background: linear-gradient(110deg,#fff0ef,#fff8f7);
    border: 1px solid #ffd0cb;
    box-shadow: 0 5px 15px rgba(180,35,24,.05);
}

.fr-alert-success {
    color: #08784f;
    background: linear-gradient(110deg,#e7fbf1,#f5fff9);
    border: 1px solid #b7efd2;
    box-shadow: 0 5px 15px rgba(8,120,79,.05);
}

/* =====================================================
   GRID
===================================================== */

.fr-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 20px;
}

/* =====================================================
   PREMIUM DASHBOARD CARDS
===================================================== */

.fr-card {
    --card-color: #7554ed;
    --card-color2: #ad72ff;
    --card-glow: rgba(117,84,237,.25);
    --card-light: rgba(117,84,237,.07);

    position: relative;
    isolation: isolate;
    overflow: hidden;

    min-width: 0;
    padding: 24px;

    border: 1px solid rgba(255,255,255,.75);
    border-top: 4px solid var(--card-color);
    border-radius: 21px;

    background: linear-gradient(
        135deg,
        rgba(255,255,255,.98),
        rgba(245,247,255,.94)
    );

    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);

    box-shadow:
        0 8px 25px rgba(31,41,55,.055),
        0 2px 8px rgba(31,41,55,.035);

    opacity: 0;
    animation: frCardEnter .8s cubic-bezier(.2,.8,.2,1) forwards;

    transition:
        transform .35s ease,
        box-shadow .35s ease,
        border-color .35s ease;
}

/* Card glow */

.fr-card::before {
    content: "";
    position: absolute;
    z-index: -1;

    width: 190px;
    height: 190px;

    top: -90px;
    right: -75px;

    border-radius: 50%;
    background: var(--card-glow);
    filter: blur(28px);
    opacity: .75;

    transition: transform .5s ease;
    pointer-events: none;
}

/* Card light gradient */

.fr-card::after {
    content: "";
    position: absolute;
    z-index: -1;
    inset: 0;

    background: linear-gradient(
        125deg,
        transparent 35%,
        var(--card-light)
    );

    opacity: .55;
    pointer-events: none;
}

/* Dashboard card hover */

.fr-card:hover {
    transform: translateY(-8px);
    border-color: var(--card-color);

    box-shadow:
        0 18px 38px var(--card-glow),
        0 8px 18px rgba(15,23,42,.07);
}

.fr-card:hover::before {
    transform: scale(1.6);
}

/* =====================================================
   FOUR DASHBOARD MATCHING COLORS

   1. Student Selection = Purple
   2. Student Profile   = Blue
   3. Camera Studio     = Green
   4. Save Registration = Orange
===================================================== */

.fr-layout > .fr-card:nth-child(1) {
    --card-color: #7554ed;
    --card-color2: #ad72ff;
    --card-glow: rgba(117,84,237,.27);
    --card-light: rgba(117,84,237,.08);
    animation-delay: .10s;
}

.fr-layout > .fr-card:nth-child(2) {
    --card-color: #1688ed;
    --card-color2: #40c5ff;
    --card-glow: rgba(22,136,237,.27);
    --card-light: rgba(22,136,237,.08);
    animation-delay: .20s;
}

.fr-layout > .fr-card:nth-child(3) {
    --card-color: #0caa78;
    --card-color2: #45dfaa;
    --card-glow: rgba(12,170,120,.25);
    --card-light: rgba(12,170,120,.07);
    animation-delay: .30s;
}

.fr-layout > .fr-card:nth-child(4) {
    --card-color: #ed8a28;
    --card-color2: #ffc15c;
    --card-glow: rgba(237,138,40,.27);
    --card-light: rgba(237,138,40,.08);
    animation-delay: .40s;
}

/* =====================================================
   CARD HEADING
===================================================== */

.fr-card-heading {
    position: relative;
    z-index: 1;

    display: flex;
    align-items: center;
    gap: 14px;

    margin-bottom: 21px;
}

.fr-heading-icon {
    width: 46px;
    height: 46px;
    min-width: 46px;

    display: grid;
    place-items: center;

    border-radius: 15px;
    font-size: 20px;

    transition: transform .4s ease, box-shadow .4s ease;
}

.fr-card:hover .fr-heading-icon {
    transform: rotate(-8deg) scale(1.12);
    box-shadow: 0 8px 18px var(--card-glow);
}

.fr-purple {
    color: #7155ed;
    background: linear-gradient(135deg,#efebff,#e5ddff);
}

.fr-blue {
    color: #2584e8;
    background: linear-gradient(135deg,#e8f3ff,#dceeff);
}

.fr-green {
    color: #12a878;
    background: linear-gradient(135deg,#e4f8ee,#d4f5e5);
}

.fr-orange {
    color: #ed963d;
    background: linear-gradient(135deg,#fff1e3,#ffe8d0);
}

.fr-card-heading h2 {
    margin: 0;
    font-size: 15px;
    font-weight: 900;
    color: var(--fr-dark);
}

.fr-card-heading p {
    margin: 5px 0 0;
    font-size: 10px;
    color: var(--fr-muted);
}

/* =====================================================
   STUDENT SELECT
===================================================== */

.fr-select-wrap {
    position: relative;
    z-index: 1;
}

.fr-select-wrap select {
    width: 100%;
    min-height: 53px;
    padding: 12px 16px;

    border-radius: 12px;
    border: 1px solid #e1e6ef;

    background: linear-gradient(110deg,#fbfcff,#f7f8ff);
    color: #263348;

    font-size: 12px;
    font-weight: 700;

    outline: none;
    cursor: pointer;

    transition: .3s ease;
}

.fr-select-wrap select:hover {
    border-color: #b9aaff;
    box-shadow: 0 5px 15px rgba(118,87,237,.07);
}

.fr-select-wrap select:focus {
    border-color: #8068f2;
    box-shadow: 0 0 0 4px rgba(128,104,242,.12);
}

/* =====================================================
   STUDENT PROFILE
===================================================== */

.fr-student {
    position: relative;
    z-index: 1;

    display: flex;
    align-items: center;
    gap: 17px;

    padding: 20px;
    border-radius: 17px;

    background:
        radial-gradient(circle at 100% 0%,rgba(118,87,237,.12),transparent 40%),
        linear-gradient(115deg,#f0edff,#f3f8ff);

    border: 1px solid #e7e2ff;
    transition: .35s ease;
}

.fr-student:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(118,87,237,.16);
}

.fr-avatar {
    width: 61px;
    height: 61px;
    min-width: 61px;

    display: grid;
    place-items: center;

    border-radius: 19px;

    color: #fff;
    font-size: 25px;
    font-weight: 900;

    background: linear-gradient(135deg,#7357ec,#aa68f4);
    box-shadow: 0 8px 20px rgba(113,85,237,.25);
}

.fr-student-name {
    font-size: 15px;
    font-weight: 900;
    color: #27304a;
}

.fr-student-id {
    display: inline-block;
    margin-top: 7px;
    padding: 6px 10px;

    border-radius: 20px;
    color: #6954d9;
    background: #e8e3ff;

    font-size: 9px;
    font-weight: 900;
}

.fr-student-email {
    margin-top: 8px;
    font-size: 11px;
    color: #8490a5;
    overflow-wrap: anywhere;
}

/* =====================================================
   CAMERA STUDIO
===================================================== */

.fr-camera-stage {
    position: relative;

    width: 100%;
    max-width: 650px;

    margin: 0 auto;
    overflow: hidden;

    border-radius: 19px;
    background: #111827;
    border: 5px solid #edf2ff;

    box-shadow:
        0 10px 30px rgba(15,23,42,.13),
        0 0 0 1px rgba(37,136,237,.08);
}

.fr-camera-stage video {
    display: block;

    width: 100%;
    min-height: 260px;
    max-height: 450px;

    object-fit: cover;
    background: #111827;
}

.fr-camera-overlay {
    position: absolute;
    inset: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    pointer-events: none;
}

.fr-face-guide {
    width: 175px;
    height: 220px;

    border: 2px dashed rgba(255,255,255,.9);
    border-radius: 48% 48% 43% 43%;

    box-shadow: 0 0 0 999px rgba(0,0,0,.13);
    animation: frGuidePulse 2s ease-in-out infinite;
}

.fr-camera-status {
    position: relative;
    z-index: 1;

    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;

    margin: 17px 0 19px;

    color: #8791a5;
    font-size: 11px;
    font-weight: 700;
}

.fr-status-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #94a3b8;
}

.fr-status-dot.active {
    background: #16b981;
    box-shadow: 0 0 0 5px rgba(22,185,129,.12);
    animation: frPulse 1.5s infinite;
}

/* =====================================================
   BUTTONS
===================================================== */

.fr-actions {
    position: relative;
    z-index: 1;

    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 11px;
}

.fr-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;

    min-height: 46px;
    padding: 12px 20px;

    border: 0;
    border-radius: 12px;

    font-size: 11px;
    font-weight: 900;
    font-family: inherit;

    cursor: pointer;
    text-decoration: none !important;

    transition: all .3s cubic-bezier(.2,.8,.2,1);
}

.fr-btn:disabled {
    opacity: .42;
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
}

.fr-btn-primary {
    color: #fff !important;
    background: linear-gradient(110deg,#6955e8,#9567f5);
    box-shadow: 0 7px 18px rgba(105,85,232,.22);
}

.fr-btn-primary:hover:not(:disabled) {
    transform: translateY(-4px) scale(1.025);
    box-shadow: 0 12px 24px rgba(105,85,232,.32);
}

.fr-btn-blue {
    color: #fff !important;
    background: linear-gradient(110deg,#1688ed,#38b8f6);
    box-shadow: 0 7px 18px rgba(22,136,237,.2);
}

.fr-btn-blue:hover:not(:disabled) {
    transform: translateY(-4px) scale(1.025);
    box-shadow: 0 12px 22px rgba(22,136,237,.28);
}

.fr-btn-light {
    color: #58647a !important;
    background: #edf0f7;
    border: 1px solid #e2e7ef;
}

.fr-btn-light:hover:not(:disabled) {
    color: #374151 !important;
    background: #e2e7f0;
    transform: translateY(-3px);
}

/* =====================================================
   CAPTURE PREVIEW
===================================================== */

.fr-preview {
    display: none;

    margin-top: 24px;
    padding: 21px;

    text-align: center;
    border-radius: 17px;

    background: linear-gradient(145deg,#f0fbf6,#f8fffb);
    border: 1px solid #c9f1dd;

    animation: frHeroEnter .45s ease both;
}

.fr-preview-label {
    color: #079669;
    font-size: 11px;
    font-weight: 900;
    margin-bottom: 15px;
}

.fr-preview img {
    display: block;

    width: 100%;
    max-width: 290px;
    max-height: 290px;

    object-fit: contain;
    margin: 0 auto;

    border-radius: 15px;
    border: 4px solid #fff;

    box-shadow: 0 8px 25px rgba(15,23,42,.12);
}

/* =====================================================
   SAVE REGISTRATION
===================================================== */

.fr-save-note {
    position: relative;
    z-index: 1;

    font-size: 11px;
    line-height: 1.8;
    color: #7e8a9c;

    margin-bottom: 19px;
}

.fr-btn-save {
    position: relative;
    z-index: 1;

    width: 100%;
    min-height: 52px;

    color: #fff !important;
    background: linear-gradient(110deg,#0caa78,#23c995);

    box-shadow: 0 8px 20px rgba(12,170,120,.22);
}

.fr-btn-save:hover:not(:disabled) {
    transform: translateY(-4px) scale(1.01);
    box-shadow: 0 12px 25px rgba(12,170,120,.30);
}

/* =====================================================
   EMPTY STATE
===================================================== */

.fr-empty {
    position: relative;
    z-index: 1;

    padding: 37px 20px;
    text-align: center;

    border-radius: 18px;
    background: linear-gradient(145deg,#f8f9ff,#f3f6ff);
    border: 1px dashed #d8d9ef;
}

.fr-empty-icon {
    font-size: 39px;
    margin-bottom: 13px;
    color: #7657ed;
}

.fr-empty h3 {
    font-size: 14px;
    font-weight: 900;
    color: #27304a;
    margin: 0 0 8px;
}

.fr-empty p {
    font-size: 11px;
    color: #8994a7;
    line-height: 1.8;
    margin: 0;
}

/* =====================================================
   DESKTOP LAYOUT
===================================================== */

@media (min-width: 900px) {
    .fr-layout {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    .fr-camera-card,
    .fr-save-card {
        grid-column: 1 / -1;
    }
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media (max-width: 650px) {
    .fr-page {
        padding-top: 12px;
    }

    .fr-hero {
        padding: 21px;
        border-radius: 17px;
    }

    .fr-hero-icon {
        width: 54px;
        height: 54px;
        min-width: 54px;
        font-size: 24px;
    }

    .fr-card {
        padding: 17px;
        border-radius: 16px;
    }

    .fr-card:hover {
        transform: translateY(-3px);
    }

    .fr-camera-stage video {
        min-height: 230px;
    }

    .fr-face-guide {
        width: 135px;
        height: 175px;
    }

    .fr-actions {
        flex-direction: column;
    }

    .fr-actions .fr-btn {
        width: 100%;
    }

    .fr-student {
        align-items: flex-start;
    }
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

@media (prefers-reduced-motion: reduce) {
    .fr-page *,
    .fr-page *::before,
    .fr-page *::after {
        animation: none !important;
        transition: none !important;
    }
}

</style>


<section class="fr-page">

    <!-- PREMIUM HERO -->

    <div class="fr-hero">

        <div>

            <div class="fr-eyebrow">
                SMARTATTEND · IDENTITY SYSTEM
            </div>

            <h1>Face Registration ✦</h1>

            <p>
                Register student face data for intelligent
                attendance recognition.
            </p>

            <a
                href="<?= h(app_url('admin/dashboard.php')) ?>"
                class="fr-dashboard-btn"
            >
                ← Back to Dashboard
            </a>

        </div>

        <div class="fr-hero-icon">
            ◉
        </div>

    </div>


    <!-- ALERTS -->

    <?php if (!empty($_SESSION['success'])): ?>

        <div class="fr-alert fr-alert-success">
            ✓ <?= h($_SESSION['success']) ?>
        </div>

        <?php unset($_SESSION['success']); ?>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="fr-alert fr-alert-error">
            ⚠ <?= h($error) ?>
        </div>

    <?php endif; ?>


    <div class="fr-layout">

        <!-- STUDENT SELECTION -->

        <div class="fr-card">

            <div class="fr-card-heading">

                <div class="fr-heading-icon fr-purple">
                    ♙
                </div>

                <div>
                    <h2>Select Student</h2>
                    <p>Choose a student for face registration</p>
                </div>

            </div>


            <?php if (count($students) > 0): ?>

                <form method="get">

                    <div class="fr-select-wrap">

                        <select
                            name="student_id"
                            required
                            onchange="this.form.submit()"
                        >

                            <option value="">
                                -- Select a Student --
                            </option>

                            <?php foreach ($students as $student): ?>

                                <option
                                    value="<?= (int)$student['id'] ?>"
                                    <?= $studentId === (int)$student['id'] ? 'selected' : '' ?>
                                >
                                    <?= h(
                                        $student['user_id'] .
                                        ' — ' .
                                        $student['first_name'] .
                                        ' ' .
                                        $student['last_name']
                                    ) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </form>

            <?php else: ?>

                <div class="fr-empty">
                    <div class="fr-empty-icon">♙</div>
                    <h3>No Students Found</h3>
                    <p>Register a student before starting face registration.</p>
                </div>

            <?php endif; ?>

        </div>


        <?php if ($selectedStudent): ?>


            <!-- SELECTED STUDENT -->

            <div class="fr-card">

                <div class="fr-card-heading">

                    <div class="fr-heading-icon fr-blue">
                        ◈
                    </div>

                    <div>
                        <h2>Student Profile</h2>
                        <p>Selected student information</p>
                    </div>

                </div>


                <div class="fr-student">

                    <div class="fr-avatar">

                        <?= h(
                            strtoupper(
                                substr($selectedStudent['first_name'], 0, 1)
                            )
                        ) ?>

                    </div>

                    <div>

                        <div class="fr-student-name">
                            <?= h(
                                $selectedStudent['first_name'] .
                                ' ' .
                                $selectedStudent['last_name']
                            ) ?>
                        </div>

                        <span class="fr-student-id">
                            ID: <?= h($selectedStudent['user_id']) ?>
                        </span>

                        <div class="fr-student-email">
                            <?= h($selectedStudent['email']) ?>
                        </div>

                    </div>

                </div>

            </div>


            <!-- CAMERA -->

            <div class="fr-card fr-camera-card">

                <div class="fr-card-heading">

                    <div class="fr-heading-icon fr-blue">
                        ◎
                    </div>

                    <div>
                        <h2>Face Capture Studio</h2>
                        <p>Position the student's face inside the frame</p>
                    </div>

                </div>


                <div class="fr-camera-stage">

                    <video
                        id="camera"
                        autoplay
                        playsinline
                        muted
                    ></video>

                    <div class="fr-camera-overlay">
                        <div class="fr-face-guide"></div>
                    </div>

                    <canvas
                        id="face-canvas"
                        style="display:none;"
                    ></canvas>

                </div>


                <div class="fr-camera-status">

                    <span
                        class="fr-status-dot"
                        id="camera-dot"
                    ></span>

                    <span id="camera-message">
                        Camera is not started.
                    </span>

                </div>


                <div class="fr-actions">

                    <button
                        type="button"
                        class="fr-btn fr-btn-primary"
                        id="start-camera"
                    >
                        ◎ Start Camera
                    </button>

                    <button
                        type="button"
                        class="fr-btn fr-btn-blue"
                        id="capture-face"
                        disabled
                    >
                        ◉ Capture Face
                    </button>

                    <button
                        type="button"
                        class="fr-btn fr-btn-light"
                        id="retake-face"
                        style="display:none;"
                    >
                        ↻ Retake
                    </button>

                </div>


                <!-- PREVIEW -->

                <div
                    class="fr-preview"
                    id="preview-container"
                >

                    <div class="fr-preview-label">
                        ✓ FACE CAPTURED SUCCESSFULLY
                    </div>

                    <img
                        id="face-preview"
                        src=""
                        alt="Captured face preview"
                    >

                </div>

            </div>


            <!-- SAVE REGISTRATION -->

            <div class="fr-card fr-save-card">

                <div class="fr-card-heading">

                    <div class="fr-heading-icon fr-green">
                        ✓
                    </div>

                    <div>
                        <h2>Complete Registration</h2>
                        <p>Review the captured face and save</p>
                    </div>

                </div>


                <p class="fr-save-note">
                    Make sure the captured image is clear and belongs
                    to the selected student before saving.
                </p>


                <form
                    method="post"
                    id="face-form"
                >

                    <?php if ($csrfToken !== ''): ?>

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= h($csrfToken) ?>"
                        >

                    <?php endif; ?>


                    <input
                        type="hidden"
                        name="student_id"
                        value="<?= (int)$selectedStudent['id'] ?>"
                    >

                    <input
                        type="hidden"
                        name="face_data"
                        id="face-data"
                        value=""
                    >


                    <button
                        type="submit"
                        name="save_face"
                        class="fr-btn fr-btn-save"
                        id="save-face"
                        disabled
                    >
                        ✓ Save Face Registration
                        <span>→</span>
                    </button>

                </form>

            </div>


        <?php else: ?>

            <div class="fr-card">

                <div class="fr-empty">

                    <div class="fr-empty-icon">◎</div>

                    <h3>Ready for Face Registration</h3>

                    <p>
                        Select a student above to open the camera
                        and start face registration.
                    </p>

                </div>

            </div>

        <?php endif; ?>

    </div>

</section>


<script>
(function () {

    const video = document.getElementById('camera');
    const canvas = document.getElementById('face-canvas');

    const startButton = document.getElementById('start-camera');
    const captureButton = document.getElementById('capture-face');
    const retakeButton = document.getElementById('retake-face');

    const saveButton = document.getElementById('save-face');

    const faceData = document.getElementById('face-data');

    const previewContainer = document.getElementById('preview-container');
    const preview = document.getElementById('face-preview');

    const message = document.getElementById('camera-message');
    const cameraDot = document.getElementById('camera-dot');

    if (!video || !canvas || !startButton) {
        return;
    }

    let stream = null;


    function setMessage(text, active) {

        message.textContent = text;

        cameraDot.classList.toggle(
            'active',
            !!active
        );
    }


    function stopCamera() {

        if (stream) {

            stream.getTracks().forEach(function (track) {
                track.stop();
            });

            stream = null;
        }

        video.srcObject = null;
    }


    /* ======================================
       START CAMERA
    ====================================== */

    startButton.addEventListener('click', async function () {

        try {

            startButton.disabled = true;

            setMessage('Requesting camera permission...', false);

            stopCamera();

            if (
                !navigator.mediaDevices ||
                !navigator.mediaDevices.getUserMedia
            ) {
                throw new Error(
                    'Camera access is not supported by this browser.'
                );
            }

            stream = await navigator.mediaDevices.getUserMedia({

                video: {
                    facingMode: 'user',
                    width: {
                        ideal: 640
                    },
                    height: {
                        ideal: 480
                    }
                },

                audio: false

            });

            video.srcObject = stream;

            await new Promise(function (resolve, reject) {

                if (video.readyState >= 2) {
                    resolve();
                    return;
                }

                video.onloadedmetadata = resolve;

                video.onerror = function () {
                    reject(new Error('Unable to load camera video.'));
                };

            });

            await video.play();

            captureButton.disabled = false;

            setMessage(
                'Camera is active. Keep the face centered.',
                true
            );

        } catch (error) {

            console.error(error);

            setMessage(
                error.message || 'Unable to access camera.',
                false
            );

            captureButton.disabled = true;

            stopCamera();

        } finally {

            startButton.disabled = false;

        }

    });


    /* ======================================
       CAPTURE FACE
    ====================================== */

    captureButton.addEventListener('click', function () {

        if (
            !stream ||
            !video.videoWidth ||
            !video.videoHeight
        ) {

            setMessage(
                'Camera is not ready. Please start the camera again.',
                false
            );

            return;
        }

        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;

        const context = canvas.getContext('2d');

        if (!context) {

            setMessage('Unable to capture image.', false);
            return;
        }

        context.drawImage(
            video,
            0,
            0,
            canvas.width,
            canvas.height
        );

        const imageData = canvas.toDataURL(
            'image/jpeg',
            0.85
        );

        faceData.value = imageData;

        preview.src = imageData;

        previewContainer.style.display = 'block';

        saveButton.disabled = false;

        captureButton.disabled = true;

        retakeButton.style.display = 'inline-flex';

        setMessage(
            'Face captured successfully. Review the preview.',
            true
        );

        stopCamera();

    });


    /* ======================================
       RETAKE FACE
    ====================================== */

    retakeButton.addEventListener('click', function () {

        faceData.value = '';

        preview.src = '';

        previewContainer.style.display = 'none';

        saveButton.disabled = true;

        captureButton.disabled = true;

        retakeButton.style.display = 'none';

        setMessage(
            'Click Start Camera to capture again.',
            false
        );

    });


    /* ======================================
       FORM SUBMISSION
    ====================================== */

    const faceForm = document.getElementById('face-form');

    if (faceForm) {

        faceForm.addEventListener('submit', function (event) {

            if (!faceData.value) {

                event.preventDefault();

                setMessage(
                    'Please capture a face before saving.',
                    false
                );

                return;
            }

            saveButton.disabled = true;

            saveButton.innerHTML = 'Saving Face Registration...';

        });

    }


    /* ======================================
       CLEANUP
    ====================================== */

    window.addEventListener('beforeunload', function () {
        stopCamera();
    });

})();
</script>


<?php require __DIR__ . '/../includes/footer.php'; ?>
