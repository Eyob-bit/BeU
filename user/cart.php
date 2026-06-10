<?php
session_start();
require_once "../includes/db.php";
require_once "includes/auth_check.php";

$user_id = $_SESSION['user_id'];

// Get cart items
$sql  = "SELECT ci.cart_id, ci.menu_item_id, ci.quantity, ci.special_instructions,
                mi.name, mi.price, mi.image,
                m.store_name, m.merchant_id,
                (mi.price * ci.quantity) as subtotal
         FROM cart_items ci
         JOIN menu_items mi ON ci.menu_item_id = mi.id
         JOIN merchants m  ON m.merchant_id = mi.merchant_id
         WHERE ci.user_id = ? ORDER BY ci.created_at DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$stores = []; $subtotal = 0;
foreach ($rows as $r) {
    $mid = $r['merchant_id'];
    if (!isset($stores[$mid])) {
        $stores[$mid] = ['store_name' => $r['store_name'], 'merchant_id' => $mid, 'items' => [], 'subtotal' => 0, 'delivery_fee' => 0];
    }
    $stores[$mid]['items'][]  = $r;
    $stores[$mid]['subtotal'] += $r['subtotal'];
    $subtotal += $r['subtotal'];
}

$total_delivery = 0;
foreach (array_keys($stores) as $mid) {
    $ds = mysqli_prepare($conn, "SELECT delivery_fee FROM delivery_settings WHERE merchant_id = ?");
    mysqli_stmt_bind_param($ds, 'i', $mid);
    mysqli_stmt_execute($ds);
    $dr = mysqli_fetch_assoc(mysqli_stmt_get_result($ds));
    $fee = floatval($dr['delivery_fee'] ?? (defined('DEFAULT_DELIVERY_FEE') ? DEFAULT_DELIVERY_FEE : 30.00));
    $stores[$mid]['delivery_fee'] = $fee;
    $total_delivery += $fee;
}

$tax_rate = defined('TAX_RATE') ? TAX_RATE : 0.08;
$tax      = $subtotal * $tax_rate;
$grand    = $subtotal + $total_delivery + $tax;
$currency = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'Br';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Your Cart – BeU Delivery</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
body { background:#f5f5f5; }
.cart-item { background:#fff; border-radius:10px; padding:15px 20px; margin-bottom:12px; box-shadow:0 1px 6px rgba(0,0,0,.06); transition:.2s; }
.cart-item:hover { box-shadow:0 4px 16px rgba(0,0,0,.1); }
.qty-btn { width:32px; height:32px; border-radius:50%; border:2px solid #ddd; background:#fff; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; font-size:16px; line-height:1; transition:.15s; }
.qty-btn:hover { border-color:#000; background:#000; color:#fff; }
.qty-display { min-width:32px; text-align:center; font-weight:700; font-size:1.05rem; }
.store-header { background:#000; color:#fff; border-radius:10px 10px 0 0; padding:12px 20px; }
.store-section { margin-bottom:20px; }
.summary-box { background:#fff; border-radius:12px; padding:25px; box-shadow:0 2px 12px rgba(0,0,0,.08); position:sticky; top:80px; }
.checkout-btn { background:#000; color:#fff; border:none; border-radius:10px; padding:15px; font-size:1.05rem; font-weight:700; width:100%; transition:.2s; }
.checkout-btn:hover { background:#222; }
.item-image { width:70px; height:70px; object-fit:cover; border-radius:8px; }
.item-image-placeholder { width:70px; height:70px; border-radius:8px; background:linear-gradient(135deg,#f0f0f0,#e0e0e0); display:flex; align-items:center; justify-content:center; }
.toast-container { position:fixed; bottom:20px; right:20px; z-index:9999; }
</style>
</head>
<body>
<?php include "../partials/navbar.php"; ?>

<div class="container py-5">
  <div class="d-flex align-items-center mb-4 gap-3">
    <h2 class="mb-0 fw-bold">Your Cart</h2>
    <?php if (!empty($rows)): ?>
    <span class="badge bg-secondary fs-6"><?= array_sum(array_column($rows, 'quantity')) ?> items</span>
    <button class="btn btn-sm btn-outline-danger ms-auto" onclick="clearCart()">
      <i class="bi bi-trash me-1"></i>Clear Cart
    </button>
    <?php endif; ?>
  </div>

  <?php if (empty($rows)): ?>
  <div class="text-center py-5">
    <i class="bi bi-cart-x" style="font-size:5rem; color:#ccc;"></i>
    <h3 class="mt-4 fw-bold">Your cart is empty</h3>
    <p class="text-muted">Browse our restaurants and add something delicious!</p>
    <a href="home.php" class="btn btn-dark btn-lg mt-2">
      <i class="bi bi-shop me-2"></i>Browse Stores
    </a>
  </div>
  <?php else: ?>

  <div class="row g-4">
    <!-- Items -->
    <div class="col-lg-8" id="cartItems">
      <?php if (count($stores) > 1): ?>
      <div class="alert alert-info d-flex align-items-center mb-3">
        <i class="bi bi-info-circle-fill me-2 fs-5"></i>
        <div>
          <strong>Multi-store order</strong> — items from <?= count($stores) ?> restaurants.
          Separate orders and delivery fees apply per store.
        </div>
      </div>
      <?php endif; ?>

      <?php foreach ($stores as $mid => $store): ?>
      <div class="store-section" data-merchant="<?= $mid ?>">
        <div class="store-header d-flex align-items-center justify-content-between">
          <span class="fw-semibold"><i class="bi bi-shop me-2"></i><?= htmlspecialchars($store['store_name']) ?></span>
          <a href="store.php?id=<?= $mid ?>" class="btn btn-sm btn-outline-light">Add more</a>
        </div>
        <div style="background:#fff; border-radius:0 0 10px 10px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,.06);">
          <?php foreach ($store['items'] as $idx => $item): ?>
          <div class="cart-item<?= $idx < count($store['items']) - 1 ? ' border-bottom' : '' ?>"
               id="cart-row-<?= $item['menu_item_id'] ?>">
            <div class="d-flex align-items-center gap-3">
              <!-- Image -->
              <?php if (!empty($item['image']) && file_exists('../' . $item['image'])): ?>
              <img src="../<?= htmlspecialchars($item['image']) ?>" class="item-image" alt="">
              <?php else: ?>
              <div class="item-image-placeholder">
                <i class="bi bi-image text-muted fs-4"></i>
              </div>
              <?php endif; ?>

              <!-- Info -->
              <div class="flex-fill">
                <h6 class="mb-1 fw-bold"><?= htmlspecialchars($item['name']) ?></h6>
                <?php if ($item['special_instructions']): ?>
                <small class="text-muted"><i class="bi bi-chat-left-text me-1"></i><?= htmlspecialchars($item['special_instructions']) ?></small>
                <?php endif; ?>
                <div class="fw-semibold text-success mt-1">
                  <?= $currency ?> <?= number_format($item['price'], 2) ?>
                </div>
              </div>

              <!-- Qty controls -->
              <div class="d-flex align-items-center gap-2">
                <button class="qty-btn" onclick="updateQty(<?= $item['menu_item_id'] ?>, 'decrease')">−</button>
                <span class="qty-display" id="qty-<?= $item['menu_item_id'] ?>"><?= $item['quantity'] ?></span>
                <button class="qty-btn" onclick="updateQty(<?= $item['menu_item_id'] ?>, 'increase')">+</button>
              </div>

              <!-- Subtotal -->
              <div class="text-end" style="min-width:90px;">
                <div class="fw-bold" id="sub-<?= $item['menu_item_id'] ?>">
                  <?= $currency ?> <?= number_format($item['subtotal'], 2) ?>
                </div>
                <button class="btn btn-link text-danger p-0 mt-1" onclick="removeItem(<?= $item['menu_item_id'] ?>)">
                  <i class="bi bi-trash-fill"></i>
                </button>
              </div>
            </div>
          </div>
          <?php endforeach; ?>

          <!-- Store footer -->
          <div class="d-flex justify-content-between px-4 py-2 bg-light" style="font-size:.9rem;">
            <span>Delivery fee</span>
            <span class="fw-semibold"><?= $currency ?> <?= number_format($store['delivery_fee'], 2) ?></span>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Summary -->
    <div class="col-lg-4">
      <div class="summary-box">
        <h5 class="fw-bold mb-4">Order Summary</h5>
        <div class="d-flex justify-content-between mb-2">
          <span class="text-muted">Subtotal</span>
          <span id="sum-subtotal"><?= $currency ?> <?= number_format($subtotal, 2) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-2">
          <span class="text-muted">Delivery</span>
          <span><?= $currency ?> <?= number_format($total_delivery, 2) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-3">
          <span class="text-muted">Tax (<?= intval($tax_rate * 100) ?>%)</span>
          <span id="sum-tax"><?= $currency ?> <?= number_format($tax, 2) ?></span>
        </div>
        <hr>
        <div class="d-flex justify-content-between mb-4">
          <span class="fw-bold fs-5">Total</span>
          <span class="fw-bold fs-5" id="sum-total"><?= $currency ?> <?= number_format($grand, 2) ?></span>
        </div>

        <button class="checkout-btn" onclick="window.location.href='checkout.php'">
          <i class="bi bi-lock-fill me-2"></i>Proceed to Checkout
        </button>

        <a href="home.php" class="btn btn-outline-secondary w-100 mt-3">
          <i class="bi bi-arrow-left me-2"></i>Continue Shopping
        </a>
      </div>
    </div>
  </div>

  <?php endif; ?>
</div>

<!-- Toast -->
<div class="toast-container">
  <div id="cartToast" class="toast align-items-center text-white border-0" role="alert">
    <div class="d-flex">
      <div class="toast-body" id="toastBody">Done!</div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const CURRENCY    = '<?= $currency ?>';
const TAX_RATE    = <?= $tax_rate ?>;
const DELIVERY    = <?= $total_delivery ?>;
let SUBTOTAL      = <?= $subtotal ?>;

function showToast(msg, type = 'success') {
  const el = document.getElementById('cartToast');
  el.className = 'toast align-items-center text-white border-0 bg-' + type;
  document.getElementById('toastBody').textContent = msg;
  bootstrap.Toast.getOrCreateInstance(el).show();
}

function updateSummary(newSubtotal) {
  SUBTOTAL = newSubtotal;
  const tax   = SUBTOTAL * TAX_RATE;
  const total = SUBTOTAL + DELIVERY + tax;
  document.getElementById('sum-subtotal').textContent = CURRENCY + ' ' + SUBTOTAL.toFixed(2);
  document.getElementById('sum-tax').textContent      = CURRENCY + ' ' + tax.toFixed(2);
  document.getElementById('sum-total').textContent    = CURRENCY + ' ' + total.toFixed(2);
}

function updateQty(itemId, action) {
  fetch('ajax/ajax_update_cart.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'id=' + itemId + '&action=' + action
  })
  .then(r => r.json())
  .then(data => {
    if (!data.success) { showToast(data.message || 'Error', 'danger'); return; }

    const qty = data.new_quantity;
    if (qty === 0) {
      document.getElementById('cart-row-' + itemId)?.remove();
      // Check if page reload needed (cart empty)
      if (document.querySelectorAll('[id^="cart-row-"]').length === 0) location.reload();
    } else {
      document.getElementById('qty-' + itemId).textContent = qty;
      // Recalculate item subtotal (price = subtotal_display / old_qty)
      const subEl = document.getElementById('sub-' + itemId);
      if (subEl) {
        const oldTxt = subEl.textContent.replace(/[^\d.]/g, '');
        const oldQty = action === 'increase' ? qty - 1 : qty + 1;
        const price  = parseFloat(oldTxt) / oldQty;
        const newSub = price * qty;
        subEl.textContent = CURRENCY + ' ' + newSub.toFixed(2);
      }
    }
    updateSummary(data.cart_total - DELIVERY); // cart_total from server = items only
    updateSummary(data.cart_total);
    showToast(qty === 0 ? 'Item removed' : 'Cart updated');
  })
  .catch(() => showToast('Network error', 'danger'));
}

function removeItem(itemId) {
  if (!confirm('Remove this item?')) return;
  fetch('ajax/ajax_remove_from_cart.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'id=' + itemId
  })
  .then(r => r.json())
  .then(data => {
    if (data.success) {
      document.getElementById('cart-row-' + itemId)?.remove();
      updateSummary(data.cart_total);
      showToast('Item removed');
      if (document.querySelectorAll('[id^="cart-row-"]').length === 0) setTimeout(() => location.reload(), 800);
    }
  })
  .catch(() => showToast('Error removing item', 'danger'));
}

function clearCart() {
  if (!confirm('Clear your entire cart?')) return;
  fetch('ajax/ajax_clear_cart.php', { method: 'POST' })
    .then(r => r.json())
    .then(() => location.reload())
    .catch(() => location.reload());
}
</script>
</body>
</html>
