<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    private static ?Database $instance = null;

    private PDO $pdo;

    private function __construct()
    {
        $db = Config::get('db', []);
        $dsn = !empty($db['socket'])
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $db['socket'], $db['name'])
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], (int) $db['port'], $db['name']);

        $this->pdo = new PDO($dsn, (string) $db['user'], (string) $db['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);

        $decalage = (new \DateTimeImmutable('now'))->format('P');
        $requete = $this->pdo->prepare('SET time_zone = :tz');
        $requete->execute(['tz' => $decalage]);
    }

    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new Database();
        }

        return self::$instance;
    }

    public function getConnexion(): PDO
    {
        return $this->pdo;
    }

    private function __clone()
    {
    }

    public function __wakeup(): void
    {
        throw new \LogicException('Le Singleton Database ne peut pas être désérialisé.');
    }
}
