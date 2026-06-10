<?php
session_start();
require_once "../../includes/db.php";
require_once "../includes/auth_check.php";
header('Content-Type: application/json');

$user_id = $_SESSION['user_id'];
$sql = "SELECT ci.cart_id, ci.menu_item_id as id, ci.quantity, ci.special_instructions,
               mi.name, mi.price, mi.image,
               m.store_name, m.merchant_id,
               (mi.price * ci.quantity) as subtotal
        FROM cart_items ci
        JOIN menu_items mi ON mi.id = ci.menu_item_id
        JOIN merchants  m  ON m.merchant_id = mi.merchant_id
        WHERE ci.user_id = ?
        ORDER BY ci.created_at DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$rows  = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$items = [];
$total = 0;
$count = 0;
foreach ($rows as $r) {
    $total += $r['subtotal'];
    $count += $r['quantity'];
    $items[] = [
        'id'          => (int)$r['id'],
        'cart_id'     => (int)$r['cart_id'],
        'name'        => $r['name'],
        'price'       => (float)$r['price'],
        'quantity'    => (int)$r['quantity'],
        'subtotal'    => (float)$r['subtotal'],
        'image'       => $r['image'],
        'store_name'  => $r['store_name'],
        'merchant_id' => (int)$r['merchant_id'],
    ];
}

echo json_encode([
    'success'    => true,
    'items'      => $items,
    'cart_count' => $count,
    'cart_total' => round($total, 2),
]);
