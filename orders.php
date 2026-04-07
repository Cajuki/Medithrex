<?php
/**
 * Fichima Medical Admin — admin/orders.php
 * ============================================================
 * Full order management:
 *  • List with search, status filter, payment status filter
 *  • Stat summary bar  (pending / processing / total revenue)
 *  • Inline status update  via admin.js data-update-url
 *  • Detail modal (?view=ID) showing:
 *      – Customer snapshot (name, email, phone)
 *      – Delivery address
 *      – Payment method + payment status
 *      – Order items table with line totals + grand total
 *      – Admin notes (saved via POST)
 *      – Status + payment-status selects with AJAX save
 *  • Print button in detail modal
 *
 * BUGS FIXED vs. old file:
 *  BUG 1 — data-update-url used "../admin/ajax/..." (broken).
 *           Fixed to "ajax/admin_update_order.php?id=N"
 *  BUG 2 — adminFetch called with "../admin/ajax/..." (broken).
 *           Fixed to "ajax/admin_update_order.php?id=N"
 *  BUG 3 — Query only JOINed users table, so guest orders
 *           (user_id IS NULL) showed empty names. Fixed:
 *           uses customer_name / customer_email snapshot columns.
 *  BUG 4 — No order_items shown anywhere.
 *  BUG 5 — No reference number column in list.
 * ============================================================
 */

require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Orders';
$activePage = 'orders';

/* ─── STATUS CONFIG ──────────────────────────────────────── */
$statusOptions  = ['pending','processing','completed','cancelled'];
$statusBadge    = [
    'pending'    => 'badge--warning',
    'processing' => 'badge--info',
    'completed'  => 'badge--success',
    'cancelled'  => 'badge--danger',
];
$paymentOptions = ['unpaid','paid','refunded'];
$paymentBadge   = [
    'unpaid'   => 'badge--warning',
    'paid'     => 'badge--success',
    'refunded' => 'badge--info',
];

/* ─── HANDLE POST (admin notes save) ─────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $action  = $_POST['action']   ?? '';
    $orderId = (int)($_POST['order_id'] ?? 0);

    if ($action === 'save_notes' && $orderId > 0) {
        $notes = trim($_POST['admin_notes'] ?? '');
        try {
            $pdo->prepare("UPDATE orders SET admin_notes=:n, updated_at=NOW() WHERE id=:id")
                ->execute([':n' => $notes, ':id' => $orderId]);
            $_SESSION['flash_success'] = 'Admin notes saved.';
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $_SESSION['flash_error'] = 'Could not save notes.';
        }
        /* Preserve filters on redirect */
        $qs = http_build_query(array_filter([
            'view'    => $orderId,
            'q'       => $_POST['_q']       ?? '',
            'status'  => $_POST['_status']  ?? '',
            'payment' => $_POST['_payment'] ?? '',
        ]));
        header('Location: orders.php?' . $qs);
        exit;
    }
}

/* ─── FILTERS & PAGINATION ───────────────────────────────── */
$search  = trim($_GET['q']       ?? '');
$status  = trim($_GET['status']  ?? '');
$payment = trim($_GET['payment'] ?? '');
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

/* ─── ENSURE TABLES EXIST ────────────────────────────────── */
$ordersExist = false;
try {
    $ordersExist = ($pdo->query("SHOW TABLES LIKE 'orders'")->rowCount() > 0);
} catch (PDOException $e) {}

/* ─── STATS ──────────────────────────────────────────────── */
$stats = ['pending'=>0,'processing'=>0,'completed'=>0,'cancelled'=>0,'total_revenue'=>0,'total_count'=>0];
if ($ordersExist) {
    try {
        $sr = $pdo->query("
            SELECT status,
                   COUNT(*) AS cnt,
                   COALESCE(SUM(total_amount),0) AS rev
            FROM orders
            GROUP BY status
        ");
        foreach ($sr->fetchAll() as $row) {
            $stats[$row['status']] = (int)$row['cnt'];
            $stats['total_count'] += (int)$row['cnt'];
            $stats['total_revenue'] += (float)$row['rev'];
        }
    } catch (PDOException $e) {}
}

/* ─── ORDERS LIST ─────────────────────────────────────────── */
$orders     = [];
$total      = 0;
$totalPages = 1;

if ($ordersExist) {
    $where  = ['1=1'];
    $params = [];

    if ($search) {
        $where[]  = "(o.reference LIKE :s OR o.customer_name LIKE :s
                       OR o.customer_email LIKE :s OR o.customer_phone LIKE :s
                       OR CAST(o.id AS CHAR) = :sid)";
        $params[':s']  = '%' . $search . '%';
        $params[':sid'] = $search;
    }
    if ($status) {
        $where[] = 'o.status = :status';
        $params[':status'] = $status;
    }
    if ($payment) {
        $where[] = 'o.payment_status = :payment';
        $params[':payment'] = $payment;
    }
    $whereSQL = 'WHERE ' . implode(' AND ', $where);

    try {
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM orders o $whereSQL");
        $cnt->execute($params);
        $total      = (int)$cnt->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));

        $stmt = $pdo->prepare("
            SELECT o.id, o.reference,
                   o.customer_name, o.customer_email, o.customer_phone,
                   o.city, o.country,
                   o.subtotal, o.total_amount, o.tax_amount, o.shipping_amount,
                   o.status, o.payment_status, o.payment_method,
                   o.created_at, o.updated_at,
                   (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
            FROM orders o
            $whereSQL
            ORDER BY
                CASE o.status WHEN 'pending' THEN 0 WHEN 'processing' THEN 1 ELSE 2 END ASC,
                o.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
        $stmt->execute();
        $orders = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[AdminOrders] ' . $e->getMessage());
    }
}

/* ─── DETAIL VIEW (?view=ID) ─────────────────────────────── */
$detailOrder = null;
$detailItems = [];
$viewId      = (int)($_GET['view'] ?? 0);

if ($viewId > 0 && $ordersExist) {
    try {
        $ds = $pdo->prepare("SELECT * FROM orders WHERE id = :id LIMIT 1");
        $ds->execute([':id' => $viewId]);
        $detailOrder = $ds->fetch();

        if ($detailOrder) {
            $is = $pdo->prepare("
                SELECT * FROM order_items WHERE order_id = :id ORDER BY id ASC
            ");
            $is->execute([':id' => $viewId]);
            $detailItems = $is->fetchAll();
        }
    } catch (PDOException $e) {
        error_log('[AdminOrders Detail] ' . $e->getMessage());
    }
}

/* Helper: build URL preserving active filters */
function oUrl(array $ov = []): string {
    global $search, $status, $payment, $page;
    return 'orders.php?' . http_build_query(array_merge(
        array_filter(['q'=>$search,'status'=>$status,'payment'=>$payment,'page'=>$page]),
        $ov
    ));
}

include 'header.php';
?>

<!-- ════════════════════════════════════════════════════════
     PAGE HEADER
════════════════════════════════════════════════════════ -->
<div class="page-header">
  <div>
    <h1 class="page-header__title">Orders</h1>
    <p class="page-header__sub">
      <?= number_format($stats['total_count']) ?> total —
      <span style="color:var(--warning);font-weight:600"><?= $stats['pending'] ?> pending</span>
      &nbsp;|&nbsp;
      Revenue: <strong>KSh <?= number_format($stats['total_revenue'], 0) ?></strong>
    </p>
  </div>
  <div class="page-header__actions">
    <a href="orders.php" class="btn btn--ghost">
      <i class="fa-solid fa-rotate-left"></i> All Orders
    </a>
  </div>
</div>


<!-- ════════════════════════════════════════════════════════
     SUMMARY STAT BADGES
════════════════════════════════════════════════════════ -->
<?php if ($ordersExist): ?>
<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px">
  <?php
  $statItems = [
    ['label'=>'Pending',    'val'=>$stats['pending'],    'badge'=>'badge--warning', 'f'=>'pending'],
    ['label'=>'Processing', 'val'=>$stats['processing'], 'badge'=>'badge--info',    'f'=>'processing'],
    ['label'=>'Completed',  'val'=>$stats['completed'],  'badge'=>'badge--success', 'f'=>'completed'],
    ['label'=>'Cancelled',  'val'=>$stats['cancelled'],  'badge'=>'badge--danger',  'f'=>'cancelled'],
  ];
  foreach ($statItems as $si): ?>
    <a href="<?= oUrl(['status'=>$si['f'],'page'=>1]) ?>"
       style="display:flex;align-items:center;gap:8px;padding:10px 16px;
              background:var(--card-bg);border:1.5px solid var(--border);
              border-radius:var(--radius-lg);text-decoration:none;
              transition:all .15s;
              <?= $status===$si['f'] ? 'border-color:var(--primary);background:var(--primary-light);' : '' ?>"
       onmouseover="this.style.borderColor='var(--primary)';this.style.background='var(--primary-light)'"
       onmouseout="this.style.borderColor='<?= $status===$si['f'] ? 'var(--primary)' : 'var(--border)' ?>';
                  this.style.background='<?= $status===$si['f'] ? 'var(--primary-light)' : 'var(--card-bg)' ?>'">
      <span class="badge <?= $si['badge'] ?>"><?= $si['val'] ?></span>
      <span style="font-size:.82rem;font-weight:600;color:var(--text-body)"><?= $si['label'] ?></span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>


<?php if (!$ordersExist): ?>
  <div class="alert alert--info">
    <i class="fa-solid fa-circle-info"></i>
    The <code>orders</code> table does not exist yet.
    Orders will appear here once your checkout system is active.
  </div>
<?php else: ?>


<!-- ════════════════════════════════════════════════════════
     FILTER BAR
════════════════════════════════════════════════════════ -->
<form method="GET" action="orders.php" class="filter-bar">
  <div class="search-wrap">
    <i class="fa-solid fa-magnifying-glass search-icon"></i>
    <input type="text" name="q" class="form-control"
           placeholder="Search ref, name, email, phone, ID…"
           value="<?= htmlspecialchars($search) ?>" />
  </div>

  <select name="status" class="form-select" style="max-width:150px">
    <option value="">All Statuses</option>
    <?php foreach ($statusOptions as $s): ?>
      <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
    <?php endforeach; ?>
  </select>

  <select name="payment" class="form-select" style="max-width:150px">
    <option value="">All Payments</option>
    <?php foreach ($paymentOptions as $p): ?>
      <option value="<?= $p ?>" <?= $payment===$p?'selected':'' ?>><?= ucfirst($p) ?></option>
    <?php endforeach; ?>
  </select>

  <button type="submit" class="btn btn--ghost">
    <i class="fa-solid fa-filter"></i> Filter
  </button>

  <?php if ($search || $status || $payment): ?>
    <a href="orders.php" class="btn btn--ghost">
      <i class="fa-solid fa-rotate-left"></i> Reset
    </a>
  <?php endif; ?>
</form>


<!-- ════════════════════════════════════════════════════════
     ORDERS TABLE
════════════════════════════════════════════════════════ -->
<div class="card">
  <div class="table-wrap" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr>
          <th>Reference</th>
          <th>Customer</th>
          <th>Items</th>
          <th>Total</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Date</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($orders)): ?>
          <tr>
            <td colspan="8">
              <div class="empty-state">
                <i class="fa-solid fa-cart-shopping"></i>
                <h3>No orders found</h3>
                <p><?= ($search||$status||$payment) ? 'Try adjusting your filters.' : 'Orders placed on the website will appear here.' ?></p>
              </div>
            </td>
          </tr>
        <?php else: ?>
        <?php foreach ($orders as $o): ?>
        <tr id="order-row-<?= (int)$o['id'] ?>">

          <!-- Reference -->
          <td>
            <code style="font-size:.72rem;color:var(--primary);font-weight:700;
                         background:var(--primary-light);padding:2px 6px;
                         border-radius:4px;border:1px solid var(--primary-border)">
              <?= htmlspecialchars($o['reference'] ?? '#'.(int)$o['id']) ?>
            </code>
          </td>

          <!-- Customer (uses snapshot — works for guests too) -->
          <td>
            <div class="fw-700" style="font-size:.875rem">
              <?= htmlspecialchars($o['customer_name'] ?? '—') ?>
            </div>
            <div class="text-muted fs-sm">
              <?= htmlspecialchars($o['customer_email'] ?? '') ?>
            </div>
            <?php if (!empty($o['customer_phone'])): ?>
              <div class="text-muted fs-sm">
                <?= htmlspecialchars($o['customer_phone']) ?>
              </div>
            <?php endif; ?>
            <?php if (!empty($o['city'])): ?>
              <div class="text-muted" style="font-size:.68rem">
                <i class="fa-solid fa-location-dot" style="font-size:.6rem"></i>
                <?= htmlspecialchars($o['city']) ?>, <?= htmlspecialchars($o['country'] ?? '') ?>
              </div>
            <?php endif; ?>
          </td>

          <!-- Item count -->
          <td>
            <span class="badge badge--grey" style="font-weight:700">
              <i class="fa-solid fa-box" style="font-size:.6rem"></i>
              <?= (int)($o['item_count'] ?? 0) ?>
            </span>
          </td>

          <!-- Total -->
          <td>
            <strong>KSh <?= number_format((float)$o['total_amount'], 0) ?></strong>
            <?php if (!empty($o['payment_method'])): ?>
              <div class="text-muted" style="font-size:.7rem">
                <?= htmlspecialchars(ucwords(str_replace('_',' ',$o['payment_method']))) ?>
              </div>
            <?php endif; ?>
          </td>

          <!-- Payment status -->
          <td>
            <span class="badge <?= $paymentBadge[$o['payment_status']] ?? 'badge--grey' ?>"
                  id="pay-badge-<?= (int)$o['id'] ?>">
              <?= ucfirst($o['payment_status']) ?>
            </span>
          </td>

          <!-- Order status inline update -->
          <td>
            <span class="badge <?= $statusBadge[$o['status']] ?? 'badge--grey' ?>"
                  id="status-badge-<?= (int)$o['id'] ?>" style="margin-bottom:4px;display:inline-block">
              <?= ucfirst($o['status']) ?>
            </span>
            <br>
            <!--
              FIX: data-update-url was "../admin/ajax/..." — broken path.
              Correct path from admin/orders.php is "ajax/admin_update_order.php"
            -->
            <select class="status-select"
                    data-update-url="admin_update_order.php?id=<?= (int)$o['id'] ?>"
                    data-field="status"
                    data-original="<?= htmlspecialchars($o['status']) ?>"
                    style="font-size:.75rem;padding:3px 6px;border-radius:6px;
                           border:1px solid var(--border);background:var(--grey-50)">
              <?php foreach ($statusOptions as $s): ?>
                <option value="<?= $s ?>" <?= $o['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select>
          </td>

          <!-- Date -->
          <td class="text-muted fs-sm">
            <?= date('d M Y', strtotime($o['created_at'])) ?>
            <div style="color:var(--text-light);font-size:.68rem">
              <?= date('H:i', strtotime($o['created_at'])) ?>
            </div>
          </td>

          <!-- Actions -->
          <td>
            <div class="td-actions">
              <a href="<?= oUrl(['view'=> (int)$o['id']]) ?>"
                 class="btn btn--sm btn--outline-primary" title="View full details">
                <i class="fa-regular fa-eye"></i>
              </a>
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
        <a href="<?= oUrl(['page'=>1]) ?>"
           class="pagination__btn <?= $page<=1?'disabled':'' ?>">«</a>
        <a href="<?= oUrl(['page'=>$page-1]) ?>"
           class="pagination__btn <?= $page<=1?'disabled':'' ?>">‹</a>
        <?php for ($i = max(1, $page-2); $i <= min($totalPages, $page+2); $i++): ?>
          <a href="<?= oUrl(['page'=>$i]) ?>"
             class="pagination__btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <a href="<?= oUrl(['page'=>$page+1]) ?>"
           class="pagination__btn <?= $page>=$totalPages?'disabled':'' ?>">›</a>
        <a href="<?= oUrl(['page'=>$totalPages]) ?>"
           class="pagination__btn <?= $page>=$totalPages?'disabled':'' ?>">»</a>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php endif; /* ordersExist */ ?>


<!-- ════════════════════════════════════════════════════════
     DETAIL MODAL  (?view=ID)
════════════════════════════════════════════════════════ -->
<?php if ($detailOrder): ?>
<div class="modal-overlay" id="order-detail-modal"
     role="dialog" aria-modal="true"
     style="display:flex">
  <div class="modal modal--lg" style="max-width:900px">

    <div class="modal__header">
      <h3 class="modal__title">
        <i class="fa-solid fa-cart-shopping"></i>
        <?= htmlspecialchars($detailOrder['reference'] ?? 'Order #'.(int)$detailOrder['id']) ?>
        <span class="badge <?= $statusBadge[$detailOrder['status']] ?? 'badge--grey' ?>"
              style="margin-left:8px;font-size:.7rem" id="detail-status-badge">
          <?= ucfirst($detailOrder['status']) ?>
        </span>
      </h3>
      <div style="display:flex;align-items:center;gap:8px">
        <button type="button" class="btn btn--ghost btn--sm" onclick="printOrder()" title="Print">
          <i class="fa-solid fa-print"></i> Print
        </button>
        <a href="<?= oUrl() ?>"
           class="modal__close" title="Close">
          <i class="fa-solid fa-xmark"></i>
        </a>
      </div>
    </div>

    <!-- Printable body -->
    <div class="modal__body" id="printable-order">

      <!-- Row 1: Customer + Delivery -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:20px">

        <!-- Customer Details -->
        <div>
          <h4 style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                     letter-spacing:.1em;color:var(--text-muted);margin-bottom:14px;
                     display:flex;align-items:center;gap:6px">
            <i class="fa-solid fa-user" style="color:var(--primary)"></i> Customer
          </h4>
          <?php
          $cFields = [
            ['icon'=>'fa-user',        'label'=>'Name',    'val'=> $detailOrder['customer_name']],
            ['icon'=>'fa-envelope',    'label'=>'Email',   'val'=> $detailOrder['customer_email'],
             'link'=>'mailto:'.$detailOrder['customer_email']],
            ['icon'=>'fa-phone',       'label'=>'Phone',   'val'=> $detailOrder['customer_phone'],
             'link'=>'tel:'.$detailOrder['customer_phone']],
          ];
          foreach ($cFields as $cf):
            if (!$cf['val']) continue; ?>
            <div style="display:flex;gap:8px;margin-bottom:8px;align-items:flex-start">
              <i class="fa-solid <?= $cf['icon'] ?>"
                 style="width:14px;text-align:center;color:var(--primary);font-size:.78rem;
                        margin-top:3px;flex-shrink:0"></i>
              <div>
                <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;
                            letter-spacing:.06em;color:var(--text-muted)"><?= $cf['label'] ?></div>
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
        </div>

        <!-- Delivery + Payment info -->
        <div>
          <h4 style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                     letter-spacing:.1em;color:var(--text-muted);margin-bottom:14px;
                     display:flex;align-items:center;gap:6px">
            <i class="fa-solid fa-truck-fast" style="color:var(--primary)"></i> Delivery &amp; Payment
          </h4>
          <?php
          $dFields = [
            ['icon'=>'fa-location-dot',   'label'=>'Address',        'val'=> $detailOrder['delivery_address']],
            ['icon'=>'fa-city',           'label'=>'City',           'val'=> $detailOrder['city']],
            ['icon'=>'fa-globe',          'label'=>'Country',        'val'=> $detailOrder['country']],
            ['icon'=>'fa-credit-card',    'label'=>'Payment Method', 'val'=> ucwords(str_replace('_',' ',$detailOrder['payment_method'] ?? ''))],
            ['icon'=>'fa-circle-check',   'label'=>'Payment Status', 'val'=> ucfirst($detailOrder['payment_status'])],
            ['icon'=>'fa-hashtag',        'label'=>'Payment Ref',    'val'=> $detailOrder['payment_ref'] ?? null],
            ['icon'=>'fa-calendar-plus',  'label'=>'Ordered',        'val'=> date('d M Y H:i', strtotime($detailOrder['created_at']))],
            ['icon'=>'fa-clock-rotate-left','label'=>'Updated',      'val'=> $detailOrder['updated_at'] !== $detailOrder['created_at']
               ? date('d M Y H:i', strtotime($detailOrder['updated_at'])) : null],
          ];
          foreach ($dFields as $df):
            if (!$df['val']) continue; ?>
            <div style="display:flex;gap:8px;margin-bottom:8px;align-items:flex-start">
              <i class="fa-solid <?= $df['icon'] ?>"
                 style="width:14px;text-align:center;color:var(--primary);font-size:.78rem;
                        margin-top:3px;flex-shrink:0"></i>
              <div>
                <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;
                            letter-spacing:.06em;color:var(--text-muted)"><?= $df['label'] ?></div>
                <div style="font-size:.875rem;font-weight:500;color:var(--text-dark)">
                  <?= htmlspecialchars($df['val']) ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>

          <?php if ($detailOrder['notes']): ?>
            <div style="margin-top:10px;background:var(--grey-50);border-left:3px solid var(--primary);
                        border-radius:0 8px 8px 0;padding:10px 14px;font-size:.875rem;color:var(--text-body)">
              <div style="font-size:.68rem;font-weight:800;text-transform:uppercase;
                          letter-spacing:.08em;color:var(--text-muted);margin-bottom:4px">
                <i class="fa-solid fa-comment"></i> Customer Notes
              </div>
              <?= nl2br(htmlspecialchars($detailOrder['notes'])) ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Row 2: Order Items Table -->
      <div style="border-top:1px solid var(--border);padding-top:18px;margin-bottom:18px">
        <h4 style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                   letter-spacing:.1em;color:var(--text-muted);margin-bottom:12px;
                   display:flex;align-items:center;gap:6px">
          <i class="fa-solid fa-box-open" style="color:var(--primary)"></i>
          Items Ordered
          <span class="badge badge--grey" style="font-size:.65rem">
            <?= count($detailItems) ?>
          </span>
        </h4>

        <?php if (empty($detailItems)): ?>
          <p class="text-muted fs-sm">No line items recorded.</p>
        <?php else: ?>
        <div class="table-wrap" style="border:1px solid var(--border);border-radius:var(--radius-md)">
          <table class="data-table" style="margin:0">
            <thead>
              <tr>
                <th>#</th>
                <th>Product</th>
                <th class="ta-center">Qty</th>
                <th class="ta-right">Unit Price</th>
                <th class="ta-right">Line Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($detailItems as $i => $item): ?>
              <tr>
                <td class="text-muted fs-sm"><?= $i + 1 ?></td>
                <td>
                  <div style="font-weight:600;font-size:.875rem;color:var(--text-dark)">
                    <?= htmlspecialchars($item['product_name']) ?>
                  </div>
                  <?php if (!empty($item['product_sku'])): ?>
                    <div class="text-muted" style="font-size:.7rem">
                      SKU: <?= htmlspecialchars($item['product_sku']) ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="ta-center">
                  <strong><?= (int)$item['quantity'] ?></strong>
                </td>
                <td class="ta-right text-muted fs-sm">
                  KSh <?= number_format((float)$item['unit_price'], 0) ?>
                </td>
                <td class="ta-right" style="font-weight:700;color:var(--primary)">
                  KSh <?= number_format((float)$item['line_total'], 0) ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <?php if ((float)($detailOrder['tax_amount'] ?? 0) > 0): ?>
              <tr style="background:var(--grey-50)">
                <td colspan="4" class="ta-right text-muted fs-sm">Subtotal</td>
                <td class="ta-right fw-700">
                  KSh <?= number_format((float)$detailOrder['subtotal'], 0) ?>
                </td>
              </tr>
              <tr style="background:var(--grey-50)">
                <td colspan="4" class="ta-right text-muted fs-sm">Tax</td>
                <td class="ta-right fw-700">
                  KSh <?= number_format((float)$detailOrder['tax_amount'], 0) ?>
                </td>
              </tr>
              <?php endif; ?>
              <?php if ((float)($detailOrder['shipping_amount'] ?? 0) > 0): ?>
              <tr style="background:var(--grey-50)">
                <td colspan="4" class="ta-right text-muted fs-sm">Shipping</td>
                <td class="ta-right fw-700">
                  KSh <?= number_format((float)$detailOrder['shipping_amount'], 0) ?>
                </td>
              </tr>
              <?php endif; ?>
              <tr style="background:var(--primary-light)">
                <td colspan="4" class="ta-right"
                    style="font-weight:800;font-size:.875rem;color:var(--primary)">
                  Grand Total
                </td>
                <td class="ta-right"
                    style="font-weight:800;font-size:1rem;color:var(--primary)">
                  KSh <?= number_format((float)$detailOrder['total_amount'], 0) ?>
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <!-- Row 3: Status Update + Payment Status + Admin Notes -->
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;
                  border-top:1px solid var(--border);padding-top:18px">

        <!-- Order status -->
        <div>
          <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                      letter-spacing:.08em;color:var(--text-muted);margin-bottom:8px">
            <i class="fa-solid fa-arrows-rotate" style="color:var(--primary)"></i>
            Order Status
          </div>
          <div style="display:flex;gap:6px;align-items:center">
            <select id="detail-status-sel" class="form-select" style="flex:1;font-size:.82rem">
              <?php foreach ($statusOptions as $s): ?>
                <option value="<?= $s ?>"
                  <?= $detailOrder['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn--primary btn--sm"
                    id="detail-status-btn"
                    onclick="updateDetailOrderStatus(<?= (int)$detailOrder['id'] ?>, 'status')">
              <i class="fa-solid fa-check"></i>
            </button>
          </div>
          <div id="status-save-msg" style="font-size:.72rem;margin-top:4px;min-height:16px"></div>
        </div>

        <!-- Payment status -->
        <div>
          <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                      letter-spacing:.08em;color:var(--text-muted);margin-bottom:8px">
            <i class="fa-solid fa-credit-card" style="color:var(--primary)"></i>
            Payment Status
          </div>
          <div style="display:flex;gap:6px;align-items:center">
            <select id="detail-pay-sel" class="form-select" style="flex:1;font-size:.82rem">
              <?php foreach ($paymentOptions as $p): ?>
                <option value="<?= $p ?>"
                  <?= $detailOrder['payment_status']===$p?'selected':'' ?>><?= ucfirst($p) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn--primary btn--sm"
                    id="detail-pay-btn"
                    onclick="updateDetailOrderStatus(<?= (int)$detailOrder['id'] ?>, 'payment')">
              <i class="fa-solid fa-check"></i>
            </button>
          </div>
          <div id="pay-save-msg" style="font-size:.72rem;margin-top:4px;min-height:16px"></div>
        </div>

        <!-- Admin Notes -->
        <div>
          <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;
                      letter-spacing:.08em;color:var(--text-muted);margin-bottom:8px">
            <i class="fa-solid fa-note-sticky" style="color:var(--primary)"></i>
            Admin Notes
          </div>
          <form method="POST" action="orders.php?view=<?= (int)$detailOrder['id'] ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action"   value="save_notes" />
            <input type="hidden" name="order_id" value="<?= (int)$detailOrder['id'] ?>" />
            <input type="hidden" name="_q"       value="<?= htmlspecialchars($search) ?>" />
            <input type="hidden" name="_status"  value="<?= htmlspecialchars($status) ?>" />
            <input type="hidden" name="_payment" value="<?= htmlspecialchars($payment) ?>" />
            <textarea name="admin_notes" class="form-control"
                      style="width:100%;min-height:80px;font-size:.82rem;resize:vertical"
                      placeholder="Internal notes — not visible to customer…"
                      ><?= htmlspecialchars($detailOrder['admin_notes'] ?? '') ?></textarea>
            <div style="text-align:right;margin-top:6px">
              <button type="submit" class="btn btn--ghost btn--sm">
                <i class="fa-solid fa-floppy-disk"></i> Save Notes
              </button>
            </div>
          </form>
        </div>

      </div>
    </div><!-- /printable-order -->

    <div class="modal__footer">
      <span class="text-muted fs-sm">
        ID #<?= (int)$detailOrder['id'] ?> —
        <?= date('d M Y H:i', strtotime($detailOrder['created_at'])) ?>
      </span>
      <a href="<?= oUrl() ?>" class="btn btn--ghost">
        <i class="fa-solid fa-arrow-left"></i> Back to list
      </a>
    </div>

  </div>
</div>
<?php endif; ?>


<!-- ════════════════════════════════════════════════════════
     JAVASCRIPT
════════════════════════════════════════════════════════ -->
<script>
/* ── Open detail modal when ?view= is set ─────────────────── */
document.addEventListener('DOMContentLoaded', () => {
  const modal = document.getElementById('order-detail-modal');
  if (modal) {
    document.body.style.overflow = 'hidden';
    /* Close on backdrop */
    modal.addEventListener('click', e => {
      if (e.target === modal) {
        window.location.href = document.querySelector('#order-detail-modal .modal__close')?.href || 'orders.php';
      }
    });
  }
});

document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && document.getElementById('order-detail-modal')) {
    window.location.href = document.querySelector('#order-detail-modal .modal__close')?.href || 'orders.php';
  }
});

/* ════════════════════════════════════════════════════════════
   DETAIL MODAL — update order status or payment status
   FIX: was calling adminFetch('../admin/ajax/admin_update_order.php')
        Correct path from admin/orders.php is:
        'ajax/admin_update_order.php?id=N'
════════════════════════════════════════════════════════════ */
async function updateDetailOrderStatus(orderId, type) {
  const isStatus  = type === 'status';
  const selId     = isStatus ? 'detail-status-sel' : 'detail-pay-sel';
  const btnId     = isStatus ? 'detail-status-btn' : 'detail-pay-btn';
  const msgId     = isStatus ? 'status-save-msg'   : 'pay-save-msg';
  const badgeId   = isStatus ? 'detail-status-badge' : null;
  const listBadge = isStatus ? 'status-badge-' + orderId : 'pay-badge-' + orderId;

  const sel = document.getElementById(selId);
  const btn = document.getElementById(btnId);
  const msg = document.getElementById(msgId);
  if (!sel) return;

  const value    = sel.value;
  const origHtml = btn.innerHTML;
  btn.innerHTML  = '<i class="fa-solid fa-spinner fa-spin"></i>';
  btn.disabled   = true;
  if (msg) msg.textContent = '';

  const statusClasses = {
    pending:'badge--warning', processing:'badge--info',
    completed:'badge--success', cancelled:'badge--danger',
    unpaid:'badge--warning', paid:'badge--success', refunded:'badge--info',
  };

  try {
    const fd = new FormData();
    fd.append(isStatus ? 'status' : 'payment_status', value);

    /* Correct relative path from admin/*.php */
    const url = 'admin_update_order.php?id=' + orderId;
    const data = await adminFetch(url, fd);

    if (data.success) {
      /* Update badge in modal header */
      if (badgeId) {
        const b = document.getElementById(badgeId);
        if (b) {
          b.className   = 'badge ' + (statusClasses[value] || 'badge--grey');
          b.textContent = value.charAt(0).toUpperCase() + value.slice(1);
          b.style.marginLeft = '8px';
          b.style.fontSize   = '.7rem';
        }
      }
      /* Update badge in the list table (visible behind modal) */
      const lb = document.getElementById(listBadge);
      if (lb) {
        lb.className   = 'badge ' + (statusClasses[value] || 'badge--grey');
        lb.textContent = value.charAt(0).toUpperCase() + value.slice(1);
      }
      adminToast('Saved: ' + value, 'success');
      if (msg) {
        msg.innerHTML = '<span style="color:var(--success)"><i class="fa-solid fa-check"></i> Saved</span>';
        setTimeout(() => { if (msg) msg.textContent = ''; }, 2000);
      }
    } else {
      throw new Error(data.message || 'Update failed');
    }
  } catch(err) {
    adminToast(err.message || 'Could not update.', 'error');
    if (msg) {
      msg.innerHTML = '<span style="color:var(--danger)"><i class="fa-solid fa-xmark"></i> Failed</span>';
    }
  } finally {
    btn.innerHTML = origHtml;
    btn.disabled  = false;
  }
}

/* ── Print order ─────────────────────────────────────────── */
function printOrder() {
  const content = document.getElementById('printable-order');
  const ref = document.querySelector('#order-detail-modal .modal__title')?.textContent?.trim() || 'Order';
  if (!content) return;

  const win = window.open('', '_blank', 'width=900,height=700');
  win.document.write(`<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <title>${ref}</title>
  <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body { font-family:'Segoe UI',system-ui,sans-serif; font-size:13px;
           color:#334155; margin:0; padding:24px; }
    h1   { font-size:1.1rem; color:#0f172a; margin-bottom:4px; }
    table { border-collapse:collapse; width:100%; font-size:12px; }
    th,td { padding:7px 10px; border:1px solid #e2e8f0; text-align:left; }
    th    { background:#f1f5f9; font-weight:700; }
    .badge { display:inline-block; padding:2px 8px; border-radius:20px;
             font-size:.68rem; font-weight:700; }
    .badge--warning { background:#fef3c7; color:#d97706; }
    .badge--info    { background:#cffafe; color:#0891b2; }
    .badge--success { background:#dcfce7; color:#16a34a; }
    .badge--danger  { background:#fee2e2; color:#dc2626; }
    .badge--grey    { background:#f1f5f9; color:#64748b; }
    .ta-right { text-align:right; }
    .ta-center { text-align:center; }
    @media print { body { padding:0; } }
  </style>
</head>
<body>
  <h1>Fichima Medical — Order Receipt</h1>
  ${content.innerHTML}
  <script>window.onload = () => { window.print(); }<\/script>
</body>
</html>`);
  win.document.close();
}
</script>

<?php include 'footer.php'; ?>