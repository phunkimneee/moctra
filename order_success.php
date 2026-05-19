<?php
session_name('MOCTRA_SESSION');
session_set_cookie_params(['path' => '/', 'httponly' => true]);
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login');
    exit();
}

require_once 'config/db.php';
require_once 'config/payment.php';

$orderId = (int)($_GET['order_id'] ?? 0);
$order   = null;

$userId = (int)$_SESSION['user_id'];

if ($orderId > 0) {
    $st = $conn->prepare(
        "SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1"
    );
    $st->bind_param('ii', $orderId, $userId);
    $st->execute();
    $order = $st->get_result()->fetch_assoc();
}

$isBank    = $order && $order['payment_method'] === 'bank';
$amount    = $order ? (int)$order['total'] : 0;
$pay2sUrl  = $orderId > 0 ? pay2s_url($orderId, $amount) : '#';
$memoCode  = PAY2S_ORDER_PREFIX . $orderId;
$orderCode = $order ? ($order['order_code'] ?? generate_order_code($orderId)) : '';
$qrUrl     = $orderCode ? order_qr_url($orderCode, 180) : '';
$vietQrUrl = $isBank ? vietqr_url($orderId, $amount) : '';

$redirectUrl = 'order_history.php' . ($orderId > 0 ? '?order_id=' . $orderId . '&new=1' : '');

function fmtVnd(int $n): string {
    return number_format($n, 0, ',', '.') . 'đ';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isBank ? 'Thanh toán đơn hàng' : 'Đặt hàng thành công' ?> — Mộc Trà</title>
  <?php if (!$isBank): ?>
  <meta http-equiv="refresh" content="2.5;url=<?= htmlspecialchars($redirectUrl, ENT_QUOTES) ?>">
  <?php endif; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --green-900: #052e16;
      --green-800: #0f5132;
      --green-700: #166534;
      --green-100: #dcfce7;
      --green-50:  #f0fdf4;
      --blue-50:   #eff6ff;
      --blue-100:  #dbeafe;
      --blue-600:  #2563eb;
      --blue-700:  #1d4ed8;
      --gray-100:  #f3f4f6;
      --gray-200:  #e5e7eb;
      --gray-400:  #9ca3af;
      --gray-500:  #6b7280;
      --gray-700:  #374151;
      --gray-900:  #111827;
      --red-sale:  #dc2626;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 24px;
      padding: 24px;
      font-family: 'Be Vietnam Pro', sans-serif;
      color: var(--gray-900);
      background:
        radial-gradient(circle at top left, rgba(220,252,231,.9), transparent 30%),
        linear-gradient(135deg, #f6fff8, #f9fafb 55%, #eefbf2);
    }

    /* ── Checkout Steps Bar ── */
    .ck-steps { display:flex; align-items:center; justify-content:center; width:min(100%, 580px); }
    .ck-step { display:flex; align-items:center; gap:8px; }
    .ck-step-circle { width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:13px; font-weight:700; flex-shrink:0; }
    .ck-step.done    .ck-step-circle { background:#166534; color:#fff; }
    .ck-step.active  .ck-step-circle { background:#166534; color:#fff; box-shadow:0 0 0 4px rgba(22,101,52,.18); }
    .ck-step.pending .ck-step-circle { background:#e5e7eb; color:#9ca3af; }
    .ck-step-label { font-size:13px; font-weight:600; }
    .ck-step.done    .ck-step-label { color:#166534; }
    .ck-step.active  .ck-step-label { color:#111827; }
    .ck-step.pending .ck-step-label { color:#9ca3af; }
    .ck-step-line { flex:1 1 50px; min-width:30px; height:2px; background:#e5e7eb; margin:0 8px; }
    .ck-step-line.done { background:#166534; }

    /* ── COD success card (original style) ── */
    .success-card {
      width: min(100%, 560px);
      background: rgba(255,255,255,.94);
      border: 1px solid rgba(255,255,255,.8);
      border-radius: 28px;
      padding: 38px 34px;
      text-align: center;
      box-shadow: 0 28px 60px rgba(15,81,50,.12);
      backdrop-filter: blur(8px);
    }
    .success-icon {
      width: 84px; height: 84px;
      margin: 0 auto 20px;
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      background: linear-gradient(135deg, #16a34a, #166534);
      box-shadow: 0 14px 30px rgba(22,101,52,.26);
      animation: pop .45s ease;
    }
    .success-icon svg { width:40px; height:40px; stroke:#fff; fill:none; stroke-width:2.5; stroke-linecap:round; stroke-linejoin:round; }
    .success-card h1 { font-family:'Playfair Display',serif; font-size:36px; line-height:1.15; margin-bottom:10px; }
    .success-card p  { color:var(--gray-500); font-size:15px; line-height:1.7; }
    .order-code {
      margin: 18px auto 0; display:inline-flex; align-items:center; justify-content:center;
      padding:10px 16px; border-radius:999px;
      background:var(--green-50); color:var(--green-800); font-weight:700;
    }
    .success-actions { margin-top:26px; display:flex; justify-content:center; gap:12px; flex-wrap:wrap; }
    .btn {
      display:inline-flex; align-items:center; justify-content:center;
      min-width:180px; padding:12px 18px; border-radius:999px;
      text-decoration:none; font-weight:700; font-family:inherit;
      transition:transform .18s ease, box-shadow .18s ease;
    }
    .btn-primary { color:#fff; background:linear-gradient(135deg,#166534,#0f5132); box-shadow:0 10px 24px rgba(15,81,50,.2); }
    .btn-secondary { color:var(--green-800); background:var(--green-50); }
    .btn:hover { transform:translateY(-1px); }
    .redirect-note { margin-top:16px; font-size:13px; color:var(--gray-500); }

    /* ── Bank payment card ── */
    .pay-card {
      width: min(100%, 580px);
      background: rgba(255,255,255,.96);
      border: 1px solid var(--gray-200);
      border-radius: 24px;
      padding: 32px 32px 28px;
      box-shadow: 0 24px 56px rgba(15,81,50,.1);
    }
    .pay-card-head {
      text-align: center;
      margin-bottom: 28px;
    }
    .pay-card-head .step-badge {
      display: inline-flex; align-items: center; gap: 6px;
      background: var(--blue-50); color: var(--blue-700);
      border: 1.5px solid var(--blue-100);
      padding: 4px 12px; border-radius: 99px;
      font-size: 12px; font-weight: 700; margin-bottom: 14px;
    }
    .pay-card-head h1 {
      font-family: 'Playfair Display', serif;
      font-size: 26px; font-weight: 700; margin-bottom: 6px;
    }
    .pay-card-head p { font-size: 14px; color: var(--gray-500); }

    .order-meta {
      display: grid; grid-template-columns: 1fr 1fr;
      gap: 10px; margin-bottom: 20px;
    }
    .meta-box {
      background: var(--gray-100);
      border-radius: 10px; padding: 12px 14px;
    }
    .meta-box .label { font-size: 11px; font-weight: 600; color: var(--gray-500); text-transform: uppercase; letter-spacing: .5px; margin-bottom: 4px; }
    .meta-box .value { font-size: 15px; font-weight: 700; color: var(--gray-900); }
    .meta-box .value.amount { color: var(--red-sale); font-size: 17px; }
    .meta-box .value.code { font-family: monospace; color: var(--blue-700); letter-spacing: .5px; }

    .pay-instructions {
      background: var(--blue-50);
      border: 1.5px solid var(--blue-100);
      border-radius: 12px;
      padding: 16px 18px;
      margin-bottom: 20px;
    }
    .pay-instructions .inst-title {
      font-size: 13px; font-weight: 700; color: var(--blue-700); margin-bottom: 10px;
      display: flex; align-items: center; gap: 6px;
    }
    .pay-instructions ol {
      margin: 0; padding-left: 18px;
      display: flex; flex-direction: column; gap: 6px;
    }
    .pay-instructions li { font-size: 13px; color: var(--gray-700); line-height: 1.55; }
    .pay-instructions li strong { color: var(--gray-900); }

    .btn-pay2s {
      display: flex; align-items: center; justify-content: center; gap: 10px;
      width: 100%; padding: 16px 24px;
      background: linear-gradient(135deg, #166534, #0f5132);
      color: #fff; border: none; border-radius: 12px;
      font-size: 16px; font-weight: 700; font-family: inherit;
      text-decoration: none; cursor: pointer;
      box-shadow: 0 6px 18px rgba(22,101,52,.3);
      transition: transform .18s, box-shadow .18s;
      margin-bottom: 12px;
    }
    .btn-pay2s:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(22,101,52,.38); }
    .btn-pay2s svg { width: 20px; height: 20px; stroke: #fff; fill: none; stroke-width: 2; stroke-linecap: round; flex-shrink: 0; }

    .btn-history {
      display: flex; align-items: center; justify-content: center; gap: 8px;
      width: 100%; padding: 13px 24px;
      background: var(--gray-100); color: var(--gray-700);
      border: 1.5px solid var(--gray-200); border-radius: 12px;
      font-size: 14px; font-weight: 600; font-family: inherit;
      text-decoration: none; cursor: pointer;
      transition: background .15s, border-color .15s;
    }
    .btn-history:hover { background: var(--gray-200); border-color: var(--gray-300); }

    /* Status indicator */
    .pay-status {
      display: flex; align-items: center; justify-content: center; gap: 8px;
      margin-top: 16px;
      font-size: 13px; color: var(--gray-500);
    }
    .pay-status .dot {
      width: 8px; height: 8px; border-radius: 50%;
      background: var(--gray-400);
      animation: pulse 1.4s ease-in-out infinite;
    }
    .pay-status.confirmed .dot { background: #16a34a; animation: none; }
    .pay-status.confirmed    { color: #166534; font-weight: 600; }

    /* Pending state hint for step 2 in bank mode */
    #ck-step2.active .ck-step-circle { animation: pulseBorder 1.8s ease-in-out infinite; }
    @keyframes pulseBorder {
      0%, 100% { box-shadow: 0 0 0 4px rgba(22,101,52,.18); }
      50%       { box-shadow: 0 0 0 7px rgba(22,101,52,.07); }
    }

    /* ── Payment Success Popup Overlay ── */
    .pay-success-overlay {
      display:none; position:fixed; inset:0; z-index:9999;
      background:rgba(0,0,0,.55); backdrop-filter:blur(3px);
      align-items:center; justify-content:center; padding:20px;
    }
    .pay-success-overlay.show { display:flex; animation:fadeIn .3s ease; }
    @keyframes fadeIn { from{opacity:0} to{opacity:1} }
    .pay-success-card {
      background:#fff; border-radius:20px; padding:40px 32px 32px;
      max-width:420px; width:100%; text-align:center;
      box-shadow:0 24px 60px rgba(0,0,0,.18); animation:slideUp .4s ease;
    }
    @keyframes slideUp { from{transform:translateY(30px);opacity:0} to{transform:translateY(0);opacity:1} }
    .pay-success-icon {
      width:72px; height:72px; margin:0 auto 16px;
      background:linear-gradient(135deg,#16a34a,#166534);
      border-radius:50%; display:flex; align-items:center; justify-content:center;
      box-shadow:0 10px 28px rgba(22,101,52,.28);
    }
    .pay-success-icon svg { width:36px; height:36px; stroke:#fff; fill:none; stroke-width:2.5; stroke-linecap:round; stroke-linejoin:round; }
    .pay-success-title { font-family:'Playfair Display',serif; font-size:24px; font-weight:700; color:var(--green-800); margin-bottom:8px; }
    .pay-success-sub { font-size:14px; color:var(--gray-500); line-height:1.7; margin-bottom:22px; }
    .pay-success-redirect { font-size:12.5px; color:var(--gray-400); margin-top:14px; }
    .pay-success-redirect strong { color:var(--gray-600); }
    .pay-success-progress {
      height:4px; background:#e5e7eb; border-radius:4px; margin:14px 0 4px; overflow:hidden;
    }
    .pay-success-progress-bar {
      height:100%; background:linear-gradient(90deg,#16a34a,#4ade80);
      border-radius:4px; width:100%;
      transition:width 1s linear;
    }
    .btn-view-order {
      display:inline-flex; align-items:center; gap:7px;
      padding:11px 22px; background:linear-gradient(135deg,#166534,#0f5132);
      color:#fff; border:none; border-radius:10px;
      font-size:14px; font-weight:700; font-family:inherit;
      text-decoration:none; cursor:pointer;
      box-shadow:0 6px 18px rgba(22,101,52,.24);
      transition:transform .15s, box-shadow .15s;
    }
    .btn-view-order:hover { transform:translateY(-1px); box-shadow:0 10px 24px rgba(22,101,52,.32); }

    /* ── Countdown Timer ── */
    .qr-countdown { text-align:center; margin-bottom:14px; }
    .countdown-label { font-size:12px; color:var(--gray-500); margin-bottom:4px; }
    .countdown-time { display:inline-block; font-size:20px; font-weight:700; font-family:monospace; color:var(--gray-700); letter-spacing:1px; }
    .countdown-time.urgent { color:#dc2626; animation:timerPulse 1s ease-in-out infinite; }
    @keyframes timerPulse { 0%,100%{opacity:1} 50%{opacity:.5} }

    /* ── QR Expired ── */
    .qr-wrap { position:relative; display:inline-block; }
    .qr-expired-overlay {
      display:none; position:absolute; inset:0;
      background:rgba(255,255,255,.92); border-radius:12px;
      flex-direction:column; align-items:center; justify-content:center;
      gap:8px; text-align:center; padding:12px;
    }
    .qr-expired-overlay.show { display:flex; }
    .qr-expired-msg { font-size:12px; font-weight:600; color:#dc2626; line-height:1.45; }
    .btn-reload {
      display:inline-flex; align-items:center; gap:6px;
      padding:7px 14px; background:#dc2626; color:#fff;
      border:none; border-radius:8px; font-size:12px; font-weight:700;
      font-family:inherit; cursor:pointer; text-decoration:none; transition:background .15s;
    }
    .btn-reload:hover { background:#b91c1c; }

    /* ── Manual Transfer Block ── */
    .manual-transfer {
      background:#f8fafc; border:1.5px solid var(--gray-200);
      border-radius:12px; padding:16px; margin-bottom:20px;
    }
    .manual-transfer-title {
      font-size:13px; font-weight:700; color:var(--gray-700);
      margin-bottom:12px; display:flex; align-items:center; gap:6px;
    }
    .transfer-row {
      display:flex; justify-content:space-between; align-items:center;
      padding:8px 10px; background:#fff; border-radius:8px;
      border:1px solid var(--gray-200); margin-bottom:6px;
    }
    .transfer-row:last-child { margin-bottom:0; }
    .transfer-label { font-size:12px; color:var(--gray-500); flex-shrink:0; margin-right:8px; }
    .transfer-value { font-size:13px; font-weight:700; color:var(--gray-900); }
    .transfer-value.memo { color:#1d4ed8; font-family:monospace; font-size:14px; letter-spacing:.3px; }
    .transfer-value.amt  { color:#dc2626; }
    .transfer-right { display:flex; align-items:center; gap:8px; }
    .copy-btn {
      display:inline-flex; align-items:center; gap:3px; flex-shrink:0;
      padding:4px 9px; background:var(--gray-100); border:1px solid var(--gray-200);
      border-radius:6px; font-size:11px; font-weight:600; color:var(--gray-700);
      cursor:pointer; font-family:inherit; transition:background .15s, color .15s, border-color .15s;
    }
    .copy-btn:hover { background:var(--gray-200); }
    .copy-btn.copied { background:#dcfce7; border-color:#bbf7d0; color:#166534; }
    .memo-note {
      margin-top:10px; padding:9px 11px;
      background:#fffbeb; border:1px solid #fde68a; border-radius:8px;
      font-size:11.5px; color:#92400e; line-height:1.55;
    }

    @keyframes pulse {
      0%, 100% { opacity: 1; }
      50%       { opacity: .3; }
    }
    @keyframes pop {
      0%   { transform: scale(.82); opacity: .4; }
      100% { transform: scale(1);   opacity: 1; }
    }
  </style>
  <script>
    try { localStorage.removeItem('moctra_cart'); } catch(e) {}
  </script>
</head>
<body>

<div class="ck-steps">
  <div class="ck-step done"><div class="ck-step-circle">✓</div><span class="ck-step-label">Giỏ hàng</span></div>
  <div class="ck-step-line done"></div>
<?php if ($isBank): ?>
  <div class="ck-step active" id="ck-step2"><div class="ck-step-circle" id="ck-step2-circle">2</div><span class="ck-step-label">Thanh toán</span></div>
  <div class="ck-step-line" id="ck-line2"></div>
  <div class="ck-step pending" id="ck-step3"><div class="ck-step-circle" id="ck-step3-circle">3</div><span class="ck-step-label">Xác nhận</span></div>
<?php else: ?>
  <div class="ck-step done"><div class="ck-step-circle">✓</div><span class="ck-step-label">Thanh toán</span></div>
  <div class="ck-step-line done"></div>
  <div class="ck-step active"><div class="ck-step-circle">3</div><span class="ck-step-label">Xác nhận</span></div>
<?php endif; ?>
</div>

<?php if ($isBank): ?>
<!-- ══ BANK TRANSFER — Pay2S Payment Panel ══ -->
<div class="pay-card">
  <div class="pay-card-head">
    <div class="step-badge" id="payBadge">
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      Đang chờ thanh toán
    </div>
    <h1 id="payHeading">Thông tin chuyển khoản</h1>
    <p id="paySubtext">Đơn <strong>#<?= $orderId ?></strong> đã được ghi nhận. Vui lòng chuyển khoản để hoàn tất.</p>
  </div>

  <div class="order-meta">
    <div class="meta-box">
      <div class="label">Số tiền cần chuyển</div>
      <div class="value amount"><?= fmtVnd($amount) ?></div>
    </div>
    <div class="meta-box">
      <div class="label">Nội dung chuyển khoản</div>
      <div class="value code"><?= htmlspecialchars($memoCode) ?></div>
    </div>
  </div>

  <!-- VietQR: khách quét bằng app ngân hàng để chuyển khoản trực tiếp -->
  <?php if ($vietQrUrl): ?>

  <!-- Countdown Timer -->
  <div class="qr-countdown" id="qr-countdown">
    <div class="countdown-label">Mã QR sẽ hết hạn sau:</div>
    <div class="countdown-time" id="countdown-display">05:00</div>
  </div>

  <div id="qr-block" style="text-align:center;margin-bottom:16px;">
    <div class="qr-wrap" style="display:inline-block;position:relative;">
      <img src="<?= htmlspecialchars($vietQrUrl) ?>"
           id="qr-image"
           alt="Mã QR chuyển khoản ngân hàng"
           style="max-width:260px;width:100%;border-radius:12px;box-shadow:0 4px 18px rgba(0,0,0,.12);display:block;"
           onerror="this.closest('#qr-block').style.display='none'">
      <div class="qr-expired-overlay" id="qr-expired-overlay">
        <div style="font-size:36px;line-height:1;">⏱</div>
        <div class="qr-expired-msg">Mã QR đã hết hạn</div>
        <a href="javascript:location.reload()" class="btn-reload">↺ Tải lại trang</a>
      </div>
    </div>
    <div style="margin-top:8px;font-size:12px;color:var(--gray-500);">
      Mở app ngân hàng → Quét QR → Kiểm tra số tiền &amp; nội dung → Xác nhận
    </div>
  </div>

  <!-- Chuyển khoản thủ công -->
  <div class="manual-transfer" id="manual-transfer">
    <div class="manual-transfer-title">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
      Không quét được mã? Chuyển khoản thủ công:
    </div>
    <div class="transfer-row">
      <span class="transfer-label">Ngân hàng</span>
      <span class="transfer-value"><?= htmlspecialchars(PAY2S_BANK_CODE) ?></span>
    </div>
    <div class="transfer-row">
      <span class="transfer-label">Chủ tài khoản</span>
      <span class="transfer-value"><?= htmlspecialchars(PAY2S_ACCOUNT_NAME) ?></span>
    </div>
    <div class="transfer-row">
      <span class="transfer-label">Số tài khoản</span>
      <div class="transfer-right">
        <span class="transfer-value"><?= htmlspecialchars(PAY2S_ACCOUNT_NO) ?></span>
        <button type="button" class="copy-btn" onclick="copyText('<?= htmlspecialchars(PAY2S_ACCOUNT_NO) ?>', this)">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
          Sao chép
        </button>
      </div>
    </div>
    <div class="transfer-row">
      <span class="transfer-label">Số tiền</span>
      <div class="transfer-right">
        <span class="transfer-value amt"><?= fmtVnd($amount) ?></span>
        <button type="button" class="copy-btn" onclick="copyText('<?= $amount ?>', this)">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
          Sao chép
        </button>
      </div>
    </div>
    <div class="transfer-row">
      <span class="transfer-label">Nội dung CK</span>
      <div class="transfer-right">
        <span class="transfer-value memo"><?= htmlspecialchars($memoCode) ?></span>
        <button type="button" class="copy-btn" onclick="copyText('<?= htmlspecialchars($memoCode) ?>', this)">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
          Sao chép
        </button>
      </div>
    </div>
    <div class="memo-note">
      ⚠️ <strong>Quan trọng:</strong> Nhập đúng nội dung chuyển khoản <strong><?= htmlspecialchars($memoCode) ?></strong> — hệ thống sẽ tự xác nhận đơn hàng khi khớp.
    </div>
  </div>

  <?php endif; ?>

  <!-- Hiển thị khi số tiền không khớp (ẩn ban đầu) -->
  <div id="pay-mismatch-block" style="display:none;text-align:center;padding:28px 24px;background:#fffbeb;border:2px solid #fcd34d;border-radius:16px;margin-bottom:20px;">
    <div style="width:52px;height:52px;border-radius:50%;background:#f59e0b;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    </div>
    <div style="font-family:'Playfair Display',serif;font-size:20px;font-weight:700;color:#92400e;margin-bottom:8px;">Thanh toán chưa được xác nhận</div>
    <div style="font-size:13.5px;color:#78350f;line-height:1.7;margin-bottom:18px;">
      Chúng tôi đã nhận được giao dịch nhưng thông tin không khớp với đơn hàng.<br>
      Vui lòng <strong>kiểm tra lại biên lai chuyển khoản</strong> và liên hệ Mộc Trà để được hỗ trợ.
    </div>
    <a href="contact" style="display:inline-block;padding:10px 22px;background:#d97706;color:#fff;border-radius:8px;font-weight:700;font-size:13.5px;text-decoration:none;">
      Liên hệ hỗ trợ
    </a>
    <div style="margin-top:12px;font-size:12px;color:#92400e;">
      Nếu đã chuyển đúng số tiền, vui lòng chờ admin xác nhận thủ công.
    </div>
  </div>

  <!-- Popup overlay: thanh toán thành công (ẩn ban đầu) -->
  <div id="pay-success-overlay" class="pay-success-overlay">
    <div class="pay-success-card">
      <div class="pay-success-icon">
        <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
      </div>
      <div class="pay-success-title">Thanh toán thành công!</div>
      <div class="pay-success-sub">
        Hệ thống đã ghi nhận giao dịch của bạn.<br>
        Đơn hàng <strong style="color:var(--green-800);">#<?= $orderId ?></strong> đang được chuẩn bị.
      </div>
      <a href="<?= htmlspecialchars($redirectUrl) ?>" id="btnViewOrder" class="btn-view-order">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="2"/></svg>
        Xem đơn hàng ngay
      </a>
      <div class="pay-success-progress"><div class="pay-success-progress-bar" id="successProgressBar"></div></div>
      <div class="pay-success-redirect">
        Tự động chuyển trang sau <strong id="redirectSec">10</strong> giây…
      </div>
    </div>
  </div>

  <a href="<?= htmlspecialchars($redirectUrl) ?>" class="btn-history">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="2"/></svg>
    Xem lịch sử đơn hàng
  </a>

  <div class="pay-status" id="payStatus">
    <span class="dot"></span>
    <span id="payStatusMsg">Đang chờ xác nhận thanh toán…</span>
  </div>

</div>

<script>
/* Countdown Timer: 5 phút (300 giây) */
window.paymentExpired = false;
(function () {
  var remaining = 300;
  var dispEl    = document.getElementById('countdown-display');
  var overlayEl = document.getElementById('qr-expired-overlay');
  var qrImg     = document.getElementById('qr-image');
  var cntWrap   = document.getElementById('qr-countdown');

  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function render() {
    var m = Math.floor(remaining / 60);
    var s = remaining % 60;
    if (dispEl) {
      dispEl.textContent = pad(m) + ':' + pad(s);
      if (remaining <= 60) dispEl.classList.add('urgent');
    }
  }
  render();

  window.qrCountdownIv = setInterval(function () {
    remaining--;
    render();
    if (remaining <= 0) {
      clearInterval(window.qrCountdownIv);
      window.paymentExpired = true;
      if (qrImg)     qrImg.style.filter = 'blur(6px)';
      if (overlayEl) overlayEl.classList.add('show');
      if (cntWrap)   cntWrap.innerHTML = '<div style="font-size:13px;font-weight:600;color:#dc2626;">⏱ Mã thanh toán đã hết hạn. Vui lòng tải lại trang hoặc đặt lại đơn hàng mới.</div>';
    }
  }, 1000);
})();

/* Copy to clipboard */
function copyText(text, btn) {
  var orig = btn.innerHTML;
  function done() {
    btn.innerHTML = '<span>✓ Đã sao chép</span>';
    btn.classList.add('copied');
    setTimeout(function () { btn.innerHTML = orig; btn.classList.remove('copied'); }, 2000);
  }
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text).then(done).catch(done);
  } else {
    var ta = document.createElement('textarea');
    ta.value = text; ta.style.cssText = 'position:fixed;opacity:0;';
    document.body.appendChild(ta); ta.select(); document.execCommand('copy');
    document.body.removeChild(ta); done();
  }
}
</script>

<script>
/* Polling: gọi api/check_status.php mỗi 3 giây đến khi trả về status=paid */
(function () {
  var orderId     = <?= $orderId ?>;
  var redirectUrl = <?= json_encode($redirectUrl) ?>;
  var maxTries    = 100; /* tối đa ~5 phút */
  var tries       = 0;
  var errStreak   = 0;

  var statusEl = document.getElementById('payStatus');
  var msgEl    = document.getElementById('payStatusMsg');

  var iv = setInterval(function () {
    if (window.paymentExpired) { clearInterval(iv); return; }
    tries++;
    if (tries > maxTries) {
      clearInterval(iv);
      msgEl.textContent = 'Hết thời gian chờ. Vào "Đơn hàng của tôi" để kiểm tra trạng thái.';
      return;
    }

    var ctrl  = new AbortController();
    var timer = setTimeout(function () { ctrl.abort(); }, 8000);

    fetch('api/check_status.php?order_id=' + orderId, {
      signal: ctrl.signal,
      headers: { 'ngrok-skip-browser-warning': 'true' }
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        clearTimeout(timer);
        errStreak = 0;

        if (d.status === 'mismatch') {
          clearInterval(iv);
          window.paymentExpired = true;
          if (window.qrCountdownIv) clearInterval(window.qrCountdownIv);
          ['qr-countdown', 'qr-block', 'manual-transfer', 'payStatus'].forEach(function (id) {
            var el = document.getElementById(id); if (el) el.style.display = 'none';
          });
          var mb = document.getElementById('pay-mismatch-block');
          if (mb) { mb.style.display = 'block'; mb.style.animation = 'pop .45s ease'; }
          return;
        }

        if (d.status === 'paid') {
          clearInterval(iv);
          window.paymentExpired = true;

          /* Dừng countdown timer */
          if (window.qrCountdownIv) clearInterval(window.qrCountdownIv);

          /* Ẩn toàn bộ khu vực thanh toán */
          ['qr-countdown', 'qr-block', 'manual-transfer', 'payStatus'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.style.display = 'none';
          });

          /* Cập nhật progress bar steps */
          var s2  = document.getElementById('ck-step2');
          var s2c = document.getElementById('ck-step2-circle');
          var ln2 = document.getElementById('ck-line2');
          var s3  = document.getElementById('ck-step3');
          var s3c = document.getElementById('ck-step3-circle');
          if (s2)  { s2.className = 'ck-step done'; s2c.textContent = '✓'; }
          if (ln2) { ln2.classList.add('done'); }
          if (s3)  { s3.className = 'ck-step done'; s3c.textContent = '✓'; }

          /* Cập nhật badge + heading */
          var badge   = document.getElementById('payBadge');
          var heading = document.getElementById('payHeading');
          var subtext = document.getElementById('paySubtext');
          if (badge) {
            badge.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg> Thanh toán thành công';
            badge.style.background = '#dcfce7'; badge.style.color = '#166534'; badge.style.borderColor = '#bbf7d0';
          }
          if (heading) heading.textContent = 'Đặt hàng thành công!';
          if (subtext) subtext.innerHTML   = 'Giao dịch đã được xác nhận. Cảm ơn bạn đã mua hàng!';

          /* Hiện popup overlay */
          var overlay = document.getElementById('pay-success-overlay');
          if (overlay) overlay.classList.add('show');

          /* Progress bar thu dần trong 10 giây */
          var bar = document.getElementById('successProgressBar');
          if (bar) { bar.style.width = '100%'; setTimeout(function(){ bar.style.width = '0%'; }, 50); }

          /* Đếm ngược redirect: 10 giây */
          var secLeft = 10;
          var secEl   = document.getElementById('redirectSec');
          var rdIv    = setInterval(function () {
            secLeft--;
            if (secEl) secEl.textContent = secLeft;
            if (secLeft <= 0) {
              clearInterval(rdIv);
              window.location.href = redirectUrl;
            }
          }, 1000);
        }
      })
      .catch(function () {
        clearTimeout(timer);
        errStreak++;
        if (errStreak >= 4) {
          msgEl.textContent = 'Mất kết nối server. Vui lòng kiểm tra lại tại "Đơn hàng của tôi".';
          clearInterval(iv);
        }
      });
  }, 3000);
})();
</script>

<?php else: ?>
<!-- ══ COD / MOMO — Original Success Card ══ -->
<div class="success-card">
  <div class="success-icon" style="animation:pop .45s ease">
    <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
  </div>
  <h1>Đặt hàng thành công!</h1>
  <p>Đơn hàng của bạn đã được ghi nhận. Mình đang chuyển bạn sang trang theo dõi đơn hàng.</p>
  <?php if ($orderCode): ?>
    <div class="order-code"><?= htmlspecialchars($orderCode) ?></div>
    <?php if ($qrUrl): ?>
    <div style="margin-top:16px;display:flex;justify-content:center;">
      <img src="<?= htmlspecialchars($qrUrl) ?>" alt="QR đơn hàng" width="120" height="120" style="border-radius:10px;border:3px solid #fff;box-shadow:0 6px 18px rgba(15,81,50,.12);">
    </div>
    <?php endif; ?>
  <?php endif; ?>
  <div class="success-actions">
    <a href="<?= htmlspecialchars($redirectUrl, ENT_QUOTES) ?>" class="btn btn-primary">Theo dõi đơn hàng</a>
    <a href="products" class="btn btn-secondary">Tiếp tục mua sắm</a>
  </div>
  <div class="redirect-note">Trang sẽ tự chuyển sau vài giây.</div>
</div>
<?php endif; ?>

</body>
</html>
