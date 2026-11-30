<?php

namespace AuthGroups\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Services\AppLinkService;
use AuthGroups\Services\AppRegistry;
use AuthGroups\Services\UserExportService;
use AuthGroups\Services\LogService;
use AuthGroups\Utils\Response;

/**
 * Lien compte ↔ application (directive #557).
 *
 *   GET    /users/me/apps          → list()
 *   DELETE /users/me/apps/{app_id} → unlink()
 *   GET    /users/me/export        → export()
 */
class AppLinkController
{
    public function unlink(int $userId, string $appId): void
    {
        LoggingMiddleware::logEntry();
        $appId = strtolower(trim(rawurldecode($appId)));
        if (!AppRegistry::isKnown($appId)) {
            LoggingMiddleware::logExit(422);
            Response::error('app_id inconnu', ['app_id' => $appId, 'allowed' => AppRegistry::APP_IDS], 422);
            return;
        }
        try {
            $result = AppLinkService::unlink($userId, $appId);
        } catch (\Throwable $e) {
            LogService::error('Délier une application', ['user_id' => $userId, 'app_id' => $appId, 'error' => $e->getMessage()]);
            LoggingMiddleware::logExit(500);
            Response::error('Erreur lors du délier de l\'application', null, 500);
            return;
        }
        if ($result === null) {
            LoggingMiddleware::logExit(404);
            Response::error('Application non liée à ce compte', ['app_id' => $appId], 404);
            return;
        }
        LoggingMiddleware::logExit(200);
        Response::success($result['last_link']
            ? 'Application déliée — plus aucune application liée ; la suppression du compte se fait par DELETE /users/me'
            : 'Application déliée', $result);
    }

    /** GET /users/me/export[?app_id=…][&download=1] — Loi 25, droit d'accès (#557 P6). */
    public function export(int $userId): void
    {
        LoggingMiddleware::logEntry();
        $p     = Response::getRequestParams();
        $appId = null;
        if (isset($p['app_id']) && is_string($p['app_id']) && trim($p['app_id']) !== '') {
            $appId = strtolower(trim($p['app_id']));
            if (!AppRegistry::isKnown($appId)) {
                LoggingMiddleware::logExit(422);
                Response::error('app_id inconnu', ['app_id' => $appId, 'allowed' => AppRegistry::APP_IDS], 422);
                return;
            }
        }
        try {
            $export = UserExportService::build($userId, $appId);
        } catch (\Throwable $e) {
            LogService::error('Export des données du compte', ['user_id' => $userId, 'app_id' => $appId, 'error' => $e->getMessage()]);
            LoggingMiddleware::logExit(500);
            Response::error('Erreur lors de l\'export des données', null, 500);
            return;
        }
        LogService::info('Export des données du compte', ['user_id' => $userId, 'app_id' => $appId]);
        if (!empty($p['download']) && filter_var($p['download'], FILTER_VALIDATE_BOOLEAN)) {
            $file = 'export-' . ($appId ?? 'compte') . '-' . date('Y-m-d') . '.json';
            header('Content-Disposition: attachment; filename="' . $file . '"');
        }
        LoggingMiddleware::logExit(200);
        Response::success('Export des données du compte', $export);
    }

    public function list(int $userId): void
    {
        LoggingMiddleware::logEntry();
        try {
            $apps = AppLinkService::listForUser($userId);
            LoggingMiddleware::logExit(200);
            Response::success('Applications liées', ['apps' => $apps]);
        } catch (\Throwable $e) {
            LogService::error('Lecture des liens compte ↔ application', ['user_id' => $userId, 'error' => $e->getMessage()]);
            LoggingMiddleware::logExit(500);
            Response::error('Erreur lors de la lecture des applications liées', null, 500);
        }
    }
}
