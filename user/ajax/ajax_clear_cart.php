<?php
session_start();
require_once "../../includes/db.php";
require_once "../includes/auth_check.php";
header('Content-Type: application/json');

$user_id = $_SESSION['user_id'];
$sql  = "DELETE FROM cart_items WHERE user_id = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
echo json_encode(['success' => true, 'message' => 'Cart cleared']);
