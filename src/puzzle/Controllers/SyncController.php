<?php

namespace Puzzle\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use Access\Services\AccessService;
use AuthGroups\Models\AppUserSettings;
use AuthGroups\Services\RateLimitService;
use AuthGroups\Utils\DateHelper;
use AuthGroups\Utils\Response;
use WebDevice\Models\AndroidDevice;
use WebDevice\Models\WebDevice;

/**
 * SyncController — sauvegarde en ligne (blob opaque)
 */
class SyncController
{
    private const MAX_BACKUP_BYTES = 524288; // 512 Ko

    // -----------------------------------------------------------------------
    // POST /v2/puzzle/backup  (device_token, limite de débit par appareil)
    // -----------------------------------------------------------------------

    public function saveBackup(array $device): void
    {
        LoggingMiddleware::logEntry();
        $input = Response::getRequestParams();

        if (!isset($input['backup'])) {
            LoggingMiddleware::logExit(422);
            Response::error('Champ backup requis', null, 422);
            return;
        }

        $backupJson = json_encode($input['backup']);
        if ($backupJson === false || strlen($backupJson) > self::MAX_BACKUP_BYTES) {
            LoggingMiddleware::logExit(413);
            Response::error('Sauvegarde trop volumineuse (max 512 Ko)', null, 413);
            return;
        }

        $rateKey = ($device['_device_type'] ?? 'web') . ':' . (int) $device['id'];
        if (!RateLimitService::checkKey($rateKey, 'puzzle_backup', \PUZZLE_BACKUP_MAX_PER_DEVICE_HOUR, 60)) {
            LoggingMiddleware::logExit(429);
            header('Retry-After: 3600');
            Response::error('Trop de sauvegardes, réessayez plus tard.', ['code' => 'RATE_LIMITED'], 429);
            return;
        }
        RateLimitService::record($rateKey, 'puzzle_backup');

        $savedAt = $this->getDeviceModel($device)->saveBackup((int) $device['id'], $backupJson);

        LoggingMiddleware::logExit(200);
        Response::success('Sauvegarde enregistrée', [
            'saved_at' => DateHelper::toIso8601Local($savedAt),
        ]);
    }

    // -----------------------------------------------------------------------
    // POST /v2/puzzle/backup/claim  (device_token lié au compte propriétaire)
    //
    // Un pseudonyme est visible des partenaires de jeu : il n'autorise rien à lui seul.
    // Rend la plus récente des sauvegardes des autres appareils du compte, Android ou web.
    // Même réponse que le pseudonyme soit inconnu ou à un autre compte (pas d'énumération).
    // -----------------------------------------------------------------------

    public function claimBackup(array $device): void
    {
        LoggingMiddleware::logEntry();
        $input     = Response::getRequestParams();
        $pseudonym = trim($input['pseudonym'] ?? '');
        $appId     = $device['app_id'] ?? 'puzzle';

        if ($pseudonym === '') {
            LoggingMiddleware::logExit(422);
            Response::error('Champ pseudonym requis', ['code' => 'PSEUDONYM_REQUIRED'], 422);
            return;
        }

        $userId  = (int) ($device['user_id'] ?? 0);
        $ownerId = $userId ? (new AppUserSettings())->findUserByPseudonym($appId, $pseudonym) : null;

        if ($ownerId === null || (int) $ownerId !== $userId) {
            LoggingMiddleware::logExit(403);
            Response::error(
                'Cet appareil doit être lié au compte propriétaire du pseudonyme',
                ['code' => 'BACKUP_CLAIM_FORBIDDEN'],
                403
            );
            return;
        }

        if (!AccessService::isUsableAccount($userId)) {
            LoggingMiddleware::logExit(403);
            Response::error('Compte suspendu', ['code' => 'ACCOUNT_SUSPENDED'], 403);
            return;
        }

        $isAndroid = ($device['_device_type'] ?? 'web') === 'android';
        $deviceId  = (int) $device['id'];
        $backups   = array_filter([
            (new AndroidDevice())->findLatestWithBackupByUser($userId, $appId, $isAndroid ? $deviceId : 0),
            (new WebDevice())->findLatestWithBackupByUser($userId, $appId, $isAndroid ? 0 : $deviceId),
        ]);
        usort($backups, fn($a, $b) => $b['backup_saved_at'] <=> $a['backup_saved_at']);
        $owner = $backups[0] ?? null;

        if ($owner === null) {
            LoggingMiddleware::logExit(404);
            Response::error('Aucune sauvegarde sur un autre appareil du compte', ['code' => 'BACKUP_NOT_FOUND'], 404);
            return;
        }

        $this->getDeviceModel($device)->saveBackup((int) $device['id'], $owner['backup_json']);

        $backup = json_decode($owner['backup_json'], true);

        LoggingMiddleware::logExit(200);
        Response::success('Progression récupérée', [
            'pseudonym' => $pseudonym,
            'backup'    => $backup,
        ]);
    }

    // -----------------------------------------------------------------------
    // GET /v2/puzzle/backup  (device_token)
    // -----------------------------------------------------------------------

    public function getBackup(array $device): void
    {
        LoggingMiddleware::logEntry();

        $backupJson = $device['backup_json'] ?? null;
        $savedAt    = $device['backup_saved_at'] ?? null;

        if ($backupJson === null) {
            LoggingMiddleware::logExit(404);
            Response::error('Aucune sauvegarde disponible', null, 404);
            return;
        }

        $backup = json_decode($backupJson, true);

        LoggingMiddleware::logExit(200);
        Response::success('Sauvegarde récupérée', [
            'backup'   => $backup,
            'saved_at' => DateHelper::toIso8601Local($savedAt),
        ]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function getDeviceModel(array $device): AndroidDevice|WebDevice
    {
        return ($device['_device_type'] ?? 'web') === 'android'
            ? new AndroidDevice()
            : new WebDevice();
    }
}
