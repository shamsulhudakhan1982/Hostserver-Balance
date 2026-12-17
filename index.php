<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// ── এখানে সরাসরি আপনার ইউজারনেম ও পাসওয়ার্ড বসান ──
$fallbackUser = '09639224716';
$fallbackPass = 'Shamsul1';
// ──────────────────────────────────────────────

$username = isset($_GET['username']) ? trim($_GET['username']) : $fallbackUser;
$format   = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : 'json';

$loginUrl     = 'https://sip.registercamp.com/';
$cpLoginUrl   = 'https://sip.registercamp.com/cp/login.php';
$dashboardUrl = 'https://sip.registercamp.com/cp/icc/';

$envUser    = trim((string) getenv('VOIP_USER'));
$envPass    = trim((string) getenv('VOIP_PASS'));
$voipCookie = trim((string) getenv('VOIP_COOKIE'));

$voipUser = $envUser !== '' ? $envUser : trim($fallbackUser);
$voipPass = $envPass !== '' ? $envPass : trim($fallbackPass);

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

function extract_login_payload(?string $html, string $user, string $pass): array {
    $payload = [];
    $detectedNames = [];

    if ($html && preg_match_all('/<input\b[^>]*>/i', $html, $matches)) {
        foreach ($matches[0] as $tag) {
            if (!preg_match('/\bname\s*=\s*["\']([^"\']+)["\']/i', $tag, $nm)) {
                continue;
            }
            $name = trim($nm[1]);
            if ($name === '') {
                continue;
            }
            $detectedNames[] = $name;

            $type = 'text';
            if (preg_match('/\btype\s*=\s*["\']([^"\']+)["\']/i', $tag, $tm)) {
                $type = strtolower(trim($tm[1]));
            }

            $val = '';
            if (preg_match('/\bvalue\s*=\s*["\']([^"\']*)["\']/i', $tag, $vm)) {
                $val = $vm[1];
            }

            if ($type === 'hidden') {
                $payload[$name] = $val;
            } elseif ($type === 'password') {
                $payload[$name] = $pass;
            } elseif (preg_match('/user|login|email|phone|mobile|^u$/i', $name)) {
                $payload[$name] = $user;
            } elseif (preg_match('/pass|^p$/i', $name)) {
                $payload[$name] = $pass;
            }
        }
    }

    if (empty($payload)) {
        $payload = ['u' => $user, 'p' => $pass];
    }

    return [$payload, array_values(array_unique($detectedNames))];
}

function fetch_url(string $url, ?string $postData = null, ?string $cookie = null, ?string $cookieJar = null, ?string $referer = null): array {
    $ch = curl_init($url);
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
    ];
    if ($postData !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($cookie) {
        $headers[] = 'Cookie: ' . $cookie;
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
    ]);

    if ($cookieJar) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }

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

if ($voipCookie === '' && ($voipUser === '' || $voipPass === '' || $voipUser === 'YOUR_VOIP_USER')) {
    send_err('Login Not Configured (set credentials in index.php or env)', 500, $format);
}

$cookieJar = tempnam(sys_get_temp_dir(), 'voip_jar_');
$lastCode  = 0;
$lastUrl   = '';
$lastTitle = '';
$detectedFields = [];

if ($voipCookie !== '') {
    [$dashHtml, $code, $err, $eff] = fetch_url($dashboardUrl, null, $voipCookie, null, $dashboardUrl);
    $lastCode = $code;
    $lastUrl  = $eff;
    if ($dashHtml && preg_match('/<title[^>]*>(.*?)<\/title>/is', $dashHtml, $tm)) {
        $lastTitle = trim(preg_replace('/\s+/', ' ', strip_tags($tm[1])));
    }
    if ($err) {
        if ($cookieJar && file_exists($cookieJar)) @unlink($cookieJar);
        send_err('cURL error: ' . $err, 502, $format);
    }
    $bal = parse_balance($dashHtml);
    if ($bal !== null) {
        if ($cookieJar && file_exists($cookieJar)) @unlink($cookieJar);
        send_ok($bal, $username, $format);
    }
}

if ($voipUser !== '' && $voipPass !== '') {
    [$loginHtml] = fetch_url($cpLoginUrl, null, null, $cookieJar, $loginUrl);
    [$loginPayload, $detectedFields] = extract_login_payload($loginHtml, $voipUser, $voipPass);
    $postFields = http_build_query($loginPayload);

    fetch_url($cpLoginUrl, $postFields, null, $cookieJar, $cpLoginUrl);
    [$dashHtml, $code, $err, $eff] = fetch_url($dashboardUrl, null, null, $cookieJar, $cpLoginUrl);
    $lastCode = $code;
    $lastUrl  = $eff;
    if ($dashHtml && preg_match('/<title[^>]*>(.*?)<\/title>/is', $dashHtml, $tm)) {
        $lastTitle = trim(preg_replace('/\s+/', ' ', strip_tags($tm[1])));
    }

    if ($cookieJar && file_exists($cookieJar)) {
        @unlink($cookieJar);
    }

    if ($err) {
        send_err('cURL error: ' . $err, 502, $format);
    }

    $bal = parse_balance($dashHtml);
    if ($bal !== null) {
        send_ok($bal, $username, $format);
    }
}

if ($cookieJar && file_exists($cookieJar)) {
    @unlink($cookieJar);
}

send_err('Session expired or balance not found', 502, $format, [
    'http_code'    => $lastCode,
    'final_url'    => $lastUrl,
    'page_title'   => $lastTitle,
    'login_fields' => $detectedFields,
]);
