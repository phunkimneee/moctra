<?php
/**
 * api/pay2s_webhook.php — Webhook endpoint nhận callback từ Pay2S.
 *
 * Đăng ký URL này trong Pay2S Dashboard (Sandbox hoặc Production).
 * Khi chạy qua ngrok, đường dẫn đầy đủ là:
 *   APP_WEBHOOK_URL được định nghĩa trong config/payment.php
 *   → NGROK_URL/moctra/api/pay2s_webhook.php
 *
 * Toàn bộ logic xử lý nằm trong /payment_callback.php (một nơi duy nhất).
 */

/* Pay2S validate URL bằng GET trước khi lưu — trả 200 để qua validation */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'ok', 'service' => 'moctra-pay2s-webhook']);
    exit;
}

require_once dirname(__DIR__) . '/payment_callback.php';
