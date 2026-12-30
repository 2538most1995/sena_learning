<?php
declare(strict_types=1);

// Load this for both the legacy private configuration and the standard setup.
$sdlAuthConfig = is_file(__DIR__ . '/student_api.php') ? require __DIR__ . '/student_api.php' : [];
$sdlAuthConfig = is_array($sdlAuthConfig) ? $sdlAuthConfig : [];
foreach ([
    'URL' => ['sdl_auth_url', 'https://krumost.com/SDL_school/api/v1/integrations/student-data/learning-student-authenticate'],
    'TOKEN' => ['sdl_auth_token', ''],
] as $sdlSuffix => [$sdlConfigKey, $sdlDefault]) {
    $sdlEnvKey = 'SENA_LEARNING_SDL_AUTH_' . $sdlSuffix;
    $sdlConstant = 'SDL_STUDENT_AUTH_' . $sdlSuffix;
    if (!defined($sdlConstant)) {
        define($sdlConstant, trim((string) (
            getenv($sdlEnvKey) ?: getenv('REDIRECT_' . $sdlEnvKey)
            ?: ($_SERVER[$sdlEnvKey] ?? '') ?: ($_SERVER['REDIRECT_' . $sdlEnvKey] ?? '')
            ?: ($sdlAuthConfig[$sdlConfigKey] ?? '') ?: $sdlDefault
        )));
    }
}
unset($sdlAuthConfig, $sdlSuffix, $sdlConfigKey, $sdlDefault, $sdlEnvKey, $sdlConstant);

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $cookie = session_get_cookie_params();
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (defined('APP_URL') && parse_url(APP_URL, PHP_URL_SCHEME) === 'https');
    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $cookiePath = dirname($scriptPath);
    $cookiePath = preg_replace('#/(?:admin|auth|api)(?:/.*)?$#', '', $cookiePath) ?: '';
    $cookiePath = '/' . trim($cookiePath, '/');
    if ($cookiePath !== '/') {
        $cookiePath .= '/';
    }
    session_set_cookie_params([
        'lifetime' => $cookie['lifetime'],
        'path' => $cookiePath,
        'domain' => $cookie['domain'],
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
