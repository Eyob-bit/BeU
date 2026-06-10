<?php
/**
 * User auth check - for user-facing pages
 */
if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['user_id']) || empty($_SESSION['logged_in'])) {
    // Preserve the requested URL for post-login redirect
    $redirect = urlencode($_SERVER['REQUEST_URI']);
    header("Location: ../auth/login.php?redirect=" . $redirect);
    exit();
}
