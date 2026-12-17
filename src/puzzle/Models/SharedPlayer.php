<?php

namespace Puzzle\Models;

use AuthGroups\Models\BaseModel;
use PDO;

/**
 * Joueurs d'une partie partagée (puzzle_shared_players, #896).
 *
 * Une place est tenue par un appareil et / ou un compte. Un appareil retrouve sa place par
 * lui-même, ou par le compte auquel il est lié (autre appareil du même joueur).
 */
class SharedPlayer extends BaseModel
{
    protected $table = 'puzzle_shared_players';

    /** Condition « cette place est celle de l'appelant » ; paramètres : meParams(). */
    public const ME = '((p.device_type = ? AND p.device_id = ?) OR p.user_id = ?)';

    public function create()
    {
        throw new \LogicException('Utiliser add()');
    }

    public function update()
    {
        throw new \LogicException('Utiliser les méthodes spécifiques');
    }

    /** [device_type, device_id, user_id] — un user_id NULL ne correspond à aucune ligne en SQL. */
    public static function meParams(array $device): array
    {
        return [
            ($device['_device_type'] ?? 'web') === 'android' ? 'android' : 'web',
            (int) $device['id'],
            empty($device['user_id']) ? null : (int) $device['user_id'],
        ];
    }

    /** Ajoute un joueur. $device = null : place réservée à un compte (partie par pseudonyme). */
    public function add(int $sharedId, int $seat, bool $isCreator, ?array $device, ?int $userId, ?string $name): int
    {
        [$type, $deviceId] = $device ? self::meParams($device) : [null, null];
        $this->getDb()->prepare(
            'INSERT INTO puzzle_shared_players
                 (shared_id, seat, is_creator, device_type, device_id, user_id, display_name, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ' . ($device ? 'NOW()' : 'NULL') . ')'
        )->execute([$sharedId, $seat, $isCreator ? 1 : 0, $type, $deviceId, $userId, $name]);
        return (int) $this->getDb()->lastInsertId();
    }

    /** Libère la place ; si le créateur part, son rôle est transmis. Retourne le nombre de joueurs restants. */
    public function remove(int $sharedId, int $playerId): int
    {
        $db = $this->getDb();
        $db->beginTransaction();
        try {
            // Même verrou que join() : deux départs simultanés ne laissent pas la partie sans créateur
            $db->prepare('SELECT id FROM puzzle_shared WHERE id = ? FOR UPDATE')->execute([$sharedId]);
            $db->prepare('DELETE FROM puzzle_shared_players WHERE id = ?')->execute([$playerId]);
            self::ensureCreator($db, $sharedId);
            $stmt = $db->prepare('SELECT COUNT(*) FROM puzzle_shared_players WHERE shared_id = ?');
            $stmt->execute([$sharedId]);
            $left = (int) $stmt->fetchColumn();
            $db->commit();
            return $left;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Partie sans créateur : le plus ancien joueur le devient. */
    public static function ensureCreator(PDO $db, int $sharedId): void
    {
        $stmt = $db->prepare('SELECT COALESCE(SUM(is_creator), 0) FROM puzzle_shared_players WHERE shared_id = ?');
        $stmt->execute([$sharedId]);
        if ((int) $stmt->fetchColumn() === 0) {
            $db->prepare('UPDATE puzzle_shared_players SET is_creator = 1 WHERE shared_id = ? ORDER BY id LIMIT 1')
                ->execute([$sharedId]);
        }
    }

    /** Partie active + place de l'appelant (player_*), ou null s'il n'y joue pas. */
    public function findGame(string $sharedUid, array $device): ?array
    {
        $me   = self::meParams($device);
        $stmt = $this->getDb()->prepare(
            "SELECT ps.*, p.id AS player_id, p.seat AS player_seat, p.is_creator AS player_is_creator,
                    p.user_id AS player_user_id
               FROM puzzle_shared ps
               JOIN puzzle_shared_players p ON p.shared_id = ps.id
              WHERE ps.shared_uid = ? AND ps.status = 'active' AND " . self::ME . '
              ORDER BY (p.device_type <=> ? AND p.device_id <=> ?) DESC
              LIMIT 1'
        );
        $stmt->execute([$sharedUid, ...$me, $me[0], $me[1]]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Présence, écrite au plus toutes les 3 secondes (polling). */
    public function touch(int $playerId): void
    {
        $this->getDb()->prepare(
            'UPDATE puzzle_shared_players SET last_seen_at = NOW()
              WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 3 SECOND)'
        )->execute([$playerId]);
    }

    public function countActiveGames(array $device): int
    {
        $stmt = $this->getDb()->prepare(
            "SELECT COUNT(DISTINCT ps.id) FROM puzzle_shared ps
               JOIN puzzle_shared_players p ON p.shared_id = ps.id
              WHERE ps.status = 'active' AND " . self::ME
        );
        $stmt->execute(self::meParams($device));
        return (int) $stmt->fetchColumn();
    }

    /**
     * Joueurs de plusieurs parties, par place : [shared_id => [joueur, …]].
     * _id et _device sont internes : publicList() les retire avant de répondre.
     */
    public function byGames(array $sharedIds, array $device, string $appId, int $activeWindow): array
    {
        if (!$sharedIds) {
            return [];
        }
        $in   = implode(',', array_fill(0, count($sharedIds), '?'));
        $stmt = $this->getDb()->prepare(
            "SELECT p.id, p.shared_id, p.seat, p.is_creator, p.user_id, p.device_type, p.device_id,
                    COALESCE(p.display_name, aus.pseudonym) AS name,
                    COALESCE(p.last_seen_at >= NOW() - INTERVAL ? SECOND, 0) AS active
               FROM puzzle_shared_players p
               LEFT JOIN app_user_settings aus ON aus.user_id = p.user_id AND aus.app_id = ?
              WHERE p.shared_id IN ({$in})
              ORDER BY p.shared_id, p.seat"
        );
        $stmt->execute([$activeWindow, $appId, ...$sharedIds]);

        [$type, $deviceId, $userId] = self::meParams($device);
        $games = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $isDevice = $r['device_type'] === $type && (int) $r['device_id'] === $deviceId;
            $games[(int) $r['shared_id']][] = [
                'seat'       => (int) $r['seat'],
                'name'       => $r['name'],
                'is_creator' => (bool) $r['is_creator'],
                'is_you'     => $isDevice || ($userId !== null && (int) $r['user_id'] === $userId),
                'active'     => (bool) $r['active'],
                '_id'        => (int) $r['id'],
                '_device'    => $isDevice,
            ];
        }

        // Un appareil anonyme lié ensuite à un compte déjà présent correspond à deux places :
        // celle de l'appareil l'emporte, comme dans findGame().
        foreach ($games as $id => $players) {
            if (in_array(true, array_column($players, '_device'), true)) {
                foreach ($players as $i => $p) {
                    $games[$id][$i]['is_you'] = $p['_device'];
                }
            }
        }
        return $games;
    }

    /** Retire les champs internes. */
    public static function publicList(array $players): array
    {
        return array_map(fn($p) => array_diff_key($p, ['_id' => 1, '_device' => 1]), $players);
    }
}
