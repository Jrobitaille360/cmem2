<?php

namespace Traque\Services;

use PDO;
use Traque\Helpers\TraqueAuth;

/**
 * AdminService — administration Traque : joueurs et monstres.
 *
 * Le rôle traque_admin est vérifié par TraqueRouteHandler avant tout appel.
 */
class AdminService
{
    public const BIOMES    = ['forest', 'peak', 'water', 'cemetery', 'worship', 'industrial', 'urban'];
    private const BEHAVIORS = ['static', 'patrol', 'roam', 'elusive'];

    /** Champs entiers d'un monstre : [min, max, null permis] */
    private const MONSTER_INTS = [
        'level_base'       => [1, 20, false],
        'hp_max'           => [1, 65535, false],
        'ac'               => [0, 50, false],
        'xp_reward'        => [0, 65535, false],
        'move_radius_m'    => [0, 65535, false],
        'spawn_hour_start' => [0, 23, true],
        'spawn_hour_end'   => [0, 23, true],
        'save_dc'          => [0, 30, false],
    ];

    private const MONSTER_ENUMS = [
        'behavior_type'  => self::BEHAVIORS,
        'biome'          => self::BIOMES,
        'special_attack' => ['none', 'poison', 'spell'],
        'save_stat'      => ['con', 'sag'],
    ];

    private const MONSTER_REQUIRED = ['name', 'asset_key', 'level_base', 'lat', 'lng', 'hp_max'];

    private PDO $db;

    public function __construct()
    {
        $this->db = \Database::getInstance()->getConnection();
    }

    // =========================================================================
    // JOUEURS
    // =========================================================================

    public function listPlayers(string $q, int $page, int $perPage): array
    {
        $from   = 'FROM traque_players tp JOIN users u ON u.id = tp.player_id WHERE u.deleted_at IS NULL';
        $params = [];
        if ($q !== '') {
            $from  .= ' AND (tp.character_name LIKE :q1 OR u.email LIKE :q2)';
            $params = [':q1' => self::like($q), ':q2' => self::like($q)];
        }

        [$total, $rows] = $this->paginate(
            'tp.player_id AS user_id, u.email, tp.character_name, tp.class, tp.race, tp.level, tp.xp, tp.hp_current, tp.hp_max, tp.created_at',
            $from,
            'tp.character_name, tp.player_id',
            $params,
            $page,
            $perPage
        );

        foreach ($rows as &$row) {
            foreach (['user_id', 'level', 'xp', 'hp_current', 'hp_max'] as $k) {
                $row[$k] = (int) $row[$k];
            }
        }

        return ['players' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /** Ligne traque_players, avec email et combat_count, ou null. */
    public function findPlayer(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT tp.*, u.email,
                    (SELECT COUNT(*) FROM traque_combat_sessions s WHERE s.player_id = tp.player_id) AS combat_count
               FROM traque_players tp
               JOIN users u ON u.id = tp.player_id
              WHERE tp.player_id = :id AND u.deleted_at IS NULL'
        );
        $stmt->execute([':id' => $userId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Corrige character_name, hp_current et xp. Le niveau n'est jamais recalculé ici.
     *
     * @return array{message: string, error: string}|null null si la correction est faite
     */
    public function updatePlayer(array $player, array $input): ?array
    {
        $fields = [];
        foreach ($input as $key => $value) {
            switch ($key) {
                case 'character_name':
                    $value = is_string($value) ? trim($value) : '';
                    if ($value === '' || mb_strlen($value) > 50) {
                        return self::invalid('character_name : 1 à 50 caractères');
                    }
                    if ($this->nameTakenByOther($value, (int) $player['player_id'])) {
                        return ['message' => 'Nom de personnage déjà utilisé.', 'error' => 'character_name_taken'];
                    }
                    break;
                case 'hp_current':
                    if (!self::intBetween($value, 0, (int) $player['hp_max'])) {
                        return self::invalid("hp_current : entier de 0 à {$player['hp_max']}");
                    }
                    break;
                case 'xp':
                    if (!self::intBetween($value, 0, 4294967295)) {
                        return self::invalid('xp : entier positif ou nul');
                    }
                    break;
                default:
                    return self::invalid("Champ non modifiable : {$key}");
            }
            $fields[$key] = $value;
        }
        if (!$fields) {
            return self::invalid('Aucun champ modifiable fourni');
        }

        $this->update('traque_players', 'player_id', (int) $player['player_id'], $fields);

        return null;
    }

    public function playerExtras(array $player): array
    {
        return [
            'user_id'      => (int) $player['player_id'],
            'roles'        => TraqueAuth::userRoles((int) $player['player_id']),
            'combat_count' => (int) $player['combat_count'],
            'created_at'   => $player['created_at'],
        ];
    }

    // =========================================================================
    // MAÎTRES DE JEU
    // =========================================================================

    /** MJ dont le rôle est actif, suspendus compris */
    public function listGms(string $q, int $page, int $perPage): array
    {
        $from = "FROM traque_roles r
                 JOIN users u ON u.id = r.user_id AND u.deleted_at IS NULL
                 LEFT JOIN game_masters gm ON gm.user_id = r.user_id
                 LEFT JOIN traque_players tp ON tp.player_id = r.user_id
                 WHERE r.role = 'gm' AND r.revoked_at IS NULL";
        $params = [];
        if ($q !== '') {
            $from  .= ' AND (u.email LIKE :q1 OR tp.character_name LIKE :q2 OR gm.sector_name LIKE :q3)';
            $params = [':q1' => self::like($q), ':q2' => self::like($q), ':q3' => self::like($q)];
        }
        [$total, $rows] = $this->paginate(
            "r.user_id, u.email, tp.character_name, COALESCE(gm.status, 'active') AS status, gm.sector_name, r.granted_at",
            $from,
            'r.granted_at DESC, r.id DESC',
            $params,
            $page,
            $perPage
        );
        foreach ($rows as &$row) {
            $row['user_id'] = (int) $row['user_id'];
        }

        return ['gms' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    // =========================================================================
    // MONSTRES
    // =========================================================================

    public function listMonsters(string $q, int $page, int $perPage): array
    {
        $from   = 'FROM monsters';
        $params = [];
        if ($q !== '') {
            $from  .= ' WHERE name LIKE :q';
            $params = [':q' => self::like($q)];
        }
        [$total, $rows] = $this->paginate('*', $from, 'name, id', $params, $page, $perPage);

        return [
            'monsters' => array_map([self::class, 'formatMonster'], $rows),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Valide les champs d'un monstre.
     *
     * @param array|null $current Ligne existante en modification, null en création
     * @return array{fields?: array, error?: array}
     */
    public function validateMonster(array $input, ?array $current): array
    {
        $fields = [];
        foreach ($input as $key => $value) {
            $ok = true;
            if (isset(self::MONSTER_INTS[$key])) {
                [$min, $max, $nullable] = self::MONSTER_INTS[$key];
                $ok = ($nullable && $value === null) || self::intBetween($value, $min, $max);
            } elseif (isset(self::MONSTER_ENUMS[$key])) {
                $ok = in_array($value, self::MONSTER_ENUMS[$key], true);
            } elseif ($key === 'name' || $key === 'asset_key') {
                $value = is_string($value) ? trim($value) : '';
                $ok    = $value !== '' && mb_strlen($value) <= ($key === 'name' ? 100 : 80);
            } elseif ($key === 'lore') {
                $ok = $value === null || (is_string($value) && strlen($value) <= 65535);
            } elseif ($key === 'lat' || $key === 'lng') {
                $ok = (is_int($value) || is_float($value)) && abs($value) <= ($key === 'lat' ? 90 : 180);
            } elseif ($key === 'damage_dice') {
                $ok = is_string($value) && strlen($value) <= 20 && preg_match('/^[1-9]\d*d[1-9]\d*([+-]\d+)?$/D', $value);
            } elseif ($key === 'is_boss' || $key === 'is_alive') {
                $ok    = is_bool($value);
                $value = (int) $value;
            } else {
                return ['error' => self::invalid("Champ inconnu : {$key}")];
            }
            if (!$ok) {
                return ['error' => self::invalid("Valeur invalide : {$key}")];
            }
            $fields[$key] = $value;
        }

        if (!$fields) {
            return ['error' => self::invalid('Aucun champ fourni')];
        }
        if ($current === null) {
            foreach (self::MONSTER_REQUIRED as $key) {
                if (!array_key_exists($key, $fields)) {
                    return ['error' => self::invalid("Champ requis : {$key}")];
                }
            }
        }
        $hours = array_merge(['spawn_hour_start' => null, 'spawn_hour_end' => null], $current ?? [], $fields);
        if (($hours['spawn_hour_start'] === null) !== ($hours['spawn_hour_end'] === null)) {
            return ['error' => self::invalid('spawn_hour_start et spawn_hour_end vont ensemble')];
        }

        return ['fields' => $fields];
    }

    public function createMonster(array $fields): int
    {
        $fields['hp_current'] = $fields['hp_max'];
        $columns = array_keys($fields);
        $stmt    = $this->db->prepare(
            'INSERT INTO monsters (`' . implode('`, `', $columns) . '`) VALUES (:' . implode(', :', $columns) . ')'
        );
        $stmt->execute($fields);

        return (int) $this->db->lastInsertId();
    }

    public function updateMonster(array $current, array $fields): void
    {
        $hpMax = (int) ($fields['hp_max'] ?? $current['hp_max']);
        if (!empty($fields['is_alive']) && !$current['is_alive']) {
            $fields['hp_current'] = $hpMax;
            $fields['respawn_at'] = null;
        } elseif ((int) $current['hp_current'] > $hpMax) {
            $fields['hp_current'] = $hpMax;
        }
        if (($fields['is_alive'] ?? null) === 0) {
            // Retrait volontaire : pas de réapparition programmée
            $fields['respawn_at'] = null;
        }
        $this->update('monsters', 'id', (int) $current['id'], $fields);
    }

    /** @return bool false si le monstre figure dans un combat ou un bestiaire */
    public function deleteMonster(int $id): bool
    {
        try {
            $this->db->prepare('DELETE FROM monsters WHERE id = :id')->execute([':id' => $id]);
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1451) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    public static function formatMonster(array $m): array
    {
        $int = fn(string $k) => $m[$k] === null ? null : (int) $m[$k];

        return [
            'id'               => (int) $m['id'],
            'name'             => $m['name'],
            'asset_key'        => $m['asset_key'],
            'lore'             => $m['lore'],
            'level_base'       => (int) $m['level_base'],
            'lat'              => (float) $m['lat'],
            'lng'              => (float) $m['lng'],
            'hp_max'           => (int) $m['hp_max'],
            'hp_current'       => (int) $m['hp_current'],
            'ac'               => (int) $m['ac'],
            'damage_dice'      => $m['damage_dice'],
            'xp_reward'        => (int) $m['xp_reward'],
            'is_alive'         => (bool) $m['is_alive'],
            'respawn_at'       => $m['respawn_at'],
            'behavior_type'    => $m['behavior_type'],
            'move_radius_m'    => (int) $m['move_radius_m'],
            'spawn_hour_start' => $int('spawn_hour_start'),
            'spawn_hour_end'   => $int('spawn_hour_end'),
            'biome'            => $m['biome'],
            'is_boss'          => (bool) $m['is_boss'],
            'special_attack'   => $m['special_attack'],
            'save_dc'          => (int) $m['save_dc'],
            'save_stat'        => $m['save_stat'],
        ];
    }

    // =========================================================================
    // Outils
    // =========================================================================

    /** @return array{0: int, 1: array} total, lignes de la page */
    private function paginate(string $columns, string $from, string $order, array $params, int $page, int $perPage): array
    {
        $count = $this->db->prepare("SELECT COUNT(*) {$from}");
        $count->execute($params);

        $offset = ($page - 1) * $perPage;
        $stmt   = $this->db->prepare("SELECT {$columns} {$from} ORDER BY {$order} LIMIT {$perPage} OFFSET {$offset}");
        $stmt->execute($params);

        return [(int) $count->fetchColumn(), $stmt->fetchAll(PDO::FETCH_ASSOC)];
    }

    /** $fields : colonnes déjà validées contre une liste blanche */
    private function update(string $table, string $idColumn, int $id, array $fields): void
    {
        $sets = implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", array_keys($fields)));
        $this->db->prepare("UPDATE {$table} SET {$sets} WHERE {$idColumn} = :row_id")
            ->execute($fields + ['row_id' => $id]);
    }

    private function nameTakenByOther(string $name, int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM traque_players WHERE character_name = :name AND player_id <> :id LIMIT 1');
        $stmt->execute([':name' => $name, ':id' => $userId]);

        return $stmt->fetchColumn() !== false;
    }

    private static function like(string $q): string
    {
        return '%' . addcslashes($q, '\\%_') . '%';
    }

    private static function intBetween(mixed $value, int $min, int $max): bool
    {
        return is_int($value) && $value >= $min && $value <= $max;
    }

    private static function invalid(string $message): array
    {
        return ['message' => $message, 'error' => 'invalid_field'];
    }
}
