<?php
/**
 * BeU Delivery – Payment Gateway Integration
 * Supports: Cash on Delivery, Chapa (Telebirr/CBE/M-Pesa via Chapa), Telebirr Direct, M-Pesa Direct
 */

class PaymentGateway {

    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PUBLIC: Initialize any payment method
    // ─────────────────────────────────────────────────────────────────────────
    public function initializePayment($order_id, $amount, $payment_method, $customer) {
        switch ($payment_method) {
            case 'cash':         return $this->processCash($order_id);
            case 'chapa':
            case 'mobile_money': return $this->initChapa($order_id, $amount, $customer);
            case 'telebirr':     return $this->initTelebirr($order_id, $amount, $customer);
            case 'mpesa':        return $this->initMpesa($order_id, $amount, $customer);
            default:
                return ['success' => false, 'message' => 'Unknown payment method: ' . $payment_method];
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CASH ON DELIVERY
    // ─────────────────────────────────────────────────────────────────────────
    private function processCash($order_id) {
        $sql = "UPDATE orders SET payment_status = 'pending' WHERE id = ?";
        $stmt = mysqli_prepare($this->conn, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $order_id);
        mysqli_stmt_execute($stmt);

        $this->logTransaction($order_id, 'cash', 'pending', 'COD-' . $order_id);

        return [
            'success'          => true,
            'message'          => 'Cash on delivery. Pay when your order arrives.',
            'payment_method'   => 'cash',
            'requires_action'  => false,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CHAPA  (Telebirr, CBE Birr, Amole, M-Pesa via Chapa)
    // ─────────────────────────────────────────────────────────────────────────
    private function initChapa($order_id, $amount, $customer) {
        $order = $this->getOrder($order_id);
        if (!$order) return ['success' => false, 'message' => 'Order not found'];

        $tx_ref = 'BEU-' . $order['order_number'] . '-' . time();

        $payload = [
            'amount'        => number_format((float)$amount, 2, '.', ''),
            'currency'      => 'ETB',
            'email'         => $customer['email'] ?: 'customer@beudelivery.com',
            'first_name'    => $customer['first_name'] ?: 'Customer',
            'last_name'     => $customer['last_name'] ?: '',
            'phone_number'  => $customer['phone'] ?: '',
            'tx_ref'        => $tx_ref,
            'callback_url'  => rtrim(APP_URL, '/') . '/payment/chapa_callback.php',
            'return_url'    => rtrim(APP_URL, '/') . '/user/order_confirmation.php?id=' . $order_id,
            'customization' => [
                'title'       => 'BeU Delivery',
                'description' => 'Payment for order ' . $order['order_number'],
                'logo'        => rtrim(APP_URL, '/') . '/public/images/logo.png',
            ],
        ];

        $response = $this->httpPost(
            CHAPA_API_URL . '/transaction/initialize',
            $payload,
            ['Authorization: Bearer ' . CHAPA_SECRET_KEY]
        );

        if ($response && isset($response['status']) && $response['status'] === 'success') {
            $checkout_url = $response['data']['checkout_url'];
            $this->logTransaction($order_id, 'chapa', 'processing', $tx_ref);
            return [
                'success'         => true,
                'message'         => 'Redirect to Chapa checkout',
                'payment_method'  => 'chapa',
                'requires_action' => true,
                'checkout_url'    => $checkout_url,
                'tx_ref'          => $tx_ref,
            ];
        }

        // Fallback for development (no real keys configured)
        if (APP_ENV === 'development') {
            $fake_url = 'https://checkout.chapa.co/checkout/payment/' . $tx_ref;
            $this->logTransaction($order_id, 'chapa', 'processing', $tx_ref);
            return [
                'success'         => true,
                'message'         => '[DEV] Chapa mock checkout',
                'payment_method'  => 'chapa',
                'requires_action' => true,
                'checkout_url'    => $fake_url,
                'tx_ref'          => $tx_ref,
                'dev_mode'        => true,
            ];
        }

        $err = $response['message'] ?? 'Failed to initialize Chapa payment';
        return ['success' => false, 'message' => $err];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // TELEBIRR  (Ethio Telecom direct USSD-push / h5 web payment)
    // ─────────────────────────────────────────────────────────────────────────
    private function initTelebirr($order_id, $amount, $customer) {
        $order = $this->getOrder($order_id);
        if (!$order) return ['success' => false, 'message' => 'Order not found'];

        $out_trade_no = 'BEU' . date('YmdHis') . rand(1000, 9999);
        $notify_url   = rtrim(APP_URL, '/') . '/payment/telebirr_callback.php';
        $return_url   = rtrim(APP_URL, '/') . '/user/order_confirmation.php?id=' . $order_id;

        // Build raw string to sign
        $timestamp = time();
        $nonce     = bin2hex(random_bytes(8));

        $raw = 'appId='   . TELEBIRR_APP_ID
             . '&appKey=' . TELEBIRR_APP_KEY
             . '&nonce='  . $nonce
             . '&notifyUrl=' . $notify_url
             . '&outTradeNo=' . $out_trade_no
             . '&returnApp=0'
             . '&returnUrl=' . $return_url
             . '&shortCode=' . TELEBIRR_SHORT_CODE
             . '&subject=BeU Delivery #' . $order['order_number']
             . '&timeoutExpress=30m'
             . '&timestamp=' . $timestamp
             . '&totalAmount=' . number_format((float)$amount, 2, '.', '')
             . '&tradeType=1';

        $sign = hash('sha256', $raw);

        $payload = json_encode([
            'appid'         => TELEBIRR_APP_ID,
            'sign'          => $sign,
            'ussd'          => base64_encode(json_encode([
                'appId'       => TELEBIRR_APP_ID,
                'nonce'       => $nonce,
                'notifyUrl'   => $notify_url,
                'outTradeNo'  => $out_trade_no,
                'returnApp'   => '0',
                'returnUrl'   => $return_url,
                'shortCode'   => TELEBIRR_SHORT_CODE,
                'subject'     => 'BeU Delivery #' . $order['order_number'],
                'timeoutExpress' => '30m',
                'timestamp'   => (string)$timestamp,
                'totalAmount' => number_format((float)$amount, 2, '.', ''),
                'tradeType'   => '1',
            ])),
        ]);

        $ch = curl_init(TELEBIRR_BASE_URL . '/api/checkout/c2b/h5');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 30,
        ]);
        $raw_resp  = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $resp = json_decode($raw_resp, true);

        if ($resp && isset($resp['data']['toPayUrl'])) {
            $this->logTransaction($order_id, 'telebirr', 'processing', $out_trade_no);
            return [
                'success'         => true,
                'message'         => 'Redirect to Telebirr',
                'payment_method'  => 'telebirr',
                'requires_action' => true,
                'checkout_url'    => $resp['data']['toPayUrl'],
                'tx_ref'          => $out_trade_no,
            ];
        }

        if (APP_ENV === 'development') {
            $this->logTransaction($order_id, 'telebirr', 'processing', $out_trade_no);
            return [
                'success'         => true,
                'message'         => '[DEV] Telebirr mock',
                'payment_method'  => 'telebirr',
                'requires_action' => true,
                'checkout_url'    => APP_URL . '/payment/telebirr_mock.php?order_id=' . $order_id . '&ref=' . $out_trade_no,
                'tx_ref'          => $out_trade_no,
                'dev_mode'        => true,
            ];
        }

        return ['success' => false, 'message' => $resp['message'] ?? 'Telebirr payment initialization failed'];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // M-PESA  (Safaricom STK Push)
    // ─────────────────────────────────────────────────────────────────────────
    private function initMpesa($order_id, $amount, $customer) {
        $order = $this->getOrder($order_id);
        if (!$order) return ['success' => false, 'message' => 'Order not found'];

        // 1. Get OAuth token
        $token = $this->getMpesaToken();
        if (!$token) {
            if (APP_ENV === 'development') {
                $ref = 'MPESA' . date('YmdHis');
                $this->logTransaction($order_id, 'mpesa', 'processing', $ref);
                return [
                    'success'        => true,
                    'message'        => '[DEV] M-Pesa mock STK push sent',
                    'payment_method' => 'mpesa',
                    'requires_action'=> true,
                    'tx_ref'         => $ref,
                    'checkout_url'   => APP_URL . '/payment/mpesa_mock.php?order_id=' . $order_id . '&ref=' . $ref,
                    'dev_mode'       => true,
                ];
            }
            return ['success' => false, 'message' => 'Failed to authenticate with M-Pesa'];
        }

        // 2. STK Push
        $timestamp    = date('YmdHis');
        $password     = base64_encode(MPESA_BUSINESS_SHORT_CODE . MPESA_PASSKEY . $timestamp);
        $phone        = $this->formatMpesaPhone($customer['phone'] ?? '');
        $amount_int   = (int)ceil((float)$amount);

        $payload = [
            'BusinessShortCode' => MPESA_BUSINESS_SHORT_CODE,
            'Password'          => $password,
            'Timestamp'         => $timestamp,
            'TransactionType'   => 'CustomerPayBillOnline',
            'Amount'            => $amount_int,
            'PartyA'            => $phone,
            'PartyB'            => MPESA_BUSINESS_SHORT_CODE,
            'PhoneNumber'       => $phone,
            'CallBackURL'       => MPESA_CALLBACK_URL,
            'AccountReference'  => 'BEU-' . $order['order_number'],
            'TransactionDesc'   => 'BeU Delivery Order ' . $order['order_number'],
        ];

        $response = $this->httpPost(
            MPESA_API_URL . '/mpesa/stkpush/v1/processrequest',
            $payload,
            ['Authorization: Bearer ' . $token]
        );

        if ($response && isset($response['ResponseCode']) && $response['ResponseCode'] === '0') {
            $checkout_request_id = $response['CheckoutRequestID'];
            $this->logTransaction($order_id, 'mpesa', 'processing', $checkout_request_id);
            return [
                'success'              => true,
                'message'              => 'STK Push sent to ' . $phone . '. Please enter your M-Pesa PIN.',
                'payment_method'       => 'mpesa',
                'requires_action'      => true,
                'checkout_request_id'  => $checkout_request_id,
                'tx_ref'               => $checkout_request_id,
            ];
        }

        return ['success' => false, 'message' => $response['errorMessage'] ?? 'M-Pesa STK push failed'];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // VERIFY PAYMENT  (called by webhook or callback page)
    // ─────────────────────────────────────────────────────────────────────────
    public function verifyPayment($order_id, $reference) {
        // Look up transaction
        $sql  = "SELECT * FROM transactions WHERE order_id = ? AND reference_number = ? LIMIT 1";
        $stmt = mysqli_prepare($this->conn, $sql);
        mysqli_stmt_bind_param($stmt, 'is', $order_id, $reference);
        mysqli_stmt_execute($stmt);
        $txn = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$txn) return ['success' => false, 'message' => 'Transaction not found'];

        // Verify with the appropriate gateway
        $verified = false;
        switch ($txn['payment_method']) {
            case 'chapa':
                $verified = $this->verifyChapaPayment($reference);
                break;
            case 'telebirr':
                $verified = true; // verified by callback signature
                break;
            case 'mpesa':
                $verified = true; // verified by callback signature
                break;
            case 'cash':
                $verified = true;
                break;
            default:
                $verified = APP_ENV === 'development'; // auto-verify in dev
        }

        if ($verified) {
            $this->completePayment($order_id, $reference);
            return ['success' => true, 'message' => 'Payment verified', 'status' => 'completed'];
        }

        return ['success' => false, 'message' => 'Payment not confirmed yet'];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // COMPLETE PAYMENT  (mark order as paid)
    // ─────────────────────────────────────────────────────────────────────────
    public function completePayment($order_id, $reference) {
        mysqli_begin_transaction($this->conn);
        try {
            // Update transaction
            $sql  = "UPDATE transactions SET status = 'completed', updated_at = NOW() WHERE order_id = ? AND reference_number = ?";
            $stmt = mysqli_prepare($this->conn, $sql);
            mysqli_stmt_bind_param($stmt, 'is', $order_id, $reference);
            mysqli_stmt_execute($stmt);

            // Update order
            $sql  = "UPDATE orders SET payment_status = 'paid', updated_at = NOW() WHERE id = ?";
            $stmt = mysqli_prepare($this->conn, $sql);
            mysqli_stmt_bind_param($stmt, 'i', $order_id);
            mysqli_stmt_execute($stmt);

            // Add tracking
            $msg  = 'Payment received. Order confirmed.';
            $sql  = "INSERT INTO order_tracking (order_id, status, message) VALUES (?, 'confirmed', ?)";
            $stmt = mysqli_prepare($this->conn, $sql);
            mysqli_stmt_bind_param($stmt, 'is', $order_id, $msg);
            mysqli_stmt_execute($stmt);

            mysqli_commit($this->conn);
            return true;
        } catch (Exception $e) {
            mysqli_rollback($this->conn);
            error_log('completePayment error: ' . $e->getMessage());
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // REFUND
    // ─────────────────────────────────────────────────────────────────────────
    public function processRefund($order_id, $amount, $reason = 'Customer request') {
        mysqli_begin_transaction($this->conn);
        try {
            $order = $this->getOrder($order_id);
            if (!$order) throw new Exception('Order not found');

            $ref = 'REFUND-' . uniqid();
            $sql = "INSERT INTO transactions (order_id, user_id, merchant_id, amount, transaction_type, status, reference_number, payment_method)
                    VALUES (?, ?, ?, ?, 'refund', 'completed', ?, 'refund')";
            $stmt = mysqli_prepare($this->conn, $sql);
            mysqli_stmt_bind_param($stmt, 'iiids', $order_id, $order['user_id'], $order['merchant_id'], $amount, $ref);
            mysqli_stmt_execute($stmt);

            $sql  = "UPDATE orders SET payment_status = 'refunded', status = 'refunded' WHERE id = ?";
            $stmt = mysqli_prepare($this->conn, $sql);
            mysqli_stmt_bind_param($stmt, 'i', $order_id);
            mysqli_stmt_execute($stmt);

            $msg  = 'Refund processed: ' . $reason;
            $sql  = "INSERT INTO order_tracking (order_id, status, message) VALUES (?, 'refunded', ?)";
            $stmt = mysqli_prepare($this->conn, $sql);
            mysqli_stmt_bind_param($stmt, 'is', $order_id, $msg);
            mysqli_stmt_execute($stmt);

            mysqli_commit($this->conn);
            return ['success' => true, 'message' => 'Refund processed', 'refund_reference' => $ref];
        } catch (Exception $e) {
            mysqli_rollback($this->conn);
            return ['success' => false, 'message' => 'Refund failed: ' . $e->getMessage()];
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────
    private function getOrder($order_id) {
        $sql  = "SELECT * FROM orders WHERE id = ? LIMIT 1";
        $stmt = mysqli_prepare($this->conn, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $order_id);
        mysqli_stmt_execute($stmt);
        return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    }

    private function logTransaction($order_id, $method, $status, $reference) {
        $order = $this->getOrder($order_id);
        if (!$order) return;

        // Upsert – delete old if exists then insert fresh
        $del  = "DELETE FROM transactions WHERE order_id = ? AND reference_number = ?";
        $stmt = mysqli_prepare($this->conn, $del);
        mysqli_stmt_bind_param($stmt, 'is', $order_id, $reference);
        mysqli_stmt_execute($stmt);

        $sql  = "INSERT INTO transactions (order_id, user_id, merchant_id, amount, transaction_type, payment_method, status, reference_number)
                 VALUES (?, ?, ?, ?, 'payment', ?, ?, ?)";
        $stmt = mysqli_prepare($this->conn, $sql);
        mysqli_stmt_bind_param($stmt, 'iiidsss',
            $order_id, $order['user_id'], $order['merchant_id'],
            $order['total'], $method, $status, $reference
        );
        mysqli_stmt_execute($stmt);
    }

    private function verifyChapaPayment($tx_ref) {
        $response = $this->httpGet(
            CHAPA_API_URL . '/transaction/verify/' . $tx_ref,
            ['Authorization: Bearer ' . CHAPA_SECRET_KEY]
        );
        return ($response && isset($response['status']) && $response['status'] === 'success'
            && isset($response['data']['status']) && $response['data']['status'] === 'success');
    }

    private function getMpesaToken() {
        $credentials = base64_encode(MPESA_CONSUMER_KEY . ':' . MPESA_CONSUMER_SECRET);
        $ch = curl_init(MPESA_API_URL . '/oauth/v1/generate?grant_type=client_credentials');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Authorization: Basic ' . $credentials],
            CURLOPT_TIMEOUT        => 15,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($resp, true);
        return $data['access_token'] ?? null;
    }

    private function formatMpesaPhone($phone) {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (substr($digits, 0, 3) === '251') return $digits;
        if (substr($digits, 0, 1) === '0') return '251' . substr($digits, 1);
        if (strlen($digits) === 9) return '251' . $digits;
        return $digits;
    }

    private function httpPost($url, $payload, $headers = []) {
        $ch = curl_init($url);
        $headers[] = 'Content-Type: application/json';
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($err) { error_log('HTTP POST error: ' . $err); return null; }
        return json_decode($resp, true);
    }

    private function httpGet($url, $headers = []) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($err) { error_log('HTTP GET error: ' . $err); return null; }
        return json_decode($resp, true);
    }
}
