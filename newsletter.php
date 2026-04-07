<?php
/**
 * Fichima Medical Admin — admin/newsletter.php
 * Manage newsletter subscribers — view, search, delete, CSV export.
 */

require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Newsletter Subscribers';
$activePage = 'newsletter';

/* ─── CSV EXPORT ─────────────────────────────────────────── */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    try {
        $stmt = $pdo->query("
            SELECT email, is_active, created_at
            FROM newsletter_subscribers
            ORDER BY created_at DESC
        ");
        $rows = $stmt->fetchAll();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="newsletter_subscribers_' . date('Ymd_His') . '.csv"');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Email', 'Active', 'Subscribed Date']);
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['email'],
                $row['is_active'] ? 'Yes' : 'No',
                date('Y-m-d H:i', strtotime($row['created_at'])),
            ]);
        }
        fclose($out);
        exit;
    } catch (PDOException $e) {
        error_log('[Newsletter Export] ' . $e->getMessage());
    }
}

/* ─── HANDLE ACTIONS ─────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $subId  = (int)($_POST['sub_id'] ?? 0);

    if ($action === 'delete' && $subId > 0) {
        try {
            $pdo->prepare("DELETE FROM newsletter_subscribers WHERE id=:id")->execute([':id' => $subId]);
            $_SESSION['flash_success'] = 'Subscriber removed.';
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = 'Could not delete subscriber.';
        }
        header('Location: newsletter.php');
        exit;
    }

    if ($action === 'delete_bulk') {
        $ids = array_map('intval', (array)($_POST['selected_ids'] ?? []));
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            try {
                $stmt = $pdo->prepare("DELETE FROM newsletter_subscribers WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $_SESSION['flash_success'] = count($ids) . ' subscriber(s) removed.';
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = 'Bulk delete failed.';
            }
        }
        header('Location: newsletter.php');
        exit;
    }
}

/* ─── STATS ──────────────────────────────────────────────── */
$stats = ['total' => 0, 'active' => 0, 'inactive' => 0, 'this_month' => 0];
try {
    $s = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(is_active = 1) AS active,
            SUM(is_active = 0) AS inactive,
            SUM(created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')) AS this_month
        FROM newsletter_subscribers
    ");
    $row = $s->fetch();
    $stats = array_merge($stats, $row);
} catch (PDOException $e) {}

/* ─── PAGINATION & SEARCH ────────────────────────────────── */
$search  = trim($_GET['q']      ?? '');
$active  = $_GET['active']      ?? '';
$perPage = 25;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$where  = ['1=1'];
$params = [];
if ($search) {
    $where[]   = 'email LIKE :s';
    $params[':s'] = '%' . $search . '%';
}
if ($active !== '') {
    $where[]    = 'is_active = :a';
    $params[':a'] = (int)$active;
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

$total = 0;
$subscribers = [];
try {
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM newsletter_subscribers $whereSQL");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $perPage));

    $stmt = $pdo->prepare("
        SELECT id, email, is_active, ip_address, created_at
        FROM newsletter_subscribers
        $whereSQL
        ORDER BY created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $subscribers = $stmt->fetchAll();
} catch (PDOException $e) { error_log($e->getMessage()); }

include 'header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Newsletter Subscribers</h1>
    <p class="page-header__sub"><?= number_format($stats['total']) ?> total subscribers</p>
  </div>
  <div class="page-header__actions">
    <a href="newsletter.php?export=csv" class="btn btn--ghost">
      <i class="fa-solid fa-file-csv"></i> Export CSV
    </a>
  </div>
</div>

<!-- Stats row -->
<div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:20px">
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--blue"><i class="fa-solid fa-envelope"></i></div>
    <div><div class="stat-card__value"><?= number_format($stats['total']) ?></div><div class="stat-card__label">Total</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--green"><i class="fa-solid fa-check-circle"></i></div>
    <div><div class="stat-card__value"><?= number_format($stats['active']) ?></div><div class="stat-card__label">Active</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--red"><i class="fa-solid fa-ban"></i></div>
    <div><div class="stat-card__value"><?= number_format($stats['inactive']) ?></div><div class="stat-card__label">Unsubscribed</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--amber"><i class="fa-solid fa-calendar-plus"></i></div>
    <div><div class="stat-card__value"><?= number_format($stats['this_month']) ?></div><div class="stat-card__label">This Month</div></div>
  </div>
</div>

<form method="GET" action="newsletter.php" class="filter-bar">
  <div class="search-wrap">
    <i class="fa-solid fa-magnifying-glass search-icon"></i>
    <input type="text" name="q" class="form-control" placeholder="Search email…"
           value="<?= htmlspecialchars($search) ?>" />
  </div>
  <select name="active" class="form-select" style="max-width:160px">
    <option value="">All Statuses</option>
    <option value="1" <?= $active === '1' ? 'selected' : '' ?>>Active</option>
    <option value="0" <?= $active === '0' ? 'selected' : '' ?>>Unsubscribed</option>
  </select>
  <button type="submit" class="btn btn--ghost"><i class="fa-solid fa-filter"></i> Filter</button>
  <?php if ($search || $active !== ''): ?>
    <a href="newsletter.php" class="btn btn--ghost"><i class="fa-solid fa-rotate-left"></i> Reset</a>
  <?php endif; ?>
</form>

<form method="POST" action="newsletter.php" id="bulk-form">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="delete_bulk" />

  <div class="card">
    <div class="card__header">
      <span class="card__title"><i class="fa-solid fa-envelope-open-text"></i> Subscribers</span>
      <button type="submit" class="btn btn--sm btn--outline-danger" id="bulk-delete-btn"
              disabled onclick="return confirm('Delete selected subscribers?')">
        <i class="fa-solid fa-trash-can"></i> Delete Selected
      </button>
    </div>
    <div class="table-wrap" style="border:none;border-radius:0">
      <table class="data-table">
        <thead>
          <tr>
            <th><input type="checkbox" id="select-all" title="Select all" /></th>
            <th>#</th>
            <th>Email</th>
            <th>Status</th>
            <th>IP Address</th>
            <th>Subscribed</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($subscribers)): ?>
            <tr><td colspan="7">
              <div class="empty-state">
                <i class="fa-solid fa-envelope"></i>
                <p>No subscribers found.</p>
              </div>
            </td></tr>
          <?php else: ?>
          <?php foreach ($subscribers as $sub): ?>
          <tr id="sub-row-<?= (int)$sub['id'] ?>">
            <td>
              <input type="checkbox" class="row-checkbox" name="selected_ids[]"
                     value="<?= (int)$sub['id'] ?>" />
            </td>
            <td class="text-muted fs-sm"><?= (int)$sub['id'] ?></td>
            <td><strong><?= htmlspecialchars($sub['email']) ?></strong></td>
            <td>
              <span class="badge <?= $sub['is_active'] ? 'badge--success' : 'badge--danger' ?>">
                <?= $sub['is_active'] ? 'Subscribed' : 'Unsubscribed' ?>
              </span>
            </td>
            <td class="text-muted fs-sm"><?= htmlspecialchars($sub['ip_address'] ?? '—') ?></td>
            <td class="text-muted fs-sm"><?= date('d M Y, H:i', strtotime($sub['created_at'])) ?></td>
            <td>
              <!-- Single delete via separate form -->
              <form method="POST" action="newsletter.php" style="display:inline"
                    onsubmit="return confirm('Remove this subscriber?')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete" />
                <input type="hidden" name="sub_id" value="<?= (int)$sub['id'] ?>" />
                <button type="submit" class="btn btn--sm btn--outline-danger" title="Remove">
                  <i class="fa-solid fa-trash-can"></i>
                </button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if (!empty($totalPages) && $totalPages > 1): ?>
    <div class="card__footer">
      <div class="pagination">
        <span class="pagination__info">
          Showing <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $perPage, $total)) ?>
          of <?= number_format($total) ?>
        </span>
        <div class="pagination__controls">
          <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
            <a href="newsletter.php?page=<?= $i ?>&q=<?= urlencode($search) ?>&active=<?= urlencode($active) ?>"
               class="pagination__btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
          <?php endfor; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</form>

<script>
// Enable/disable bulk delete button based on checkbox selection
document.addEventListener('change', e => {
  if (e.target.classList.contains('row-checkbox') || e.target.id === 'select-all') {
    const anyChecked = document.querySelectorAll('.row-checkbox:checked').length > 0;
    const btn = document.getElementById('bulk-delete-btn');
    if (btn) btn.disabled = !anyChecked;
  }
});
</script>

<?php include 'footer.php'; ?>
