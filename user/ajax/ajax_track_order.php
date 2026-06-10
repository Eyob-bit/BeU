<?php
session_start();
require_once "../../includes/db.php";
require_once "../includes/auth_check.php";
header('Content-Type: application/json');

$order_id = intval($_GET['order_id'] ?? 0);
$user_id  = $_SESSION['user_id'];

if (!$order_id) { echo json_encode(['success' => false, 'message' => 'Invalid order']); exit(); }

$sql  = "SELECT o.*, m.store_name, m.store_address FROM orders o JOIN merchants m ON m.merchant_id = o.merchant_id WHERE o.id = ? AND o.user_id = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ii', $order_id, $user_id);
mysqli_stmt_execute($stmt);
$order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$order) { echo json_encode(['success' => false, 'message' => 'Order not found']); exit(); }

$tsql  = "SELECT * FROM order_tracking WHERE order_id = ? ORDER BY created_at ASC";
$tstmt = mysqli_prepare($conn, $tsql);
mysqli_stmt_bind_param($tstmt, 'i', $order_id);
mysqli_stmt_execute($tstmt);
$tracking = mysqli_fetch_all(mysqli_stmt_get_result($tstmt), MYSQLI_ASSOC);

echo json_encode([
    'success'  => true,
    'order'    => [
        'id'              => $order['id'],
        'order_number'    => $order['order_number'],
        'status'          => $order['status'],
        'payment_status'  => $order['payment_status'],
        'total'           => $order['total'],
        'store_name'      => $order['store_name'],
        'estimated_time'  => $order['estimated_delivery_time'],
    ],
    'tracking' => $tracking,
]);
