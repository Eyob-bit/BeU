<?php
/**
 * Merchant: Update Order Status
 */
session_start();
require_once "../../includes/db.php";
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['merchant_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$merchant_id = $_SESSION['merchant_id'];
$order_id    = intval($_POST['order_id'] ?? 0);
$new_status  = trim($_POST['status'] ?? '');

$valid = ['pending','confirmed','preparing','ready','picked_up','on_the_way','delivered','cancelled'];
if (!$order_id || !in_array($new_status, $valid)) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit();
}

// Verify this order belongs to this merchant
$check_sql = "SELECT DISTINCT o.id FROM orders o
              JOIN order_items oi ON oi.order_id = o.id
              JOIN menu_items mi ON mi.id = oi.menu_item_id
              WHERE o.id = ? AND mi.merchant_id = ?";
$stmt = mysqli_prepare($conn, $check_sql);
mysqli_stmt_bind_param($stmt, 'ii', $order_id, $merchant_id);
mysqli_stmt_execute($stmt);
if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
    echo json_encode(['success' => false, 'message' => 'Order not found']);
    exit();
}

mysqli_begin_transaction($conn);
try {
    // Update status
    $usql  = "UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?";
    $ustmt = mysqli_prepare($conn, $usql);
    mysqli_stmt_bind_param($ustmt, 'si', $new_status, $order_id);
    if (!mysqli_stmt_execute($ustmt)) throw new Exception(mysqli_error($conn));

    // Add tracking entry
    $msg_map = [
        'confirmed'  => 'Order confirmed by store',
        'preparing'  => 'Store is preparing your order',
        'ready'      => 'Order is ready for pickup/delivery',
        'picked_up'  => 'Order picked up by driver',
        'on_the_way' => 'Driver is on the way',
        'delivered'  => 'Order delivered successfully',
        'cancelled'  => 'Order was cancelled by store',
    ];
    $msg  = $msg_map[$new_status] ?? 'Status updated to ' . $new_status;
    $tsql = "INSERT INTO order_tracking (order_id, status, message, created_by) VALUES (?, ?, ?, ?)";
    $tstmt = mysqli_prepare($conn, $tsql);
    mysqli_stmt_bind_param($tstmt, 'issi', $order_id, $new_status, $msg, $_SESSION['user_id']);
    mysqli_stmt_execute($tstmt);

    // If delivered → add notification for customer
    if ($new_status === 'delivered') {
        $oq = mysqli_prepare($conn, "SELECT user_id, order_number FROM orders WHERE id = ?");
        mysqli_stmt_bind_param($oq, 'i', $order_id);
        mysqli_stmt_execute($oq);
        $orow = mysqli_fetch_assoc(mysqli_stmt_get_result($oq));
        if ($orow) {
            $nsql  = "INSERT INTO notifications (user_id, title, message, type, related_id) VALUES (?, 'Order Delivered', ?, 'order', ?)";
            $nstmt = mysqli_prepare($conn, $nsql);
            $nmsg  = "Your order #{$orow['order_number']} has been delivered!";
            mysqli_stmt_bind_param($nstmt, 'isi', $orow['user_id'], $nmsg, $order_id);
            mysqli_stmt_execute($nstmt);
        }
    }

    mysqli_commit($conn);
    echo json_encode(['success' => true, 'message' => 'Status updated', 'new_status' => $new_status]);
} catch (Exception $e) {
    mysqli_rollback($conn);
    echo json_encode(['success' => false, 'message' => 'Update failed: ' . $e->getMessage()]);
}
