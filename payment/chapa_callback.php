<?php
/**
 * Chapa Payment Callback / Webhook Handler
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/payment_gateway.php';

$input = file_get_contents('php://input');
$data  = json_decode($input, true);

// Verify webhook signature
$signature = $_SERVER['HTTP_X_CHAPA_SIGNATURE'] ?? '';
if (!empty(CHAPA_WEBHOOK_SECRET) && CHAPA_WEBHOOK_SECRET !== 'your-webhook-secret-here') {
    $expected = hash_hmac('sha256', $input, CHAPA_WEBHOOK_SECRET);
    if (!hash_equals($expected, $signature)) {
        http_response_code(403);
        exit('Invalid signature');
    }
}

$tx_ref = $data['tx_ref'] ?? ($_GET['trx_ref'] ?? '');
$status = $data['status'] ?? '';

if (empty($tx_ref)) {
    http_response_code(400);
    exit('Missing tx_ref');
}

// Find order by reference number
$sql  = "SELECT order_id FROM transactions WHERE reference_number = ? LIMIT 1";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 's', $tx_ref);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$row) {
    http_response_code(404);
    exit('Transaction not found');
}

$gw = new PaymentGateway($conn);

if ($status === 'success' || strtolower($status) === 'success') {
    $gw->completePayment($row['order_id'], $tx_ref);
} else {
    // Mark failed
    $sql  = "UPDATE transactions SET status = 'failed', updated_at = NOW() WHERE reference_number = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $tx_ref);
    mysqli_stmt_execute($stmt);
}

http_response_code(200);
echo json_encode(['status' => 'ok']);
