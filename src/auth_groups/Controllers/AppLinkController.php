<?php

namespace AuthGroups\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Services\AppLinkService;
use AuthGroups\Services\AppRegistry;
use AuthGroups\Services\LogService;
use AuthGroups\Utils\Response;

/**
 * Lien compte ↔ application (directive #557).
 *
 *   GET    /users/me/apps          → list()
 *   DELETE /users/me/apps/{app_id} → unlink()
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
