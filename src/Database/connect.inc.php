<?php
declare(strict_types=1);

class Database
{
    private static ?PDO $connection = null;

    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            $configPath = __DIR__ . '/../../config/database.php';
            $config = require (is_file($configPath)
                ? $configPath
                : __DIR__ . '/../../config/database.example.php');
            foreach (['host' => 'DB_HOST', 'dbname' => 'DB_NAME', 'username' => 'DB_USER', 'password' => 'DB_PASS'] as $key => $environmentKey) {
                $value = getenv($environmentKey);
                if ($value !== false) {
                    $config[$key] = $value;
                }
            }
            if (in_array('', [$config['host'], $config['dbname'], $config['username'], $config['password']], true)) {
                error_log('Database configuration is incomplete; configure DB_HOST, DB_NAME, DB_USER, and DB_PASS.');
                http_response_code(500);
                exit('Database service is not configured.');
            }

            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                $config['host'],
                $config['dbname'],
                $config['charset']
            );

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            try {
                self::$connection = new PDO($dsn, $config['username'], $config['password'], $options);
                self::$connection->exec("SET time_zone = '+04:00'");
            } catch (PDOException $e) {
                error_log('Database connection failed: ' . $e->getMessage());
                http_response_code(500);
                exit('Database service is temporarily unavailable.');
            }
        }

        return self::$connection;
    }
}