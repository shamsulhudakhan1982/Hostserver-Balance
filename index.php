<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// নিচের দুই লাইনে আপনার আসল ইউজারনেম ও পাসওয়ার্ড লিখুন
$voipUser = '09639224716';
$voipPass = 'FeDzqXD$1250';

$username = isset($_GET['username']) ? trim($_GET['username']) : $voipUser;
$format   = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : 'json';

$loginUrl     = 'https://sip.registercamp.com/';
$cpLoginUrl   = 'https://sip.registercamp.com/cp/login.php';
$dashboardUrl = 'https://sip.registercamp.com/cp/icc/';

function send_err(string $msg, int $code = 502, string $format = 'json', array $debug = []): void {
    http_response_code($code);
    if ($format === 'xml') {
        header('Content-Type: application/xml; charset=utf-8');
        $safe = htmlspecialchars($msg, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<response>\n  <error>1</error>\n  <balanceString>{$safe}</balanceString>\n</response>";
        exit;
    }
    $payload = ['ok' => false, 'error' => $msg];
    if (!empty($debug)) {
        $payload['debug'] = $debug;
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function send_ok(float $balance, string $username, string $format = 'json'): void {
    if ($format === 'xml') {
        header('Content-Type: application/xml; charset=utf-8');
        $safe = htmlspecialchars(number_format($balance, 2, '.', ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<response>\n  <error>0</error>\n  <balanceString>{$safe}</balanceString>\n</response>";
        exit;
    }
    echo json_encode([
        'ok'       => true,
        'username' => $username,
        'balance'  => $balance,
        'currency' => 'BDT'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function parse_balance(?string $html): ?float {
    if (!$html) {
        return null;
    }
    if (preg_match('/Client\s*Balance\s*<\/div>\s*<div[^>]*>\s*([0-9]+(?:\.[0-9]+)?)\s*(?:BDT|৳)?/is', $html, $m)) {
        return (float) $m[1];
    }
    if (preg_match('/Client\s*Balance.*?([0-9]+(?:\.[0-9]+)?)\s*(?:BDT|৳)/is', $html, $m)) {
        return (float) $m[1];
    }
    $text = preg_replace('/\s+/', ' ', strip_tags($html));
    if (preg_match('/Client\s*Balance\s*(?:is|:|-)?\s*([0-9]+(?:\.[0-9]+)?)\s*(?:BDT|৳)?/i', $text, $m)) {
        return (float) $m[1];
    }
    return null;
}

function fetch_url(string $url, ?string $postData, string $cookieJar, ?string $referer): array {
    $ch = curl_init($url);
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
    ];
    if ($postData !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($referer) {
        $headers[] = 'Referer: ' . $referer;
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 6,
        CURLOPT_ENCODING       => '',
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
    ]);

    if ($postData !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    }

    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $eff  = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return [$body === false ? null : (string) $body, $code, $err, $eff];
}

if ($voipUser === '' || $voipPass === '' || $voipUser === 'YOUR_VOIP_USER') {
    send_err('Please set your username and password in index.php', 500, $format);
}

$cookieJar = tempnam(sys_get_temp_dir(), 'voip_jar_');

fetch_url($cpLoginUrl, null, $cookieJar, $loginUrl);
$postFields = http_build_query([
    'u'        => $voipUser,
    'p'        => $voipPass,
    'remember' => '1',
]);
[$loginResHtml, $loginCode, $loginErr, $loginEff] = fetch_url($cpLoginUrl, $postFields, $cookieJar, $cpLoginUrl);
[$dashHtml, $code, $err, $eff] = fetch_url($dashboardUrl, null, $cookieJar, $loginEff ?: $cpLoginUrl);

if ($cookieJar && file_exists($cookieJar)) {
    @unlink($cookieJar);
}

if ($err || $loginErr) {
    send_err('cURL error: ' . ($err ?: $loginErr), 502, $format);
}

$bal = parse_balance($dashHtml) ?? parse_balance($loginResHtml);
if ($bal !== null) {
    send_ok($bal, $username, $format);
}

$title = '';
if ($dashHtml && preg_match('/<title[^>]*>(.*?)<\/title>/is', $dashHtml, $tm)) {
    $title = trim(preg_replace('/\s+/', ' ', strip_tags($tm[1])));
}

$alertMsg = '';
if ($loginResHtml && preg_match('/(?:alert|error|invalid|wrong|incorrect)[^<]{0,120}/i', strip_tags($loginResHtml), $am)) {
    $alertMsg = trim(preg_replace('/\s+/', ' ', $am[0]));
}

send_err('Login did not reach dashboard', 502, $format, [
    'http_code'   => $code,
    'login_code'  => $loginCode,
    'final_url'   => $eff,
    'page_title'  => $title,
    'login_hint'  => $alertMsg,
]);
