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

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    $cookie = session_get_cookie_params();
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (defined('APP_URL') && parse_url(APP_URL, PHP_URL_SCHEME) === 'https');
    session_set_cookie_params(['lifetime' => $cookie['lifetime'], 'path' => $cookie['path'],
        'domain' => $cookie['domain'], 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}
