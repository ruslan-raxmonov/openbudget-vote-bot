<?php

function format_phone_e164($phone) {
    $phone = preg_replace('/\D/', '', $phone);
    if (strpos($phone, '998') !== 0) {
        $phone = '998' . $phone;
    }
    return $phone;
}

function opb_api($method, $data, $host = 'openbudget.uz', $extra_headers = []) {
    $url = "https://$host/api/$method";
    
    $headers = [
        "Host: $host",
        "Referer: https://$host/",
        "Origin: https://$host",
        "User-Agent: Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
        "Content-Type: application/json",
        "Accept: application/json",
    ];
    
    foreach ($extra_headers as $h) {
        $headers[] = $h;
    }
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, FALSE);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    
    $response = curl_exec($ch);
    $http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    if (curl_errno($ch)) {
        $response = ['detail' => curl_error($ch)];
        $http_status = 0;
    } else {
        $response = json_decode($response, TRUE);
        if (!is_array($response)) {
            $response = ['detail' => 'Invalid JSON response'];
            $http_status = 0;
        }
    }
    curl_close($ch);
    
    return [
        'code' => $http_status,
        'data' => $response
    ];
}

function get_captcha() {
    $url = "https://openbudget.uz/api/v2/vote/captcha-2";
    $headers = [
        "Host: openbudget.uz",
        "Referer: https://openbudget.uz/",
        "Origin: https://openbudget.uz",
        "User-Agent: Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
        "Accept: application/json",
        "Access-Captcha: request"
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, FALSE);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    
    $response = curl_exec($ch);
    $http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    if (curl_errno($ch)) {
        $response = ['detail' => curl_error($ch)];
        $http_status = 0;
    } else {
        $response = json_decode($response, TRUE);
        if (!is_array($response)) {
            $response = ['detail' => 'Invalid JSON response'];
            $http_status = 0;
        }
    }
    curl_close($ch);
    
    return [
        'code' => $http_status,
        'data' => $response
    ];
}

function send_otp($phone, $captcha_key, $captcha_result, $initiative_id = '') {
    $payload = [
        'phone_number' => format_phone_e164($phone),
        'captcha_key' => $captcha_key,
        'captcha_result' => (int)$captcha_result,
    ];

    if ($initiative_id !== '') {
        $payload['initiative_id'] = $initiative_id;
        $payload['project_id'] = $initiative_id;
    }

    return opb_api('v1/login/send-otp', $payload, 'openbudget.uz');
}

function verify_otp($phone, $otp_code, $gr_token = '', $initiative_id = '') {
    $payload = [
        'phone_number' => format_phone_e164($phone),
        'otp_code' => $otp_code,
    ];

    if ($gr_token !== '') {
        $payload['gr_token'] = $gr_token;
    }
    if ($initiative_id !== '') {
        $payload['initiative_id'] = $initiative_id;
        $payload['project_id'] = $initiative_id;
    }

    return opb_api('v1/login/verify-otp', $payload, 'openbudget.uz');
}

function submit_vote($phone, $initiative_id, $access_token = '') {
    $payload = [
        'phone_number' => format_phone_e164($phone),
        'initiative_id' => $initiative_id,
        'project_id' => $initiative_id,
    ];

    if ($access_token !== '') {
        $payload['access_token'] = $access_token;
        $payload['token'] = $access_token;
    }

    return opb_api('v1/votes', $payload, 'openbudget.uz');
}

function check_phone_votes($phone, $board_id = '55') {
    return opb_api('v1/votes/by-phone', [
        'phone_number' => format_phone_e164($phone),
        'board_id' => $board_id
    ], 'openbudget.uz');
}

function opb_dispatch($method, $data = []) {
    switch ($method) {
        case 'captcha':
            return get_captcha();
        case 'send-otp':
            return send_otp(
                $data['phone'] ?? '',
                $data['captcha_key'] ?? '',
                $data['captcha_result'] ?? '',
                $data['initiative_id'] ?? ''
            );
        case 'verify-otp':
            return verify_otp(
                $data['phone'] ?? '',
                $data['otp_code'] ?? '',
                $data['gr_token'] ?? '',
                $data['initiative_id'] ?? ''
            );
        case 'submit-vote':
            return submit_vote(
                $data['phone'] ?? '',
                $data['initiative_id'] ?? '',
                $data['access_token'] ?? ($data['token'] ?? '')
            );
        case 'check-votes':
            return check_phone_votes($data['phone'] ?? '', $data['board_id'] ?? '55');
        default:
            return ['code' => 400, 'data' => ['error' => 'Unknown method']];
    }
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'opb.php') {
    @ini_set('display_errors', '0');
    error_reporting(E_ALL);
    header('Content-Type: application/json; charset=utf-8');

    // Optional shared secret for remote callers (Alwaysdata → proxy)
    if (file_exists(__DIR__ . '/env.php')) {
        require_once __DIR__ . '/env.php';
        load_dotenv();
    }
    $expected = getenv('OPB_PROXY_SECRET') ?: ($_ENV['OPB_PROXY_SECRET'] ?? '');
    if ($expected !== '') {
        $got = $_SERVER['HTTP_X_OPB_PROXY_SECRET'] ?? '';
        if (!hash_equals($expected, strval($got))) {
            http_response_code(403);
            echo json_encode(['code' => 403, 'data' => ['error' => 'Forbidden']], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $method = $_GET['method'] ?? ($_POST['method'] ?? '');
    if ($method === '') {
        http_response_code(400);
        echo json_encode(['code' => 400, 'data' => ['error' => 'method required']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $data = is_array($_POST) ? $_POST : [];
    }
    unset($data['method']);

    echo json_encode(opb_dispatch($method, $data), JSON_UNESCAPED_UNICODE);
    exit;
}
