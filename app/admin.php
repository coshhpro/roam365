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
            } elseif (in_array($act, ['topup_retry', 'topup_done', 'topup_refund'], true)) {
                $t = topup_by('id', (string) (int) ($_POST['topup'] ?? 0));
                if ($t && (int) $t['order_id'] === (int) $o['id']) {
                    if ($act === 'topup_retry' && $t['status'] === 'failed') {
                        admin_flash(topup_fulfil($t) ? 'Top-up added.' : 'Still failing: ' . (topup_by('id', (string) $t['id'])['last_error'] ?? ''), 'ok');
                    } elseif ($act === 'topup_done' && $t['status'] === 'failed') {
                        topup_update((int) $t['id'], ['status' => 'done', 'last_error' => null]);
                        log_event((int) $o['id'], 'topup_done', 'Marked as added by admin: ' . $t['name']);
                        admin_flash('Top-up marked as added.');
                    } elseif ($act === 'topup_refund' && $t['stripe_payment_intent'] && in_array($t['status'], ['failed', 'done'], true)) {
                        $r = stripe_refund((string) $t['stripe_payment_intent']);
                        if (!empty($r['id'])) {
                            topup_update((int) $t['id'], ['status' => 'refunded']);
                            log_event((int) $o['id'], 'refund', 'Top-up ' . $t['ref'] . ' refunded ' . money($t['amount_pence'] / 100));
                            admin_flash('Top-up refunded.');
                        } else {
                            admin_flash('Stripe refund failed: ' . ($r['error']['message'] ?? 'unknown'), 'err');
                        }
                    }
                }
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
        $tp = db()->prepare('SELECT * FROM topups WHERE order_id = ? ORDER BY id DESC');
        $tp->execute([$o['id']]);
        admin_render('order', ['title' => 'Order ' . $o['ref'], 'o' => $o, 'events' => $ev->fetchAll(), 'usage' => $usage, 'topups' => $tp->fetchAll()]);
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
            foreach (['site_url', 'support_email', 'whatsapp', 'mail_from', 'stripe_publishable_key', 'app_store_url'] as $k) {
                setting_set($k, trim((string) ($_POST[$k] ?? '')));
            }
            // Secrets: only replace when a new value is typed.
            foreach (['esim_access_code', 'esim_secret_key', 'stripe_secret_key', 'stripe_webhook_secret', 'smtp_password'] as $k) {
                $v = trim((string) ($_POST[$k] ?? ''));
                if ($v !== '') {
                    setting_set($k, $v);
                }
            }
            setting_set('demo_mode', !empty($_POST['demo_mode']) ? '1' : '0');
            setting_set('hide_paypal', !empty($_POST['hide_paypal']) ? '1' : '0');
            setting_set('hide_klarna', !empty($_POST['hide_klarna']) ? '1' : '0');
            setting_set('vat_registered', !empty($_POST['vat_registered']) ? '1' : '0');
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

    case '/mail-test':
        // Sends a sample customer email to a deliverability checker (mail-tester.com or port25 only).
        $to = trim((string) ($_GET['to'] ?? ''));
        if (!preg_match('/^[a-z0-9._+-]+@(srv1\.mail-tester\.com|verifier\.port25\.com)$/i', $to)) {
            exit('Only mail-tester.com or port25 verifier addresses are allowed.');
        }
        $o = db()->query("SELECT * FROM orders WHERE status = 'ready' ORDER BY id DESC LIMIT 1")->fetch();
        if ($o) {
            $o['email'] = $to;
            $ok = mail_esim_ready($o);
        } else {
            $ok = mail_send($to, 'Your Roam365 sign-in code', mail_layout('Your sign-in code', '<p>Test</p>'));
        }
        exit($ok ? 'Sent to ' . e($to) : 'Send failed');

    case '/topup-check':
        // Read-only: asks eSIM Access which plans and sold eSIMs can be topped up. Nothing is bought.
        header('Content-Type: application/json');
        $out = ['plans_flagged_topup' => (int) db()->query('SELECT COUNT(*) FROM plans WHERE topup = 1')->fetchColumn(),
                'plans_total' => (int) db()->query('SELECT COUNT(*) FROM plans')->fetchColumn()];
        $pk = esim_packages();
        if (is_array($pk)) {
            $t = [];
            foreach ($pk as $p) {
                $k = ((int) ($p['dataType'] ?? 1) === 2 ? 'daypass' : 'data') . '_type' . ($p['supportTopUpType'] ?? 'none');
                $t[$k] = ($t[$k] ?? 0) + 1;
            }
            $out['wholesale_packages_by_topup_type'] = $t;
        }
        $rows = db()->query("SELECT ref, plan_name, iccid, esim_tran_no FROM orders WHERE iccid IS NOT NULL AND iccid != '' ORDER BY id DESC LIMIT 3")->fetchAll();
        foreach ($rows as $r) {
            $res = esim_call('/package/list', ['locationCode' => '', 'type' => 'TOPUP', 'slug' => '', 'packageCode' => '', 'iccid' => $r['iccid']]);
            $list = array_map(fn($p) => ($p['name'] ?? '') . ' | $' . round(($p['price'] ?? 0) / 10000, 2) . ' | ' . ($p['slug'] ?? ''), $res['obj']['packageList'] ?? []);
            $out['sold_esims'][] = ['ref' => $r['ref'], 'plan' => $r['plan_name'], 'ok' => esim_ok($res), 'error' => esim_ok($res) ? null : esim_err($res),
                'topups_available' => count($list), 'examples' => array_slice($list, 0, 6)];
        }
        echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;

    case '/backup':
        $files = glob(STORAGE_DIR . '/backups/roam365-*.sqlite') ?: [];
        rsort($files);
        if (!$files) {
            admin_flash('No backup yet. The first one is made by the next background run (within 5 minutes).', 'err');
            redirect('/admin/settings');
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($files[0]) . '"');
        header('Content-Length: ' . filesize($files[0]));
        readfile($files[0]);
        exit;

    case '/codes':
        if ($method === 'POST') {
            $act = (string) ($_POST['act'] ?? '');
            $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
            if ($act === 'create') {
                if (!preg_match('/^[A-Z0-9-]{3,30}$/', $code)) {
                    admin_flash('Codes are 3-30 letters, numbers or dashes.', 'err');
                } else {
                    $kind = ($_POST['kind'] ?? '') === 'percent' ? 'percent' : 'costplus';
                    $val = max(0, min(90, (float) ($_POST['value'] ?? 15)));
                    $max = (int) ($_POST['max_uses'] ?? 0);
                    try {
                        db()->prepare('INSERT INTO promo_codes(code, kind, value, max_uses, note, created_at) VALUES(?,?,?,?,?,?)')
                            ->execute([$code, $kind, $val, $max > 0 ? $max : null, trim((string) ($_POST['note'] ?? '')), now()]);
                        admin_flash("Code $code created. Share: " . base_url('?code=' . $code));
                    } catch (PDOException $ex) {
                        admin_flash('That code already exists.', 'err');
                    }
                }
            } elseif (in_array($act, ['on', 'off'], true)) {
                db()->prepare('UPDATE promo_codes SET active = ? WHERE code = ?')->execute([$act === 'on' ? 1 : 0, $code]);
                admin_flash("Code $code " . ($act === 'on' ? 'switched on.' : 'switched off.'));
            }
            redirect('/admin/codes');
        }
        $codes = db()->query("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.promo_code = c.code AND o.status IN ('paid','ordering','ready','failed')) AS sold,
            (SELECT COALESCE(SUM(amount_pence),0) FROM orders o WHERE o.promo_code = c.code AND o.status IN ('paid','ordering','ready','failed')) AS revenue FROM promo_codes c ORDER BY created_at DESC")->fetchAll();
        admin_render('codes', ['title' => 'Discount codes', 'codes' => $codes]);
        break;

    case '/affiliates':
        if ($method === 'POST') {
            $a = aff_get('id', (string) (int) ($_POST['id'] ?? 0));
            $act = (string) ($_POST['act'] ?? '');
            if ($a) {
                if ($act === 'approve') {
                    db()->prepare("UPDATE affiliates SET status = 'active', approved_at = COALESCE(approved_at, ?) WHERE id = ?")->execute([now(), $a['id']]);
                    $sent = mail_aff_approved(aff_get('id', (string) $a['id']));
                    admin_flash($a['name'] . ' approved.' . ($sent ? ' Welcome email sent.' : ' Welcome email could not be sent: copy their dashboard link below.'));
                } elseif (in_array($act, ['pause', 'reject'], true)) {
                    db()->prepare('UPDATE affiliates SET status = ? WHERE id = ?')->execute([$act === 'pause' ? 'paused' : 'rejected', $a['id']]);
                    admin_flash($a['name'] . ($act === 'pause' ? ' paused.' : ' rejected.'));
                } elseif ($act === 'payout') {
                    $amt = round((float) ($_POST['amount'] ?? 0), 2);
                    if ($amt > 0) {
                        db()->prepare('INSERT INTO aff_payouts(affiliate_id, amount_pence, note, paid_at) VALUES(?,?,?,?)')
                            ->execute([$a['id'], (int) round($amt * 100), trim((string) ($_POST['note'] ?? '')), now()]);
                        admin_flash('Payout of ' . money($amt) . ' to ' . $a['name'] . ' recorded.');
                    }
                } elseif ($act === 'code') {
                    $code = strtolower(trim((string) ($_POST['code'] ?? '')));
                    if (preg_match('/^[a-z0-9-]{3,30}$/', $code) && !aff_get('code', $code)) {
                        db()->prepare('UPDATE affiliates SET code = ? WHERE id = ?')->execute([$code, $a['id']]);
                        admin_flash('Link code changed to ' . $code . '.');
                    } else {
                        admin_flash('That code is taken or invalid (3-30 letters, numbers or dashes).', 'err');
                    }
                }
            }
            redirect('/admin/affiliates');
        }
        $rows = db()->query("SELECT * FROM affiliates ORDER BY CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END, created_at DESC")->fetchAll();
        foreach ($rows as &$r) {
            $r['stmt'] = aff_statement($r);
            $r['clicks'] = aff_clicks((int) $r['id'], date('Y-m'));
        }
        unset($r);
        admin_render('affiliates', ['title' => 'Affiliates', 'rows' => $rows]);
        break;

    default:
        not_found();
}
