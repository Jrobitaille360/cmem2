<?php

namespace Pomo\Models;

use PDO;

/**
 * SyncResource — accès générique aux tables synchronisées du plugin Pomo
 * (pomo_sessions, pomo_tasks), directive pomodoro #690.
 *
 * Contrat commun :
 *  - id = UUID v4 généré par le client (clé primaire globale) ;
 *  - lignes scopées par user_id ;
 *  - DELETE = tombstone (deleted_at), visible dans le delta GET ?since= ;
 *  - updated_at / deleted_at en UTC (UTC_TIMESTAMP()).
 *
 * La définition des champs (clé JSON → colonne, type, contraintes) vit dans
 * Pomo\Services\SyncSchema ; ce modèle ne fait que lire/écrire des colonnes.
 */
class SyncResource
{
    private PDO $db;

    public function __construct(private string $table)
    {
        require_once __DIR__ . '/../../auth_groups/database.php';
        $this->db = \Database::getInstance()->getConnection();
    }

    /** Ligne brute par id, tous utilisateurs, tombstones incluses. */
    public function findAnyById(string $id): ?array
    {
        $st = $this->db->prepare("SELECT * FROM `{$this->table}` WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Lignes vivantes de l'utilisateur (sans $since) ou delta depuis $since
     * (lignes modifiées, tombstones incluses ; >= pour ne rien perdre à la seconde près).
     * $filters : colonne → valeur exacte (colonnes issues de SyncSchema, jamais de l'entrée brute).
     *
     * @param array<string, int|string> $filters
     */
    public function listForUser(int $userId, ?string $since, array $filters = []): array
    {
        $where  = ['user_id = ?'];
        $params = [$userId];
        if ($since === null) {
            $where[] = 'deleted_at IS NULL';
        } else {
            $where[]  = 'updated_at >= ?';
            $params[] = $since;
        }
        foreach ($filters as $col => $value) {
            $where[]  = "`{$col}` = ?";
            $params[] = $value;
        }
        $st = $this->db->prepare(
            "SELECT * FROM `{$this->table}` WHERE " . implode(' AND ', $where) . ' ORDER BY updated_at, id'
        );
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string, mixed> $columns colonnes métier (sans id/user_id/updated_at) */
    public function insert(string $id, int $userId, array $columns): void
    {
        $names  = array_keys($columns);
        $cols   = implode(', ', array_map(fn($c) => "`{$c}`", $names));
        $params = implode(', ', array_fill(0, count($names), '?'));
        $sql    = "INSERT INTO `{$this->table}` (id, user_id, {$cols}, updated_at)
                   VALUES (?, ?, {$params}, UTC_TIMESTAMP())";
        $this->db->prepare($sql)->execute(array_merge([$id, $userId], array_values($columns)));
    }

    /** @param array<string, mixed> $columns colonnes à modifier */
    public function update(string $id, int $userId, array $columns): void
    {
        $set = implode(', ', array_map(fn($c) => "`{$c}` = ?", array_keys($columns)));
        $set = $set === '' ? '' : $set . ', ';
        $sql = "UPDATE `{$this->table}` SET {$set}updated_at = UTC_TIMESTAMP()
                WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
        $this->db->prepare($sql)->execute(array_merge(array_values($columns), [$id, $userId]));
    }

    public function markDeleted(string $id, int $userId): void
    {
        $this->db->prepare(
            "UPDATE `{$this->table}` SET deleted_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
             WHERE id = ? AND user_id = ? AND deleted_at IS NULL"
        )->execute([$id, $userId]);
    }

    /** Heure serveur UTC (même horloge que updated_at). */
    public function serverNow(): string
    {
        return (string) $this->db->query('SELECT UTC_TIMESTAMP()')->fetchColumn();
    }
}
