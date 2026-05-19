<?php
/*
 * Moctra Mailer — simple email helper.
 * OTP emails: PHPMailer + Brevo SMTP (smtp-relay.brevo.com:587).
 * Fallback: Brevo HTTP API via cURL if SMTP send fails.
 * Dev mode: order/status emails log to logs/email_YYYY-MM-DD.log.
 */

$_autoloader = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($_autoloader)) {
    require_once $_autoloader;
}
unset($_autoloader);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailerException;

$isProd = (getenv('APP_ENV') === 'production');
define('MAIL_DEV',      $isProd ? false : true); // Tự động false nếu trên môi trường production
define('MAIL_FROM',     'noreply@moctra.local');
define('MAIL_FROM_NAME','Mộc Trà Thái Nguyên');
define('MAIL_LOG_DIR',  dirname(__DIR__) . '/logs');

function moctra_send_email(string $to, string $subject, string $htmlBody): bool
{
    $logDir = MAIL_LOG_DIR;
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $logFile = $logDir . '/email_' . date('Y-m-d') . '.log';
    $entry   = sprintf(
        "[%s] TO: %s | SUBJECT: %s\n%s\n%s\n",
        date('Y-m-d H:i:s'),
        $to,
        $subject,
        $htmlBody,
        str_repeat('-', 80)
    );
    file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);

    if (MAIL_DEV) {
        return true; // dev mode: only log, don't send
    }

    $from    = MAIL_FROM_NAME . ' <' . MAIL_FROM . '>';
    $headers = implode("\r\n", [
        'From: ' . $from,
        'Reply-To: ' . MAIL_FROM,
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'X-Mailer: MoctraMailer/1.0',
    ]);

    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $htmlBody, $headers);
}

/* ─────────────────────────────────────────────────────────────
   PHPMailer + Brevo SMTP sender.
   Primary: PHPMailer over smtp-relay.brevo.com:587 (STARTTLS).
   Fallback: Brevo HTTP API via cURL if SMTP throws.
   SMTPDebug = 2 → full handshake log in logs/smtp_debug_YYYY-MM-DD.log.
   ───────────────────────────────────────────────────────────── */
/**
 * Ghi lỗi chi tiết vào $GLOBALS['moctra_smtp_error'] để caller đọc khi cần.
 * Không throw exception — không thay đổi luồng hiện tại.
 */
function _moctra_set_smtp_error(string $stage, string $detail): void
{
    $GLOBALS['moctra_smtp_error'] = "[{$stage}] {$detail}";
}

function moctra_smtp_send(string $to, string $subject, string $htmlBody): bool
{
    $GLOBALS['moctra_smtp_error'] = ''; // reset mỗi lần gọi

    if (!defined('SMTP_HOST')) {
        require_once __DIR__ . '/smtp_config.php';
    }

    // Kiểm tra nhanh cấu hình trước khi thử kết nối
    if (!SMTP_USER || !SMTP_PASS) {
        _moctra_set_smtp_error('CONFIG', 'SMTP_USER hoặc SMTP_PASS chưa được cấu hình trong .env');
        error_log('[Moctra SMTP] SMTP credentials missing');
        return false;
    }

    $logDir  = MAIL_LOG_DIR;
    if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
    $dbgFile = $logDir . '/smtp_debug_' . date('Y-m-d') . '.log';

    $log = function(string $msg) use ($dbgFile): void {
        file_put_contents($dbgFile, '[' . date('H:i:s') . '] ' . rtrim($msg) . "\n", FILE_APPEND | LOCK_EX);
    };

    // ── Primary: PHPMailer SMTP ──────────────────────────────
    try {
        $mail = new PHPMailer(true);

        $mail->SMTPDebug   = SMTP::DEBUG_SERVER;
        $mail->Debugoutput = function(string $str, int $level) use ($dbgFile): void {
            file_put_contents(
                $dbgFile,
                '[' . date('H:i:s') . '] ' . rtrim($str) . "\n",
                FILE_APPEND | LOCK_EX
            );
        };

        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;   // smtp-relay.brevo.com
        $mail->Port       = SMTP_PORT;   // 587
        $mail->SMTPAuth   = true;
        $mail->AuthType   = 'LOGIN';     // Brevo yêu cầu LOGIN, không dùng CRAM-MD5
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;   // Brevo SMTP key (xkeysib-…)
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet    = PHPMailer::CHARSET_UTF8;
        $mail->Encoding   = PHPMailer::ENCODING_BASE64;

        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>'], "\n", $htmlBody));

        $mail->send();
        $log("✓ SMTP SEND SUCCESS to {$to}");
        return true;

    } catch (MailerException $e) {
        $detail = $e->getMessage() . (isset($mail) ? ' | ' . $mail->ErrorInfo : '');
        $log("✗ SMTP ERROR: {$detail}");
        error_log('[Moctra SMTP] ' . $detail);
        _moctra_set_smtp_error('SMTP', $detail);
        // fall through to HTTP API fallback
    }

    // ── Fallback: Brevo HTTP API v3 ──────────────────────────
    if (!defined('BREVO_API_KEY')) {
        require_once __DIR__ . '/smtp_config.php';
    }
    if (!BREVO_API_KEY) {
        _moctra_set_smtp_error('BREVO_API', 'BREVO_API_KEY chưa được cấu hình trong .env');
        $log("✗ BREVO_API_KEY not set — no fallback available");
        return false;
    }

    $payload = json_encode([
        'sender'      => ['name' => SMTP_FROM_NAME, 'email' => SMTP_FROM],
        'to'          => [['email' => $to]],
        'subject'     => $subject,
        'htmlContent' => $htmlBody,
        'textContent' => strip_tags(str_replace(['<br>', '<br/>'], "\n", $htmlBody)),
    ], JSON_UNESCAPED_UNICODE);

    $log("→ Fallback: POST Brevo HTTP API to {$to}");
    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'api-key: ' . BREVO_API_KEY,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 20,
    ]);
    $rawBody = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    $log("← HTTP {$httpCode}: " . substr((string)$rawBody, 0, 500));

    if ($curlErr) {
        _moctra_set_smtp_error('CURL', $curlErr);
        $log("✗ HTTP API CURL ERROR: {$curlErr}");
        error_log('[Moctra Brevo HTTP] curl error: ' . $curlErr);
        return false;
    }

    if ($httpCode >= 200 && $httpCode < 300) {
        $log("✓ HTTP API SEND SUCCESS to {$to}");
        return true;
    }

    // Lấy message từ Brevo JSON response (vd: 401, 400, 402)
    $brevoMsg  = '';
    $decoded   = json_decode((string)$rawBody, true);
    if (isset($decoded['message'])) {
        $brevoMsg = $decoded['message'];
    }
    $hint = match ($httpCode) {
        401 => 'API key không hợp lệ hoặc IP chưa được whitelist tại app.brevo.com → Security → Authorized IPs',
        400 => 'Dữ liệu gửi sai định dạng — kiểm tra sender/to/subject',
        402 => 'Tài khoản Brevo hết quota — kiểm tra gói dịch vụ',
        429 => 'Quá giới hạn request — thử lại sau vài phút',
        default => "HTTP {$httpCode}",
    };
    $fullDetail = "HTTP {$httpCode} — {$hint}" . ($brevoMsg ? " | Brevo: {$brevoMsg}" : '');
    _moctra_set_smtp_error('BREVO_API', $fullDetail);
    $log("✗ HTTP API SEND FAILED: {$fullDetail}");
    error_log('[Moctra Brevo HTTP] ' . $fullDetail);
    return false;
}

/* ─────────────────────────────────────────────────────────────
   Send OTP verification email for forgot-password flow.
   Always goes through real SMTP — never dev-mode-only.
   ───────────────────────────────────────────────────────────── */
function moctra_send_otp_email(string $to, string $otp): bool
{
    if (!defined('SMTP_HOST')) {
        require_once __DIR__ . '/smtp_config.php';
    }

    $subject = '[Mộc Trà] Mã xác minh thay đổi mật khẩu của bạn';

    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
          . '<body style="font-family:Arial,sans-serif;background:#f9fafb;padding:24px;margin:0">'
          . '<div style="max-width:480px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08)">'
          .   '<div style="background:#166534;padding:24px 28px">'
          .     '<h1 style="color:#fff;margin:0;font-size:20px">Mộc Trà</h1>'
          .     '<p style="color:rgba(255,255,255,.8);margin:6px 0 0;font-size:14px">Xác minh danh tính</p>'
          .   '</div>'
          .   '<div style="padding:28px">'
          .     '<p style="color:#111827;font-size:15px;margin-top:0">Bạn vừa yêu cầu đặt lại mật khẩu cho tài khoản <strong>Mộc Trà</strong>.</p>'
          .     '<p style="color:#374151;font-size:14px">Nhập mã xác minh bên dưới vào trang web để tiếp tục:</p>'
          .     '<div style="text-align:center;margin:28px 0">'
          .       '<div style="display:inline-block;background:#f0fdf4;border:2px dashed #86efac;border-radius:12px;padding:20px 40px">'
          .         '<span style="font-size:36px;font-weight:700;letter-spacing:12px;color:#166534;font-family:monospace">' . $otp . '</span>'
          .       '</div>'
          .     '</div>'
          .     '<p style="color:#dc2626;font-size:13px;text-align:center;margin:0 0 20px">'
          .       '&#9201; Mã có hiệu lực trong <strong>5 phút</strong>. Không chia sẻ mã này với bất kỳ ai.'
          .     '</p>'
          .     '<hr style="border:none;border-top:1px solid #f3f4f6;margin:20px 0">'
          .     '<p style="color:#9ca3af;font-size:12px;margin:0">Nếu bạn không thực hiện yêu cầu này, hãy bỏ qua email này. Tài khoản của bạn vẫn an toàn.</p>'
          .   '</div>'
          .   '<div style="background:#f9fafb;padding:14px 28px;font-size:12px;color:#9ca3af;border-top:1px solid #f3f4f6;text-align:center">'
          .     '&copy; 2025 Mộc Trà Thái Nguyên. Bảo lưu mọi quyền.'
          .   '</div>'
          . '</div>'
          . '</body></html>';

    // Audit log
    $logDir = MAIL_LOG_DIR;
    if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
    file_put_contents(
        $logDir . '/email_' . date('Y-m-d') . '.log',
        sprintf("[%s] OTP SEND TO: %s\n%s\n", date('Y-m-d H:i:s'), $to, str_repeat('-', 80)),
        FILE_APPEND | LOCK_EX
    );

    return moctra_smtp_send($to, $subject, $html);
}

function moctra_email_order_confirm(string $to, string $name, int $orderId, int $total, array $items): bool
{
    $itemRows = '';
    foreach ($items as $item) {
        $itemRows .= '<tr>
            <td style="padding:8px 12px;border-bottom:1px solid #f3f4f6">' . htmlspecialchars($item['product_name']) . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #f3f4f6;text-align:center">' . (int)$item['qty'] . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #f3f4f6;text-align:right">' . number_format((int)$item['price'], 0, ',', '.') . 'đ</td>
        </tr>';
    }

    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:Arial,sans-serif;background:#f9fafb;padding:24px">
<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08)">
  <div style="background:#166534;padding:24px 28px">
    <h1 style="color:#fff;margin:0;font-size:20px">Mộc Trà Thái Nguyên</h1>
    <p style="color:rgba(255,255,255,.8);margin:4px 0 0;font-size:14px">Xác nhận đơn hàng</p>
  </div>
  <div style="padding:24px 28px">
    <p style="color:#111827;font-size:15px">Xin chào <strong>' . htmlspecialchars($name) . '</strong>,</p>
    <p style="color:#374151;font-size:14px;line-height:1.6">Đơn hàng <strong>#' . $orderId . '</strong> của bạn đã được tiếp nhận thành công. Chúng tôi sẽ xử lý và liên hệ với bạn sớm nhất.</p>
    <table style="width:100%;border-collapse:collapse;margin:16px 0">
      <thead><tr style="background:#f0fdf4">
        <th style="padding:10px 12px;text-align:left;font-size:13px;color:#166534">Sản phẩm</th>
        <th style="padding:10px 12px;text-align:center;font-size:13px;color:#166534">SL</th>
        <th style="padding:10px 12px;text-align:right;font-size:13px;color:#166534">Thành tiền</th>
      </tr></thead>
      <tbody>' . $itemRows . '</tbody>
    </table>
    <p style="text-align:right;font-size:16px;font-weight:700;color:#dc2626">Tổng cộng: ' . number_format($total, 0, ',', '.') . 'đ</p>
    <p style="color:#6b7280;font-size:13px;margin-top:24px">Cảm ơn bạn đã tin tưởng mua sắm tại Mộc Trà!</p>
  </div>
  <div style="background:#f9fafb;padding:14px 28px;font-size:12px;color:#9ca3af;border-top:1px solid #f3f4f6">
    © 2025 Mộc Trà Thái Nguyên. Bảo lưu mọi quyền.
  </div>
</div>
</body></html>';

    return moctra_send_email($to, 'Xác nhận đơn hàng #' . $orderId . ' — Mộc Trà', $html);
}

function moctra_email_order_status(string $to, string $name, int $orderId, string $status): bool
{
    $labels = [
        'processing' => ['Đơn hàng đang được xử lý', 'Đơn hàng của bạn đang được chuẩn bị và đóng gói.', '#3b82f6'],
        'shipping'   => ['Đơn hàng đang được giao',  'Đơn hàng của bạn đã được bàn giao cho đơn vị vận chuyển.', '#8b5cf6'],
        'delivered'  => ['Đơn hàng đã giao thành công', 'Đơn hàng của bạn đã được giao. Cảm ơn bạn đã mua sắm!', '#10b981'],
        'cancelled'  => ['Đơn hàng đã bị hủy', 'Đơn hàng của bạn đã bị hủy. Liên hệ hỗ trợ nếu cần.', '#ef4444'],
    ];
    if (!isset($labels[$status])) return false;

    [$title, $body, $color] = $labels[$status];

    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:Arial,sans-serif;background:#f9fafb;padding:24px">
<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08)">
  <div style="background:' . $color . ';padding:24px 28px">
    <h1 style="color:#fff;margin:0;font-size:18px">' . $title . '</h1>
    <p style="color:rgba(255,255,255,.8);margin:4px 0 0;font-size:13px">Đơn hàng #' . $orderId . '</p>
  </div>
  <div style="padding:24px 28px">
    <p style="color:#111827;font-size:15px">Xin chào <strong>' . htmlspecialchars($name) . '</strong>,</p>
    <p style="color:#374151;font-size:14px;line-height:1.6">' . $body . '</p>
    <p style="color:#6b7280;font-size:13px;margin-top:24px">Cảm ơn bạn đã tin tưởng mua sắm tại Mộc Trà!</p>
  </div>
  <div style="background:#f9fafb;padding:14px 28px;font-size:12px;color:#9ca3af;border-top:1px solid #f3f4f6">
    © 2025 Mộc Trà Thái Nguyên. Bảo lưu mọi quyền.
  </div>
</div>
</body></html>';

    return moctra_send_email($to, $title . ' — Đơn #' . $orderId, $html);
}
