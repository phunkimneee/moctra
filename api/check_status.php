<?php
/**
 * api/check_status.php — Polling endpoint kiểm tra trạng thái thanh toán.
 *
 * GET /api/check_status.php?order_id=1025
 *
 * Response JSON:
 *   { "status": "pending" }   — chưa thanh toán / chưa xác nhận
 *   { "status": "paid"    }   — webhook đã xác nhận, đơn đang xử lý
 */
header('Content-Type: application/json; charset=utf-8');
header('ngrok-skip-browser-warning: any');

session_name('MOCTRA_SESSION');
session_set_cookie_params(['path' => '/', 'httponly' => true]);
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'pending']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$orderId = (int)($_GET['order_id'] ?? 0);
if ($orderId <= 0) {
    echo json_encode(['status' => 'pending']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$st = $conn->prepare(
    "SELECT status FROM orders WHERE id = ? AND user_id = ? LIMIT 1"
);
$st->bind_param('ii', $orderId, $userId);
$st->execute();
$row = $st->get_result()->fetch_assoc();

$isPaid = $row && in_array($row['status'], ['processing', 'shipping', 'delivered', 'reviewed'], true);

if ($isPaid) {
    echo json_encode(['status' => 'paid', 'order_id' => $orderId]);
    exit;
}

/* Kiểm tra có notification payment_mismatch cho đơn này không */
$stM = $conn->prepare(
    "SELECT id FROM notifications
     WHERE user_id = ? AND type = 'payment_mismatch' AND reference_id = ?
     ORDER BY created_at DESC LIMIT 1"
);
$stM->bind_param('ii', $userId, $orderId);
$stM->execute();
$mismatch = $stM->get_result()->fetch_assoc();

echo json_encode([
    'status'   => $mismatch ? 'mismatch' : 'pending',
    'order_id' => $orderId,
]);
