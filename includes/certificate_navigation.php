<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function certificate_course_back_link(array $attempt, array $query): array
{
    $from = $query['from'] ?? null;
    if ($from === 'result') {
        return [attempt_url(app_base_url() . '/result.php', $attempt), 'กลับหน้าผลการเรียน'];
    }

    $home = app_base_url() . '/index.php';
    if ($from === 'library' || $from === 'certificates') {
        $parameters = certificate_back_query($query, ['q', 'category', 'status']);
        if ($from === 'certificates') {
            return [$home . $parameters . '#learning-certificates', 'กลับไปเกียรติบัตรของฉัน'];
        }
        return [$home . $parameters . '#learning-library', 'กลับคลังหลักสูตร'];
    }

    return [$home . '#learning-library', 'กลับหน้าเรียน'];
}

function certificate_back_query(array $query, array $allowedKeys): string
{
    $parameters = [];
    foreach ($allowedKeys as $key) {
        $value = $query[$key] ?? null;
        if (is_string($value) && $value !== '') {
            $parameters[$key] = mb_substr($value, 0, 150, 'UTF-8');
        }
    }
    return $parameters ? '?' . http_build_query($parameters) : '';
}

function certificate_public_back_link(array $certificate): array
{
    $base = app_base_url();
    $fallback = [$base . '/index.php#learning-library', 'กลับหน้าเรียน'];
    $referrer = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    if (!is_array($referrer) || empty($referrer['host']) || isset($referrer['user']) || isset($referrer['pass'])
        || !in_array($referrer['scheme'] ?? '', ['http', 'https'], true)) {
        return $fallback;
    }

    $authority = $referrer['host'] . (isset($referrer['port']) ? ':' . $referrer['port'] : '');
    if (strcasecmp($authority, (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) {
        return $fallback;
    }

    // Rebuild only recognized local links. An issued certificate code grants no access to quiz answers.
    $path = $referrer['path'] ?? '';
    parse_str($referrer['query'] ?? '', $query);
    if ($path === $base . '/shared_quiz.php' && ($certificate['certificate_source'] ?? '') === 'public_quiz'
        && ($query['attempt'] ?? null) === (string) $certificate['id']
        && is_string($query['token'] ?? null) && hash_equals((string) $certificate['access_token'], $query['token'])
        && is_string($query['share'] ?? null)) {
        $share = public_quiz_share_by_token($query['share']);
        if ($share && (int) $share['id'] === (int) $certificate['share_id']) {
            return [$base . '/' . public_quiz_attempt_url($share, $certificate), 'กลับหน้าผลแบบทดสอบ'];
        }
    }

    if ($path === $base . '/admin/attempts.php' && current_admin_user()) {
        $parameters = certificate_back_query($query, ['course_id', 'audience', 'q', 'group', 'level', 'status', 'certificate']);
        return [$path . $parameters, 'กลับหน้าผลการเรียน'];
    }
    if ($path === $base . '/admin/users.php' && current_admin_user()) {
        $parameters = certificate_back_query($query, ['q', 'type', 'group', 'level', 'progress', 'view_user']);
        return [$path . $parameters . (isset($query['view_user']) ? '#learner-detail' : ''), 'กลับหน้าบัญชีผู้ใช้'];
    }

    return $fallback;
}
