<?php

namespace AuthGroups\Routing\RouteHandlers;

use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Controllers\UserController;
use AuthGroups\Controllers\UserSessionController;
use AuthGroups\Controllers\UserE2eKeyController;
use AuthGroups\Controllers\AppLinkController;
use AuthGroups\Utils\Response;

class UserRouteHandler extends BaseRouteHandler
{
    private UserController $controller;
    private UserSessionController $sessionController;
    private ?object $notificationController = null;
    private ?UserE2eKeyController $e2eKeyController = null;

    public function __construct($authService) {
        parent::__construct($authService);
        $this->controller = new UserController();
        $this->sessionController = new UserSessionController();
    }

    private function getE2eKeyController(): UserE2eKeyController
    {
        if ($this->e2eKeyController === null) {
            $this->e2eKeyController = new UserE2eKeyController();
        }
        return $this->e2eKeyController;
    }

    private function getNotificationController(): ?object
    {
        if ($this->notificationController === null) {
            if (!class_exists('ICS\\Controllers\\NotificationController')) {
                return null;
            }
            $this->notificationController = new \ICS\Controllers\NotificationController();
        }
        return $this->notificationController;
    }
    
    protected function getSupportedControllers(): array {
        return ['users'];
    }
    
    protected function handleRoute(array $request): void {
        $action = $request['action'];
        $method = $request['method'];
        $id = $request['id'];
        $user = $request['user'];
        $segments = $request['segments'];
        
        match(true) {
            // POST /users/avatar
            ($action === 'avatar' && $method === 'POST' && !$id) => 
                $this->controller->uploadAvatar($user['user_id'], $user['user_id'], $user['role']),

            // POST /users/{id}/avatar
            (isset($segments[2]) && $segments[2] === 'avatar' && $method === 'POST') =>
                $this->validateIdAndCall($action, fn($targetId) => 
                    $this->controller->uploadAvatar($targetId, $user['user_id'], $user['role'])),

            // PUT /users/password
            ($action === 'password' && $method === 'PUT' && !$id) =>
                $this->controller->changePassword($user['user_id'], $user['user_id'], $user['role']),

            // PUT /users/{id}/password
            (isset($segments[2]) && $segments[2] === 'password' && $method === 'PUT') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    $this->controller->changePassword($targetId, $user['user_id'], $user['role'])),

            // PUT /users/{id}/plan-override
            (isset($segments[2]) && $segments[2] === 'plan-override' && $method === 'PUT') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    $this->controller->updatePlanOverride($targetId, $user['user_id'], $user['role'])),

            // PUT /users/{id}/access-status — accès sur approbation (ADMINISTRATEUR+)
            (isset($segments[2]) && $segments[2] === 'access-status' && $method === 'PUT') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    (new \Access\Controllers\AccessApprovalController())->updateStatus((int) $targetId, $user)),

            // GET /users/{id}/modules — modules cochés (ADMINISTRATEUR+)
            (isset($segments[2]) && $segments[2] === 'modules' && $method === 'GET') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    (new \Access\Controllers\AccessApprovalController())->getModules((int) $targetId, $user)),

            // PUT /users/{id}/modules — remplace les modules cochés (ADMINISTRATEUR+)
            (isset($segments[2]) && $segments[2] === 'modules' && $method === 'PUT') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    (new \Access\Controllers\AccessApprovalController())->setModules((int) $targetId, $user)),

            // GET /users/{id}/caps — caps de l'usager (ADMINISTRATEUR+, #295)
            (isset($segments[2]) && $segments[2] === 'caps' && $method === 'GET') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    (new \Access\Controllers\ResourceCapController())->getUserCaps((int) $targetId, $user)),

            // PUT /users/{id}/caps — remplace les surcharges de l'usager (ADMINISTRATEUR+, #295)
            (isset($segments[2]) && $segments[2] === 'caps' && $method === 'PUT') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    (new \Access\Controllers\ResourceCapController())->putUserCaps((int) $targetId, $user)),

            // GET /users
            ($action === '' && $method === 'GET') =>
                $this->controller->getAll($user['role']),

            // GET /users/me/e2e-key?app_id=xxx
            // Ces trois branches doivent rester AVANT celles de /users/me : ces
            // dernières ne regardent pas segments[2] et captureraient la route
            // (un DELETE /users/me/e2e-key supprimerait alors le compte).
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'e2e-key' && $method === 'GET') =>
                $this->getE2eKeyController()->get((int) $user['user_id']),

            // PUT /users/me/e2e-key
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'e2e-key' && $method === 'PUT') =>
                $this->getE2eKeyController()->put((int) $user['user_id']),

            // DELETE /users/me/e2e-key?app_id=xxx
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'e2e-key' && $method === 'DELETE') =>
                $this->getE2eKeyController()->delete((int) $user['user_id']),

            // GET /users/me/apps — liens compte ↔ application (#557)
            // (avant les branches /users/me, même raison que e2e-key)
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'apps' && !isset($segments[3]) && $method === 'GET') =>
                (new AppLinkController())->list((int) $user['user_id']),

            // DELETE /users/me/apps/{app_id} — délier une application (#557)
            // DOIT rester avant « DELETE /users/me » (qui ne regarde pas segments[2]
            // et supprimerait le compte entier).
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'apps' && isset($segments[3]) && !isset($segments[4]) && $method === 'DELETE') =>
                (new AppLinkController())->unlink((int) $user['user_id'], (string) $segments[3]),

            // GET /users/me/export — export des données du compte (#557 P6)
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'export' && !isset($segments[3]) && $method === 'GET') =>
                (new AppLinkController())->export((int) $user['user_id']),

            // Toute autre route /users/me/apps/... → 404, jamais la suppression du compte
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'apps') =>
                Response::error('Route utilisateur non trouvée', null, 404),

            // GET /users/me
            // (sans segment suivant : /users/me/notification-preferences était capturé ici)
            ($action === 'me' && !isset($segments[2]) && $method === 'GET') =>
                $this->controller->getById($user['user_id'], $user['user_id'], $user['role']),

            // PUT /users/me
            ($action === 'me' && !isset($segments[2]) && $method === 'PUT') =>
                $this->controller->updateProfile($user['user_id'], $user['user_id'], $user['role']),

            // DELETE /users/me
            ($action === 'me' && $method === 'DELETE') =>
                $this->controller->delete($user['user_id'], $user['user_id'], $user['role']),

            // POST /users/{id}/restore
            (isset($segments[2]) && $segments[2] === 'restore' && $method === 'POST') =>
                $this->validateIdAndCall($action, fn($targetId) => 
                    $this->controller->restore($targetId, $user['user_id'], $user['role'])),

            // GET /users/{id}/sessions
            (isset($segments[2]) && $segments[2] === 'sessions' && $method === 'GET') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    $this->sessionController->getUserSessions($targetId, $user['user_id'], $user['role'])),

            // DELETE /users/{id}/sessions
            (isset($segments[2]) && $segments[2] === 'sessions' && $method === 'DELETE') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    $this->sessionController->endAllUserSessions($targetId, $user['user_id'], $user['role'])),

            // GET /users/{id}/session-status
            (isset($segments[2]) && $segments[2] === 'session-status' && $method === 'GET') =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    $this->sessionController->getSessionStatus($targetId, $user['user_id'], $user['role'])),

            // GET /users/{id}
            ($action && ctype_digit($action) && $method === 'GET' && !$id) =>
                $this->validateIdAndCall($action, fn($targetId) =>
                    $this->controller->getById($targetId, $user['user_id'], $user['role'])),

            // PUT /users/{id}
            ($action && ctype_digit($action) && $method === 'PUT' && !$id) =>
                $this->validateIdAndCall($action, fn($targetId) => 
                    $this->controller->updateProfile($targetId, $user['user_id'], $user['role'])),

            // DELETE /users/{id}
            ($action && ctype_digit($action) && $method === 'DELETE' && !$id) =>
                $this->validateIdAndCall($action, fn($targetId) => 
                    $this->controller->delete($targetId, $user['user_id'], $user['role'])),

            // GET /users/me/notification-preferences
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'notification-preferences' && $method === 'GET') =>
                ($ctrl = $this->getNotificationController())
                    ? $ctrl->getPreferences($user['user_id'])
                    : Response::error('Plugin de notifications non disponible', null, 503),

            // PUT /users/me/notification-preferences
            ($action === 'me' && isset($segments[2]) && $segments[2] === 'notification-preferences' && $method === 'PUT') =>
                ($ctrl = $this->getNotificationController())
                    ? $ctrl->updatePreferences($user['user_id'])
                    : Response::error('Plugin de notifications non disponible', null, 503),

            // POST /users/app/
            ($action === 'app' && $method === 'POST' && !$id) =>
                $this->controller->createAppSetup($user['user_id']),

            // GET /users/app/
            ($action === 'app' && $method === 'GET' && !$id) =>
                $this->controller->getAppSetups($user['user_id']),

            // GET /users/app/{app_id}
            (isset($segments[2]) && $segments[1] === 'app' && $method === 'GET') =>
                $this->controller->getAppSetup($user['user_id'], $segments[2]),

            // PUT /users/app/{app_id}
            (isset($segments[2]) && $segments[1] === 'app' && $method === 'PUT') =>
                $this->controller->updateAppSetup($user['user_id'], $segments[2]),

            // DELETE /users/app/{app_id}
            (isset($segments[2]) && $segments[1] === 'app' && $method === 'DELETE') =>
                $this->controller->deleteAppSetup($user['user_id'], $segments[2]),

            default => Response::error('Route utilisateur non trouvée', null, 404)
        };
    }
    
    private function validateIdAndCall($id, callable $callback, string $fieldName = 'ID utilisateur'): void {
        if (!$this->validateNumericId($id, $fieldName)) {
            return;
        }
        $callback($id);
    }
}