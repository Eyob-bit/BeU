<?php
/**
 * Merchant Orders Management
 */
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/login.php"); exit(); }

require_once "../includes/db.php";

// Resolve merchant_id
if (!isset($_SESSION['merchant_id'])) {
    $s = mysqli_prepare($conn, "SELECT merchant_id FROM merchants WHERE user_id = ? LIMIT 1");
    mysqli_stmt_bind_param($s, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($s);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    if (!$r) { header("Location: ../merchant/getStarted.php"); exit(); }
    $_SESSION['merchant_id'] = $r['merchant_id'];
}
$merchant_id = $_SESSION['merchant_id'];

// Merchant info for sidebar
$ms = mysqli_prepare($conn, "SELECT m.*, u.first_name, u.last_name FROM merchants m JOIN users u ON m.user_id = u.id WHERE m.merchant_id = ?");
mysqli_stmt_bind_param($ms, 'i', $merchant_id);
mysqli_stmt_execute($ms);
$merchant = mysqli_fetch_assoc(mysqli_stmt_get_result($ms));

// Filters
$status_filter = $_GET['status'] ?? 'all';
$date_filter   = $_GET['date']   ?? '';
$search        = trim($_GET['search'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$per_page      = 20;

$where = ["oi_sub.merchant_id = $merchant_id"];
if ($status_filter !== 'all') $where[] = "o.status = '" . db_escape($conn, $status_filter) . "'";
if ($date_filter)              $where[] = "DATE(o.created_at) = '" . db_escape($conn, $date_filter) . "'";
if ($search)                   $where[] = "(o.order_number LIKE '%" . db_escape($conn, $search) . "%' OR u.first_name LIKE '%" . db_escape($conn, $search) . "%' OR u.last_name LIKE '%" . db_escape($conn, $search) . "%')";

$where_sql = implode(' AND ', $where);

$total_sql = "SELECT COUNT(DISTINCT o.id) as cnt
              FROM orders o
              JOIN (SELECT DISTINCT order_id FROM order_items oi2
                    JOIN menu_items mi2 ON oi2.menu_item_id = mi2.id
                    WHERE mi2.merchant_id = $merchant_id) oi_sub ON oi_sub.order_id = o.id
              JOIN users u ON o.user_id = u.id
              WHERE $where_sql";
$total_row = mysqli_fetch_assoc(mysqli_query($conn, $total_sql));
$total     = (int)($total_row['cnt'] ?? 0);
$pages     = max(1, ceil($total / $per_page));
$offset    = ($page - 1) * $per_page;

$orders_sql = "SELECT DISTINCT o.id, o.order_number, o.total, o.subtotal, o.delivery_fee, o.tax,
                       o.status, o.payment_method, o.payment_status, o.order_type, o.created_at,
                       o.delivery_address, o.delivery_instructions, o.estimated_delivery_time,
                       u.first_name, u.last_name, u.phone,
                       (SELECT COUNT(*) FROM order_items oi3 WHERE oi3.order_id = o.id) as item_count
               FROM orders o
               JOIN (SELECT DISTINCT order_id FROM order_items oi2
                     JOIN menu_items mi2 ON oi2.menu_item_id = mi2.id
                     WHERE mi2.merchant_id = $merchant_id) oi_sub ON oi_sub.order_id = o.id
               JOIN users u ON o.user_id = u.id
               WHERE $where_sql
               ORDER BY o.created_at DESC
               LIMIT $per_page OFFSET $offset";
$orders_result = mysqli_query($conn, $orders_sql);

// Status counts
$counts_sql = "SELECT o.status, COUNT(DISTINCT o.id) as cnt
               FROM orders o
               JOIN (SELECT DISTINCT order_id FROM order_items oi2
                     JOIN menu_items mi2 ON oi2.menu_item_id = mi2.id
                     WHERE mi2.merchant_id = $merchant_id) oi_sub ON oi_sub.order_id = o.id
               GROUP BY o.status";
$counts = [];
$cr = mysqli_query($conn, $counts_sql);
while ($row = mysqli_fetch_assoc($cr)) $counts[$row['status']] = $row['cnt'];
$counts['all'] = array_sum($counts);

// Status config
$statuses = [
    'all'       => ['label' => 'All',       'color' => 'secondary'],
    'pending'   => ['label' => 'Pending',   'color' => 'warning'],
    'confirmed' => ['label' => 'Confirmed', 'color' => 'info'],
    'preparing' => ['label' => 'Preparing', 'color' => 'primary'],
    'ready'     => ['label' => 'Ready',     'color' => 'success'],
    'on_the_way'=> ['label' => 'On the Way','color' => 'info'],
    'delivered' => ['label' => 'Delivered', 'color' => 'success'],
    'cancelled' => ['label' => 'Cancelled', 'color' => 'danger'],
];

$currency = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'Br';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orders – BeU Merchant</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
body { background:#f5f5f5; }
.sidebar { width:250px; background:#000; position:fixed; height:100vh; overflow-y:auto; }
.main-content { margin-left:250px; padding:30px; }
.nav-link { color:rgba(255,255,255,.7); padding:13px 20px; display:block; transition:.2s; text-decoration:none; }
.nav-link:hover,.nav-link.active { color:#fff; background:rgba(255,255,255,.1); border-left:3px solid #fff; }
.nav-link i { width:20px; margin-right:8px; }
.store-info { background:rgba(255,255,255,.08); margin:15px; border-radius:8px; padding:15px; }
.order-card { background:#fff; border-radius:10px; margin-bottom:15px; box-shadow:0 2px 8px rgba(0,0,0,.06); overflow:hidden; }
.order-card-header { padding:15px 20px; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; justify-content:space-between; }
.order-card-body { padding:15px 20px; }
.status-badge { padding:4px 12px; border-radius:20px; font-size:12px; font-weight:600; }
.status-pending   { background:#fff3cd; color:#856404; }
.status-confirmed { background:#cfe2ff; color:#084298; }
.status-preparing { background:#d1ecf1; color:#0c5460; }
.status-ready     { background:#d4edda; color:#155724; }
.status-on_the_way { background:#cce5ff; color:#004085; }
.status-delivered { background:#d4edda; color:#155724; }
.status-cancelled { background:#f8d7da; color:#721c24; }
.filter-pill { border:2px solid #dee2e6; border-radius:20px; padding:6px 16px; font-size:.85rem; text-decoration:none; color:#555; transition:.2s; white-space:nowrap; }
.filter-pill:hover,.filter-pill.active { background:#000; color:#fff; border-color:#000; }
@media(max-width:992px) { .sidebar { width:60px; } .sidebar .nav-text,.store-info,.sidebar-header h4 { display:none; } .main-content { margin-left:60px; } }
</style>
</head>
<body>
<div class="d-flex">
  <!-- Sidebar -->
  <div class="sidebar">
    <div class="sidebar-header p-4 border-bottom" style="border-color:rgba(255,255,255,.1)!important;">
      <h4 class="text-white mb-0">BEU</h4>
      <small class="text-white-50">Merchant Portal</small>
    </div>
    <div class="store-info">
      <div class="text-white fw-semibold nav-text"><?= htmlspecialchars($merchant['store_name'] ?? '') ?></div>
      <span class="badge bg-success mt-1 nav-text">Active</span>
    </div>
    <nav>
      <a href="merchant_dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i><span class="nav-text">Dashboard</span></a>
      <a href="orders.php" class="nav-link active"><i class="bi bi-bag-check"></i><span class="nav-text">Orders</span></a>
      <a href="menu_manager.php" class="nav-link"><i class="bi bi-menu-button-wide"></i><span class="nav-text">Menu Manager</span></a>
      <a href="earnings.php" class="nav-link"><i class="bi bi-cash-stack"></i><span class="nav-text">Earnings</span></a>
      <a href="reports.php" class="nav-link"><i class="bi bi-bar-chart"></i><span class="nav-text">Reports</span></a>
      <a href="settings.php" class="nav-link"><i class="bi bi-gear"></i><span class="nav-text">Settings</span></a>
      <hr style="border-color:rgba(255,255,255,.1); margin:10px 20px;">
      <a href="customer_feedback.php" class="nav-link"><i class="bi bi-chat-dots"></i><span class="nav-text">Feedback</span></a>
      <a href="../auth/logout.php" class="nav-link"><i class="bi bi-box-arrow-right"></i><span class="nav-text">Logout</span></a>
    </nav>
  </div>

  <!-- Main -->
  <div class="main-content flex-fill">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <h2 class="mb-1">Orders</h2>
        <p class="text-muted mb-0"><?= $total ?> orders found</p>
      </div>
      <div class="d-flex gap-2">
        <input type="date" id="dateFilter" class="form-control"
               value="<?= htmlspecialchars($date_filter) ?>"
               onchange="applyFilter('date', this.value)">
        <form class="d-flex" onsubmit="return false;">
          <input type="text" id="searchInput" class="form-control" placeholder="Search orders…"
                 value="<?= htmlspecialchars($search) ?>">
          <button class="btn btn-dark ms-2" onclick="applyFilter('search', document.getElementById('searchInput').value)">
            <i class="bi bi-search"></i>
          </button>
        </form>
      </div>
    </div>

    <!-- Filter pills -->
    <div class="d-flex flex-wrap gap-2 mb-4">
      <?php foreach ($statuses as $key => $cfg): ?>
      <a href="?status=<?= $key ?>&date=<?= urlencode($date_filter) ?>&search=<?= urlencode($search) ?>"
         class="filter-pill <?= $status_filter === $key ? 'active' : '' ?>">
        <?= $cfg['label'] ?>
        <span class="badge bg-secondary ms-1"><?= $counts[$key] ?? 0 ?></span>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- Orders list -->
    <?php if ($orders_result && mysqli_num_rows($orders_result) > 0): ?>
      <?php while ($order = mysqli_fetch_assoc($orders_result)):
        // Get items for this merchant in this order
        $items_sql = "SELECT oi.*, mi.name as item_name_db
                      FROM order_items oi
                      JOIN menu_items mi ON oi.menu_item_id = mi.id
                      WHERE oi.order_id = ? AND mi.merchant_id = ?";
        $is = mysqli_prepare($conn, $items_sql);
        mysqli_stmt_bind_param($is, 'ii', $order['id'], $merchant_id);
        mysqli_stmt_execute($is);
        $order_items = mysqli_fetch_all(mysqli_stmt_get_result($is), MYSQLI_ASSOC);
      ?>
      <div class="order-card" id="order-<?= $order['id'] ?>">
        <div class="order-card-header">
          <div class="d-flex align-items-center gap-3">
            <div>
              <div class="fw-bold"><?= htmlspecialchars($order['order_number']) ?></div>
              <small class="text-muted"><?= date('M j, Y  g:i A', strtotime($order['created_at'])) ?></small>
            </div>
            <span class="status-badge status-<?= $order['status'] ?>">
              <?= ucwords(str_replace('_', ' ', $order['status'])) ?>
            </span>
          </div>
          <div class="d-flex align-items-center gap-2">
            <div class="text-end me-3">
              <div class="fw-bold"><?= $currency ?> <?= number_format($order['total'], 2) ?></div>
              <small class="text-muted"><?= $order['item_count'] ?> item(s)</small>
            </div>
            <select class="form-select form-select-sm" style="width:160px;"
                    onchange="updateStatus(<?= $order['id'] ?>, this.value, this)">
              <?php foreach ($statuses as $k => $cfg):
                if ($k === 'all') continue; ?>
              <option value="<?= $k ?>" <?= $order['status'] === $k ? 'selected' : '' ?>>
                <?= $cfg['label'] ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="order-card-body">
          <div class="row">
            <div class="col-md-5">
              <h6 class="text-muted mb-2">Customer</h6>
              <p class="mb-1 fw-semibold"><?= htmlspecialchars($order['first_name'] . ' ' . $order['last_name']) ?></p>
              <p class="text-muted mb-0"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($order['phone'] ?? '—') ?></p>
              <p class="text-muted mb-0"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($order['delivery_address']) ?></p>
              <?php if ($order['delivery_instructions']): ?>
              <p class="text-muted small mt-1"><i class="bi bi-info-circle me-1"></i><?= htmlspecialchars($order['delivery_instructions']) ?></p>
              <?php endif; ?>
            </div>
            <div class="col-md-4">
              <h6 class="text-muted mb-2">Items</h6>
              <?php foreach ($order_items as $oi): ?>
              <div class="d-flex justify-content-between text-sm">
                <span><?= htmlspecialchars($oi['item_name']) ?> &times; <?= $oi['quantity'] ?></span>
                <span class="text-muted"><?= $currency ?> <?= number_format($oi['subtotal'], 2) ?></span>
              </div>
              <?php endforeach; ?>
            </div>
            <div class="col-md-3 text-end">
              <h6 class="text-muted mb-2">Payment</h6>
              <p class="mb-1">
                <span class="badge bg-<?= $order['payment_status'] === 'paid' ? 'success' : 'warning' ?>">
                  <?= ucfirst($order['payment_status']) ?>
                </span>
              </p>
              <p class="text-muted mb-1"><?= ucwords(str_replace('_', ' ', $order['payment_method'])) ?></p>
              <?php if ($order['order_type'] === 'pickup'): ?>
              <span class="badge bg-info">Pickup</span>
              <?php else: ?>
              <span class="badge bg-secondary">Delivery</span>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
      <?php endwhile; ?>

      <!-- Pagination -->
      <?php if ($pages > 1): ?>
      <nav class="mt-4">
        <ul class="pagination justify-content-center">
          <?php for ($i = 1; $i <= $pages; $i++): ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>">
            <a class="page-link" href="?status=<?= $status_filter ?>&date=<?= urlencode($date_filter) ?>&search=<?= urlencode($search) ?>&page=<?= $i ?>">
              <?= $i ?>
            </a>
          </li>
          <?php endfor; ?>
        </ul>
      </nav>
      <?php endif; ?>

    <?php else: ?>
    <div class="text-center py-5">
      <i class="bi bi-bag-x display-1 text-muted"></i>
      <h4 class="mt-4">No orders found</h4>
      <p class="text-muted">Orders will appear here when customers place them.</p>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Toast notification -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index:9999;">
  <div id="statusToast" class="toast align-items-center text-white border-0" role="alert">
    <div class="d-flex">
      <div class="toast-body" id="toastMsg">Status updated!</div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function updateStatus(orderId, newStatus, select) {
  const originalValue = select.dataset.original || select.value;
  select.disabled = true;

  fetch('../account/ajax/ajax_update_order_status.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'order_id=' + orderId + '&status=' + encodeURIComponent(newStatus)
  })
  .then(r => r.json())
  .then(data => {
    select.disabled = false;
    const toast = new bootstrap.Toast(document.getElementById('statusToast'));
    const toastEl = document.getElementById('statusToast');

    if (data.success) {
      toastEl.classList.remove('bg-danger'); toastEl.classList.add('bg-success');
      document.getElementById('toastMsg').textContent = 'Status updated to: ' + newStatus;
      // Update badge
      const card = document.getElementById('order-' + orderId);
      const badge = card.querySelector('.status-badge');
      badge.className = 'status-badge status-' + newStatus;
      badge.textContent = newStatus.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
    } else {
      toastEl.classList.remove('bg-success'); toastEl.classList.add('bg-danger');
      document.getElementById('toastMsg').textContent = data.message || 'Update failed';
      select.value = originalValue;
    }
    toast.show();
  })
  .catch(() => {
    select.disabled = false;
    select.value = originalValue;
    alert('Network error. Please try again.');
  });
}

function applyFilter(type, value) {
  const url = new URL(window.location.href);
  url.searchParams.set(type, value);
  url.searchParams.set('page', '1');
  window.location.href = url.toString();
}
</script>
</body>
</html>
