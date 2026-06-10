<?php
session_start();
require_once "../../includes/db.php";
require_once "../includes/auth_check.php";
header('Content-Type: application/json');

$item_id = intval($_POST['id'] ?? 0);
$user_id = $_SESSION['user_id'];

if (!$item_id) { echo json_encode(['success' => false, 'message' => 'Invalid item']); exit(); }

$sql  = "DELETE FROM cart_items WHERE user_id = ? AND menu_item_id = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ii', $user_id, $item_id);
mysqli_stmt_execute($stmt);

$tots = mysqli_prepare($conn, "SELECT SUM(ci.quantity) as cnt, SUM(mi.price * ci.quantity) as total
                                FROM cart_items ci JOIN menu_items mi ON mi.id = ci.menu_item_id
                                WHERE ci.user_id = ?");
mysqli_stmt_bind_param($tots, 'i', $user_id);
mysqli_stmt_execute($tots);
$totrow = mysqli_fetch_assoc(mysqli_stmt_get_result($tots));

echo json_encode([
    'success'    => true,
    'message'    => 'Item removed from cart',
    'cart_count' => (int)($totrow['cnt'] ?? 0),
    'cart_total' => floatval($totrow['total'] ?? 0),
]);
