<?php
declare(strict_types=1);

namespace SaigonBite;

use DateTimeImmutable;
use PDO;
use Throwable;

/** One MySQL/MariaDB connection and the transaction helper: one use case = one transaction. */
final class Database
{
    private PDO $pdo;

    /** @param ?string $timezone PHP time zone name (config 'timezone'); the MySQL session uses the same offset so that
     *  NOW(), created_at and the report periods agree with the dates PHP shows, whatever the time zone of the server. */
    public function __construct(array $db, ?string $timezone = null)
    {
        $dsn = $db['socket'] !== ''
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $db['socket'], $db['name'])
            : sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']);
        $this->pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_FOUND_ROWS   => true,       // rowCount() = rows matched, not only changed
        ]);
        if ($timezone !== null && $timezone !== '') {
            $offset = (new \DateTimeImmutable('now', new \DateTimeZone($timezone)))->format('P');      // e.g. +07:00
            $this->pdo->exec("SET time_zone = '$offset'");
        }
    }

    public static function fromConfig(?array $config = null): self
    {
        $config ??= require dirname(__DIR__) . '/config.php';
        return new self($config['db'], $config['timezone'] ?? null);
    }

    /**
     * Runs $work(PDO) in a transaction: commit on success, roll back on any exception, so a failed
     * use case never leaves a partial change (post-conditions of UC2, UC3 and UC5).
     */
    public function transaction(callable $work)
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work($this->pdo);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Current time of the database server: the same clock that stamps created_at. */
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable((string) $this->pdo->query('SELECT NOW()')->fetchColumn());
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }
}
