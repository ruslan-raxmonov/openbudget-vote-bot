<?php

function ensure_admin_dirs() {
	foreach (['history/withdrawals', 'scheduled', 'backups', 'data'] as $dir) {
		if (!is_dir($dir)) {
			@mkdir($dir, 0775, true);
		}
	}
	if (!file_exists('data/min_withdraw.dat')) {
		file_put_contents('data/min_withdraw.dat', '10000');
	}
	if (!file_exists('data/vote_rate_limit.dat')) {
		file_put_contents('data/vote_rate_limit.dat', '20');
	}
	if (!file_exists('data/broadcast_progress.json')) {
		file_put_contents('data/broadcast_progress.json', json_encode([
			'sent' => 0, 'failed' => 0, 'total' => 0, 'active' => false
		]));
	}
	if (!file_exists('data/audit.log')) {
		file_put_contents('data/audit.log', '');
	}
}

function get_min_withdraw() {
	ensure_admin_dirs();
	$v = intval(@file_get_contents('data/min_withdraw.dat'));
	return $v > 0 ? $v : 10000;
}

function set_min_withdraw($amount) {
	ensure_admin_dirs();
	$amount = intval($amount);
	if ($amount < 1000) {
		return false;
	}
	file_put_contents('data/min_withdraw.dat', strval($amount));
	return true;
}

function get_vote_rate_limit() {
	ensure_admin_dirs();
	$v = intval(@file_get_contents('data/vote_rate_limit.dat'));
	return $v > 0 ? $v : 20;
}

function set_vote_rate_limit($limit) {
	ensure_admin_dirs();
	$limit = intval($limit);
	if ($limit < 1) {
		return false;
	}
	file_put_contents('data/vote_rate_limit.dat', strval($limit));
	return true;
}

function admin_audit_log($admin_id, $action, $detail = '') {
	ensure_admin_dirs();
	$line = json_encode([
		'time' => time(),
		'admin' => strval($admin_id),
		'action' => $action,
		'detail' => $detail,
	], JSON_UNESCAPED_UNICODE) . "\n";
	file_put_contents('data/audit.log', $line, FILE_APPEND | LOCK_EX);
}

function audit_log_text($limit = 15) {
	ensure_admin_dirs();
	$raw = @file('data/audit.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	if (!$raw) {
		return "📋 <b>Audit log</b>\n\nHali yozuv yo'q.";
	}
	$raw = array_slice($raw, -$limit);
	$raw = array_reverse($raw);
	$lines = [];
	foreach ($raw as $row) {
		$j = json_decode($row, true);
		if (!is_array($j)) continue;
		$t = date('Y-m-d H:i', intval($j['time'] ?? 0));
		$lines[] = "• <code>{$t}</code> admin <code>".h($j['admin'] ?? '')."</code>\n  ".h($j['action'] ?? '')." — ".h($j['detail'] ?? '');
	}
	return "📋 <b>Audit log</b> (oxirgi {$limit})\n\n".implode("\n\n", $lines);
}

function is_banned($chat_id) {
	return getUserConfig($chat_id, 'banned') == '1';
}

function ban_user($chat_id, $admin_id = '') {
	setUserConfig($chat_id, 'banned', '1');
	admin_audit_log($admin_id, 'ban_user', $chat_id);
	return true;
}

function unban_user($chat_id, $admin_id = '') {
	setUserConfig($chat_id, 'banned', '0');
	admin_audit_log($admin_id, 'unban_user', $chat_id);
	return true;
}

function set_user_balance($chat_id, $amount, $admin_id = '') {
	$amount = max(0, intval($amount));
	setUserConfig($chat_id, 'balance', strval($amount));
	admin_audit_log($admin_id, 'set_user_balance', $chat_id.'='.$amount);
	return $amount;
}

function add_user_balance($chat_id, $delta, $admin_id = '') {
	$cur = intval(getUserConfig($chat_id, 'balance'));
	$new = max(0, $cur + intval($delta));
	setUserConfig($chat_id, 'balance', strval($new));
	admin_audit_log($admin_id, 'add_user_balance', $chat_id.' '.$delta.' => '.$new);
	return $new;
}

function search_user($query) {
	$query = trim($query);
	if ($query === '') return [];
	$query = ltrim($query, '@');
	$users = get_users(TRUE);
	$found = [];
	$phone_q = preg_replace('/\D/', '', $query);

	foreach ($users as $u) {
		$id = strval($u['id'] ?? '');
		$username = strval($u['username'] ?? '');
		$phone = preg_replace('/\D/', '', strval($u['phone'] ?? ''));
		$name = trim(($u['first_name'] ?? '').' '.($u['last_name'] ?? ''));

		if ($id === $query) {
			$found[] = $u;
			continue;
		}
		if ($username !== '' && strcasecmp($username, $query) === 0) {
			$found[] = $u;
			continue;
		}
		if ($phone_q !== '' && $phone !== '' && (strpos($phone, $phone_q) !== false || strpos($phone_q, $phone) !== false)) {
			$found[] = $u;
			continue;
		}
		if ($name !== '' && mb_stripos($name, $query) !== false) {
			$found[] = $u;
		}
	}
	return $found;
}

function user_detail($chat_id) {
	$file = 'users/'.$chat_id.'.json';
	if (!file_exists($file)) {
		return "❌ Foydalanuvchi topilmadi: <code>".h($chat_id)."</code>";
	}
	$u = json_decode(file_get_contents($file), true);
	if (!is_array($u)) $u = [];
	$u['id'] = $chat_id;

	$balance = intval($u['balance'] ?? 0);
	$votes = intval($u['votes'] ?? 0);
	$refs = intval($u['referals'] ?? 0);
	$banned = (($u['banned'] ?? '0') == '1') ? '🚫 Ban' : '✅ Faol';
	$phone = $u['phone'] ?? '-';
	$last = !empty($u['lastaction']) ? date('Y-m-d H:i:s', intval($u['lastaction'])) : '-';
	$name = trim(($u['first_name'] ?? '').' '.($u['last_name'] ?? ''));
	$username = !empty($u['username']) ? '@'.$u['username'] : '-';

	$req_file = 'requests/'.$chat_id.'.json';
	$pending = file_exists($req_file) ? 'Ha' : "Yo'q";

	$user_votes = 0;
	foreach (get_votes() as $v) {
		// votes don't store chat_id always - check if we have it
		if (!empty($v['chat_id']) && strval($v['chat_id']) === strval($chat_id)) {
			$user_votes++;
		} elseif (!empty($v['phone']) && $phone !== '-' && clear_phone($v['phone']) === clear_phone($phone)) {
			$user_votes++;
		}
	}

	return "👤 <b>Foydalanuvchi</b>\n"
		. "🆔 <a href=\"tg://user?id={$chat_id}\">{$chat_id}</a>\n"
		. "▫️ ".h($name)."\n"
		. "▫️ {$username}\n"
		. "📱 <code>".h($phone)."</code>\n"
		. "💰 Balans: <b>{$balance}</b> so'm\n"
		. "🗣 Ovoz (hisob): <b>{$votes}</b>\n"
		. "🗣 Ovoz (fayl): <b>{$user_votes}</b>\n"
		. "🔗 Referal: <b>{$refs}</b>\n"
		. "🏦 Kutayotgan so'rov: <b>{$pending}</b>\n"
		. "🔐 Holat: <b>{$banned}</b>\n"
		. "🕐 Oxirgi: <code>{$last}</code>";
}

function user_detail_keyboard($chat_id) {
	return [
		[
			['text' => '➕ +1000', 'callback_data' => 'u_bal='.$chat_id.'&d=1000'],
			['text' => '➖ -1000', 'callback_data' => 'u_bal='.$chat_id.'&d=-1000'],
		],
		[
			['text' => '✏️ Balans', 'callback_data' => 'u_setbal='.$chat_id],
			['text' => (is_banned($chat_id) ? '✅ Unban' : '🚫 Ban'), 'callback_data' => 'u_ban='.$chat_id],
		],
	];
}

function parse_initiative_from_text($text) {
	$text = trim($text);
	if (preg_match('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $text, $m)) {
		return strtolower($m[0]);
	}
	if (preg_match('/^[0-9a-f]{32}$/i', $text)) {
		return strtolower($text);
	}
	if (preg_match('/^\d{8,20}$/', $text)) {
		return $text;
	}
	return false;
}

function set_initiative_uuid($text, $admin_id = '') {
	$uuid = parse_initiative_from_text($text);
	if ($uuid === false) {
		return ['ok' => false, 'error' => "UUID yoki OpenBudget havolasi topilmadi.\nNamuna: https://openbudget.uz/.../<uuid>"];
	}
	file_put_contents('data/porjectid.dat', $uuid);
	admin_audit_log($admin_id, 'set_initiative_uuid', $uuid);
	return ['ok' => true, 'uuid' => $uuid];
}

function test_opb_connection() {
	$data = api('captcha', []);
	$code = intval($data['code'] ?? 0);
	$ok = ($code == 200 && !empty($data['data']['captchaKey']));
	return [
		'ok' => $ok,
		'code' => $code,
		'message' => $ok
			? "✅ OpenBudget API ishlayapti (captcha OK)"
			: ("❌ API xato: ".opb_error_message($data, 'captcha olinmadi')),
	];
}

function votes_today() {
	$start = strtotime('today');
	$n = 0;
	foreach (get_votes() as $v) {
		if (intval($v['time'] ?? 0) >= $start) $n++;
	}
	return $n;
}

function withdrawals_today_count() {
	ensure_admin_dirs();
	$start = strtotime('today');
	$n = 0;
	foreach (glob('history/withdrawals/*.json') as $f) {
		$j = json_decode(@file_get_contents($f), true);
		if (!is_array($j)) continue;
		if (($j['status'] ?? '') === 'approved' && intval($j['processed_at'] ?? 0) >= $start) {
			$n++;
		}
	}
	return $n;
}

function votes_stats_by_day($days = 7) {
	$stats = [];
	for ($i = 0; $i < $days; $i++) {
		$day = date('Y-m-d', strtotime("-{$i} day"));
		$stats[$day] = 0;
	}
	foreach (get_votes() as $v) {
		$day = date('Y-m-d', intval($v['time'] ?? 0));
		if (isset($stats[$day])) {
			$stats[$day]++;
		}
	}
	return $stats;
}

function votes_stats_text($days = 7) {
	$stats = votes_stats_by_day($days);
	$lines = ["📈 <b>Kunlik ovozlar</b> (oxirgi {$days} kun)", ''];
	foreach ($stats as $day => $count) {
		$lines[] = "• <code>{$day}</code> — <b>{$count}</b>";
	}
	$lines[] = '';
	$lines[] = '🗣 Bugun: <b>'.votes_today().'</b>';
	return implode("\n", $lines);
}

function duplicate_phone_report() {
	$phones = [];
	foreach (get_votes() as $v) {
		$p = clear_phone($v['phone'] ?? '');
		if ($p === '') continue;
		if (!isset($phones[$p])) $phones[$p] = 0;
		$phones[$p]++;
	}
	$dups = array_filter($phones, function($c) { return $c > 1; });
	arsort($dups);
	if (count($dups) === 0) {
		return "🔗 <b>Duplicate telefonlar</b>\n\nTakroriy raqam topilmadi.";
	}
	$lines = ["🔗 <b>Duplicate telefonlar</b>", ''];
	$i = 0;
	foreach ($dups as $p => $c) {
		$lines[] = '• <code>'.format_phone($p)."</code> — {$c} marta";
		if (++$i >= 30) break;
	}
	return implode("\n", $lines);
}

function finance_summary() {
	$users = get_users(TRUE);
	$total_balance = 0;
	foreach ($users as $u) {
		$total_balance += intval($u['balance'] ?? 0);
	}

	$pending = 0;
	$pending_count = 0;
	foreach (get_applications() as $a) {
		$pending += intval($a['amount'] ?? getUserConfig($a['chat_id'], 'balance'));
		$pending_count++;
	}

	ensure_admin_dirs();
	$paid = 0;
	$rejected = 0;
	$paid_count = 0;
	$rej_count = 0;
	foreach (glob('history/withdrawals/*.json') as $f) {
		$j = json_decode(@file_get_contents($f), true);
		if (!is_array($j)) continue;
		$amt = intval($j['amount'] ?? 0);
		if (($j['status'] ?? '') === 'approved') {
			$paid += $amt;
			$paid_count++;
		} elseif (($j['status'] ?? '') === 'rejected') {
			$rejected += $amt;
			$rej_count++;
		}
	}

	return "💰 <b>Moliya</b>\n\n"
		. "👥 Jami balanslar: <b>".number_format($total_balance, 0, '.', ' ')."</b> so'm\n"
		. "⏳ Kutayotgan: <b>".number_format($pending, 0, '.', ' ')."</b> so'm ({$pending_count} ta)\n"
		. "✅ To'langan: <b>".number_format($paid, 0, '.', ' ')."</b> so'm ({$paid_count} ta)\n"
		. "❌ Rad etilgan: <b>".number_format($rejected, 0, '.', ' ')."</b> so'm ({$rej_count} ta)\n"
		. "💵 Min yechish: <b>".get_min_withdraw()."</b> so'm\n"
		. "🗣 Bugungi ovoz: <b>".votes_today()."</b>\n"
		. "🏦 Bugungi yechish: <b>".withdrawals_today_count()."</b>";
}

function save_withdraw_history($data) {
	ensure_admin_dirs();
	$id = md5(($data['chat_id'] ?? '').($data['time'] ?? time()).microtime(true));
	$file = 'history/withdrawals/'.$id.'.json';
	file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE));
	return $file;
}

function approve_withdraw($chat_id, $admin_id = '') {
	global $tg;
	$file = 'requests/'.$chat_id.'.json';
	if (!file_exists($file)) {
		return ['ok' => false, 'error' => 'So\'rov topilmadi'];
	}
	$req = json_decode(file_get_contents($file), true);
	if (!is_array($req)) $req = [];

	$amount = intval($req['amount'] ?? getUserConfig($chat_id, 'balance'));
	$balance = intval(getUserConfig($chat_id, 'balance'));
	if ($amount > $balance) {
		$amount = $balance;
	}

	$new_balance = max(0, $balance - $amount);
	setUserConfig($chat_id, 'balance', strval($new_balance));
	@unlink($file);

	save_withdraw_history([
		'chat_id' => $chat_id,
		'time' => intval($req['time'] ?? time()),
		'processed_at' => time(),
		'amount' => $amount,
		'text' => $req['text'] ?? '',
		'status' => 'approved',
		'admin' => strval($admin_id),
	]);
	admin_audit_log($admin_id, 'approve_withdraw', $chat_id.' amount='.$amount);

	if (!empty($tg)) {
		$tg->send_message("✅ Pul yechish tasdiqlandi.\nSumma: <b>{$amount} so'm</b>\nQolgan balans: <b>{$new_balance} so'm</b>", $chat_id);
	}

	return ['ok' => true, 'amount' => $amount, 'balance' => $new_balance];
}

function reject_withdraw($chat_id, $admin_id = '', $reason = '') {
	global $tg;
	$file = 'requests/'.$chat_id.'.json';
	if (!file_exists($file)) {
		return ['ok' => false, 'error' => 'So\'rov topilmadi'];
	}
	$req = json_decode(file_get_contents($file), true);
	if (!is_array($req)) $req = [];
	$amount = intval($req['amount'] ?? getUserConfig($chat_id, 'balance'));
	@unlink($file);

	save_withdraw_history([
		'chat_id' => $chat_id,
		'time' => intval($req['time'] ?? time()),
		'processed_at' => time(),
		'amount' => $amount,
		'text' => $req['text'] ?? '',
		'status' => 'rejected',
		'reason' => $reason,
		'admin' => strval($admin_id),
	]);
	admin_audit_log($admin_id, 'reject_withdraw', $chat_id.' amount='.$amount);

	$msg = "❌ Pul yechish so'rovi rad etildi.";
	if ($reason !== '') $msg .= "\nSabab: ".$reason;
	$msg .= "\nBalansingiz saqlanib qoldi.";
	if (!empty($tg)) {
		$tg->send_message($msg, $chat_id);
	}

	return ['ok' => true, 'amount' => $amount];
}

function withdraw_history($limit = 15) {
	ensure_admin_dirs();
	$files = glob('history/withdrawals/*.json');
	$items = [];
	foreach ($files as $f) {
		$j = json_decode(@file_get_contents($f), true);
		if (is_array($j)) $items[] = $j;
	}
	usort($items, function($a, $b) {
		return intval($b['processed_at'] ?? 0) <=> intval($a['processed_at'] ?? 0);
	});
	$items = array_slice($items, 0, $limit);
	if (count($items) === 0) {
		return "📜 <b>Yechish tarixi</b>\n\nHali yozuv yo'q.";
	}
	$lines = ["📜 <b>Yechish tarixi</b> (oxirgi {$limit})", ''];
	foreach ($items as $it) {
		$st = ($it['status'] ?? '') === 'approved' ? '✅' : '❌';
		$t = date('Y-m-d H:i', intval($it['processed_at'] ?? 0));
		$lines[] = "{$st} <code>{$t}</code> ID <code>".h($it['chat_id'] ?? '')."</code>\n"
			. "   ".intval($it['amount'] ?? 0)." so'm · ".h($it['text'] ?? '');
	}
	return implode("\n", $lines);
}

function notify_admins_new_withdraw($req) {
	global $tg, $owners;
	if (empty($tg) || empty($owners)) return;
	$chat_id = $req['chat_id'] ?? '';
	$amount = intval($req['amount'] ?? 0);
	$text = $req['text'] ?? '';
	$msg = "🔔 <b>Yangi pul yechish so'rovi</b>\n"
		. "🆔 <code>{$chat_id}</code>\n"
		. "💰 <b>{$amount}</b> so'm\n"
		. "📇 <code>".h($text)."</code>\n\n"
		. "👉 /admin → 🏦 Murojaatlar";
	foreach ($owners as $oid) {
		if ($oid === '') continue;
		$tg->send_message($msg, $oid);
	}
}

function broadcast_progress_get() {
	ensure_admin_dirs();
	$j = json_decode(@file_get_contents('data/broadcast_progress.json'), true);
	if (!is_array($j)) {
		$j = ['sent' => 0, 'failed' => 0, 'total' => 0, 'active' => false];
	}
	return $j;
}

function broadcast_progress_set($data) {
	ensure_admin_dirs();
	file_put_contents('data/broadcast_progress.json', json_encode($data));
}

function broadcast_progress_text() {
	$p = broadcast_progress_get();
	$left = max(0, intval($p['total']) - intval($p['sent']) - intval($p['failed']));
	$state = !empty($p['active']) ? '🟢 Faol' : '⚪ Tugagan/kutmoqda';
	return "📡 <b>Bildirishnoma progress</b>\n\n"
		. "Holat: <b>{$state}</b>\n"
		. "Jami: <b>".intval($p['total'])."</b>\n"
		. "Yuborildi: <b>".intval($p['sent'])."</b>\n"
		. "Xato: <b>".intval($p['failed'])."</b>\n"
		. "Qoldi: <b>{$left}</b>";
}

function broadcast_preview_start($payload) {
	$users = get_users(TRUE);
	$total = count($users);
	$preview = "👀 <b>Bildirishnoma preview</b>\n"
		. "Qabul qiluvchilar: <b>{$total}</b>\n\n";
	if (!empty($payload['text'])) {
		$preview .= $payload['text'];
	} elseif (!empty($payload['photo'])) {
		$preview .= "[📷 Rasm]\n".($payload['caption'] ?? '');
	} elseif (!empty($payload['video'])) {
		$preview .= "[🎬 Video]\n".($payload['caption'] ?? '');
	} else {
		$preview .= "<i>Bo'sh</i>";
	}
	return $preview;
}

function start_broadcast_queue($payload, $admin_id = '') {
	$users = get_users(TRUE);
	$total = count($users);
	if ($total === 0) return false;

	broadcast_progress_set([
		'sent' => 0,
		'failed' => 0,
		'total' => $total,
		'active' => true,
		'started_at' => time(),
	]);
	add_notifications($payload);
	admin_audit_log($admin_id, 'broadcast_start', 'total='.$total);
	return true;
}

function schedule_broadcast($send_at, $payload, $admin_id = '') {
	ensure_admin_dirs();
	$id = 'scheduled/'.md5(microtime(true).$send_at).'.json';
	file_put_contents($id, json_encode([
		'send_at' => intval($send_at),
		'payload' => $payload,
		'admin' => strval($admin_id),
		'created_at' => time(),
	], JSON_UNESCAPED_UNICODE));
	admin_audit_log($admin_id, 'schedule_broadcast', date('Y-m-d H:i', $send_at));
	return $id;
}

function process_scheduled_broadcasts() {
	ensure_admin_dirs();
	$now = time();
	foreach (glob('scheduled/*.json') as $f) {
		$j = json_decode(@file_get_contents($f), true);
		if (!is_array($j)) {
			@unlink($f);
			continue;
		}
		if (intval($j['send_at'] ?? 0) > $now) continue;
		$payload = $j['payload'] ?? [];
		if (!empty($payload)) {
			start_broadcast_queue($payload, $j['admin'] ?? '');
		}
		@unlink($f);
	}
}

function backup_data($admin_id = '') {
	ensure_admin_dirs();
	$name = 'backups/backup_'.date('Ymd_His').'.tar.gz';
	$cmd = 'tar -czf '.escapeshellarg($name).' data users votes requests referals history 2>/dev/null';
	exec($cmd, $out, $code);
	if ($code !== 0 || !file_exists($name)) {
		return ['ok' => false, 'error' => 'Backup yaratilmadi'];
	}
	admin_audit_log($admin_id, 'backup_data', basename($name));
	return ['ok' => true, 'file' => $name, 'size' => filesize($name)];
}

function bot_health() {
	global $tg;
	$lines = ["🩺 <b>Bot health</b>", ''];

	$webhook = ['ok' => false];
	if (!empty($tg)) {
		$webhook = $tg->request('getWebhookInfo', []);
	}
	if (!empty($webhook['ok']) && !empty($webhook['result'])) {
		$r = $webhook['result'];
		$url = $r['url'] ?? '';
		$pending = $r['pending_update_count'] ?? 0;
		$last_err = $r['last_error_message'] ?? '';
		$lines[] = "🌐 Webhook: ".($url !== '' ? '<code>'.h($url).'</code>' : '<i>yo\'q</i>');
		$lines[] = "📥 Pending updates: <b>{$pending}</b>";
		if ($last_err !== '') {
			$lines[] = "⚠️ Last error: ".h($last_err);
		}
	} else {
		$lines[] = "🌐 Webhook: ❌ ma'lumot olinmadi";
	}

	$pid_file = 'crone.pid';
	$crone_ok = false;
	if (file_exists($pid_file)) {
		$pid = intval(trim(@file_get_contents($pid_file)));
		if ($pid > 0 && file_exists("/proc/{$pid}")) {
			$crone_ok = true;
			$lines[] = "⏱ Crone: 🟢 ishlayapti (pid {$pid})";
		} else {
			$lines[] = "⏱ Crone: 🔴 pid fayl bor, lekin process yo'q";
		}
	} else {
		$lines[] = "⏱ Crone: 🔴 crone.pid yo'q";
	}

	$env_url = '';
	if (file_exists('.env')) {
		foreach (file('.env') as $line) {
			if (strpos($line, 'WEBHOOK_URL=') === 0) {
				$env_url = trim(substr($line, strlen('WEBHOOK_URL=')));
			}
		}
	}
	if ($env_url !== '') {
		$lines[] = "🔗 Tunnel/URL (.env): <code>".h($env_url)."</code>";
	}

	$opb = test_opb_connection();
	$lines[] = "🔌 OpenBudget: ".($opb['ok'] ? '🟢' : '🔴');
	$lines[] = "🗄 Loyiha: <code>".h(trim((string)@file_get_contents('data/porjectid.dat')))."</code>";
	$lines[] = "🚦 Vote limit/kun: <b>".get_vote_rate_limit()."</b>";
	$lines[] = "💵 Min yechish: <b>".get_min_withdraw()."</b>";

	return implode("\n", $lines);
}

function user_votes_today_count($chat_id) {
	$start = strtotime('today');
	$n = 0;
	$phone = getUserConfig($chat_id, 'phone');
	foreach (get_votes() as $v) {
		$t = intval($v['time'] ?? 0);
		if ($t < $start) continue;
		if (!empty($v['chat_id']) && strval($v['chat_id']) === strval($chat_id)) {
			$n++;
		} elseif ($phone && !empty($v['phone']) && clear_phone($v['phone']) === clear_phone($phone)) {
			$n++;
		}
	}
	// also track per-user counter in profile for votes without phone match
	$counter_day = getUserConfig($chat_id, 'vote_day');
	$today = date('Y-m-d');
	if ($counter_day === $today) {
		$n = max($n, intval(getUserConfig($chat_id, 'vote_day_count')));
	}
	return $n;
}

function rate_limit_votes_ok($chat_id) {
	$limit = get_vote_rate_limit();
	return user_votes_today_count($chat_id) < $limit;
}

function bump_user_vote_day($chat_id) {
	$today = date('Y-m-d');
	$day = getUserConfig($chat_id, 'vote_day');
	$count = ($day === $today) ? intval(getUserConfig($chat_id, 'vote_day_count')) : 0;
	setUserConfig($chat_id, 'vote_day', $today);
	setUserConfig($chat_id, 'vote_day_count', strval($count + 1));
}

function parse_schedule_time($text) {
	$text = trim($text);
	$ts = strtotime($text);
	if ($ts === false) return false;
	if ($ts <= time()) return false;
	return $ts;
}
