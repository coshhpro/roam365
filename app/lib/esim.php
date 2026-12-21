<?php
declare(strict_types=1);

/**
 * eSIM Access API client.
 * Base: https://api.esimaccess.com/api/v1/open – every call is a POST with JSON.
 * Headers: RT-AccessCode, RT-Timestamp (ms), RT-RequestID (uuid), RT-Signature.
 * Signature = lowercase hex HMAC-SHA256 of (timestamp . requestId . accessCode . body),
 * keyed with the Secret Key (falls back to the access code if no secret is set).
 * Prices from the API are in 1/10,000 USD.
 */
const ESIM_BASE = 'https://api.esimaccess.com/api/v1/open';

function esim_call(string $path, array $payload = []): array
{
    $code = (string) setting('esim_access_code', '');
    $secret = (string) setting('esim_secret_key', '');
    if ($code === '') {
        return ['success' => false, 'errorMsg' => 'eSIM Access is not connected yet (add your keys in Admin › Settings).'];
    }
    $body = $payload ? json_encode($payload, JSON_UNESCAPED_SLASHES) : '{}';
    $ts = (string) (int) round(microtime(true) * 1000);
    $rid = str_replace('-', '', uuid4());
    $sig = strtolower(hash_hmac('sha256', $ts . $rid . $code . $body, $secret !== '' ? $secret : $code));
    $res = http_json('POST', ESIM_BASE . $path, [
        'Content-Type: application/json',
        'RT-AccessCode: ' . $code,
        'RT-Timestamp: ' . $ts,
        'RT-RequestID: ' . $rid,
        'RT-Signature: ' . $sig,
    ], $body, 45);
    if (!isset($res['success'])) {
        $res['success'] = false;
        $res['errorMsg'] = $res['_error'] ?? ('HTTP ' . ($res['_http'] ?? 0));
    }
    return $res;
}

function esim_ok(array $res): bool
{
    return !empty($res['success']) && ($res['success'] === true || $res['success'] === 'true');
}

function esim_err(array $res): string
{
    return trim(($res['errorCode'] ?? '') . ' ' . ($res['errorMsg'] ?? $res['_error'] ?? 'Unknown error'));
}

function esim_balance_usd(): ?float
{
    if (setting('esim_access_code', '') === '') {
        return null;
    }
    $r = esim_call('/balance/query');
    return esim_ok($r) ? ((float) ($r['obj']['balance'] ?? 0)) / 10000 : null;
}

/** Returns the full package list (array of packages) or an error string. */
function esim_packages(): array|string
{
    $r = esim_call('/package/list', ['locationCode' => '', 'type' => '', 'slug' => '', 'packageCode' => '', 'iccid' => '']);
    if (!esim_ok($r)) {
        return esim_err($r);
    }
    $list = $r['obj']['packageList'] ?? [];
    // Day-pass (unlimited) plans are listed separately with dataType 2.
    $d = esim_call('/package/list', ['locationCode' => '', 'type' => '', 'slug' => '', 'packageCode' => '', 'iccid' => '', 'dataType' => 2]);
    if (esim_ok($d)) {
        $codes = array_column($list, 'packageCode');
        foreach ($d['obj']['packageList'] ?? [] as $p) {
            if (!in_array($p['packageCode'] ?? '', $codes, true)) {
                $p['dataType'] = 2;
                $list[] = $p;
            }
        }
    }
    return $list;
}

/** $days > 0 orders a day pass for that many days (cost = daily price x days). */
function esim_order(string $transactionId, string $packageCode, int $priceUnits, int $days = 0): array
{
    $item = ['packageCode' => $packageCode, 'count' => 1, 'price' => $priceUnits];
    if ($days > 0) {
        $item['periodNum'] = $days;
    }
    return esim_call('/esim/order', [
        'transactionId' => $transactionId,
        'amount' => $priceUnits * max(1, $days),
        'packageInfoList' => [$item],
    ]);
}

function esim_query_order(string $orderNo): array
{
    return esim_call('/esim/query', ['orderNo' => $orderNo, 'iccid' => '', 'pager' => ['pageNum' => 1, 'pageSize' => 20]]);
}

function esim_cancel(string $esimTranNo): array
{
    return esim_call('/esim/cancel', ['esimTranNo' => $esimTranNo]);
}

function esim_usage(string $esimTranNo): array
{
    return esim_call('/esim/usage/query', ['esimTranNoList' => [$esimTranNo]]);
}

function esim_set_webhook(string $url): array
{
    return esim_call('/webhook/save', ['webhook' => $url]);
}
