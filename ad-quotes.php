<?php

require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Quote Requests';
$activePage = 'quotes';

$statusOptions = ['pending','reviewed','quoted','accepted','rejected','closed'];
$statusBadge   = [
    'pending'  => 'badge--warning',
    'reviewed' => 'badge--info',
    'quoted'   => 'badge--primary',
    'accepted' => 'badge--success',
    'rejected' => 'badge--danger',
    'closed'   => 'badge--grey',
];
$urgencyBadge  = [
    'standard'  => 'badge--grey',
    'urgent'    => 'badge--warning',
    'emergency' => 'badge--danger',
    'flexible'  => 'badge--info',
];

/* ─── HANDLE POST ACTIONS (admin notes save) ─────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $action  = $_POST['action'] ?? '';
    $quoteId = (int)($_POST['quote_id'] ?? 0);

    if ($action === 'save_notes' && $quoteId > 0) {
        $notes = trim($_POST['admin_notes'] ?? '');
        try {
            $pdo->prepare("UPDATE quote_requests SET admin_notes=:n, updated_at=NOW() WHERE id=:id")
                ->execute([':n' => $notes, ':id' => $quoteId]);
            $_SESSION['flash_success'] = 'Admin notes saved.';
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $_SESSION['flash_error'] = 'Could not save notes.';
        }
        header('Location: quotes.php?view=' . $quoteId);
        exit;
    }
}

/* ─── FILTERS & PAGINATION ───────────────────────────────── */
$search  = trim($_GET['q']      ?? '');
$status  = trim($_GET['status'] ?? '');
$urgency = trim($_GET['urgency'] ?? '');
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

/* ─── CHECK TABLES EXIST ─────────────────────────────────── */
$tableExists       = false;
$attachTableExists = false;
try {
    $chk = $pdo->query("SHOW TABLES LIKE 'quote_requests'");
    $tableExists = ($chk->rowCount() > 0);
    $chk2 = $pdo->query("SHOW TABLES LIKE 'quote_attachments'");
    $attachTableExists = ($chk2->rowCount() > 0);
} catch (PDOException $e) {}

/* ─── STATS (for summary bar) ────────────────────────────── */
$stats = ['total'=>0,'pending'=>0,'reviewed'=>0,'quoted'=>0,'accepted'=>0,'rejected'=>0,'closed'=>0];
if ($tableExists) {
    try {
        $s = $pdo->query("SELECT status, COUNT(*) cnt FROM quote_requests GROUP BY status");
        foreach ($s->fetchAll() as $row) {
            $stats['total'] += (int)$row['cnt'];
            if (isset($stats[$row['status']])) $stats[$row['status']] = (int)$row['cnt'];
        }
    } catch (PDOException $e) {}
}

/* ─── QUOTE LIST QUERY ───────────────────────────────────── */
$quotes     = [];
$total      = 0;
$totalPages = 1;

if ($tableExists) {
    $where  = ['1=1'];
    $params = [];

    if ($search) {
        $where[] = "(qr.first_name LIKE :s OR qr.last_name LIKE :s
                     OR qr.email LIKE :s OR qr.organisation LIKE :s
                     OR qr.reference LIKE :s OR qr.phone LIKE :s)";
        $params[':s'] = '%' . $search . '%';
    }
    if ($status) {
        $where[] = 'qr.status = :status';
        $params[':status'] = $status;
    }
    if ($urgency) {
        $where[] = 'qr.urgency = :urgency';
        $params[':urgency'] = $urgency;
    }
    $whereSQL = 'WHERE ' . implode(' AND ', $where);

    try {
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM quote_requests qr $whereSQL");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));

        /* Attach count and attachment count per quote */
        $attachSub = $attachTableExists
            ? "(SELECT COUNT(*) FROM quote_attachments qa WHERE qa.quote_request_id = qr.id) AS attach_count"
            : "0 AS attach_count";

        $stmt = $pdo->prepare("
            SELECT qr.id, qr.reference, qr.first_name, qr.last_name,
                   qr.email, qr.phone, qr.organisation, qr.org_type,
                   qr.country, qr.urgency, qr.delivery_date, qr.source,
                   qr.notes, qr.admin_notes, qr.status, qr.created_at,
                   (SELECT COUNT(*) FROM quote_request_items qi
                    WHERE qi.quote_request_id = qr.id) AS item_count,
                   $attachSub
            FROM quote_requests qr
            $whereSQL
            ORDER BY
                CASE qr.status WHEN 'pending' THEN 0 WHEN 'reviewed' THEN 1 ELSE 2 END ASC,
                qr.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
        $stmt->execute();
        $quotes = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[AdminQuotes] ' . $e->getMessage());
    }
}

/* ─── DETAIL VIEW (GET ?view=ID) ─────────────────────────── */
$detailQuote       = null;
$detailItems       = [];
$detailAttachments = [];
$viewId = (int)($_GET['view'] ?? 0);

if ($viewId > 0 && $tableExists) {
    try {
        $ds = $pdo->prepare("SELECT * FROM quote_requests WHERE id=:id LIMIT 1");
        $ds->execute([':id' => $viewId]);
        $detailQuote = $ds->fetch();

        if ($detailQuote) {
            $is = $pdo->prepare("
                SELECT * FROM quote_request_items
                WHERE quote_request_id=:id ORDER BY id ASC
            ");
            $is->execute([':id' => $viewId]);
            $detailItems = $is->fetchAll();

            if ($attachTableExists) {
                $as = $pdo->prepare("
                    SELECT * FROM quote_attachments
                    WHERE quote_request_id=:id ORDER BY id ASC
                ");
                $as->execute([':id' => $viewId]);
                $detailAttachments = $as->fetchAll();
            }
        }
    } catch (PDOException $e) {
        error_log('[AdminQuotes Detail] ' . $e->getMessage());
    }
}

/* Helper: build paginated URL preserving all filters */
function qUrl(array $overrides = []): string {
    global $search, $status, $urgency, $page;
    $base = array_filter([
        'q'       => $search,
        'status'  => $status,
        'urgency' => $urgency,
        'page'    => $page,
    ]);
    return 'quotes.php?' . http_build_query(array_merge($base, $overrides));
}

include 'header.php';
?>

<!-- PAGE HEADER -->
<div class="page-header">
  <div>
    <h1 class="page-header__title">Quote Requests</h1>
    <p class="page-header__sub">
      <?= number_format($stats['total']) ?> total —
      <span style="color:var(--warning);font-weight:600"><?= $stats['pending'] ?> pending</span>
    </p>
  </div>
  <div class="page-header__actions">
    <a href="quotes.php" class="btn btn--ghost">
      <i class="fa-solid fa-rotate-left"></i> All Quotes
    </a>
  </div>
</div>

<!-- SUMMARY STATS BAR -->
<?php if ($tableExists): ?>
<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px">
  <?php
  $statItems = [
    ['label'=>'Pending',  'val'=>$stats['pending'],  'badge'=>'badge--warning', 'filter'=>'pending'],
    ['label'=>'Reviewed', 'val'=>$stats['reviewed'], 'badge'=>'badge--info',    'filter'=>'reviewed'],
    ['label'=>'Quoted',   'val'=>$stats['quoted'],   'badge'=>'badge--primary', 'filter'=>'quoted'],
    ['label'=>'Accepted', 'val'=>$stats['accepted'], 'badge'=>'badge--success', 'filter'=>'accepted'],
    ['label'=>'Rejected', 'val'=>$stats['rejected'], 'badge'=>'badge--danger',  'filter'=>'rejected'],
    ['label'=>'Closed',   'val'=>$stats['closed'],   'badge'=>'badge--grey',    'filter'=>'closed'],
  ];
  foreach ($statItems as $si): ?>
    <a href="<?= qUrl(['status' => $si['filter'], 'page' => 1]) ?>"
       style="display:flex;align-items:center;gap:8px;padding:10px 16px;
              background:var(--card-bg);border:1.5px solid var(--border);
              border-radius:var(--radius-lg);text-decoration:none;
              transition:all .15s;<?= $status === $si['filter'] ? 'border-color:var(--primary);background:var(--primary-light);' : '' ?>"
       onmouseover="this.style.borderColor='var(--primary)';this.style.background='var(--primary-light)'"
       onmouseout="this.style.borderColor='<?= $status === $si['filter'] ? 'var(--primary)' : 'var(--border)' ?>';
                  this.style.background='<?= $status === $si['filter'] ? 'var(--primary-light)' : 'var(--card-bg)' ?>'">
      <span class="badge <?= $si['badge'] ?>"><?= $si['val'] ?></span>
      <span style="font-size:.82rem;font-weight:600;color:var(--text-body)"><?= $si['label'] ?></span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$tableExists): ?>
  <div class="alert alert--info">
    <i class="fa-solid fa-circle-info"></i>
    The <code>quote_requests</code> table does not exist yet.
    Submit a quote from the website to create it automatically.
  </div>

<?php else: ?>

<!-- FILTER BAR -->
<form method="GET" action="quotes.php" class="filter-bar">
  <div class="search-wrap">
    <i class="fa-solid fa-magnifying-glass search-icon"></i>
    <input type="text" name="q" class="form-control"
           placeholder="Search name, email, org, ref, phone…"
           value="<?= htmlspecialchars($search) ?>" />
  </div>

  <select name="status" class="form-select" style="max-width:150px">
    <option value="">All Statuses</option>
    <?php foreach ($statusOptions as $s): ?>
      <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>>
        <?= ucfirst($s) ?>
      </option>
    <?php endforeach; ?>
  </select>

  <select name="urgency" class="form-select" style="max-width:150px">
    <option value="">All Urgency</option>
    <option value="emergency" <?= $urgency === 'emergency' ? 'selected' : '' ?>>Emergency</option>
    <option value="urgent"    <?= $urgency === 'urgent'    ? 'selected' : '' ?>>Urgent</option>
    <option value="standard"  <?= $urgency === 'standard'  ? 'selected' : '' ?>>Standard</option>
    <option value="flexible"  <?= $urgency === 'flexible'  ? 'selected' : '' ?>>Flexible</option>
  </select>

  <button type="submit" class="btn btn--ghost">
    <i class="fa-solid fa-filter"></i> Filter
  </button>

  <?php if ($search || $status || $urgency): ?>
    <a href="quotes.php" class="btn btn--ghost">
      <i class="fa-solid fa-rotate-left"></i> Reset
    </a>
  <?php endif; ?>
</form>

<!-- QUOTES TABLE -->
<div class="card">
  <div class="table-wrap" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr>
          <th>Reference</th>
          <th>Customer</th>
          <th>Organisation</th>
          <th>Items</th>
          <th>Urgency</th>
          <th>Status</th>
          <th>Received</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($quotes)): ?>
          <tr>
            <td colspan="8">
              <div class="empty-state">
                <i class="fa-regular fa-file-lines"></i>
                <h3>No quote requests found</h3>
                <p>
                  <?= ($search || $status || $urgency)
                    ? 'Try adjusting your filters.'
                    : 'Quote requests submitted from the website will appear here.' ?>
                </p>
              </div>
            </td>
          </tr>
        <?php else: ?>
        <?php foreach ($quotes as $q): ?>
        <tr id="quote-row-<?= (int)$q['id'] ?>">

          <!-- Reference -->
          <td>
            <code style="font-size:.72rem;color:var(--primary);font-weight:700;
                         background:var(--primary-light);padding:2px 6px;
                         border-radius:4px;border:1px solid var(--primary-border)">
              <?= htmlspecialchars($q['reference']) ?>
            </code>
            <?php if ((int)$q['attach_count'] > 0): ?>
              <div style="margin-top:3px">
                <span style="font-size:.7rem;color:var(--text-muted)">
                  <i class="fa-solid fa-paperclip"></i>
                  <?= (int)$q['attach_count'] ?> file<?= $q['attach_count'] > 1 ? 's' : '' ?>
                </span>
              </div>
            <?php endif; ?>
          </td>

          <!-- Customer -->
          <td>
            <div class="fw-700" style="font-size:.875rem">
              <?= htmlspecialchars($q['first_name'] . ' ' . $q['last_name']) ?>
            </div>
            <div class="text-muted fs-sm"><?= htmlspecialchars($q['email']) ?></div>
            <div class="text-muted fs-sm"><?= htmlspecialchars($q['phone']) ?></div>
          </td>

          <!-- Organisation -->
          <td>
            <div style="font-weight:500"><?= htmlspecialchars($q['organisation']) ?></div>
            <div class="text-muted fs-sm">
              <?= htmlspecialchars(ucwords(str_replace('_', ' ', $q['org_type'] ?? ''))) ?>
            </div>
            <div class="text-muted fs-sm"><?= htmlspecialchars($q['country']) ?></div>
          </td>

          <!-- Items -->
          <td>
            <span class="badge badge--grey" style="font-weight:700">
              <i class="fa-solid fa-box" style="font-size:.65rem"></i>
              <?= (int)$q['item_count'] ?>
            </span>
          </td>

          <!-- Urgency -->
          <td>
            <span class="badge <?= $urgencyBadge[$q['urgency']] ?? 'badge--grey' ?>">
              <?php if ($q['urgency'] === 'emergency'): ?>
                <i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i>
              <?php endif; ?>
              <?= ucfirst($q['urgency']) ?>
            </span>
            <?php if ($q['delivery_date']): ?>
              <div class="text-muted fs-sm" style="margin-top:2px">
                By <?= date('d M Y', strtotime($q['delivery_date'])) ?>
              </div>
            <?php endif; ?>
          </td>

          <!-- Status (inline update) -->
          <td>
            <span class="badge <?= $statusBadge[$q['status']] ?? 'badge--grey' ?>"
                  id="qstatus-badge-<?= (int)$q['id'] ?>" data-status-badge>
              <?= ucfirst($q['status']) ?>
            </span>
          </td>

          <!-- Date -->
          <td class="text-muted fs-sm">
            <?= date('d M Y', strtotime($q['created_at'])) ?>
            <div style="color:var(--text-light);font-size:.7rem">
              <?= date('H:i', strtotime($q['created_at'])) ?>
            </div>
          </td>

          <!-- Actions -->
          <td>
            <div class="td-actions">

              <!-- View full detail -->
              <a href="quotes.php?view=<?= (int)$q['id'] ?>"
                 class="btn btn--sm btn--outline-primary" title="View Details">
                <i class="fa-regular fa-eye"></i>
              </a>

              <!-- Status inline dropdown - FIXED URL -->
              <select class="status-select"
                      data-update-url="admin_update_quote.php?id=<?= (int)$q['id'] ?>"
                      data-field="status"
                      data-original="<?= htmlspecialchars($q['status']) ?>"
                      title="Change status">
                <?php foreach ($statusOptions as $s): ?>
                  <option value="<?= $s ?>" <?= $q['status'] === $s ? 'selected' : '' ?>>
                    <?= ucfirst($s) ?>
                  </option>
                <?php endforeach; ?>
              </select>

              <!-- Delete -->
              <button type="button" class="btn btn--sm btn--outline-danger"
                      data-delete-url="admin_delete_quote.php?id=<?= (int)$q['id'] ?>"
                      data-delete-label="<?= htmlspecialchars($q['reference'], ENT_QUOTES) ?>"
                      data-delete-row="tr"
                      title="Delete">
                <i class="fa-solid fa-trash-can"></i>
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div class="card__footer">
    <div class="pagination">
      <span class="pagination__info">
        Showing <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $perPage, $total)) ?>
        of <?= number_format($total) ?>
      </span>
      <div class="pagination__controls">
        <a href="<?= qUrl(['page' => 1]) ?>"
           class="pagination__btn <?= $page <= 1 ? 'disabled' : '' ?>">«</a>
        <a href="<?= qUrl(['page' => $page - 1]) ?>"
           class="pagination__btn <?= $page <= 1 ? 'disabled' : '' ?>">‹</a>
        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
          <a href="<?= qUrl(['page' => $i]) ?>"
             class="pagination__btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <a href="<?= qUrl(['page' => $page + 1]) ?>"
           class="pagination__btn <?= $page >= $totalPages ? 'disabled' : '' ?>">›</a>
        <a href="<?= qUrl(['page' => $totalPages]) ?>"
           class="pagination__btn <?= $page >= $totalPages ? 'disabled' : '' ?>">»</a>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php endif; /* tableExists */ ?>

<!-- DETAIL MODAL — shown when ?view=ID is in the URL -->
<?php if ($detailQuote): ?>
<div class="modal-overlay" id="quote-detail-modal"
     role="dialog" aria-modal="true"
     aria-labelledby="modal-title-<?= (int)$detailQuote['id'] ?>">
  <div class="modal modal--lg" style="max-width:860px">

    <!-- Header -->
    <div class="modal__header">
      <h3 class="modal__title" id="modal-title-<?= (int)$detailQuote['id'] ?>">
        <i class="fa-regular fa-file-lines"></i>
        <?= htmlspecialchars($detailQuote['reference']) ?>
        <span class="badge <?= $statusBadge[$detailQuote['status']] ?? 'badge--grey' ?>"
              style="margin-left:8px;font-size:.7rem" id="detail-badge">
          <?= ucfirst($detailQuote['status']) ?>
        </span>
      </h3>
      <div style="display:flex;align-items:center;gap:8px">
        <!-- Print -->
        <button type="button" class="btn btn--ghost btn--sm" onclick="printQuote()"
                title="Print / Save as PDF">
          <i class="fa-solid fa-print"></i> Print
        </button>
        <!-- Close -->
        <a href="quotes.php<?= $search || $status || $urgency
            ? '?' . http_build_query(array_filter(['q'=>$search,'status'=>$status,'urgency'=>$urgency]))
            : '' ?>"
           class="modal__close" title="Close">
          <i class="fa-solid fa-xmark"></i>
        </a>
      </div>
    </div>

    <!-- Body — printable section -->
    <div class="modal__body" id="printable-quote">

      <!-- Row 1: Contact + Items -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:20px">

        <!-- Contact Details -->
        <div>
          <h4 style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                     letter-spacing:.1em;color:var(--text-muted);margin-bottom:14px;
                     display:flex;align-items:center;gap:6px">
            <i class="fa-solid fa-user" style="color:var(--primary)"></i> Contact Details
          </h4>

          <?php
          $orgTypeLabel = ucwords(str_replace('_', ' ', $detailQuote['org_type'] ?? ''));
          $sourceLabel  = ucwords(str_replace('_', ' ', $detailQuote['source'] ?? ''));
          $contactFields = [
            ['icon'=>'fa-user',        'label'=>'Full Name',     'val'=> $detailQuote['first_name'].' '.$detailQuote['last_name']],
            ['icon'=>'fa-envelope',    'label'=>'Email',         'val'=> $detailQuote['email'],
             'link'=>'mailto:'.$detailQuote['email']],
            ['icon'=>'fa-phone',       'label'=>'Phone',         'val'=> $detailQuote['phone'],
             'link'=>'tel:'.$detailQuote['phone']],
            ['icon'=>'fa-hospital',    'label'=>'Organisation',  'val'=> $detailQuote['organisation']],
            ['icon'=>'fa-building',    'label'=>'Org. Type',     'val'=> $orgTypeLabel],
            ['icon'=>'fa-globe',       'label'=>'Country',       'val'=> $detailQuote['country']],
            ['icon'=>'fa-clock',       'label'=>'Urgency',       'val'=> ucfirst($detailQuote['urgency'])],
            ['icon'=>'fa-calendar',    'label'=>'Required By',   'val'=> $detailQuote['delivery_date']
              ? date('d M Y', strtotime($detailQuote['delivery_date'])) : null],
            ['icon'=>'fa-magnifying-glass','label'=>'Source',    'val'=> $sourceLabel ?: null],
            ['icon'=>'fa-calendar-plus','label'=>'Submitted',    'val'=> date('d M Y H:i', strtotime($detailQuote['created_at']))],
          ];
          foreach ($contactFields as $cf):
            if (!$cf['val']) continue; ?>
            <div style="display:flex;gap:8px;margin-bottom:8px;align-items:flex-start">
              <i class="fa-solid <?= $cf['icon'] ?>"
                 style="width:14px;text-align:center;color:var(--primary);
                        font-size:.78rem;margin-top:3px;flex-shrink:0"></i>
              <div>
                <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;
                            letter-spacing:.06em;color:var(--text-muted)">
                  <?= $cf['label'] ?>
                </div>
                <div style="font-size:.875rem;font-weight:500;color:var(--text-dark)">
                  <?php if (!empty($cf['link'])): ?>
                    <a href="<?= htmlspecialchars($cf['link']) ?>"
                       style="color:var(--primary)"><?= htmlspecialchars($cf['val']) ?></a>
                  <?php else: ?>
                    <?= htmlspecialchars($cf['val']) ?>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>

          <?php if ($detailQuote['notes']): ?>
            <div style="margin-top:14px;background:var(--grey-50);border-left:3px solid var(--primary);
                        border-radius:0 8px 8px 0;padding:10px 14px;font-size:.875rem;color:var(--text-body)">
              <div style="font-size:.68rem;font-weight:800;text-transform:uppercase;
                          letter-spacing:.08em;color:var(--text-muted);margin-bottom:4px">
                <i class="fa-solid fa-comment"></i> Customer Notes
              </div>
              <?= nl2br(htmlspecialchars($detailQuote['notes'])) ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Items Requested -->
        <div>
          <h4 style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                     letter-spacing:.1em;color:var(--text-muted);margin-bottom:14px;
                     display:flex;align-items:center;gap:6px">
            <i class="fa-solid fa-box-open" style="color:var(--primary)"></i>
            Items Requested
            <span class="badge badge--grey" style="font-size:.65rem">
              <?= count($detailItems) ?>
            </span>
          </h4>

          <?php if (empty($detailItems)): ?>
            <p class="text-muted fs-sm">No items recorded.</p>
          <?php else: ?>
            <?php
            $grandTotal = 0;
            foreach ($detailItems as $item):
              $sub = $item['unit_price'] ? (float)$item['unit_price'] * (int)$item['quantity'] : null;
              if ($sub) $grandTotal += $sub;
            ?>
            <div style="display:flex;justify-content:space-between;align-items:flex-start;
                        padding:9px 0;border-bottom:1px solid var(--border-light)">
              <div style="flex:1;min-width:0">
                <div style="font-weight:600;font-size:.875rem;color:var(--text-dark);
                            display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                  <?= htmlspecialchars($item['product_name']) ?>
                  <?php if ($item['is_custom']): ?>
                    <span class="badge badge--info" style="font-size:.62rem">Custom</span>
                  <?php endif; ?>
                </div>
                <?php if ($item['specification']): ?>
                  <div style="font-size:.75rem;color:var(--text-muted);margin-top:2px">
                    <?= htmlspecialchars($item['specification']) ?>
                  </div>
                <?php endif; ?>
                <div style="font-size:.72rem;color:var(--text-light)">
                  Unit: <?= htmlspecialchars($item['unit'] ?? 'piece') ?>
                </div>
              </div>
              <div style="text-align:right;flex-shrink:0;margin-left:14px">
                <div style="font-weight:700;font-size:.875rem">
                  <?= (int)$item['quantity'] ?> <?= htmlspecialchars($item['unit'] ?? 'pc') ?>.
                </div>
                <?php if ($item['unit_price']): ?>
                  <div style="font-size:.75rem;color:var(--text-muted)">
                    KSh <?= number_format((float)$item['unit_price'], 0) ?> ea.
                  </div>
                  <div style="font-size:.78rem;font-weight:700;color:var(--primary)">
                    KSh <?= number_format($sub, 0) ?>
                  </div>
                <?php else: ?>
                  <div style="font-size:.72rem;color:var(--text-muted);font-style:italic">
                    Price TBD
                  </div>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>

            <!-- Estimated total -->
            <?php if ($grandTotal > 0): ?>
              <div style="display:flex;justify-content:space-between;padding:10px 0 0;
                          font-weight:700;font-size:.875rem;color:var(--text-dark)">
                <span>Estimated Total</span>
                <span style="color:var(--primary)">KSh <?= number_format($grandTotal, 0) ?></span>
              </div>
            <?php endif; ?>
          <?php endif; ?>

          <!-- Urgency + delivery -->
          <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">
            <span class="badge <?= $urgencyBadge[$detailQuote['urgency']] ?? 'badge--grey' ?>">
              <?= ucfirst($detailQuote['urgency']) ?> delivery
            </span>
            <?php if ($detailQuote['delivery_date']): ?>
              <span class="badge badge--grey">
                <i class="fa-regular fa-calendar"></i>
                By <?= date('d M Y', strtotime($detailQuote['delivery_date'])) ?>
              </span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Row 2: Attachments -->
      <?php if (!empty($detailAttachments)): ?>
      <div style="border-top:1px solid var(--border);padding-top:18px;margin-bottom:18px">
        <h4 style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                   letter-spacing:.1em;color:var(--text-muted);margin-bottom:12px;
                   display:flex;align-items:center;gap:6px">
          <i class="fa-solid fa-paperclip" style="color:var(--primary)"></i>
          Attached Documents (<?= count($detailAttachments) ?>)
        </h4>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
          <?php
          $extIcons = [
            'pdf'  => ['fa-file-pdf',   '#dc2626'],
            'doc'  => ['fa-file-word',  '#1a5cc8'],
            'docx' => ['fa-file-word',  '#1a5cc8'],
            'xls'  => ['fa-file-excel', '#16a34a'],
            'xlsx' => ['fa-file-excel', '#16a34a'],
          ];
          foreach ($detailAttachments as $att):
            $ext     = strtolower($att['file_type'] ?? 'pdf');
            $icon    = $extIcons[$ext][0] ?? 'fa-file';
            $colour  = $extIcons[$ext][1] ?? '#64748b';
            $sizeFmt = $att['file_size'] >= 1048576
              ? round($att['file_size'] / 1048576, 1) . ' MB'
              : round($att['file_size'] / 1024) . ' KB';
            $dlPath  = '../../' . htmlspecialchars($att['file_path']);
          ?>
            <a href="<?= $dlPath ?>" download="<?= htmlspecialchars($att['original_filename']) ?>"
               target="_blank" rel="noopener"
               style="display:inline-flex;align-items:center;gap:8px;
                      padding:8px 14px;background:#f8fafc;
                      border:1.5px solid #e2e8f0;border-radius:8px;
                      text-decoration:none;color:var(--text-body);
                      font-size:.82rem;transition:all .15s"
               onmouseover="this.style.borderColor='<?= $colour ?>';this.style.background='#f8fafc'"
               onmouseout="this.style.borderColor='#e2e8f0'">
              <i class="fa-solid <?= $icon ?>" style="color:<?= $colour ?>;font-size:1.1rem"></i>
              <div>
                <div style="font-weight:600;line-height:1.2">
                  <?= htmlspecialchars($att['original_filename']) ?>
                </div>
                <div style="font-size:.7rem;color:#94a3b8"><?= $sizeFmt ?></div>
              </div>
              <i class="fa-solid fa-download" style="font-size:.75rem;color:#94a3b8;margin-left:4px"></i>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Row 3: Status Update + Admin Notes -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;
                  border-top:1px solid var(--border);padding-top:18px">

        <!-- Status Update -->
        <div>
          <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                      letter-spacing:.08em;color:var(--text-muted);margin-bottom:8px">
            <i class="fa-solid fa-arrows-rotate" style="color:var(--primary)"></i>
            Update Status
          </div>
          <div style="display:flex;gap:8px;align-items:center">
            <select id="detail-status-sel" class="form-select" style="flex:1">
              <?php foreach ($statusOptions as $s): ?>
                <option value="<?= $s ?>"
                  <?= $detailQuote['status'] === $s ? 'selected' : '' ?>>
                  <?= ucfirst($s) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn--primary"
                    id="detail-status-btn"
                    onclick="updateDetailStatus(<?= (int)$detailQuote['id'] ?>)">
              <i class="fa-solid fa-check"></i> Save
            </button>
          </div>
          <div id="detail-status-msg" style="margin-top:6px;font-size:.78rem"></div>
        </div>

        <!-- Admin Notes -->
        <div>
          <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                      letter-spacing:.08em;color:var(--text-muted);margin-bottom:8px">
            <i class="fa-solid fa-note-sticky" style="color:var(--primary)"></i>
            Internal Admin Notes
          </div>
          <form method="POST" action="quotes.php?view=<?= (int)$detailQuote['id'] ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action"   value="save_notes" />
            <input type="hidden" name="quote_id" value="<?= (int)$detailQuote['id'] ?>" />
            <textarea name="admin_notes" class="form-control"
                      style="width:100%;min-height:80px;font-size:.82rem;resize:vertical"
                      placeholder="Internal notes visible to staff only (not sent to customer)…"
                      ><?= htmlspecialchars($detailQuote['admin_notes'] ?? '') ?></textarea>
            <div style="text-align:right;margin-top:6px">
              <button type="submit" class="btn btn--ghost btn--sm">
                <i class="fa-solid fa-floppy-disk"></i> Save Notes
              </button>
            </div>
          </form>
        </div>

      </div>
    </div><!-- /printable-quote -->

    <!-- Modal footer -->
    <div class="modal__footer">
      <span class="text-muted fs-sm">
        ID #<?= (int)$detailQuote['id'] ?> —
        Submitted <?= date('d M Y H:i', strtotime($detailQuote['created_at'])) ?>
        <?php if ($detailQuote['updated_at'] !== $detailQuote['created_at']): ?>
          — Last updated <?= date('d M Y H:i', strtotime($detailQuote['updated_at'])) ?>
        <?php endif; ?>
      </span>
      <a href="quotes.php<?= $search || $status || $urgency
          ? '?' . http_build_query(array_filter(['q'=>$search,'status'=>$status,'urgency'=>$urgency]))
          : '' ?>"
         class="btn btn--ghost">
        <i class="fa-solid fa-arrow-left"></i> Back to list
      </a>
    </div>

  </div><!-- /modal -->
</div><!-- /modal-overlay -->
<?php endif; ?>

<!-- JAVASCRIPT -->
<script>
/* Open detail modal automatically if ?view= is in the URL */
document.addEventListener('DOMContentLoaded', () => {
  const modal = document.getElementById('quote-detail-modal');
  if (modal) {
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
  }
});

/* Close modal on backdrop click */
document.getElementById('quote-detail-modal')?.addEventListener('click', e => {
  if (e.target.id === 'quote-detail-modal') {
    window.location.href = document.querySelector('#quote-detail-modal .modal__close')?.href || 'quotes.php';
  }
});

/* Close on Escape */
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && document.getElementById('quote-detail-modal')) {
    window.location.href = document.querySelector('#quote-detail-modal .modal__close')?.href || 'quotes.php';
  }
});

/* DETAIL MODAL STATUS UPDATE - FIXED URL */
async function updateDetailStatus(quoteId) {
  const sel    = document.getElementById('detail-status-sel');
  const btn    = document.getElementById('detail-status-btn');
  const msgEl  = document.getElementById('detail-status-msg');
  const badge  = document.getElementById('detail-badge');
  const status = sel.value;

  if (!sel || !status) return;

  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';
  if (msgEl) msgEl.textContent = '';

  try {
    const fd = new FormData();
    fd.append('status', status);

    // FIXED: Removed 'ajax/' prefix - using correct path
    const data = await adminFetch('admin_update_quote.php?id=' + quoteId, fd);

    if (data.success) {
      /* Update the badge in the modal header */
      if (badge) {
        const cls = {
          pending:'badge--warning', reviewed:'badge--info', quoted:'badge--primary',
          accepted:'badge--success', rejected:'badge--danger', closed:'badge--grey'
        };
        badge.className = 'badge ' + (cls[status] || 'badge--grey');
        badge.style.marginLeft = '8px';
        badge.style.fontSize   = '.7rem';
        badge.textContent      = status.charAt(0).toUpperCase() + status.slice(1);
      }

      /* Also update the badge in the list row (if visible behind modal) */
      const rowBadge = document.getElementById('qstatus-badge-' + quoteId);
      if (rowBadge) {
        const cls = {
          pending:'badge--warning', reviewed:'badge--info', quoted:'badge--primary',
          accepted:'badge--success', rejected:'badge--danger', closed:'badge--grey'
        };
        rowBadge.className   = 'badge ' + (cls[status] || 'badge--grey');
        rowBadge.textContent = status.charAt(0).toUpperCase() + status.slice(1);
      }

      adminToast('Status updated to "' + status + '".', 'success');
      if (msgEl) {
        msgEl.innerHTML = '<i class="fa-solid fa-check" style="color:var(--success)"></i> Saved';
        setTimeout(() => { if (msgEl) msgEl.textContent = ''; }, 2000);
      }
    } else {
      throw new Error(data.message || 'Update failed');
    }
  } catch (err) {
    adminToast(err.message || 'Could not update status.', 'error');
    if (msgEl) {
      msgEl.innerHTML = '<span style="color:var(--danger)"><i class="fa-solid fa-xmark"></i> Failed</span>';
    }
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-check"></i> Save';
  }
}

/* PRINT QUOTE — opens a printable version */
function printQuote() {
  const content   = document.getElementById('printable-quote');
  const reference = document.querySelector('#quote-detail-modal .modal__title')?.textContent.trim() || 'Quote';
  if (!content) return;

  const win = window.open('', '_blank', 'width=900,height=700');
  win.document.write(`<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <title>${reference}</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body { font-family: 'Segoe UI', system-ui, sans-serif; font-size: 13px;
           color: #334155; margin: 0; padding: 24px; }
    h1   { font-size: 1.1rem; color: #0f172a; margin-bottom: 4px; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 20px;
             font-size: .68rem; font-weight: 700; }
    .badge--warning  { background: #fef3c7; color: #d97706; }
    .badge--info     { background: #cffafe; color: #0891b2; }
    .badge--primary  { background: #eff6ff; color: #1a5cc8; }
    .badge--success  { background: #dcfce7; color: #16a34a; }
    .badge--danger   { background: #fee2e2; color: #dc2626; }
    .badge--grey     { background: #f1f5f9; color: #64748b; }
    @media print { body { padding: 0; } }
  </style>
</head>
<body>
  <h1>Fichima Medical — Quote Request</h1>
  ${content.innerHTML}
  <script>window.onload = () => { window.print(); }<\/script>
</body>
</html>`);
  win.document.close();
}
</script>

<?php include 'footer.php'; ?>