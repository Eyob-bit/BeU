<?php
/**
 * Process Order – creates orders, triggers payment
 */
session_start();
require_once "../includes/db.php";
require_once "../includes/payment_gateway.php";
require_once "includes/auth_check.php";

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$user_id           = $_SESSION['user_id'];
$delivery_address  = trim($_POST['delivery_address'] ?? '');
$delivery_instr    = trim($_POST['delivery_instructions'] ?? '');
$payment_method    = $_POST['payment_method'] ?? 'cash';
$order_type        = $_POST['order_type'] ?? 'delivery';
$address_id        = intval($_POST['address_id'] ?? 0);
$phone             = trim($_POST['phone'] ?? '');

// ── Validation ──────────────────────────────────────────────────────────────
if (empty($delivery_address) && $order_type === 'delivery') {
    echo json_encode(['success' => false, 'message' => 'Delivery address is required']);
    exit();
}
$valid_methods = ['cash', 'chapa', 'mobile_money', 'telebirr', 'mpesa'];
if (!in_array($payment_method, $valid_methods)) {
    echo json_encode(['success' => false, 'message' => 'Invalid payment method']);
    exit();
}

// ── Get cart ────────────────────────────────────────────────────────────────
$sql  = "SELECT ci.menu_item_id, ci.quantity, ci.special_instructions,
                mi.name, mi.price, mi.merchant_id, m.store_name
         FROM cart_items ci
         JOIN menu_items mi ON ci.menu_item_id = mi.id
         JOIN merchants m  ON mi.merchant_id = m.merchant_id
         WHERE ci.user_id = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$cart_rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

if (empty($cart_rows)) {
    echo json_encode(['success' => false, 'message' => 'Your cart is empty']);
    exit();
}

// Group by merchant
$stores   = [];
$subtotal = 0;
foreach ($cart_rows as $row) {
    $mid = $row['merchant_id'];
    if (!isset($stores[$mid])) {
        $stores[$mid] = ['store_name' => $row['store_name'], 'items' => [], 'subtotal' => 0, 'delivery_fee' => 0];
    }
    $stores[$mid]['items'][]  = $row;
    $stores[$mid]['subtotal'] += $row['price'] * $row['quantity'];
    $subtotal += $row['price'] * $row['quantity'];
}

// Delivery fees & min-order check
$total_delivery_fee = 0;
foreach (array_keys($stores) as $mid) {
    $dstmt = mysqli_prepare($conn, "SELECT delivery_fee, min_order_amount FROM delivery_settings WHERE merchant_id = ?");
    mysqli_stmt_bind_param($dstmt, 'i', $mid);
    mysqli_stmt_execute($dstmt);
    $ds = mysqli_fetch_assoc(mysqli_stmt_get_result($dstmt));

    $fee = ($order_type === 'delivery') ? floatval($ds['delivery_fee'] ?? DEFAULT_DELIVERY_FEE) : 0;
    $stores[$mid]['delivery_fee'] = $fee;
    $total_delivery_fee += $fee;

    $min = floatval($ds['min_order_amount'] ?? 0);
    if ($min > 0 && $stores[$mid]['subtotal'] < $min) {
        echo json_encode([
            'success' => false,
            'message' => "Minimum order for {$stores[$mid]['store_name']} is " . CURRENCY_SYMBOL . ' ' . number_format($min, 2)
        ]);
        exit();
    }
}

$tax_rate = defined('TAX_RATE') ? TAX_RATE : 0.08;
$tax      = $subtotal * $tax_rate;
$total    = $subtotal + $total_delivery_fee + $tax;

// Get user for payment
$ustmt = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ?");
mysqli_stmt_bind_param($ustmt, 'i', $user_id);
mysqli_stmt_execute($ustmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($ustmt));
if ($phone) $user['phone'] = $phone;

// ── Database transaction ────────────────────────────────────────────────────
mysqli_begin_transaction($conn);
try {
    $created_orders = [];

    foreach ($stores as $mid => $store) {
        $order_number    = 'ORD-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
        $store_sub       = $store['subtotal'];
        $store_del       = $store['delivery_fee'];
        $store_tax       = $store_sub * $tax_rate;
        $store_total     = $store_sub + $store_del + $store_tax;
        $est_delivery    = date('Y-m-d H:i:s', strtotime('+' . rand(30, 45) . ' minutes'));

        $isql = "INSERT INTO orders (order_number, user_id, merchant_id, delivery_address_id, delivery_address,
                   delivery_instructions, subtotal, delivery_fee, tax, total, status, payment_method,
                   payment_status, order_type, estimated_delivery_time)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, 'pending', ?, ?)";
        $istmt = mysqli_prepare($conn, $isql);
        $aid = $address_id > 0 ? $address_id : null;
        mysqli_stmt_bind_param($istmt, 'siiissdddssss',
            $order_number, $user_id, $mid, $aid, $delivery_address,
            $delivery_instr, $store_sub, $store_del, $store_tax, $store_total,
            $payment_method, $order_type, $est_delivery
        );
        if (!mysqli_stmt_execute($istmt)) {
            throw new Exception("Failed to create order: " . mysqli_error($conn));
        }
        $order_id = mysqli_insert_id($conn);

        // Order items
        $iisql  = "INSERT INTO order_items (order_id, menu_item_id, item_name, quantity, price, subtotal, special_instructions) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $iistmt = mysqli_prepare($conn, $iisql);
        foreach ($store['items'] as $it) {
            $it_sub = $it['price'] * $it['quantity'];
            mysqli_stmt_bind_param($iistmt, 'iisidds',
                $order_id, $it['menu_item_id'], $it['name'],
                $it['quantity'], $it['price'], $it_sub, $it['special_instructions']
            );
            if (!mysqli_stmt_execute($iistmt)) {
                throw new Exception("Failed to insert order item: " . mysqli_error($conn));
            }
        }

        // Tracking
        $trsql  = "INSERT INTO order_tracking (order_id, status, message, created_by) VALUES (?, 'pending', 'Order placed', ?)";
        $trstmt = mysqli_prepare($conn, $trsql);
        mysqli_stmt_bind_param($trstmt, 'ii', $order_id, $user_id);
        mysqli_stmt_execute($trstmt);

        // Merchant earnings
        $msql  = "SELECT commission_rate FROM merchants WHERE merchant_id = ?";
        $mstmt = mysqli_prepare($conn, $msql);
        mysqli_stmt_bind_param($mstmt, 'i', $mid);
        mysqli_stmt_execute($mstmt);
        $mrow = mysqli_fetch_assoc(mysqli_stmt_get_result($mstmt));
        $comm_rate = floatval($mrow['commission_rate'] ?? DEFAULT_COMMISSION_RATE);
        $comm_amt  = ($store_sub * $comm_rate) / 100;
        $net_amt   = $store_sub - $comm_amt;

        $esql  = "INSERT INTO merchant_earnings (merchant_id, order_id, order_amount, commission_rate, commission_amount, net_amount) VALUES (?, ?, ?, ?, ?, ?)";
        $estmt = mysqli_prepare($conn, $esql);
        mysqli_stmt_bind_param($estmt, 'iiiddd', $mid, $order_id, $store_sub, $comm_rate, $comm_amt, $net_amt);
        mysqli_stmt_execute($estmt);

        // Update merchant order count
        mysqli_query($conn, "UPDATE merchants SET total_orders = total_orders + 1 WHERE merchant_id = $mid");

        // Notification
        $nsql  = "INSERT INTO notifications (user_id, title, message, type, related_id) VALUES (?, ?, ?, 'order', ?)";
        $nstmt = mysqli_prepare($conn, $nsql);
        $ntitle = 'Order Placed';
        $nmsg   = "Your order #{$order_number} from {$store['store_name']} has been placed!";
        mysqli_stmt_bind_param($nstmt, 'issi', $user_id, $ntitle, $nmsg, $order_id);
        mysqli_stmt_execute($nstmt);

        $created_orders[] = [
            'order_id'     => $order_id,
            'order_number' => $order_number,
            'merchant_id'  => $mid,
            'store_name'   => $store['store_name'],
            'total'        => $store_total,
        ];
    }

    // Clear cart
    $csql  = "DELETE FROM cart_items WHERE user_id = ?";
    $cstmt = mysqli_prepare($conn, $csql);
    mysqli_stmt_bind_param($cstmt, 'i', $user_id);
    mysqli_stmt_execute($cstmt);

    mysqli_commit($conn);

    // ── Payment ────────────────────────────────────────────────────────────
    // For multi-store we process payment on the first (largest) order total
    $primary_order = $created_orders[0];
    $primary_total = array_sum(array_column($created_orders, 'total'));

    // Use actual total across all sub-orders for payment
    $gw = new PaymentGateway($conn);
    // Update primary order total if multi-store (for single charge)
    if (count($created_orders) > 1) {
        // Re-use primary order id but amount = sum of all
        $primary_total = $total; // already calculated
    }

    $customer_data = [
        'user_id'    => $user_id,
        'first_name' => $user['first_name'] ?? 'Customer',
        'last_name'  => $user['last_name'] ?? '',
        'email'      => $user['email'] ?? '',
        'phone'      => $user['phone'] ?? $phone,
    ];

    $pay_result = $gw->initializePayment(
        $primary_order['order_id'],
        $primary_total,
        $payment_method,
        $customer_data
    );

    $confirm_url = (count($created_orders) === 1)
        ? 'order_confirmation.php?id=' . $primary_order['order_id']
        : 'orders.php?just_ordered=1';

    if ($pay_result['success']) {
        $response = [
            'success'      => true,
            'message'      => 'Order placed successfully!',
            'order_id'     => $primary_order['order_id'],
            'order_number' => $primary_order['order_number'],
            'orders'       => $created_orders,
            'redirect'     => $confirm_url,
        ];

        if (!empty($pay_result['checkout_url'])) {
            $response['requires_payment'] = true;
            $response['checkout_url']     = $pay_result['checkout_url'];
            $response['redirect']         = $pay_result['checkout_url'];
        }
        if (!empty($pay_result['dev_mode'])) {
            $response['dev_mode'] = true;
            $response['dev_note'] = $pay_result['message'];
        }

        echo json_encode($response);
    } else {
        // Payment init failed but order already created – don't rollback
        echo json_encode([
            'success'    => true,
            'message'    => 'Order placed. Please complete payment manually.',
            'order_id'   => $primary_order['order_id'],
            'redirect'   => $confirm_url,
            'pay_error'  => $pay_result['message'],
        ]);
    }

} catch (Exception $e) {
    mysqli_rollback($conn);
    error_log('process_order error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Order failed: ' . $e->getMessage()]);
}
