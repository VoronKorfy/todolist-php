<?php
declare(strict_types=1);

class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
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