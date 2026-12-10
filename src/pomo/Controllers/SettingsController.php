<?php

namespace Pomo\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Utils\ConditionalRequest;
use AuthGroups\Utils\Response;
use Pomo\Services\SyncSchema;
use PDO;

/**
 * SettingsController — GET|PUT /pomo/settings (Ph2, directive pomodoro #690).
 *
 * Un document JSON par utilisateur, opaque pour le serveur (objet, ≤ 64 Kio).
 * Défaut : {settings: {}, updatedAt: null}. If-Unmodified-Since → 409 sur PUT.
 */
class SettingsController
{
    private const MAX_BYTES = 65536;

    private PDO $db;

    public function __construct()
    {
        require_once __DIR__ . '/../../auth_groups/database.php';
        $this->db = \Database::getInstance()->getConnection();
    }

    public function show(array $user): void
    {
        LoggingMiddleware::logEntry();
        Response::success('OK', $this->serialize($this->find((int) $user['user_id'])));
    }

    public function replace(array $user): void
    {
        LoggingMiddleware::logEntry();
        $userId   = (int) $user['user_id'];
        $input    = Response::getRequestParams();
        $settings = $input['settings'] ?? null;

        // Objet JSON attendu : tableau associatif (ou {} vide), jamais une liste ni un scalaire.
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) {
            Response::error('Données invalides', [
                ['field' => 'settings', 'code' => 'invalid_value', 'message' => 'settings doit être un objet JSON'],
            ], 422);
        }
        $json = json_encode((object) $settings, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            Response::error('Données invalides', [
                ['field' => 'settings', 'code' => 'too_large', 'message' => 'settings dépasse 64 Kio'],
            ], 422);
        }

        $row = $this->find($userId);
        if ($row !== null) {
            ConditionalRequest::enforce($row['updated_at'], fn() => $this->serialize($row));
        }

        $this->db->prepare(
            'INSERT INTO pomo_settings (user_id, settings, updated_at) VALUES (?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_at = UTC_TIMESTAMP()'
        )->execute([$userId, $json]);

        Response::success('Paramètres enregistrés', $this->serialize($this->find($userId)));
    }

    private function find(int $userId): ?array
    {
        $st = $this->db->prepare('SELECT settings, updated_at FROM pomo_settings WHERE user_id = ?');
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function serialize(?array $row): array
    {
        if ($row === null) {
            return ['settings' => new \stdClass(), 'updatedAt' => null];
        }
        return [
            'settings'  => json_decode($row['settings']) ?? new \stdClass(),
            'updatedAt' => SyncSchema::toIsoDate($row['updated_at']),
        ];
    }
}
