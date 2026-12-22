<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(string $path = ''): string
{
    $base = rtrim((string) setting('site_url', ''), '/');
    if ($base === '') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = PUBLIC_DIR . '/assets/' . $path;
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return '/assets/' . $path . '?v=' . $v;
}

function money(float $pounds): string
{
    return '£' . number_format($pounds, 2);
}

function slugify(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/\(.*?\)/', '', $s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}

function flag_url(?string $code): string
{
    $code = strtolower((string) $code);
    if ($code !== '' && preg_match('/^[a-z]{2}$/', $code) && is_file(PUBLIC_DIR . "/assets/flags/$code.svg")) {
        return "/assets/flags/$code.svg";
    }
    return '/assets/img/globe.svg';
}

function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function uuid4(): string
{
    $d = random_bytes(16);
    $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
    $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}

function redirect(string $to, int $code = 302): never
{
    header('Location: ' . $to, true, $code);
    exit;
}

function not_found(): never
{
    http_response_code(404);
    render('404', ['title' => 'Page not found']);
    exit;
}

function render(string $view, array $data = [], string $layout = 'layout'): void
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_DIR . "/views/$view.php";
    $content = ob_get_clean();
    require APP_DIR . "/views/$layout.php";
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function http_json(string $method, string $url, array $headers, ?string $body, int $timeout = 30): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false) {
        return ['_http' => 0, '_error' => $err];
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        return ['_http' => $code, '_error' => 'Invalid JSON response', '_raw' => mb_substr((string) $raw, 0, 500)];
    }
    $json['_http'] = $code;
    return $json;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = random_token();
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        exit('Your session expired. Please go back and try again.');
    }
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function gb_label(float $gb): string
{
    if ($gb < 1) {
        return round($gb * 1024) . 'MB';
    }
    return rtrim(rtrim(number_format($gb, 1), '0'), '.') . 'GB';
}

/** Payment method badges (plain text marks). PayPal and Klarna can be hidden in Admin › Settings. */
function pay_badges(string $class = ''): string
{
    $m = ['Visa' => 'visa', 'Mastercard' => 'mc', 'Amex' => 'amex', 'Apple Pay' => 'apple', 'Google Pay' => 'google'];
    if (setting('hide_paypal', '0') !== '1') {
        $m['PayPal'] = 'paypal';
    }
    if (setting('hide_klarna', '0') !== '1') {
        $m['Klarna'] = 'klarna';
    }
    $out = '<div class="pay-badges ' . e($class) . '"><span class="pay-lock">🔒 Secure checkout by Stripe</span><span class="pay-list">';
    foreach ($m as $label => $k) {
        $out .= '<span class="pb pb-' . $k . '">' . e($label) . '</span>';
    }
    return $out . '</span></div>';
}

/** "Download on the App Store" button once the app is live (Admin › Settings), otherwise "coming soon". */
function app_store_button(string $class = ''): string
{
    $url = (string) setting('app_store_url', '');
    $inner = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm0 3v13h10V5H7zm5 14.2a1 1 0 1 0 0 2 1 1 0 0 0 0-2z"/></svg>';
    if ($url !== '') {
        return '<a class="store-btn ' . e($class) . '" href="' . e($url) . '" rel="noopener">' . $inner . '<span><small>Download on the</small>App Store</span></a>';
    }
    return '<span class="store-btn is-soon ' . e($class) . '">' . $inner . '<span><small>Coming soon to the</small>App Store</span></span>';
}

/** The eSIM QR code served from our own domain (better for email reputation than a third-party image host). */
function qr_src(array $o): string
{
    return !empty($o['qr_url']) ? base_url('qr/' . $o['token'] . '.png') : '';
}

/** 1.2 when Hosts365 is VAT-registered (prices include 20% VAT), otherwise 1.0 (no VAT in the price). */
function vat_divisor(): float
{
    return setting('vat_registered', '0') === '1' ? 1.2 : 1.0;
}
