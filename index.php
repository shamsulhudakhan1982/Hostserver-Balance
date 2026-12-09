<?php
header('Content-Type: text/plain; charset=utf-8');

// URL থেকে user এবং pass প্যারামিটার নেওয়া হবে
$user = $_GET['09639224716'] ?? '';
$pass = $_GET['Shamsul1'] ?? '';

if (empty($user) || empty($pass)) {
    echo "0.00 BDT";
    exit;
}

// আপনার সঠিক VSM VoIP Panel লিংক
$base_url = "https://registercamp.com";
$cookie_file = sys_get_temp_dir() . '/cookie_' . md5($user) . '.txt';

$ch = curl_init();

// ১. প্রথমে লগইন পেজ থেকে সেশন কুকি ও প্রয়োজনীয় টোকেন নেওয়া
curl_setopt($ch, CURLOPT_URL, $base_url);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie_file);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie_file);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
$login_page = curl_exec($ch);

$post_fields = [
    'username' => $user,
    'password' => $pass
];

// যদি পেজে কোনো লুকানো CSRF টোকেন থাকে তা যুক্ত করা
if (preg_match('/<input[^>]+name=["\'](_token|csrf_token|token)["\'][^>]+value=["\']([^"\']+)["\']/i', $login_page, $token_match)) {
    $post_fields[$token_match[1]] = $token_match[2];
}

// ২. ইউজারনেম ও পাসওয়ার্ড দিয়ে লগইন রিকোয়েস্ট পাঠানো
curl_setopt($ch, CURLOPT_URL, $base_url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_fields));
$response = curl_exec($ch);

curl_close($ch);
@unlink($cookie_file);

// ৩. ড্যাশবোর্ড থেকে ব্যালেন্সের সংখ্যা খুঁজে বের করা
$clean_text = strip_tags($response);
if (preg_match('/(?:Balance|Credit|Amount)[^0-9\-]*([\-0-9]+(?:\.[0-9]+)?)/i', $clean_text, $matches)) {
    echo $matches[1] . " BDT";
} else {
    echo "0.00 BDT";
}
?>
