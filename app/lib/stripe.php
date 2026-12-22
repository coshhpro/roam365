<?php
declare(strict_types=1);

/** Minimal Stripe client (Checkout Sessions, refunds, webhook verification). */
function stripe_call(string $method, string $path, array $params = []): array
{
    $key = (string) setting('stripe_secret_key', '');
    if ($key === '') {
        return ['error' => ['message' => 'Stripe is not connected yet (add your keys in Admin › Settings).']];
    }
    $url = 'https://api.stripe.com/v1' . $path;
    $body = null;
    if ($method === 'GET' && $params) {
        $url .= '?' . http_build_query($params);
    } elseif ($params) {
        $body = http_build_query($params);
    }
    return http_json($method, $url, [
        'Authorization: Bearer ' . $key,
        'Content-Type: application/x-www-form-urlencoded',
        'Stripe-Version: 2024-06-20',
    ], $body);
}

function stripe_checkout(array $order, string $email, bool $app = false): array
{
    return stripe_call('POST', '/checkout/sessions', [
        'mode' => 'payment',
        'customer_email' => $email ?: null,
        'client_reference_id' => $order['token'],
        'success_url' => $app ? base_url('app/return?to=' . rawurlencode('order/' . $order['token'])) : base_url('order/' . $order['token'] . '?paid=1'),
        'cancel_url' => $app ? base_url('app/return?to=cancelled') : base_url('esim/' . ($order['location_slug'] ?? '') . '?cancelled=1'),
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'gbp',
                'unit_amount' => (int) $order['amount_pence'],
                'product_data' => [
                    'name' => $order['plan_name'] . ' eSIM',
                    'description' => 'Instant delivery by email. Data only.',
                ],
            ],
        ]],
        'metadata' => ['order_token' => $order['token'], 'order_ref' => $order['ref']],
        'payment_intent_data' => [
            'description' => 'Roam365 ' . $order['ref'] . ' – ' . $order['plan_name'],
            'metadata' => ['order_token' => $order['token'], 'order_ref' => $order['ref']],
        ],
        'allow_promotion_codes' => 'true',
    ]);
}

function stripe_checkout_topup(array $t, array $o, bool $app = false): array
{
    return stripe_call('POST', '/checkout/sessions', [
        'mode' => 'payment',
        'customer_email' => $o['email'] ?: null,
        'client_reference_id' => 'topup:' . $t['token'],
        'success_url' => $app ? base_url('app/return?to=' . rawurlencode('topup/' . $t['token'])) : base_url('account/esim/' . $o['token'] . '?topup=' . $t['token']),
        'cancel_url' => $app ? base_url('app/return?to=cancelled') : base_url('account/esim/' . $o['token'] . '?cancelled=1'),
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'gbp',
                'unit_amount' => (int) $t['amount_pence'],
                'product_data' => [
                    'name' => 'Top-up: ' . $t['name'],
                    'description' => 'Added to your ' . $o['plan_name'] . ' eSIM. Nothing new to install.',
                ],
            ],
        ]],
        'metadata' => ['topup_token' => $t['token'], 'order_ref' => $t['ref']],
        'payment_intent_data' => [
            'description' => 'Roam365 ' . $t['ref'] . ' – top-up ' . $t['name'],
            'metadata' => ['topup_token' => $t['token'], 'order_ref' => $t['ref']],
        ],
    ]);
}

/** PaymentIntent for the app's native payment sheet (cards and Apple Pay). */
function stripe_payment_intent(int $amountPence, string $email, string $description, array $metadata): array
{
    return stripe_call('POST', '/payment_intents', [
        'amount' => $amountPence,
        'currency' => 'gbp',
        'payment_method_types' => ['card'],
        'receipt_email' => $email ?: null,
        'description' => $description,
        'metadata' => $metadata,
    ]);
}

function stripe_refund(string $paymentIntent, ?int $amountPence = null): array
{
    $p = ['payment_intent' => $paymentIntent];
    if ($amountPence) {
        $p['amount'] = $amountPence;
    }
    return stripe_call('POST', '/refunds', $p);
}

/** Verify the Stripe-Signature header; returns the decoded event or null. */
function stripe_verify(string $payload, string $header, int $tolerance = 300): ?array
{
    $secret = (string) setting('stripe_webhook_secret', '');
    if ($secret === '' || $header === '') {
        return null;
    }
    $t = null;
    $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') {
            $t = (int) $v;
        } elseif ($k === 'v1') {
            $sigs[] = $v;
        }
    }
    if (!$t || !$sigs || abs(time() - $t) > $tolerance) {
        return null;
    }
    $expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
    foreach ($sigs as $s) {
        if (hash_equals($expected, $s)) {
            $ev = json_decode($payload, true);
            return is_array($ev) ? $ev : null;
        }
    }
    return null;
}
