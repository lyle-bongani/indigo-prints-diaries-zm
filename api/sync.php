<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/tog_sync.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$rootDir = dirname(__DIR__);
$env = load_env($rootDir . DIRECTORY_SEPARATOR . '.env');
$secret = env_str($env, 'SYNC_SECRET');

if ($secret !== '') {
    $provided = $_SERVER['HTTP_X_SYNC_SECRET'] ?? ($_GET['secret'] ?? ($_POST['secret'] ?? ''));
    if (!hash_equals($secret, (string) $provided)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid sync secret.']);
        exit;
    }
}

try {
    $result = run_price_sync($rootDir, true);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Sync execution failed: ' . $e->getMessage(),
    ]);
}
