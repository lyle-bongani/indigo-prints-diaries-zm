<?php
declare(strict_types=1);

$rootDir = dirname(__DIR__);
require_once $rootDir . '/lib/tog_sync.php';
require_once $rootDir . '/lib/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function enquiry_reply(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    enquiry_reply(['ok' => false, 'error' => 'Method not allowed. Use POST.'], 405);
}

$rawBody = file_get_contents('php://input');
$input = json_decode(is_string($rawBody) ? $rawBody : '', true);
if (!is_array($input)) {
    enquiry_reply(['ok' => false, 'error' => 'Invalid JSON request body.'], 400);
}

// Honeypot check
if (trim((string) ($input['website'] ?? '')) !== '') {
    enquiry_reply(['ok' => false, 'error' => 'Invalid submission.'], 400);
}

$email = trim((string) ($input['email'] ?? ''));
$name = trim((string) ($input['name'] ?? ''));
$phone = trim((string) ($input['phone'] ?? ''));
$message = trim((string) ($input['message'] ?? 'Requesting 2027 Corporate Diaries quote schedule & branding lead times.'));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    enquiry_reply(['ok' => false, 'error' => 'Please enter a valid work email address.'], 422);
}

$env = load_env($rootDir . DIRECTORY_SEPARATOR . '.env');
$storageDir = $rootDir . DIRECTORY_SEPARATOR . 'storage';
$siteMarket = strtoupper(env_str($env, 'SITE_MARKET', 'ZW'));
$brandName = env_str($env, 'BRAND_NAME', 'Indigo Prints');
$currencyCode = strtoupper(env_str($env, 'CURRENCY_CODE', 'USD'));
$orderEmail = env_str($env, 'ORDER_EMAIL', env_str($env, 'BRAND_EMAIL', 'spemediaapps@gmail.com'));
$orderWhatsapp = preg_replace('/\D/', '', env_str($env, 'ORDER_WHATSAPP', env_str($env, 'BRAND_WHATSAPP', '263776260360')));
$orderWhatsappDisplay = env_str($env, 'ORDER_WHATSAPP_DISPLAY', '+263 77 626 0360');

$enquiryRef = sprintf('ENQ-%s-%s-%s', $siteMarket, gmdate('Ymd'), strtoupper(bin2hex(random_bytes(2))));
$record = [
    'enquiry_ref' => $enquiryRef,
    'site_market' => $siteMarket,
    'brand_name' => $brandName,
    'currency_code' => $currencyCode,
    'created_at' => gmdate('c'),
    'email' => $email,
    'name' => $name,
    'phone' => $phone,
    'message' => $message,
];

$enqPath = $storageDir . DIRECTORY_SEPARATOR . 'enquiries.json';
$lockPath = $storageDir . DIRECTORY_SEPARATOR . 'enquiries.lock';
$lock = fopen($lockPath, 'c+');
if ($lock === false || !flock($lock, LOCK_EX)) {
    enquiry_reply(['ok' => false, 'error' => 'Unable to lock enquiry storage.'], 500);
}
try {
    $existing = tog_read_json_file($enqPath);
    if (!is_array($existing)) {
        $existing = [];
    }
    $existing[] = $record;
    tog_write_json_atomic($enqPath, $existing);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}

$h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$textBody = implode("\n", [
    "New Corporate Quote Enquiry: {$enquiryRef}",
    "Brand: {$brandName} ({$currencyCode})",
    "Email: {$email}",
    "Name: " . ($name !== '' ? $name : 'Not provided'),
    "Phone: " . ($phone !== '' ? $phone : 'Not provided'),
    "Message: {$message}",
]);

$htmlBody = '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;color:#18181b;line-height:1.5;">'
    . '<div style="max-width:560px;margin:0 auto;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;">'
    . '<div style="background:#55007f;color:#ffffff;padding:18px 22px;">'
    . '<h2 style="margin:0;font-size:18px;">' . $h($brandName) . ' — Enquiry ' . $h($enquiryRef) . '</h2></div>'
    . '<div style="padding:18px 22px;">'
    . '<p><strong>Email:</strong> ' . $h($email) . '<br>'
    . '<strong>Name:</strong> ' . $h($name !== '' ? $name : 'Not provided') . '<br>'
    . '<strong>Phone:</strong> ' . $h($phone !== '' ? $phone : 'Not provided') . '<br>'
    . '<strong>Currency:</strong> ' . $h($currencyCode) . '</p>'
    . '<p><strong>Message:</strong><br>' . $h($message) . '</p>'
    . '</div></div></body></html>';

$mailRes = send_site_email(
    $rootDir,
    $orderEmail,
    "[{$brandName}] Quote Request {$enquiryRef}",
    $htmlBody,
    $textBody,
    $email
);

$whatsappUrl = "https://wa.me/{$orderWhatsapp}?text=" . rawurlencode(
    "Hello {$brandName}, I submitted quote enquiry {$enquiryRef} ({$email}) for 2027 Corporate Diaries ({$currencyCode})."
);

enquiry_reply([
    'ok' => true,
    'enquiry_ref' => $enquiryRef,
    'email_status' => $mailRes['transport'],
    'order_email' => $orderEmail,
    'whatsapp_url' => $whatsappUrl,
    'whatsapp_display' => $orderWhatsappDisplay,
    'message' => "Enquiry {$enquiryRef} received and sent to {$orderEmail}.",
]);
