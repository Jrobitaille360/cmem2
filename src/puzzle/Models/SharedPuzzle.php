<?php

namespace Puzzle\Models;

use AuthGroups\Models\BaseModel;
use AuthGroups\Utils\DateHelper;
use PDO;
use Puzzle\Services\Lang;

class SharedPuzzle extends BaseModel
{
    protected $table = 'puzzle_shared';

    public function create()
    {
        throw new \LogicException('Utiliser createFromData()');
    }

    public function update()
    {
        throw new \LogicException('Utiliser les méthodes spécifiques');
    }

    /** Crée un casse-tête partagé et retourne son ID. */
    public function createFromData(array $data): int
    {
        $stmt = $this->getDb()->prepare("
            INSERT INTO puzzle_shared
                (shared_uid, image_id, piece_count, grid_rows, grid_cols, piece_type, rotation_enabled, seed, creator_id, partner_id, max_players, completion, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'active')
        ");
        $stmt->execute([
            $data['shared_uid'],
            $data['image_id'],
            $data['piece_count'],
            $data['rows'] ?? null,
            $data['cols'] ?? null,
            $data['piece_type'] ?? 'jigsaw',
            empty($data['rotation_enabled']) ? 0 : 1,
            $data['seed'] ?? null,
            $data['creator_id'] ?? null,
            $data['partner_id'] ?? null,
            $data['max_players'] ?? 2,
        ]);
        return (int) $this->getDb()->lastInsertId();
    }

    /** Pose un nouveau code d'invitation (seul le hachage est stocké) ; l'ancien cesse de fonctionner. */
    public function setInvite(int $id, string $code, int $hours): void
    {
        $this->getDb()->prepare(
            'UPDATE puzzle_shared SET join_code_hash = ?, join_expires_at = NOW() + INTERVAL ? HOUR WHERE id = ?'
        )->execute([hash('sha256', $code), $hours, $id]);
    }

    /** ID de la partie active désignée par un code valide, ou null. */
    public function findIdByInvite(string $code): ?int
    {
        $stmt = $this->getDb()->prepare(
            "SELECT id FROM puzzle_shared
              WHERE join_code_hash = ? AND join_expires_at > NOW() AND status = 'active'"
        );
        $stmt->execute([hash('sha256', $code)]);
        return ((int) $stmt->fetchColumn()) ?: null;
    }

    /**
     * Donne à l'appareil la première place libre.
     * Retourne null si c'est fait (ou s'il jouait déjà), sinon le code d'erreur.
     */
    public function join(int $sharedId, array $device, string $name, string $appId, int $maxGames): ?string
    {
        $db      = $this->getDb();
        $players = new SharedPlayer();
        $db->beginTransaction();
        try {
            // Verrou sur la partie : deux arrivées simultanées ne prennent pas la même place
            $stmt = $db->prepare("SELECT max_players FROM puzzle_shared WHERE id = ? AND status = 'active' FOR UPDATE");
            $stmt->execute([$sharedId]);
            $max     = (int) $stmt->fetchColumn();
            $current = $players->byGames([$sharedId], $device, $appId, 0)[$sharedId] ?? [];
            $names   = array_map(fn($p) => mb_strtolower((string) $p['name']), $current);

            $error = match (true) {
                $max === 0                                                    => 'INVITE_INVALID',
                in_array(true, array_column($current, 'is_you'), true)        => null,
                count($current) >= $max                                       => 'GAME_FULL',
                in_array(mb_strtolower($name), $names, true)                  => 'NAME_TAKEN',
                $players->countActiveGames($device) >= $maxGames              => 'TOO_MANY_GAMES',
                default                                                       => '',
            };
            if ($error === '') {
                $seat = min(array_diff(range(1, $max), array_column($current, 'seat')));
                $players->add($sharedId, $seat, false, $device, SharedPlayer::meParams($device)[2], $name);
                $error = null;
            }
            $db->commit();
            return $error;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Parties actives de l'appareil (ou de son compte), ou la seule partie $onlyId.
     * creator_pseudo, partner_pseudo et partner_active servent les clients à deux joueurs ;
     * les autres lisent players[].
     */
    public function listActiveForDevice(array $device, string $appId, int $pollActiveWindow = 10, ?int $onlyId = null): array
    {
        $me   = SharedPlayer::meParams($device);
        $stmt = $this->getDb()->prepare("
            SELECT ps.*,
                   pi.uid AS image_uid,
                   COALESCE((SELECT label FROM puzzle_image_translations WHERE image_id = pi.id AND lang = ?),
                            (SELECT label FROM puzzle_image_translations WHERE image_id = pi.id AND lang = 'fr'), '') AS image_label
              FROM puzzle_shared ps
              JOIN puzzle_images pi ON pi.id = ps.image_id
             WHERE ps.status = 'active'
               AND (? IS NULL OR ps.id = ?)
               AND EXISTS (SELECT 1 FROM puzzle_shared_players p WHERE p.shared_id = ps.id AND " . SharedPlayer::ME . ")
             ORDER BY ps.last_activity_at DESC
        ");
        $stmt->execute([Lang::fromRequest(), $onlyId, $onlyId, ...$me]);
        $rows    = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $players = (new SharedPlayer())->byGames(array_map(fn($r) => (int) $r['id'], $rows), $device, $appId, $pollActiveWindow);
        $apiBase = defined('API_BASE_URL') ? rtrim(\API_BASE_URL, '/') : '';

        return array_map(function ($r) use ($players, $apiBase, $me, $appId, $pollActiveWindow) {
            $all     = $players[(int) $r['id']] ?? [];
            $others  = array_filter($all, fn($p) => !$p['is_you']);
            $mine    = array_values(array_filter($all, fn($p) => $p['is_you']))[0] ?? null;
            $creator = array_values(array_filter($all, fn($p) => $p['is_creator']))[0] ?? null;

            return [
                'uid'              => $r['shared_uid'],
                'image_uid'        => $r['image_uid'],
                'image_label'      => $r['image_label'],
                'thumb_url'        => "{$apiBase}/puzzle/thumb/{$r['image_uid']}",
                'piece_count'      => (int) $r['piece_count'],
                ...self::settings($r),
                'completion'       => (int) $r['completion'],
                'status'           => $r['status'],
                'is_creator'       => (bool) ($mine['is_creator'] ?? false),
                'creator_pseudo'   => $creator['name'] ?? '',
                'partner_pseudo'   => implode(', ', array_filter(array_column($others, 'name'))),
                'partner_active'   => $this->isPartnerActive($r + ['player_user_id' => $me[2]], $all, $appId, $pollActiveWindow),
                'max_players'      => (int) $r['max_players'],
                'players'          => SharedPlayer::publicList($all),
                'last_activity_at' => DateHelper::toIso8601Local($r['last_activity_at']),
            ];
        }, $rows);
    }

    /** Réglages de la partie ; rows et cols sont null pour une partie par pseudonyme. */
    public static function settings(array $shared): array
    {
        return [
            'rows'             => $shared['grid_rows'] !== null ? (int) $shared['grid_rows'] : null,
            'cols'             => $shared['grid_cols'] !== null ? (int) $shared['grid_cols'] : null,
            'piece_type'       => $shared['piece_type'],
            'rotation_enabled' => (bool) $shared['rotation_enabled'],
        ];
    }

    /**
     * Présence du ou des autres joueurs, pour le champ partner_active.
     * Partie par pseudonyme : présent = app ouverte sur un appareil du partenaire, comme avant.
     */
    public function isPartnerActive(array $shared, array $players, string $appId, int $window): bool
    {
        if ($shared['creator_id'] === null) {
            $others = array_filter($players, fn($p) => !$p['is_you']);
            return in_array(true, array_column($others, 'active'), true);
        }
        $partnerId = (int) $shared['creator_id'] === (int) $shared['player_user_id']
            ? (int) $shared['partner_id']
            : (int) $shared['creator_id'];

        $stmt = $this->getDb()->prepare("
            SELECT COALESCE(MAX(d.last_seen_at), '2000-01-01') >= DATE_SUB(NOW(), INTERVAL ? SECOND)
            FROM (
                SELECT last_seen_at FROM android_devices WHERE user_id = ? AND app_id = ?
                UNION ALL
                SELECT last_seen_at FROM web_devices WHERE user_id = ? AND app_id = ?
            ) d
        ");
        $stmt->execute([$window, $partnerId, $appId, $partnerId, $appId]);
        return (bool) $stmt->fetchColumn();
    }

    public function updateCompletion(int $id, int $completion): void
    {
        $stmt = $this->getDb()->prepare(
            "UPDATE puzzle_shared SET completion = ?, last_activity_at = NOW() WHERE id = ?"
        );
        $stmt->execute([$completion, $id]);
    }

    public function archive(int $id): void
    {
        $stmt = $this->getDb()->prepare(
            "UPDATE puzzle_shared SET status = 'archived' WHERE id = ?"
        );
        $stmt->execute([$id]);
    }

    public function deleteById(int $id): void
    {
        $stmt = $this->getDb()->prepare("DELETE FROM puzzle_shared WHERE id = ?");
        $stmt->execute([$id]);
    }

    /** Vérifie si une partie active existe déjà entre deux utilisateurs (quelle que soit leur position créateur/partenaire). */
    public function activeGameExists(int $userA, int $userB): bool
    {
        $stmt = $this->getDb()->prepare("
            SELECT 1 FROM puzzle_shared
            WHERE status = 'active'
              AND (
                  (creator_id = ? AND partner_id = ?)
               OR (creator_id = ? AND partner_id = ?)
              )
            LIMIT 1
        ");
        $stmt->execute([$userA, $userB, $userB, $userA]);
        return (bool) $stmt->fetchColumn();
    }

    // -----------------------------------------------------------------------
    // Pièces
    // -----------------------------------------------------------------------

    /** Insère l'état initial de toutes les pièces (state = 'tray', x/y NULL, orientation tirée si demandé). */
    public function insertPieces(int $sharedId, int $pieceCount, bool $randomRotation = false): void
    {
        foreach (array_chunk(range(0, $pieceCount - 1), 500) as $chunk) {
            $values = implode(',', array_fill(0, count($chunk), "(?, ?, 'tray', ?)"));
            $params = [];
            foreach ($chunk as $pieceId) {
                array_push($params, $sharedId, $pieceId, $randomRotation ? random_int(0, 3) : 0);
            }
            $this->getDb()->prepare(
                "INSERT INTO puzzle_shared_pieces (shared_id, piece_id, state, rotation) VALUES {$values}
                 ON DUPLICATE KEY UPDATE state = 'tray'"
            )->execute($params);
        }
    }

    /** Pièces sorties du bac avec leur état complet ; $withTray : celles du bac aussi (orientation de départ). */
    public function getPieces(int $sharedId, string $appId, bool $withTray = false): array
    {
        $stmt = $this->getDb()->prepare("
            SELECT
                psp.piece_id,
                psp.state,
                psp.x,
                psp.y,
                psp.rotation,
                COALESCE(ph.display_name, aus_held.pseudonym) AS held_by,
                ph.seat AS held_by_seat,
                COALESCE(pb.display_name, aus_by.pseudonym) AS `by`,
                pb.seat AS by_seat
            FROM puzzle_shared_pieces psp
            LEFT JOIN puzzle_shared_players ph ON ph.id = psp.held_by_player_id
            LEFT JOIN puzzle_shared_players pb ON pb.id = psp.by_player_id
            LEFT JOIN app_user_settings aus_held ON aus_held.user_id = ph.user_id AND aus_held.app_id = ?
            LEFT JOIN app_user_settings aus_by   ON aus_by.user_id   = pb.user_id AND aus_by.app_id = ?
            WHERE psp.shared_id = ?
              AND (? = 1 OR psp.state != 'tray')
            ORDER BY psp.piece_id
        ");
        $stmt->execute([$appId, $appId, $sharedId, $withTray ? 1 : 0]);
        return array_map(fn($r) => [
            'piece_id' => (int) $r['piece_id'],
            'state'    => $r['state'],
            'x'        => $r['x'] !== null ? (float) $r['x'] : null,
            'y'        => $r['y'] !== null ? (float) $r['y'] : null,
            'rotation' => (int) $r['rotation'],
            'held_by'  => $r['held_by'],
            'by'       => $r['by'],
            'held_by_seat' => $r['held_by_seat'] !== null ? (int) $r['held_by_seat'] : null,
            'by_seat'      => $r['by_seat'] !== null ? (int) $r['by_seat'] : null,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Prend des pièces (tray|floating → held), toutes ou aucune.
     * $userId (compte du joueur) n'est écrit que pour permettre un retour au code 2.40.0.
     * Retourne ['ok' => true, 'event_id' => …]
     *       ou ['ok' => false, 'code' => 'LOCKED'|'HELD_BY_OTHER', 'piece_id' => …]
     */
    public function pickPieces(array $shared, array $pieceIds, int $playerId, ?int $userId): array
    {
        $sharedId = (int) $shared['id'];
        return $this->inGame($sharedId, function (PDO $db) use ($shared, $sharedId, $pieceIds, $playerId, $userId) {
            $rows = $this->piecesById($sharedId, $pieceIds);
            foreach ($pieceIds as $id) {
                $row = $rows[$id] ?? null;
                if (($row['state'] ?? null) === 'locked') {
                    return ['ok' => false, 'code' => 'LOCKED', 'piece_id' => $id];
                }
                if (($row['state'] ?? null) === 'held' && (int) $row['held_by_player_id'] !== $playerId) {
                    return ['ok' => false, 'code' => 'HELD_BY_OTHER', 'piece_id' => $id];
                }
            }

            $values = implode(',', array_fill(0, count($pieceIds), "(?, ?, 'held', ?, ?, 'tray', NOW())"));
            $params = [];
            foreach ($pieceIds as $id) {
                array_push($params, $sharedId, $id, $userId, $playerId);
            }
            $db->prepare("
                INSERT INTO puzzle_shared_pieces
                    (shared_id, piece_id, state, held_by_id, held_by_player_id, prev_state, held_at)
                VALUES {$values}
                ON DUPLICATE KEY UPDATE
                    prev_state = IF(state != 'held', state, prev_state),
                    state      = 'held',
                    held_by_id = VALUES(held_by_id),
                    held_by_player_id = VALUES(held_by_player_id),
                    held_at    = NOW()
            ")->execute($params);

            return ['ok' => true, 'event_id' => $this->logEvents($shared, $pieceIds, $playerId, $userId, true)];
        });
    }

    /**
     * Pose des pièces tenues par le joueur (held → tray|floating|locked), toutes ou aucune.
     * $drops : [['piece_id', 'x', 'y', 'rotation' (null = inchangée), 'to_tray', 'locked'], …]
     * Retourne ['ok' => true, 'pieces' => [['piece_id', 'state', 'x', 'y', 'rotation'], …], 'completion' => …, 'event_id' => …]
     *       ou ['ok' => false, 'code' => 'NOT_HELD_BY_YOU', 'piece_id' => …]
     */
    public function dropPieces(array $shared, array $drops, int $playerId, ?int $userId): array
    {
        $sharedId = (int) $shared['id'];
        return $this->inGame($sharedId, function (PDO $db) use ($shared, $sharedId, $drops, $playerId, $userId) {
            $pieceIds = array_column($drops, 'piece_id');
            $rows     = $this->piecesById($sharedId, $pieceIds);
            $placed   = [];
            foreach ($drops as $drop) {
                $row = $rows[$drop['piece_id']] ?? null;
                if (($row['state'] ?? null) !== 'held' || (int) $row['held_by_player_id'] !== $playerId) {
                    return ['ok' => false, 'code' => 'NOT_HELD_BY_YOU', 'piece_id' => $drop['piece_id']];
                }
                $placed[] = $this->place($shared, $drop, (int) $row['rotation']);
            }

            foreach (array_chunk($placed, 500) as $chunk) {
                $values = implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?)'));
                $params = [];
                foreach ($chunk as $p) {
                    array_push($params, $sharedId, $p['piece_id'], $p['state'], $p['x'], $p['y'], $p['rotation'], $userId, $playerId);
                }
                $db->prepare("
                    INSERT INTO puzzle_shared_pieces (shared_id, piece_id, state, x, y, rotation, by_id, by_player_id)
                    VALUES {$values}
                    ON DUPLICATE KEY UPDATE
                        state = VALUES(state), x = VALUES(x), y = VALUES(y), rotation = VALUES(rotation),
                        held_by_id = NULL, held_by_player_id = NULL, held_at = NULL, prev_state = 'tray',
                        by_id = VALUES(by_id), by_player_id = VALUES(by_player_id)
                ")->execute($params);
            }

            $stmt = $db->prepare("SELECT COUNT(*) FROM puzzle_shared_pieces WHERE shared_id = ? AND state = 'locked'");
            $stmt->execute([$sharedId]);
            // Arrondi vers le bas : 100 seulement quand toutes les pièces sont verrouillées (199 sur 200 → 99)
            $completion = intdiv(100 * (int) $stmt->fetchColumn(), max((int) $shared['piece_count'], 1));
            $db->prepare('UPDATE puzzle_shared SET completion = ?, last_activity_at = NOW() WHERE id = ?')
                ->execute([$completion, $sharedId]);

            return [
                'ok'         => true,
                'pieces'     => $placed,
                'completion' => $completion,
                'event_id'   => $this->logEvents($shared, $pieceIds, $playerId, $userId, false),
            ];
        });
    }

    /** État d'une pièce posée. */
    private function place(array $shared, array $drop, int $currentRotation): array
    {
        $piece = ['piece_id' => $drop['piece_id'], 'state' => 'tray', 'x' => null, 'y' => null];

        // Partie par lien (grille connue) : les positions reçues sont gardées telles quelles, et seul
        // le client verrouille. Un verrouillage automatique déplacerait une pièce hors de son bloc.
        if ($shared['grid_rows'] !== null) {
            $piece['rotation'] = $shared['rotation_enabled'] ? ($drop['rotation'] ?? $currentRotation) : 0;
            return $drop['to_tray']
                ? $piece
                : array_merge($piece, ['state' => $drop['locked'] ? 'locked' : 'floating', 'x' => $drop['x'], 'y' => $drop['y']]);
        }

        // Partie par pseudonyme : règles du client Flutter 1.2.0
        $piece['rotation'] = $drop['rotation'] ?? 0;
        if ($drop['to_tray']) {
            return $piece;
        }
        $nbCols  = max(1, (int) round(sqrt((int) $shared['piece_count'])));
        $targetX = ($drop['piece_id'] % $nbCols + 0.5) / $nbCols;
        $targetY = ((int) ($drop['piece_id'] / $nbCols) + 0.5) / $nbCols;
        $snapTol = defined('PUZZLE_SNAP_TOLERANCE') ? (float) \PUZZLE_SNAP_TOLERANCE : 0.15;
        $locked  = $drop['locked'] || hypot($drop['x'] - $targetX, $drop['y'] - $targetY) <= $snapTol / $nbCols;
        return array_merge($piece, $locked
            ? ['state' => 'locked', 'x' => $targetX, 'y' => $targetY]
            : ['state' => 'floating', 'x' => $drop['x'], 'y' => $drop['y']]);
    }

    /**
     * Exécute $work dans une transaction, partie verrouillée : deux joueurs ne se coupent pas un bloc,
     * et les event_id croissent dans l'ordre des validations (sinon un polling pourrait en sauter).
     */
    private function inGame(int $sharedId, callable $work): mixed
    {
        $db = $this->getDb();
        $db->beginTransaction();
        try {
            $db->prepare('SELECT id FROM puzzle_shared WHERE id = ? FOR UPDATE')->execute([$sharedId]);
            $result = $work($db);
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** [piece_id => ligne] */
    private function piecesById(int $sharedId, array $pieceIds): array
    {
        $in   = implode(',', array_fill(0, count($pieceIds), '?'));
        $stmt = $this->getDb()->prepare(
            "SELECT piece_id, state, rotation, held_by_player_id FROM puzzle_shared_pieces
              WHERE shared_id = ? AND piece_id IN ({$in})"
        );
        $stmt->execute([$sharedId, ...$pieceIds]);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'piece_id');
    }

    // -----------------------------------------------------------------------
    // Événements
    // -----------------------------------------------------------------------

    /**
     * Journalise l'état courant des pièces et retourne le dernier event_id. À appeler dans inGame().
     * $held : pièces prises par le joueur ; sinon posées par lui ($playerId null : relâchées par le serveur).
     * device_id, held_by_id et by_id (compte) ne servent qu'à un retour au code 2.40.0.
     */
    private function logEvents(array $shared, array $pieceIds, ?int $playerId, ?int $userId, bool $held): int
    {
        // Partie par pseudonyme : une prise est journalisée sans position, comme avant
        $cols = $held && $shared['grid_rows'] === null ? 'NULL, NULL, 0' : 'x, y, rotation';
        $in   = implode(',', array_fill(0, count($pieceIds), '?'));
        $this->getDb()->prepare("
            INSERT INTO puzzle_shared_events
                (shared_id, device_id, held_by_id, by_id, held_by_player_id, by_player_id, piece_id, state, x, y, rotation)
            SELECT shared_id, ?, ?, ?, ?, ?, piece_id, state, {$cols}
              FROM puzzle_shared_pieces
             WHERE shared_id = ? AND piece_id IN ({$in})
             ORDER BY piece_id
        ")->execute([
            $userId,
            $held ? $userId : null,
            $held ? null : $userId,
            $held ? $playerId : null,
            $held ? null : $playerId,
            (int) $shared['id'],
            ...$pieceIds,
        ]);
        return $this->getLastEventId((int) $shared['id']);
    }

    /** Retourne tous les événements depuis $afterEventId (tous joueurs, pour réconciliation client). */
    public function getEvents(int $sharedId, int $afterEventId, string $appId): array
    {
        $db = $this->getDb();

        $stmt = $db->prepare("
            SELECT
                e.id              AS event_id,
                e.piece_id,
                e.state,
                e.x,
                e.y,
                e.rotation,
                COALESCE(ph.display_name, aus_held.pseudonym) AS held_by,
                ph.seat AS held_by_seat,
                COALESCE(pb.display_name, aus_by.pseudonym) AS `by`,
                pb.seat AS by_seat,
                e.created_at      AS at
            FROM puzzle_shared_events e
            LEFT JOIN puzzle_shared_players ph ON ph.id = e.held_by_player_id
            LEFT JOIN puzzle_shared_players pb ON pb.id = e.by_player_id
            LEFT JOIN app_user_settings aus_held ON aus_held.user_id = ph.user_id AND aus_held.app_id = ?
            LEFT JOIN app_user_settings aus_by   ON aus_by.user_id   = pb.user_id AND aus_by.app_id = ?
            WHERE e.shared_id = ?
              AND e.id > ?
            ORDER BY e.id ASC
        ");
        $stmt->execute([$appId, $appId, $sharedId, $afterEventId]);
        return array_map(fn($r) => [
            'event_id' => (int) $r['event_id'],
            'piece_id' => (int) $r['piece_id'],
            'state'    => $r['state'],
            'x'        => $r['x'] !== null ? (float) $r['x'] : null,
            'y'        => $r['y'] !== null ? (float) $r['y'] : null,
            'rotation' => (int) $r['rotation'],
            'held_by'  => $r['held_by'],
            'by'       => $r['by'],
            'held_by_seat' => $r['held_by_seat'] !== null ? (int) $r['held_by_seat'] : null,
            'by_seat'      => $r['by_seat'] !== null ? (int) $r['by_seat'] : null,
            'at'       => DateHelper::toIso8601Local($r['at']),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Purge les événements plus anciens que $retentionHours heures. */
    public function purgeOldEvents(int $retentionHours): void
    {
        $stmt = $this->getDb()->prepare(
            "DELETE FROM puzzle_shared_events WHERE created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)"
        );
        $stmt->execute([$retentionHours]);
    }

    /** Retourne le dernier event_id d'un partagé (0 si aucun). */
    public function getLastEventId(int $sharedId): int
    {
        $stmt = $this->getDb()->prepare(
            "SELECT MAX(id) FROM puzzle_shared_events WHERE shared_id = ?"
        );
        $stmt->execute([$sharedId]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    /** Relâche les pièces tenues depuis plus de $ttlSeconds secondes. */
    public function expireHeldPieces(array $shared, int $ttlSeconds): void
    {
        $this->releasePieces($shared, 'held_at < DATE_SUB(NOW(), INTERVAL ? SECOND)', $ttlSeconds);
    }

    /** Relâche toutes les pièces tenues par un joueur (utilisé lors du leave). */
    public function releaseHeldPieces(array $shared, int $playerId): void
    {
        $this->releasePieces($shared, 'held_by_player_id = ?', $playerId);
    }

    /** Remet à prev_state les pièces tenues qui répondent à $condition, avec un événement pour chacune. */
    private function releasePieces(array $shared, string $condition, int $param): void
    {
        $sharedId = (int) $shared['id'];
        $find = function () use ($sharedId, $condition, $param): array {
            $stmt = $this->getDb()->prepare(
                "SELECT piece_id FROM puzzle_shared_pieces WHERE shared_id = ? AND state = 'held' AND {$condition}"
            );
            $stmt->execute([$sharedId, $param]);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        };
        // Appelé à chaque polling : pas de verrou s'il n'y a rien à relâcher
        if (!$find()) {
            return;
        }
        $this->inGame($sharedId, function (PDO $db) use ($shared, $sharedId, $find) {
            $pieceIds = $find();
            if (!$pieceIds) {
                return;
            }
            $in = implode(',', array_fill(0, count($pieceIds), '?'));
            $db->prepare("
                UPDATE puzzle_shared_pieces
                   SET state = prev_state, held_by_id = NULL, held_by_player_id = NULL, held_at = NULL
                 WHERE shared_id = ? AND piece_id IN ({$in})
            ")->execute([$sharedId, ...$pieceIds]);
            $this->logEvents($shared, $pieceIds, null, null, false);
        });
    }
}
