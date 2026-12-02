<?php

namespace Assistant\Models;

use Database;
use PDO;

/**
 * Table assistant_daily_summary (API-09, task #259, docs/20261201_daily_summary_timezone_mode.sql).
 * Une ligne par usager ; absence de ligne = { enabled: false, send_time: "07:00" }.
 */
class DailySummaryStore
{
    public const DEFAULT_TIME = '07:00';

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    public function find(int $userId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM assistant_daily_summary WHERE user_id = ?');
        $st->execute([$userId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Insère ou remplace les préférences (last_sent_on conservé). */
    public function save(int $userId, bool $enabled, string $sendTime): void
    {
        $this->pdo->prepare(
            'INSERT INTO assistant_daily_summary (user_id, enabled, send_time) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), send_time = VALUES(send_time)'
        )->execute([$userId, $enabled ? 1 : 0, $sendTime . ':00']);
    }

    /** Vue publique : { enabled, send_time "HH:MM" } ; défaut si jamais réglé. */
    public static function format(?array $row): array
    {
        return [
            'enabled'   => $row !== null && (int) $row['enabled'] === 1,
            'send_time' => $row !== null ? substr((string) $row['send_time'], 0, 5) : self::DEFAULT_TIME,
        ];
    }
}
