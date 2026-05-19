<?php
/**
 * Pay2S Webhook Callback — Mộc Trà
 * ─────────────────────────────────────────────────────────────
 * Đăng ký URL webhook này trong dashboard Pay2S:
 *   → Xem hằng số APP_WEBHOOK_URL trong config/payment.php
 *   (Chỉ cần sửa NGROK_URL ở đó khi ngrok đổi địa chỉ)
 *
 * ── Test bằng curl ───────────────────────────────────────────
 * Với MOCTRA_ prefix (khuyến nghị):
 *   curl -s -X POST \
 *     {APP_WEBHOOK_URL} \
 *     -H "Content-Type: application/json" \
 *     -H "ngrok-skip-browser-warning: any" \
 *     -d '{"content":"MOCTRA_22","amount":150000}'
 *
 * Với order_code format (fallback):
 *   -d '{"content":"ORD20250501-0022","amount":150000}'
 *
 * ── Bypass trang cảnh báo ngrok ──────────────────────────────
 * Cách 1 — Thêm header vào mỗi request:
 *   -H "ngrok-skip-browser-warning: any"
 *
 * Cách 2 — Khởi động ngrok với header tự động:
 *   ngrok http 80 --request-header-add "ngrok-skip-browser-warning: any"
 *
 * ── Định dạng memo phải khớp (theo thứ tự ưu tiên) ──────────
 * 1. MOCTRA_{orderId}    → vd: MOCTRA_22
 * 2. order_code trong DB → vd: ORD20250501-0022
 *
 * ── Log file ─────────────────────────────────────────────────
 * logs/payment_callback.log  (tự tạo, xem để debug)
 */

header('Content-Type: application/json; charset=utf-8');
header('ngrok-skip-browser-warning: any'); /* bypass cảnh báo khi test qua browser */

/* ── File-based logger (dễ debug hơn error_log trên XAMPP) ── */
$_cbLogFile = __DIR__ . '/logs/payment_callback.log';
if (!is_dir(__DIR__ . '/logs')) {
    @mkdir(__DIR__ . '/logs', 0755, true);
}

function cbLog(string $msg): void
{
    global $_cbLogFile;
    @file_put_contents(
        $_cbLogFile,
        '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

function cbJson(bool $ok, string $msg, int $code = 200): never
{
    http_response_code($code);
    cbLog("RESPONSE {$code}: " . ($ok ? 'OK' : 'ERR') . " — {$msg}");
    echo json_encode(['success' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit();
}

/* ── Chỉ chấp nhận POST ── */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $method = $_SERVER['REQUEST_METHOD'] ?? '?';
    cbLog("REJECTED non-POST: {$method}");
    cbJson(false, 'Method not allowed', 405);
}

/* ── Parse body (JSON hoặc form-data) ── */
$rawBody = (string)file_get_contents('php://input');
$data    = json_decode($rawBody ?: '{}', true);
if (!is_array($data) || empty($data)) {
    $data = $_POST ?: [];
}

cbLog('─── NEW REQUEST ───────────────────────');
cbLog('IP: ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
cbLog('RAW: ' . ($rawBody ?: json_encode($_POST, JSON_UNESCAPED_UNICODE)));

require_once __DIR__ . '/config/payment.php';

/* ── Unwrap "transactions" array (format thực tế Pay2S bank monitoring gửi về):
   { "transactions": [{ "content": "MOCTRA_25", "transferAmount": 550000, ... }] }
── */
if (isset($data['transactions']) && is_array($data['transactions']) && !empty($data['transactions'])) {
    cbLog("Detected transactions[] wrapper — unwrapping first item");
    $data = $data['transactions'][0];
}

/* ── Detect format:
   A) Pay2S Payment Gateway IPN  → có 'accessKey'
   B) Pay2S Bank Monitoring       → có 'transactionNumber' hoặc 'transferAmount' (từ Chuyển tiền Demo)
   C) Curl test / format cũ       → fallback
── */
$isPay2sIpn    = isset($data['accessKey']);
$isBankMonitor = !$isPay2sIpn && (isset($data['transactionNumber']) || (isset($data['transferAmount']) && !isset($data['amount'])));

if ($isPay2sIpn) {
    /* ── Pay2S IPN: accessKey / orderId / transId / m2signature ── */
    $receivedKey = trim((string)($data['accessKey'] ?? ''));
    if ($receivedKey !== PAY2S_ACCESS_KEY) {
        cbLog("SECURITY: accessKey mismatch. Received=[{$receivedKey}]");
        cbJson(false, 'Unauthorized', 401);
    }
    cbLog("Pay2S IPN: accessKey OK");

    /* ── Verify m2signature: tất cả fields trừ m2signature, sort alpha, key=value& ── */
    $receivedSig = trim((string)($data['m2signature'] ?? ''));
    if ($receivedSig !== '') {
        $sigFields = $data;
        unset($sigFields['m2signature']);
        ksort($sigFields);
        $parts = [];
        foreach ($sigFields as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        $sigString   = implode('&', $parts);
        $expectedSig = hash_hmac('sha256', $sigString, PAY2S_SECRET_KEY);
        cbLog("SIG expected=[{$expectedSig}]");
        cbLog("SIG received=[{$receivedSig}]");
        if (!hash_equals($expectedSig, $receivedSig)) {
            cbLog("SECURITY: m2signature mismatch → reject");
            cbJson(false, 'Invalid signature', 401);
        }
        cbLog("Pay2S IPN: m2signature OK");
    } else {
        cbLog("Pay2S IPN: m2signature vắng mặt — bỏ qua verify (sandbox?)");
    }

    $memo    = trim((string)($data['orderId'] ?? ''));
    $transId = trim((string)($data['transId']  ?? ''));

} elseif ($isBankMonitor) {
    /* ── Pay2S Bank Monitoring webhook (từ Chuyển tiền Demo) ──
       Format: { content, transferAmount, transactionNumber, accountNumber, checksum? }
    ── */
    cbLog("Bank monitoring format detected");

    /* Log checksum để debug — chưa verify vì Pay2S chưa công bố công thức */
    $receivedChecksum = trim((string)($data['checksum'] ?? ''));
    cbLog("Bank monitor: checksum=[{$receivedChecksum}] (logged only, not verified)");

    $memo    = trim((string)($data['content'] ?? $data['transferContent'] ?? ''));
    $transId = trim((string)($data['transactionNumber'] ?? $data['id'] ?? ''));

} else {
    /* ── Curl test / format cũ: content / memo / description ── */
    $memo    = trim((string)(
        $data['content']         ??
        $data['memo']            ??
        $data['description']     ??
        $data['transferContent'] ??
        ''
    ));
    $transId = trim((string)($data['transactionId'] ?? $data['id'] ?? $data['referenceCode'] ?? ''));
}

$rawAmt = $data['amount'] ?? $data['transferAmount'] ?? 0;
$amount = (int)round((float)$rawAmt);

cbLog("PARSED  memo=[{$memo}]  amount={$amount}  transId=[{$transId}]");

require_once __DIR__ . '/config/db.php';

/* ═══════════════════════════════════════════════════════════════
   Khớp đơn hàng — 2 phương thức theo thứ tự ưu tiên
   ═══════════════════════════════════════════════════════════════ */
$orderId = 0;
$order   = null;

/* ── Phương thức 1: MOCTRA_{orderId} ── */
if (preg_match('/^MOCTRA_(\d+)$/i', $memo, $m)) {
    $orderId = (int)$m[1];
    cbLog("Pattern MOCTRA_ khớp → orderId={$orderId}");

    $st = $conn->prepare("SELECT * FROM orders WHERE id=? LIMIT 1");
    $st->bind_param('i', $orderId);
    $st->execute();
    $order = $st->get_result()->fetch_assoc();

    if (!$order) {
        cbLog("Không tìm thấy đơn id={$orderId} trong DB.");
    }

} else {
    /* ── Phương thức 2: order_code trong DB (vd: ORD20250501-0022) ── */
    cbLog("Pattern MOCTRA_ KHÔNG khớp với memo=[{$memo}]");
    cbLog("  → Kiểm tra các pattern hợp lệ: MOCTRA_<số_nguyên>  (vd: MOCTRA_22)");
    cbLog("  → Thử fallback: tìm order_code='{$memo}' trong bảng orders…");

    $hasCol = (bool)$conn->query(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders'
         AND COLUMN_NAME='order_code' LIMIT 1"
    )->num_rows;

    if ($hasCol && $memo !== '') {
        $st = $conn->prepare("SELECT * FROM orders WHERE order_code=? LIMIT 1");
        $st->bind_param('s', $memo);
        $st->execute();
        $order = $st->get_result()->fetch_assoc();

        if ($order) {
            $orderId = (int)$order['id'];
            cbLog("order_code lookup khớp → orderId={$orderId}");
        } else {
            cbLog("order_code lookup: không tìm thấy với memo=[{$memo}]");
            cbLog("  → Kiểm tra Dashboard Pay2S: nội dung chuyển khoản phải là");
            cbLog("    MOCTRA_{orderId}  HOẶC  order_code của đơn (vd: ORD20250501-0022)");
        }
    } else {
        if (!$hasCol) {
            cbLog("Cột order_code chưa tồn tại — chạy database/migrate_order_code.sql trước.");
        } else {
            cbLog("memo rỗng — không thể lookup.");
        }
    }
}

if (!$order) {
    cbLog("ABORT: không tìm được đơn cho memo=[{$memo}]");
    cbJson(false, 'Order not found', 404);
}

/* ── Idempotency ── */
if (
    $order['paid_at'] !== null ||
    in_array($order['status'], ['processing', 'shipping', 'delivered', 'reviewed'], true)
) {
    cbLog("Đơn #{$orderId} đã được xác nhận trước đó (status={$order['status']}) — bỏ qua.");
    cbJson(true, 'Already confirmed');
}

if ($order['status'] === 'cancelled') {
    cbLog("Đơn #{$orderId} đã bị hủy — từ chối.");
    cbJson(false, 'Order is cancelled', 422);
}

/* ── Kiểm tra số tiền (chống gian lận) ── */
$expected = (int)$order['total'];
if ($amount !== $expected) {
    cbLog("Amount mismatch orderId={$orderId}: expected={$expected}, received={$amount}");

    /* Tạo notification để user thấy trên order_success */
    $uid      = (int)$order['user_id'];
    $fmtRcv   = number_format($amount,   0, ',', '.');
    $fmtExp   = number_format($expected, 0, ',', '.');
    $notifMsg = "Giao dịch cho đơn hàng #{$orderId} không được xác nhận tự động "
              . "do số tiền không khớp (nhận {$fmtRcv}đ, cần {$fmtExp}đ). "
              . "Vui lòng kiểm tra lại biên lai và liên hệ Mộc Trà để được hỗ trợ.";
    /* Mở rộng ENUM (phải bao gồm đầy đủ tất cả giá trị) */
    @$conn->query(
        "ALTER TABLE notifications MODIFY COLUMN type
         ENUM('review_reply','contact_reply','voucher_gifted','order_status','payment_confirmed','payment_mismatch') NOT NULL"
    );
    $ins = $conn->prepare(
        "INSERT INTO notifications (user_id, type, reference_id, message, is_read, created_at)
         VALUES (?, 'payment_mismatch', ?, ?, 0, NOW())"
    );
    $ins->bind_param('iis', $uid, $orderId, $notifMsg);
    $ins->execute();
    cbLog("Notification payment_mismatch created for user={$uid} orderId={$orderId}");

    cbJson(false, "Amount mismatch: expected {$expected}, got {$amount}", 422);
}

/* ── Cập nhật đơn + thêm notification (atomic) ── */
$conn->begin_transaction();
try {
    $upd = $conn->prepare(
        "UPDATE orders
         SET status='processing', paid_at=NOW(), updated_at=NOW()
         WHERE id=? AND paid_at IS NULL AND status='pending'"
    );
    $upd->bind_param('i', $orderId);
    $upd->execute();

    if ($upd->affected_rows === 0) {
        /* Race condition: request song song đã xử lý trước */
        $conn->rollback();
        cbLog("Race condition orderId={$orderId} — rollback.");
        cbJson(true, 'Already processed');
    }

    $uid      = (int)$order['user_id'];
    $notifMsg = "Thanh toán đơn hàng #{$orderId} đã được xác nhận qua Pay2S. "
              . 'Đơn hàng đang được chuẩn bị!';
    $ins = $conn->prepare(
        "INSERT INTO notifications (user_id, type, reference_id, message, is_read, created_at)
         VALUES (?, 'payment_confirmed', ?, ?, 0, NOW())"
    );
    $ins->bind_param('iis', $uid, $orderId, $notifMsg);
    $ins->execute();

    $conn->commit();
    cbLog("SUCCESS orderId={$orderId} transId=[{$transId}]");

    echo json_encode([
        'success'  => true,
        'message'  => 'Payment confirmed',
        'order_id' => $orderId,
    ], JSON_UNESCAPED_UNICODE);
    exit();

} catch (Throwable $e) {
    $conn->rollback();
    cbLog("DB exception orderId={$orderId}: " . $e->getMessage());
    cbJson(false, 'Internal error', 500);
}
