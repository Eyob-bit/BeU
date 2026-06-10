<?php
/**
 * Telebirr Payment Callback Handler
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/payment_gateway.php';

$input = file_get_contents('php://input');
$data  = json_decode($input, true) ?? $_POST;

// Telebirr sends outTradeNo as the reference
$out_trade_no = $data['outTradeNo'] ?? ($data['out_trade_no'] ?? '');
$trade_status = $data['tradeStatus'] ?? ($data['trade_status'] ?? 'TRADE_SUCCESS');

if (empty($out_trade_no)) {
    http_response_code(400);
    exit('{"code":"FAIL","message":"Missing outTradeNo"}');
}

$sql  = "SELECT order_id FROM transactions WHERE reference_number = ? LIMIT 1";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 's', $out_trade_no);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$row) {
    http_response_code(404);
    exit('{"code":"FAIL","message":"Not found"}');
}

$gw = new PaymentGateway($conn);

if ($trade_status === 'TRADE_SUCCESS' || $trade_status === 'SUCCESS') {
    $gw->completePayment($row['order_id'], $out_trade_no);
} else {
    $sql  = "UPDATE transactions SET status = 'failed', updated_at = NOW() WHERE reference_number = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $out_trade_no);
    mysqli_stmt_execute($stmt);
}

echo '{"code":"SUCCESS","message":"OK"}';
