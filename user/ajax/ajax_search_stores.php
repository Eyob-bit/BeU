<?php
session_start();
require_once "../../includes/db.php";
require_once "../includes/auth_check.php";
header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) { echo json_encode(['success' => true, 'results' => []]); exit(); }

$like = '%' . $q . '%';
$sql  = "SELECT m.merchant_id, m.store_name, m.store_address, m.rating,
                sc.name as category
         FROM merchants m
         LEFT JOIN store_categories sc ON sc.category_id = m.category_id
         WHERE m.status = 'active'
           AND (m.store_name LIKE ? OR m.store_address LIKE ?)
         LIMIT 10";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ss', $like, $like);
mysqli_stmt_execute($stmt);
$rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

echo json_encode(['success' => true, 'results' => $rows]);
