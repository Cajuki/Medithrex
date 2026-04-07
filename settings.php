<?php
/**
 * Fichima Medical Admin — admin/settings.php
 * Site settings with DB-backed key-value store, and password change.
 */

require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Settings';
$activePage = 'settings';
$errors     = [];
$tab        = $_GET['tab'] ?? 'general';

/* ─── ENSURE SETTINGS TABLE ──────────────────────────────── */
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `site_settings` (
            `setting_key`   VARCHAR(80)  NOT NULL,
            `setting_value` TEXT         DEFAULT NULL,
            `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
} catch (PDOException $e) { error_log($e->getMessage()); }

/* ─── LOAD ALL SETTINGS ──────────────────────────────────── */
$settings = [];
try {
    $rows = $pdo->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll();
    foreach ($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];
} catch (PDOException $e) {}

function getSetting(array &$s, string $key, string $default = ''): string {
    return $s[$key] ?? $default;
}

function saveSetting(PDO $pdo, string $key, string $value): void {
    $stmt = $pdo->prepare("
        INSERT INTO site_settings (setting_key, setting_value)
        VALUES (:k, :v)
        ON DUPLICATE KEY UPDATE setting_value=:v2, updated_at=NOW()
    ");
    $stmt->execute([':k' => $key, ':v' => $value, ':v2' => $value]);
}

/* ─── HANDLE GENERAL SETTINGS FORM ──────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['form_action'] ?? '';

    if ($action === 'general') {
        $keys = [
            'site_name', 'site_tagline', 'contact_email',
            'contact_phone', 'contact_address', 'currency',
            'orders_email', 'maintenance_mode',
        ];
        try {
            foreach ($keys as $k) {
                $val = trim($_POST[$k] ?? '');
                saveSetting($pdo, $k, $val);
                $settings[$k] = $val;
            }
            $_SESSION['flash_success'] = 'Settings saved successfully.';
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = 'Could not save settings.';
        }
    }

    if ($action === 'password') {
        $currentPw = $_POST['current_password'] ?? '';
        $newPw     = $_POST['new_password']     ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';
        $adminId   = (int)currentAdmin()['id'];

        if (strlen($newPw) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        } elseif ($newPw !== $confirmPw) {
            $errors[] = 'New passwords do not match.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT password FROM users WHERE id=:id LIMIT 1");
                $stmt->execute([':id' => $adminId]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($currentPw, $user['password'])) {
                    $errors[] = 'Current password is incorrect.';
                } else {
                    $hash = password_hash($newPw, PASSWORD_BCRYPT, ['cost' => 12]);
                    $upd  = $pdo->prepare("UPDATE users SET password=:pw, updated_at=NOW() WHERE id=:id");
                    $upd->execute([':pw' => $hash, ':id' => $adminId]);
                    $_SESSION['flash_success'] = 'Password changed successfully.';
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $errors[] = 'Could not update password.';
            }
        }
        $tab = 'password';
    }
}

include 'header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Settings</h1>
    <p class="page-header__sub">Manage site configuration and your admin account.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert--error mb-20">
    <i class="fa-solid fa-circle-exclamation"></i>
    <div><?php foreach ($errors as $e) echo '<div>' . htmlspecialchars($e) . '</div>'; ?></div>
  </div>
<?php endif; ?>

<!-- Tabs -->
<div style="display:flex;gap:4px;margin-bottom:20px;border-bottom:2px solid var(--border);padding-bottom:0">
  <?php
  $tabs = ['general' => ['icon'=>'fa-gear','label'=>'General'], 'password' => ['icon'=>'fa-lock','label'=>'Change Password']];
  foreach ($tabs as $key => $info): ?>
  <a href="settings.php?tab=<?= $key ?>"
     style="display:flex;align-items:center;gap:6px;padding:10px 18px;font-size:.875rem;font-weight:600;
            border-radius:8px 8px 0 0;color:<?= $tab===$key ? 'var(--primary)' : 'var(--text-muted)' ?>;
            background:<?= $tab===$key ? 'var(--primary-light)' : 'transparent' ?>;
            border-bottom:2px solid <?= $tab===$key ? 'var(--primary)' : 'transparent' ?>;
            margin-bottom:-2px;text-decoration:none;transition:all .15s">
    <i class="fa-solid <?= $info['icon'] ?>"></i> <?= $info['label'] ?>
  </a>
  <?php endforeach; ?>
</div>


<?php if ($tab === 'general'): ?>
<!-- GENERAL SETTINGS -->
<form method="POST" action="settings.php?tab=general">
  <?= csrfField() ?>
  <input type="hidden" name="form_action" value="general" />

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">

    <div class="card">
      <div class="card__header"><span class="card__title"><i class="fa-solid fa-building"></i> Site Identity</span></div>
      <div class="card__body">
        <div class="form-grid" style="gap:16px">
          <div class="form-group">
            <label class="form-label" for="site_name">Site Name</label>
            <input type="text" id="site_name" name="site_name" class="form-control"
                   value="<?= htmlspecialchars(getSetting($settings,'site_name','Fichima Medical')) ?>" />
          </div>
          <div class="form-group">
            <label class="form-label" for="site_tagline">Tagline</label>
            <input type="text" id="site_tagline" name="site_tagline" class="form-control"
                   value="<?= htmlspecialchars(getSetting($settings,'site_tagline','Advanced Medical Equipment')) ?>" />
          </div>
          <div class="form-group">
            <label class="form-label" for="currency">Currency</label>
            <select id="currency" name="currency" class="form-select">
              <?php foreach (['KSh'=>'KSh — Kenyan Shilling','USD'=>'USD — US Dollar','EUR'=>'EUR — Euro','GBP'=>'GBP — British Pound'] as $val => $label): ?>
                <option value="<?= $val ?>" <?= getSetting($settings,'currency','KSh') === $val ? 'selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:.875rem;font-weight:500;margin-top:24px">
              <input type="checkbox" name="maintenance_mode" value="1"
                     <?= getSetting($settings,'maintenance_mode') === '1' ? 'checked' : '' ?> />
              Maintenance Mode
            </label>
            <span class="form-hint">Visitors will see a maintenance page.</span>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card__header"><span class="card__title"><i class="fa-solid fa-address-book"></i> Contact Information</span></div>
      <div class="card__body">
        <div class="form-grid" style="gap:16px">
          <div class="form-group">
            <label class="form-label" for="contact_email">Contact Email</label>
            <input type="email" id="contact_email" name="contact_email" class="form-control"
                   value="<?= htmlspecialchars(getSetting($settings,'contact_email','info@fichimamedical.com')) ?>" />
          </div>
          <div class="form-group">
            <label class="form-label" for="orders_email">Orders / Quotes Email</label>
            <input type="email" id="orders_email" name="orders_email" class="form-control"
                   value="<?= htmlspecialchars(getSetting($settings,'orders_email','orders@fichimamedical.com')) ?>" />
          </div>
          <div class="form-group">
            <label class="form-label" for="contact_phone">Phone Number</label>
            <input type="text" id="contact_phone" name="contact_phone" class="form-control"
                   value="<?= htmlspecialchars(getSetting($settings,'contact_phone','+254 700 000 000')) ?>" />
          </div>
          <div class="form-group">
            <label class="form-label" for="contact_address">Address</label>
            <textarea id="contact_address" name="contact_address" class="form-textarea" rows="3"><?= htmlspecialchars(getSetting($settings,'contact_address','Westlands, Nairobi, Kenya')) ?></textarea>
          </div>
        </div>
      </div>
    </div>

  </div>

  <div style="margin-top:20px">
    <button type="submit" class="btn btn--primary btn--lg">
      <i class="fa-solid fa-save"></i> Save Settings
    </button>
  </div>
</form>


<?php elseif ($tab === 'password'): ?>
<!-- CHANGE PASSWORD -->
<div style="max-width:480px">
  <form method="POST" action="settings.php?tab=password">
    <?= csrfField() ?>
    <input type="hidden" name="form_action" value="password" />
    <div class="card">
      <div class="card__header"><span class="card__title"><i class="fa-solid fa-lock"></i> Change Password</span></div>
      <div class="card__body" style="display:flex;flex-direction:column;gap:16px">
        <div class="form-group">
          <label class="form-label" for="current_password">Current Password <span class="req">*</span></label>
          <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password" />
        </div>
        <div class="form-group">
          <label class="form-label" for="new_password">New Password <span class="req">*</span></label>
          <input type="password" id="new_password" name="new_password" class="form-control" required autocomplete="new-password" minlength="8" />
          <span class="form-hint">Minimum 8 characters.</span>
        </div>
        <div class="form-group">
          <label class="form-label" for="confirm_password">Confirm New Password <span class="req">*</span></label>
          <input type="password" id="confirm_password" name="confirm_password" class="form-control" required autocomplete="new-password" />
        </div>
      </div>
      <div class="card__footer">
        <button type="submit" class="btn btn--primary">
          <i class="fa-solid fa-lock"></i> Update Password
        </button>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>

<?php include 'footer.php'; ?>
