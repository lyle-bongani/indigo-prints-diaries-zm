<?php
declare(strict_types=1);

/**
 * Resolve the ZAR -> target currency FX rate using cached live API rates (6h TTL)
 * with graceful fallback to .env defaults.
 */
function get_fx_rate(array $env, string $storageDir): array
{
    $currencyCode = strtoupper(env_str($env, 'CURRENCY_CODE', 'USD'));
    $fallbackKey = $currencyCode === 'ZMW' ? 'FX_ZAR_TO_ZMW' : 'FX_ZAR_TO_USD';
    $fallbackRate = env_float($env, $fallbackKey, $currencyCode === 'ZMW' ? 1.21898 : 0.057373);

    $autoSync = env_bool($env, 'FX_AUTO_SYNC', true);
    $apiUrl = env_str($env, 'FX_API_URL', 'https://open.er-api.com/v6/latest/ZAR');
    $cachePath = $storageDir . DIRECTORY_SEPARATOR . 'fx_cache.json';
    $ttlSeconds = 6 * 3600;

    if (!$autoSync) {
        return [
            'currency_code' => $currencyCode,
            'rate' => $fallbackRate,
            'source' => 'env_static',
            'updated_at' => gmdate('c'),
        ];
    }

    // Check fresh cache first
    if (is_file($cachePath)) {
        $cached = json_decode((string) file_get_contents($cachePath), true);
        if (is_array($cached) && isset($cached['fetched_ts'], $cached['rates'][$currencyCode])) {
            if ((time() - (int) $cached['fetched_ts']) < $ttlSeconds) {
                return [
                    'currency_code' => $currencyCode,
                    'rate' => (float) $cached['rates'][$currencyCode],
                    'source' => 'fx_cache',
                    'updated_at' => (string) ($cached['updated_at'] ?? gmdate('c', (int) $cached['fetched_ts'])),
                ];
            }
        }
    }

    // Fetch live rates via cURL, falling back to PHP OpenSSL stream wrapper if cURL CA bundle fails on Windows
    $raw = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($apiUrl);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'FolioDiariesSync/1.0',
            ]);
            $res = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (is_string($res) && $httpCode === 200) {
                $raw = $res;
            }
        }
    }

    if ($raw === null) {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 8,
                'header' => "User-Agent: FolioDiariesSync/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $streamRes = @file_get_contents($apiUrl, false, $ctx);
        if (is_string($streamRes) && $streamRes !== '') {
            $raw = $streamRes;
        }
    }

    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['rates'][$currencyCode])) {
            $cachePayload = [
                'fetched_ts' => time(),
                'updated_at' => (string) ($decoded['time_last_update_utc'] ?? gmdate('c')),
                'rates' => [
                    'USD' => isset($decoded['rates']['USD']) ? (float) $decoded['rates']['USD'] : env_float($env, 'FX_ZAR_TO_USD', 0.057373),
                    'ZMW' => isset($decoded['rates']['ZMW']) ? (float) $decoded['rates']['ZMW'] : env_float($env, 'FX_ZAR_TO_ZMW', 1.21898),
                ],
            ];
            @file_put_contents($cachePath, json_encode($cachePayload, JSON_PRETTY_PRINT));
            return [
                'currency_code' => $currencyCode,
                'rate' => (float) $decoded['rates'][$currencyCode],
                'source' => 'live_api',
                'updated_at' => $cachePayload['updated_at'],
            ];
        }
    }

    // Stale cache fallback before .env fallback
    if (is_file($cachePath)) {
        $cached = json_decode((string) file_get_contents($cachePath), true);
        if (is_array($cached) && isset($cached['rates'][$currencyCode])) {
            return [
                'currency_code' => $currencyCode,
                'rate' => (float) $cached['rates'][$currencyCode],
                'source' => 'fx_stale_cache',
                'updated_at' => (string) ($cached['updated_at'] ?? gmdate('c')),
            ];
        }
    }

    return [
        'currency_code' => $currencyCode,
        'rate' => $fallbackRate,
        'source' => 'env_fallback',
        'updated_at' => gmdate('c'),
    ];
}

/**
 * Apply FX conversion and markup percentage (100% markup = base * fx * 2).
 */
function calculate_retail_price(?float $baseZar, float $fxRate, float $markupPercent): ?float
{
    if ($baseZar === null || $baseZar <= 0) {
        return null;
    }
    $converted = $baseZar * $fxRate;
    $markedUp = $converted * (1.0 + ($markupPercent / 100.0));
    return round($markedUp, 2);
}

/**
 * Format retail price cleanly for USD ($11.47) or ZMW (K 243.80).
 */
function format_price(?float $amount, string $symbol, bool $space): string
{
    if ($amount === null) {
        return 'Sync for Price';
    }
    $formatted = number_format($amount, 2, '.', ',');
    return $symbol . ($space ? ' ' : '') . $formatted;
}

/**
 * Optional local base-price overrides in storage/base_prices_override.json.
 */
function load_base_price_overrides(string $storageDir): array
{
    $overridePath = $storageDir . DIRECTORY_SEPARATOR . 'base_prices_override.json';
    if (!is_file($overridePath)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($overridePath), true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $sku => $val) {
        if (is_string($sku) && is_numeric($val) && (float) $val > 0) {
            $out[$sku] = (float) $val;
        }
    }
    return $out;
}
