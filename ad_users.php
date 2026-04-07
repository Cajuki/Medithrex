<?php
/**
 * Fichima Medical Admin — admin/users.php
 */

require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Users';
$activePage = 'users';

/* ─── ACTIONS ────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $userId = (int)($_POST['user_id'] ?? 0);
    $self   = (int)currentAdmin()['id'];

    if ($userId === $self) {
        $_SESSION['flash_error'] = 'You cannot modify your own account from here.';
    } elseif ($action === 'toggle_role' && $userId > 0) {
        try {
            $u = $pdo->prepare("SELECT role FROM users WHERE id=:id LIMIT 1");
            $u->execute([':id' => $userId]);
            $user = $u->fetch();
            $newRole = $user['role'] === 'admin' ? 'user' : 'admin';
            $pdo->prepare("UPDATE users SET role=:role WHERE id=:id")->execute([':role'=>$newRole,':id'=>$userId]);
            $_SESSION['flash_success'] = "User #$userId role changed to $newRole.";
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $_SESSION['flash_error'] = 'Could not update role.';
        }
    } elseif ($action === 'toggle_active' && $userId > 0) {
        try {
            $u = $pdo->prepare("SELECT is_active FROM users WHERE id=:id LIMIT 1");
            $u->execute([':id' => $userId]);
            $user = $u->fetch();
            $newActive = $user['is_active'] ? 0 : 1;
            $pdo->prepare("UPDATE users SET is_active=:a WHERE id=:id")->execute([':a'=>$newActive,':id'=>$userId]);
            $_SESSION['flash_success'] = "User #$userId " . ($newActive ? 'activated' : 'deactivated') . '.';
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = 'Could not update user.';
        }
    } elseif ($action === 'delete' && $userId > 0) {
        try {
            $pdo->prepare("UPDATE users SET deleted_at=NOW() WHERE id=:id")->execute([':id' => $userId]);
            $_SESSION['flash_success'] = "User #$userId deleted.";
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = 'Could not delete user.';
        }
    }
    header('Location:ad_users.php');
    exit;
}

/* ─── FETCH ──────────────────────────────────────────────── */
$search  = trim($_GET['q'] ?? '');
$role    = trim($_GET['role'] ?? '');
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$where  = ['deleted_at IS NULL'];
$params = [];
if ($search) {
    $where[] = "(first_name LIKE :s OR last_name LIKE :s OR email LIKE :s)";
    $params[':s'] = '%' . $search . '%';
}
if ($role) {
    $where[] = 'role = :role';
    $params[':role'] = $role;
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

$total = 0;
$users = [];
try {
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM users $whereSQL");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $perPage));

    $stmt = $pdo->prepare("SELECT id,first_name,last_name,email,phone,role,is_active,created_at FROM users $whereSQL ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $users = $stmt->fetchAll();
} catch (PDOException $e) { error_log($e->getMessage()); }

include 'header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Users</h1>
    <p class="page-header__sub"><?= number_format($total) ?> registered users</p>
  </div>
</div>

<form method="GET" action="users.php" class="filter-bar">
  <div class="search-wrap">
    <i class="fa-solid fa-magnifying-glass search-icon"></i>
    <input type="text" name="q" class="form-control" placeholder="Search name or email…"
           value="<?= htmlspecialchars($search) ?>" />
  </div>
  <select name="role" class="form-select" style="max-width:140px">
    <option value="">All Roles</option>
    <option value="user"  <?= $role === 'user'  ? 'selected' : '' ?>>User</option>
    <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
  </select>
  <button type="submit" class="btn btn--ghost"><i class="fa-solid fa-filter"></i> Filter</button>
  <?php if ($search || $role): ?>
    <a href="users.php" class="btn btn--ghost"><i class="fa-solid fa-rotate-left"></i> Reset</a>
  <?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr><th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($users)): ?>
          <tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-users"></i><p>No users found.</p></div></td></tr>
        <?php else: ?>
        <?php foreach ($users as $u): ?>
        <?php $isSelf = (int)$u['id'] === (int)currentAdmin()['id']; ?>
        <tr>
          <td class="text-muted fs-sm"><?= (int)$u['id'] ?></td>
          <td>
            <div class="flex-center gap-8">
              <div style="width:32px;height:32px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.8rem;flex-shrink:0">
                <?= strtoupper(substr($u['first_name'], 0, 1)) ?>
              </div>
              <div>
                <div class="fw-700"><?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?></div>
                <div class="text-muted fs-sm"><?= htmlspecialchars($u['phone'] ?? '') ?></div>
              </div>
            </div>
          </td>
          <td><?= htmlspecialchars($u['email']) ?></td>
          <td>
            <span class="badge <?= $u['role'] === 'admin' ? 'badge--primary' : 'badge--grey' ?>">
              <?= ucfirst($u['role']) ?>
            </span>
          </td>
          <td>
            <span class="badge <?= $u['is_active'] ? 'badge--success' : 'badge--danger' ?>">
              <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
          </td>
          <td class="text-muted fs-sm"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
          <td>
            <?php if ($isSelf): ?>
              <span class="text-muted fs-sm">(You)</span>
            <?php else: ?>
            <div class="td-actions">
              <!-- Toggle role -->
              <form method="POST" action="ad_users.php" style="display:inline">
                <?= csrfField() ?>
                <input type="hidden" name="action"  value="toggle_role" />
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>" />
                <button type="submit" class="btn btn--sm btn--ghost" title="Toggle role">
                  <i class="fa-solid fa-user-gear"></i>
                  <?= $u['role'] === 'admin' ? 'Make User' : 'Make Admin' ?>
                </button>
              </form>
              <!-- Toggle active -->
              <form method="POST" action="ad_users.php" style="display:inline">
                <?= csrfField() ?>
                <input type="hidden" name="action"  value="toggle_active" />
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>" />
                <button type="submit" class="btn btn--sm btn--ghost" title="Toggle active">
                  <i class="fa-solid <?= $u['is_active'] ? 'fa-ban' : 'fa-check' ?>"></i>
                </button>
              </form>
              <!-- Delete -->
              <form method="POST" action="ad_users.php" style="display:inline"
                    onsubmit="return confirm('Permanently delete this user?')">
                <?= csrfField() ?>
                <input type="hidden" name="action"  value="delete" />
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>" />
                <button type="submit" class="btn btn--sm btn--outline-danger"><i class="fa-solid fa-trash-can"></i></button>
              </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include 'footer.php'; ?>
