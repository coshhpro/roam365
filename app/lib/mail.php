<?php
declare(strict_types=1);

function mail_send(string $to, string $subject, string $html, ?string $replyTo = null): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = (string) setting('mail_from');
    $fromAddr = preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : $from;
    $domain = substr(strrchr($fromAddr, '@') ?: '@roam365.co.uk', 1);
    // Plain-text + HTML (HTML-only mail scores worse with Sky, Yahoo and Outlook filters).
    $text = trim(html_entity_decode(strip_tags(preg_replace(['#<br\s*/?>#i', '#</(p|h[1-6]|li|tr|div)>#i', '#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is'], ["\n", "\n\n", '$2 ($1)'], preg_replace('#<(style|head)[^>]*>.*?</\1>#is', '', $html))), ENT_QUOTES, 'UTF-8'));
    $text = preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text));
    $b = 'b' . bin2hex(random_bytes(12));
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $b . '"',
        'From: ' . $from,
        'Reply-To: ' . ($replyTo ?: setting('support_email')),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'Date: ' . date('r'),
        'X-Entity-Ref-ID: ' . bin2hex(random_bytes(8)),
    ];
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
        . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
        . "--$b--\r\n";
    if (getenv('ROAM_MAIL_LOG')) {
        file_put_contents(STORAGE_DIR . '/mail.log', "To: $to\nSubject: $subject\n\n$html\n\n-----\n", FILE_APPEND);
        return true;
    }
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    if ((string) setting('smtp_password', '') !== '') {
        // Authenticated SMTP as the mailbox itself: no "sent via" Sender header from the hosting account.
        $ok = mail_smtp($fromAddr, $to, "To: $to\r\nSubject: $subj\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $body);
        if ($ok) {
            return true;
        }
    }
    return mail($to, $subj, $body, implode("\r\n", $headers), '-f' . $fromAddr);
}

/** Minimal SMTP client: STARTTLS on the local mail server, AUTH LOGIN as the sending mailbox. */
function mail_smtp(string $from, string $to, string $data): bool
{
    $host = (string) setting('smtp_host', '127.0.0.1');
    $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
    $fp = @stream_socket_client("tcp://$host:587", $errno, $err, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        error_log("SMTP connect failed: $err");
        return false;
    }
    stream_set_timeout($fp, 15);
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $out;
    };
    $cmd = function (string $c, string $expect) use ($fp, $read): bool {
        fwrite($fp, $c . "\r\n");
        $r = $read();
        if (strncmp($r, $expect, 3) !== 0) {
            error_log('SMTP ' . strtok($c, ' ') . ' failed: ' . trim($r));
            return false;
        }
        return true;
    };
    $read();
    $helo = 'roam365.co.uk';
    $ok = $cmd("EHLO $helo", '250') && $cmd('STARTTLS', '220')
        && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)
        && $cmd("EHLO $helo", '250') && $cmd('AUTH LOGIN', '334')
        && $cmd(base64_encode((string) setting('smtp_user', $from)), '334') && $cmd(base64_encode((string) setting('smtp_password')), '235')
        && $cmd("MAIL FROM:<$from>", '250') && $cmd("RCPT TO:<$to>", '250') && $cmd('DATA', '354')
        && $cmd(preg_replace('/^\./m', '..', rtrim($data)) . "\r\n.", '250');
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

function mail_layout(string $title, string $body): string
{
    $site = e(setting('site_name'));
    $support = e(setting('support_email'));
    return <<<HTML
<!doctype html><html><body style="margin:0;background:#F1F5F9;font-family:Arial,Helvetica,sans-serif;color:#0B1424">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:24px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:16px;overflow:hidden">
<tr><td style="background:#0B1424;padding:22px 28px;color:#fff;font-size:22px;font-weight:bold">roam<span style="background:#0EA5A4;color:#fff;border-radius:6px;padding:0 6px;margin-left:2px">365</span></td></tr>
<tr><td style="padding:28px">
<h1 style="font-size:22px;margin:0 0 12px">$title</h1>
$body
</td></tr>
<tr><td style="padding:18px 28px;background:#F8FAFC;color:#64748B;font-size:12px;line-height:1.6">
Questions? Reply to this email or contact <a href="mailto:$support" style="color:#0E7C7B">$support</a>.<br>
$site is a service of Hosts365 Web Services Limited, County Durham, UK.
</td></tr></table></td></tr></table></body></html>
HTML;
}

function mail_esim_ready(array $o): bool
{
    $orderUrl = base_url('order/' . $o['token']);
    $qr = $o['qr_url'] ? '<p style="text-align:center;margin:18px 0"><img src="' . e(qr_src($o)) . '" width="220" height="220" alt="eSIM QR code" style="border:1px solid #E2E8F0;border-radius:12px;padding:10px"></p>' : '';
    $ios = esim_ios_install_url($o);
    $iosLink = $ios ? '<p style="margin:0 0 16px"><a href="' . e($ios) . '" style="display:inline-block;background:#0EA5A4;color:#fff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:10px">Install on this iPhone</a></p>' : '';
    $body = '<p style="line-height:1.6;margin:0 0 12px">Thanks for your order. Your <strong>' . e($o['plan_name']) . '</strong> eSIM is ready.</p>'
        . '<p style="line-height:1.6;margin:0 0 12px"><strong>Install it now, while you\'re on Wi-Fi at home.</strong> Your plan only starts when you arrive and connect to a network there.</p>'
        . $iosLink . $qr
        . '<p style="line-height:1.6;margin:0 0 6px"><strong>Scan the QR code</strong> from another screen: iPhone › Settings › Mobile Service › Add eSIM › Use QR Code. Android › Settings › Network › SIMs › Add eSIM.</p>'
        . '<p style="line-height:1.6;margin:12px 0 6px">Or enter it manually with this activation code:</p>'
        . '<p style="font-family:monospace;background:#F1F5F9;border-radius:8px;padding:10px;word-break:break-all;font-size:13px">' . e($o['activation_code']) . '</p>'
        . '<p style="line-height:1.6;margin:16px 0 0"><strong>When you land:</strong> turn on the eSIM and <strong>Data Roaming</strong> for it, and choose it for mobile data.</p>'
        . '<p style="margin:20px 0 0"><a href="' . e($orderUrl) . '" style="color:#0E7C7B;font-weight:bold">View your eSIM and step-by-step guide →</a></p>'
        . '<p style="line-height:1.6;margin:12px 0 0">Your eSIM is also saved in <a href="' . e(base_url('account')) . '" style="color:#0E7C7B;font-weight:bold">My eSIMs</a>. Sign in with this email address any time to get your QR code again, check your data and top up.</p>'
        . '<p style="color:#64748B;font-size:13px;margin:16px 0 0">Order ' . e($o['ref']) . ' · ' . money($o['amount_pence'] / 100) . ' · ICCID ' . e($o['iccid']) . '</p>';
    return mail_send((string) $o['email'], 'Your ' . $o['plan_name'] . ' eSIM is ready', mail_layout('Your eSIM is ready to install', $body));
}

function mail_admin_alert(array $o, string $msg): void
{
    $to = (string) setting('support_email');
    $body = '<p>' . e($msg) . '</p><p>Order ' . e($o['ref']) . ' · ' . e($o['plan_name']) . ' · ' . e((string) $o['email']) . '</p>'
        . '<p><a href="' . e(base_url('admin/order?id=' . $o['id'])) . '">Open in admin</a></p>';
    mail_send($to, 'Roam365 order needs attention: ' . $o['ref'], mail_layout('Order needs attention', $body));
    db()->prepare('UPDATE orders SET alerted_at = ? WHERE id = ?')->execute([now(), $o['id']]);
}
