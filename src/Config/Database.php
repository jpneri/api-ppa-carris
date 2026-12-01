<?php

declare(strict_types=1);

namespace PpaCarris\Api\Config;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;

class Database
{
    private static ?Connection $connection = null;

    public static function getConnection(): Connection
    {
        if (self::$connection === null) {
            self::$connection = self::createConnection();
        }
        return self::$connection;
    }

    private static function createConnection(): Connection
    {
        $config = [
            'dbname' => App::env('DB_NAME') ?: 'ppa_carris',
            'user' => App::env('DB_USER') ?: 'root',
            'password' => App::env('DB_PASSWORD') ?? '',
            'host' => App::env('DB_HOST') ?: '',
            'port' => (int) (App::env('DB_PORT') ?: 3306),
            'driver' => 'pdo_mysql',
            'charset' => 'utf8mb4',
            'options' => [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
                \PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ],
        ];

        try {
            return DriverManager::getConnection($config);
        } catch (Exception $e) {
            throw new \RuntimeException('Erro ao conectar com o banco de dados: ' . $e->getMessage());
        }
    }

    public static function closeConnection(): void
    {
        if (self::$connection !== null) {
            self::$connection->close();
            self::$connection = null;
        }
    }
}
