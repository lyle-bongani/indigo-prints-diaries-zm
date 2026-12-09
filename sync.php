<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/tog_sync.php';

$result = run_price_sync(__DIR__, true);
$payload = $result['payload'];

echo sprintf(
    "[%s] Market: %s | Currency: %s (1 ZAR = %.6f %s, %s) | Markup: %.0f%%\n",
    $result['last_synced_at'],
    $payload['site_market'],
    $payload['currency_code'],
    $payload['fx_rate'],
    $payload['currency_code'],
    $payload['fx_source'],
    $payload['markup_percent']
);
echo sprintf(
    "Status: %s | Products: %d | Priced: %d | Price Changes: %d | Version: %s\n",
    $result['sync_status'],
    $result['updated_count'],
    $result['priced_count'],
    $result['changes_count'],
    $result['data_version']
);
echo "Message: " . $result['sync_message'] . "\n";
