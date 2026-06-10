<?php
session_start();
require_once "../includes/db.php";
require_once "includes/auth_check.php";

$user_id = $_SESSION['user_id'];

// Get cart items grouped by store
$cart_sql = "SELECT ci.menu_item_id, ci.quantity, ci.special_instructions,
                    mi.name, mi.price, mi.merchant_id, m.store_name
             FROM cart_items ci
             JOIN menu_items mi ON ci.menu_item_id = mi.id
             JOIN merchants m ON mi.merchant_id = m.merchant_id
             WHERE ci.user_id = ?";
$stmt = mysqli_prepare($conn, $cart_sql);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$cart_result = mysqli_stmt_get_result($stmt);

$items = [];
$stores = [];
$subtotal = 0;
while ($row = mysqli_fetch_assoc($cart_result)) {
    $row_sub = $row['price'] * $row['quantity'];
    $subtotal += $row_sub;
    $mid = $row['merchant_id'];
    if (!isset($stores[$mid])) {
        $stores[$mid] = ['store_name' => $row['store_name'], 'items' => [], 'subtotal' => 0, 'delivery_fee' => 0];
    }
    $stores[$mid]['items'][] = $row;
    $stores[$mid]['subtotal'] += $row_sub;
    $items[] = $row;
}

if (empty($items)) { header("Location: cart.php"); exit(); }

// Delivery fees
$total_delivery_fee = 0;
foreach (array_keys($stores) as $mid) {
    $dstmt = mysqli_prepare($conn, "SELECT delivery_fee FROM delivery_settings WHERE merchant_id = ?");
    mysqli_stmt_bind_param($dstmt, "i", $mid);
    mysqli_stmt_execute($dstmt);
    $dr = mysqli_fetch_assoc(mysqli_stmt_get_result($dstmt));
    $fee = floatval($dr['delivery_fee'] ?? defined('DEFAULT_DELIVERY_FEE') ? DEFAULT_DELIVERY_FEE : 30.00);
    $stores[$mid]['delivery_fee'] = $fee;
    $total_delivery_fee += $fee;
}

$tax_rate = defined('TAX_RATE') ? TAX_RATE : 0.08;
$tax = $subtotal * $tax_rate;
$total = $subtotal + $total_delivery_fee + $tax;

// User info
$ustmt = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ?");
mysqli_stmt_bind_param($ustmt, "i", $user_id);
mysqli_stmt_execute($ustmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($ustmt));

// Saved addresses
$astmt = mysqli_prepare($conn, "SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC");
mysqli_stmt_bind_param($astmt, "i", $user_id);
mysqli_stmt_execute($astmt);
$addresses = mysqli_fetch_all(mysqli_stmt_get_result($astmt), MYSQLI_ASSOC);
$currency = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'Br';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout – BeU Delivery</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
body { background:#f8f9fa; }
.checkout-header { background:#000; color:#fff; padding:15px 0; }
.checkout-header a { color:#fff; text-decoration:none; }
.card { border:none; border-radius:12px; box-shadow:0 2px 12px rgba(0,0,0,.08); }
.payment-option { border:2px solid #e0e0e0; border-radius:10px; padding:15px; cursor:pointer; transition:.2s; margin-bottom:10px; }
.payment-option:hover, .payment-option.selected { border-color:#000; background:#f8f9fa; }
.payment-option .form-check-input:checked + label { font-weight:600; }
.payment-logo { width:40px; height:24px; object-fit:contain; }
.order-total-card { background:#000; color:#fff; border-radius:12px; padding:25px; }
.btn-place-order { background:#06C167; border:none; color:#fff; font-size:1.1rem; padding:15px; border-radius:10px; width:100%; font-weight:700; }
.btn-place-order:hover { background:#059e56; }
.step-indicator { display:flex; align-items:center; gap:10px; margin-bottom:20px; }
.step { width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px; }
.step.active { background:#000; color:#fff; }
.step.done { background:#06C167; color:#fff; }
.step-line { flex:1; height:2px; background:#e0e0e0; }
.step-line.done { background:#06C167; }
.telebirr-badge { background:linear-gradient(135deg,#1a73e8,#0d47a1); color:#fff; padding:3px 8px; border-radius:4px; font-size:11px; }
.mpesa-badge { background:linear-gradient(135deg,#4caf50,#2e7d32); color:#fff; padding:3px 8px; border-radius:4px; font-size:11px; }
.chapa-badge { background:linear-gradient(135deg,#ff6b35,#f7c948); color:#fff; padding:3px 8px; border-radius:4px; font-size:11px; }
#loading-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:9999; align-items:center; justify-content:center; }
#loading-overlay.show { display:flex; }
</style>
</head>
<body>
<!-- Loading Overlay -->
<div id="loading-overlay">
  <div class="text-center text-white">
    <div class="spinner-border mb-3" style="width:3rem;height:3rem;"></div>
    <h5>Processing your order...</h5>
    <p class="text-white-50">Please don't close this page</p>
  </div>
</div>

<!-- Header -->
<div class="checkout-header">
  <div class="container">
    <div class="d-flex justify-content-between align-items-center">
      <a href="home.php" class="fw-bold fs-5"><i class="bi bi-basket3 me-2"></i>BeU Delivery</a>
      <span class="text-white-50">Secure Checkout</span>
      <a href="cart.php"><i class="bi bi-arrow-left me-1"></i>Back to Cart</a>
    </div>
  </div>
</div>

<div class="container py-5">
  <!-- Step indicator -->
  <div class="step-indicator mb-4">
    <div class="step done"><i class="bi bi-check"></i></div>
    <div class="step-line done"></div>
    <div class="step active">2</div>
    <div class="step-line"></div>
    <div class="step">3</div>
  </div>

  <div class="row g-4">
    <!-- LEFT: Form -->
    <div class="col-lg-7">
      <form id="checkoutForm" novalidate>

        <!-- Delivery Details -->
        <div class="card mb-4 p-4">
          <h5 class="fw-bold mb-4"><i class="bi bi-geo-alt me-2"></i>Delivery Details</h5>

          <?php if (!empty($addresses)): ?>
          <div class="mb-3">
            <label class="form-label">Saved Addresses</label>
            <select id="addressSelect" class="form-select">
              <option value="">– Enter a new address –</option>
              <?php foreach ($addresses as $addr): ?>
              <option value="<?= $addr['address_id'] ?>"
                      data-line="<?= htmlspecialchars($addr['address_line1'] . ', ' . $addr['city']) ?>"
                      data-instr="<?= htmlspecialchars($addr['delivery_instructions'] ?? '') ?>"
                      <?= $addr['is_default'] ? 'selected' : '' ?>>
                <?= htmlspecialchars(ucfirst($addr['address_type']) . ': ' . $addr['address_line1'] . ', ' . $addr['city']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>

          <div class="mb-3">
            <label class="form-label fw-semibold">Delivery Address <span class="text-danger">*</span></label>
            <textarea name="delivery_address" id="deliveryAddress" class="form-control" rows="2"
                      placeholder="Street name, building, area…" required></textarea>
            <div class="invalid-feedback">Please enter your delivery address.</div>
          </div>

          <div class="mb-3">
            <label class="form-label">Additional Instructions</label>
            <input type="text" name="delivery_instructions" id="deliveryInstructions" class="form-control"
                   placeholder="e.g. Gate code, floor number…">
          </div>

          <div class="row mb-3">
            <div class="col-6">
              <label class="form-label fw-semibold">Phone Number <span class="text-danger">*</span></label>
              <input type="tel" name="phone" class="form-control"
                     value="<?= htmlspecialchars($user['phone'] ?? '') ?>" required
                     placeholder="09XXXXXXXX">
              <div class="invalid-feedback">Phone number required.</div>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Order Type</label>
              <select name="order_type" class="form-select" id="orderTypeSelect">
                <option value="delivery">Delivery</option>
                <option value="pickup">Pickup (Self collect)</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Payment Method -->
        <div class="card mb-4 p-4">
          <h5 class="fw-bold mb-4"><i class="bi bi-credit-card me-2"></i>Payment Method</h5>

          <!-- Cash -->
          <label class="payment-option d-flex align-items-center gap-3 selected" id="opt-cash" for="pay-cash">
            <input class="form-check-input m-0" type="radio" name="payment_method" id="pay-cash" value="cash" checked>
            <i class="bi bi-cash-coin fs-4 text-success"></i>
            <div>
              <div class="fw-semibold">Cash on Delivery</div>
              <small class="text-muted">Pay with cash when your order arrives</small>
            </div>
          </label>

          <!-- Chapa (Telebirr + CBE Birr + Amole via Chapa) -->
          <label class="payment-option d-flex align-items-center gap-3" id="opt-chapa" for="pay-chapa">
            <input class="form-check-input m-0" type="radio" name="payment_method" id="pay-chapa" value="chapa">
            <i class="bi bi-phone-vibrate fs-4 text-primary"></i>
            <div>
              <div class="fw-semibold">
                Chapa Pay
                <span class="telebirr-badge ms-1">Telebirr</span>
                <span class="chapa-badge ms-1">CBE Birr</span>
              </div>
              <small class="text-muted">Pay via Telebirr, CBE Birr, Amole &amp; more through Chapa</small>
            </div>
          </label>

          <!-- Telebirr Direct -->
          <label class="payment-option d-flex align-items-center gap-3" id="opt-telebirr" for="pay-telebirr">
            <input class="form-check-input m-0" type="radio" name="payment_method" id="pay-telebirr" value="telebirr">
            <i class="bi bi-phone fs-4" style="color:#1a73e8;"></i>
            <div>
              <div class="fw-semibold">
                Telebirr
                <span class="telebirr-badge ms-1">Direct</span>
              </div>
              <small class="text-muted">Pay directly with Ethio Telecom Telebirr wallet</small>
            </div>
          </label>

          <!-- M-Pesa -->
          <label class="payment-option d-flex align-items-center gap-3" id="opt-mpesa" for="pay-mpesa">
            <input class="form-check-input m-0" type="radio" name="payment_method" id="pay-mpesa" value="mpesa">
            <i class="bi bi-phone-fill fs-4" style="color:#4caf50;"></i>
            <div>
              <div class="fw-semibold">
                M-Pesa
                <span class="mpesa-badge ms-1">STK Push</span>
              </div>
              <small class="text-muted">A prompt will be sent to your M-Pesa number</small>
            </div>
          </label>

          <!-- M-Pesa phone input (show when selected) -->
          <div id="mpesa-phone-field" class="mt-3" style="display:none;">
            <label class="form-label fw-semibold">M-Pesa Phone Number</label>
            <div class="input-group">
              <span class="input-group-text">+251</span>
              <input type="tel" name="mpesa_phone" id="mpesa_phone" class="form-control"
                     placeholder="91 234 5678">
            </div>
          </div>

          <div class="alert alert-light border mt-3 mb-0">
            <i class="bi bi-shield-lock me-2 text-success"></i>
            <small>All payments are secured by 256-bit SSL encryption</small>
          </div>
        </div>

      </form>
    </div>

    <!-- RIGHT: Order Summary -->
    <div class="col-lg-5">
      <div class="card p-4 mb-4 sticky-top" style="top:20px;">
        <h5 class="fw-bold mb-3">Order Summary</h5>

        <?php if (count($stores) > 1): ?>
        <div class="alert alert-info py-2 mb-3">
          <i class="bi bi-shop me-1"></i>
          <strong>Multi-store order</strong> – <?= count($stores) ?> restaurants
        </div>
        <?php endif; ?>

        <?php foreach ($stores as $mid => $store): ?>
          <div class="mb-3">
            <div class="d-flex align-items-center mb-2">
              <i class="bi bi-shop me-2 text-muted"></i>
              <strong><?= htmlspecialchars($store['store_name']) ?></strong>
            </div>
            <?php foreach ($store['items'] as $it): ?>
            <div class="d-flex justify-content-between text-sm mb-1">
              <span class="text-muted"><?= htmlspecialchars($it['name']) ?> &times; <?= $it['quantity'] ?></span>
              <span><?= $currency ?> <?= number_format($it['price'] * $it['quantity'], 2) ?></span>
            </div>
            <?php endforeach; ?>
            <div class="d-flex justify-content-between text-muted" style="font-size:.85rem;">
              <span>Delivery fee</span>
              <span><?= $currency ?> <?= number_format($store['delivery_fee'], 2) ?></span>
            </div>
          </div>
          <?php if (!array_key_last($stores) !== $mid): ?><hr class="my-2"><?php endif; ?>
        <?php endforeach; ?>

        <hr>
        <div class="d-flex justify-content-between mb-1">
          <span>Subtotal</span>
          <span><?= $currency ?> <?= number_format($subtotal, 2) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-1" id="delivery-fee-row">
          <span>Total Delivery</span>
          <span id="delivery-fee-display"><?= $currency ?> <?= number_format($total_delivery_fee, 2) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-3">
          <span>Tax (<?= ($tax_rate * 100) ?>%)</span>
          <span><?= $currency ?> <?= number_format($tax, 2) ?></span>
        </div>

        <div class="order-total-card">
          <div class="d-flex justify-content-between align-items-center">
            <span class="fs-5">Total Amount</span>
            <span class="fs-4 fw-bold" id="grand-total"><?= $currency ?> <?= number_format($total, 2) ?></span>
          </div>
        </div>

        <button type="button" id="placeOrderBtn" class="btn-place-order mt-4">
          <i class="bi bi-lock-fill me-2"></i>Place Order
        </button>

        <p class="text-center text-muted mt-3 mb-0" style="font-size:.8rem;">
          By placing this order you agree to our
          <a href="#" class="text-dark">Terms of Service</a>
        </p>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const CURRENCY = '<?= $currency ?>';
const SUBTOTAL = <?= $subtotal ?>;
const DELIVERY_FEE = <?= $total_delivery_fee ?>;
const TAX = <?= $tax ?>;

// ── Address auto-fill ──────────────────────────────────────────────────────
const addrSelect = document.getElementById('addressSelect');
if (addrSelect) {
  addrSelect.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    if (this.value) {
      document.getElementById('deliveryAddress').value = opt.dataset.line || '';
      document.getElementById('deliveryInstructions').value = opt.dataset.instr || '';
    }
  });
  if (addrSelect.value) addrSelect.dispatchEvent(new Event('change'));
}

// ── Payment option highlight ───────────────────────────────────────────────
document.querySelectorAll('.payment-option').forEach(opt => {
  const radio = opt.querySelector('input[type=radio]');
  radio.addEventListener('change', () => {
    document.querySelectorAll('.payment-option').forEach(o => o.classList.remove('selected'));
    opt.classList.add('selected');
    document.getElementById('mpesa-phone-field').style.display =
      radio.value === 'mpesa' ? 'block' : 'none';
  });
});

// ── Order type → delivery fee ──────────────────────────────────────────────
document.getElementById('orderTypeSelect').addEventListener('change', function() {
  const isPickup = this.value === 'pickup';
  const fee = isPickup ? 0 : DELIVERY_FEE;
  document.getElementById('delivery-fee-display').textContent =
    isPickup ? 'FREE (Pickup)' : CURRENCY + ' ' + fee.toFixed(2);
  const total = SUBTOTAL + fee + TAX;
  document.getElementById('grand-total').textContent = CURRENCY + ' ' + total.toFixed(2);
});

// ── Place order ────────────────────────────────────────────────────────────
document.getElementById('placeOrderBtn').addEventListener('click', function() {
  const form = document.getElementById('checkoutForm');

  // Basic validation
  const addr = document.getElementById('deliveryAddress').value.trim();
  if (!addr) {
    document.getElementById('deliveryAddress').classList.add('is-invalid');
    document.getElementById('deliveryAddress').focus();
    return;
  }

  const overlay = document.getElementById('loading-overlay');
  overlay.classList.add('show');
  this.disabled = true;

  const fd = new FormData(form);

  fetch('process_order.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        if (data.requires_payment && data.checkout_url) {
          // Redirect to payment gateway
          window.location.href = data.checkout_url;
        } else {
          window.location.href = data.redirect || 'order_confirmation.php?id=' + data.order_id;
        }
      } else {
        overlay.classList.remove('show');
        document.getElementById('placeOrderBtn').disabled = false;
        showAlert(data.message || 'Failed to place order. Please try again.', 'danger');
      }
    })
    .catch(() => {
      overlay.classList.remove('show');
      document.getElementById('placeOrderBtn').disabled = false;
      showAlert('Network error. Please try again.', 'danger');
    });
});

function showAlert(msg, type) {
  const div = document.createElement('div');
  div.className = 'alert alert-' + type + ' alert-dismissible fade show position-fixed top-0 start-50 translate-middle-x mt-3';
  div.style.zIndex = 9999;
  div.innerHTML = msg + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
  document.body.appendChild(div);
  setTimeout(() => div.remove(), 5000);
}
</script>
</body>
</html>
