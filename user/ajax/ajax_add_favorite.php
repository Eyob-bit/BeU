<?php
session_start();
require_once "../../includes/db.php";
require_once "../includes/auth_check.php";
header('Content-Type: application/json');

$merchant_id = intval($_POST['merchant_id'] ?? 0);
$user_id     = $_SESSION['user_id'];

if (!$merchant_id) { echo json_encode(['success' => false, 'message' => 'Invalid store']); exit(); }

// Toggle favorite
$check = mysqli_prepare($conn, "SELECT favorite_id FROM favorites WHERE user_id = ? AND merchant_id = ?");
mysqli_stmt_bind_param($check, 'ii', $user_id, $merchant_id);
mysqli_stmt_execute($check);
$exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

if ($exists) {
    $del  = mysqli_prepare($conn, "DELETE FROM favorites WHERE user_id = ? AND merchant_id = ?");
    mysqli_stmt_bind_param($del, 'ii', $user_id, $merchant_id);
    mysqli_stmt_execute($del);
    echo json_encode(['success' => true, 'action' => 'removed', 'message' => 'Removed from favorites']);
} else {
    $ins  = mysqli_prepare($conn, "INSERT INTO favorites (user_id, merchant_id) VALUES (?, ?)");
    mysqli_stmt_bind_param($ins, 'ii', $user_id, $merchant_id);
    mysqli_stmt_execute($ins);
    echo json_encode(['success' => true, 'action' => 'added', 'message' => 'Added to favorites']);
}
