<?php
/**
 * M-Pesa STK Push Callback Handler
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/payment_gateway.php';

$input = file_get_contents('php://input');
$data  = json_decode($input, true);

$body = $data['Body']['stkCallback'] ?? null;
if (!$body) { http_response_code(400); exit; }

$result_code        = $body['ResultCode'];
$checkout_request_id = $body['CheckoutRequestID'];
$mpesa_ref          = null;

if ($result_code === 0) {
    // Successful
    foreach ($body['CallbackMetadata']['Item'] as $item) {
        if ($item['Name'] === 'MpesaReceiptNumber') {
            $mpesa_ref = $item['Value'];
        }
    }

    $sql  = "SELECT order_id FROM transactions WHERE reference_number = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $checkout_request_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($row) {
        // Update reference to actual M-Pesa receipt
        if ($mpesa_ref) {
            $sql  = "UPDATE transactions SET reference_number = ?, updated_at = NOW() WHERE reference_number = ?";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'ss', $mpesa_ref, $checkout_request_id);
            mysqli_stmt_execute($stmt);
            $checkout_request_id = $mpesa_ref;
        }
        $gw = new PaymentGateway($conn);
        $gw->completePayment($row['order_id'], $checkout_request_id);
    }
} else {
    // Failed
    $sql  = "UPDATE transactions SET status = 'failed', updated_at = NOW() WHERE reference_number = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $checkout_request_id);
    mysqli_stmt_execute($stmt);
}

http_response_code(200);
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
