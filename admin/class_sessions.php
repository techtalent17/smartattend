<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

date_default_timezone_set('Asia/Dhaka');
$pageTitle = 'Class Schedule Management';
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'create') {
                $date = trim((string)($_POST['class_date'] ?? ''));
                $title = trim((string)($_POST['title'] ?? ''));
                $parsed = DateTime::createFromFormat('!Y-m-d', $date);
                if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                    throw new RuntimeException('Please select a valid class date.');
                }
                if ($title === '') $title = 'Regular Class';
                if (strlen($title) > 120) throw new RuntimeException('Class title must be 120 characters or fewer.');
                $stmt = $pdo->prepare("INSERT INTO class_sessions (class_date, title, status) VALUES (?, ?, 'scheduled')");
                $stmt->execute([$date, $title]);
                $success = 'Class session added successfully.';
            } elseif ($action === 'toggle') {
                $id = (int)($_POST['session_id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE class_sessions SET status = IF(status = 'scheduled', 'cancelled', 'scheduled') WHERE id = ?");
                $stmt->execute([$id]);
                if (!$stmt->rowCount()) throw new RuntimeException('Class session was not found or no change was needed.');
                $success = 'Class session status updated.';
            } else {
                throw new RuntimeException('Unknown request.');
            }
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        } catch (PDOException $e) {
            error_log('SmartAttend class session: ' . $e->getMessage());
            $error = $e->getCode() === '23000'
                ? 'A class session already exists for this date.'
                : 'Could not save the class session. Please check the database migration.';
        }
    }
}

$sessions = [];
$studentCount = 0;
try {
    $sessions = $pdo->query("
        SELECT id, class_date, title, status, created_at
        FROM class_sessions
        ORDER BY class_date DESC
        LIMIT 100
    ")->fetchAll(PDO::FETCH_ASSOC);
    $studentCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
} catch (PDOException $e) {
    error_log('SmartAttend class session list: ' . $e->getMessage());
    $error = $error ?: 'Class schedule table is unavailable. Apply the class schedule migration first.';
}

require __DIR__ . '/../includes/header.php';
?>
<style>
.cs-wrap{max-width:1100px;margin:0 auto;padding:10px 0 35px;color:#202743}
.cs-hero{padding:25px;border-radius:18px;background:linear-gradient(120deg,#171d42,#5147bd);color:#fff;margin-bottom:22px}
.cs-hero h1{margin:0 0 8px;color:#fff;font-size:26px}.cs-hero p{margin:0;color:#e1e4ff}
.cs-card{background:#fff;border:1px solid #e8eaf2;border-radius:16px;padding:22px;margin-bottom:20px;box-shadow:0 7px 24px rgba(30,40,80,.05)}
.cs-grid{display:grid;grid-template-columns:1fr 2fr auto;gap:14px;align-items:end}
.cs-field label{display:block;font-size:12px;font-weight:700;margin-bottom:7px;color:#59617a}
.cs-field input{width:100%;padding:12px;border:1px solid #dfe2ed;border-radius:9px;font:inherit}
.cs-btn{border:0;border-radius:9px;padding:12px 17px;background:#6258e8;color:white;font-weight:700;cursor:pointer}
.cs-btn.alt{background:#eef0ff;color:#5147bd}.cs-btn.cancel{background:#fff0f1;color:#c33d52}
.cs-alert{padding:12px 15px;border-radius:10px;margin-bottom:15px}.cs-ok{background:#e9fbf2;color:#08794e}.cs-error{background:#fff0f1;color:#b52d43}
.cs-meta{font-size:13px;color:#788099;margin:0 0 15px}
.cs-table{width:100%;border-collapse:collapse}.cs-table th,.cs-table td{text-align:left;padding:13px 10px;border-bottom:1px solid #edf0f6;font-size:13px}.cs-table th{color:#858ba0;font-size:11px;text-transform:uppercase}
.cs-pill{display:inline-block;padding:5px 9px;border-radius:20px;font-size:11px;font-weight:700}.cs-live{background:#e6faf0;color:#11835b}.cs-off{background:#fff0f1;color:#c33d52}
@media(max-width:700px){.cs-grid{grid-template-columns:1fr}.cs-table{min-width:650px}.cs-scroll{overflow:auto}.cs-hero{padding:20px}}
</style>
<section class="cs-wrap">
  <div class="cs-hero"><h1>Class Schedule Management</h1><p>Create the official class dates used to calculate student attendance. A scheduled class without an attendance entry is counted as Absent.</p></div>
  <?php if ($success): ?><div class="cs-alert cs-ok"><?= h($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="cs-alert cs-error"><?= h($error) ?></div><?php endif; ?>
  <div class="cs-card">
    <h2 style="margin:0 0 7px;font-size:19px">Add Class Session</h2>
    <p class="cs-meta">One session per date is supported by the current attendance database.</p>
    <form method="post" class="cs-grid">
      <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div class="cs-field"><label for="class_date">Class Date</label><input id="class_date" type="date" name="class_date" required></div>
      <div class="cs-field"><label for="title">Class Title</label><input id="title" type="text" name="title" maxlength="120" placeholder="e.g. Multimedia Lab"></div>
      <button class="cs-btn" type="submit">Add Session</button>
    </form>
  </div>
  <div class="cs-card">
    <h2 style="margin:0 0 7px;font-size:19px">Scheduled Sessions</h2>
    <p class="cs-meta"><?= count($sessions) ?> latest sessions shown · <?= number_format($studentCount) ?> registered students</p>
    <div class="cs-scroll"><table class="cs-table">
      <thead><tr><th>Date</th><th>Class</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php if (!$sessions): ?><tr><td colspan="4">No class sessions have been added yet.</td></tr><?php endif; ?>
      <?php foreach ($sessions as $session): ?>
        <tr>
          <td><?= h($session['class_date']) ?></td>
          <td><?= h($session['title']) ?></td>
          <td><span class="cs-pill <?= $session['status'] === 'scheduled' ? 'cs-live' : 'cs-off' ?>"><?= h(ucfirst($session['status'])) ?></span></td>
          <td><form method="post" style="margin:0"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="session_id" value="<?= (int)$session['id'] ?>"><button class="cs-btn <?= $session['status'] === 'scheduled' ? 'cancel' : 'alt' ?>" type="submit"><?= $session['status'] === 'scheduled' ? 'Cancel' : 'Restore' ?></button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
