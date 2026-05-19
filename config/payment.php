<?php
/* ── Ngrok Configuration ──────────────────────────────────────
   Cập nhật NGROK_URL mỗi khi địa chỉ ngrok thay đổi.
   Đây là nơi DUY NHẤT cần sửa khi ngrok đổi URL.
   Để trống ('') khi deploy lên server thật.
─────────────────────────────────────────────────────────────── */
define('NGROK_URL', 'https://aptly-rubbing-bullpen.ngrok-free.dev/moctra/');

/* URL webhook Pay2S sẽ gọi về — dùng trong Pay2S dashboard */
define('APP_WEBHOOK_URL', NGROK_URL . 'api/pay2s_webhook.php');

/* ── Pay2S Sandbox Configuration ─────────────────────────────
   Để dùng production thay BASE_URL bằng URL thật của Pay2S
   và cập nhật ACCOUNT_NO / ACCOUNT_NAME tương ứng.
─────────────────────────────────────────────────────────────── */
define('PAY2S_BASE_URL',     'https://sandbox.pay2s.vn/client/account-bank/ACB/999999999');
define('PAY2S_BANK_CODE',    'ACB');
define('PAY2S_ACCOUNT_NO',   '999999999');
define('PAY2S_ACCOUNT_NAME', 'MOCTRA THAI NGUYEN');
define('PAY2S_ORDER_PREFIX', 'MOCTRA_');
define('PAY2S_ACCESS_KEY',      '3268d2a2a56b8ecdb43954236702f6029f45b83dfe5dcac8629c84af078984f5');
define('PAY2S_SECRET_KEY',      '80533eeed4479d6413a4452ea931bf0116cf5f92113e2e0da1fce7cfff85786c');
define('PAY2S_PARTNER_CODE',    'PAY2SUD1LFQBOXXEH8WI');
define('PAY2S_API_CREATE',      'https://sandbox-payment.pay2s.vn/v1/gateway/api/create');
/* Token hiển thị trong Pay2S Dashboard → Webhooks → cột Token (icon chìa khóa).
   Dùng để verify checksum của bank monitoring webhook. Để trống nếu chưa có. */
define('PAY2S_WEBHOOK_TOKEN',   'ee04552313bdba8ed115aafda9f5879ae1014bd0b0eca5fe24');

/**
 * Gọi Pay2S API tạo payment, trả về array response.
 * Nếu thành công, response có key 'payUrl' để redirect khách.
 * Log chi tiết vào logs/pay2s_api.log để debug.
 */
function pay2s_create_payment(int $orderId, int $amount): array
{
    $requestId   = PAY2S_ORDER_PREFIX . $orderId . '_' . time();
    $orderRef    = PAY2S_ORDER_PREFIX . $orderId;
    $ipnUrl      = APP_WEBHOOK_URL;
    $redirectUrl = NGROK_URL . 'order_success.php?order_id=' . $orderId;
    $orderInfo   = 'Thanh toan don hang ' . $orderRef;
    $extraData   = '';
    $requestType = 'payWithATM';

    /* Signature: giống IPN — accessKey|amount|orderId|requestId (sort alpha, join |) */
    $sigFields = [
        'accessKey' => PAY2S_ACCESS_KEY,
        'amount'    => (string)$amount,
        'orderId'   => $orderRef,
        'requestId' => $requestId,
    ];
    ksort($sigFields);
    $sigString = implode('|', $sigFields);
    $signature = hash_hmac('sha256', $sigString, PAY2S_SECRET_KEY);

    $payload = [
        'partnerCode' => PAY2S_PARTNER_CODE,
        'accessKey'   => PAY2S_ACCESS_KEY,
        'requestId'   => $requestId,
        'amount'      => (string)$amount,
        'orderId'     => $orderRef,
        'orderInfo'   => $orderInfo,
        'redirectUrl' => $redirectUrl,
        'ipnUrl'      => $ipnUrl,
        'extraData'   => $extraData,
        'requestType' => $requestType,
        'signature'   => $signature,
        'lang'        => 'vi',
    ];

    $ch = curl_init(PAY2S_API_CREATE);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
    @file_put_contents(
        $logDir . '/pay2s_api.log',
        '[' . date('Y-m-d H:i:s') . '] CREATE orderId=' . $orderId . PHP_EOL
        . '  SIG: ' . $sigString . PHP_EOL
        . '  HTTP: ' . $httpCode . PHP_EOL
        . '  RES: '  . ($response ?: '(empty)') . PHP_EOL
        . ($curlErr ? '  ERR: ' . $curlErr . PHP_EOL : ''),
        FILE_APPEND | LOCK_EX
    );

    if ($curlErr) return ['resultCode' => -1, 'message' => $curlErr];

    return json_decode($response ?: '{}', true) ?? ['resultCode' => -1, 'message' => 'Invalid JSON'];
}

/**
 * Tạo link thanh toán Pay2S cho một đơn hàng.
 *
 * @param int $orderId  ID đơn hàng trong bảng orders
 * @param int $amount   Tổng tiền (VNĐ, integer)
 * @return string       URL đầy đủ dẫn đến trang thanh toán Pay2S
 */
function pay2s_url(int $orderId, int $amount): string
{
    $memo = PAY2S_ORDER_PREFIX . $orderId;
    return PAY2S_BASE_URL
        . '?amount=' . $amount
        . '&memo='   . urlencode($memo);
}

/**
 * Sinh mã đơn hàng theo quy tắc: ORD + YYYYMMDD + - + ID 4 chữ số.
 * Ví dụ: ORD20250501-0022
 */
function generate_order_code(int $orderId): string
{
    return 'ORD' . date('Ymd') . '-' . str_pad($orderId, 4, '0', STR_PAD_LEFT);
}

/**
 * Trả về URL ảnh QR từ api.qrserver.com (miễn phí, không cần API key).
 *
 * @param string $data  Nội dung QR (thường là order_code)
 * @param int    $size  Kích thước pixel (mặc định 200)
 */
function order_qr_url(string $data, int $size = 200): string
{
    return 'https://api.qrserver.com/v1/create-qr-code/'
        . '?size=' . $size . 'x' . $size
        . '&data=' . urlencode($data)
        . '&ecc=M&margin=4';
}

/**
 * Tạo URL ảnh QR chuyển khoản ngân hàng chuẩn VietQR.
 * Template compact2 gộp luôn logo ngân hàng, số TK, số tiền vào ảnh.
 *
 * @param int $orderId  ID đơn hàng (để sinh nội dung MOCTRA_{id})
 * @param int $amount   Số tiền (VNĐ)
 */
function vietqr_url(int $orderId, int $amount): string
{
    return 'https://img.vietqr.io/image/'
        . PAY2S_BANK_CODE . '-' . PAY2S_ACCOUNT_NO . '-compact2.png'
        . '?amount='      . $amount
        . '&addInfo='     . urlencode(PAY2S_ORDER_PREFIX . $orderId)
        . '&accountName=' . urlencode(PAY2S_ACCOUNT_NAME);
}
