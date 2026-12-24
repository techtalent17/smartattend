<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_user();

$pageTitle = 'Student Dashboard';

/*
|--------------------------------------------------------------------------
| Load the logged-in student's own database record
|--------------------------------------------------------------------------
| Use the immutable database primary key first. This prevents one
| student's profile photo from being selected using a mismatched ID.
*/
$sessionUser = $_SESSION['auth_user'] ?? [];
$sessionDbId = (int)($sessionUser['id'] ?? 0);
$sessionUserId = trim((string)($sessionUser['user_id'] ?? ''));

$profile = [];

if ($sessionDbId > 0) {
    $profileQuery = $pdo->prepare("
        SELECT id, user_id, first_name, last_name, email, face_photo
        FROM users
        WHERE id = ? AND role = 'user'
        LIMIT 1
    ");
    $profileQuery->execute([$sessionDbId]);
    $profile = $profileQuery->fetch(PDO::FETCH_ASSOC) ?: [];
}

/* Compatibility fallback for older sessions that do not contain database id. */
if (!$profile && $sessionUserId !== '') {
    $profileQuery = $pdo->prepare("
        SELECT id, user_id, first_name, last_name, email, face_photo
        FROM users
        WHERE user_id = ? AND role = 'user'
        LIMIT 1
    ");
    $profileQuery->execute([$sessionUserId]);
    $profile = $profileQuery->fetch(PDO::FETCH_ASSOC) ?: [];
}

if (!$profile) {
    http_response_code(404);
    exit('Student profile could not be found. Please log out and sign in again.');
}

/* Always use the database values for the currently authenticated student. */
$userId   = (string)$profile['user_id'];
$firstName = (string)$profile['first_name'];
$lastName  = (string)$profile['last_name'];
$fullName  = trim($firstName . ' ' . $lastName);
$email     = (string)($profile['email'] ?? '');

/* Keep the session synchronized with the verified database record. */
$_SESSION['auth_user']['id'] = (int)$profile['id'];
$_SESSION['auth_user']['user_id'] = $userId;
$_SESSION['auth_user']['first_name'] = $firstName;
$_SESSION['auth_user']['last_name'] = $lastName;
$_SESSION['auth_user']['face_photo'] = (string)($profile['face_photo'] ?? '');

/*
|--------------------------------------------------------------------------
| Resolve this student's profile photo
|--------------------------------------------------------------------------
| Registration stores files in /uploads/faces and stores the filename
| in users.face_photo. basename() also supports older rows that stored
| a relative path instead of only a filename.
*/
$photoUrl = '';
$photoCandidates = [];

$dbPhoto = trim((string)($profile['face_photo'] ?? ''));
if ($dbPhoto !== '') {
    $photoCandidates[] = basename(str_replace('\\', '/', $dbPhoto));
}

/* Backward-compatible fallback: registration names files using User ID. */
$safeUserId = basename(str_replace('\\', '/', $userId));
if ($safeUserId !== '' && $safeUserId === $userId) {
    $photoCandidates[] = $safeUserId . '.jpg';
    $photoCandidates[] = $safeUserId . '.jpeg';
    $photoCandidates[] = $safeUserId . '.png';
}

$photoCandidates = array_values(array_unique($photoCandidates));
$photoDirectory = realpath(__DIR__ . '/../uploads/faces');

if ($photoDirectory !== false) {
    foreach ($photoCandidates as $candidate) {
        $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));

        if (
            $candidate === '' ||
            !in_array($extension, ['jpg', 'jpeg', 'png'], true)
        ) {
            continue;
        }

        $candidatePath = $photoDirectory . DIRECTORY_SEPARATOR . $candidate;

        if (is_file($candidatePath)) {
            $photoUrl = '../uploads/faces/' . rawurlencode($candidate)
                . '?v=' . (string)filemtime($candidatePath);
            break;
        }
    }
}


/*
|--------------------------------------------------------------------------
| Attendance Statistics - Automatic Absent Calculation
|--------------------------------------------------------------------------
| Supports both attendance.user_id formats:
| 1. users.id (database primary key)
| 2. users.user_id (student ID)
|
| Class dates come from the administrator-managed class_sessions table.
*/

$studentDbId = (int)$profile['id'];

$classQuery = $pdo->query("
    SELECT COUNT(*)
    FROM class_sessions
    WHERE status = 'scheduled'
      AND class_date <= CURDATE()
");
$total = (int)$classQuery->fetchColumn();

$statsQuery = $pdo->prepare("
    SELECT
        COUNT(DISTINCT CASE
            WHEN LOWER(TRIM(a.status)) IN ('present', 'late')
            THEN a.attendance_date
        END) AS attended_count,
        COUNT(DISTINCT CASE
            WHEN LOWER(TRIM(a.status)) = 'present'
            THEN a.attendance_date
        END) AS present_count,
        COUNT(DISTINCT CASE
            WHEN LOWER(TRIM(a.status)) = 'late'
            THEN a.attendance_date
        END) AS late_count
    FROM attendance a
    INNER JOIN class_sessions cs
        ON cs.class_date = a.attendance_date
       AND cs.status = 'scheduled'
    WHERE (a.user_id = ? OR a.user_id = ?)
      AND a.attendance_date <= CURDATE()
");
$statsQuery->execute([$studentDbId, $userId]);
$stats = $statsQuery->fetch(PDO::FETCH_ASSOC) ?: [];

$present = (int)($stats['present_count'] ?? 0);
$late = (int)($stats['late_count'] ?? 0);
$attended = (int)($stats['attended_count'] ?? 0);

/* Absent = class days - Present/Late days */
$absent = max(0, $total - $attended);

/* Attendance rate includes Present and Late */
$rate = $total > 0
    ? (int)round(($attended / $total) * 100)
    : 0;


/* Recent attendance for this student only. */
$q = $pdo->prepare("
    SELECT attendance_date, status, created_at
    FROM attendance
    WHERE user_id = ?
    ORDER BY attendance_date DESC
    LIMIT 8
");
$q->execute([$userId]);
$records = $q->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/../includes/header.php';
?>

<style>
/* SMARTATTEND PREMIUM DASHBOARD */

.sa-page {
    --sa-primary: #635bff;
    --sa-dark: #151b35;
    --sa-muted: #7d849c;
    --sa-border: rgba(130,140,180,.15);
    color: var(--sa-dark);
    padding-bottom: 35px;
}

.sa-page * {
    box-sizing: border-box;
}

.sa-page a {
    text-decoration: none;
}

.sa-hero {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 30px;
    padding: 42px;
    min-height: 265px;
    border-radius: 25px;
    color: white;
    background: linear-gradient(120deg, #171d42, #34318b 55%, #695eff);
    box-shadow: 0 18px 45px rgba(65, 61, 170, .23);
    animation: saEntrance .8s ease both;
}

.sa-hero::before,
.sa-hero::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    z-index: -1;
    pointer-events: none;
}

.sa-hero::before {
    width: 300px;
    height: 300px;
    right: 10%;
    top: -170px;
    background: rgba(255,255,255,.12);
    animation: saFloat 7s ease-in-out infinite;
}

.sa-hero::after {
    width: 220px;
    height: 220px;
    right: -60px;
    bottom: -145px;
    background: rgba(116, 224, 255, .17);
    animation: saFloat 8s ease-in-out infinite reverse;
}

.sa-hero-content {
    position: relative;
    z-index: 2;
    max-width: 600px;
}

.sa-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 13px;
    border: 1px solid rgba(255,255,255,.23);
    border-radius: 30px;
    background: rgba(255,255,255,.10);
    color: #e2e7ff;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.5px;
}

.sa-live-dot {
    width: 7px;
    height: 7px;
    background: #64f5bc;
    border-radius: 50%;
    box-shadow: 0 0 12px #64f5bc;
    animation: saPulse 1.8s infinite;
}

.sa-hero h1 {
    color: white;
    font-size: clamp(27px, 4vw, 39px);
    font-weight: 800;
    margin: 19px 0 10px;
    letter-spacing: -.8px;
}

.sa-hero p {
    color: rgba(255,255,255,.76);
    font-size: 14px;
    line-height: 1.8;
    margin: 0 0 24px;
}

.sa-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.sa-btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 9px;
    padding: 13px 20px;
    border-radius: 12px;
    font-size: 13px;
    font-weight: 700;
    transition: .3s ease;
}

.sa-btn:hover {
    transform: translateY(-4px);
}

.sa-btn-primary {
    background: white;
    color: #37318e !important;
    box-shadow: 0 8px 20px rgba(0,0,0,.13);
}

.sa-btn-secondary {
    border: 1px solid rgba(255,255,255,.32);
    background: rgba(255,255,255,.09);
    color: white !important;
}

.sa-profile-card {
    position: relative;
    z-index: 2;
    width: 190px;
    min-width: 190px;
    padding: 17px;
    text-align: center;
    border-radius: 22px;
    border: 1px solid rgba(255,255,255,.25);
    background: rgba(255,255,255,.13);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    box-shadow: 0 15px 35px rgba(0,0,0,.13);
    transition: transform .18s ease, box-shadow .3s ease;
    transform-style: preserve-3d;
}

.sa-profile-card:hover {
    box-shadow: 0 22px 45px rgba(0,0,0,.25);
}

.sa-photo-wrap {
    width: 112px;
    height: 112px;
    margin: 0 auto 12px;
    padding: 4px;
    border-radius: 50%;
    background: linear-gradient(135deg, #fff, #8be7ff, #b8aaff);
    box-shadow: 0 0 25px rgba(255,255,255,.28);
}

.sa-photo {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
    border: 3px solid #fff;
}

.sa-photo-fallback {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    border-radius: 50%;
    background: #fff;
    color: #635bff;
    font-size: 38px;
    font-weight: 800;
}

.sa-profile-name {
    color: white;
    font-weight: 800;
    font-size: 15px;
    overflow-wrap: anywhere;
}

.sa-profile-id {
    color: rgba(255,255,255,.72);
    font-size: 11px;
    margin-top: 5px;
}

/* STATISTICS */

.sa-section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin: 30px 0 17px;
}

.sa-section-heading h3 {
    font-size: 19px;
    font-weight: 800;
    margin: 0;
    color: var(--sa-dark);
}

.sa-section-heading p {
    font-size: 12px;
    color: var(--sa-muted);
    margin: 5px 0 0;
}

.sa-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
}

.sa-stat {
    position: relative;
    overflow: hidden;
    padding: 21px;
    min-height: 145px;
    border: 1px solid var(--sa-border);
    border-radius: 19px;
    background: #fff;
    box-shadow: 0 7px 24px rgba(30,40,80,.045);
    transition: transform .35s ease, box-shadow .35s ease;
}

.sa-stat:hover {
    transform: translateY(-7px);
    box-shadow: 0 16px 35px rgba(30,40,80,.11);
}

.sa-stat::after {
    content: "";
    position: absolute;
    width: 95px;
    height: 95px;
    right: -35px;
    top: -35px;
    border-radius: 50%;
    background: var(--sa-tint);
}

.sa-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.sa-stat-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    border-radius: 13px;
    color: var(--sa-color);
    background: var(--sa-tint);
    font-size: 19px;
    font-weight: 800;
}

.sa-stat-label {
    margin-top: 17px;
    color: var(--sa-muted);
    font-size: 12px;
    font-weight: 600;
}

.sa-stat-number {
    margin-top: 4px;
    font-size: 30px;
    font-weight: 850;
    color: var(--sa-dark);
    letter-spacing: -.8px;
}

.sa-purple {
    --sa-color: #635bff;
    --sa-tint: #eeedff;
}

.sa-green {
    --sa-color: #13aa78;
    --sa-tint: #e4fbf1;
}

.sa-red {
    --sa-color: #ed6575;
    --sa-tint: #fff0f2;
}

.sa-blue {
    --sa-color: #2585e9;
    --sa-tint: #e9f4ff;
}

/* ATTENDANCE PANEL */

.sa-panel {
    margin-top: 28px;
    padding: 23px;
    border: 1px solid var(--sa-border);
    border-radius: 20px;
    background: white;
    box-shadow: 0 7px 24px rgba(30,40,80,.045);
}

.sa-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.sa-panel-head h3 {
    font-size: 18px;
    font-weight: 800;
    margin: 0;
}

.sa-student-badge {
    padding: 8px 13px;
    border-radius: 9px;
    background: #f0efff;
    color: #635bff;
    font-size: 12px;
    font-weight: 700;
}

.sa-table-wrap {
    overflow-x: auto;
}

.sa-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0 8px;
    min-width: 530px;
}

.sa-table th {
    padding: 12px 15px;
    color: #8b91a6;
    text-align: left;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .8px;
}

.sa-table td {
    padding: 15px;
    font-size: 13px;
    color: #454d67;
    background: #f8f9fd;
    transition: background .25s ease;
}

.sa-table tr td:first-child {
    border-radius: 10px 0 0 10px;
    font-weight: 700;
}

.sa-table tr td:last-child {
    border-radius: 0 10px 10px 0;
}

.sa-table tbody tr:hover td {
    background: #efefff;
}

.sa-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    background: #e3f9ee;
    color: #129467;
    font-size: 11px;
    font-weight: 800;
}

.sa-status.absent {
    background: #fff0f1;
    color: #df5263;
}

.sa-status.other {
    background: #eef1ff;
    color: #635bff;
}

.sa-empty {
    padding: 35px 15px !important;
    text-align: center;
    color: #9299ad !important;
}

/* ATTENDANCE RATE */

.sa-rate-box {
    display: flex;
    align-items: center;
    gap: 22px;
    margin-top: 22px;
    padding: 19px;
    border-radius: 16px;
    background: linear-gradient(110deg, #f4f3ff, #f0f8ff);
}

.sa-rate-circle {
    display: grid;
    place-items: center;
    width: 75px;
    height: 75px;
    flex-shrink: 0;
    border-radius: 50%;
    background: conic-gradient(
        #635bff var(--rate),
        #deddf5 var(--rate)
    );
    position: relative;
}

.sa-rate-circle::before {
    content: "";
    position: absolute;
    width: 59px;
    height: 59px;
    border-radius: 50%;
    background: white;
}

.sa-rate-circle span {
    z-index: 1;
    font-size: 14px;
    font-weight: 850;
    color: #38318f;
}

.sa-rate-info strong {
    display: block;
    font-size: 14px;
    color: #252b49;
}

.sa-rate-info p {
    margin: 5px 0 0;
    color: #8289a0;
    font-size: 12px;
}

/* ANIMATIONS */

.sa-reveal {
    opacity: 0;
    transform: translateY(22px);
    transition: opacity .7s ease, transform .7s ease;
}

.sa-reveal.sa-visible {
    opacity: 1;
    transform: translateY(0);
}

@keyframes saEntrance {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

@keyframes saFloat {
    0%, 100% { transform: translateY(0) rotate(0deg); }
    50% { transform: translateY(18px) rotate(12deg); }
}

@keyframes saPulse {
    0%, 100% { opacity: 1; }
    50% { opacity: .35; }
}

/* RESPONSIVE */

@media(max-width:850px) {
    .sa-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .sa-hero {
        padding: 30px;
    }
}

@media(max-width:600px) {
    .sa-hero {
        flex-direction: column-reverse;
        text-align: center;
        padding: 25px 18px;
        gap: 20px;
    }

    .sa-hero-content {
        width: 100%;
    }

    .sa-actions {
        justify-content: center;
    }

    .sa-profile-card {
        width: 175px;
        min-width: 175px;
    }

    .sa-stats {
        gap: 11px;
    }

    .sa-stat {
        padding: 15px;
        min-height: 130px;
    }

    .sa-stat-number {
        font-size: 25px;
    }

    .sa-section-heading h3 {
        font-size: 17px;
    }

    .sa-panel {
        padding: 15px;
    }

    .sa-rate-box {
        gap: 14px;
    }
}

@media(prefers-reduced-motion: reduce) {
    .sa-page *,
    .sa-page *::before,
    .sa-page *::after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
    }
}
</style>

<div class="sa-page">

    <!-- PREMIUM WELCOME -->
    <section class="sa-hero">

        <div class="sa-hero-content">

            <div class="sa-eyebrow">
                <span class="sa-live-dot"></span>
                SMARTATTEND STUDENT PORTAL
            </div>

            <h1>
                Welcome, <?= h($firstName) ?>!
            </h1>

            <p>
                Welcome to your personal learning space.
                Track your attendance and manage your SmartAttend account.
            </p>

            <div class="sa-actions">

                <a class="sa-btn sa-btn-primary"
                   href="../attendance/scan.php">
                    <span>◉</span> Smart Launch
                </a>

                <a class="sa-btn sa-btn-secondary"
                   href="../logout.php">
                    <span>↗</span> Log Out
                </a>

            </div>

        </div>

        <!-- 3D PROFILE CARD -->
        <div class="sa-profile-card" id="saProfileCard">

            <div class="sa-photo-wrap">

                <?php if ($photoUrl !== ''): ?>

                    <img
                        src="<?= h($photoUrl) ?>"
                        alt="Student Profile"
                        class="sa-photo"
                    >

                <?php else: ?>

                    <div class="sa-photo-fallback">
                        <?= h(strtoupper(substr($firstName, 0, 1))) ?>
                    </div>

                <?php endif; ?>

            </div>

            <div class="sa-profile-name">
                <?= h($fullName) ?>
            </div>

            <div class="sa-profile-id">
                ID: <?= h($userId) ?>
            </div>

        </div>

    </section>

    <!-- STATISTICS -->
    <div class="sa-section-heading sa-reveal">
        <div>
            <h3>Attendance Overview</h3>
            <p>Your attendance performance at a glance</p>
        </div>
    </div>

    <section class="sa-stats">

        <div class="sa-stat sa-purple sa-reveal">
            <div class="sa-stat-top">
                <div class="sa-stat-icon">▦</div>
            </div>
            <div class="sa-stat-label">Total Classes</div>
            <div class="sa-stat-number" data-count="<?= $total ?>">0</div>
        </div>

        <div class="sa-stat sa-green sa-reveal">
            <div class="sa-stat-top">
                <div class="sa-stat-icon">✓</div>
            </div>
            <div class="sa-stat-label">Present</div>
            <div class="sa-stat-number" data-count="<?= $present ?>">0</div>
        </div>

        <div class="sa-stat sa-red sa-reveal">
            <div class="sa-stat-top">
                <div class="sa-stat-icon">×</div>
            </div>
            <div class="sa-stat-label">Absent</div>
            <div class="sa-stat-number" data-count="<?= $absent ?>">0</div>
        </div>

        <div class="sa-stat sa-blue sa-reveal">
            <div class="sa-stat-top">
                <div class="sa-stat-icon">%</div>
            </div>
            <div class="sa-stat-label">Attendance Rate</div>
            <div class="sa-stat-number">
                <span data-count="<?= $rate ?>">0</span>%
            </div>
        </div>

    </section>

    <!-- ATTENDANCE HISTORY -->
    <section class="sa-panel sa-reveal">

        <div class="sa-panel-head">

            <h3>Recent Attendance Activity</h3>

            <span class="sa-student-badge">
                <?= h($userId) ?>
            </span>

        </div>

        <div class="sa-table-wrap">

            <table class="sa-table">

                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Recorded At</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$records): ?>

                    <tr>
                        <td colspan="3" class="sa-empty">
                            No attendance records available yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($records as $r): ?>

                        <?php
                        $status = strtolower(trim((string)$r['status']));

                        $statusClass = $status === 'present'
                            ? ''
                            : ($status === 'absent' ? 'absent' : 'other');
                        ?>

                        <tr>

                            <td>
                                <?= h($r['attendance_date']) ?>
                            </td>

                            <td>
                                <span class="sa-status <?= $statusClass ?>">
                                    <?= h($r['status']) ?>
                                </span>
                            </td>

                            <td>
                                <?= h($r['created_at']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- ATTENDANCE RATE -->
        <div class="sa-rate-box">

            <div class="sa-rate-circle"
                 style="--rate: <?= $rate ?>%">

                <span><?= $rate ?>%</span>

            </div>

            <div class="sa-rate-info">

                <strong>Your Attendance Performance</strong>

                <p>
                    You have attended <?= $present ?>
                    out of <?= $total ?> recorded classes.
                </p>

            </div>

        </div>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Scroll reveal animation
    const revealItems = document.querySelectorAll('.sa-reveal');

    if ('IntersectionObserver' in window) {

        const observer = new IntersectionObserver(function(entries) {

            entries.forEach(function(entry) {

                if (entry.isIntersecting) {
                    entry.target.classList.add('sa-visible');
                    observer.unobserve(entry.target);
                }

            });

        }, {
            threshold: 0.12
        });

        revealItems.forEach(function(item) {
            observer.observe(item);
        });

    } else {
        revealItems.forEach(function(item) {
            item.classList.add('sa-visible');
        });
    }

    // Animated number counter
    const counters = document.querySelectorAll('[data-count]');

    function animateCounter(element) {

        const target = Number(element.dataset.count) || 0;
        const duration = 1100;
        const startTime = performance.now();

        function update(now) {

            const progress = Math.min((now - startTime) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);

            element.textContent = Math.round(target * eased);

            if (progress < 1) {
                requestAnimationFrame(update);
            } else {
                element.textContent = target;
            }

        }

        requestAnimationFrame(update);
    }

    const counterObserver = new IntersectionObserver(function(entries) {

        entries.forEach(function(entry) {

            if (entry.isIntersecting) {
                animateCounter(entry.target);
                counterObserver.unobserve(entry.target);
            }

        });

    }, {
        threshold: 0.5
    });

    counters.forEach(function(counter) {
        counterObserver.observe(counter);
    });

    // 3D profile card mouse movement
    const profileCard = document.getElementById('saProfileCard');

    if (
        profileCard &&
        window.matchMedia('(hover: hover) and (pointer: fine)').matches
    ) {

        profileCard.addEventListener('mousemove', function(event) {

            const rect = profileCard.getBoundingClientRect();

            const x = event.clientX - rect.left;
            const y = event.clientY - rect.top;

            const rotateY = ((x / rect.width) - 0.5) * 14;
            const rotateX = ((0.5 - y / rect.height) * 14);

            profileCard.style.transform =
                `perspective(800px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) scale(1.035)`;

        });

        profileCard.addEventListener('mouseleave', function() {
            profileCard.style.transform =
                'perspective(800px) rotateX(0) rotateY(0) scale(1)';
        });

    }

});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
