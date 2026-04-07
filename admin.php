<?php


require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Dashboard';
$activePage = 'dashboard';

/* ─── STATS ──────────────────────────────────────────────── */
function getStat(PDO $pdo, string $sql, array $params = []): int|string {
    try {
        $s = $pdo->prepare($sql);
        $s->execute($params);
        return $s->fetchColumn() ?? 0;
    } catch (PDOException $e) {
        return 0;
    }
}

$stats = [
    'products'    => getStat($pdo, "SELECT COUNT(*) FROM products WHERE is_active=1 AND deleted_at IS NULL"),
    'categories'  => getStat($pdo, "SELECT COUNT(*) FROM categories WHERE is_active=1 AND deleted_at IS NULL"),
    'users'       => getStat($pdo, "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL"),
    'subscribers' => getStat($pdo, "SELECT COUNT(*) FROM newsletter_subscribers WHERE is_active=1"),
    'quotes'      => getStat($pdo, "SELECT COUNT(*) FROM quote_requests"),
    'revenue'     => 0,
];

/* ─── ORDERS & REVENUE ───────────────────────────────────── */
try {
    $r   = $pdo->query("SELECT COUNT(*) as cnt, COALESCE(SUM(total_amount),0) as rev FROM orders");
    $row = $r->fetch();
    $stats['orders']  = (int)($row['cnt'] ?? 0);
    $stats['revenue'] = (float)($row['rev'] ?? 0);
} catch (PDOException $e) {
    $stats['orders']  = 0;
    $stats['revenue'] = 0;
}

/* ─── ORDERS BY STATUS (for donut chart) ─────────────────── */
$ordersByStatus = [];
try {
    $s = $pdo->query("SELECT status, COUNT(*) as cnt FROM orders GROUP BY status ORDER BY cnt DESC");
    foreach ($s->fetchAll() as $row) {
        $ordersByStatus[$row['status']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {}

/* ─── MONTHLY REVENUE (last 6 months, for line chart) ────── */
$revenueLabels = [];
$revenueData   = [];
try {
    $s = $pdo->query("
        SELECT DATE_FORMAT(created_at,'%b %Y') AS mon,
               COALESCE(SUM(total_amount), 0)  AS rev
        FROM orders
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
          AND status = 'completed'
        GROUP BY DATE_FORMAT(created_at,'%Y-%m')
        ORDER BY MIN(created_at) ASC
    ");
    foreach ($s->fetchAll() as $row) {
        $revenueLabels[] = $row['mon'];
        $revenueData[]   = (float)$row['rev'];
    }
} catch (PDOException $e) {}

/* ─── PRODUCTS ADDED PER MONTH (for bar chart) ───────────── */
$chartLabels = [];
$chartCounts = [];
try {
    $s = $pdo->query("
        SELECT DATE_FORMAT(created_at,'%b %Y') AS mon,
               COUNT(*) AS cnt
        FROM products
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(created_at,'%Y-%m')
        ORDER BY MIN(created_at) ASC
    ");
    foreach ($s->fetchAll() as $row) {
        $chartLabels[] = $row['mon'];
        $chartCounts[] = (int)$row['cnt'];
    }
} catch (PDOException $e) {}

/* ─── TOP CATEGORIES BY PRODUCT COUNT ───────────────────── */
$topCategories   = [];
$topCatLabels    = [];
$topCatCounts    = [];
try {
    $s = $pdo->query("
        SELECT c.name, COUNT(p.id) AS cnt
        FROM categories c
        LEFT JOIN products p ON p.category_id = c.id AND p.deleted_at IS NULL AND p.is_active = 1
        WHERE c.deleted_at IS NULL
        GROUP BY c.id, c.name
        ORDER BY cnt DESC
        LIMIT 6
    ");
    foreach ($s->fetchAll() as $row) {
        $topCatLabels[]  = $row['name'];
        $topCatCounts[]  = (int)$row['cnt'];
        $topCategories[] = $row;
    }
} catch (PDOException $e) {}

/* ─── RECENT ORDERS ──────────────────────────────────────── */
$recentOrders = [];
try {
    $s = $pdo->query("
        SELECT o.id, o.status, o.total_amount, o.created_at,
               u.first_name, u.last_name, u.email
        FROM orders o
        LEFT JOIN users u ON u.id = o.user_id
        ORDER BY o.created_at DESC LIMIT 6
    ");
    $recentOrders = $s->fetchAll();
} catch (PDOException $e) {}

/* ─── RECENT QUOTES ──────────────────────────────────────── */
$recentQuotes = [];
try {
    $s = $pdo->query("
        SELECT reference, first_name, last_name, organisation, status, created_at
        FROM quote_requests ORDER BY created_at DESC LIMIT 5
    ");
    $recentQuotes = $s->fetchAll();
} catch (PDOException $e) {}

/* ─── LOW STOCK PRODUCTS (≤5 units) ─────────────────────── */
$lowStock = [];
try {
    $s = $pdo->query("
        SELECT p.name, p.stock_qty, p.price, c.name AS cat
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.is_active=1 AND p.deleted_at IS NULL AND p.stock_qty <= 5
        ORDER BY p.stock_qty ASC
        LIMIT 5
    ");
    $lowStock = $s->fetchAll();
} catch (PDOException $e) {}

/* ─── STATUS MAPS ────────────────────────────────────────── */
$orderStatusMap = [
    'pending'    => 'badge--warning',
    'processing' => 'badge--info',
    'completed'  => 'badge--success',
    'cancelled'  => 'badge--danger',
];
$quoteStatusMap = [
    'pending'   => 'badge--warning',
    'reviewed'  => 'badge--info',
    'quoted'    => 'badge--primary',
    'accepted'  => 'badge--success',
    'rejected'  => 'badge--danger',
    'closed'    => 'badge--grey',
];

/* Chart.js via CDN */
$extraJs = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>';

include 'header.php';
?>

<!-- ════════════════════════════════════════════════════════════
     PAGE HEADER
════════════════════════════════════════════════════════════ -->
<div class="page-header">
  <div>
    <h1 class="page-header__title">Dashboard</h1>
    <p class="page-header__sub">
      Welcome back, <strong><?= htmlspecialchars(currentAdmin()['name']) ?></strong>.
      Here's what's happening today — <?= date('l, d F Y') ?>.
    </p>
  </div>
  <div class="page-header__actions">
    <a href="ad_products.php" class="btn btn--ghost">
      <i class="fa-solid fa-box"></i> Products
    </a>
    <a href="ad-product.php" class="btn btn--primary">
      <i class="fa-solid fa-plus"></i> Add Product
    </a>
  </div>
</div>


<!-- ════════════════════════════════════════════════════════════
     STAT CARDS  (6 cards, auto-fit grid from admin.css)
════════════════════════════════════════════════════════════ -->
<div class="stats-grid">

  <!-- Products -->
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--blue">
      <i class="fa-solid fa-box-medical"></i>
    </div>
    <div>
      <div class="stat-card__value"><?= number_format((int)$stats['products']) ?></div>
      <div class="stat-card__label">Active Products</div>
    </div>
  </div>

  <!-- Users -->
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--green">
      <i class="fa-solid fa-users"></i>
    </div>
    <div>
      <div class="stat-card__value"><?= number_format((int)$stats['users']) ?></div>
      <div class="stat-card__label">Registered Users</div>
    </div>
  </div>

  <!-- Orders -->
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--amber">
      <i class="fa-solid fa-cart-shopping"></i>
    </div>
    <div>
      <div class="stat-card__value"><?= number_format((int)$stats['orders']) ?></div>
      <div class="stat-card__label">Total Orders</div>
    </div>
  </div>

  <!-- Revenue -->
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--green">
      <i class="fa-solid fa-circle-dollar-to-slot"></i>
    </div>
    <div>
      <div class="stat-card__value" style="font-size:1.35rem">
        KSh <?= number_format((float)$stats['revenue'], 0) ?>
      </div>
      <div class="stat-card__label">Total Revenue</div>
    </div>
  </div>

  <!-- Quote Requests -->
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--teal">
      <i class="fa-regular fa-file-lines"></i>
    </div>
    <div>
      <div class="stat-card__value"><?= number_format((int)$stats['quotes']) ?></div>
      <div class="stat-card__label">Quote Requests</div>
    </div>
  </div>

  <!-- Newsletter -->
  <div class="stat-card">
    <div class="stat-card__icon stat-card__icon--purple">
      <i class="fa-solid fa-envelope-open-text"></i>
    </div>
    <div>
      <div class="stat-card__value"><?= number_format((int)$stats['subscribers']) ?></div>
      <div class="stat-card__label">Subscribers</div>
    </div>
  </div>

</div><!-- /stats-grid -->


<!-- ════════════════════════════════════════════════════════════
     CHARTS ROW  (Revenue line + Products bar)
════════════════════════════════════════════════════════════ -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px">

  <!-- Revenue over time (line) -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-solid fa-chart-line"></i> Revenue (Last 6 Months)
      </span>
      <span class="badge badge--success">Completed orders</span>
    </div>
    <div class="card__body" style="height:220px;position:relative">
      <canvas id="revenueChart"></canvas>
    </div>
  </div>

  <!-- Products added per month (bar) -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-solid fa-chart-bar"></i> New Products (Last 6 Months)
      </span>
    </div>
    <div class="card__body" style="height:220px;position:relative">
      <canvas id="productsChart"></canvas>
    </div>
  </div>

</div><!-- /charts row -->


<!-- ════════════════════════════════════════════════════════════
     SECOND CHARTS ROW  (Order status donut + Top categories)
════════════════════════════════════════════════════════════ -->
<div style="display:grid;grid-template-columns:1fr 2fr;gap:20px;margin-bottom:20px">

  <!-- Order status donut -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-solid fa-chart-pie"></i> Orders by Status
      </span>
    </div>
    <div class="card__body" style="display:flex;flex-direction:column;align-items:center;gap:16px">
      <div style="height:180px;width:180px;position:relative">
        <canvas id="statusChart"></canvas>
      </div>
      <!-- Legend -->
      <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center">
        <?php
        $donutColours = ['pending'=>'#d97706','processing'=>'#0891b2','completed'=>'#16a34a','cancelled'=>'#dc2626'];
        foreach ($ordersByStatus as $st => $cnt): ?>
          <span class="badge"
                style="background:<?= $donutColours[$st] ?? '#94a3b8' ?>18;
                       color:<?= $donutColours[$st] ?? '#64748b' ?>;
                       border:1px solid <?= $donutColours[$st] ?? '#94a3b8' ?>40">
            <?= ucfirst($st) ?>: <?= $cnt ?>
          </span>
        <?php endforeach; ?>
        <?php if (empty($ordersByStatus)): ?>
          <span class="text-muted" style="font-size:.82rem">No orders yet</span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Top categories horizontal bar -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-solid fa-tags"></i> Products per Category
      </span>
      <a href="ad_categories.php" class="btn btn--ghost btn--sm">View All</a>
    </div>
    <div class="card__body" style="height:220px;position:relative">
      <canvas id="categoryChart"></canvas>
    </div>
  </div>

</div><!-- /second charts row -->


<!-- ════════════════════════════════════════════════════════════
     DATA TABLES ROW  (Recent Orders + Recent Quotes)
════════════════════════════════════════════════════════════ -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px">

  <!-- Recent Orders -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-solid fa-cart-shopping"></i> Recent Orders
      </span>
      <a href="orders.php" class="btn btn--ghost btn--sm">View All</a>
    </div>

    <?php if (empty($recentOrders)): ?>
      <div class="empty-state">
        <i class="fa-solid fa-cart-shopping"></i>
        <h3>No orders yet</h3>
        <p>Orders will appear here once customers start purchasing.</p>
      </div>
    <?php else: ?>
    <div class="table-wrap" style="border:none;border-radius:0">
      <table class="data-table">
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer</th>
            <th>Amount</th>
            <th>Status</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentOrders as $o): ?>
          <tr>
            <td>
              <span style="font-weight:700;color:var(--primary)">#<?= (int)$o['id'] ?></span>
            </td>
            <td>
              <div style="font-weight:600;font-size:.875rem">
                <?= htmlspecialchars($o['first_name'] . ' ' . $o['last_name']) ?>
              </div>
              <div class="text-muted fs-sm"><?= htmlspecialchars($o['email']) ?></div>
            </td>
            <td>
              <strong>KSh <?= number_format((float)$o['total_amount'], 0) ?></strong>
            </td>
            <td>
              <span class="badge <?= $orderStatusMap[$o['status']] ?? 'badge--grey' ?>">
                <?= ucfirst(htmlspecialchars($o['status'])) ?>
              </span>
            </td>
            <td class="text-muted fs-sm">
              <?= date('d M', strtotime($o['created_at'])) ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div><!-- /recent orders -->


  <!-- Recent Quotes -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-regular fa-file-lines"></i> Recent Quotes
      </span>
      <a href="quotes.php" class="btn btn--ghost btn--sm">View All</a>
    </div>

    <?php if (empty($recentQuotes)): ?>
      <div class="empty-state">
        <i class="fa-regular fa-file-lines"></i>
        <h3>No quotes yet</h3>
        <p>Quote requests from the website will appear here.</p>
      </div>
    <?php else: ?>
    <div class="table-wrap" style="border:none;border-radius:0">
      <table class="data-table">
        <thead>
          <tr>
            <th>Reference</th>
            <th>Name</th>
            <th>Organisation</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentQuotes as $q): ?>
          <tr>
            <td>
              <code style="font-size:.72rem;color:var(--primary);font-weight:600">
                <?= htmlspecialchars($q['reference']) ?>
              </code>
            </td>
            <td style="font-weight:600;font-size:.875rem">
              <?= htmlspecialchars($q['first_name'] . ' ' . $q['last_name']) ?>
            </td>
            <td class="text-muted fs-sm">
              <?= htmlspecialchars($q['organisation']) ?>
            </td>
            <td>
              <span class="badge <?= $quoteStatusMap[$q['status']] ?? 'badge--grey' ?>">
                <?= ucfirst(htmlspecialchars($q['status'])) ?>
              </span>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div><!-- /recent quotes -->

</div><!-- /tables row -->


<!-- ════════════════════════════════════════════════════════════
     BOTTOM ROW  (Low Stock alert + Quick Actions)
════════════════════════════════════════════════════════════ -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:32px">

  <!-- Low Stock -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-solid fa-triangle-exclamation" style="color:var(--warning)"></i>
        Low Stock Alert
      </span>
      <a href="products.php" class="btn btn--ghost btn--sm">All Products</a>
    </div>

    <?php if (empty($lowStock)): ?>
      <div class="empty-state" style="padding:28px 20px">
        <i class="fa-solid fa-circle-check" style="color:var(--success)"></i>
        <p>All products are well stocked.</p>
      </div>
    <?php else: ?>
    <div class="table-wrap" style="border:none;border-radius:0">
      <table class="data-table">
        <thead>
          <tr><th>Product</th><th>Category</th><th>Stock</th><th>Price</th></tr>
        </thead>
        <tbody>
          <?php foreach ($lowStock as $p): ?>
          <tr>
            <td style="font-weight:600;font-size:.875rem;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
              <?= htmlspecialchars($p['name']) ?>
            </td>
            <td class="text-muted fs-sm"><?= htmlspecialchars($p['cat'] ?? '—') ?></td>
            <td>
              <span class="badge <?= (int)$p['stock_qty'] === 0 ? 'badge--danger' : 'badge--warning' ?>">
                <?= (int)$p['stock_qty'] ?> left
              </span>
            </td>
            <td class="text-muted fs-sm">KSh <?= number_format((float)$p['price'], 0) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div><!-- /low stock -->


  <!-- Quick Actions -->
  <div class="card">
    <div class="card__header">
      <span class="card__title">
        <i class="fa-solid fa-bolt"></i> Quick Actions
      </span>
    </div>
    <div class="card__body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">

        <a href="add-product.php"
           style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                  gap:8px;padding:20px 12px;background:var(--primary-light);
                  border:1.5px solid var(--primary-border);border-radius:var(--radius-lg);
                  text-decoration:none;transition:all .15s;color:var(--primary)"
           onmouseover="this.style.background='var(--primary)';this.style.color='#fff'"
           onmouseout="this.style.background='var(--primary-light)';this.style.color='var(--primary)'">
          <i class="fa-solid fa-plus-circle" style="font-size:1.4rem"></i>
          <span style="font-size:.82rem;font-weight:700;text-align:center">Add Product</span>
        </a>

        <a href="categories.php"
           style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                  gap:8px;padding:20px 12px;background:var(--success-light);
                  border:1.5px solid var(--success-border);border-radius:var(--radius-lg);
                  text-decoration:none;transition:all .15s;color:var(--success)"
           onmouseover="this.style.background='var(--success)';this.style.color='#fff'"
           onmouseout="this.style.background='var(--success-light)';this.style.color='var(--success)'">
          <i class="fa-solid fa-tags" style="font-size:1.4rem"></i>
          <span style="font-size:.82rem;font-weight:700;text-align:center">Categories</span>
        </a>

        <a href="orders.php"
           style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                  gap:8px;padding:20px 12px;background:var(--warning-light);
                  border:1.5px solid var(--warning-border);border-radius:var(--radius-lg);
                  text-decoration:none;transition:all .15s;color:var(--warning)"
           onmouseover="this.style.background='var(--warning)';this.style.color='#fff'"
           onmouseout="this.style.background='var(--warning-light)';this.style.color='var(--warning)'">
          <i class="fa-solid fa-cart-shopping" style="font-size:1.4rem"></i>
          <span style="font-size:.82rem;font-weight:700;text-align:center">Orders</span>
        </a>

        <a href="newsletter.php"
           style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                  gap:8px;padding:20px 12px;background:var(--purple-light);
                  border:1.5px solid #c4b5fd;border-radius:var(--radius-lg);
                  text-decoration:none;transition:all .15s;color:var(--purple)"
           onmouseover="this.style.background='var(--purple)';this.style.color='#fff'"
           onmouseout="this.style.background='var(--purple-light)';this.style.color='var(--purple)'">
          <i class="fa-solid fa-envelope-open-text" style="font-size:1.4rem"></i>
          <span style="font-size:.82rem;font-weight:700;text-align:center">Newsletter</span>
        </a>

        <a href="quotes.php"
           style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                  gap:8px;padding:20px 12px;background:var(--info-light);
                  border:1.5px solid var(--info-border);border-radius:var(--radius-lg);
                  text-decoration:none;transition:all .15s;color:var(--info)"
           onmouseover="this.style.background='var(--info)';this.style.color='#fff'"
           onmouseout="this.style.background='var(--info-light)';this.style.color='var(--info)'">
          <i class="fa-regular fa-file-lines" style="font-size:1.4rem"></i>
          <span style="font-size:.82rem;font-weight:700;text-align:center">Quotes</span>
        </a>

        <a href="users.php"
           style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                  gap:8px;padding:20px 12px;background:var(--grey-100);
                  border:1.5px solid var(--border);border-radius:var(--radius-lg);
                  text-decoration:none;transition:all .15s;color:var(--text-muted)"
           onmouseover="this.style.background='var(--grey-800)';this.style.color='#fff'"
           onmouseout="this.style.background='var(--grey-100)';this.style.color='var(--text-muted)'">
          <i class="fa-solid fa-users" style="font-size:1.4rem"></i>
          <span style="font-size:.82rem;font-weight:700;text-align:center">Users</span>
        </a>

      </div>
    </div>
  </div><!-- /quick actions -->

</div><!-- /bottom row -->


<!-- ════════════════════════════════════════════════════════════
     CHART.JS INITIALISATION
     Four charts: Revenue (line), Products (bar),
                  Orders by status (donut), Top categories (horizontal bar)
════════════════════════════════════════════════════════════ -->
<script>
/* ── Shared Chart.js defaults ─────────────────────────────── */
Chart.defaults.font.family = "'DM Sans', system-ui, sans-serif";
Chart.defaults.font.size   = 12;
Chart.defaults.color       = '#64748b';

const PALETTE = {
  primary  : '#1a5cc8',
  success  : '#16a34a',
  warning  : '#d97706',
  danger   : '#dc2626',
  info     : '#0891b2',
  purple   : '#7c3aed',
  grid     : '#f1f5f9',
};

/* Graceful no-data helper */
function fallback(labels, data, fallbackLabel = 'No data') {
  return labels.length ? { labels, data } : { labels: [fallbackLabel], data: [0] };
}

/* ── 1. Revenue Line Chart ─────────────────────────────────── */
(function () {
  const ctx = document.getElementById('revenueChart');
  if (!ctx) return;
  const fd = fallback(
    <?= json_encode($revenueLabels) ?>,
    <?= json_encode($revenueData) ?>
  );
  new Chart(ctx, {
    type: 'line',
    data: {
      labels: fd.labels,
      datasets: [{
        label: 'Revenue (KSh)',
        data:  fd.data,
        fill:  true,
        tension: 0.4,
        borderColor: PALETTE.primary,
        backgroundColor: 'rgba(26,92,200,.08)',
        borderWidth: 2.5,
        pointBackgroundColor: PALETTE.primary,
        pointRadius: 4,
        pointHoverRadius: 6,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: ctx => ' KSh ' + Number(ctx.parsed.y).toLocaleString()
          }
        }
      },
      scales: {
        x: { grid: { color: PALETTE.grid } },
        y: {
          beginAtZero: true,
          grid: { color: PALETTE.grid },
          ticks: {
            callback: v => 'KSh ' + Number(v).toLocaleString()
          }
        }
      }
    }
  });
})();

/* ── 2. Products Added Bar Chart ───────────────────────────── */
(function () {
  const ctx = document.getElementById('productsChart');
  if (!ctx) return;
  const fd = fallback(
    <?= json_encode($chartLabels) ?>,
    <?= json_encode($chartCounts) ?>
  );
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: fd.labels,
      datasets: [{
        label: 'Products Added',
        data:  fd.data,
        backgroundColor: 'rgba(26,92,200,.14)',
        borderColor:     PALETTE.primary,
        borderWidth: 2,
        borderRadius: 6,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false } },
        y: {
          beginAtZero: true,
          ticks: { precision: 0 },
          grid: { color: PALETTE.grid }
        }
      }
    }
  });
})();

/* ── 3. Orders by Status Donut ─────────────────────────────── */
(function () {
  const ctx = document.getElementById('statusChart');
  if (!ctx) return;

  const statusData   = <?= json_encode(array_values($ordersByStatus ?: ['No orders' => 1])) ?>;
  const statusLabels = <?= json_encode(array_map('ucfirst', array_keys($ordersByStatus ?: ['No orders' => 1]))) ?>;
  const colours      = [PALETTE.warning, PALETTE.info, PALETTE.success, PALETTE.danger,
                        '#7c3aed', '#94a3b8'];

  new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: statusLabels,
      datasets: [{
        data: statusData,
        backgroundColor: colours.slice(0, statusLabels.length),
        borderWidth: 2,
        borderColor: '#fff',
        hoverBorderWidth: 3,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '68%',
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: ctx => ' ' + ctx.label + ': ' + ctx.parsed
          }
        }
      }
    }
  });
})();

/* ── 4. Top Categories Horizontal Bar ─────────────────────── */
(function () {
  const ctx = document.getElementById('categoryChart');
  if (!ctx) return;
  const fd = fallback(
    <?= json_encode($topCatLabels) ?>,
    <?= json_encode($topCatCounts) ?>
  );

  const bgColours = [
    'rgba(26,92,200,.75)','rgba(22,163,74,.75)','rgba(217,119,6,.75)',
    'rgba(8,145,178,.75)','rgba(124,58,237,.75)','rgba(220,38,38,.75)',
  ];

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: fd.labels,
      datasets: [{
        label: 'Products',
        data:  fd.data,
        backgroundColor: fd.labels.map((_, i) => bgColours[i % bgColours.length]),
        borderRadius: 5,
        borderSkipped: false,
      }]
    },
    options: {
      indexAxis: 'y',           /* horizontal bars */
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: {
          beginAtZero: true,
          ticks: { precision: 0 },
          grid: { color: PALETTE.grid }
        },
        y: { grid: { display: false } }
      }
    }
  });
})();
</script>

<!-- ── Responsive: stack charts on narrow screens ────────── -->
<style>
  @media (max-width: 900px) {
    [style*="grid-template-columns:1fr 1fr"],
    [style*="grid-template-columns:1fr 2fr"] {
      grid-template-columns: 1fr !important;
    }
  }
</style>

<?php include 'footer.php'; ?>