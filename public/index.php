<?php
declare(strict_types=1);

// Local development server: serve real files directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

// On the server the app lives outside the web folder (../roam365_app); locally it's ../app.
$candidates = [dirname(__DIR__) . '/roam365_app/app/bootstrap.php', dirname(__DIR__) . '/app/bootstrap.php'];
foreach ($candidates as $c) {
    if (is_file($c)) {
        putenv('ROAM_PUBLIC=' . __DIR__);
        require $c;
        break;
    }
}
if (!defined('APP_DIR')) {
    http_response_code(500);
    exit('Application files not found.');
}

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_name('r365');

$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');

if (str_starts_with($path, '/api/v1')) {
    require APP_DIR . '/api.php';
    exit;
}

// After paying in the app, Stripe comes back here and we hand over to the app.
if ($path === '/app/return') {
    $to = (string) ($_GET['to'] ?? '');
    $to = preg_match('#^(order|topup)/[a-f0-9]{32}$|^cancelled$#', $to) ? $to : 'home';
    header('Location: roam365://' . $to, true, 302);
    echo '<!doctype html><meta name="viewport" content="width=device-width"><p style="font-family:sans-serif;padding:2rem">Payment done. <a href="roam365://' . e($to) . '">Return to the Roam365 app</a>.</p>';
    exit;
}

if (str_starts_with($path, '/admin')) {
    session_start();
    require APP_DIR . '/admin.php';
    exit;
}

if ($method === 'GET' && isset($_GET['ref'])) {
    aff_track();
}

switch (true) {
    case $path === '/affiliates':
        session_start();
        $sent = false;
        $err = null;
        if ($method === 'POST') {
            csrf_check();
            $f = array_map(fn ($v) => trim((string) $v), $_POST);
            if (($f['company_site'] ?? '') !== '') {
                $sent = true; // honeypot
            } elseif (($f['name'] ?? '') === '' || !filter_var($f['email'] ?? '', FILTER_VALIDATE_EMAIL) || mb_strlen($f['audience'] ?? '') < 20 || empty($f['agree'])) {
                $err = 'Please fill in your name, email and a few words about how you\'ll promote Roam365, and accept the terms.';
            } elseif ($ex = aff_get('email', $f['email'])) {
                $err = $ex['status'] === 'active' ? 'You\'re already an affiliate. Check your welcome email for your dashboard link, or email us.' : 'We already have your application and will be in touch soon.';
            } else {
                db()->prepare('INSERT INTO affiliates(code, token, name, email, website, audience, created_at) VALUES(?,?,?,?,?,?,?)')
                    ->execute([aff_unique_code($f['name']), random_token(16), mb_substr($f['name'], 0, 80), $f['email'], mb_substr($f['website'] ?? '', 0, 200), mb_substr($f['audience'], 0, 1500), now()]);
                mail_send((string) setting('support_email'), 'New affiliate application: ' . $f['name'],
                    mail_layout('New affiliate application', '<p>' . e($f['name']) . ' (' . e($f['email']) . ')<br>' . e($f['website'] ?? '') . '</p><p>' . nl2br(e($f['audience'])) . '</p><p><a href="' . e(base_url('admin/affiliates')) . '">Review in admin</a></p>'));
                $sent = true;
            }
        }
        render('affiliates', [
            'title' => 'Affiliate programme: earn up to 25% on travel eSIMs',
            'description' => 'Join the Roam365 affiliate programme. Share travel eSIMs with your audience and earn 10% to 25% commission on every sale, paid monthly.',
            'sent' => $sent, 'err' => $err,
        ]);
        break;

    case (bool) preg_match('#^/partner/([a-f0-9]{32})$#', $path, $m):
        $a = aff_get('token', $m[1]);
        if (!$a || !in_array($a['status'], ['active', 'paused'], true)) {
            not_found();
        }
        session_start();
        if ($method === 'POST') {
            csrf_check();
            $pp = trim((string) ($_POST['paypal'] ?? ''));
            db()->prepare('UPDATE affiliates SET payout_details = ? WHERE id = ?')->execute([filter_var($pp, FILTER_VALIDATE_EMAIL) ? $pp : null, $a['id']]);
            redirect('/partner/' . $a['token'] . '?saved=1');
        }
        render('partner', ['title' => 'Your affiliate dashboard', 'noindex' => true, 'a' => $a, 'stmt' => aff_statement($a)]);
        break;

    case $path === '/guides':
        render('guides', ['title' => 'Travel eSIM guides', 'description' => 'Destination guides for UK travellers: how much data you need, roaming tips and eSIM prices for Spain, Turkey, Greece, the USA and more.']);
        break;

    case (bool) preg_match('#^/guides/([a-z0-9-]+)$#', $path, $m):
        $g = guides_all()[$m[1]] ?? null;
        $gl = $g ? location_get($g['dest']) : null;
        if (!$g || !$gl) {
            not_found();
        }
        render('guide', ['title' => $g['title'], 'description' => $g['desc'], 'g' => $g, 'gslug' => $m[1], 'loc' => $gl,
            'plans' => location_plans($gl), 'unlimited' => location_unlimited($gl)]);
        break;

    case $path === '/':
        if (!db()->query('SELECT COUNT(*) FROM plans')->fetchColumn()) {
            catalog_sync(); // first visit: fill the catalogue
        }
        $count = count(locations_all());
        render('home', [
            'title' => "Travel eSIMs for $count destinations, from £2.99",
            'description' => "Affordable travel eSIM data for Spain, Turkey, Greece, the USA and $count destinations. Instant QR code by email, no roaming charges. UK-run by Hosts365.",
            'popular' => locations_popular(),
            'all' => locations_all(),
        ]);
        break;

    case $path === '/destinations':
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '' && ($hit = search_destination($q))) {
            redirect('/esim/' . $hit['slug']); // straight to the country
        }
        render('destinations', [
            'title' => 'All eSIM destinations',
            'description' => 'Travel eSIMs for ' . count(locations_all()) . ' countries and regions, from £2.99. Search your destination, get your QR code by email in seconds.',
            'all' => locations_all(),
        ]);
        break;

    case (bool) preg_match('#^/esim/([a-z0-9-]+)$#', $path, $m):
        $loc = location_get($m[1]);
        if (!$loc || $loc['hidden']) {
            not_found();
        }
        $plans = location_plans($loc);
        if (!$plans) {
            not_found();
        }
        $name = $loc['name'];
        render('location', [
            'title' => "$name eSIM – travel data from " . money(min(array_column($plans, 'price'))),
            'description' => "Buy a $name eSIM for your trip: data plans from " . money(min(array_column($plans, 'price'))) . ', delivered instantly by email. No roaming charges, keep your UK number for calls and texts.',
            'loc' => $loc,
            'plans' => $plans,
            'unlimited' => location_unlimited($loc),
            'promo' => promo_current(),
            'regional' => $loc['is_region'] ? [] : regions_covering($loc),
        ]);
        break;

    case $path === '/checkout' && $method === 'POST':
        session_start();
        csrf_check();
        [$code, $days] = array_pad(explode(':', (string) ($_POST['plan'] ?? ''), 2), 2, '0');
        $plan = plan_get($code);
        $r = checkout_start($plan, (int) $days, trim((string) ($_POST['email'] ?? '')), !empty($_POST['compatible']), promo_current());
        if (isset($r['redirect'])) {
            redirect($r['redirect']);
        }
        if (isset($r['url'])) {
            redirect($r['url'], 303);
        }
        if (($r['error'] ?? '') === 'invalid') {
            redirect('/esim/' . ($plan['location_slug'] ?? '') . '?error=1');
        }
        if (($r['error'] ?? '') === 'not_found') {
            not_found();
        }
        render('message', $r['error'] === 'closed'
            ? ['title' => 'Opening soon', 'heading' => 'We\'re opening very soon', 'text' => 'Roam365 isn\'t taking orders just yet. Please check back shortly, or WhatsApp us and we\'ll let you know when we\'re live.']
            : ['title' => 'Payment unavailable', 'heading' => 'Sorry, payment isn\'t available right now', 'text' => 'Please try again in a few minutes, or contact us and we\'ll sort it out.']);
        break;

    case (bool) preg_match('#^/order/([a-f0-9]{32})$#', $path, $m):
        $order = order_by('token', $m[1]);
        if (!$order) {
            not_found();
        }
        if ($order['status'] === 'pending_payment') {
            ignore_user_abort(true);
            $order = order_check_stripe($order);
        }
        render('order', ['title' => 'Your eSIM – ' . $order['ref'], 'order' => $order, 'noindex' => true]);
        break;

    case (bool) preg_match('#^/order/([a-f0-9]{32})/status$#', $path, $m):
        $order = order_by('token', $m[1]);
        if (!$order) {
            json_out(['error' => 'not found'], 404);
        }
        ignore_user_abort(true);
        if ($order['status'] === 'pending_payment') {
            $order = order_check_stripe($order);
        } elseif ($order['status'] === 'paid') {
            order_fulfil($order, false);
            $order = order_by('id', (string) $order['id']);
        } elseif ($order['status'] === 'ordering' && strtotime((string) $order['updated_at']) < time() - 2) {
            // Ask eSIM Access directly instead of waiting for their webhook or the cron job.
            order_update((int) $order['id'], []);
            if (order_poll($order)) {
                $order = order_by('id', (string) $order['id']);
            }
        }
        json_out(['status' => $order['status'], 'label' => order_status_label($order['status']), 'ready' => $order['status'] === 'ready']);

    case (bool) preg_match('#^/qr/([a-f0-9]{32})\.png$#', $path, $m):
        // The order token is the secret, as for the order page. Cached copy of the supplier's QR image.
        $o = order_by('token', $m[1]);
        if (!$o || empty($o['qr_url']) || !preg_match('#^https://#', (string) $o['qr_url'])) {
            not_found();
        }
        $f = STORAGE_DIR . '/cache/qr-' . $o['token'] . '.png';
        if (!is_file($f)) {
            $ch = curl_init((string) $o['qr_url']);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15]);
            $png = curl_exec($ch);
            $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            if (!is_string($png) || strncmp($png, "\x89PNG", 4) !== 0) {
                redirect((string) $o['qr_url']);
            }
            if (!is_dir(dirname($f))) {
                mkdir(dirname($f), 0750, true);
            }
            file_put_contents($f, $png);
        }
        header('Content-Type: image/png');
        header('Cache-Control: private, max-age=86400');
        header('X-Robots-Tag: noindex');
        readfile($f);
        exit;

    case $path === '/account':
        session_start();
        $email = account_email();
        if ($email) {
            render('account', ['title' => 'My eSIMs', 'noindex' => true, 'email' => $email, 'orders' => account_orders($email)]);
            break;
        }
        $err = null;
        $step = 'email';
        $pending = (string) ($_SESSION['login_email'] ?? '');
        if ($method === 'POST') {
            csrf_check();
            $act = (string) ($_POST['action'] ?? '');
            if ($act === 'send') {
                $e = strtolower(trim((string) ($_POST['email'] ?? '')));
                $err = account_send_code($e);
                if (!$err) {
                    $_SESSION['login_email'] = $e;
                    redirect('/account?sent=1');
                }
            } elseif ($act === 'verify' && $pending !== '') {
                $err = account_verify_code($pending, (string) ($_POST['code'] ?? ''));
                if (!$err) {
                    unset($_SESSION['login_email']);
                    $next = (string) ($_SESSION['login_next'] ?? '');
                    unset($_SESSION['login_next']);
                    redirect(preg_match('#^/account/esim/[a-f0-9]{32}$#', $next) ? $next : '/account');
                }
                $step = 'code';
            } elseif ($act === 'restart') {
                unset($_SESSION['login_email']);
                redirect('/account');
            }
        }
        if ($pending !== '' && ($step === 'code' || isset($_GET['sent']))) {
            $step = 'code';
        }
        render('account-signin', ['title' => 'Sign in to My eSIMs', 'noindex' => true, 'step' => $step, 'err' => $err, 'pending' => $pending]);
        break;

    case $path === '/account/logout' && $method === 'POST':
        session_start();
        csrf_check();
        account_sign_out();
        redirect('/account');

    case (bool) preg_match('#^/account/esim/([a-f0-9]{32})$#', $path, $m):
        session_start();
        $email = account_email();
        if (!$email) {
            $_SESSION['login_next'] = $path;
            redirect('/account');
        }
        $order = account_order($email, $m[1]);
        if (!$order) {
            not_found();
        }
        $msg = null;
        if ($method === 'POST') {
            csrf_check();
            if (($_POST['action'] ?? '') === 'topup') {
                $block = topup_blocker($order);
                $opt = null;
                foreach ($block ? [] : topup_options($order) as $o2) {
                    if ($o2['code'] === (string) ($_POST['package'] ?? '')) {
                        $opt = $o2;
                    }
                }
                if (!$opt) {
                    $msg = ['err', $block ?: 'That top-up isn\'t available any more. Please choose another.'];
                } elseif (demo_mode() && preg_match('/^(sk|rk)_live_/', (string) setting('stripe_secret_key', ''))) {
                    $msg = ['err', 'Top-ups aren\'t available just yet.'];
                } else {
                    $t = topup_create($order, $opt);
                    if (demo_mode() && setting('stripe_secret_key', '') === '') {
                        topup_mark_paid($t, ['id' => 'demo']);
                        redirect('/account/esim/' . $order['token'] . '?topup=' . $t['token']);
                    }
                    $s = stripe_checkout_topup($t, $order);
                    if (empty($s['url'])) {
                        log_event((int) $order['id'], 'stripe_error', $s['error']['message'] ?? 'Top-up checkout failed');
                        $msg = ['err', 'Payment isn\'t available right now. Please try again in a few minutes.'];
                    } else {
                        topup_update((int) $t['id'], ['stripe_session' => $s['id']]);
                        redirect($s['url'], 303);
                    }
                }
            }
        }
        if (isset($_GET['topup']) && ($t = topup_by('token', (string) $_GET['topup'])) && (int) $t['order_id'] === (int) $order['id']) {
            ignore_user_abort(true);
            $t = topup_check_stripe($t);
            if ($t['status'] === 'paid') {
                topup_fulfil($t);
                $t = topup_by('id', (string) $t['id']);
            }
            $msg = match ($t['status']) {
                'done' => ['ok', 'Done! ' . $t['name'] . ' has been added to this eSIM. There\'s nothing new to install.'],
                'pending_payment' => ['info', 'We\'re confirming your payment. Refresh this page in a moment.'],
                'failed', 'applying' => ['err', 'Your payment went through, but we couldn\'t add the data straight away. We\'ve been alerted and will sort it out shortly.'],
                default => null,
            };
        } elseif (isset($_GET['cancelled'])) {
            $msg = ['info', 'Top-up cancelled. You haven\'t been charged.'];
        }
        $block = topup_blocker($order);
        render('account-esim', ['title' => $order['plan_name'], 'noindex' => true, 'order' => $order, 'live' => esim_live($order),
            'block' => $block, 'options' => $block ? [] : topup_options($order), 'topups' => account_topups($order), 'msg' => $msg]);
        break;

    case $path === '/webhook/stripe' && $method === 'POST':
        $payload = (string) file_get_contents('php://input');
        $event = stripe_verify($payload, (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''));
        if (!$event) {
            json_out(['error' => 'bad signature'], 400);
        }
        $obj = $event['data']['object'] ?? [];
        if (($event['type'] ?? '') === 'payment_intent.succeeded') {
            // Paid in the app's native payment sheet.
            ignore_user_abort(true);
            header('Content-Type: application/json');
            echo '{"received":true}';
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            if (!empty($obj['metadata']['topup_token']) && ($t = topup_by('token', (string) $obj['metadata']['topup_token']))) {
                topup_check_stripe($t);
            } elseif (!empty($obj['metadata']['order_token']) && ($o = order_by('token', (string) $obj['metadata']['order_token']))) {
                order_check_stripe($o);
            }
            exit;
        }
        if (in_array($event['type'] ?? '', ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
            && ($obj['payment_status'] ?? '') === 'paid') {
            if (!empty($obj['metadata']['topup_token']) && ($t = topup_by('token', (string) $obj['metadata']['topup_token']))) {
                ignore_user_abort(true);
                header('Content-Type: application/json');
                echo '{"received":true}';
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                topup_mark_paid($t, $obj);
                exit;
            }
            $order = order_by('token', (string) ($obj['metadata']['order_token'] ?? $obj['client_reference_id'] ?? ''));
            if ($order) {
                // Reply to Stripe first, then do the slower supplier work.
                ignore_user_abort(true);
                header('Content-Type: application/json');
                echo '{"received":true}';
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                order_mark_paid($order, $obj);
                exit;
            }
        }
        json_out(['received' => true]);

    case $path === '/webhook/esim' && $method === 'POST':
        $payload = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $type = (string) ($payload['notifyType'] ?? '');
        $content = $payload['content'] ?? [];
        if ($type === 'ORDER_STATUS' && !empty($content['orderNo'])) {
            $order = order_by('esim_order_no', (string) $content['orderNo']);
            if ($order) {
                order_poll($order);
            }
        } elseif ($type === 'ESIM_STATUS' && !empty($content['orderNo'])) {
            $order = order_by('esim_order_no', (string) $content['orderNo']);
            if ($order) {
                order_update((int) $order['id'], ['esim_status' => (string) ($content['esimStatus'] ?? '')]);
            }
        }
        json_out(['success' => true]);

    case $path === '/cron' :
        // Called every 5 minutes by cPanel cron (with ?key=...).
        if (!hash_equals((string) setting('cron_key', ''), (string) ($_GET['key'] ?? '')) || setting('cron_key', '') === '') {
            json_out(['error' => 'forbidden'], 403);
        }
        $n = orders_retry_pending();
        topups_retry_pending();
        if (setting('last_sync', '') < date('Y-m-d H:i:s', time() - 86400)) {
            catalog_sync();
        }
        json_out(['ok' => true, 'checked' => $n]);

    case in_array($path, ['/how-it-works', '/compatible-phones', '/help', '/terms', '/privacy', '/refunds'], true):
        $page = ltrim($path, '/');
        $titles = [
            'how-it-works' => 'How travel eSIMs work',
            'compatible-phones' => 'Does my phone support eSIM?',
            'help' => 'Help and installation guide',
            'terms' => 'Terms of sale',
            'privacy' => 'Privacy policy',
            'refunds' => 'Refund policy',
        ];
        $descs = [
            'how-it-works' => 'How a travel eSIM works: buy online, get your QR code by email in seconds, install at home and switch on when you land. Keep your UK number.',
            'compatible-phones' => 'Check if your phone supports eSIM: iPhone XR and newer, Google Pixel 3 and newer, Samsung Galaxy S20 and newer, plus how to check it is unlocked.',
            'help' => 'Step-by-step help installing your Roam365 eSIM on iPhone and Android, switching it on abroad and fixing common problems. UK support on WhatsApp.',
            'terms' => 'Roam365 terms of sale for travel eSIMs, sold by Hosts365 Web Services Limited.',
            'privacy' => 'How Roam365 collects, uses and protects your personal data.',
            'refunds' => 'Roam365 refund policy: full refunds on eSIMs that have not been installed, and what to do if your eSIM does not work.',
        ];
        render('page-' . $page, ['title' => $titles[$page], 'description' => $descs[$page] ?? null]);
        break;

    case $path === '/sitemap.xml':
        header('Content-Type: application/xml');
        echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach (array_merge(['', 'destinations', 'how-it-works', 'compatible-phones', 'help', 'affiliates', 'guides'], array_map(fn ($k) => 'guides/' . $k, array_keys(guides_all()))) as $u) {
            echo '<url><loc>' . e(base_url($u)) . '</loc></url>';
        }
        foreach (locations_all() as $l) {
            echo '<url><loc>' . e(base_url('esim/' . $l['slug'])) . '</loc></url>';
        }
        echo '</urlset>';
        break;

    case $path === '/robots.txt':
        header('Content-Type: text/plain');
        echo "User-agent: *\nDisallow: /admin\nDisallow: /order/\nDisallow: /partner/\nDisallow: /checkout\nDisallow: /account\nDisallow: /webhook/\nSitemap: " . base_url('sitemap.xml') . "\n";
        break;

    default:
        not_found();
}
