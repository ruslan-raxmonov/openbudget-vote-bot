<?php

function setUserConfig($chat_id='', $key='', $value='') {
	$file = 'users/'.$chat_id.'.json';
    if (file_exists( $file )) {
		$user_data = file_get_contents( $file );
		$user_data = json_decode( $user_data, TRUE );
	}else{
		$user_data = [];
	}
	$user_data[$key] = $value; 
	write_file( $file, json_encode( $user_data ) );

	return TRUE;
}

function getUserConfig($chat_id='', $key='') {
	$file = 'users/'.$chat_id.'.json';
	if (file_exists( $file )) {
		$user_data = file_get_contents( $file );
		$user_data = json_decode( $user_data, TRUE );
	}else{
        $user_data = [];
    }

	if (array_key_exists($key, $user_data)) {
        return $user_data[$key];
    }

	return FALSE;
}

function write_file( $path, $data, $mode = 'wb') {
	if ( ! $fp = @fopen( $path, $mode ) ) return FALSE;

	flock( $fp, LOCK_EX );

	for ( $result = $written = 0, $length = strlen( $data ); $written < $length; $written += $result ) {
		if ( ( $result = fwrite( $fp, substr( $data, $written ) ) ) === FALSE ) break;
	}

	flock( $fp, LOCK_UN );
	fclose( $fp );

	return is_int( $result );
}

function getPagination( $query, $current, $maxpage, $type ) {
    $q = $query;
    $keys = [];
    if ($current>0) $keys[] = ['text' => "◀️ Avvalgi", 'callback_data' => http_build_query([$type => $q, 'prev' => strval(($current-1))])];
    if ($current != $maxpage-1)  $keys[] = ['text' => "Keyingi ▶️", 'callback_data' => http_build_query([$type => $q, 'next' => strval(($current+1))])];
    //if ($current<$maxpage) $keys[] = ['text' => strval($maxpage).'»', 'callback_data' => strval($maxpage)];
	return [$keys];
}

function user($user, $users_count) {
	$message = "";
	foreach($user as $k => $v){ $user[$k] = htmlentities($v);};
	if ( !empty( $user['id'] ) ) {
    	$message .= "🆔 <a href=\"tg://user?id={$user['id']}\">{$user['id']}</a>".PHP_EOL;
    	$message .= str_repeat("-", 40).PHP_EOL;
    }
	if ( !empty( $user['first_name'] ) ) {
    	$message .= "▫️ {$user['first_name']}".PHP_EOL;   
	}
    if ( !empty( $user['last_name'] ) ) {
    	$message .= "▫️ {$user['last_name']}".PHP_EOL;
    }
    if ( !empty( $user['username'] ) ) {
    	$message .= "▫️ @{$user['username']}".PHP_EOL;
    }
    if ( !empty( $user['lastmessage'] ) || !empty( $user['lastaction'] ) ) {
    	$message .= PHP_EOL.str_repeat("-", 40).PHP_EOL;
    }
    if ( !empty( $user['lastmessage'] ) ) {
    	$message .= "💬 {$user['lastmessage']}".PHP_EOL;
	}
    if ( !empty( $user['lastsection'] ) ) {
        $message .= "🔌 {$user['lastsection']}".PHP_EOL;
        }

    if ( !empty( $user['lastaction'] ) ) {
    	$lastaction = date("Y-m-d | H:i:s", $user['lastaction']);
        $message .= "🕐 {$lastaction}".PHP_EOL;
	}

	$uc = getUserConfig( $user['id'], 'balance');
	if (empty($uc)) $uc = "0";
    $message .= "💰 ".$uc.PHP_EOL;

    $votes = getUserConfig( $user['id'], 'votes');
	if (empty($votes)) $votes = "0";
    $message .= "🗣 ".$votes.PHP_EOL;

    $ref = getUserConfig( $user['id'], 'referals');
	if (empty($ref)) $ref = "0";

	$message .= "🔗 ".$ref.PHP_EOL;

	$message .= str_repeat("-", 40);
	$message .= PHP_EOL."👥 Jami:" . " {$users_count}";
	error_log($message);
	return $message;
}

function owner($user, $users_count) {
	$message = "";
	foreach($user as $k => $v){ $user[$k] = htmlentities($v);};
	if ( !empty( $user['id'] ) ) {
    	$message .= "🆔 <a href=\"tg://user?id={$user['id']}\">{$user['id']}</a>".PHP_EOL;
    	$message .= str_repeat("-", 40).PHP_EOL;
    }
	if ( !empty( $user['first_name'] ) ) {
    	$message .= "▫️ {$user['first_name']}".PHP_EOL;   
	}
    if ( !empty( $user['last_name'] ) ) {
    	$message .= "▫️ {$user['last_name']}".PHP_EOL;
    }
    if ( !empty( $user['username'] ) ) {
    	$message .= "▫️ @{$user['username']}".PHP_EOL;
    }

	$message .= str_repeat("-", 40);
	$message .= PHP_EOL."👥 Jami:" . " {$users_count}";
	error_log($message);
	return $message;
}

function get_users($all=FALSE) {
    global $owners;
    $users = glob('users/*.json');
    $temp_users = [];
    foreach ($users as $user) {
        $fileName = basename($user);
        $chat_id = str_replace('.json', '', $fileName);
        if (!$all) {
        	if ( in_array( $chat_id, $owners ) ) continue;
        }
        if(file_exists($user)){
            $user = file_get_contents($user);
            $user = json_decode($user, TRUE);
            $user['id'] = $chat_id;
            $temp_users[] = $user;
            
        }
    }

    usort($temp_users, function( $a, $b ) {
    	if(empty($a['lastaction'])) $a['lastaction'] = 0;
    	if(empty($b['lastaction'])) $b['lastaction'] = 0;
    	return $b['lastaction'] <=> $a['lastaction'];
	});
    
    return $temp_users;
}

function get_votes(){
	global $config;
    $votes = glob('votes/*.json');
    $temp_votes = [];
    foreach ($votes as $vote) {
        if(file_exists($vote)){
            $filename = $vote;
            $vote = file_get_contents($vote);
            $vote = json_decode($vote, TRUE);
            $vote['filename'] = $filename;
            $temp_votes[] = $vote; 
        }
    }

    usort($temp_votes, function( $a, $b ) {
    	if(empty($a['time'])) $a['time'] = 0;
    	if(empty($b['time'])) $b['time'] = 0;
    	return $b['time'] <=> $a['time'];
	});
    
    return $temp_votes;
}

function vote($vote, $applications_count) {
	$users = get_users(TRUE);
	$user = [];
	foreach ($users as $u) {
		if ($u['id'] == $vote['chat_id']) {
			$user = $u;
			break;	
		}
	}

	$message = "";
	if ( !empty( $user['id'] ) ) {
    	$message .=  "🆔 <a href=\"tg://user?id={$user['id']}\">{$user['id']}</a>".PHP_EOL;
    	$message .= str_repeat("-", 40).PHP_EOL;
    }
	if ( !empty( $user['first_name'] ) ) {
    	$message .= "▫️ {$user['first_name']}".PHP_EOL;   
	}
    if ( !empty( $user['last_name'] ) ) {
    	$message .= "▫️ {$user['last_name']}".PHP_EOL;
    }
    if ( !empty( $user['username'] ) ) {
    	$message .= "▫️ @{$user['username']}".PHP_EOL;
    }

    $message .= str_repeat("-", 40).PHP_EOL;
    $message .= "🕐 ".date("Y-m-d | H:i:s", $vote['time']).PHP_EOL;
    $message .= str_repeat("-", 40).PHP_EOL;
    
    $message .= "📞 ".format_phone($vote['phone']).PHP_EOL;

    $uc = getUserConfig( $user['id'], 'balance');
	if (empty($uc)) $uc = "0";
    $message .= "💰 ".$uc.PHP_EOL;

    $votes = getUserConfig( $user['id'], 'votes');
	if (empty($votes)) $votes = "0";
    $message .= "🗣 ".$votes.PHP_EOL;

	$message .= str_repeat("-", 40);
	$message .= PHP_EOL. "📝 Jami: {$applications_count}";
	return $message;
}



function add_vote($data=[]) {
	global $config, $tg;
	$fileName = 'votes/' . md5( generate_uuid() . time() ).'.json';
	if (!file_exists($fileName)) {
		file_put_contents($fileName, json_encode($data));
		return TRUE;
	}

	return FALSE;
	
}

function check_phonenumber($phone){
	global $config;
    $votes = glob('votes/*.json');
    $temp_votes = [];
    foreach ($votes as $vote) {
        if(file_exists($vote)){
            $filename = $vote;
            $vote = file_get_contents($vote);
            $vote = json_decode($vote, TRUE);
            if ($vote['phone'] == $phone) {
            	return TRUE;
            }
        }
    }
    return FALSE;
}

function get_applications($del=FALSE) {
	global $config;
    $apps = glob('requests/*.json');
    $temp_applications = [];
    foreach ($apps as $app) {
        if(file_exists($app)){
            $filename = $app;
            $app = file_get_contents($app);
            $app = json_decode($app, TRUE);
            $app['filename'] = $filename;
            if($del){
        		if (intval($app['time']) == intval($del)) {
        			@unlink($filename);
        		}
        	}else{
        		$temp_applications[] = $app;
        	}    
        }
    }

    usort($temp_applications, function( $a, $b ) {
    	if(empty($a['time'])) $a['time'] = 0;
    	if(empty($b['time'])) $b['time'] = 0;
    	return $b['time'] <=> $a['time'];
	});
    
    return $temp_applications;
}
function application($application, $applications_count) {
	$users = get_users(TRUE);
	$user = [];
	foreach ($users as $u) {
		if ($u['id'] == $application['chat_id']) {
			$user = $u;
			break;	
		}
	}

	$message = "";
	if ( !empty( $user['id'] ) ) {
    	$message .=  "🆔 <a href=\"tg://user?id={$user['id']}\">{$user['id']}</a>".PHP_EOL;
    	$message .= str_repeat("-", 40).PHP_EOL;
    }
	if ( !empty( $user['first_name'] ) ) {
    	$message .= "▫️ {$user['first_name']}".PHP_EOL;   
	}
    if ( !empty( $user['last_name'] ) ) {
    	$message .= "▫️ {$user['last_name']}".PHP_EOL;
    }
    if ( !empty( $user['username'] ) ) {
    	$message .= "▫️ @{$user['username']}".PHP_EOL;
    }

    $message .= str_repeat("-", 40).PHP_EOL;
    $message .= "🕐 ".date("Y-m-d | H:i:s", $application['time']).PHP_EOL;
    $message .= str_repeat("-", 40).PHP_EOL;
    
    $message .= "🆔 ".$application['text'].PHP_EOL;

    $amount = intval($application['amount'] ?? 0);
    if ($amount > 0) {
    	$message .= "💵 So'rov: ".$amount." so'm".PHP_EOL;
    }

    $uc = getUserConfig( $user['id'], 'balance');
	if (empty($uc)) $uc = "0";
    $message .= "💰 ".$uc.PHP_EOL;

	$message .= str_repeat("-", 40);
	$message .= PHP_EOL. "📝 Jami: {$applications_count}";
	return $message;
}

function addRequest($data=[]) {
	global $config, $tg;
	$fileName = 'requests/' . $data['chat_id'].'.json';
	if (!file_exists($fileName)) {
		if (!isset($data['amount'])) {
			$data['amount'] = intval(getUserConfig($data['chat_id'], 'balance'));
		}
		file_put_contents($fileName, json_encode($data));
		notify_admins_new_withdraw($data);
		return TRUE;
	}

	return FALSE;
}

function generate_uuid() {
    return sprintf( '%04x%04x%04x',
        mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff )
    );
}

function clear_phone( $number ) {
  return preg_replace( '/\D/', '',  $number );
}

function validate_phone( $number ) {
  return  boolval( preg_match( "/^998(90|91|93|94|95|97|98|99|33|88)[0-9]{7}$/", $number ) );
}

function format_phone( $number ) {
    return preg_replace( '/^(998)(90|91|93|94|95|97|98|99|33|88)([0-9]{3})([0-9]{2})([0-9]{2})$/', '+$1 ($2) $3-$4-$5', $number );
}

function api($method, $data = []){
	static $opb_loaded = false;
	if (!is_array($data)) {
		$data = [];
	}

	$proxy = getenv('OPB_PROXY_URL') ?: ($_ENV['OPB_PROXY_URL'] ?? '');
	$proxy = rtrim(trim($proxy), '/');
	if ($proxy !== '') {
		return api_via_proxy($proxy, $method, $data);
	}

	if (!$opb_loaded) {
		require_once dirname(__FILE__) . '/opb.php';
		$opb_loaded = true;
	}

	return opb_dispatch($method, $data);
}

function api_via_proxy($proxy_url, $method, $data = []) {
	$url = $proxy_url . (strpos($proxy_url, '?') === false ? '?method=' : '&method=') . rawurlencode($method);
	$secret = getenv('OPB_PROXY_SECRET') ?: ($_ENV['OPB_PROXY_SECRET'] ?? '');
	$payload = json_encode($data);
	if ($payload === false) {
		$payload = '{}';
	}
	$headers = [
		'Content-Type: application/json',
		'Accept: application/json',
	];
	if ($secret !== '') {
		$headers[] = 'X-OPB-Proxy-Secret: ' . $secret;
	}

	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, FALSE);
	curl_setopt($ch, CURLOPT_POST, true);
	curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
	curl_setopt($ch, CURLOPT_TIMEOUT, 45);
	$response = curl_exec($ch);
	$errno = curl_errno($ch);
	$error = curl_error($ch);
	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$content_type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
	curl_close($ch);

	if ($errno) {
		$msg = "OPB proxy: $error";
		if (stripos($error, 'timeout') !== false || stripos($error, 'Could not resolve') !== false) {
			$msg .= "\n\n💡 Proxy tunnel o'chgan bo'lishi mumkin. Lokalda: ./run_opb_proxy.sh";
		}
		return ['code' => 0, 'data' => ['detail' => $msg]];
	}

	$body = is_string($response) ? trim($response) : '';
	// Strip UTF-8 BOM / PHP warnings before JSON
	if ($body !== '' && substr($body, 0, 3) === "\xEF\xBB\xBF") {
		$body = substr($body, 3);
	}
	if ($body !== '' && ($body[0] === '<' || stripos($body, 'Warning:') === 0 || stripos($body, 'Fatal error') !== false)) {
		$snip = mb_substr(preg_replace('/\s+/', ' ', strip_tags($body)), 0, 120);
		return ['code' => $code ?: 0, 'data' => ['detail' => "OPB proxy HTML/xato (HTTP $code): ".$snip]];
	}

	$decoded = json_decode($body, true);
	if (!is_array($decoded)) {
		$snip = mb_substr(preg_replace('/\s+/', ' ', $body), 0, 120);
		return ['code' => $code ?: 0, 'data' => [
			'detail' => 'OPB proxy invalid JSON (HTTP '.$code.
				($content_type ? ', '.$content_type : '').
				'): '.($snip !== '' ? $snip : 'empty body'),
		]];
	}
	if (isset($decoded['code']) && array_key_exists('data', $decoded)) {
		return $decoded;
	}
	return ['code' => $code ?: 200, 'data' => $decoded];
}

function opb_error_message($data, $fallback = '') {
	if (!is_array($data)) {
		return $fallback ?: "⚠️ OpenBudget bilan bog'lanishda xatolik. Keyinroq urinib ko'ring.";
	}

	$raw = '';
	if (!empty($data['data']['detail']) && is_string($data['data']['detail'])) {
		$raw = $data['data']['detail'];
	} elseif (!empty($data['data']['message']) && is_string($data['data']['message'])) {
		$raw = $data['data']['message'];
	} elseif (!empty($data['data']['error']) && is_string($data['data']['error'])) {
		$raw = $data['data']['error'];
	}

	if ($raw !== '') {
		$lower = mb_strtolower($raw, 'UTF-8');
		if (
			stripos($raw, 'openbudget.uz') !== false
			&& (stripos($raw, 'timeout') !== false || stripos($raw, 'Failed to connect') !== false)
		) {
			$proxy = getenv('OPB_PROXY_URL') ?: ($_ENV['OPB_PROXY_URL'] ?? '');
			if (trim($proxy) === '') {
				return "⚠️ Server openbudget.uz ga ulanmaydi (timeout).\n\n"
					. "Alwaysdata uchun <b>OPB_PROXY_URL</b> kerak.\n"
					. "Lokal kompyuterda: <code>./run_opb_proxy.sh</code>\n"
					. "Keyin .env ga proxy URL va SECRET kiriting.";
			}
			return "⚠️ OpenBudget proxy ishlamayapti (tunnel o'chgan bo'lishi mumkin).\n\n"
				. "Lokalda qayta: <code>./run_opb_proxy.sh</code>";
		}
		if (
			mb_strpos($lower, 'фойдаланувчи маълумотлари топилмади') !== false
			|| mb_strpos($lower, 'user') !== false && mb_strpos($lower, 'not found') !== false
			|| mb_strpos($lower, 'телефон рақам') !== false && mb_strpos($lower, 'топилмади') !== false
		) {
			return "⚠️ Bu telefon raqam OpenBudget tizimida ro'yxatdan o'tmagan.\n\n"
				. "Hozirgi API login uchun mo'ljallangan. Ovoz berish uchun admin panelidan to'g'ri loyiha UUID manzilini kiriting "
				. "(openbudget.uz dagi loyiha havolasidagi ID).";
		}
		if (!empty($data['data']['invalid_args']['error_code']) && $data['data']['invalid_args']['error_code'] === 'WRONG_CAPTCHA') {
			return "❌ Captcha noto'g'ri kiritildi. Qayta urinib ko'ring yoki \"🔄 Yangi captcha\" bosing.";
		}
		return '⚠️ ' . $raw;
	}

	if (!empty($data['data']['invalid_args']['error_code'])) {
		$code = $data['data']['invalid_args']['error_code'];
		if ($code === 'WRONG_CAPTCHA') {
			return "❌ Captcha noto'g'ri kiritildi. Qayta urinib ko'ring yoki \"🔄 Yangi captcha\" bosing.";
		}
	}

	return $fallback ?: "⚠️ OpenBudget bilan bog'lanishda xatolik. Keyinroq urinib ko'ring.";
}

function save_captcha_image($base64_image, $chat_id) {
	$dir = dirname(__FILE__) . '/tmp';
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}

	$image = base64_decode($base64_image, true);
	if ($image === false || $image === '') {
		return false;
	}

	$suffix = preg_replace('/\D/', '', (string)$chat_id);
	$rawPath = $dir . '/captcha_' . $suffix . '_raw.jpg';
	$path = $dir . '/captcha_' . $suffix . '.jpg';
	if (file_put_contents($rawPath, $image) === false) {
		return false;
	}

	if (function_exists('imagecreatefromstring')) {
		$img = @imagecreatefromstring($image);
		if ($img !== false) {
			imagejpeg($img, $path, 92);
			imagedestroy($img);
			@unlink($rawPath);
			return file_exists($path) ? $path : false;
		}
	}

	$convert = trim((string) shell_exec('command -v convert 2>/dev/null'));
	if ($convert !== '') {
		$cmd = escapeshellarg($convert) . ' '
			. escapeshellarg($rawPath)
			. ' -strip -quality 92 '
			. escapeshellarg($path)
			. ' 2>/dev/null';
		shell_exec($cmd);
		@unlink($rawPath);
		if (file_exists($path) && filesize($path) > 0) {
			return $path;
		}
	}

	@rename($rawPath, $path);
	return file_exists($path) ? $path : false;
}

function h($text) {
	return htmlspecialchars((string)$text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function kb_btn($text, $style = null, $extra = []) {
	$btn = array_merge(['text' => $text], $extra);
	if ($style) {
		$btn['style'] = $style;
	}
	return $btn;
}

function user_menu_keyboard() {
	return [
		[ kb_btn('🗳️ Ovoz berish', 'primary') ],
		[ kb_btn('💰 Hisobim', 'success'), kb_btn('💳 Pul yechish', 'danger') ],
		[ kb_btn('🔗 Taklif qilish', 'primary'), kb_btn('🏆 TOP 10', 'success') ],
	];
}

function admin_menu_keyboard() {
	return [
		[ kb_btn('📊 Statistika', 'primary'), kb_btn('💰 Moliya', 'success') ],
		[ kb_btn('🏦 Murojaatlar', 'danger'), kb_btn('📜 Tarix', 'primary') ],
		[ kb_btn('🔍 User qidiruv', 'primary'), kb_btn('👨‍👩‍👧 Foydalanuvchilar') ],
		[ kb_btn('🗣 Ovozlar', 'primary'), kb_btn('📈 Kunlik', 'success') ],
		[ kb_btn('🔗 Duplicate'), kb_btn('🧪 OPB test', 'primary') ],
		[ kb_btn('📝 Matn'), kb_btn('🗄 Loyiha', 'primary') ],
		[ kb_btn('💴 Ovoz summasi', 'success'), kb_btn('💶 Ref summasi', 'success') ],
		[ kb_btn('💵 Min yechish'), kb_btn('🚦 Vote limit') ],
		[ kb_btn('✍️ Bildirishnoma', 'primary'), kb_btn('📅 Reja') ],
		[ kb_btn('📡 Progress'), kb_btn('🟢 Holat', 'success') ],
		[ kb_btn('📁 Excel', 'primary'), kb_btn('📁 Yechish Excel') ],
		[ kb_btn('🩺 Health'), kb_btn('💾 Backup', 'primary') ],
		[ kb_btn('📋 Audit'), kb_btn('👨‍💻 Adminlar') ],
		[ kb_btn('🗑 Tozalash', 'danger') ],
		[ kb_btn('🏠 Asosiy menyu', 'danger') ],
	];
}

function admin_stats_text() {
	$s = bot_stats();
	$notify = ($s['notify'] === 'on') ? '🟢 Yoqilgan' : '🔴 O\'chirilgan';
	$project = $s['project'] !== '' ? $s['project'] : 'kiritilmagan';
	$today_votes = votes_today();
	$today_wd = withdrawals_today_count();
	return "⚙️ <b>Admin panel</b>\n\n"
		. "👥 Foydalanuvchilar: <b>{$s['users']}</b>\n"
		. "🗣 Ovozlar: <b>{$s['votes']}</b> (bugun: <b>{$today_votes}</b>)\n"
		. "🏦 Murojaatlar: <b>{$s['apps']}</b> (bugun yechilgan: <b>{$today_wd}</b>)\n"
		. "⏳ Navbat: <b>{$s['queue']}</b>\n"
		. "📢 Holat: <b>{$notify}</b>\n"
		. "💴 Ovoz: <b>{$s['vote_pay']}</b> so'm\n"
		. "💶 Referal: <b>{$s['ref_pay']}</b> so'm\n"
		. "💵 Min yechish: <b>".get_min_withdraw()."</b> so'm\n"
		. "🗄 Loyiha: <code>{$project}</code>\n\n"
		. "👇 Admin tugmalaridan kerakli bo'limni tanlang.";
}

function top_users_html($limit = 10) {
	$users = get_users(TRUE);
	usort($users, function($a, $b) {
		$av = intval($a['votes'] ?? 0);
		$bv = intval($b['votes'] ?? 0);
		if ($av === $bv) {
			return intval($b['balance'] ?? 0) <=> intval($a['balance'] ?? 0);
		}
		return $bv <=> $av;
	});
	$users = array_slice($users, 0, $limit);
	if (count($users) === 0) {
		return '<b>🏆 TOP 10 eng faol foydalanuvchilar</b>
<p>Hali reyting uchun ma\'lumot yo\'q.</p>
<tg-button-row align="center">
  <tg-button type="callback_data" style="primary" data="user_act=vote">🗳️ Ovoz berish</tg-button>
</tg-button-row>';
	}

	$medals = ['🥇','🥈','🥉'];
	$blocks = ['<b>🏆 TOP 10 eng faol foydalanuvchilar</b>'];
	foreach ($users as $i => $u) {
		$rank = $i + 1;
		$prefix = $medals[$i] ?? ($rank . '.');
		$name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
		if ($name === '') {
			$name = !empty($u['username']) ? '@'.$u['username'] : ('ID '.$u['id']);
		}
		$votes = intval($u['votes'] ?? 0);
		$balance = intval($u['balance'] ?? 0);
		$blocks[] = '<blockquote>'.$prefix.' <b>'.h($name).'</b> — '.$votes.' ovoz · '.$balance.' so\'m</blockquote>';
	}

	$blocks[] = '<tg-button-row align="center">
  <tg-button type="callback_data" style="primary" data="user_act=vote">🗳️ Ovoz berish</tg-button>
</tg-button-row>';

	return implode("\n", $blocks);
}

function register_bot_commands($tg, $owners = []) {
	// Default menu: faqat /start (eski /stats ni olib tashlaydi)
	$tg->delete_my_commands();
	$tg->set_my_commands([
		['command' => 'start', 'description' => 'Botni ishga tushirish'],
	]);

	foreach ($owners as $oid) {
		$oid = trim(strval($oid));
		if ($oid === '' || !ctype_digit($oid)) {
			continue;
		}
		$tg->set_my_commands(
			[
				['command' => 'start', 'description' => 'Botni ishga tushirish'],
				['command' => 'admin', 'description' => 'Admin panel'],
			],
			['type' => 'chat', 'chat_id' => intval($oid)]
		);
	}
	return true;
}

function bot_stats() {
	return [
		'users' => count(get_users(TRUE)),
		'votes' => count(get_votes()),
		'apps' => count(get_applications()),
		'owners' => count(explode('|', trim((string)@file_get_contents('data/owners.dat')))),
		'queue' => message_status('count'),
		'notify' => message_status(),
		'vote_pay' => intval(@file_get_contents('data/vote_payment.dat')),
		'ref_pay' => intval(@file_get_contents('data/ref_payment.dat')),
		'project' => trim((string)@file_get_contents('data/porjectid.dat')),
	];
}

function admin_dashboard_html() {
	$s = bot_stats();
	$notify = ($s['notify'] === 'on') ? '🟢 Yoqilgan' : '🔴 O\'chirilgan';
	$project = $s['project'] !== '' ? h($s['project']) : '<i>kiritilmagan</i>';

	return '<b>⚙️ Admin panel</b>
<p>Tezkor ko\'rsatkichlar va amallar. Asosiy menyu pastdagi tugmalarda qoladi.</p>

<blockquote>👥 Foydalanuvchilar: <b>'.$s['users'].'</b>
🗣 Ovozlar: <b>'.$s['votes'].'</b>
🏦 Murojaatlar: <b>'.$s['apps'].'</b>
⏳ Navbat: <b>'.$s['queue'].'</b>
📢 Holat: <b>'.$notify.'</b>
💴 Ovoz: <b>'.$s['vote_pay'].'</b> so\'m
💶 Referal: <b>'.$s['ref_pay'].'</b> so\'m
🗄 Loyiha: '.$project.'</blockquote>

<tg-button-row>
  <tg-button type="callback_data" style="primary" data="admin_act=votes">🗣 Ovozlar</tg-button>
  <tg-button type="callback_data" style="primary" data="admin_act=apps">🏦 Murojaatlar</tg-button>
</tg-button-row>
<tg-button-row>
  <tg-button type="callback_data" data="admin_act=users">👨‍👩‍👧 Userlar</tg-button>
  <tg-button type="callback_data" data="admin_act=owners">👨‍💻 Adminlar</tg-button>
</tg-button-row>
<tg-button-row>
  <tg-button type="callback_data" style="success" data="admin_act=status">🟢 Holat</tg-button>
  <tg-button type="callback_data" data="admin_act=notify">✍️ Bildirishnoma</tg-button>
</tg-button-row>
<tg-button-row>
  <tg-button type="callback_data" data="admin_act=excel">📁 Excel</tg-button>
  <tg-button type="callback_data" style="danger" data="admin_act=clear_ask">🗑 Tozalash</tg-button>
</tg-button-row>
<tg-button-row>
  <tg-button type="callback_data" data="admin_act=project">🗄 Loyiha</tg-button>
  <tg-button type="callback_data" data="admin_act=vote_pay">💴 Ovoz</tg-button>
  <tg-button type="callback_data" data="admin_act=ref_pay">💶 Ref</tg-button>
</tg-button-row>
<tg-button-row align="center">
  <tg-button type="callback_data" style="link" data="admin_act=refresh">🔄 Yangilash</tg-button>
</tg-button-row>';
}

function admin_status_html() {
	$count = message_status('count');
	$status = (message_status() == 'on') ? '🟢 Yoqilgan' : '🔴 O\'chirilgan';
	return '<b>📢 Bildirishnoma holati</b>
<blockquote>Holat: <b>'.$status.'</b>
Navbatdagi xabarlar: <b>'.$count.'</b></blockquote>
<tg-button-row>
  <tg-button type="callback_data" style="success" data="status=on">🟢 Yoqish</tg-button>
  <tg-button type="callback_data" data="status=check">🔄 Tekshirish</tg-button>
  <tg-button type="callback_data" style="danger" data="status=off">🔴 O\'chirish</tg-button>
</tg-button-row>
<tg-button-row align="center">
  <tg-button type="callback_data" style="danger" data="clear=true">🗑 Navbatni tozalash</tg-button>
</tg-button-row>';
}

function admin_excel_html($url) {
	$url = h($url);
	return '<b>📁 Excel eksport</b>
<p>Ovozlar ro\'yxatini yuklab olish uchun havola:</p>
<blockquote>'.$url.'</blockquote>
<tg-button-row>
  <tg-button type="url" style="primary" url="'.$url.'">Ochish</tg-button>
  <tg-button type="copy_text" text="'.$url.'">Nusxa olish</tg-button>
</tg-button-row>';
}

function admin_clear_votes_html() {
	return '<b>🗑 Ovozlarni tozalash</b>
<p>Bu amal barcha saqlangan ovozlarni o\'chiradi. Davom etasizmi?</p>
<tg-button-row>
  <tg-button type="callback_data" style="danger" data="clearvote=yes">✅ Ha, tozalash</tg-button>
  <tg-button type="callback_data" style="primary" data="admin_act=refresh">❌ Bekor</tg-button>
</tg-button-row>';
}

function user_balance_html($balance) {
	$balance = h($balance);
	$min = get_min_withdraw();
	return '<b>💰 Hisobingiz</b>
<blockquote>Mablag\': <b>'.$balance.' so\'m</b>
Minimal yechish: <b>'.$min.' so\'m</b></blockquote>
<tg-button-row>
  <tg-button type="callback_data" style="danger" data="user_act=withdraw">💳 Pul yechish</tg-button>
  <tg-button type="callback_data" style="primary" data="user_act=ref">🔗 Taklif qilish</tg-button>
</tg-button-row>';
}

function user_referral_html($chat_id, $ref_count, $ref_payment) {
	$link = 'https://t.me/newopenbujet_bot?start=' . rawurlencode((string)$chat_id);
	return '<b>🔗 Taklif qilish</b>
<p>Do\'stlaringizni taklif qiling — har bir referal uchun <b>'.h($ref_payment).' so\'m</b>.</p>
<blockquote>Qo\'shilganlar: <b>'.h($ref_count).'</b>
Havola:
'.$link.'</blockquote>
<tg-button-row align="center">
  <tg-button type="copy_text" style="primary" text="'.$link.'">📋 Havolani nusxalash</tg-button>
</tg-button-row>';
}

function message_status($set=FALSE){
	if ($set == 'count') {
		return count(
			glob("notifications/*.{json}",GLOB_BRACE)
		);
	}

	$status_file = dirname(__FILE__).'/data/status.dat';
	
	if (in_array($set, ['on', 'off'])) {
		file_put_contents($status_file, $set);
		return $set;
	}

	if ( file_exists($status_file) ) {
		return file_get_contents($status_file);
	}

	return 'on';
}

function add_notifications($message) {
	$users = get_users(TRUE);
	$users_count = count( $users );
	if ($users_count == 0) return FALSE;

	foreach ($users as $user) {
		$message['chat_id'] = $user['id'];
    	$id = 'notifications/' . md5( generate_uuid() . time() . $user['id'] ).'.json';
		file_put_contents($id, json_encode($message));
		usleep(2);
	}

	return TRUE;
}

function clear_notification(){
	array_map( 'unlink', array_filter((array) glob("notifications/*") ) );
}

function clear_votes(){
	array_map( 'unlink', array_filter((array) glob("votes/*") ) );
}

function get_url() {
	return $_SERVER["REQUEST_SCHEME"] . '://' . $_SERVER['HTTP_HOST'] .  dirname($_SERVER["PHP_SELF"]) . '/';
}

function to_xls($data, $filename){
	$fp = fopen($filename, "w+");
	$str = pack(str_repeat("s", 6), 0x809, 0x8, 0x0, 0x10, 0x0, 0x0); 
	fwrite($fp, $str);
	if (is_array($data) && !empty($data)){
	    $row = 0;
	    foreach (array_values($data) as $_data){
	        if (is_array($_data) && !empty($_data)){
	            if ($row == 0){
	                foreach (array_keys($_data) as $col => $val){
	                    _xlsWriteCell($row, $col, $val, $fp);
	                }
	                $row++;
	            }
	            foreach (array_values($_data) as $col => $val){
	                _xlsWriteCell($row, $col, $val, $fp);
	            }
	            $row++;
	        }
	    }
	}
	$str = pack(str_repeat("s", 2), 0x0A, 0x00);
	fwrite($fp, $str);
	fclose($fp);
}

function _xlsWriteCell($row, $col, $val, $fp){
	if (is_float($val) || is_int($val)){
	    $str  = pack(str_repeat("s", 5), 0x203, 14, $row, $col, 0x0);
	    $str .= pack("d", $val);
	} else {
	    $l    = strlen($val);
	    $str  = pack(str_repeat("s", 6), 0x204, 8 + $l, $row, $col, 0x0, $l);
	    $str .= $val;
	}
	fwrite($fp, $str);
}