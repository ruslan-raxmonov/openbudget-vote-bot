<?php

if (!function_exists('load_dotenv')) {
function load_dotenv($path = null) {
	$path = $path ?: (dirname(__FILE__) . '/.env');
	if (!file_exists($path)) {
		return;
	}
	$lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	if (!$lines) {
		return;
	}
	foreach ($lines as $line) {
		$line = trim($line);
		if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
			continue;
		}
		list($key, $value) = explode('=', $line, 2);
		$key = trim($key);
		$value = trim($value);
		$value = trim($value, "\"'");
		if ($key === '') {
			continue;
		}
		if (getenv($key) === false) {
			putenv("$key=$value");
			$_ENV[$key] = $value;
		}
	}
}
}

if (!function_exists('bot_token')) {
function bot_token() {
	$token = getenv('BOT_TOKEN') ?: ($_ENV['BOT_TOKEN'] ?? '');
	if ($token === '' || $token === 'your_bot_token_here') {
		throw new RuntimeException('BOT_TOKEN not set. Copy .env.example to .env and set BOT_TOKEN.');
	}
	return $token;
}
}
