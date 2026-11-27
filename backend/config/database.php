<?php
// backend/config/database.php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

class Database {
    private static ?PDO $instance = null;
    private static ?string $lastError = null;

    private static string $host = '127.0.0.1';
    private static string $port = '3306';
    private static string $dbName = 'seteinc_app';
    private static string $user = 'root';
    private static string $pass = '';

    public static function getLastError(): ?string {
        return self::$lastError;
    }

    public static function getConfiguredDbName(): string {
        $dbName = heylex_env('DB_NAME', self::$dbName);
        return ($dbName !== null && $dbName !== '') ? $dbName : self::$dbName;
    }

    public static function getConnection(): ?PDO {
        if (self::$instance === null) {
            self::$lastError = null;
            try {
                $host = heylex_env('DB_HOST', self::$host) ?: self::$host;
                $port = heylex_env('DB_PORT', self::$port) ?: self::$port;
                $dbName = self::getConfiguredDbName();
                $user = heylex_env('DB_USER', self::$user);
                $user = ($user !== null && $user !== '') ? $user : self::$user;
                $pass = heylex_env('DB_PASS', self::$pass);
                $pass = $pass !== null ? $pass : self::$pass;

                $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ];
                self::$instance = new PDO($dsn, $user, $pass, $options);
            } catch (PDOException $e) {
                self::$lastError = $e->getMessage();
                error_log('[HEYLEX DB] ' . $e->getMessage());
                return null;
            }
        }
        return self::$instance;
    }
}

