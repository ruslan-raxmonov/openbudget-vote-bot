<?php
/**
 * HTTP cron endpoint for Alwaysdata (crontab CLI blocked).
 * URL: .../web_cron.php?key=CRON_SECRET
 */
require __DIR__ . '/env.php';
load_dotenv();

$key = $_GET['key'] ?? ($_SERVER['HTTP_X_CRON_KEY'] ?? '');
$secret = getenv('CRON_SECRET') ?: ($_ENV['CRON_SECRET'] ?? '');
if ($secret === '' || !hash_equals($secret, strval($key))) {
	http_response_code(403);
	header('Content-Type: text/plain; charset=utf-8');
	echo "Forbidden";
	exit;
}

// Run once without re-bootstrap conflicts
ob_start();
include __DIR__ . '/crone_once.php';
ob_end_clean();

header('Content-Type: text/plain; charset=utf-8');
echo "OK " . date('c') . "\n";
