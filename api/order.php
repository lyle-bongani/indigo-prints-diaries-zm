<?php
declare(strict_types=1);

$rootDir = dirname(__DIR__);
require_once $rootDir . '/lib/tog_sync.php';
require_once $rootDir . '/lib/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function order_reply(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    order_reply(['ok' => false, 'error' => 'Method not allowed. Use POST.'], 405);
}

$rawBody = file_get_contents('php://input');
$input = json_decode(is_string($rawBody) ? $rawBody : '', true);
if (!is_array($input)) {
    order_reply(['ok' => false, 'error' => 'Invalid JSON request body.'], 400);
}

// Honeypot anti-spam check
if (trim((string) ($input['website'] ?? '')) !== '') {
    order_reply(['ok' => false, 'error' => 'Invalid submission.'], 400);
}

$customerName = trim((string) ($input['customer_name'] ?? ''));
$customerEmail = trim((string) ($input['customer_email'] ?? ''));
$customerPhone = trim((string) ($input['customer_phone'] ?? ''));
$companyName = trim((string) ($input['company_name'] ?? ''));
$brandingMethod = trim((string) ($input['branding_method'] ?? 'Not specified'));
$deliveryAddress = trim((string) ($input['delivery_address'] ?? ''));
$notes = trim((string) ($input['notes'] ?? ''));
$rawItems = $input['items'] ?? [];

if ($customerName === '' || $customerPhone === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
    order_reply(['ok' => false, 'error' => 'Please provide your name, a valid email address, and phone number.'], 422);
}

if (!is_array($rawItems) || count($rawItems) === 0) {
    order_reply(['ok' => false, 'error' => 'Please add at least one diary to your order.'], 422);
}

$env = load_env($rootDir . DIRECTORY_SEPARATOR . '.env');
$storageDir = $rootDir . DIRECTORY_SEPARATOR . 'storage';
$payload = build_public_payload($rootDir, false);

$catalogMap = [];
foreach ($payload['products'] ?? [] as $prod) {
    if (isset($prod['product_code'])) {
        $catalogMap[(string) $prod['product_code']] = $prod;
    }
}

$currencyCode = (string) ($payload['currency_code'] ?? 'USD');
$currencySymbol = (string) ($payload['currency_symbol'] ?? '$');
$currencySpace = (bool) ($payload['currency_space'] ?? false);
$siteMarket = strtoupper((string) ($payload['site_market'] ?? 'ZW'));
$brandName = (string) ($payload['brand_name'] ?? 'Indigo Prints');
$orderEmail = env_str($env, 'ORDER_EMAIL', env_str($env, 'BRAND_EMAIL', 'spemediaapps@gmail.com'));
$orderWhatsapp = preg_replace('/\D/', '', env_str($env, 'ORDER_WHATSAPP', env_str($env, 'BRAND_WHATSAPP', '263776260360')));
$orderWhatsappDisplay = env_str($env, 'ORDER_WHATSAPP_DISPLAY', '+263 77 626 0360');

$resolvedItems = [];
$totalUnits = 0;
$totalCartons = 0;
$estimatedTotal = 0.0;
$allPriced = true;

foreach ($rawItems as $row) {
    if (!is_array($row)) {
        continue;
    }
    $sku = trim((string) ($row['product_code'] ?? ''));
    $qty = max(1, (int) ($row['quantity'] ?? 0));
    if ($sku === '' || !isset($catalogMap[$sku])) {
        order_reply(['ok' => false, 'error' => "Unknown product code: {$sku}"], 422);
    }

    $prod = $catalogMap[$sku];
    $perCarton = max(1, (int) ($prod['quantity_per_carton'] ?? 1));
    $cartons = (int) ceil($qty / $perCarton);
    $unitPrice = isset($prod['retail_price']) && $prod['retail_price'] !== null ? (float) $prod['retail_price'] : null;
    $lineTotal = $unitPrice !== null ? round($unitPrice * $qty, 2) : null;

    if ($lineTotal !== null) {
        $estimatedTotal += $lineTotal;
    } else {
        $allPriced = false;
    }

    $totalUnits += $qty;
    $totalCartons += $cartons;

    $resolvedItems[] = [
        'product_code' => $sku,
        'product_name' => (string) $prod['product_name'],
        'colours' => (string) ($prod['colours'] ?? ''),
        'quantity' => $qty,
        'qty_per_carton' => $perCarton,
        'cartons' => $cartons,
        'unit_price' => $unitPrice,
        'unit_price_formatted' => format_price($unitPrice, $currencySymbol, $currencySpace),
        'line_total' => $lineTotal,
        'line_total_formatted' => format_price($lineTotal, $currencySymbol, $currencySpace),
    ];
}

if (count($resolvedItems) === 0) {
    order_reply(['ok' => false, 'error' => 'No valid items found in order.'], 422);
}

$estimatedTotal = round($estimatedTotal, 2);
$estimatedTotalFormatted = $estimatedTotal > 0
    ? ($allPriced ? format_price($estimatedTotal, $currencySymbol, $currencySpace) : format_price($estimatedTotal, $currencySymbol, $currencySpace) . ' + unpriced')
    : 'Quote on Confirmation';

$orderRef = sprintf('IP-%s-%s-%s', $siteMarket, gmdate('Ymd'), strtoupper(bin2hex(random_bytes(2))));
$createdAt = gmdate('c');

$orderRecord = [
    'order_ref' => $orderRef,
    'site_market' => $siteMarket,
    'brand_name' => $brandName,
    'currency_code' => $currencyCode,
    'created_at' => $createdAt,
    'customer' => [
        'name' => $customerName,
        'company' => $companyName,
        'email' => $customerEmail,
        'phone' => $customerPhone,
        'branding_method' => $brandingMethod,
        'delivery_address' => $deliveryAddress,
        'notes' => $notes,
    ],
    'items' => $resolvedItems,
    'total_units' => $totalUnits,
    'total_cartons' => $totalCartons,
    'estimated_total' => $estimatedTotal > 0 ? $estimatedTotal : null,
    'estimated_total_formatted' => $estimatedTotalFormatted,
];

// Persist order atomically under flock
$ordersPath = $storageDir . DIRECTORY_SEPARATOR . 'orders.json';
$lockPath = $storageDir . DIRECTORY_SEPARATOR . 'orders.lock';
$lock = fopen($lockPath, 'c+');
if ($lock === false || !flock($lock, LOCK_EX)) {
    order_reply(['ok' => false, 'error' => 'Unable to lock order storage.'], 500);
}
try {
    $orders = tog_read_json_file($ordersPath);
    if (!is_array($orders)) {
        $orders = [];
    }
    $orders[] = $orderRecord;
    tog_write_json_atomic($ordersPath, $orders);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}

// Build email & WhatsApp text
$h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$itemLinesText = [];
$itemRowsHtml = '';
foreach ($resolvedItems as $idx => $it) {
    $num = $idx + 1;
    $itemLinesText[] = "{$num}. {$it['product_code']} | {$it['product_name']} ({$it['colours']}) | Qty: {$it['quantity']} ({$it['cartons']} cartons) | Unit: {$it['unit_price_formatted']} | Subtotal: {$it['line_total_formatted']}";
    $itemRowsHtml .= '<tr>'
        . '<td style="padding:8px;border-bottom:1px solid #e4e4e7;">' . $h($it['product_code']) . '</td>'
        . '<td style="padding:8px;border-bottom:1px solid #e4e4e7;">' . $h($it['product_name']) . ' (' . $h($it['colours']) . ')</td>'
        . '<td style="padding:8px;border-bottom:1px solid #e4e4e7;text-align:right;">' . $h((string) $it['quantity']) . '</td>'
        . '<td style="padding:8px;border-bottom:1px solid #e4e4e7;text-align:right;">' . $h($it['unit_price_formatted']) . '</td>'
        . '<td style="padding:8px;border-bottom:1px solid #e4e4e7;text-align:right;"><strong>' . $h($it['line_total_formatted']) . '</strong></td>'
        . '</tr>';
}

$textSummary = implode("\n", [
    "New Corporate Diary Order: {$orderRef}",
    "Brand: {$brandName} ({$currencyCode})",
    "Customer: {$customerName}" . ($companyName !== '' ? " ({$companyName})" : ''),
    "Email: {$customerEmail}",
    "Phone: {$customerPhone}",
    "Branding: {$brandingMethod}",
    "Address: " . ($deliveryAddress !== '' ? $deliveryAddress : 'Not provided'),
    "Notes: " . ($notes !== '' ? $notes : 'None'),
    "",
    "Items:",
    implode("\n", $itemLinesText),
    "",
    "Total Units: {$totalUnits}",
    "Estimated Cartons: {$totalCartons}",
    "Estimated Total ({$currencyCode}): {$estimatedTotalFormatted}",
]);

$htmlBody = '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;color:#18181b;line-height:1.5;">'
    . '<div style="max-width:640px;margin:0 auto;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;">'
    . '<div style="background:#55007f;color:#ffffff;padding:20px 24px;">'
    . '<h2 style="margin:0;font-size:20px;">' . $h($brandName) . ' — Order ' . $h($orderRef) . '</h2>'
    . '<p style="margin:4px 0 0;font-size:13px;opacity:0.9;">2027 Corporate Diaries Order Request (' . $h($currencyCode) . ')</p>'
    . '</div>'
    . '<div style="padding:20px 24px;">'
    . '<p><strong>Customer:</strong> ' . $h($customerName) . ($companyName !== '' ? ' (' . $h($companyName) . ')' : '') . '<br>'
    . '<strong>Email:</strong> ' . $h($customerEmail) . '<br>'
    . '<strong>Phone:</strong> ' . $h($customerPhone) . '<br>'
    . '<strong>Branding:</strong> ' . $h($brandingMethod) . '<br>'
    . '<strong>Delivery Address:</strong> ' . $h($deliveryAddress !== '' ? $deliveryAddress : 'Not provided') . '<br>'
    . '<strong>Notes:</strong> ' . $h($notes !== '' ? $notes : 'None') . '</p>'
    . '<table style="width:100%;border-collapse:collapse;font-size:13px;margin:16px 0;">'
    . '<thead><tr style="background:#f4f4f5;"><th style="padding:8px;text-align:left;">SKU</th><th style="padding:8px;text-align:left;">Diary</th><th style="padding:8px;text-align:right;">Qty</th><th style="padding:8px;text-align:right;">Unit</th><th style="padding:8px;text-align:right;">Subtotal</th></tr></thead>'
    . '<tbody>' . $itemRowsHtml . '</tbody></table>'
    . '<p style="font-size:14px;"><strong>Total Units:</strong> ' . $h((string) $totalUnits) . ' | <strong>Estimated Cartons:</strong> ' . $h((string) $totalCartons) . '<br>'
    . '<strong>Estimated Total (' . $h($currencyCode) . '):</strong> ' . $h($estimatedTotalFormatted) . '</p>'
    . '</div></div></body></html>';

$adminMail = send_site_email(
    $rootDir,
    $orderEmail,
    "[{$brandName}] New Diary Order {$orderRef}",
    $htmlBody,
    $textSummary,
    $customerEmail
);

// Send confirmation to customer as well
send_site_email(
    $rootDir,
    $customerEmail,
    "{$brandName} — Order Confirmation {$orderRef}",
    $htmlBody,
    "Thank you for your order with {$brandName}.\n\n" . $textSummary . "\n\nWhatsApp Sales: {$orderWhatsappDisplay}",
    $orderEmail
);

$waTextLines = [
    "Hello {$brandName}, I have submitted Diary Order {$orderRef}:",
    "Name: {$customerName}" . ($companyName !== '' ? " ({$companyName})" : ''),
    "Branding: {$brandingMethod}",
];
foreach ($resolvedItems as $it) {
    $waTextLines[] = "- {$it['product_code']} x {$it['quantity']} ({$it['line_total_formatted']})";
}
$waTextLines[] = "Total Units: {$totalUnits} | Est. Total ({$currencyCode}): {$estimatedTotalFormatted}";
$whatsappUrl = "https://wa.me/{$orderWhatsapp}?text=" . rawurlencode(implode("\n", $waTextLines));

order_reply([
    'ok' => true,
    'order_ref' => $orderRef,
    'currency_code' => $currencyCode,
    'total_units' => $totalUnits,
    'total_cartons' => $totalCartons,
    'estimated_total' => $estimatedTotal > 0 ? $estimatedTotal : null,
    'estimated_total_formatted' => $estimatedTotalFormatted,
    'email_status' => $adminMail['transport'],
    'order_email' => $orderEmail,
    'whatsapp_url' => $whatsappUrl,
    'whatsapp_display' => $orderWhatsappDisplay,
    'message' => "Order {$orderRef} saved and queued for {$orderEmail}.",
]);
