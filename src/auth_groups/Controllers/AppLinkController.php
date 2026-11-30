<?php

namespace AuthGroups\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Services\AppLinkService;
use AuthGroups\Services\LogService;
use AuthGroups\Utils\Response;

/**
 * Lien compte ↔ application (directive #557).
 *
 *   GET /users/me/apps → list()
 */
class AppLinkController
{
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
