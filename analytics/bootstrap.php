<?php
declare(strict_types=1);

const ANALYTICS_CONFIG_FILE = __DIR__ . '/config.local.php';

function analytics_configured(): bool
{
    return is_file(ANALYTICS_CONFIG_FILE);
}

function analytics_config(): array
{
    static $config;

    if ($config === null) {
        if (!analytics_configured()) {
            throw new RuntimeException('O painel ainda não foi configurado.');
        }

        $loaded = require ANALYTICS_CONFIG_FILE;
        if (!is_array($loaded)) {
            throw new RuntimeException('A configuração do painel é inválida.');
        }
        $config = $loaded;
    }

    return $config;
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('aevin_analytics');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/analytics/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function valid_csrf(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function is_authenticated(): bool
{
    if (empty($_SESSION['analytics_authenticated'])) {
        return false;
    }

    $now = time();
    $loginTime = (int) ($_SESSION['analytics_login_time'] ?? 0);
    $lastActivity = (int) ($_SESSION['analytics_last_activity'] ?? $loginTime);

    if ($loginTime === 0 || $now - $loginTime > 28800 || $now - $lastActivity > 1800) {
        $_SESSION = [];
        return false;
    }

    $_SESSION['analytics_last_activity'] = $now;
    return true;
}

function require_authentication(): void
{
    if (!is_authenticated()) {
        header('Location: /analytics/');
        exit;
    }
}

function client_key(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return hash('sha256', $ip);
}

function rate_limit_file(): string
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR
        . 'aevin-login-' . client_key() . '.json';
}

function login_attempts(): array
{
    $file = rate_limit_file();
    if (!is_file($file)) {
        return ['count' => 0, 'first' => time()];
    }

    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data) || time() - (int) ($data['first'] ?? 0) > 900) {
        @unlink($file);
        return ['count' => 0, 'first' => time()];
    }

    return [
        'count' => (int) ($data['count'] ?? 0),
        'first' => (int) ($data['first'] ?? time()),
    ];
}

function login_is_blocked(): bool
{
    return login_attempts()['count'] >= 5;
}

function register_failed_login(): void
{
    $attempts = login_attempts();
    $attempts['count']++;
    file_put_contents(rate_limit_file(), json_encode($attempts), LOCK_EX);
}

function clear_login_attempts(): void
{
    @unlink(rate_limit_file());
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
