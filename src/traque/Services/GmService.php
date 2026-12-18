<?php

namespace Traque\Services;

use PDO;

/**
 * GmService — profil et secteur des Maîtres de Jeu (table game_masters).
 *
 * Le rôle gm vit dans traque_roles et est vérifié par TraqueRouteHandler.
 * Sans ligne game_masters, un MJ est actif et sans secteur.
 */
class GmService
{
    public const STATUSES = ['active', 'suspended'];

    private const MAX_POINTS = 1000;

    private PDO $db;

    public function __construct()
    {
        $this->db = \Database::getInstance()->getConnection();
    }

    public function profile(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM game_masters WHERE user_id = :id');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'user_id'        => $userId,
            'status'         => $row['status'] ?? 'active',
            'sector_name'    => $row['sector_name'] ?? null,
            'sector_lore'    => $row['sector_lore'] ?? null,
            'sector_polygon' => isset($row['sector_polygon']) ? json_decode($row['sector_polygon'], true) : null,
            'sector_biome'   => $row['sector_biome'] ?? null,
        ];
    }

    public function setStatus(int $userId, string $status): void
    {
        $this->save($userId, ['status' => $status]);
    }

    /** @return string|null message d'erreur, ou null si le secteur est enregistré */
    public function updateSector(int $userId, array $input): ?string
    {
        $fields = [];
        foreach ($input as $key => $value) {
            switch ($key) {
                case 'sector_name':
                    $value = is_string($value) ? trim($value) : $value;
                    $ok    = is_string($value) && $value !== '' && mb_strlen($value) <= 100;
                    break;
                case 'sector_lore':
                    $ok = is_string($value) && strlen($value) <= 65535;
                    break;
                case 'sector_biome':
                    $ok = in_array($value, AdminService::BIOMES, true);
                    break;
                case 'sector_polygon':
                    $ok = self::isPolygon($value);
                    if ($ok) {
                        $value = json_encode(['type' => 'Polygon', 'coordinates' => $value['coordinates']]);
                    }
                    break;
                default:
                    return "Champ inconnu : {$key}";
            }
            if ($value !== null && !$ok) {
                return "Valeur invalide : {$key}";
            }
            $fields[$key] = $value;
        }
        if (!$fields) {
            return 'Aucun champ fourni';
        }
        $this->save($userId, $fields);

        return null;
    }

    /** GeoJSON Polygon : anneaux fermés d'au moins 4 positions [lng, lat] */
    private static function isPolygon(mixed $value): bool
    {
        $rings = is_array($value) && ($value['type'] ?? null) === 'Polygon' ? ($value['coordinates'] ?? null) : null;
        if (!is_array($rings) || !$rings || !array_is_list($rings)) {
            return false;
        }

        $points = 0;
        foreach ($rings as $ring) {
            if (!is_array($ring) || !array_is_list($ring) || count($ring) < 4) {
                return false;
            }
            $points += count($ring);
            if ($points > self::MAX_POINTS) {
                return false;
            }
            foreach ($ring as $position) {
                if (!is_array($position) || !array_is_list($position) || count($position) !== 2
                    || !self::isCoordinate($position[0], 180) || !self::isCoordinate($position[1], 90)) {
                    return false;
                }
            }
            // == : 1 et 1.0 désignent le même point
            if ($ring[0] != $ring[count($ring) - 1]) {
                return false;
            }
        }

        return true;
    }

    private static function isCoordinate(mixed $value, int $max): bool
    {
        return (is_int($value) || is_float($value)) && abs($value) <= $max;
    }

    /** $fields : colonnes déjà validées contre une liste blanche */
    private function save(int $userId, array $fields): void
    {
        $columns = array_keys($fields);
        $sql = 'INSERT INTO game_masters (`user_id`, `' . implode('`, `', $columns) . '`)
                VALUES (:user_id, :' . implode(', :', $columns) . ')
                ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "`{$c}` = VALUES(`{$c}`)", $columns));
        $this->db->prepare($sql)->execute(['user_id' => $userId] + $fields);
    }
}
