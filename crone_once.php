<?php
/**
 * Alwaysdata / shared hosting: run once per cron minute.
 * Crontab example:
 *   * * * * * php $HOME/www/openbudget-vote-bot/crone_once.php >> $HOME/www/openbudget-vote-bot/crone.log 2>&1
 */

include __DIR__ . '/Telegram.php';
include __DIR__ . '/functions.php';
include __DIR__ . '/admin_features.php';
include __DIR__ . '/env.php';
load_dotenv();
ensure_admin_dirs();

$tg = new Telegram([
	'token' => bot_token()
]);

function scan_index($rootDir, $allData = []) {
	$dirContent = array_diff(scandir($rootDir), ['..', '.']);
	foreach ($dirContent as $content) {
		$path = $rootDir . $content;
		if (preg_match('/(.*)\.json/', $content)) {
			$allData[$path] = filemtime($path);
		}
	}
	asort($allData);
	return $allData;
}

function send_notifications_once($max = 40) {
	global $tg;
	if (message_status() == 'off') {
		return;
	}

	$message = scan_index(dirname(__FILE__) . '/notifications/');
	if (empty($message)) {
		$progress = broadcast_progress_get();
		if (!empty($progress['active']) && intval($progress['total']) > 0) {
			$left = intval($progress['total']) - intval($progress['sent']) - intval($progress['failed']);
			if ($left <= 0) {
				$progress['active'] = false;
				broadcast_progress_set($progress);
			}
		}
		return;
	}

	$x = 0;
	$n = 0;
	foreach ($message as $k => $v) {
		if ($n >= $max) {
			break;
		}
		if (message_status() == 'off') {
			return;
		}
		if ($x == 5) {
			usleep(200000);
			$x = 0;
		}

		$item = json_decode(file_get_contents($k), TRUE);
		$chat_id = $item['chat_id'] ?? null;
		if (!$chat_id) {
			@unlink($k);
			continue;
		}

		$tg->set_chatId($chat_id);
		$res = null;
		if (!empty($item['text'])) {
			$res = $tg->send_chatAction('typing')->send_message($item['text'])->result();
		}
		if (!empty($item['photo'])) {
			$caption = (!empty($item['caption'])) ? $item['caption'] : '';
			$res = $tg->send_chatAction('upload_photo')->send_photo($item['photo'], $caption)->result();
		}
		if (!empty($item['video'])) {
			$caption = (!empty($item['caption'])) ? $item['caption'] : '';
			$res = $tg->send_chatAction('upload_video')->send_video($item['video'], $caption)->result();
		}
		if (!empty($item['from_chat_id'])) {
			$res = $tg->request('forwardMessage', [
				'chat_id' => $chat_id,
				'from_chat_id' => $item['from_chat_id'],
				'message_id' => $item['message_id'],
			]);
		}

		$progress = broadcast_progress_get();
		$ok = !empty($res['message_id']) || (!empty($res['ok']));
		if (!empty($res['description']) && empty($res['message_id'])) {
			$ok = false;
			if (intval($res['error_code'] ?? 0) == 429) {
				sleep(intval($res['parameters']['retry_after'] ?? 1));
				return;
			}
		}

		if ($ok) {
			$progress['sent'] = intval($progress['sent']) + 1;
		} else {
			$progress['failed'] = intval($progress['failed']) + 1;
		}
		$left = intval($progress['total']) - intval($progress['sent']) - intval($progress['failed']);
		if ($left <= 0) {
			$progress['active'] = false;
		}
		broadcast_progress_set($progress);

		@unlink($k);
		$x++;
		$n++;
	}
}

process_scheduled_broadcasts();
send_notifications_once(40);
