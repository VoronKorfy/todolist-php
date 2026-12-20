<?php
declare(strict_types=1);

class Session
{
    public static function start(): void
    {
        self::enforceOptionalAccessGate();
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_samesite', 'Lax');
            ini_set('session.use_strict_mode', '1');
            if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443') {
                ini_set('session.cookie_secure', '1');
            }
            session_start();
        }
    }

    private static function enforceOptionalAccessGate(): void
    {
        $expectedPassword = getenv('APP_ACCESS_PASSWORD');
        if ($expectedPassword === false || $expectedPassword === '') return;
        if (strlen($expectedPassword) < 16) {
            error_log('APP_ACCESS_PASSWORD must contain at least 16 characters.');
            http_response_code(500);
            exit('Private access is not configured securely.');
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
        if (!$isHttps) {
            http_response_code(403);
            exit('Private access requires HTTPS.');
        }
        $expectedUser = getenv('APP_ACCESS_USER') ?: 'taskmanager';
        $user = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
        $password = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');
        if (hash_equals($expectedUser, $user) && hash_equals($expectedPassword, $password)) return;
        header('WWW-Authenticate: Basic realm="TaskManager", charset="UTF-8"');
        http_response_code(401);
        exit('Authentication required.');
    }

    public static function csrfToken(): string
    {
        self::start();
        if (!isset($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(): bool
    {
        self::start();
        $token = (string) ($_POST['_csrf'] ?? '');
        return $token !== '' && isset($_SESSION['_csrf_token'])
            && hash_equals($_SESSION['_csrf_token'], $token);
    }

    public static function setFlash(string $type, string $message): void
    {
        self::start();
        $_SESSION['_flash'] = [
            'type'    => $type,
            'message' => $message,
        ];
    }

    /** @return array{type: string, message: string}|null */
    public static function getFlash(): ?array
    {
        self::start();
        if (!isset($_SESSION['_flash'])) {
            return null;
        }
        $flash = $_SESSION['_flash'];
        unset($_SESSION['_flash']);
        return $flash;
    }

    /** @param array<string, mixed> $filters */
    public static function saveFilters(array $filters): void
    {
        self::start();
        $_SESSION['task_filters'] = $filters;
    }

    /** @return array<string, mixed> */
    public static function getFilters(): array
    {
        self::start();
        return $_SESSION['task_filters'] ?? [];
    }

    public static function clearFilters(): void
    {
        self::start();
        unset($_SESSION['task_filters']);
    }
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}