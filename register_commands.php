#!/usr/bin/env php
<?php
/**
 * Register Telegram bot menu commands (removes stale /stats etc.)
 * Usage: php register_commands.php
 */
require __DIR__ . '/Telegram.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/admin_features.php';
require __DIR__ . '/env.php';
load_dotenv();

$owners = [];
if (file_exists(__DIR__ . '/data/owners.dat')) {
	$owners = array_filter(explode('|', trim(file_get_contents(__DIR__ . '/data/owners.dat'))));
}
if (getenv('OWNER_ID')) {
	$owners[] = getenv('OWNER_ID');
}
$owners = array_values(array_unique($owners));

$tg = new Telegram(['token' => bot_token()]);
register_bot_commands($tg, $owners);
echo "Commands updated. Default: /start only. Admin chats: /start + /admin\n";
