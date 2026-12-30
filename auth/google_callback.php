<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

ensure_users_table();

if (!GOOGLE_CLIENT_ID || !GOOGLE_CLIENT_SECRET) {
    flash('Google OAuth ยังไม่ได้เปิดใช้งาน', 'error');
    redirect('../auth/login.php');
}

$returnedState = (string) ($_GET['state'] ?? '');
$oauth = consume_oauth_login('google', $returnedState);
if ($oauth === null) {
    flash('คำขอไม่ถูกต้อง กรุณาลองใหม่', 'error');
    redirect('login.php');
}
$savedNonce = (string) ($oauth['nonce'] ?? '');
$codeVerifier = (string) ($oauth['code_verifier'] ?? '');

if (isset($_GET['error'])) {
    flash('ยกเลิกการเข้าสู่ระบบด้วย Google แล้ว', 'error');
    redirect('login.php');
}

$code = (string) ($_GET['code'] ?? '');
if ($code === '') {
    flash('ไม่ได้รับรหัสจาก Google กรุณาลองใหม่', 'error');
    redirect('login.php');
}

// Exchange code for token (with PKCE code_verifier)
$tokenParams = [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
];
if ($codeVerifier !== '') {
    $tokenParams['code_verifier'] = $codeVerifier;
}
$tokenResponse = google_post('https://oauth2.googleapis.com/token', $tokenParams);

if (empty($tokenResponse['access_token']) || empty($tokenResponse['id_token'])) {
    $tokenError = (string) ($tokenResponse['error'] ?? 'connection_failed');
    $tokenErrorDescription = (string) ($tokenResponse['error_description'] ?? '');
    app_log('google_oauth', 'Token exchange failed', [
        'error' => $tokenError,
        'description' => $tokenErrorDescription,
    ]);

    $message = match ($tokenError) {
        'invalid_client' => 'Google Client Secret ไม่ตรงกับ OAuth Client กรุณาตรวจการตั้งค่าฝั่งเซิร์ฟเวอร์',
        'invalid_grant' => 'คำขอเข้าสู่ระบบ Google หมดอายุหรือถูกใช้แล้ว กรุณากดเข้าสู่ระบบด้วย Google ใหม่อีกครั้ง',
        'redirect_uri_mismatch' => 'Callback URL ของ Google ไม่ตรงกัน กรุณาตรวจ Authorized redirect URI',
        default => 'เซิร์ฟเวอร์ไม่สามารถเชื่อมต่อ Google เพื่อยืนยันการเข้าสู่ระบบได้ กรุณาลองใหม่',
    };
    flash($message, 'error');
    redirect('login.php');
}

// Verify id_token claims (aud + nonce + iss) directly from the token endpoint response.
$idClaims = google_decode_jwt_payload((string) $tokenResponse['id_token']);
$tokenAud = (string) ($idClaims['aud'] ?? '');
$tokenNonce = (string) ($idClaims['nonce'] ?? '');
$tokenIss = (string) ($idClaims['iss'] ?? '');
if (
    $tokenAud !== GOOGLE_CLIENT_ID
    || ($savedNonce !== '' && ($tokenNonce === '' || !hash_equals($savedNonce, $tokenNonce)))
    || !in_array($tokenIss, ['https://accounts.google.com', 'accounts.google.com'], true)
) {
    app_log('google_oauth', 'ID token claim mismatch');
    flash('ไม่สามารถยืนยันความถูกต้องของข้อมูลจาก Google ได้ กรุณาลองใหม่', 'error');
    redirect('login.php');
}

// Get user profile
$profile = google_get(
    'https://openidconnect.googleapis.com/v1/userinfo',
    (string) $tokenResponse['access_token']
);

if (empty($profile['sub']) || !hash_equals((string) ($idClaims['sub'] ?? ''), (string) $profile['sub'])) {
    flash('ไม่สามารถดึงข้อมูลผู้ใช้จาก Google ได้', 'error');
    redirect('login.php');
}

try {
    $user = upsert_google_user($profile);
    login_user($user);
    if ((int) ($user['name_confirmed'] ?? 1) === 0) {
        flash('เข้าสู่ระบบด้วย Google สำเร็จ กรุณาตั้งชื่อ-นามสกุลจริงสำหรับแสดงบนเกียรติบัตรก่อนเริ่มเรียน');
        redirect('profile.php?setup=1');
    }
    flash('เข้าสู่ระบบด้วย Google สำเร็จ ยินดีต้อนรับ ' . $user['display_name']);
    redirect(post_login_redirect_path());
} catch (RuntimeException $e) {
    flash($e->getMessage(), 'error');
    redirect('login.php');
} catch (Throwable $e) {
    app_log('google_oauth', 'Login failed', ['error' => $e->getMessage()]);
    flash('ไม่สามารถเข้าสู่ระบบด้วย Google ได้ กรุณาลองใหม่', 'error');
    redirect('login.php');
}

// ─── helpers ─────────────────────────────────────────────────────────────────

function google_decode_jwt_payload(string $jwt): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return [];
    }
    $payload = strtr($parts[1], '-_', '+/');
    $pad = strlen($payload) % 4;
    if ($pad > 0) {
        $payload .= str_repeat('=', 4 - $pad);
    }
    $decoded = base64_decode($payload, true);
    if ($decoded === false) {
        return [];
    }
    $data = json_decode($decoded, true);
    return is_array($data) ? $data : [];
}

function google_post(string $url, array $data): array
{
    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        if ($curl !== false) {
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($data),
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 15,
            ]);
            $raw = curl_exec($curl);
            $curlError = curl_error($curl);
            if (PHP_VERSION_ID < 80500) {
                curl_close($curl);
            }
            if (is_string($raw) && $raw !== '') {
                return (array) (json_decode($raw, true) ?: []);
            }
            if ($curlError !== '') {
                app_log('google_oauth', 'Token endpoint connection failed', ['error' => $curlError]);
            }
        }
    }

    $context = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($data),
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $context);
    return $raw ? (array) (json_decode($raw, true) ?: []) : [];
}

function google_get(string $url, string $accessToken): array
{
    $context = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'header'  => "Authorization: Bearer {$accessToken}\r\n",
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $context);
    return $raw ? (array) (json_decode($raw, true) ?: []) : [];
}
