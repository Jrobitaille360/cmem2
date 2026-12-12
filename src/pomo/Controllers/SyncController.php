<?php

namespace Pomo\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Utils\ConditionalRequest;
use AuthGroups\Utils\Response;
use Pomo\Models\SyncResource;
use Pomo\Services\SyncSchema;

/**
 * SyncController — /pomo/sessions et /pomo/tasks (Ph2, directive pomodoro #690).
 *
 *   GET    /pomo/{res}[?since=ISO]  → {items, deleted, serverTime}
 *          /pomo/tasks?cmemProjectId=N | ?cmemCalendarId=N → même forme, filtrée sur le lien cmemweb
 *   POST   /pomo/{res}              → 201 (créée) | 200 (rejeu, état inchangé) | 409 (supprimée / id pris)
 *   PUT    /pomo/{res}/{id}         → 200, fusion partielle ; If-Unmodified-Since → 409
 *   DELETE /pomo/{res}/{id}         → 200 tombstone (idempotent) ; If-Unmodified-Since → 409
 */
class SyncController
{
    private SyncResource $model;

    public function __construct(private string $resource)
    {
        $this->model = new SyncResource(SyncSchema::RESOURCES[$resource]['table']);
    }

    public function list(array $user): void
    {
        LoggingMiddleware::logEntry();
        $sinceRaw = $_GET['since'] ?? null;
        $since    = null;
        if ($sinceRaw !== null && $sinceRaw !== '') {
            $since = SyncSchema::toDbDate($sinceRaw);
            if ($since === null) {
                Response::error('Données invalides', [
                    ['field' => 'since', 'code' => 'invalid_value', 'message' => 'since doit être une date ISO 8601'],
                ], 422);
            }
        }

        // Filtres de liste (?cmemProjectId= #744, ?cmemCalendarId= #749, sur /pomo/tasks) :
        // égalité sur la valeur courante, tombstones comprises dans le delta.
        $filters    = [];
        $filterable = SyncSchema::RESOURCES[$this->resource]['filters'] ?? [];
        foreach (['cmemProjectId', 'cmemCalendarId'] as $key) {
            if (!array_key_exists($key, $_GET)) {
                continue;
            }
            $raw = $_GET[$key];
            if (!in_array($key, $filterable, true)) {
                Response::error('Données invalides', [
                    ['field' => $key, 'code' => 'invalid_filter', 'message' => "{$key} n'est pas un filtre de cette ressource"],
                ], 422);
            }
            if (!is_string($raw) || !preg_match('/^[1-9]\d{0,9}$/', $raw) || (int) $raw > 4294967295) {
                Response::error('Données invalides', [
                    ['field' => $key, 'code' => 'invalid_value', 'message' => "{$key} doit être un entier ≥ 1"],
                ], 422);
            }
            $filters[SyncSchema::RESOURCES[$this->resource]['fields'][$key]['col']] = (int) $raw;
        }

        $serverTime = $this->model->serverNow();
        $items   = [];
        $deleted = [];
        foreach ($this->model->listForUser((int) $user['user_id'], $since, $filters) as $row) {
            if ($row['deleted_at'] !== null) {
                $deleted[] = $row['id'];
            } else {
                $items[] = SyncSchema::serialize($this->resource, $row);
            }
        }

        Response::success('OK', [
            'items'      => $items,
            'deleted'    => $deleted,
            'serverTime' => SyncSchema::toIsoDate($serverTime),
        ]);
    }

    public function create(array $user): void
    {
        LoggingMiddleware::logEntry();
        $input  = Response::getRequestParams();
        $userId = (int) $user['user_id'];
        $id     = $input['id'] ?? null;

        if (!SyncSchema::isUuid($id)) {
            Response::error('Données invalides', [
                ['field' => 'id', 'code' => 'invalid_value', 'message' => 'id doit être un UUID v4 généré par le client'],
            ], 422);
        }
        $id = strtolower($id);

        $v = SyncSchema::validate($this->resource, $input, false);
        if ($v['errors']) {
            Response::error('Données invalides', $v['errors'], 422);
        }

        $existing = $this->model->findAnyById($id);
        if ($existing !== null) {
            if ((int) $existing['user_id'] !== $userId) {
                Response::error('Identifiant déjà utilisé', null, 409);
            }
            if ($existing['deleted_at'] !== null) {
                Response::error('Ressource supprimée', null, 409,
                    ['current' => SyncSchema::serialize($this->resource, $existing)]);
            }
            // Rejeu d'une création déjà reçue : état serveur renvoyé tel quel.
            Response::success('Déjà synchronisée', SyncSchema::serialize($this->resource, $existing), 200);
        }

        try {
            $this->model->insert($id, $userId, $v['columns']);
        } catch (\PDOException $e) {
            // Course entre deux rejeux simultanés : clé primaire déjà prise.
            if ($e->getCode() === '23000') {
                Response::error('Identifiant déjà utilisé', null, 409);
            }
            throw $e;
        }

        Response::success('Créée', SyncSchema::serialize($this->resource, $this->model->findAnyById($id)), 201);
    }

    public function update(array $user, string $id): void
    {
        LoggingMiddleware::logEntry();
        $row = $this->findOwnedLive($user, $id);

        ConditionalRequest::enforce($row['updated_at'],
            fn() => SyncSchema::serialize($this->resource, $row));

        $v = SyncSchema::validate($this->resource, Response::getRequestParams(), true);
        if ($v['errors']) {
            Response::error('Données invalides', $v['errors'], 422);
        }

        $this->model->update($row['id'], (int) $user['user_id'], $v['columns']);
        Response::success('Modifiée', SyncSchema::serialize($this->resource, $this->model->findAnyById($row['id'])));
    }

    public function delete(array $user, string $id): void
    {
        LoggingMiddleware::logEntry();
        $row = $this->findOwned($user, $id);

        if ($row['deleted_at'] === null) {
            ConditionalRequest::enforce($row['updated_at'],
                fn() => SyncSchema::serialize($this->resource, $row));
            $this->model->markDeleted($row['id'], (int) $user['user_id']);
            $row = $this->model->findAnyById($row['id']);
        }

        Response::success('Supprimée', [
            'id'        => $row['id'],
            'deletedAt' => SyncSchema::toIsoDate($row['deleted_at']),
            'updatedAt' => SyncSchema::toIsoDate($row['updated_at']),
        ]);
    }

    /** Ligne de l'utilisateur (tombstone incluse) ; 404 sinon, sans révéler l'existence ailleurs. */
    private function findOwned(array $user, string $id): array
    {
        $row = SyncSchema::isUuid($id) ? $this->model->findAnyById(strtolower($id)) : null;
        if ($row === null || (int) $row['user_id'] !== (int) $user['user_id']) {
            Response::error('Ressource introuvable', null, 404);
        }
        return $row;
    }

    private function findOwnedLive(array $user, string $id): array
    {
        $row = $this->findOwned($user, $id);
        if ($row['deleted_at'] !== null) {
            Response::error('Ressource introuvable', null, 404);
        }
        return $row;
    }
}
