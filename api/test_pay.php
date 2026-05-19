<?php
/**
 * api/test_pay.php — Dev only: giả lập webhook xác nhận thanh toán.
 * Chỉ hoạt động từ localhost. Xóa file này trước khi deploy production.
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Chỉ dùng trên localhost']);
    exit;
}

session_name('MOCTRA_SESSION');
session_set_cookie_params(['path' => '/', 'httponly' => true]);
session_start();

require_once __DIR__ . '/../config/db.php';

$orderId = (int)($_GET['order_id'] ?? 0);
if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Thiếu order_id']);
    exit;
}

$st = $conn->prepare("SELECT id, status, total, user_id FROM orders WHERE id = ? LIMIT 1");
$st->bind_param('i', $orderId);
$st->execute();
$order = $st->get_result()->fetch_assoc();

if (!$order) {
    http_response_code(404);
    echo json_encode(['error' => "Không tìm thấy đơn #$orderId"]);
    exit;
}

if ($order['status'] !== 'pending') {
    echo json_encode([
        'already'  => true,
        'status'   => $order['status'],
        'message'  => "Đơn #$orderId đã ở trạng thái '{$order['status']}' rồi.",
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$upd = $conn->prepare(
    "UPDATE orders SET status='processing', paid_at=NOW(), updated_at=NOW()
     WHERE id = ? AND status = 'pending'"
);
$upd->bind_param('i', $orderId);
$upd->execute();

if ($upd->affected_rows > 0) {
    $uid = (int)$order['user_id'];
    if ($uid > 0) {
        $msg = "Thanh toán đơn hàng #$orderId đã được xác nhận. Đơn đang được chuẩn bị!";
        $ins = $conn->prepare(
            "INSERT INTO notifications (user_id, type, reference_id, message, is_read, created_at)
             VALUES (?, 'payment_confirmed', ?, ?, 0, NOW())"
        );
        $ins->bind_param('iis', $uid, $orderId, $msg);
        $ins->execute();
    }
    echo json_encode([
        'success'  => true,
        'order_id' => $orderId,
        'total'    => $order['total'],
        'message'  => "OK",
    ], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['error' => 'Update thất bại'], JSON_UNESCAPED_UNICODE);
}
