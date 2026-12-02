<?php

namespace AppWords\Models;

use PDO;

/**
 * Accès à la table app_words (migration docs/20261202_app_words.sql).
 */
class AppWordStore
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? \Database::getInstance()->getConnection();
    }

    /**
     * Mots actifs triés + date de la dernière modification de la liste (ajout ou retrait).
     *
     * @return array{words: string[], updated_at: ?string}
     */
    public function listActive(string $appId, string $lang): array
    {
        $st = $this->db->prepare(
            'SELECT word FROM app_words WHERE app_id = :app AND lang = :lang AND removed_at IS NULL ORDER BY word'
        );
        $st->execute(['app' => $appId, 'lang' => $lang]);
        $words = $st->fetchAll(PDO::FETCH_COLUMN);

        $st = $this->db->prepare('SELECT MAX(updated_at) FROM app_words WHERE app_id = :app AND lang = :lang');
        $st->execute(['app' => $appId, 'lang' => $lang]);
        $updated = $st->fetchColumn();

        return ['words' => array_map('strval', $words), 'updated_at' => $updated ?: null];
    }

    /** Toutes les lignes (actives et retirées), pour la modération. */
    public function listAll(string $appId, string $lang): array
    {
        $st = $this->db->prepare(
            'SELECT word, added_by_device_id, added_by_user_id, created_at, removed_at, removed_by_user_id
               FROM app_words WHERE app_id = :app AND lang = :lang ORDER BY word'
        );
        $st->execute(['app' => $appId, 'lang' => $lang]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $appId, string $lang, string $word): ?array
    {
        $st = $this->db->prepare('SELECT * FROM app_words WHERE app_id = :app AND lang = :lang AND word = :word');
        $st->execute(['app' => $appId, 'lang' => $lang, 'word' => $word]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** true si la ligne a été créée, false si elle existait déjà (ajout concurrent). */
    public function insert(string $appId, string $lang, string $word, ?string $deviceId, ?int $userId): bool
    {
        $st = $this->db->prepare(
            'INSERT IGNORE INTO app_words (app_id, lang, word, added_by_device_id, added_by_user_id)
             VALUES (:app, :lang, :word, :device, :user)'
        );
        $st->execute(['app' => $appId, 'lang' => $lang, 'word' => $word, 'device' => $deviceId, 'user' => $userId]);
        return $st->rowCount() === 1;
    }

    public function block(int $id, int $adminUserId): void
    {
        $st = $this->db->prepare(
            'UPDATE app_words SET removed_at = NOW(), removed_by_user_id = :admin WHERE id = :id AND removed_at IS NULL'
        );
        $st->execute(['admin' => $adminUserId, 'id' => $id]);
    }

    public function purge(int $id): void
    {
        $st = $this->db->prepare('DELETE FROM app_words WHERE id = :id');
        $st->execute(['id' => $id]);
    }
}
