<?php
error_reporting(0);
date_default_timezone_set('Asia/Dhaka');

$user = $_GET['user'] ?? '09639224716';
$password = $_GET['pass'] ?? 'Shamsul1';

function getBanglaCallBalance($user, $password) {
    $baseUrl = 'https://amarip.net';
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'
    ]);

    $loginUrls = ['/api/login', '/api/auth/login', '/api/token'];
    $payload = json_encode(['username' => $user, 'password' => $password]);
    $token = '';
    $loginData = [];

    foreach ($loginUrls as $lu) {
        curl_setopt_array($ch, [
            CURLOPT_URL => $baseUrl . $lu,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json']
        ]);
        $res = curl_exec($ch);
        $data = json_decode($res, true);
        if (!empty($data['token'])) {
            $token = $data['token'];
            $loginData = $data;
            break;
        }
    }

    if (empty($token)) {
        return ['ok' => false, 'status' => 'login_failed', 'message' => 'ইউজারনেম বা পাসওয়ার্ড ভুল হয়েছে'];
    }

    curl_setopt_array($ch, [
        CURLOPT_URL => $baseUrl . '/api/clients',
        CURLOPT_POST => false,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Authorization: Bearer ' . $token,
            'Referer: https://amarip.net'
        ]
    ]);
    $clientRes = curl_exec($ch);
    $clientData = json_decode($clientRes, true);

    if (isset($clientData['data'][0]['balance'])) {
        $info = $clientData['data'][0];
        $balance = (float)$info['balance'];
        $currency = $info['currency'] ?? 'BDT';
        return [
            'ok' => true,
            'status' => 'success',
            'provider' => 'Bangla Call',
            'name' => $loginData['user']['name'] ?? ($info['name'] ?? 'User'),
            'user' => $user,
            'is_active' => $info['is_active'] ?? true,
            'balance' => $balance,
            'balance_text' => number_format($balance, 2, '.', ''),
            'currency' => $currency,
            'checked_at' => date('d M Y, h:i:s A')
        ];
    }

    return ['ok' => false, 'status' => 'error', 'message' => 'সার্ভার থেকে ব্যালেন্স লোড করা যায়নি'];
}

$data = getBanglaCallBalance($user, $password);

if (isset($_GET['format'])) {
    if ($_GET['format'] === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($_GET['format'] === 'text') {
        header('Content-Type: text/plain; charset=utf-8');
        echo $data['ok'] ? ($data['balance_text'] . ' ' . $data['currency']) : 'Error';
        exit;
    }
    
if ($_GET['format'] === 'acrobits') {
        header('Content-Type: text/xml; charset=utf-8');
        $bal = $data['ok'] ? number_format((float)$data['balance'], 2) . ' ' . $data['currency'] : '0.00 BDT';
        echo '<?xml version="1.0" encoding="utf-8"?>';
        echo '<response><error>0</error><balanceString>' . htmlspecialchars($bal) . '</balanceString></response>';
        exit;
}
    {
        header('Content-Type: application/xml; charset=utf-8');
        $bal = $data['ok'] ? $data['balance_text'] : '0.00';
        $cur = $data['ok'] ? $data['currency'] : 'BDT';
        echo '<?xml version="1.0" encoding="utf-8"?>';
        echo '<balance><amount>' . $bal . '</amount><currency>' . $cur . '</currency></balance>';
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bangla Call - Live Balance</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body {
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    color: #f8fafc;
}
.card {
    background: #1e293b;
    border: 1px solid #334155;
    border-radius: 20px;
    padding: 28px 24px;
    width: 100%;
    max-width: 360px;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.4);
    text-align: center;
}
.header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
.brand { font-size: 16px; font-weight: 700; color: #38bdf8; letter-spacing: 0.5px; }
.badge {
    font-size: 12px;
    padding: 4px 10px;
    border-radius: 999px;
    font-weight: 600;
    background: <?= ($data['ok'] && $data['is_active']) ? 'rgba(34, 197, 94, 0.2)' : 'rgba(239, 68, 68, 0.2)' ?>;
    color: <?= ($data['ok'] && $data['is_active']) ? '#4ade80' : '#f87171' ?>;
}
.balance-box {
    background: #0f172a;
    border-radius: 16px;
    padding: 22px 15px;
    margin-bottom: 20px;
    border: 1px solid #1e293b;
}
.label { font-size: 13px; color: #94a3b8; margin-bottom: 6px; }
.amount { font-size: 38px; font-weight: 800; color: #ffffff; letter-spacing: -0.5px; }
.currency { font-size: 18px; font-weight: 600; color: #38bdf8; margin-right: 4px; }
.info { text-align: left; font-size: 13px; color: #cbd5e1; margin-bottom: 22px; background: rgba(15, 23, 42, 0.5); padding: 12px 15px; border-radius: 12px; }
.info div { display: flex; justify-content: space-between; margin-bottom: 6px; }
.info div:last-child { margin-bottom: 0; }
.info span:first-child { color: #94a3b8; }
.btn {
    width: 100%;
    background: #0284c7;
    color: white;
    border: none;
    padding: 13px;
    border-radius: 12px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.btn:hover { background: #0369a1; }
.btn:active { transform: scale(0.98); }
.time { font-size: 11px; color: #64748b; margin-top: 14px; }
.error-msg { color: #f87171; font-size: 15px; padding: 15px 0; }
</style>
</head>
<body>
<div class="card">
    <div class="header">
        <div class="brand">📞 Bangla Call</div>
        <div class="badge"><?= ($data['ok'] && $data['is_active']) ? '● Active' : '● Offline' ?></div>
    </div>
    <?php if ($data['ok']): ?>
        <div class="balance-box">
            <div class="label">বর্তমান ব্যালেন্স (Current Balance)</div>
            <div class="amount"><span class="currency"><?= htmlspecialchars($data['currency']) ?></span><?= htmlspecialchars($data['balance_text']) ?></div>
        </div>
        <div class="info">
            <div><span>নাম:</span> <strong><?= htmlspecialchars($data['name']) ?></strong></div>
            <div><span>আইপি নম্বর:</span> <strong><?= htmlspecialchars($data['user']) ?></strong></div>
        </div>
    <?php else: ?>
        <div class="balance-box">
            <div class="error-msg">⚠️ <?= htmlspecialchars($data['message']) ?></div>
        </div>
    <?php endif; ?>
    <button class="btn" onclick="this.innerText='লোড হচ্ছে...'; location.reload();">
        🔄 ব্যালেন্স রিফ্রেশ করুন
    </button>
    <?php if ($data['ok']): ?>
        <div class="time">সর্বশেষ আপডেট: <?= htmlspecialchars($data['checked_at']) ?></div>
    <?php endif; ?>
</div>
</body>
</html>
