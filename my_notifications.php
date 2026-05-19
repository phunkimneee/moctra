<?php
session_name('MOCTRA_SESSION');
session_set_cookie_params(['path' => '/', 'httponly' => true]);
session_start();
require_once 'config/db.php';

if (!isset($_SESSION['user_id'])) { header('Location: login'); exit(); }
if ($_SESSION['role'] === 'admin') { header('Location: admin/dashboard.php'); exit(); }

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id     = (int)$_SESSION['user_id'];
$username    = htmlspecialchars($_SESSION['username'] ?? '');
$userInitial = strtoupper(substr($username, 0, 1));
$cats        = $conn->query("SELECT * FROM categories ORDER BY sort_order")->fetch_all(MYSQLI_ASSOC);
$csrfToken   = $_SESSION['csrf_token'];

// Tab từ URL param
$activeTab = $_GET['tab'] ?? 'admin';
if (!in_array($activeTab, ['admin', 'order', 'voucher'], true)) $activeTab = 'admin';

// Đảm bảo bảng notifications tồn tại và có đủ ENUM
$conn->query("CREATE TABLE IF NOT EXISTS `notifications` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `type`         ENUM('review_reply','contact_reply','voucher_gifted','order_status') NOT NULL,
  `reference_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `message`      VARCHAR(1000) NOT NULL DEFAULT '',
  `is_read`      TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_read` (`user_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Lấy tất cả thông báo
$st = $conn->prepare("
    SELECT
        n.id, n.type, n.reference_id, n.message, n.is_read, n.created_at,
        CASE n.type
            WHEN 'review_reply'  THEN pr.admin_reply
            WHEN 'contact_reply' THEN c.admin_reply
            ELSE NULL
        END AS admin_reply,
        CASE n.type
            WHEN 'review_reply'  THEN pr.comment
            WHEN 'contact_reply' THEN c.message
            ELSE NULL
        END AS original_message,
        CASE n.type
            WHEN 'review_reply'  THEN p.name
            WHEN 'contact_reply' THEN c.subject
            WHEN 'voucher_gifted'   THEN 'Ưu đãi riêng'
            WHEN 'order_status'     THEN CONCAT('Đơn hàng #', n.reference_id)
            WHEN 'payment_mismatch' THEN CONCAT('Đơn hàng #', n.reference_id)
        END AS context_label,
        CASE n.type
            WHEN 'review_reply' THEN pr.product_id
            ELSE NULL
        END AS product_id
    FROM notifications n
    LEFT JOIN product_reviews pr ON n.type = 'review_reply'  AND n.reference_id = pr.id
    LEFT JOIN products         p  ON pr.product_id = p.id
    LEFT JOIN contacts         c  ON n.type = 'contact_reply' AND n.reference_id = c.id
    WHERE n.user_id = ?
    ORDER BY n.created_at DESC
    LIMIT 100
");
$st->bind_param('i', $user_id);
$st->execute();
$allNotifs = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Đánh dấu tất cả đã đọc khi vào trang
$conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->bind_param('i', $user_id) && true;
$stMark = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
$stMark->bind_param('i', $user_id);
$stMark->execute();

// Phân loại — chỉ giữ các type đã biết
$adminNotifs   = array_values(array_filter($allNotifs, fn($n) => in_array($n['type'], ['review_reply', 'contact_reply'], true)));
$orderNotifs   = array_values(array_filter($allNotifs, fn($n) => $n['type'] === 'order_status' || $n['type'] === 'payment_mismatch'));
$voucherNotifs = array_values(array_filter($allNotifs, fn($n) => $n['type'] === 'voucher_gifted'));
$totalNotifs   = count($adminNotifs) + count($orderNotifs) + count($voucherNotifs);

function ntfTimeAgo(string $d): string {
    $diff = time() - strtotime($d);
    if ($diff < 60)     return 'Vừa xong';
    if ($diff < 3600)   return floor($diff / 60) . ' phút trước';
    if ($diff < 86400)  return floor($diff / 3600) . ' giờ trước';
    if ($diff < 604800) return floor($diff / 86400) . ' ngày trước';
    return date('d/m/Y H:i', strtotime($d));
}

function ntfText(?string $s): string {
    return htmlspecialchars(strip_tags($s ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken) ?>">
  <title>Thông báo — Mộc Trà Thái Nguyên</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/index.css">
  <link rel="stylesheet" href="css/components.css">
  <style>
  body { background: #f5f5f5; }

  /* BREADCRUMB */
  .bc-bar { background:#fff; border-bottom:1px solid #f3f4f6; padding:11px 0; }
  .bc-inner { max-width:860px; margin:0 auto; padding:0 24px; display:flex; align-items:center; gap:7px; font-size:13px; color:#9ca3af; }
  .bc-inner a { color:#9ca3af; text-decoration:none; transition:color .15s; }
  .bc-inner a:hover { color:#166534; }
  .bc-inner .bc-sep { font-size:12px; }
  .bc-inner .bc-cur { color:#374151; font-weight:600; }

  /* LAYOUT */
  .ntf-page { max-width:860px; margin:32px auto 72px; padding:0 24px; }

  /* PAGE HEADER */
  .ntf-page-hd { display:flex; align-items:center; justify-content:space-between; margin-bottom:28px; flex-wrap:wrap; gap:12px; }
  .ntf-page-title { display:flex; align-items:center; gap:12px; }
  .ntf-page-title h1 { font-family:'Playfair Display',serif; font-size:26px; font-weight:700; color:#111827; margin:0; }
  .ntf-page-icon { width:44px; height:44px; background:linear-gradient(135deg,#166534,#16a34a); border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
  .ntf-page-icon svg { width:22px; height:22px; stroke:#fff; fill:none; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
  .ntf-total { font-size:13px; color:#6b7280; }

  /* TABS */
  .ntf-tabs { display:flex; gap:0; border-bottom:2px solid #e5e7eb; margin-bottom:24px; }
  .ntf-tab { background:none; border:none; padding:10px 22px 11px; font-size:14px; font-weight:600; color:#6b7280; cursor:pointer; font-family:inherit; position:relative; transition:color .15s; display:flex; align-items:center; gap:7px; white-space:nowrap; }
  .ntf-tab:hover { color:#374151; }
  .ntf-tab.active { color:#166534; }
  .ntf-tab.active::after { content:''; position:absolute; bottom:-2px; left:0; width:100%; height:2px; background:#166534; border-radius:2px; }
  .ntf-tab-badge { background:#f3f4f6; color:#374151; font-size:11.5px; font-weight:700; padding:2px 7px; border-radius:99px; }
  .ntf-tab.active .ntf-tab-badge { background:#dcfce7; color:#166534; }

  /* PANES */
  .ntf-pane { display:none; }
  .ntf-pane.active { display:block; animation:ntfFadeIn .22s ease; }
  @keyframes ntfFadeIn { from{opacity:0;transform:translateY(6px)} to{opacity:1;transform:none} }

  /* EMPTY */
  .ntf-empty-state { text-align:center; padding:56px 24px; color:#9ca3af; }
  .ntf-empty-state svg { width:52px; height:52px; stroke:#d1d5db; fill:none; stroke-width:1.5; margin-bottom:16px; }
  .ntf-empty-state p { font-size:14px; margin:0; }

  /* CARD BASE */
  .ntf-card { background:#fff; border-radius:14px; border:1px solid #e5e7eb; margin-bottom:14px; overflow:hidden; transition:box-shadow .18s, border-color .18s; }
  .ntf-card:hover { box-shadow:0 4px 18px rgba(0,0,0,.07); border-color:#d1d5db; }
  .ntf-card.unread { border-left:3px solid #166534; }
  .ntf-card-inner { padding:18px 20px; }

  /* CARD META ROW */
  .ntf-card-meta { display:flex; align-items:flex-start; gap:14px; }
  .ntf-icon-wrap { width:40px; height:40px; border-radius:11px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
  .ntf-icon-wrap svg { width:18px; height:18px; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; fill:none; }
  .ntf-icon-wrap.ic-review  { background:#eff6ff; }
  .ntf-icon-wrap.ic-review svg { stroke:#2563eb; }
  .ntf-icon-wrap.ic-contact { background:#f0fdf4; }
  .ntf-icon-wrap.ic-contact svg { stroke:#166534; }
  .ntf-icon-wrap.ic-order   { background:#ede9fe; }
  .ntf-icon-wrap.ic-order svg { stroke:#7c3aed; }
  .ntf-icon-wrap.ic-voucher { background:#fef9c3; }
  .ntf-icon-wrap.ic-voucher svg { stroke:#d97706; }

  /* CARD CONTENT */
  .ntf-card-content { flex:1; min-width:0; }
  .ntf-card-top { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; margin-bottom:10px; }
  .ntf-card-label { font-size:13.5px; font-weight:700; color:#111827; line-height:1.4; }
  .ntf-card-time { font-size:11.5px; color:#9ca3af; white-space:nowrap; flex-shrink:0; }
  .ntf-unread-dot { width:8px; height:8px; background:#166534; border-radius:50%; flex-shrink:0; margin-top:5px; }

  /* CONVERSATION THREAD (admin messages) */
  .ntf-thread { display:flex; flex-direction:column; gap:10px; margin-top:2px; }
  .ntf-bubble { border-radius:10px; padding:11px 14px; font-size:13.5px; line-height:1.65; color:#374151; }
  .ntf-bubble-label { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:#9ca3af; margin-bottom:5px; }
  .ntf-bubble.sent { background:#f3f4f6; }
  .ntf-bubble.replied { background:#f0fdf4; border-left:3px solid #22c55e; color:#166534; }
  .ntf-bubble.no-reply { background:#fffbeb; border-left:3px solid #fbbf24; color:#92400e; font-style:italic; font-size:13px; }

  /* ORDER CARD */
  .ntf-order-msg { font-size:14px; color:#374151; line-height:1.6; margin-bottom:10px; }

  /* VOUCHER CARD */
  .ntf-voucher-msg { font-size:13.5px; color:#92400e; line-height:1.6; margin-bottom:10px; }

  /* CARD ACTIONS */
  .ntf-card-actions { display:flex; align-items:center; gap:10px; margin-top:14px; flex-wrap:wrap; }
  .ntf-btn { display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; font-size:13px; font-weight:600; font-family:inherit; cursor:pointer; transition:all .15s; border:1px solid transparent; text-decoration:none; }
  .ntf-btn-primary { background:linear-gradient(135deg,#166534,#15803d); color:#fff; border-color:transparent; }
  .ntf-btn-primary:hover { opacity:.88; }
  .ntf-btn-outline { background:#fff; color:#374151; border-color:#e5e7eb; }
  .ntf-btn-outline:hover { background:#f9fafb; border-color:#d1d5db; }
  .ntf-btn svg { width:13px; height:13px; stroke:currentColor; fill:none; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }

  /* REPLY FORM */
  .ntf-reply-form { display:none; margin-top:12px; background:#f9fafb; border-radius:10px; padding:14px 16px; border:1px solid #e5e7eb; }
  .ntf-reply-form.open { display:block; animation:ntfFadeIn .18s ease; }
  .ntf-reply-form textarea { width:100%; padding:10px 12px; border:1.5px solid #e5e7eb; border-radius:8px; font-size:13.5px; font-family:inherit; resize:vertical; min-height:88px; outline:none; transition:border-color .2s; box-sizing:border-box; background:#fff; }
  .ntf-reply-form textarea:focus { border-color:#166534; }
  .ntf-reply-actions { display:flex; gap:8px; margin-top:10px; justify-content:flex-end; }

  /* MARK ALL READ HEADER ROW */
  .ntf-pane-hd { display:flex; align-items:center; justify-content:flex-end; margin-bottom:14px; }

  @media (max-width:600px) {
    .ntf-page { padding:0 16px; }
    .ntf-tab { padding:9px 14px 10px; font-size:13px; }
    .ntf-card-inner { padding:14px 16px; }
  }
  </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar" id="navbar">
  <div class="navbar-inner">
    <a href="index" class="brand">
      <img src="images/logo.png" alt="Logo" onerror="this.style.display='none'">
      <span class="brand-name">Mộc Trà</span>
    </a>
    <div class="nav-menu">
      <a href="index" class="nav-link">Trang chủ</a>
      <a href="products" class="nav-link">Sản phẩm</a>
      <a href="reviews" class="nav-link">Đánh giá</a>
      <a href="contact" class="nav-link">Liên hệ</a>
      <a href="order_history" class="nav-link">Đơn hàng</a>
    </div>
    <div class="nav-right">
      <a href="cart" class="nav-icon-btn" data-nav-cart title="Giỏ hàng">
        <svg viewBox="0 0 24 24"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        <span class="badge" data-cart-badge></span>
      </a>
      <div class="user-dropdown">
        <div class="user-btn" id="userBtn">
          <div class="user-avatar"><?= $userInitial ?></div>
          <span><?= $username ?></span>
          <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
        </div>
        <div class="user-menu" id="userMenu">
          <div class="user-menu-header">
            <div class="uname"><?= $username ?></div>
            <div class="urole">Khách hàng</div>
          </div>
          <a href="profile">
            <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            Hồ sơ của tôi
          </a>
          <a href="order_history">
            <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="2"/></svg>
            Đơn hàng của tôi
          </a>
          <a href="my_vouchers">
            <svg viewBox="0 0 24 24"><path d="M20 12v10H4V12"/><path d="M22 7H2v5h20V7z"/><path d="M12 22V7"/></svg>
            Kho Voucher
          </a>
          <a href="my_notifications" class="active">
            <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
            Thông báo
          </a>
          <div class="divider"></div>
          <a href="logout" class="logout">
            <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Đăng xuất
          </a>
        </div>
      </div>
    </div>
  </div>
</nav>

<!-- BREADCRUMB -->
<div class="bc-bar">
  <div class="bc-inner">
    <a href="index">Trang chủ</a>
    <span class="bc-sep">›</span>
    <span class="bc-cur">Thông báo</span>
  </div>
</div>

<!-- CONTENT -->
<div class="ntf-page">

  <div class="ntf-page-hd">
    <div class="ntf-page-title">
      <div class="ntf-page-icon">
        <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      </div>
      <h1>Tất cả thông báo</h1>
    </div>
    <span class="ntf-total"><?= $totalNotifs ?> thông báo</span>
  </div>

  <!-- TABS -->
  <div class="ntf-tabs" id="ntfTabBar">
    <button class="ntf-tab<?= $activeTab === 'admin'   ? ' active' : '' ?>" data-tab="admin">
      <svg style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;vertical-align:-2px" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      Tin nhắn Admin
      <span class="ntf-tab-badge"><?= count($adminNotifs) ?></span>
    </button>
    <button class="ntf-tab<?= $activeTab === 'order'   ? ' active' : '' ?>" data-tab="order">
      <svg style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;vertical-align:-2px" viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
      Đơn hàng
      <span class="ntf-tab-badge"><?= count($orderNotifs) ?></span>
    </button>
    <button class="ntf-tab<?= $activeTab === 'voucher' ? ' active' : '' ?>" data-tab="voucher">
      <svg style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;vertical-align:-2px" viewBox="0 0 24 24"><path d="M20 12v10H4V12"/><path d="M22 7H2v5h20V7z"/><path d="M12 22V7"/></svg>
      Voucher
      <span class="ntf-tab-badge"><?= count($voucherNotifs) ?></span>
    </button>
  </div>

  <!-- ── TAB: TIN NHẮN ADMIN ── -->
  <div class="ntf-pane<?= $activeTab === 'admin' ? ' active' : '' ?>" id="pane-admin">

    <?php if (empty($adminNotifs)): ?>
    <div class="ntf-empty-state">
      <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      <p>Chưa có tin nhắn nào từ Admin.</p>
    </div>
    <?php else: ?>
    <?php foreach ($adminNotifs as $n):
        $isReview  = $n['type'] === 'review_reply';
        $iconClass = $isReview ? 'ic-review' : 'ic-contact';
        $iconSvg   = $isReview
            ? '<svg viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>'
            : '<svg viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.64 1h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
        $label     = ntfText($n['context_label']) ?: ($isReview ? 'Đánh giá sản phẩm' : 'Liên hệ hỗ trợ');
        $origMsg   = ntfText($n['original_message']);
        $adminRep  = ntfText($n['admin_reply']);
    ?>
    <div class="ntf-card<?= $n['is_read'] ? '' : ' unread' ?>" data-notif-id="<?= $n['id'] ?>">
      <div class="ntf-card-inner">
        <div class="ntf-card-meta">
          <div class="ntf-icon-wrap <?= $iconClass ?>"><?= $iconSvg ?></div>
          <div class="ntf-card-content">
            <div class="ntf-card-top">
              <div class="ntf-card-label"><?= $isReview ? 'Phản hồi đánh giá: ' : 'Phản hồi liên hệ: ' ?><?= $label ?></div>
              <span class="ntf-card-time"><?= ntfTimeAgo($n['created_at']) ?></span>
            </div>

            <div class="ntf-thread">
              <?php if ($origMsg): ?>
              <div class="ntf-bubble sent">
                <div class="ntf-bubble-label">Bạn đã gửi</div>
                <?= $origMsg ?>
              </div>
              <?php endif; ?>

              <?php if ($adminRep): ?>
              <div class="ntf-bubble replied">
                <div class="ntf-bubble-label">Phản hồi từ Admin</div>
                <?= $adminRep ?>
              </div>
              <?php else: ?>
              <div class="ntf-bubble no-reply">Admin chưa phản hồi.</div>
              <?php endif; ?>
            </div>

            <?php if ($adminRep): ?>
            <div class="ntf-card-actions">
              <button class="ntf-btn ntf-btn-outline btn-toggle-reply"
                      data-target="reply-form-<?= $n['id'] ?>">
                <svg viewBox="0 0 24 24"><polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/></svg>
                Trả lời
              </button>
              <?php if ($isReview && $n['product_id']): ?>
              <a href="product_detail?id=<?= (int)$n['product_id'] ?>" class="ntf-btn ntf-btn-outline">
                <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                Xem sản phẩm
              </a>
              <?php endif; ?>
              <?php if (!$isReview): ?>
              <a href="contact" class="ntf-btn ntf-btn-outline">
                <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                Gửi tin nhắn mới
              </a>
              <?php endif; ?>
            </div>

            <div class="ntf-reply-form" id="reply-form-<?= $n['id'] ?>">
              <textarea placeholder="Nhập phản hồi của bạn..." rows="3" maxlength="1000"></textarea>
              <div class="ntf-reply-actions">
                <button class="ntf-btn ntf-btn-outline btn-cancel-reply" data-target="reply-form-<?= $n['id'] ?>">Hủy</button>
                <button class="ntf-btn ntf-btn-primary btn-send-reply" data-notif-id="<?= $n['id'] ?>">
                  <svg viewBox="0 0 24 24"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                  Gửi phản hồi
                </button>
              </div>
            </div>
            <?php endif; ?>

          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- ── TAB: ĐƠN HÀNG ── -->
  <div class="ntf-pane<?= $activeTab === 'order' ? ' active' : '' ?>" id="pane-order">

    <?php if (empty($orderNotifs)): ?>
    <div class="ntf-empty-state">
      <svg viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
      <p>Chưa có thông báo đơn hàng nào.</p>
    </div>
    <?php else: ?>
    <?php foreach ($orderNotifs as $n): ?>
    <div class="ntf-card<?= $n['is_read'] ? '' : ' unread' ?>">
      <div class="ntf-card-inner">
        <div class="ntf-card-meta">
          <div class="ntf-icon-wrap ic-order">
            <svg viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
          </div>
          <div class="ntf-card-content">
            <div class="ntf-card-top">
              <div class="ntf-card-label"><?= ntfText($n['context_label']) ?></div>
              <span class="ntf-card-time"><?= ntfTimeAgo($n['created_at']) ?></span>
            </div>
            <p class="ntf-order-msg"><?= ntfText($n['message']) ?></p>
            <div class="ntf-card-actions">
              <a href="order_history" class="ntf-btn ntf-btn-primary">
                <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="2"/></svg>
                Xem đơn hàng
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- ── TAB: VOUCHER ── -->
  <div class="ntf-pane<?= $activeTab === 'voucher' ? ' active' : '' ?>" id="pane-voucher">

    <?php if (empty($voucherNotifs)): ?>
    <div class="ntf-empty-state">
      <svg viewBox="0 0 24 24"><path d="M20 12v10H4V12"/><path d="M22 7H2v5h20V7z"/><path d="M12 22V7"/></svg>
      <p>Chưa có voucher nào được tặng.</p>
    </div>
    <?php else: ?>
    <?php foreach ($voucherNotifs as $n): ?>
    <div class="ntf-card<?= $n['is_read'] ? '' : ' unread' ?>">
      <div class="ntf-card-inner">
        <div class="ntf-card-meta">
          <div class="ntf-icon-wrap ic-voucher">
            <svg viewBox="0 0 24 24"><path d="M20 12v10H4V12"/><path d="M22 7H2v5h20V7z"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
          </div>
          <div class="ntf-card-content">
            <div class="ntf-card-top">
              <div class="ntf-card-label">Voucher ưu đãi dành cho bạn</div>
              <span class="ntf-card-time"><?= ntfTimeAgo($n['created_at']) ?></span>
            </div>
            <p class="ntf-voucher-msg"><?= ntfText($n['message']) ?></p>
            <div class="ntf-card-actions">
              <a href="my_vouchers" class="ntf-btn ntf-btn-primary">
                <svg viewBox="0 0 24 24"><path d="M20 12v10H4V12"/><path d="M22 7H2v5h20V7z"/></svg>
                Xem kho voucher
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

</div><!-- /.ntf-page -->

<!-- FOOTER -->
<footer id="site-footer">
  <div class="footer-trust">
    <div class="footer-trust-inner">
      <div class="ft-item">
        <div class="ft-icon-wrap"><svg viewBox="0 0 24 24"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 5v3h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></div>
        <div class="ft-title">Giao nhanh 2H</div>
        <div class="ft-sub">Nội thành TP.HCM & HN</div>
      </div>
      <div class="ft-item">
        <div class="ft-icon-wrap"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div>
        <div class="ft-title">Hàng chính gốc</div>
        <div class="ft-sub">Cam kết hoàn 100%</div>
      </div>
      <div class="ft-item">
        <div class="ft-icon-wrap"><svg viewBox="0 0 24 24"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 .49-3.51"/></svg></div>
        <div class="ft-title">Đổi trả 30 ngày</div>
        <div class="ft-sub">Miễn phí, không điều kiện</div>
      </div>
      <div class="ft-item">
        <div class="ft-icon-wrap"><svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
        <div class="ft-title">Thương hiệu uy tín</div>
        <div class="ft-sub">10+ năm kinh nghiệm</div>
      </div>
    </div>
  </div>
  <div class="footer-main">
    <div class="footer-main-inner">
      <div class="footer-brand">
        <img src="images/logo.png" alt="Logo" onerror="this.style.display='none'">
        <p>Mộc Trà Thái Nguyên — thương hiệu trà uy tín từ vùng đất Tân Cương, mang hương vị thiên nhiên thuần khiết đến mọi gia đình Việt.</p>
        <a href="tel:1800xxxx" class="footer-hotline">1800 xxxx</a>
        <div class="footer-hotline-lbl">Miễn phí, 08:00 – 22:00 kể cả T7, CN</div>
      </div>
      <div class="footer-col">
        <h4>Hỗ trợ khách hàng</h4>
        <ul>
          <li><a href="support?topic=faq">Câu hỏi thường gặp</a></li>
          <li><a href="support?topic=order">Hướng dẫn đặt hàng</a></li>
          <li><a href="support?topic=payment">Phương thức thanh toán</a></li>
          <li><a href="support?topic=shipping">Phương thức vận chuyển</a></li>
          <li><a href="contact">Gửi yêu cầu hỗ trợ</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h4>Về Mộc Trà</h4>
        <ul>
          <li><a href="index#about">Giới thiệu thương hiệu</a></li>
          <li><a href="products">Tất cả sản phẩm</a></li>
          <li><a href="reviews">Đánh giá khách hàng</a></li>
          <li><a href="contact">Liên hệ với chúng tôi</a></li>
        </ul>
      </div>
    </div>
  </div>
  <div class="footer-bottom">
    <div class="footer-bottom-inner">
      <p>© <?= date('Y') ?> Mộc Trà Thái Nguyên. Bảo lưu mọi quyền.</p>
      <div class="payment-icons">
        <span class="pay-icon">VISA</span>
        <span class="pay-icon">ATM</span>
        <span class="pay-icon">MOMO</span>
        <span class="pay-icon">COD</span>
      </div>
    </div>
  </div>
</footer>

<script src="js/moctra-functions.js"></script>
<script>
(function () {
  var CSRF = <?= json_encode($csrfToken) ?>;

  /* Tab switching */
  document.querySelectorAll('.ntf-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tab = this.dataset.tab;
      document.querySelectorAll('.ntf-tab').forEach(function (t) { t.classList.remove('active'); });
      document.querySelectorAll('.ntf-pane').forEach(function (p) { p.classList.remove('active'); });
      this.classList.add('active');
      var pane = document.getElementById('pane-' + tab);
      if (pane) pane.classList.add('active');
    });
  });

  /* Toggle reply form */
  document.querySelectorAll('.btn-toggle-reply').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var formId = this.dataset.target;
      var form   = document.getElementById(formId);
      if (form) form.classList.toggle('open');
    });
  });

  document.querySelectorAll('.btn-cancel-reply').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var formId = this.dataset.target;
      var form   = document.getElementById(formId);
      if (form) { form.classList.remove('open'); form.querySelector('textarea').value = ''; }
    });
  });

  /* Send reply */
  document.querySelectorAll('.btn-send-reply').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var notifId  = this.dataset.notifId;
      var form     = document.getElementById('reply-form-' + notifId);
      var textarea = form ? form.querySelector('textarea') : null;
      if (!textarea) return;
      var text = textarea.value.trim();
      if (!text) { textarea.focus(); return; }

      btn.disabled    = true;
      btn.textContent = 'Đang gửi...';

      var fd = new FormData();
      fd.append('notification_id', notifId);
      fd.append('reply_text', text);
      fd.append('csrf_token', CSRF);

      fetch('api/notification_reply.php', {
        method: 'POST', body: fd,
        headers: { 'ngrok-skip-browser-warning': 'true' }
      })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.success) {
          form.classList.remove('open');
          textarea.value = '';
          if (typeof window.showToast === 'function') showToast('Đã gửi phản hồi thành công!');
          btn.innerHTML = '✓ Đã gửi!';
          setTimeout(function () {
            btn.disabled = false;
            btn.innerHTML = '<svg viewBox="0 0 24 24" style="width:13px;height:13px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg> Gửi phản hồi';
          }, 2000);
        } else {
          btn.disabled = false;
          btn.textContent = 'Gửi phản hồi';
          if (typeof window.showToast === 'function') showToast(d.message || 'Lỗi khi gửi. Vui lòng thử lại.');
        }
      })
      .catch(function () {
        btn.disabled = false;
        btn.textContent = 'Gửi phản hồi';
        if (typeof window.showToast === 'function') showToast('Lỗi kết nối. Vui lòng thử lại.');
      });
    });
  });
})();
</script>
</body>
</html>
