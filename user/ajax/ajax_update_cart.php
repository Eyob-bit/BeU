<?php
session_start();
require_once "../../includes/db.php";
require_once "../includes/auth_check.php";
header('Content-Type: application/json');

$item_id  = intval($_POST['id'] ?? 0);
$action   = $_POST['action'] ?? 'increase';
$user_id  = $_SESSION['user_id'];

if (!$item_id) { echo json_encode(['success' => false, 'message' => 'Invalid item']); exit(); }

if ($action === 'increase') {
    $sql  = "INSERT INTO cart_items (user_id, menu_item_id, quantity) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE quantity = quantity + 1, updated_at = NOW()";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $user_id, $item_id);
    mysqli_stmt_execute($stmt);
} elseif ($action === 'decrease') {
    // Get current quantity first
    $qs = mysqli_prepare($conn, "SELECT quantity FROM cart_items WHERE user_id = ? AND menu_item_id = ?");
    mysqli_stmt_bind_param($qs, 'ii', $user_id, $item_id);
    mysqli_stmt_execute($qs);
    $qr = mysqli_fetch_assoc(mysqli_stmt_get_result($qs));
    $qty = $qr['quantity'] ?? 0;

    if ($qty <= 1) {
        $sql  = "DELETE FROM cart_items WHERE user_id = ? AND menu_item_id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'ii', $user_id, $item_id);
        mysqli_stmt_execute($stmt);
        $new_qty = 0;
    } else {
        $sql  = "UPDATE cart_items SET quantity = quantity - 1, updated_at = NOW() WHERE user_id = ? AND menu_item_id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'ii', $user_id, $item_id);
        mysqli_stmt_execute($stmt);
        $new_qty = $qty - 1;
    }
}

// Get new quantity
$ns = mysqli_prepare($conn, "SELECT quantity FROM cart_items WHERE user_id = ? AND menu_item_id = ?");
mysqli_stmt_bind_param($ns, 'ii', $user_id, $item_id);
mysqli_stmt_execute($ns);
$nr = mysqli_fetch_assoc(mysqli_stmt_get_result($ns));
$new_qty = $nr['quantity'] ?? 0;

// Get cart totals
$tots = mysqli_prepare($conn, "SELECT SUM(ci.quantity) as cnt, SUM(mi.price * ci.quantity) as total
                                FROM cart_items ci JOIN menu_items mi ON mi.id = ci.menu_item_id
                                WHERE ci.user_id = ?");
mysqli_stmt_bind_param($tots, 'i', $user_id);
mysqli_stmt_execute($tots);
$totrow = mysqli_fetch_assoc(mysqli_stmt_get_result($tots));

echo json_encode([
    'success'      => true,
    'new_quantity' => (int)$new_qty,
    'cart_count'   => (int)($totrow['cnt'] ?? 0),
    'cart_total'   => floatval($totrow['total'] ?? 0),
]);
