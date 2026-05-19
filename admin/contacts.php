<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

$conn->query("CREATE TABLE IF NOT EXISTS `notifications` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `type`         ENUM('review_reply','contact_reply') NOT NULL,
  `reference_id` INT UNSIGNED NOT NULL,
  `message`      VARCHAR(500) NOT NULL DEFAULT '',
  `is_read`      TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_read` (`user_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$chkCol = $conn->query("SHOW COLUMNS FROM contacts LIKE 'user_id'");
if ($chkCol && $chkCol->num_rows === 0) {
    $conn->query("ALTER TABLE contacts ADD COLUMN user_id INT UNSIGNED DEFAULT NULL");
}

$type = $_GET['tab'] ?? 'messages';
$pageTitle  = ($type === 'reviews' ? 'Quản lý Đánh giá' : 'Phản hồi & Liên hệ');
$activePage = 'contacts';
$breadcrumb = [['label' => $pageTitle]];

$msg = $msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'delete_contact') {
        $cid = (int)$_POST['contact_id'];
        $st = $conn->prepare("DELETE FROM contacts WHERE id = ?");
        $st->bind_param('i', $cid);
        if ($st->execute()) { $msg = "Đã xóa tin nhắn liên hệ."; $msgType = "info"; }
    }

    if ($action === 'delete_review') {
        $rid = (int)$_POST['review_id'];
        $st = $conn->prepare("DELETE FROM product_reviews WHERE id = ?");
        $st->bind_param('i', $rid);
        if ($st->execute()) { $msg = "Đã xóa đánh giá thành công."; $msgType = "info"; }
    }

    if ($action === 'reply_contact') {
        $cid   = (int)$_POST['contact_id'];
        $reply = trim($_POST['admin_reply']);
        $st = $conn->prepare("UPDATE contacts SET admin_reply=?, replied_at=NOW(), status='replied' WHERE id=?");
        $st->bind_param('si', $reply, $cid);
        if ($st->execute()) {
            $msg = "Đã gửi phản hồi tin nhắn thành công."; $msgType = "success";
            $stUid = $conn->prepare("SELECT user_id FROM contacts WHERE id = ?");
            $stUid->bind_param('i', $cid);
            $stUid->execute();
            $cRow = $stUid->get_result()->fetch_assoc();
            if (!empty($cRow['user_id'])) {
                $short = mb_substr($reply, 0, 200);
                $stN = $conn->prepare("INSERT INTO notifications (user_id, type, reference_id, message) VALUES (?, 'contact_reply', ?, ?)");
                $stN->bind_param('iis', $cRow['user_id'], $cid, $short);
                $stN->execute();
            }
        }
    }

    if ($action === 'reply_review') {
        $rid   = (int)$_POST['review_id'];
        $reply = trim($_POST['admin_reply']);
        $st = $conn->prepare("UPDATE product_reviews SET admin_reply=?, replied_at=NOW() WHERE id=?");
        $st->bind_param('si', $reply, $rid);
        if ($st->execute()) {
            $msg = "Đã gửi phản hồi đánh giá thành công."; $msgType = "success";
            $stUid = $conn->prepare("SELECT user_id FROM product_reviews WHERE id = ?");
            $stUid->bind_param('i', $rid);
            $stUid->execute();
            $rRow = $stUid->get_result()->fetch_assoc();
            if (!empty($rRow['user_id'])) {
                $short = mb_substr($reply, 0, 200);
                $stN = $conn->prepare("INSERT INTO notifications (user_id, type, reference_id, message) VALUES (?, 'review_reply', ?, ?)");
                $stN->bind_param('iis', $rRow['user_id'], $rid, $short);
                $stN->execute();
            }
        }
    }

    if ($action === 'update_contact_status') {
        $cid = (int)$_POST['contact_id'];
        $ns  = $_POST['new_status'];
        $st  = $conn->prepare("UPDATE contacts SET status=? WHERE id=?");
        $st->bind_param('si', $ns, $cid);
        $st->execute();
        $msg = "Cập nhật trạng thái thành công."; $msgType = "success";
    }
}

/* Avatar color từ ký tự đầu tên */
function avatarColor(string $name): string {
    $palette = ['#10b981','#3b82f6','#8b5cf6','#f59e0b','#ef4444','#06b6d4','#ec4899','#f97316'];
    return $palette[ord(mb_strtoupper($name)[0] ?? 'A') % count($palette)];
}

include 'includes/header.php';
?>

<style>
/* ── Tab Navigation ── */
.tab-nav-main {
    display: flex; gap: 4px;
    border-bottom: 2px solid #f3f4f6;
    margin-bottom: 28px;
}
.tab-link {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 12px 16px; font-weight: 600; color: #6b7280;
    text-decoration: none; border-bottom: 2.5px solid transparent;
    margin-bottom: -2px; border-radius: 6px 6px 0 0;
    transition: color .2s, background .2s;
    font-size: 14px; position: relative;
}
.tab-link:hover { color: #166534; background: #f0fdf4; }
.tab-link.active { color: #166534; border-color: #166534; background: #f0fdf4; }
.tab-badge {
    display: inline-flex; align-items: center; justify-content: center;
    width: 18px; height: 18px; border-radius: 50%;
    background: #dc2626; color: #fff;
    font-size: 10px; font-weight: 700; line-height: 1;
}

/* ── Message Card ── */
.msg-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 14px;
    padding: 20px 20px 16px;
    margin-bottom: 14px;
    position: relative;
    transition: box-shadow .2s, border-color .2s, transform .15s;
}
.msg-card:hover {
    box-shadow: 0 6px 24px rgba(0,0,0,.08);
    border-color: #d1d5db;
    transform: translateY(-1px);
}
.msg-card.unread {
    background: #f0fdf4;
    border-color: #bbf7d0;
}
.msg-card.unread::before {
    content: '';
    position: absolute; top: 20px; left: -5px;
    width: 10px; height: 10px; border-radius: 50%;
    background: #22c55e;
    border: 2px solid #fff;
    box-shadow: 0 0 0 2px #bbf7d0;
}

/* ── Card Header ── */
.msg-card-header {
    display: flex; align-items: flex-start; gap: 14px;
    margin-bottom: 14px;
}
.msg-avatar {
    width: 42px; height: 42px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 16px; font-weight: 700; color: #fff;
    flex-shrink: 0; letter-spacing: 0;
}
.msg-sender { flex: 1; min-width: 0; }
.msg-sender-name {
    font-weight: 700; font-size: 15px; color: #111827;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.msg-sender-meta {
    font-size: 12px; color: #9ca3af; margin-top: 2px;
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
}
.msg-sender-meta i { font-size: 10px; }

/* ── Hover Action Buttons ── */
.card-actions {
    display: flex; gap: 6px; align-items: center;
    opacity: 0; transition: opacity .2s;
    flex-shrink: 0;
}
.msg-card:hover .card-actions { opacity: 1; }
.action-btn {
    width: 32px; height: 32px; border-radius: 8px;
    border: 1.5px solid; display: flex; align-items: center; justify-content: center;
    cursor: pointer; font-size: 13px; transition: background .15s, transform .15s;
    background: #fff;
}
.action-btn:hover { transform: scale(1.08); }
.action-btn-reply { border-color: #bbf7d0; color: #16a34a; }
.action-btn-reply:hover { background: #f0fdf4; }
.action-btn-delete { border-color: #fecaca; color: #ef4444; }
.action-btn-delete:hover { background: #fef2f2; }

/* ── Subject chip ── */
.msg-subject-row {
    display: flex; align-items: center; gap: 8px;
    margin-bottom: 12px; flex-wrap: wrap;
}
.subject-chip {
    display: inline-block; padding: 2px 9px;
    border-radius: 20px; font-size: 11px; font-weight: 700;
    background: #eff6ff; color: #2563eb; letter-spacing: .2px;
    flex-shrink: 0;
}
.subject-text {
    font-size: 13.5px; font-weight: 600; color: #374151;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}

/* ── Message body ── */
.msg-body {
    font-size: 14px; color: #374151; line-height: 1.7;
    padding: 12px 16px;
    background: #f9fafb;
    border-radius: 8px;
    border: 1px solid #f3f4f6;
}

/* ── Admin reply block ── */
.admin-reply-box {
    margin-top: 14px; margin-left: 32px;
    padding: 12px 16px;
    border-left: 4px solid #10b981;
    background: #f0fdf4;
    border-radius: 0 8px 8px 0;
    position: relative;
}
.admin-reply-header {
    font-size: 12px; font-weight: 700; color: #059669;
    margin-bottom: 6px;
    display: flex; align-items: center; gap: 6px;
}
.admin-reply-content {
    font-size: 13.5px; color: #065f46; line-height: 1.6;
}

/* ── Reply form ── */
.reply-form {
    margin-top: 14px; margin-left: 32px;
    display: none; animation: slideDown .25s ease;
}
@keyframes slideDown {
    from { opacity: 0; transform: translateY(-6px); }
    to   { opacity: 1; transform: translateY(0); }
}
.reply-form textarea {
    width: 100%; border: 1.5px solid #d1d5db; border-radius: 8px;
    padding: 11px 14px; font-family: inherit; font-size: 14px;
    outline: none; resize: vertical; min-height: 90px; box-sizing: border-box;
    transition: border-color .2s;
}
.reply-form textarea:focus { border-color: #16a34a; }
.reply-form-actions { display: flex; gap: 8px; margin-top: 8px; }

/* ── Review card extras ── */
.rev-stars { color: #f59e0b; font-size: 13px; margin-bottom: 5px; letter-spacing: 1px; }
.rev-prod-tag {
    display: inline-flex; align-items: center; gap: 6px;
    font-size: 12px; color: #6b7280; margin-bottom: 10px;
}
.rev-prod-tag strong { color: #374151; }

/* ── Product thumbnail ── */
.rev-thumb {
    width: 48px; height: 48px; border-radius: 8px;
    object-fit: cover; flex-shrink: 0;
    border: 1px solid #e5e7eb;
}

/* ── Empty state ── */
.empty-inbox {
    text-align: center; padding: 60px 24px;
    color: #9ca3af;
}
.empty-inbox-icon {
    width: 72px; height: 72px; border-radius: 50%;
    background: #f3f4f6;
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 16px; font-size: 28px; color: #d1d5db;
}
.empty-inbox h3 { font-size: 16px; color: #6b7280; margin-bottom: 6px; font-weight: 600; }
.empty-inbox p  { font-size: 13.5px; }

/* ── Toast ── */
.admin-toast {
    position: fixed; bottom: 24px; right: 24px; z-index: 9999;
    padding: 13px 20px; border-radius: 10px;
    font-size: 14px; font-weight: 600; color: #fff;
    box-shadow: 0 4px 20px rgba(0,0,0,.18);
    opacity: 0; transform: translateY(12px);
    transition: opacity .35s, transform .35s;
    pointer-events: none;
}
.admin-toast.show { opacity: 1; transform: translateY(0); }
.admin-toast-success { background: #166534; }
.admin-toast-error   { background: #dc2626; }
</style>

<?php if ($msg): ?>
<div class="alert alert-<?= $msgType ?>" data-auto-dismiss>
  <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
  <?= htmlspecialchars($msg) ?>
</div>
<?php endif; ?>

<!-- ── Tabs ── -->
<div class="tab-nav-main">
    <a href="contacts.php?tab=messages" class="tab-link <?= $type === 'messages' ? 'active' : '' ?>">
        <i class="fa-solid fa-comment-dots"></i>
        Tin nhắn liên hệ
        <span class="tab-badge" id="tabBadgeMessages" style="<?= $__newMessages > 0 ? '' : 'display:none' ?>"><?= $__newMessages ?></span>
    </a>
    <a href="contacts.php?tab=reviews" class="tab-link <?= $type === 'reviews' ? 'active' : '' ?>">
        <i class="fa-solid fa-star"></i>
        Đánh giá sản phẩm
        <span class="tab-badge" id="tabBadgeReviews" style="<?= $__newReviews > 0 ? '' : 'display:none' ?>"><?= $__newReviews ?></span>
    </a>
</div>

<?php if ($type === 'messages'):
    $contacts = $conn->query("SELECT * FROM contacts ORDER BY created_at DESC")->fetch_all(MYSQLI_ASSOC);
?>
<div class="card-list">
<?php if (empty($contacts)): ?>
    <div class="empty-inbox">
        <div class="empty-inbox-icon"><i class="fa-solid fa-inbox"></i></div>
        <h3>Chưa có tin nhắn liên hệ</h3>
        <p>Khi khách hàng gửi liên hệ, tin nhắn sẽ hiển thị tại đây.</p>
    </div>
<?php else: foreach ($contacts as $c):
    $isUnreplied = empty($c['admin_reply']);
    $initial     = mb_strtoupper(mb_substr($c['name'], 0, 1));
    $avatarBg    = avatarColor($c['name']);
?>
    <div class="msg-card <?= $isUnreplied ? 'unread' : '' ?>">

        <!-- Header: avatar + tên + actions -->
        <div class="msg-card-header">
            <div class="msg-avatar" style="background:<?= $avatarBg ?>"><?= htmlspecialchars($initial) ?></div>
            <div class="msg-sender">
                <div class="msg-sender-name"><?= htmlspecialchars($c['name']) ?></div>
                <div class="msg-sender-meta">
                    <span><i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($c['email']) ?></span>
                    <span><i class="fa-regular fa-clock"></i> <?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></span>
                    <?php if (!$isUnreplied): ?>
                    <span style="color:#16a34a"><i class="fa-solid fa-circle-check"></i> Đã phản hồi</span>
                    <?php else: ?>
                    <span style="color:#f59e0b"><i class="fa-solid fa-circle-exclamation"></i> Chờ phản hồi</span>
                    <?php endif; ?>
                </div>
            </div>
            <!-- Action buttons — hiện khi hover -->
            <div class="card-actions">
                <button type="button" class="action-btn action-btn-reply"
                    title="Phản hồi"
                    onclick="toggleReply('reply-c-<?= $c['id'] ?>')">
                    <i class="fa-solid fa-reply"></i>
                </button>
                <form method="POST" onsubmit="return confirm('Xóa tin nhắn này?')" style="margin:0">
                    <input type="hidden" name="action" value="delete_contact">
                    <input type="hidden" name="contact_id" value="<?= $c['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <button type="submit" class="action-btn action-btn-delete" title="Xóa">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </form>
            </div>
        </div>

        <!-- Chủ đề -->
        <div class="msg-subject-row">
            <span class="subject-chip">Liên hệ</span>
            <span class="subject-text"><?= htmlspecialchars($c['subject']) ?></span>
        </div>

        <!-- Nội dung -->
        <div class="rev-info">
            <div class="msg-body"><?= nl2br(htmlspecialchars($c['message'])) ?></div>

            <?php if (!empty($c['admin_reply'])): ?>
            <div class="admin-reply-box">
                <div class="admin-reply-header">
                    <i class="fa-solid fa-headset"></i>
                    Admin đã phản hồi — <?= date('d/m/Y H:i', strtotime($c['replied_at'])) ?>
                </div>
                <div class="admin-reply-content"><?= nl2br(htmlspecialchars($c['admin_reply'])) ?></div>
            </div>
            <?php endif; ?>

            <form method="POST" id="reply-c-<?= $c['id'] ?>" class="reply-form">
                <input type="hidden" name="action" value="reply_contact">
                <input type="hidden" name="contact_id" value="<?= $c['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <textarea name="admin_reply" placeholder="Nhập nội dung phản hồi cho khách hàng..." required><?= htmlspecialchars($c['admin_reply'] ?? '') ?></textarea>
                <div class="reply-form-actions">
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="fa-solid fa-paper-plane"></i>
                        <?= !empty($c['admin_reply']) ? 'Cập nhật phản hồi' : 'Gửi phản hồi' ?>
                    </button>
                    <button type="button" class="btn btn-sm btn-secondary"
                        onclick="document.getElementById('reply-c-<?= $c['id'] ?>').style.display='none'">
                        Hủy
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; endif; ?>
</div>

<?php else:
    $reviews = $conn->query("
        SELECT r.*, u.username, u.email, p.name as product_name, p.image
        FROM product_reviews r
        JOIN users u ON r.user_id = u.id
        JOIN products p ON r.product_id = p.id
        ORDER BY r.created_at DESC
    ")->fetch_all(MYSQLI_ASSOC);
?>
<div class="card-list">
<?php if (empty($reviews)): ?>
    <div class="empty-inbox">
        <div class="empty-inbox-icon"><i class="fa-solid fa-star"></i></div>
        <h3>Chưa có đánh giá nào từ khách hàng</h3>
        <p>Khi khách hàng đánh giá sản phẩm, nội dung sẽ hiển thị tại đây.</p>
    </div>
<?php else: foreach ($reviews as $r):
    $isUnreplied = empty($r['admin_reply']);
    $initial     = mb_strtoupper(mb_substr($r['username'], 0, 1));
    $avatarBg    = avatarColor($r['username']);
?>
    <div class="msg-card <?= $isUnreplied ? 'unread' : '' ?>">

        <!-- Header -->
        <div class="msg-card-header">
            <div class="msg-avatar" style="background:<?= $avatarBg ?>"><?= htmlspecialchars($initial) ?></div>
            <div class="msg-sender">
                <div class="msg-sender-name"><?= htmlspecialchars($r['username']) ?></div>
                <div class="msg-sender-meta">
                    <span><i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($r['email']) ?></span>
                    <span><i class="fa-regular fa-clock"></i> <?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></span>
                    <?php if (!$isUnreplied): ?>
                    <span style="color:#16a34a"><i class="fa-solid fa-circle-check"></i> Đã phản hồi</span>
                    <?php else: ?>
                    <span style="color:#f59e0b"><i class="fa-solid fa-circle-exclamation"></i> Chờ phản hồi</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-actions">
                <button type="button" class="action-btn action-btn-reply"
                    title="Phản hồi"
                    onclick="toggleReply('reply-r-<?= $r['id'] ?>')">
                    <i class="fa-solid fa-reply"></i>
                </button>
                <form method="POST" onsubmit="return confirm('Xóa đánh giá này?')" style="margin:0">
                    <input type="hidden" name="action" value="delete_review">
                    <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <button type="submit" class="action-btn action-btn-delete" title="Xóa">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </form>
            </div>
        </div>

        <!-- Sản phẩm + sao -->
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px">
            <img src="../images/<?= htmlspecialchars($r['image'] ?: 'logo.png') ?>"
                 onerror="this.src='../images/logo.png'"
                 class="rev-thumb" alt="">
            <div>
                <div class="rev-stars">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <i class="fa-<?= $i <= $r['rating'] ? 'solid' : 'regular' ?> fa-star"></i>
                    <?php endfor; ?>
                </div>
                <div class="rev-prod-tag">
                    <i class="fa-solid fa-bag-shopping"></i>
                    <strong><?= htmlspecialchars($r['product_name']) ?></strong>
                    <?php if (!empty($r['order_id'])): ?>
                    &nbsp;·&nbsp; Đơn #<?= $r['order_id'] ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Nội dung đánh giá -->
        <div class="rev-info">
            <div class="msg-body"><?= nl2br(htmlspecialchars($r['comment'] ?: 'Không có nội dung nhận xét.')) ?></div>

            <?php if (!empty($r['admin_reply'])): ?>
            <div class="admin-reply-box">
                <div class="admin-reply-header">
                    <i class="fa-solid fa-headset"></i>
                    Admin đã phản hồi — <?= date('d/m/Y H:i', strtotime($r['replied_at'])) ?>
                </div>
                <div class="admin-reply-content"><?= nl2br(htmlspecialchars($r['admin_reply'])) ?></div>
            </div>
            <?php endif; ?>

            <form method="POST" id="reply-r-<?= $r['id'] ?>" class="reply-form">
                <input type="hidden" name="action" value="reply_review">
                <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <textarea name="admin_reply" placeholder="Nhập nội dung phản hồi cho đánh giá này..." required><?= htmlspecialchars($r['admin_reply'] ?? '') ?></textarea>
                <div class="reply-form-actions">
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="fa-solid fa-paper-plane"></i>
                        <?= !empty($r['admin_reply']) ? 'Cập nhật phản hồi' : 'Gửi phản hồi' ?>
                    </button>
                    <button type="button" class="btn btn-sm btn-secondary"
                        onclick="document.getElementById('reply-r-<?= $r['id'] ?>').style.display='none'">
                        Hủy
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; endif; ?>
</div>
<?php endif; ?>

<script>
(function () {
  'use strict';

  window.toggleReply = function (formId) {
    var form = document.getElementById(formId);
    if (!form) return;
    var isOpen = form.style.display === 'block';
    form.style.display = isOpen ? 'none' : 'block';
    if (!isOpen) form.querySelector('textarea').focus();
  };

  function showToast(msg, type) {
    var t = document.createElement('div');
    t.className = 'admin-toast admin-toast-' + (type || 'success');
    t.textContent = msg;
    document.body.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('show'); });
    setTimeout(function () {
      t.classList.remove('show');
      setTimeout(function () { t.remove(); }, 400);
    }, 3000);
  }

  var badgeEl = document.getElementById('sidebarContactsBadge');
  function updateBadge(count) {
    if (!badgeEl) return;
    badgeEl.textContent   = count;
    badgeEl.style.display = count <= 0 ? 'none' : '';
  }

  document.querySelectorAll('.reply-form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn      = form.querySelector('[type=submit]');
      var textarea = form.querySelector('textarea');
      var origHtml = btn.innerHTML;

      btn.disabled  = true;
      btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Đang gửi...';

      fetch('api/contact_reply.php', { method: 'POST', body: new FormData(form), headers: { 'ngrok-skip-browser-warning': 'true' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          btn.disabled  = false;
          btn.innerHTML = origHtml;
          if (!d.success) { showToast(d.message || 'Lỗi!', 'error'); return; }

          showToast(d.message, 'success');
          updateBadge(d.new_count);

          var tMsg = document.getElementById('tabBadgeMessages');
          if (tMsg && d.contacts_count !== undefined) {
            tMsg.textContent   = d.contacts_count;
            tMsg.style.display = d.contacts_count > 0 ? '' : 'none';
          }
          var tRev = document.getElementById('tabBadgeReviews');
          if (tRev && d.reviews_count !== undefined) {
            tRev.textContent   = d.reviews_count;
            tRev.style.display = d.reviews_count > 0 ? '' : 'none';
          }

          var revInfo  = form.closest('.rev-info');
          var replyBox = revInfo ? revInfo.querySelector('.admin-reply-box') : null;
          var safeReply = (d.admin_reply || '')
            .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/\n/g,'<br>');
          var hd = '<i class="fa-solid fa-headset"></i> Admin đã phản hồi — ' + (d.replied_at || '');

          if (replyBox) {
            replyBox.querySelector('.admin-reply-header').innerHTML = hd;
            replyBox.querySelector('.admin-reply-content').innerHTML = safeReply;
          } else if (revInfo) {
            var box = document.createElement('div');
            box.className = 'admin-reply-box';
            box.innerHTML = '<div class="admin-reply-header">' + hd + '</div>'
                          + '<div class="admin-reply-content">' + safeReply + '</div>';
            form.insertAdjacentElement('beforebegin', box);
          }

          /* Đánh dấu card đã phản hồi */
          var card = form.closest('.msg-card');
          if (card) {
            card.classList.remove('unread');
            var meta = card.querySelector('.msg-sender-meta');
            if (meta) {
              var statusSpan = meta.querySelector('span:last-child');
              if (statusSpan) statusSpan.outerHTML = '<span style="color:#16a34a"><i class="fa-solid fa-circle-check"></i> Đã phản hồi</span>';
            }
          }

          textarea.value = '';
          form.style.display = 'none';
          btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Cập nhật phản hồi';
        })
        .catch(function () {
          btn.disabled  = false;
          btn.innerHTML = origHtml;
          showToast('Lỗi kết nối. Vui lòng thử lại.', 'error');
        });
    });
  });
})();
</script>

<?php include 'includes/footer.php'; ?>
