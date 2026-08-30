<?php

/*uopz_allow_exit(true);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
ini_set("error_log", "php-error.log");
error_reporting(E_ALL);*/

date_default_timezone_set('Asia/Tashkent');

$owners = explode('|', file_get_contents('data/owners.dat'));
$application = file_get_contents('data/porjectid.dat');
$description = file_get_contents('data/description.dat');
$vote_payment = intval(file_get_contents('data/vote_payment.dat'));
$ref_payment = intval(file_get_contents('data/ref_payment.dat'));

include 'Telegram.php';
include 'functions.php';
include 'admin_features.php';
include 'env.php';
load_dotenv();
ensure_admin_dirs();

$tg = new Telegram([
	'token' => bot_token()
]);


$updates = $tg->get_webhookUpdates();

$startMessage = function($message = ""){
    global $owners, $tg, $description, $vote_payment;

    setUserConfig( $tg->get_chatId(), 'lastmessage', '/start' );
    setUserConfig( $tg->get_chatId(), 'admin_mode', '0' );

    if( empty( $message ) ){
    	$message = "{$description}\n\n💰 Har bir ovoz: <b>{$vote_payment} so'm</b>\n\n👇 Menyudan kerakli bo'limni tanlang.";
    }

	$tg->send_chatAction('typing')
		->set_replyKeyboard(user_menu_keyboard())
		->send_message( $message );
};

$votePrompt = function(){
	global $tg;

	setUserConfig( $tg->get_chatId(), 'lastmessage', 'vote' );
	$tg->send_chatAction('typing')->set_replyKeyboard([
		[ kb_btn('📲 Telefon raqamni yuborish', 'primary', ['request_contact' => true]) ],
		[ kb_btn('❌ Bekor qilish', 'danger') ],
	])->send_message( "<b>🗳️ Ovoz berish</b>\n\nTelefon raqamingizni yuboring yoki pastdagi tugmani bosing.\nSMS kod 3 daqiqa ichida keladi.\n\nNamuna: <em>919992543</em>" );
};

$showAdminPanel = function($extra = ''){
	global $tg, $owners;
	if ( ! in_array( $tg->get_chatId(), $owners ) ) {
		$tg->send_chatAction('typing')->send_message("⛔️ Bu buyruq faqat adminlar uchun.");
		return;
	}
	setUserConfig( $tg->get_chatId(), 'lastmessage', 'admin' );
	setUserConfig( $tg->get_chatId(), 'admin_mode', '1' );
	$message = admin_stats_text();
	if ($extra !== '') {
		$message = $extra . "\n\n" . $message;
	}
	$tg->send_chatAction('typing')
		->set_replyKeyboard(admin_menu_keyboard())
		->send_message($message);
};

$startCaptchaFlow = function( $phone ) {
    global $tg, $application;

    if (!rate_limit_votes_ok($tg->get_chatId())) {
    	$tg->send_chatAction('typing')->send_message(
    		"⚠️ Bugungi ovoz limiti tugadi.\nLimit: <b>".get_vote_rate_limit()."</b> ta / kun"
    	);
    	return;
    }

    if (check_phonenumber($phone)) {
    	$message = "⚠️ Bu raqam avval ovoz berish uchun ishlatilgan";
    	$tg->send_chatAction('typing')->send_message( $message );
    	return;
    }

    $data = api('captcha', []);
    if ( ($data['code'] ?? 0) != 200 || empty($data['data']['image']) || empty($data['data']['captchaKey']) ) {
    	$tg->send_chatAction('typing')->send_message( opb_error_message($data) );
    	return;
    }

    $path = save_captcha_image($data['data']['image'], $tg->get_chatId());
    if (!$path) {
    	$tg->send_chatAction('typing')->send_message( "❌ Captcha yuklanmadi. Qayta urinib ko'ring." );
    	return;
    }

    setUserConfig( $tg->get_chatId(), 'phone', $phone );
    setUserConfig( $tg->get_chatId(), 'captcha_key', $data['data']['captchaKey'] );
    setUserConfig( $tg->get_chatId(), 'lastmessage', 'captcha' );

    $tg->set_replyKeyboard([
    	['🔄 Yangi captcha'],
    	['❌ Bekor qilish']
    ]);
    $caption = "🔢 Rasmdagi raqamlarni kiriting\n\n<em>Agar o'qib bo'lmasa \"🔄 Yangi captcha\" bosing.</em>";
    $tg->send_chatAction('upload_photo');
    $photoResult = $tg->send_photo($path, $caption)->result();
    if (empty($photoResult['message_id'])) {
    	$docResult = $tg->send_document($path, $caption)->result();
    	if (empty($docResult['message_id'])) {
    		$error = $tg->result()['description'] ?? ($docResult['description'] ?? 'unknown error');
    		$tg->send_chatAction('typing')->send_message(
    			"❌ Captcha rasmini yuborib bo'lmadi. Qayta urinib ko'ring.\n\n<em>" .
    			htmlspecialchars($error) .
    			"</em>"
    		);
    	}
    }
    @unlink($path);
};

$completeVote = function( $phone ) {
    global $tg, $startMessage, $vote_payment;

    $uc = getUserConfig( $tg->get_chatId(), 'balance');
    if (empty($uc)) $uc = "0";
    $newbalance = strval( intval( $uc ) + $vote_payment );
    setUserConfig( $tg->get_chatId(), 'balance',  $newbalance);

    $votes = getUserConfig( $tg->get_chatId(), 'votes');
    if (empty($votes)) $votes = "0";
    setUserConfig( $tg->get_chatId(), 'votes', strval( intval( $votes ) + 1 ) );
    bump_user_vote_day($tg->get_chatId());

    add_vote([
    	'time' => time(),
    	'chat_id' => $tg->get_chatId(),
    	'phone' => $phone
    ]);

    setUserConfig( $tg->get_chatId(), 'otp_context', '' );
    setUserConfig( $tg->get_chatId(), 'captcha_key', '' );
    $startMessage("✅ Ovoz qabul qilindi.\nHisobdagi mablag': <b>{$newbalance} so'm</b>\n\n👉 Davom etish uchun <b>🗳️ Ovoz berish</b> tugmasini bosing.");
};

$applicationMessage = function(){
    global $tg, $config;
    $applications = get_applications();
    $applications_count = count($applications);
    if ( $applications_count == 0 ) {
        $tg->send_chatAction('typing')->send_message( '❌ Murojaatlar mavjud emas' );
        exit(1);
    }

    $application = application( $applications[0], $applications_count);
    $pagination = getPagination($applications[0]['time'], 0, $applications_count, 'app');
    array_unshift($pagination , [
        [
            'text' => '✅ Tasdiqlash',
            'callback_data' => 'app_s='.$applications[0]['chat_id']
        ],
        [
            'text' => '❌ Rad etish',
            'callback_data' => 'app_r='.$applications[0]['chat_id']
        ],
    ]);
    $tg->send_chatAction('typing')->set_inlineKeyboard($pagination)->send_message( $application );
};

$statusMessages = function(){
    global $tg;
    $tg->send_chatAction('typing')->send_rich_message(admin_status_html());
};

if (! empty( $updates ) ) {
	if (!empty($updates['message']['chat']['id'])) {
		$tg->set_chatId( $updates['message']['chat']['id'] );
	}

	if( ! empty( $updates['message']['text'] ) || $updates['message']['text'] == "0" ){
		
		$text = $updates['message']['text'];

		if (!empty( $updates['message']['chat']['first_name'] )){
			setUserConfig( $tg->get_chatId(), 'first_name', $updates['message']['chat']['first_name'] );
		}else{
			setUserConfig( $tg->get_chatId(), 'first_name', '');
		}
		if (!empty( $updates['message']['chat']['last_name'] )){
			setUserConfig( $tg->get_chatId(), 'last_name', $updates['message']['chat']['last_name'] );
		}else{
			setUserConfig( $tg->get_chatId(), 'last_name', '');
		}
		if (!empty( $updates['message']['chat']['username'] )){
			setUserConfig( $tg->get_chatId(), 'username', $updates['message']['chat']['username'] );
		}else{
			setUserConfig( $tg->get_chatId(), 'username', '');
		}

 		setUserConfig( $tg->get_chatId(), 'lastaction', time() );

 		if (is_banned($tg->get_chatId()) && !in_array($tg->get_chatId(), $owners) && $text != '/start') {
 			$tg->send_chatAction('typing')->send_message("🚫 Sizning akkauntingiz bloklangan.");
 			exit;
 		}

 		if (preg_match('/\/start (\d+)/', $text, $refmatches)) {
			if ($refmatches[1] != $tg->get_chatId() && !file_exists('referals/'.$tg->get_chatId())) {
				
				$uc = getUserConfig( $refmatches[1], 'balance');
				if (empty($uc)) $uc = "0";
				setUserConfig( $refmatches[1], 'balance', strval( intval( $uc ) + $ref_payment ) );

				$ref = getUserConfig( $refmatches[1], 'referals');
				if (empty($ref)) $ref = "0";
				setUserConfig( $refmatches[1], 'referals', strval( intval( $ref ) + 1 ) );
				file_put_contents('referals/'.$tg->get_chatId(), $refmatches[1]);
				$tg->send_chatAction('typing', $refmatches[1])->send_message( "ℹ️ Sizda yangi referal mavjud", $refmatches[1]  );
			}
			$startMessage();
		}else if ($text == '/start' || $text == '/asosiy') {
			$startMessage();
		}else if ($text == '/admin') {
			$showAdminPanel();
		}else if (in_array( $tg->get_chatId(), $owners ) && ($text == '🏠 Asosiy menyu' || $text == '🔙 Orqaga') ) {
			if ($text == '🏠 Asosiy menyu') {
				$startMessage("👉 Asosiy menyu");
			} elseif (getUserConfig($tg->get_chatId(), 'admin_mode') == '1') {
				$showAdminPanel();
			} else {
				$startMessage("👉 Asosiy menyu");
			}
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📊 Statistika' ) {
			$showAdminPanel();
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '💰 Moliya' ) {
			$tg->send_chatAction('typing')->send_message(finance_summary());
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📜 Tarix' ) {
			$tg->send_chatAction('typing')->send_message(withdraw_history(20));
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📈 Kunlik' ) {
			$tg->send_chatAction('typing')->send_message(votes_stats_text(7));
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🔗 Duplicate' ) {
			$tg->send_chatAction('typing')->send_message(duplicate_phone_report());
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🧪 OPB test' ) {
			$r = test_opb_connection();
			$tg->send_chatAction('typing')->send_message($r['message']);
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🩺 Health' ) {
			$tg->send_chatAction('typing')->send_message(bot_health());
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📋 Audit' ) {
			$tg->send_chatAction('typing')->send_message(audit_log_text(20));
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📡 Progress' ) {
			$tg->send_chatAction('typing')->send_message(broadcast_progress_text());
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '💾 Backup' ) {
			$r = backup_data($tg->get_chatId());
			if ($r['ok']) {
				$tg->send_chatAction('typing')->send_message("✅ Backup yaratildi:\n<code>".h($r['file'])."</code>\nHajm: ".intval($r['size'])." bayt");
				if (method_exists($tg, 'send_document')) {
					$tg->send_document($r['file'], 'Backup '.date('Y-m-d H:i'));
				}
			} else {
				$tg->send_chatAction('typing')->send_message("❌ ".($r['error'] ?? 'Backup xato'));
			}
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📁 Yechish Excel' ) {
			$tg->send_chatAction('typing')->send_rich_message(admin_excel_html(get_url().'excel_withdrawals.php'));
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🔍 User qidiruv' ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'search_user' );
			$tg->send_chatAction('typing')->set_replyKeyboard([['🔙 Orqaga']])->send_message(
				"🔍 ID, username yoki telefon raqamni kiriting:"
			);
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '💵 Min yechish' ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'min_withdraw' );
			$tg->send_chatAction('typing')->set_replyKeyboard([['🔙 Orqaga']])->send_message(
				"💵 Minimal yechish summasini kiriting\n\n👉 Joriy: <b>".get_min_withdraw()."</b> so'm"
			);
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🚦 Vote limit' ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'vote_limit' );
			$tg->send_chatAction('typing')->set_replyKeyboard([['🔙 Orqaga']])->send_message(
				"🚦 Bir foydalanuvchi uchun kunlik ovoz limitini kiriting\n\n👉 Joriy: <b>".get_vote_rate_limit()."</b>"
			);
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📅 Reja' ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'schedule_time' );
			$tg->send_chatAction('typing')->set_replyKeyboard([['🔙 Orqaga']])->send_message(
				"📅 Yuborish vaqtini kiriting\nNamuna: <code>2026-08-31 10:00</code>"
			);
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '👨‍💻 Adminlar' ) {
            $owners_count = count($owners);
			if ( $owners_count == 0 ) {
				$tg->send_chatAction('typing')->send_message( '⚠️ Adminlar mavjud emas' );
				exit(1);
			}
			$user = json_decode( file_get_contents( 'users/'.$owners[0].'.json' ), TRUE );
			$user['id'] = $owners[0];
			$owner = owner($user , $owners_count);
			$pagination = getPagination($owners[0], 0, $owners_count, 'owner');
			array_unshift($pagination , [
                [
		            'text' => '➕ Qo‘shish',
		            'callback_data' => 'addowner=yes'
		        ],
		        [
		            'text' => '🗑 O‘chirish',
		            'callback_data' => 'removeowner='.$user['id']
		        ],
            ]);
			$tg->send_chatAction('typing')->set_inlineKeyboard($pagination)->send_message( $owner );
        }else if (in_array( $tg->get_chatId(), $owners ) && $text == '🟢 Holat' ) {
            $statusMessages();
        }else if (in_array( $tg->get_chatId(), $owners ) && $text == '✍️ Bildirishnoma' ) {
            setUserConfig($tg->get_chatId(), 'lastmessage', 'send_notification');
            $tg->send_chatAction('typing')->set_replyKeyboard([
                ['🔙 Orqaga'],
            ])->send_message("📢 Foydalanuvchilarga bildirishnoma yuborish uchun quyida xabarni kiriting...");
        }else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig($tg->get_chatId(), 'lastmessage') == 'send_notification' ) {
            if ( strlen( $text ) > 10) {
                setUserConfig($tg->get_chatId(), 'broadcast_payload', json_encode(['text' => $text], JSON_UNESCAPED_UNICODE));
                setUserConfig($tg->get_chatId(), 'lastmessage', 'broadcast_preview');
                $tg->set_inlineKeyboard([
                    [
                        ['text' => '✅ Yuborish', 'callback_data' => 'bc_ok=1'],
                        ['text' => '❌ Bekor', 'callback_data' => 'bc_ok=0'],
                    ]
                ])->send_message(broadcast_preview_start(['text' => $text]));
            }else{
                $tg->send_chatAction('typing')->send_message( "<em>🛑 Kechirasiz, bildirishnoma matni 10 dona belgidan kam bo'lmasligi lozim.</em>" );   
            }
        }else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig($tg->get_chatId(), 'lastmessage') == 'clear_notification' ) {
            if ($text == '👍 Ha') {
                clear_notification();
                $showAdminPanel("✅ Jarayondagi bildirishnomalar muvaffaqiyatli tozalandi.");
            }else{
                $showAdminPanel("Asosiy admin panel 👇");
            }
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📁 Excel' ) {
			$tg->send_chatAction('typing')->send_rich_message(admin_excel_html(get_url().'excel.php'));
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🗑 Tozalash' ) {
			$tg->send_chatAction('typing')->send_rich_message(admin_clear_votes_html());
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '👨‍👩‍👧 Foydalanuvchilar' ) {
			$users = get_users();
			$users_count = count($users);
			if ( $users_count == 0 ) {
				$tg->send_chatAction('typing')->send_message( '⚠️ Foydalanuvchilar mavjud emas' );
				exit(1);
			}
			$user = user( $users[0], $users_count);
			$pagination = getPagination($users[0]['id'], 0, $users_count, 'users');
			$tg->send_chatAction('typing')->set_inlineKeyboard($pagination)->send_message( $user );
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🗣 Ovozlar' ) {
			$votes = get_votes();
			$votes_count = count($votes);
			if ( $votes_count == 0 ) {
				$tg->send_chatAction('typing')->send_message( '⚠️ Ovozlar mavjud emas' );
				exit(1);
			}
			$vote = vote( $votes[0], $votes_count);
			$pagination = getPagination($votes[0]['time'], 0, $votes_count, 'votes');
			$tg->send_chatAction('typing')->set_inlineKeyboard($pagination)->send_message( $vote );
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🏦 Murojaatlar' ) {
			$applicationMessage();
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '🗄 Loyiha' ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'porjectid' );
			$tg->send_chatAction('typing')->set_replyKeyboard([
				['🔙 Orqaga']
			])->send_message(
				"🗄 Loyiha UUID yoki OpenBudget havolasini yuboring.\n\n"
				. "Namuna:\n<code>https://openbudget.uz/boards/...</code>\n"
				. "yoki UUID: <code>xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx</code>\n\n"
				. "👉 Joriy: <code>".$application."</code>"
			);
		}else if (in_array( $tg->get_chatId(), $owners ) && $text == '📝 Matn' ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'description' );
			$tg->send_chatAction('typing')->set_replyKeyboard([
				['🔙 Orqaga']
			])->send_message( "💬 Iltimos loyiha tavsifini kiriting\n\n👉 Joriy matn: " . $description );
		}else if (in_array( $tg->get_chatId(), $owners ) && ($text == '💴 Ovoz summasi' || $text == '💴 Ovoz berish') ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'vote_payment' );
			$tg->send_chatAction('typing')->set_replyKeyboard([
				['🔙 Orqaga']
			])->send_message( "💴 Iltimos har bir ovoz summasini kiriting\n\n👉 Joriy summa: " . $vote_payment );
		}else if (in_array( $tg->get_chatId(), $owners ) && ($text == '💶 Ref summasi' || $text == '💶 Referal') ) {
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'ref_payment' );
			$tg->send_chatAction('typing')->set_replyKeyboard([
				['🔙 Orqaga']
			])->send_message( "💴 Iltimos har bir referal summasini kiriting\n\n👉 Joriy summa: " . $ref_payment );
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'porjectid' ) {
			$res = set_initiative_uuid($text, $tg->get_chatId());
			if ($res['ok']) {
				$application = $res['uuid'];
				$showAdminPanel("✅ Loyiha saqlandi:\n<code>{$res['uuid']}</code>");
			} else {
				$tg->send_chatAction('typing')->send_message("❌ ".$res['error']);
			}
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'min_withdraw' ) {
			if (set_min_withdraw($text)) {
				admin_audit_log($tg->get_chatId(), 'set_min_withdraw', $text);
				$showAdminPanel("✅ Min yechish: <b>".get_min_withdraw()."</b> so'm");
			} else {
				$tg->send_message("⚠️ Minimal qiymat 1000 so'mdan kam bo'lmasin");
			}
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'vote_limit' ) {
			if (set_vote_rate_limit($text)) {
				admin_audit_log($tg->get_chatId(), 'set_vote_rate_limit', $text);
				$showAdminPanel("✅ Kunlik ovoz limiti: <b>".get_vote_rate_limit()."</b>");
			} else {
				$tg->send_message("⚠️ Limit 1 dan kam bo'lmasin");
			}
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'search_user' ) {
			$found = search_user($text);
			if (count($found) === 0) {
				$tg->send_message("❌ Topilmadi. Qayta urinib ko'ring yoki 🔙 Orqaga.");
			} else {
				$u = $found[0];
				$tg->set_inlineKeyboard(user_detail_keyboard($u['id']))->send_message(user_detail($u['id']));
				if (count($found) > 1) {
					$tg->send_message("ℹ️ Yana ".(count($found)-1)." ta natija bor. Aniqroq qidiruv kiriting.");
				}
			}
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'set_user_balance' ) {
			$uid = getUserConfig($tg->get_chatId(), 'edit_user_id');
			$new = set_user_balance($uid, $text, $tg->get_chatId());
			setUserConfig($tg->get_chatId(), 'lastmessage', 'admin');
			$tg->set_inlineKeyboard(user_detail_keyboard($uid))->send_message("✅ Balans: <b>{$new}</b> so'm\n\n".user_detail($uid));
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'schedule_time' ) {
			$ts = parse_schedule_time($text);
			if ($ts === false) {
				$tg->send_message("⚠️ Vaqt noto'g'ri yoki o'tmishda. Namuna: <code>2026-08-31 10:00</code>");
			} else {
				setUserConfig($tg->get_chatId(), 'schedule_at', strval($ts));
				setUserConfig($tg->get_chatId(), 'lastmessage', 'schedule_text');
				$tg->send_message("✍️ ".date('Y-m-d H:i', $ts)." uchun bildirishnoma matnini yuboring:");
			}
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'schedule_text' ) {
			$ts = intval(getUserConfig($tg->get_chatId(), 'schedule_at'));
			schedule_broadcast($ts, ['text' => $text], $tg->get_chatId());
			$showAdminPanel("✅ Rejalashtirildi: <b>".date('Y-m-d H:i', $ts)."</b>");
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'description' ) {
			file_put_contents('data/description.dat', $text);
			$showAdminPanel("ℹ️ Ma'lumot muvaffaqiyatli yangilandi");
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'vote_payment' ) {
			file_put_contents('data/vote_payment.dat', strval( $text ));
			$showAdminPanel("ℹ️ Ma'lumot muvaffaqiyatli yangilandi");
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'ref_payment' ) {
			file_put_contents('data/ref_payment.dat', strval( $text ));
			$showAdminPanel("ℹ️ Ma'lumot muvaffaqiyatli yangilandi");
		}else if (in_array( $tg->get_chatId(), $owners ) && getUserConfig( $tg->get_chatId(), 'lastmessage') == 'addowner' ) {
			$id = clear_phone($text);
			$owners[] = $id;
			file_put_contents('data/owners.dat', implode("|", $owners));
			$showAdminPanel("ℹ️ Admin muvaffaqiyatli qo'shildi");
		}else if ($text == '/bekor' || $text == '❌ Bekor qilish') {
			if (getUserConfig($tg->get_chatId(), 'admin_mode') == '1' && in_array($tg->get_chatId(), $owners)) {
				$showAdminPanel("ℹ️ Jarayon bekor qilindi");
			} else {
				$startMessage("ℹ️ Jarayon bekor qilindi");
			}
		}else if ($text == '/ovoz' || $text == '🗳️ Ovoz berish') {
			$votePrompt();
		}else if ($text == '/hisobim' || $text == '💰 Hisobim' || $text == '💳 Hisobim') {
			$uc = getUserConfig( $tg->get_chatId(), 'balance');
			if (empty($uc)) $uc = "0";
			$tg->send_chatAction('typing')->send_rich_message(user_balance_html($uc));
		}else if ($text == '/uc_yechish' || $text == '💳 Pul yechish' || $text == '🔄 Pul yechib olish') {
			$min = get_min_withdraw();
			setUserConfig( $tg->get_chatId(), 'lastmessage', 'exchange' );
			$tg->send_chatAction('typing')->set_replyKeyboard([
				[ kb_btn('❌ Bekor qilish', 'danger') ]
			])->send_message( "👉 <b>Pul</b> yechib olish uchun iltimos <b>Telefon yoki Karta </b> raqamni kiriting.\n\n<em>ℹ️ Minimal pul yechish miqdori: {$min} so'm</em>" );
		}else if ($text == '/referal' || $text == '🔗 Taklif qilish' || $text == '🔗 Referal') {
			$ref = getUserConfig( $tg->get_chatId(), 'referals');
			if (empty($ref)) $ref = "0";
			$tg->send_chatAction('typing')->send_rich_message(user_referral_html($tg->get_chatId(), $ref, $ref_payment));
		}else if ($text == '/top' || $text == '🏆 TOP 10') {
			$tg->send_chatAction('typing')->send_rich_message(top_users_html(10));
		}else if ($text == '/stats' || $text == '/statistika') {
			// Eski buyruq — menyudan olib tashlangan
			if (in_array($tg->get_chatId(), $owners)) {
				$showAdminPanel();
			} else {
				$tg->send_chatAction('typing')->send_message("ℹ️ Asosiy menyu: /start");
			}
		}else if ($text == '/haqida' || $text == '🤖 Bot haqida') {
			$tg->send_chatAction('typing')->send_message( "👨‍💻 Dasturchi: Manuchehr Usmonov\n🌐 Veb-sayt: https://manu.uno/"  );
		}else if( getUserConfig( $tg->get_chatId(), 'lastmessage') == 'exchange' ){
			$uc = getUserConfig( $tg->get_chatId(), 'balance');
			if (empty($uc)) $uc = 0;
			$min = get_min_withdraw();
			if ( intval( $uc ) < $min ) {
				$startMessage("⚠️ Kechirasiz, ayriboshlash uchun hisob yetarli emas.\n\n<em>ℹ️ Minimal pul yechish miqdori: {$min} so'm</em>");
				exit();
			}

			$status = addRequest([
                'chat_id' => $tg->get_chatId(),
                'time' => time(),
                'amount' => intval($uc),
                'text' => clear_phone( $text )
            ]);
            if ($status) {
            	$startMessage("✅ Pul yechib olish uchun so'rov muvaffaqiyatli yuborildi");
            }else{
            	$startMessage("⏳ Kechirasiz sizda avvalroq yuborilgan so'rov mavjud. Iltimos, jarayon yakunlanishini kuting.");
            }
		}else if( getUserConfig( $tg->get_chatId(), 'lastmessage') == 'captcha' ){
			$phone = getUserConfig( $tg->get_chatId(), 'phone');
			$captcha_key = getUserConfig( $tg->get_chatId(), 'captcha_key');

			if ($text == '🔄 Yangi captcha') {
				$startCaptchaFlow( $phone );
				exit;
			}

			if (!preg_match('/^\d+$/', $text)) {
				$tg->send_chatAction('typing')->send_message( "⚠️ Captcha faqat raqamlardan iborat bo'lishi kerak." );
				exit;
			}

			if (strlen($text) > 8) {
				$tg->send_chatAction('typing')->send_message( "⚠️ Captcha juda uzun. Rasmdagi raqamlarni qayta kiriting." );
				exit;
			}

			$data = api('send-otp', [
				'phone' => $phone,
				'captcha_key' => $captcha_key,
				'captcha_result' => $text,
				'initiative_id' => $application,
			]);

			if (($data['code'] ?? 0) == 200) {
				setUserConfig( $tg->get_chatId(), 'otp_context', json_encode($data['data'] ?? []));
				setUserConfig( $tg->get_chatId(), 'token_expire', time() );
				setUserConfig( $tg->get_chatId(), 'lastmessage', 'validateotp' );
				$tg->set_replyKeyboard([
					['❌ Bekor qilish']
				]);
				$tg->send_chatAction('typing')->send_message( "⏳ SMS orqali yuborilgan kodni kiriting" );
			}else if (($data['code'] ?? 0) == 400 && !empty($data['data']['invalid_args']['error_code']) && $data['data']['invalid_args']['error_code'] == 'WRONG_CAPTCHA') {
				$tg->send_chatAction('typing')->send_message( opb_error_message($data) );
			}else{
				$approximate_time = "";
				if ( !empty( $data['data']['detail'] ) ) {
					preg_match('/Expected available in (\d+) seconds./', $data['data']['detail'], $matches);
					if (!empty($matches[1])) {
						$approximate_time = ". Taxminiy vaqt: ".date("Y-m-d | H:i:s", ( time() + intval( $matches[1] ) ) );
					}
				}
				$tg->send_chatAction('typing')->send_message( opb_error_message($data, "⚠️ SMS yuborilmadi. Captcha yoki telefon raqamini tekshirib qayta urinib ko'ring." . $approximate_time) );
			}
		}else if( getUserConfig( $tg->get_chatId(), 'lastmessage') == 'validateotp' ){
			
			$phone = getUserConfig( $tg->get_chatId(), 'phone');
			$token_expire = intval( getUserConfig( $tg->get_chatId(), 'token_expire') );
			$otp_context = json_decode(getUserConfig( $tg->get_chatId(), 'otp_context'), true);
			if (!is_array($otp_context)) $otp_context = [];
			$gr_token = $otp_context['gr_token'] ?? ($otp_context['token'] ?? '');

			if ( $token_expire > ( time() -  180) ) {
				$data = api('verify-otp', [
					'phone' => $phone,
					'otp_code' => $text,
					'gr_token' => $gr_token,
					'initiative_id' => $application,
				]);

				if (($data['code'] ?? 0) == 200) {
					$access_token = '';
					foreach (['access_token', 'token', 'gr_token', 'session_token'] as $token_key) {
						if (!empty($data['data'][$token_key])) {
							$access_token = $data['data'][$token_key];
							break;
						}
					}

					$vote_data = api('submit-vote', [
						'phone' => $phone,
						'initiative_id' => $application,
						'access_token' => $access_token,
					]);

					if (($vote_data['code'] ?? 0) == 200 || ($data['code'] ?? 0) == 200) {
						$completeVote( $phone );
					}else{
						$startMessage( opb_error_message($vote_data, "❌ Ovoz qabul qilinmadi. Keyinroq qayta urinib ko'ring.") );
					}
				}else if (($data['code'] ?? 0) == 400 && !empty( $data['data']['detail'] )  && $data['data']['detail'] == "Invalid code") {
					$tg->send_chatAction('typing')->send_message( "❌ Tasdiqlash kodi xato kiritildi" );
				}else{
					$approximate_time = "";
					if ( !empty( $data['data']['detail'] ) ) {
						preg_match('/Expected available in (\d+) seconds./', $data['data']['detail'], $matches);
						if (!empty($matches[1])) {
							$approximate_time = ". Taxminiy vaqt: ".date("Y-m-d | H:i:s", ( time() + intval( $matches[1] ) ) );
						}
					}
					$startMessage( opb_error_message($data, "❌ Tasdiqlashda xatolik yuz berdi. Keyinroq qayta urinib ko'ring." . $approximate_time) );
				}
			}else{
				$startMessage("🚫 Tasdiqlash kodini kiritish vaqti tugagan. Iltimos qaytadan so'rov yuboring");
			}
			//$startMessage("✅ Loyihaga ovoz berganingiz uchun rahmat");
		}else if ( preg_match('/^[+]?998/', $text) || strlen( $text ) == 9 ) {
			if (strlen( $text ) == 9) {
				$text = "998".$text;
			}

			if ( validate_phone( clear_phone( $text ) ) ) {
			
				$startCaptchaFlow( clear_phone( $text ) );
			
			}else{
				$tg->send_chatAction('typing')->send_message( "⚠️ Kechirasiz telefon raqam formati mos emas yoki raqam O'zbekiston hududidan tashqarida" );
			}
		
		}else{
			$tg->send_chatAction('typing')->send_message( "Kechirasiz men sizni tushuna olmadim 🤷‍♂️" );
		}
	}

	if( ! empty( $updates['message']['contact'] ) ){
		$phone = clear_phone( $updates['message']['contact']['phone_number'] );
		if ( validate_phone( $phone ) ) {
			
			$startCaptchaFlow( $phone );
		
		}else{
			$tg->send_chatAction('typing')->send_message( "⚠️ Kechirasiz telefon raqam formati mos emas yoki raqam O'zbekiston hududidan tashqarida" );
		}
	}

	if( ! empty( $updates['message']['photo'] ) ){
        if (in_array( $tg->get_chatId(), $owners ) && getUserConfig($tg->get_chatId(), 'lastmessage') == 'send_notification' ) {
            $photo = end($updates['message']['photo']);
            $caption = (!empty($updates['message']['caption'])) ? $updates['message']['caption'] : '';
            $payload = ['photo' => $photo['file_id'], 'caption' => $caption];
            setUserConfig($tg->get_chatId(), 'broadcast_payload', json_encode($payload, JSON_UNESCAPED_UNICODE));
            setUserConfig($tg->get_chatId(), 'lastmessage', 'broadcast_preview');
            $tg->set_inlineKeyboard([
                [
                    ['text' => '✅ Yuborish', 'callback_data' => 'bc_ok=1'],
                    ['text' => '❌ Bekor', 'callback_data' => 'bc_ok=0'],
                ]
            ])->send_message(broadcast_preview_start($payload));
        }
    }

    if( ! empty( $updates['message']['video'] ) ){
        if (in_array( $tg->get_chatId(), $owners ) && getUserConfig($tg->get_chatId(), 'lastmessage') == 'send_notification' ) {
            $video = $updates['message']['video']['file_id'];
            $caption = (!empty($updates['message']['caption'])) ? $updates['message']['caption'] : '';
            $payload = ['video' => $video, 'caption' => $caption];
            setUserConfig($tg->get_chatId(), 'broadcast_payload', json_encode($payload, JSON_UNESCAPED_UNICODE));
            setUserConfig($tg->get_chatId(), 'lastmessage', 'broadcast_preview');
            $tg->set_inlineKeyboard([
                [
                    ['text' => '✅ Yuborish', 'callback_data' => 'bc_ok=1'],
                    ['text' => '❌ Bekor', 'callback_data' => 'bc_ok=0'],
                ]
            ])->send_message(broadcast_preview_start($payload));
        }
    }

	if( ! empty( $updates['callback_query']['data'] ) ){
		$tg->set_chatId($updates['callback_query']['message']['chat']['id']);
		parse_str($updates['callback_query']['data'], $query);
		if (count($query) > 0) {

			if ( ! empty( $query['admin_act'] ) && in_array( $tg->get_chatId(), $owners ) ) {
				$act = $query['admin_act'];
				$tg->answer_callback($updates['callback_query']['id']);
				if ($act === 'refresh' || $act === 'panel') {
					$showAdminPanel();
				} elseif ($act === 'votes') {
					$votes = get_votes();
					$votes_count = count($votes);
					if ( $votes_count == 0 ) {
						$tg->send_message( '⚠️ Ovozlar mavjud emas' );
					} else {
						$vote = vote( $votes[0], $votes_count);
						$pagination = getPagination($votes[0]['time'], 0, $votes_count, 'votes');
						$tg->set_inlineKeyboard($pagination)->send_message( $vote );
					}
				} elseif ($act === 'apps') {
					$applicationMessage();
				} elseif ($act === 'users') {
					$users = get_users();
					$users_count = count($users);
					if ( $users_count == 0 ) {
						$tg->send_message( '⚠️ Foydalanuvchilar mavjud emas' );
					} else {
						$user = user( $users[0], $users_count);
						$pagination = getPagination($users[0]['id'], 0, $users_count, 'users');
						$tg->set_inlineKeyboard($pagination)->send_message( $user );
					}
				} elseif ($act === 'owners') {
					$owners_count = count($owners);
					if ( $owners_count == 0 ) {
						$tg->send_message( '⚠️ Adminlar mavjud emas' );
					} else {
						$user = json_decode( file_get_contents( 'users/'.$owners[0].'.json' ), TRUE );
						$user['id'] = $owners[0];
						$owner = owner($user , $owners_count);
						$pagination = getPagination($owners[0], 0, $owners_count, 'owner');
						array_unshift($pagination , [
							['text' => '➕ Qo‘shish', 'callback_data' => 'addowner=yes'],
							['text' => '🗑 O‘chirish', 'callback_data' => 'removeowner='.$user['id']],
						]);
						$tg->set_inlineKeyboard($pagination)->send_message( $owner );
					}
				} elseif ($act === 'status') {
					$statusMessages();
				} elseif ($act === 'notify') {
					setUserConfig($tg->get_chatId(), 'lastmessage', 'send_notification');
					$tg->set_replyKeyboard([['🔙 Orqaga']])->send_message("📢 Foydalanuvchilarga bildirishnoma yuborish uchun quyida xabarni kiriting...");
				} elseif ($act === 'excel') {
					$tg->send_rich_message(admin_excel_html(get_url().'excel.php'));
				} elseif ($act === 'clear_ask') {
					$tg->send_rich_message(admin_clear_votes_html());
				} elseif ($act === 'project') {
					setUserConfig( $tg->get_chatId(), 'lastmessage', 'porjectid' );
					$tg->set_replyKeyboard([['🔙 Orqaga']])->send_message(
						"🗄 Loyiha UUID yoki OpenBudget havolasini yuboring.\n\n"
						. "👉 Joriy: <code>".$application."</code>"
					);
				} elseif ($act === 'desc') {
					setUserConfig( $tg->get_chatId(), 'lastmessage', 'description' );
					$tg->set_replyKeyboard([['🔙 Orqaga']])->send_message( "💬 Iltimos loyiha tavsifini kiriting\n\n👉 Joriy matn: " . $description );
				} elseif ($act === 'vote_pay') {
					setUserConfig( $tg->get_chatId(), 'lastmessage', 'vote_payment' );
					$tg->set_replyKeyboard([['🔙 Orqaga']])->send_message( "💴 Iltimos har bir ovoz summasini kiriting\n\n👉 Joriy summa: " . $vote_payment );
				} elseif ($act === 'ref_pay') {
					setUserConfig( $tg->get_chatId(), 'lastmessage', 'ref_payment' );
					$tg->set_replyKeyboard([['🔙 Orqaga']])->send_message( "💴 Iltimos har bir referal summasini kiriting\n\n👉 Joriy summa: " . $ref_payment );
				}
			}

			if ( ! empty( $query['user_act'] ) ) {
				$act = $query['user_act'];
				$tg->answer_callback($updates['callback_query']['id']);
				if ($act === 'vote') {
					$votePrompt();
				} elseif ($act === 'withdraw') {
					$min = get_min_withdraw();
					setUserConfig( $tg->get_chatId(), 'lastmessage', 'exchange' );
					$tg->set_replyKeyboard([[ kb_btn('❌ Bekor qilish', 'danger') ]])->send_message( "👉 <b>Pul</b> yechib olish uchun iltimos <b>Telefon yoki Karta </b> raqamni kiriting.\n\n<em>ℹ️ Minimal pul yechish miqdori: {$min} so'm</em>" );
				} elseif ($act === 'ref') {
					$ref = getUserConfig( $tg->get_chatId(), 'referals');
					if (empty($ref)) $ref = "0";
					$tg->send_rich_message(user_referral_html($tg->get_chatId(), $ref, $ref_payment));
				} elseif ($act === 'top') {
					$tg->send_rich_message(top_users_html(10));
				} elseif ($act === 'balance') {
					$uc = getUserConfig( $tg->get_chatId(), 'balance');
					if (empty($uc)) $uc = "0";
					$tg->send_rich_message(user_balance_html($uc));
				}
			}

			if ( ! empty( $query['status'] ) ) {
                if (in_array($query['status'], ['on', 'off'])) {
                    message_status($query['status']);
                    $tg->answer_callback($updates['callback_query']['id'], "Holat o'zgartirildi");
                    $tg->send_rich_message(admin_status_html());
                }elseif ($query['status'] == 'check') {
                    $tg->answer_callback($updates['callback_query']['id'], "Natija yangilandi");
                    $tg->send_rich_message(admin_status_html());
                }else{
                    $tg->answer_callback($updates['callback_query']['id'], "⚠️ Tizimda xatolik yuzberdi", true);
                }
            }
            if ( ! empty( $query['clear'] ) ) {
                if ($query['clear'] == 'true') {
                    setUserConfig($tg->get_chatId(), 'lastmessage', 'clear_notification');
                    $tg->send_chatAction('typing')->set_replyKeyboard([
                        ['👍 Ha', '🙅‍♂️ Yo‘q'],
                        ['🔙 Orqaga'],
                    ])->send_message("⚠️ Siz chindan ham jarayondagi bildirishnomalarni o'chirmoqchimisiz?");
                    $tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Variantlardan birini tanlang"]);
                }else{
                    $tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "⚠️ Tizimda xatolik yuzberdi", 'show_alert' => true]);
                }
            }

            if ( ! empty( $query['addowner'] ) ) {
                setUserConfig($tg->get_chatId(), 'lastmessage', 'addowner');
                $tg->request('deleteMessage', ['chat_id' => $updates['callback_query']['message']['chat']['id'], 'message_id' => $updates['callback_query']['message']['message_id']]);
                $tg->send_chatAction('typing')->set_replyKeyboard([
                    ['🔙 Orqaga'],
                ])->send_message("🆔 Admin qo'shish uchun idenfikator kiriting");
                $tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Ma'lumotni kiriting"]);
            }

            if ( ! empty( $query['removeowner'] ) ) {
                $id = $query['removeowner'];
                $temp_owners = [];
                foreach ($owners as $owner) {
                	if ($owner != $id) {
                		$temp_owners[] = $owner;
                	}
                }
                file_put_contents('data/owners.dat', implode("|", $temp_owners));
                $tg->request('deleteMessage', ['chat_id' => $updates['callback_query']['message']['chat']['id'], 'message_id' => $updates['callback_query']['message']['message_id']]);
                $tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Admin o'chirildi"]);
                $showAdminPanel("✅ Admin o'chirildi");
            }

            if ( ! empty( $query['clearvote'] ) ) {
            	clear_votes();
                $tg->request('deleteMessage', ['chat_id' => $updates['callback_query']['message']['chat']['id'], 'message_id' => $updates['callback_query']['message']['message_id']]);
                $tg->answer_callback($updates['callback_query']['id'], "Ma'lumotlar tozalandi");
                $tg->send_rich_message('<b>✅ Ovozlar tozalandi</b>
<p>Barcha ovoz yozuvlari o\'chirildi.</p>
<tg-button-row align="center">
  <tg-button type="callback_data" style="primary" data="admin_act=refresh">⚙️ Panelga qaytish</tg-button>
</tg-button-row>');
            }

            if ( ! empty( $query['owner'] ) ) {
				$owners_count = count($owners);
				if ( $owners_count == 0 ) {
					$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "❌ Foydalanuvchilar mavjud emas"]);
					exit(1);
				}
				$page = ( array_key_exists('prev', $query) ) ? intval($query['prev']) : intval($query['next']);
				$owner = array_slice($owners, $page, 1, true);
                if (count($owner) > 0) {
                	$owner = reset($owner);
                	$user = json_decode( file_get_contents( 'users/'.$owner.'.json' ), TRUE );
					$user['id'] = $owner;
					$message = owner($user , $owners_count);
					$pagination = getPagination($owner, $page, $owners_count, 'owner');
					array_unshift($pagination , [
		                [
				            'text' => '➕ Qo‘shish',
				            'callback_data' => 'addowner=yes'
				        ],
				        [
				            'text' => '🗑 O‘chirish',
				            'callback_data' => 'removeowner='.$user['id']
				        ],
		            ]);
					$req = $tg->request('editMessageText', [
                    	'chat_id' => $updates['callback_query']['message']['chat']['id'],
                        'message_id' => $updates['callback_query']['message']['message_id'],
                        'reply_markup' => [
                        	'inline_keyboard' => $pagination
                        ],
                        'text' => $message,
                        'parse_mode' => 'html',
                        'disable_web_page_preview' => true
                    ]);
					$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Natija yangilandi"]);
                }else{
                	$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Natijalar topilmadi"]);
                }
			}


			if ( ! empty( $query['users'] ) ) {
				$users = get_users();
				$users_count = count($users);
				if ( $users_count == 0 ) {
					$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "❌ Foydalanuvchilar mavjud emas"]);
					exit(1);
				}
				$page = ( array_key_exists('prev', $query) ) ? intval($query['prev']) : intval($query['next']);
				$user = array_slice($users, $page, 1, true);
                if (count($user) > 0) {
                	$user = reset($user);
                	
                	$message = user( $user, $users_count);
					$pagination = getPagination($user['id'], $page, $users_count, 'users');
					$req = $tg->request('editMessageText', [
                    	'chat_id' => $updates['callback_query']['message']['chat']['id'],
                        'message_id' => $updates['callback_query']['message']['message_id'],
                        'reply_markup' => [
                        	'inline_keyboard' => $pagination
                        ],
                        'text' => $message,
                        'parse_mode' => 'html',
                        'disable_web_page_preview' => true
                    ]);
					$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Natija yangilandi"]);
                }else{
                	$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Natijalar topilmadi"]);
                }
			}

			if ( ! empty( $query['votes'] ) ) {
				$votes = get_votes();
				$votes_count = count($votes);
				if ( $votes_count == 0 ) {
					$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "❌ Foydalanuvchilar mavjud emas"]);
					exit(1);
				}
				$page = ( array_key_exists('prev', $query) ) ? intval($query['prev']) : intval($query['next']);
				$vote = array_slice($votes, $page, 1, true);
                if (count($vote) > 0) {
                	$vote = reset($vote);
                	
                	$message = vote( $vote, $votes_count);
					$pagination = getPagination($vote['time'], $page, $votes_count, 'votes');
					$req = $tg->request('editMessageText', [
                    	'chat_id' => $updates['callback_query']['message']['chat']['id'],
                        'message_id' => $updates['callback_query']['message']['message_id'],
                        'reply_markup' => [
                        	'inline_keyboard' => $pagination
                        ],
                        'text' => $message,
                        'parse_mode' => 'html',
                        'disable_web_page_preview' => true
                    ]);
					$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Natija yangilandi"]);
                }else{
                	$tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => "Natijalar topilmadi"]);
                }
			}

			if ( ! empty( $query['app'] ) ) {
                $applications = get_applications();
                $applications_count = count($applications);
                if ( $applications_count == 0 ) {
                    $tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => '❌ Murojaatlar mavjud emas']);
                    exit(1);
                }
                $page = ( array_key_exists('prev', $query) ) ? intval($query['prev']) : intval($query['next']);
                $application = array_slice($applications, $page, 1, true);
                if (count($application) > 0) {
                    $application = reset($application);
                    
                    $message = application( $application, $applications_count);
                    $pagination = getPagination($application['chat_id'], $page, $applications_count, 'app');
                    array_unshift($pagination , [
                        [
				            'text' => '✅ Tasdiqlash',
				            'callback_data' => 'app_s='.$application['chat_id']
				        ],
				        [
				            'text' => '❌ Rad etish',
				            'callback_data' => 'app_r='.$application['chat_id']
				        ],
                    ]);
                    $req = $tg->request('editMessageText', [
                        'chat_id' => $updates['callback_query']['message']['chat']['id'],
                        'message_id' => $updates['callback_query']['message']['message_id'],
                        'reply_markup' => [
                            'inline_keyboard' => $pagination
                        ],
                        'text' => $message,
                        'parse_mode' => 'html',
                        'disable_web_page_preview' => true
                    ]);
                    $tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => 'Natija yangilandi']);
                }else{
                    $tg->request('answerCallbackQuery', ['callback_query_id' => $updates['callback_query']['id'], 'text' => 'Natijalar topilmadi']);
                }
            }

            if ( ! empty( $query['app_s'] ) ) {
            	$res = approve_withdraw($query['app_s'], $tg->get_chatId());
            	$tg->request('answerCallbackQuery', [
            		'callback_query_id' => $updates['callback_query']['id'],
            		'text' => $res['ok'] ? "✅ Tasdiqlandi" : ("❌ ".($res['error'] ?? 'xato')),
            		'show_alert' => true
            	]);
            	$tg->request('deleteMessage', ['chat_id' => $updates['callback_query']['message']['chat']['id'], 'message_id' => $updates['callback_query']['message']['message_id']]);
            	if ($res['ok']) {
            		$applicationMessage();
            	}
            }

            if ( ! empty( $query['app_r'] ) ) {
            	$res = reject_withdraw($query['app_r'], $tg->get_chatId());
            	$tg->request('answerCallbackQuery', [
            		'callback_query_id' => $updates['callback_query']['id'],
            		'text' => $res['ok'] ? "❌ Rad etildi" : ("⚠️ ".($res['error'] ?? 'xato')),
            		'show_alert' => true
            	]);
            	$tg->request('deleteMessage', ['chat_id' => $updates['callback_query']['message']['chat']['id'], 'message_id' => $updates['callback_query']['message']['message_id']]);
            	if ($res['ok']) {
            		$applicationMessage();
            	}
            }

            if (isset($query['bc_ok']) && in_array($tg->get_chatId(), $owners)) {
            	$tg->answer_callback($updates['callback_query']['id']);
            	if ($query['bc_ok'] == '1') {
            		$payload = json_decode(getUserConfig($tg->get_chatId(), 'broadcast_payload'), true);
            		if (!is_array($payload)) $payload = [];
            		start_broadcast_queue($payload, $tg->get_chatId());
            		$showAdminPanel("✅ Bildirishnoma navbatga qo'yildi\n\n".broadcast_progress_text());
            	} else {
            		$showAdminPanel("ℹ️ Bildirishnoma bekor qilindi");
            	}
            }

            if ( ! empty( $query['u_bal'] ) && in_array($tg->get_chatId(), $owners) ) {
            	$uid = $query['u_bal'];
            	$delta = intval($query['d'] ?? 0);
            	$new = add_user_balance($uid, $delta, $tg->get_chatId());
            	$tg->answer_callback($updates['callback_query']['id'], "Balans: {$new}");
            	$tg->request('editMessageText', [
            		'chat_id' => $updates['callback_query']['message']['chat']['id'],
            		'message_id' => $updates['callback_query']['message']['message_id'],
            		'text' => user_detail($uid),
            		'parse_mode' => 'html',
            		'reply_markup' => ['inline_keyboard' => user_detail_keyboard($uid)],
            		'disable_web_page_preview' => true,
            	]);
            }

            if ( ! empty( $query['u_setbal'] ) && in_array($tg->get_chatId(), $owners) ) {
            	setUserConfig($tg->get_chatId(), 'edit_user_id', $query['u_setbal']);
            	setUserConfig($tg->get_chatId(), 'lastmessage', 'set_user_balance');
            	$tg->answer_callback($updates['callback_query']['id']);
            	$tg->set_replyKeyboard([['🔙 Orqaga']])->send_message("✏️ Yangi balansni kiriting (so'm):");
            }

            if ( ! empty( $query['u_ban'] ) && in_array($tg->get_chatId(), $owners) ) {
            	$uid = $query['u_ban'];
            	if (is_banned($uid)) {
            		unban_user($uid, $tg->get_chatId());
            		$tg->answer_callback($updates['callback_query']['id'], "Unban");
            	} else {
            		ban_user($uid, $tg->get_chatId());
            		$tg->answer_callback($updates['callback_query']['id'], "Ban");
            	}
            	$tg->request('editMessageText', [
            		'chat_id' => $updates['callback_query']['message']['chat']['id'],
            		'message_id' => $updates['callback_query']['message']['message_id'],
            		'text' => user_detail($uid),
            		'parse_mode' => 'html',
            		'reply_markup' => ['inline_keyboard' => user_detail_keyboard($uid)],
            		'disable_web_page_preview' => true,
            	]);
            }
		}
	}
}