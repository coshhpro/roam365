<?php
declare(strict_types=1);

/** Roam365 admin panel: a handful of screens, one file. */
$sub = substr($path, strlen('/admin')) ?: '/';

function admin_render(string $view, array $data = []): void
{
    $data['title'] = ($data['title'] ?? 'Admin') . ' · Admin';
    $data['noindex'] = true;
    render('admin/' . $view, $data, 'admin/layout');
}

function admin_flash(string $msg, string $kind = 'ok'): void
{
    $_SESSION['flash'] = [$kind, $msg];
}

// --- First run: create the admin password -------------------------------------------
if (setting('admin_password_hash', '') === '') {
    if ($method === 'POST') {
        csrf_check();
        $p1 = (string) ($_POST['password'] ?? '');
        if (strlen($p1) < 12 || $p1 !== ($_POST['password2'] ?? '')) {
            admin_flash('Use at least 12 characters, and type it the same twice.', 'err');
            redirect('/admin');
        }
        setting_set('admin_password_hash', password_hash($p1, PASSWORD_DEFAULT));
        setting_set('cron_key', random_token(12));
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        redirect('/admin/settings');
    }
    admin_render('setup', ['title' => 'Create admin password']);
    exit;
}

// --- Login ------------------------------------------------------------------------------
if ($sub === '/logout') {
    $_SESSION = [];
    session_destroy();
    redirect('/admin');
}
if (empty($_SESSION['admin'])) {
    if ($method === 'POST' && $sub === '/login') {
        csrf_check();
        $ip = client_ip();
        db()->prepare('DELETE FROM login_attempts WHERE at < ?')->execute([time() - 900]);
        $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ?');
        $st->execute([$ip]);
        if ((int) $st->fetchColumn() >= 5) {
            admin_flash('Too many attempts. Try again in 15 minutes.', 'err');
            redirect('/admin');
        }
        if (password_verify((string) ($_POST['password'] ?? ''), (string) setting('admin_password_hash'))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect('/admin');
        }
        db()->prepare('INSERT INTO login_attempts(ip, at) VALUES(?, ?)')->execute([$ip, time()]);
        admin_flash('Wrong password.', 'err');
        redirect('/admin');
    }
    admin_render('login', ['title' => 'Sign in']);
    exit;
}

// --- Signed in ----------------------------------------------------------------------------
if ($method === 'POST') {
    csrf_check();
}

switch ($sub) {
    case '/':
        $stats = db()->query("SELECT
            SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) AS sold,
            COALESCE(SUM(CASE WHEN status = 'ready' THEN amount_pence END), 0) AS revenue,
            COALESCE(SUM(CASE WHEN status = 'ready' THEN cost_usd END), 0) AS cost,
            SUM(CASE WHEN status = 'ready' AND created_at >= date('now','start of month') THEN 1 ELSE 0 END) AS month_sold,
            COALESCE(SUM(CASE WHEN status = 'ready' AND created_at >= date('now','start of month') THEN amount_pence END), 0) AS month_revenue,
            SUM(CASE WHEN status IN ('paid','ordering','failed') THEN 1 ELSE 0 END) AS attention
            FROM orders")->fetch();
        admin_render('dashboard', [
            'title' => 'Dashboard',
            'stats' => $stats,
            'balance' => esim_balance_usd(),
            'recent' => db()->query("SELECT * FROM orders WHERE status != 'pending_payment' ORDER BY id DESC LIMIT 10")->fetchAll(),
        ]);
        break;

    case '/orders':
        $q = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $sql = 'SELECT * FROM orders WHERE 1';
        $args = [];
        if ($q !== '') {
            $sql .= ' AND (ref LIKE ? OR email LIKE ? OR iccid LIKE ?)';
            array_push($args, "%$q%", "%$q%", "%$q%");
        }
        if ($status !== '') {
            $sql .= ' AND status = ?';
            $args[] = $status;
        } else {
            $sql .= " AND status != 'pending_payment'";
        }
        $st = db()->prepare($sql . ' ORDER BY id DESC LIMIT 200');
        $st->execute($args);
        admin_render('orders', ['title' => 'Orders', 'orders' => $st->fetchAll(), 'q' => $q, 'status' => $status]);
        break;

    case '/order':
        $o = order_by('id', (string) (int) ($_GET['id'] ?? 0));
        if (!$o) {
            not_found();
        }
        if ($method === 'POST') {
            $act = (string) ($_POST['action'] ?? '');
            if ($act === 'retry') {
                $o['status'] === 'failed' || $o['status'] === 'paid' ? order_fulfil($o) : order_poll($o);
                admin_flash('Checked with the supplier.');
            } elseif ($act === 'resend') {
                admin_flash(mail_esim_ready($o) ? 'eSIM email sent again to ' . $o['email'] : 'Email could not be sent.', 'ok');
            } elseif ($act === 'refund') {
                $msgs = [];
                if ($o['esim_tran_no'] && !demo_mode()) {
                    $c = esim_cancel($o['esim_tran_no']);
                    $msgs[] = esim_ok($c) ? 'eSIM cancelled (supplier credit refunded).' : 'eSIM not cancelled: ' . esim_err($c) . ' (installed eSIMs can\'t be cancelled).';
                }
                if ($o['stripe_payment_intent']) {
                    $r = stripe_refund($o['stripe_payment_intent']);
                    $msgs[] = !empty($r['id']) ? 'Customer refunded ' . money($o['amount_pence'] / 100) . '.' : 'Stripe refund failed: ' . ($r['error']['message'] ?? 'unknown');
                    if (!empty($r['id'])) {
                        order_update((int) $o['id'], ['status' => 'refunded']);
                    }
                } elseif ($o['stripe_session'] === 'demo') {
                    order_update((int) $o['id'], ['status' => 'refunded']);
                    $msgs[] = 'Demo order marked refunded.';
                }
                log_event((int) $o['id'], 'refund', implode(' ', $msgs));
                admin_flash(implode(' ', $msgs) ?: 'Nothing to refund.');
            }
            redirect('/admin/order?id=' . $o['id']);
        }
        $ev = db()->prepare('SELECT * FROM events WHERE order_id = ? ORDER BY id');
        $ev->execute([$o['id']]);
        $usage = null;
        if ($o['esim_tran_no'] && !demo_mode()) {
            $u = esim_usage($o['esim_tran_no']);
            $usage = esim_ok($u) ? ($u['obj']['esimUsageList'][0] ?? null) : null;
        }
        admin_render('order', ['title' => 'Order ' . $o['ref'], 'o' => $o, 'events' => $ev->fetchAll(), 'usage' => $usage]);
        break;

    case '/destinations':
        if ($method === 'POST') {
            if (($_POST['action'] ?? '') === 'sync') {
                admin_flash(catalog_sync());
            } else {
                foreach ((array) ($_POST['loc'] ?? []) as $slug => $v) {
                    $band = in_array($v['band'] ?? '', ['standard', 'longhaul', 'premium'], true) ? $v['band'] : null;
                    db()->prepare('UPDATE locations SET band = ?, hidden = ? WHERE slug = ?')->execute([$band, empty($v['show']) ? 1 : 0, $slug]);
                }
                admin_flash('Destinations saved.');
            }
            redirect('/admin/destinations' . (!empty($_GET['q']) ? '?q=' . urlencode((string) $_GET['q']) : ''));
        }
        $all = locations_all(true);
        $q = strtolower(trim((string) ($_GET['q'] ?? '')));
        if ($q !== '') {
            $all = array_values(array_filter($all, fn ($l) => str_contains(strtolower($l['name']), $q)));
        }
        admin_render('destinations', ['title' => 'Destinations & prices', 'locations' => $all, 'q' => $q]);
        break;

    case '/plans':
        $loc = location_get((string) ($_GET['loc'] ?? ''));
        if (!$loc) {
            not_found();
        }
        if ($method === 'POST') {
            foreach ((array) ($_POST['plan'] ?? []) as $code => $v) {
                $ov = trim((string) ($v['price'] ?? ''));
                db()->prepare('UPDATE plans SET retail_override = ?, hidden = ? WHERE package_code = ?')
                    ->execute([$ov === '' ? null : round((float) $ov, 2), empty($v['show']) ? 1 : 0, $code]);
            }
            admin_flash('Plans saved.');
            redirect('/admin/plans?loc=' . $loc['slug']);
        }
        $st = db()->prepare('SELECT * FROM plans WHERE location_slug = ? ORDER BY gb, days');
        $st->execute([$loc['slug']]);
        admin_render('plans', ['title' => $loc['name'] . ' plans', 'loc' => $loc, 'plans' => array_values(array_filter($st->fetchAll(), fn ($p) => !(int) $p['daily'])), 'unlimited' => location_unlimited($loc)]);
        break;

    case '/pricing':
        if ($method === 'POST') {
            $b = bands();
            foreach ($b as $k => &$band) {
                foreach (STANDARD_SIZES as $size) {
                    $v = $_POST['bands'][$k][$size] ?? null;
                    if ($v !== null && $v !== '') {
                        $band['prices'][$size] = round((float) $v, 2);
                    }
                }
            }
            unset($band);
            setting_set('bands', json_encode($b));
            $u = unlimited_prices();
            foreach ($u as $k => &$row) {
                foreach (UNLIMITED_DAYS as $d) {
                    $v = $_POST['unl'][$k][$d] ?? null;
                    if ($v !== null && $v !== '') {
                        $row[$d] = round(max(0, (float) $v), 2);
                    }
                }
            }
            unset($row);
            setting_set('unlimited_prices', json_encode($u));
            setting_set('usd_to_gbp', (string) max(0.5, min(1.2, (float) ($_POST['usd_to_gbp'] ?? 0.8))));
            admin_flash('Prices saved.');
            redirect('/admin/pricing');
        }
        admin_render('pricing', ['title' => 'Price bands', 'bands' => bands()]);
        break;

    case '/settings':
        if ($method === 'POST') {
            foreach (['site_url', 'support_email', 'whatsapp', 'mail_from', 'stripe_publishable_key'] as $k) {
                setting_set($k, trim((string) ($_POST[$k] ?? '')));
            }
            // Secrets: only replace when a new value is typed.
            foreach (['esim_access_code', 'esim_secret_key', 'stripe_secret_key', 'stripe_webhook_secret'] as $k) {
                $v = trim((string) ($_POST[$k] ?? ''));
                if ($v !== '') {
                    setting_set($k, $v);
                }
            }
            setting_set('demo_mode', !empty($_POST['demo_mode']) ? '1' : '0');
            if (!empty($_POST['new_password'])) {
                if (strlen((string) $_POST['new_password']) < 12) {
                    admin_flash('New password must be at least 12 characters.', 'err');
                    redirect('/admin/settings');
                }
                setting_set('admin_password_hash', password_hash((string) $_POST['new_password'], PASSWORD_DEFAULT));
            }
            $msg = 'Settings saved.';
            if (($_POST['action'] ?? '') === 'test') {
                $bal = esim_call('/balance/query');
                $msg .= esim_ok($bal) ? ' eSIM Access connected: balance $' . number_format(((float) $bal['obj']['balance']) / 10000, 2) . '.' : ' eSIM Access test failed: ' . esim_err($bal);
                $s = stripe_call('GET', '/balance');
                $msg .= isset($s['object']) ? ' Stripe connected (' . (str_starts_with((string) setting('stripe_secret_key'), 'sk_live') ? 'live' : 'test') . ' mode).' : ' Stripe test failed: ' . ($s['error']['message'] ?? 'unknown');
                $w = esim_set_webhook(base_url('webhook/esim'));
                $msg .= esim_ok($w) ? ' eSIM webhook set.' : ' eSIM webhook not set: ' . esim_err($w) . '.';
                // Create the Stripe webhook automatically (once per Stripe mode).
                $mode = str_starts_with((string) setting('stripe_secret_key'), 'sk_live') ? 'live' : 'test';
                if (isset($s['object']) && setting('stripe_webhook_mode', '') !== $mode) {
                    $wh = stripe_call('POST', '/webhook_endpoints', [
                        'url' => base_url('webhook/stripe'),
                        'enabled_events' => ['checkout.session.completed', 'checkout.session.async_payment_succeeded'],
                        'description' => 'Roam365 orders',
                    ]);
                    if (!empty($wh['secret'])) {
                        setting_set('stripe_webhook_secret', $wh['secret']);
                        setting_set('stripe_webhook_mode', $mode);
                        $msg .= ' Stripe webhook created.';
                    } else {
                        $msg .= ' Stripe webhook not created: ' . ($wh['error']['message'] ?? 'unknown');
                    }
                }
            }
            admin_flash($msg);
            redirect('/admin/settings');
        }
        admin_render('settings', ['title' => 'Settings']);
        break;

    default:
        not_found();
}
