<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pageTitle = 'Android App Updates';
$error = '';
$success = '';
if (empty($_SESSION['app_update_csrf'])) {
    $_SESSION['app_update_csrf'] = bin2hex(random_bytes(32));
}

try {
    $pdo->query("SELECT id FROM app_updates LIMIT 1");
} catch (PDOException $e) {
    http_response_code(500);
    exit('App update table is missing. Import database/app_updates.sql into the SmartAttend database, then reload this page.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['app_update_csrf'], $token)) {
        $error = 'Security check failed. Refresh the page and try again.';
    } else {
        $versionName = trim((string)($_POST['version_name'] ?? ''));
        $versionCode = filter_var($_POST['version_code'] ?? null, FILTER_VALIDATE_INT);
        $apkUrl = trim((string)($_POST['apk_url'] ?? ''));
        $notes = trim((string)($_POST['update_notes'] ?? ''));
        $force = isset($_POST['force_update']) ? 1 : 0;
        $minimum = filter_var($_POST['min_supported_version_code'] ?? 1, FILTER_VALIDATE_INT);
        $active = isset($_POST['is_active']) ? 1 : 0;

        $highestVersionCode = (int)$pdo->query("SELECT COALESCE(MAX(version_code), 0) FROM app_updates")->fetchColumn();

        if ($versionName === '' || strlen($versionName) > 32 || !$versionCode || $versionCode < 1) {
            $error = 'Enter a valid version name and positive version code.';
        } elseif ($versionCode <= $highestVersionCode) {
            $error = 'Version code must be greater than every previously published version.';
        } elseif (!filter_var($apkUrl, FILTER_VALIDATE_URL) || strtolower((string)parse_url($apkUrl, PHP_URL_SCHEME)) !== 'https') {
            $error = 'APK link must be a valid HTTPS URL.';
        } elseif ($minimum === false || $minimum < 1 || $minimum > $versionCode) {
            $error = 'Minimum supported version code must be between 1 and the new version code.';
        } elseif ($notes === '') {
            $error = 'Please enter update notes.';
        } else {
            try {
                $pdo->beginTransaction();
                if ($active) {
                    $pdo->exec("UPDATE app_updates SET is_active = 0 WHERE is_active = 1");
                }

                $stmt = $pdo->prepare("INSERT INTO app_updates
                    (version_name, version_code, apk_url, update_notes, force_update,
                     min_supported_version_code, is_active, published_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $versionName, $versionCode, $apkUrl, $notes, $force,
                    $minimum, $active, (int)($_SESSION['auth_user']['id'] ?? 0) ?: null
                ]);
                $pdo->commit();
                $success = 'Version ' . $versionName . ' has been published.';
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('SmartAttend app update publish: ' . $e->getMessage());
                $error = 'Could not publish this version. Check the database and try again.';
            }
        }
    }
}

$releases = $pdo->query("SELECT id, version_name, version_code, apk_url, update_notes,
    force_update, min_supported_version_code, is_active, created_at
    FROM app_updates ORDER BY version_code DESC, id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
$latest = $releases[0] ?? null;
require __DIR__ . '/../includes/header.php';
?>
<style>
.au-wrap{max-width:1100px;margin:28px auto;padding:0 16px;color:#172033;font-family:Arial,sans-serif}
.au-head{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:20px}
.au-head h1{margin:0;font-size:27px}.au-muted{color:#64748b;font-size:13px}
.au-card{background:#fff;border:1px solid #e5eaf2;border-radius:16px;padding:22px;margin-bottom:18px;box-shadow:0 8px 28px #1720330a}
.au-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}
.au-field label{display:block;font-size:12px;font-weight:700;margin:0 0 7px}
.au-field input,.au-field textarea{width:100%;padding:12px;border:1px solid #dce3ee;border-radius:9px;font:inherit;font-size:13px}
.au-field textarea{min-height:105px;resize:vertical}
.au-checks{display:flex;gap:20px;flex-wrap:wrap;margin:16px 0;font-size:13px}
.au-btn{border:0;border-radius:9px;padding:12px 18px;background:#5146d8;color:white;font-weight:700;cursor:pointer}
.au-alert{padding:12px 15px;border-radius:9px;margin-bottom:15px;font-size:13px}
.au-error{background:#fff0f0;color:#a52d36}.au-success{background:#eafaf1;color:#147444}
.au-table{width:100%;border-collapse:collapse;font-size:12px}.au-table th,.au-table td{text-align:left;padding:12px 9px;border-bottom:1px solid #edf0f5;vertical-align:top}
.au-table th{color:#64748b;background:#f8fafc}.au-pill{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef2ff;color:#4338ca;font-size:10px;font-weight:700}
.au-scroll{overflow-x:auto}
@media(max-width:650px){.au-grid{grid-template-columns:1fr}.au-card{padding:16px}.au-head h1{font-size:22px}}
</style>
<section class="au-wrap">
 <div class="au-head"><div><div class="au-muted">SMARTATTEND · ADMIN CONTROL</div><h1>Android Update Management</h1><p class="au-muted">Publish releases and control which app versions are supported.</p></div><a href="dashboard.php">← Admin Dashboard</a></div>
 <?php if ($error): ?><div class="au-alert au-error"><?= h($error) ?></div><?php endif; ?>
 <?php if ($success): ?><div class="au-alert au-success"><?= h($success) ?></div><?php endif; ?>
 <div class="au-card">
  <h2 style="margin:0 0 8px;font-size:18px">Publish a new version</h2>
  <p class="au-muted">Upload your signed APK to HTTPS hosting first, then paste its direct download URL below.</p>
  <form method="post">
   <input type="hidden" name="csrf_token" value="<?= h($_SESSION['app_update_csrf']) ?>">
   <div class="au-grid">
    <div class="au-field"><label>Version Name</label><input name="version_name" placeholder="1.3.0" maxlength="32" required></div>
    <div class="au-field"><label>Version Code</label><input name="version_code" type="number" min="1" placeholder="4" required></div>
    <div class="au-field" style="grid-column:1/-1"><label>APK Download Link (HTTPS)</label><input name="apk_url" type="url" placeholder="https://smartattend.xyz/downloads/smartattend.apk" required></div>
    <div class="au-field" style="grid-column:1/-1"><label>Update Notes</label><textarea name="update_notes" placeholder="What's new in this release?" required></textarea></div>
    <div class="au-field"><label>Minimum Supported Version Code</label><input name="min_supported_version_code" type="number" min="1" value="1" required></div>
   </div>
   <div class="au-checks">
    <label><input type="checkbox" name="force_update" value="1"> Force update (block older versions below minimum)</label>
    <label><input type="checkbox" name="is_active" value="1" checked> Publish as active release</label>
   </div>
   <button class="au-btn" type="submit">Publish Version</button>
  </form>
 </div>
 <div class="au-card">
  <h2 style="margin:0 0 14px;font-size:18px">Release history</h2>
  <?php if (!$releases): ?><p class="au-muted">No versions have been published yet.</p><?php else: ?>
  <div class="au-scroll"><table class="au-table"><thead><tr><th>Version</th><th>Code</th><th>Minimum</th><th>Update Mode</th><th>Status</th><th>Published</th></tr></thead><tbody>
  <?php foreach ($releases as $release): ?><tr>
   <td><strong><?= h($release['version_name']) ?></strong><br><a href="<?= h($release['apk_url']) ?>" target="_blank" rel="noopener">APK link</a><br><span class="au-muted"><?= h($release['update_notes']) ?></span></td>
   <td><?= (int)$release['version_code'] ?></td><td><?= (int)$release['min_supported_version_code'] ?></td>
   <td><?= (int)$release['force_update'] ? '<span class="au-pill">Force</span>' : 'Optional' ?></td>
   <td><?= (int)$release['is_active'] ? '<span class="au-pill">Active</span>' : 'Inactive' ?></td>
   <td><?= h($release['created_at']) ?></td>
  </tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
 </div>
 <p class="au-muted">Important: every APK update must use the same Android application ID and signing key as the installed app. Always increase versionCode. Do not uninstall the existing app to update it.</p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
