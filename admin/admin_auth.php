<?php
/**
 * Admin Authentication Guard
 */
if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['user_id']) || empty($_SESSION['logged_in'])) {
    header("Location: ../auth/login.php");
    exit();
}

if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    if (empty($_SESSION['user_roles']) || !in_array('admin', (array)$_SESSION['user_roles'])) {
        header("Location: ../index.php");
        exit();
    }
}

if (!isset($conn)) require_once "../includes/db.php";

$admin_id = (int)$_SESSION['user_id'];
$stmt = mysqli_prepare($conn, "SELECT id, first_name, last_name, email, user_type FROM users WHERE id = ? AND is_active = 1 LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $admin_id);
mysqli_stmt_execute($stmt);
$admin_user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$admin_user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}
