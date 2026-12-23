<?php
declare(strict_types=1);

namespace Coco;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function get(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $db   = getenv('DB_NAME') ?: 'coco_db';
        $user = getenv('DB_USER') ?: (getenv('USER') ?: 'mouhamadousarr');
        $pass = getenv('DB_PASS') ?: '';
        $sock = getenv('DB_SOCKET') ?: '/tmp/mysql.sock';

        $dsn = file_exists($sock) && $host === '127.0.0.1'
            ? "mysql:unix_socket={$sock};dbname={$db};charset=utf8mb4"
            : "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";

        self::$pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_PERSISTENT         => true,
        ]);

        return self::$pdo;
    }

    public static function ping(): bool
    {
        try {
            self::get()->query('SELECT 1');
            return true;
        } catch (PDOException) {
            return false;
        }
    }
}
