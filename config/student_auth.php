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
