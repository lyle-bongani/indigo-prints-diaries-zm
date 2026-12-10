<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/pricing.php';

function tog_normalize_text(?string $text): string
{
    if ($text === null || $text === '') {
        return '';
    }
    $clean = str_replace("\xc2\xa0", ' ', $text);
    $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
    return trim($clean);
}

function tog_parse_int(?string $text): ?int
{
    if ($text === null || $text === '') {
        return null;
    }
    $noComma = str_replace(',', '', $text);
    if (preg_match('/\d+/', $noComma, $m)) {
        return (int) $m[0];
    }
    return null;
}

function tog_extract_zar_price(?string $text): ?float
{
    if ($text === null || $text === '') {
        return null;
    }
    if (stripos($text, 'Please Login for Price') !== false) {
        return null;
    }
    if (preg_match('/R\s*([0-9][0-9,\s]*(?:\.[0-9]{1,2})?)/i', $text, $m)) {
        $numStr = str_replace([',', ' '], '', $m[1]);
        if (is_numeric($numStr) && (float) $numStr > 0) {
            return round((float) $numStr, 2);
        }
    }
    return null;
}

function tog_stream_request(string $url, array &$cookies, ?array $postFields = null, int $maxRedirects = 5): array
{
    $currentUrl = $url;
    $method = $postFields !== null ? 'POST' : 'GET';
    $payload = $postFields !== null ? http_build_query($postFields) : null;

    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
        $headers = [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        ];
        if (!empty($cookies)) {
            $pairs = [];
            foreach ($cookies as $k => $v) {
                $pairs[] = $k . '=' . $v;
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if ($method === 'POST' && $payload !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $httpOpts = [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => 20,
            'follow_location' => 0,
            'ignore_errors' => true,
        ];
        if ($method === 'POST' && $payload !== null) {
            $httpOpts['content'] = $payload;
        }

        $ctx = stream_context_create([
            'http' => $httpOpts,
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $body = @file_get_contents($currentUrl, false, $ctx);
        $respHeaders = $http_response_header ?? [];

        $statusCode = 0;
        $location = null;
        foreach ($respHeaders as $hLine) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $hLine, $m)) {
                $statusCode = (int) $m[1];
            } elseif (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $hLine, $cm)) {
                $cookies[trim($cm[1])] = trim($cm[2]);
            } elseif (preg_match('/^Location:\s*(.+)$/i', $hLine, $lm)) {
                $location = trim($lm[1]);
            }
        }

        if ($location !== null && $statusCode >= 300 && $statusCode < 400) {
            if (!str_starts_with($location, 'http')) {
                $parsed = parse_url($currentUrl);
                $base = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
                $location = $base . (str_starts_with($location, '/') ? $location : '/' . $location);
            }
            $currentUrl = $location;
            $method = 'GET';
            $payload = null;
            continue;
        }

        return [
            'ok' => is_string($body) && $statusCode >= 200 && $statusCode < 400,
            'code' => $statusCode,
            'body' => is_string($body) ? $body : '',
            'error' => is_string($body) ? '' : 'Stream HTTP request failed',
        ];
    }

    return ['ok' => false, 'code' => 0, 'body' => '', 'error' => 'Too many redirects'];
}

function tog_curl_request(string $url, string $cookieFile, ?array $postFields = null, ?array &$streamCookies = null): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            ];

            if ($postFields !== null) {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields);
            }

            curl_setopt_array($ch, $opts);
            $body = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if (is_string($body) && $httpCode >= 200 && $httpCode < 400) {
                return [
                    'ok' => true,
                    'code' => $httpCode,
                    'body' => $body,
                    'error' => $err,
                ];
            }
        }
    }

    // Fallback to PHP OpenSSL stream wrapper (works cleanly on Windows when curl.cainfo lacks issuer chain)
    if ($streamCookies === null) {
        $streamCookies = [];
    }
    return tog_stream_request($url, $streamCookies, $postFields);
}

function tog_parse_detail_price_and_stock(string $html): array
{
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);

    $stock = null;
    $stockNode = $xpath->query("//*[@id='stockAvailable']")->item(0);
    if ($stockNode) {
        $stock = tog_parse_int($stockNode->textContent);
    }

    $price = null;
    $rows = $xpath->query("//div[@id='item']//div[contains(@class,'col-sm-5')]/div[contains(@class,'row')]");
    foreach ($rows as $row) {
        $cols = $xpath->query("./div[contains(@class,'col-sm')]", $row);
        if ($cols->length >= 2) {
            $label = rtrim(tog_normalize_text($cols->item(0)->textContent), ':');
            if (strcasecmp($label, 'Price') === 0) {
                $price = tog_extract_zar_price(tog_normalize_text($cols->item(1)->textContent));
                break;
            }
        }
    }

    return ['available_stock' => $stock, 'base_price_zar' => $price];
}

/**
 * Log into Trade Only Gifts using .env credentials and scrape live ZAR prices & stock.
 */
function fetch_tog_live_data(array $env, string $storageDir): array
{
    $email = trim(env_str($env, 'TOG_EMAIL'));
    $password = trim(env_str($env, 'TOG_PASSWORD'));
    $categoryUrl = env_str($env, 'TOG_CATEGORY_URL', 'https://www.tradeonlygifts.co.za/search.do?keywords=&price=allprice&mainCat=40');
    $fetchDetails = env_bool($env, 'SYNC_FETCH_DETAILS', false);

    if ($email === '' || $password === '') {
        return [
            'status' => 'credentials_required',
            'message' => 'Add TOG_EMAIL and TOG_PASSWORD in .env to pull live Trade Only Gifts wholesale prices.',
            'items' => [],
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'status' => 'error',
            'message' => 'PHP cURL extension is required for live Trade Only Gifts sync.',
            'items' => [],
        ];
    }

    $cookieFile = tempnam($storageDir, 'tog_cookie_');
    if ($cookieFile === false) {
        return [
            'status' => 'error',
            'message' => 'Unable to create temporary cookie file in storage/.',
            'items' => [],
        ];
    }

    $streamCookies = [];
    try {
        // Step 1: Visit category page to establish JSESSIONID
        $initRes = tog_curl_request($categoryUrl, $cookieFile, null, $streamCookies);
        if (!$initRes['ok']) {
            return [
                'status' => 'network_error',
                'message' => 'Unable to reach Trade Only Gifts: ' . ($initRes['error'] ?: 'HTTP ' . $initRes['code']),
                'items' => [],
            ];
        }

        // Step 2: Submit trade login form
        $loginUrl = 'https://www.tradeonlygifts.co.za/login.do';
        $loginRes = tog_curl_request($loginUrl, $cookieFile, [
            'email' => $email,
            'password' => $password,
            'page' => 'products.jsp',
        ], $streamCookies);
        if (!$loginRes['ok']) {
            return [
                'status' => 'network_error',
                'message' => 'Trade Only Gifts login request failed: ' . ($loginRes['error'] ?: 'HTTP ' . $loginRes['code']),
                'items' => [],
            ];
        }

        // Step 3: Fetch category listing as authenticated session
        $catRes = tog_curl_request($categoryUrl, $cookieFile, null, $streamCookies);
        if (!$catRes['ok']) {
            return [
                'status' => 'network_error',
                'message' => 'Failed to load category after login: ' . ($catRes['error'] ?: 'HTTP ' . $catRes['code']),
                'items' => [],
            ];
        }

        $html = $catRes['body'];
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        // Critical: site repeats id="product-grid" on every row of 4 cards
        $cards = $xpath->query("//div[@id='product-grid']/div[contains(concat(' ', normalize-space(@class), ' '), ' col-sm-3 ')]");
        if ($cards->length === 0) {
            return [
                'status' => 'parse_error',
                'message' => 'No product cards found in Trade Only Gifts response.',
                'items' => [],
            ];
        }

        $items = [];
        $loginPromptsCount = 0;
        $pricedCount = 0;

        foreach ($cards as $card) {
            $codeNode = $xpath->query(".//span[contains(@class,'bg-info')]", $card)->item(0);
            $code = $codeNode ? tog_normalize_text($codeNode->textContent) : '';
            if ($code === '') {
                continue;
            }

            $linkNode = $xpath->query(".//a[@href]", $card)->item(0);
            $detailHref = $linkNode ? trim((string) $linkNode->getAttribute('href')) : '';

            $textBox = $xpath->query(".//div[contains(@class,'product-text')]//p", $card)->item(0);
            $boxText = $textBox ? $textBox->textContent : $card->textContent;
            $normBox = tog_normalize_text($boxText);

            if (stripos($normBox, 'Please Login for Price') !== false) {
                $loginPromptsCount++;
            }

            $stock = null;
            if (preg_match('/Available Stock:\s*([0-9,]+)/i', $normBox, $sm)) {
                $stock = tog_parse_int($sm[1]);
            }

            $stockArriving = 'N/A';
            if (preg_match('/Stock Arriving:\s*(.+?)(?:Please Login|R\s*[0-9]|$)/i', $normBox, $am)) {
                $cand = trim($am[1]);
                if ($cand !== '') {
                    $stockArriving = $cand;
                }
            }

            $priceZar = tog_extract_zar_price($normBox);

            // If authenticated but listing card omitted price (or SYNC_FETCH_DETAILS=true), check detail page
            if (($priceZar === null && stripos($normBox, 'Please Login for Price') === false) || $fetchDetails) {
                if ($detailHref !== '') {
                    $detailUrl = str_starts_with($detailHref, 'http')
                        ? $detailHref
                        : 'https://www.tradeonlygifts.co.za/' . ltrim($detailHref, '/');
                    $detailRes = tog_curl_request($detailUrl, $cookieFile, null, $streamCookies);
                    if ($detailRes['ok']) {
                        $detailParsed = tog_parse_detail_price_and_stock($detailRes['body']);
                        if ($detailParsed['base_price_zar'] !== null) {
                            $priceZar = $detailParsed['base_price_zar'];
                        }
                        if ($detailParsed['available_stock'] !== null) {
                            $stock = $detailParsed['available_stock'];
                        }
                    }
                    usleep(150000);
                }
            }

            if ($priceZar !== null) {
                $pricedCount++;
            }

            $items[$code] = [
                'available_stock' => $stock,
                'stock_arriving' => $stockArriving,
                'base_price_zar' => $priceZar,
            ];
        }

        if ($pricedCount === 0 && $loginPromptsCount >= count($items) && count($items) > 0) {
            return [
                'status' => 'auth_failed',
                'message' => 'Trade Only Gifts login failed (verify TOG_EMAIL and TOG_PASSWORD in .env). Previous prices preserved.',
                'items' => [],
            ];
        }

        return [
            'status' => 'synced',
            'message' => sprintf('Synced %d products (%d with live ZAR pricing).', count($items), $pricedCount),
            'items' => $items,
        ];
    } finally {
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }
    }
}

function tog_read_json_file(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    return is_array($decoded) ? $decoded : null;
}

function tog_write_json_atomic(string $path, array $data): void
{
    $tmp = $path . '.tmp.' . getmypid();
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Failed to encode JSON for ' . $path);
    }
    file_put_contents($tmp, $json . "\n", LOCK_EX);
    rename($tmp, $path);
}

/**
 * Run a full sync pass: fetch live TOG prices & stock (or mock map in tests),
 * convert via live FX rate, apply MARKUP_PERCENT (100%), detect price changes,
 * and write storage/products_synced.json + storage/price_changes.json.
 */
function run_price_sync(string $rootDir, bool $force = false, ?array $mockLiveMap = null): array
{
    $env = load_env($rootDir . DIRECTORY_SEPARATOR . '.env');
    $storageDir = $rootDir . DIRECTORY_SEPARATOR . 'storage';
    if (!is_dir($storageDir)) {
        mkdir($storageDir, 0755, true);
    }

    $lockPath = $storageDir . DIRECTORY_SEPARATOR . 'sync.lock';
    $lockHandle = fopen($lockPath, 'c+');
    if ($lockHandle === false) {
        throw new RuntimeException('Unable to open sync lock file.');
    }

    if (!flock($lockHandle, LOCK_EX)) {
        fclose($lockHandle);
        throw new RuntimeException('Unable to acquire sync lock.');
    }

    try {
        $seedPath = $storageDir . DIRECTORY_SEPARATOR . 'products_seed.json';
        $syncedPath = $storageDir . DIRECTORY_SEPARATOR . 'products_synced.json';
        $changesPath = $storageDir . DIRECTORY_SEPARATOR . 'price_changes.json';

        $seedData = tog_read_json_file($seedPath);
        if (!$seedData || !isset($seedData['products']) || !is_array($seedData['products'])) {
            throw new RuntimeException('Missing or invalid storage/products_seed.json');
        }

        $prevSynced = tog_read_json_file($syncedPath);
        $prevMap = [];
        if ($prevSynced && isset($prevSynced['products']) && is_array($prevSynced['products'])) {
            foreach ($prevSynced['products'] as $pp) {
                if (isset($pp['product_code'])) {
                    $prevMap[$pp['product_code']] = $pp;
                }
            }
        }

        $changesLog = tog_read_json_file($changesPath);
        if (!is_array($changesLog)) {
            $changesLog = [];
        }

        $fxInfo = get_fx_rate($env, $storageDir);
        $fxRate = (float) $fxInfo['rate'];
        $currencyCode = (string) $fxInfo['currency_code'];
        $currencySymbol = env_str($env, 'CURRENCY_SYMBOL', '$');
        $currencySpace = env_bool($env, 'CURRENCY_SPACE', false);
        $markupPercent = env_float($env, 'MARKUP_PERCENT', 100.0);
        $overrides = load_base_price_overrides($storageDir);

        if ($mockLiveMap !== null) {
            $liveResult = [
                'status' => 'synced',
                'message' => 'Synced using provided live price map.',
                'items' => $mockLiveMap,
            ];
        } else {
            $liveResult = fetch_tog_live_data($env, $storageDir);
        }

        $liveItems = $liveResult['items'] ?? [];
        $syncStatus = (string) ($liveResult['status'] ?? 'error');
        $syncMessage = (string) ($liveResult['message'] ?? '');

        $nowIso = gmdate('c');
        $newProducts = [];
        $changesDetected = 0;
        $pricedCount = 0;
        $versionBasis = [
            'currency_code' => $currencyCode,
            'fx_rate' => $fxRate,
            'markup_percent' => $markupPercent,
            'items' => [],
        ];

        foreach ($seedData['products'] as $prod) {
            $code = (string) $prod['product_code'];
            $live = $liveItems[$code] ?? null;
            $prev = $prevMap[$code] ?? null;

            $availableStock = (int) ($prod['available_stock'] ?? 0);
            if ($live && isset($live['available_stock']) && $live['available_stock'] !== null) {
                $availableStock = (int) $live['available_stock'];
            } elseif ($prev && isset($prev['available_stock']) && $syncStatus === 'auth_failed') {
                $availableStock = (int) $prev['available_stock'];
            }

            $stockArriving = (string) ($prod['stock_arriving'] ?? 'N/A');
            if ($live && isset($live['stock_arriving']) && $live['stock_arriving'] !== '') {
                $stockArriving = (string) $live['stock_arriving'];
            }

            // Determine wholesale base ZAR price (live -> override -> preserved on auth failure -> seed fallback)
            $baseZar = null;
            if ($live && isset($live['base_price_zar']) && $live['base_price_zar'] !== null) {
                $baseZar = (float) $live['base_price_zar'];
            } elseif (isset($overrides[$code])) {
                $baseZar = (float) $overrides[$code];
            } elseif ($prev && isset($prev['base_price_zar']) && $prev['base_price_zar'] !== null && $syncStatus !== 'synced') {
                $baseZar = (float) $prev['base_price_zar'];
            } elseif (isset($prod['base_price_zar']) && is_numeric($prod['base_price_zar']) && (float) $prod['base_price_zar'] > 0) {
                $baseZar = (float) $prod['base_price_zar'];
            }

            $retailPrice = calculate_retail_price($baseZar, $fxRate, $markupPercent);
            $retailFormatted = format_price($retailPrice, $currencySymbol, $currencySpace);
            if ($retailPrice !== null) {
                $pricedCount++;
            }

            $priceChanged = false;
            $prevRetail = null;
            $prevRetailFormatted = null;
            $deltaPercent = null;
            $changedAt = null;

            if ($prev && isset($prev['retail_price']) && $prev['retail_price'] !== null && $retailPrice !== null) {
                $oldRetail = (float) $prev['retail_price'];
                if (abs($retailPrice - $oldRetail) >= 0.01) {
                    $priceChanged = true;
                    $prevRetail = $oldRetail;
                    $prevRetailFormatted = format_price($oldRetail, $currencySymbol, $currencySpace);
                    $deltaPercent = $oldRetail > 0 ? round((($retailPrice - $oldRetail) / $oldRetail) * 100, 2) : null;
                    $changedAt = $nowIso;
                    $changesDetected++;

                    $changesLog[] = [
                        'product_code' => $code,
                        'product_name' => $prod['product_name'],
                        'currency_code' => $currencyCode,
                        'previous_retail_price' => $oldRetail,
                        'new_retail_price' => $retailPrice,
                        'delta_percent' => $deltaPercent,
                        'detected_at' => $nowIso,
                    ];
                }
            }

            $merged = $prod;
            $merged['price'] = $retailFormatted;
            $merged['available_stock'] = $availableStock;
            $merged['available_stock_raw'] = $availableStock . ' item(s)';
            $merged['in_stock'] = $availableStock > 0;
            $merged['stock_arriving'] = $stockArriving;
            $merged['base_price_zar'] = $baseZar;
            $merged['retail_price'] = $retailPrice;
            $merged['retail_price_formatted'] = $retailFormatted;
            $merged['price_changed'] = $priceChanged;
            $merged['previous_retail_price'] = $prevRetail;
            $merged['previous_retail_price_formatted'] = $prevRetailFormatted;
            $merged['price_delta_percent'] = $deltaPercent;
            $merged['price_changed_at'] = $changedAt;
            $merged['currency_code'] = $currencyCode;
            $merged['currency_symbol'] = $currencySymbol;

            $newProducts[] = $merged;
            $versionBasis['items'][] = [
                'c' => $code,
                'p' => $retailPrice,
                's' => $availableStock,
            ];
        }

        if (count($changesLog) > 200) {
            $changesLog = array_slice($changesLog, -200);
        }
        tog_write_json_atomic($changesPath, $changesLog);

        $dataVersion = substr(hash('sha256', (string) json_encode($versionBasis)), 0, 16);

        // If using base_prices_override.json without TOG credentials, clarify status
        if ($syncStatus === 'credentials_required' && $pricedCount > 0) {
            $syncStatus = 'override_active';
            $syncMessage = sprintf('Using local base price overrides (%d/%d priced) with %.0f%% markup.', $pricedCount, count($newProducts), $markupPercent);
        }

        $syncedPayload = [
            'site_market' => env_str($env, 'SITE_MARKET', 'ZW'),
            'site_name' => env_str($env, 'SITE_NAME', 'Indigo Prints 2027 Diaries'),
            'brand_name' => env_str($env, 'BRAND_NAME', 'Indigo Prints Zimbabwe'),
            'brand_short_name' => env_str($env, 'BRAND_SHORT_NAME', 'Indigo Prints'),
            'brand_main_url' => env_str($env, 'BRAND_MAIN_URL', 'https://www.indigoprints.co.zw/'),
            'brand_catalogue_url' => env_str($env, 'BRAND_CATALOGUE_URL', 'https://catalogue.indigoprints.co.zw/'),
            'brand_announcement' => env_str($env, 'BRAND_ANNOUNCEMENT', 'Countrywide delivery. In-house corporate branding.'),
            'site_region_label' => env_str($env, 'SITE_REGION_LABEL', 'USD / Zimbabwe'),
            'site_stock_label' => env_str($env, 'SITE_STOCK_LABEL', 'Harare Branding Floor & Zimbabwe Dispatch'),
            'brand_hero_subtitle' => env_str($env, 'BRAND_HERO_SUBTITLE', 'Branded A5, A4, and boxed executive diary sets supplied and branded in house.'),
            'brand_footer_desc' => env_str($env, 'BRAND_FOOTER_DESC', 'Branded corporate diaries, workwear, and promotional gifts.'),
            'brand_address' => env_str($env, 'BRAND_ADDRESS', '18203 Dan Judson Road, Milton Park, Harare'),
            'brand_phone' => env_str($env, 'BRAND_PHONE', '+263 77 626 0360'),
            'brand_whatsapp' => env_str($env, 'BRAND_WHATSAPP', '263776260360'),
            'brand_email' => env_str($env, 'BRAND_EMAIL', 'spemediaapps@gmail.com'),
            'order_email' => env_str($env, 'ORDER_EMAIL', 'spemediaapps@gmail.com'),
            'order_whatsapp' => env_str($env, 'ORDER_WHATSAPP', '263776260360'),
            'order_whatsapp_display' => env_str($env, 'ORDER_WHATSAPP_DISPLAY', '+263 77 626 0360'),
            'brand_hours' => env_str($env, 'BRAND_HOURS', 'Mon to Fri, 08:00 - 17:00'),
            'brand_currency_note' => env_str($env, 'BRAND_CURRENCY_NOTE', 'Prices shown in US dollars.'),
            'brand_copyright' => env_str($env, 'BRAND_COPYRIGHT', '© 2026 Indigo Prints Zimbabwe'),
            'currency_code' => $currencyCode,
            'currency_symbol' => $currencySymbol,
            'currency_space' => $currencySpace,
            'markup_percent' => $markupPercent,
            'fx_rate' => $fxRate,
            'fx_source' => $fxInfo['source'],
            'fx_updated_at' => $fxInfo['updated_at'],
            'sync_status' => $syncStatus,
            'sync_message' => $syncMessage,
            'priced_count' => $pricedCount,
            'changes_count' => $changesDetected,
            'last_synced_at' => $nowIso,
            'last_synced_ts' => time(),
            'data_version' => $dataVersion,
            'source_url' => $seedData['source_url'] ?? env_str($env, 'TOG_CATEGORY_URL'),
            'category' => $seedData['category'] ?? 'Diaries',
            'scraped_count' => count($newProducts),
            'products' => $newProducts,
        ];

        tog_write_json_atomic($syncedPath, $syncedPayload);

        return [
            'ok' => true,
            'sync_status' => $syncStatus,
            'sync_message' => $syncMessage,
            'fx_rate' => $fxRate,
            'fx_source' => $fxInfo['source'],
            'markup_percent' => $markupPercent,
            'updated_count' => count($newProducts),
            'priced_count' => $pricedCount,
            'changes_count' => $changesDetected,
            'last_synced_at' => $nowIso,
            'data_version' => $dataVersion,
            'payload' => strip_sensitive_fields($syncedPayload),
        ];
    } finally {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}

/**
 * Strip wholesale ZAR cost before sending data to browsers.
 */
function strip_sensitive_fields(array $payload): array
{
    $public = $payload;
    unset(
        $public['markup_percent'],
        $public['fx_rate'],
        $public['fx_source'],
        $public['fx_updated_at'],
        $public['sync_status'],
        $public['sync_message'],
        $public['priced_count'],
        $public['changes_count']
    );
    $cleanProducts = [];
    foreach ($payload['products'] ?? [] as $p) {
        unset(
            $p['base_price_zar'],
            $p['price_changed'],
            $p['previous_retail_price'],
            $p['previous_retail_price_formatted'],
            $p['price_delta_percent'],
            $p['price_changed_at']
        );
        $cleanProducts[] = $p;
    }
    $public['products'] = $cleanProducts;
    return $public;
}

/**
 * Load public storefront payload, running auto-sync if cache is missing or stale.
 */
function build_public_payload(string $rootDir, bool $autoSync = true): array
{
    $env = load_env($rootDir . DIRECTORY_SEPARATOR . '.env');
    $storageDir = $rootDir . DIRECTORY_SEPARATOR . 'storage';
    $syncedPath = $storageDir . DIRECTORY_SEPARATOR . 'products_synced.json';

    $synced = tog_read_json_file($syncedPath);
    $intervalSeconds = max(1, env_int($env, 'SYNC_INTERVAL_MINUTES', 15)) * 60;
    $hasCreds = trim(env_str($env, 'TOG_EMAIL')) !== '' && trim(env_str($env, 'TOG_PASSWORD')) !== '';

    $isMissing = ($synced === null);
    $isStale = $synced !== null && isset($synced['last_synced_ts']) && ((time() - (int) $synced['last_synced_ts']) >= $intervalSeconds);

    if ($isMissing || ($autoSync && $hasCreds && $isStale)) {
        $res = run_price_sync($rootDir, false);
        return $res['payload'];
    }

    return strip_sensitive_fields($synced);
}
