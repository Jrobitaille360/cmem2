<?php

namespace Projets\Models;

use AuthGroups\Models\BaseModel;
use PDO;

/**
 * Model Task — tâches de projet, stockées dans `calendar_todos` (extension §4)
 * + `task_dependencies` (plusieurs-à-plusieurs, §1.2).
 *
 * Convertit entre les colonnes DB (snake_case) et le contrat de tâche §6
 * (camelCase) : id, title, description, status, priority, percentComplete,
 * estimatedPomodoros, completedPomodoros (dépréciés), estimatedMinutes, actualMinutes, encAlg, encIv, dtstart, due, allDay, completedAt, createdAt, updatedAt, sequence,
 * parentId, dependsOn[], assignee, url, categories[], notifications.
 */
class Task extends BaseModel
{
    protected $table = 'calendar_todos';

    /** Fenêtre de restauration après soft-delete (jours) — aligné sur CalendarTodo::RESTORE_RETENTION_DAYS. */
    public const RESTORE_RETENTION_DAYS = 30;

    public $id;

    public function create() { throw new \RuntimeException('Utiliser createTask()'); }
    public function update() { throw new \RuntimeException('Utiliser updateTask()'); }

    // ---------------------------------------------------------------
    // Lecture
    // ---------------------------------------------------------------

    public function findRawById(int $id): ?array
    {
        $stmt = $this->getDb()->prepare('SELECT * FROM calendar_todos WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findTaskById(int $id): ?array
    {
        $row = $this->findRawById($id);
        if (!$row) { return null; }
        return $this->rowToContract($row, $this->findDependencies($id));
    }

    /** @return array<int,array> tâches du projet au format contrat §6 */
    public function findByProject(int $projectId): array
    {
        $stmt = $this->getDb()->prepare(
            'SELECT * FROM calendar_todos WHERE project_id = ? AND deleted_at IS NULL ORDER BY id ASC'
        );
        $stmt->execute([$projectId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $ids = array_column($rows, 'id');
        $depsByTask = $this->findDependenciesForTasks($ids);

        return array_map(
            fn($row) => $this->rowToContract($row, $depsByTask[$row['id']] ?? []),
            $rows
        );
    }

    /** Tâche dans n'importe quel état (active ou soft-supprimée) — sert à la restauration. */
    public function findRawByIdAnyState(int $id): ?array
    {
        $stmt = $this->getDb()->prepare('SELECT * FROM calendar_todos WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Tâches soft-supprimées du projet, dans la fenêtre de restauration.
     * @return array<int,array> tâches au format contrat §6
     */
    public function getDeletedByProject(int $projectId, int $page = 1, int $limit = 20): array
    {
        $offset = ($page - 1) * $limit;
        $stmt = $this->getDb()->prepare(
            'SELECT * FROM calendar_todos
              WHERE project_id = ? AND deleted_at IS NOT NULL
                AND deleted_at >= NOW() - INTERVAL ' . self::RESTORE_RETENTION_DAYS . ' DAY
              ORDER BY deleted_at DESC
              LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $projectId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $ids = array_column($rows, 'id');
        $depsByTask = $this->findDependenciesForTasks($ids);

        return array_map(
            fn($row) => $this->rowToContract($row, $depsByTask[$row['id']] ?? []),
            $rows
        );
    }

    /** Annule le soft-delete d'une tâche. */
    public function restoreTask(int $id): bool
    {
        $stmt = $this->getDb()->prepare(
            'UPDATE calendar_todos SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL'
        );
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public function taskExistsInProject(int $taskId, int $projectId): bool
    {
        $stmt = $this->getDb()->prepare(
            'SELECT 1 FROM calendar_todos WHERE id = ? AND project_id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$taskId, $projectId]);
        return (bool) $stmt->fetchColumn();
    }

    private function findDependencies(int $taskId): array
    {
        $stmt = $this->getDb()->prepare(
            'SELECT depends_on_id, type, lag_days FROM task_dependencies WHERE task_id = ?'
        );
        $stmt->execute([$taskId]);
        return array_map(
            fn($r) => ['taskId' => (int) $r['depends_on_id'], 'type' => $r['type'], 'lagDays' => (int) $r['lag_days']],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** @return array<int,array> map taskId -> dependsOn[] */
    private function findDependenciesForTasks(array $taskIds): array
    {
        if (empty($taskIds)) { return []; }
        $in = implode(',', array_fill(0, count($taskIds), '?'));
        $stmt = $this->getDb()->prepare(
            "SELECT task_id, depends_on_id, type, lag_days FROM task_dependencies WHERE task_id IN ({$in})"
        );
        $stmt->execute($taskIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['task_id']][] = [
                'taskId'  => (int) $r['depends_on_id'],
                'type'    => $r['type'],
                'lagDays' => (int) $r['lag_days'],
            ];
        }
        return $map;
    }

    // ---------------------------------------------------------------
    // Écriture
    // ---------------------------------------------------------------

    /**
     * @param array $data contrat §6 (title requis) + calendarId/userId internes
     * @return int id de la tâche créée
     */
    public function createTask(int $projectId, int $calendarId, int $userId, array $data): int
    {
        $uid = 'task-' . bin2hex(random_bytes(12)) . '@cmem.journauxdebord.com';
        $stmt = $this->getDb()->prepare(
            'INSERT INTO calendar_todos
                (calendar_id, user_id, project_id, parent_id, uid, title, description,
                 dtstart, due, all_day, status, priority, percent_complete, assignee,
                 url, categories, notifications, sequence, estimated_pomodoros, completed_pomodoros,
                 estimated_minutes, actual_minutes, enc_alg, enc_iv, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $calendarId,
            $userId,
            $projectId,
            $data['parentId'] ?? null,
            $uid,
            $data['title'],
            $data['description'] ?? null,
            $data['dtstart'] ?? null,
            $data['due'] ?? null,
            !empty($data['allDay']) ? 1 : 0,
            $data['status'] ?? 'NEEDS-ACTION',
            (int) ($data['priority'] ?? 0),
            (int) ($data['percentComplete'] ?? 0),
            $data['assignee'] ?? null,
            $data['url'] ?? null,
            isset($data['categories']) ? json_encode(array_values($data['categories'])) : null,
            \AuthGroups\Services\ReminderList::toStorage($data['notifications'] ?? null),
            (int) ($data['sequence'] ?? 0),
            $data['estimatedPomodoros'] ?? null,
            $data['completedPomodoros'] ?? null,
            $data['estimatedMinutes'] ?? null,
            $data['actualMinutes'] ?? null,
            $data['encAlg'] ?? null,
            $data['encIv'] ?? null,
        ]);
        $id = (int) $this->getDb()->lastInsertId();

        if (!empty($data['dependsOn'])) {
            $this->replaceDependencies($id, $data['dependsOn']);
        }
        return $id;
    }

    /**
     * Rappels (#487) : valide `notifications` en une clé normalisée.
     * Sans le champ, $data est rendu tel quel (création : défaut ; maj : inchangé).
     * `rappelMinutesAvant` (retiré en #497) → erreur FIELD_REMOVED.
     *
     * @return array{data:array, error:?array}
     */
    public static function prepareReminders(array $data): array
    {
        if (array_key_exists('rappelMinutesAvant', $data)) {
            return ['data' => $data, 'error' => [
                'code'    => 'FIELD_REMOVED',
                'field'   => 'rappelMinutesAvant',
                'message' => 'rappelMinutesAvant retiré : utiliser notifications',
            ]];
        }
        if (!array_key_exists('notifications', $data)) {
            return ['data' => $data, 'error' => null];
        }
        $check = \AuthGroups\Services\ReminderList::validate($data['notifications']);
        if (!$check['ok']) {
            return ['data' => $data, 'error' => $check['error']];
        }
        $data['notifications'] = $check['value'];
        return ['data' => $data, 'error' => null];
    }

    /**
     * Casse uniformisée (#776) : nom snake_case (= nom VTODO) => nom camelCase du contrat §6.
     * Pendant la transition, les deux formes sont servies en sortie et acceptées en entrée ;
     * le camelCase est déprécié. updatedAt (jeton ISO UTC de If-Unmodified-Since) reste servi.
     */
    public const SNAKE_TO_CAMEL = [
        'percent_complete'    => 'percentComplete',
        'estimated_pomodoros' => 'estimatedPomodoros',
        'completed_pomodoros' => 'completedPomodoros',
        'estimated_minutes'   => 'estimatedMinutes',
        'actual_minutes'      => 'actualMinutes',
        'enc_alg'             => 'encAlg',
        'enc_iv'              => 'encIv',
        'is_all_day'          => 'allDay',
        'completed'           => 'completedAt',
        'parent_id'           => 'parentId',
        'depends_on'          => 'dependsOn',
    ];

    /**
     * Normalise une tâche reçue (requête ou import JSON) vers le contrat camelCase interne.
     * Clé snake_case présente = elle l'emporte sur la jumelle camelCase ; depends_on[] accepte
     * task_id / lag_days. created_at / updated_at (lecture seule) sont retirés.
     */
    public static function normalizeInput(array $data): array
    {
        foreach (self::SNAKE_TO_CAMEL as $snake => $camel) {
            if (!array_key_exists($snake, $data)) { continue; }
            $data[$camel] = $data[$snake];
            unset($data[$snake]);
        }
        if (isset($data['dependsOn']) && is_array($data['dependsOn'])) {
            $data['dependsOn'] = array_map(static function ($d) {
                if (!is_array($d)) { return $d; }
                foreach (['task_id' => 'taskId', 'lag_days' => 'lagDays'] as $s => $c) {
                    if (array_key_exists($s, $d)) { $d[$c] = $d[$s]; unset($d[$s]); }
                }
                return $d;
            }, $data['dependsOn']);
        }
        unset($data['created_at'], $data['updated_at']);
        return $data;
    }

    /** Longueur max de enc_alg / enc_iv — alignée sur VARCHAR(32) et TodoController. */
    public const ENC_FIELD_MAX = 32;

    /**
     * Chiffrement E2E (#775) : accepte enc_alg / enc_iv (contrat VTODO) et encAlg / encIv
     * (contrat §6), normalise en camelCase dans $data. Clé absente = inchangé ;
     * null explicite = retour au clair. Chaîne ≤ 32 caractères sinon erreur.
     * Le serveur ne transforme jamais title / description (aucune purification).
     *
     * @return array{data:array, errors:array<string,string>}
     */
    public static function prepareEncryption(array $data): array
    {
        $errors = [];
        foreach (['encAlg' => 'enc_alg', 'encIv' => 'enc_iv'] as $camel => $snake) {
            $key = array_key_exists($camel, $data) ? $camel : (array_key_exists($snake, $data) ? $snake : null);
            if ($key === null) { continue; }
            $v = $data[$key];
            unset($data[$camel], $data[$snake]);
            if ($v !== null && (!is_string($v) || strlen($v) > self::ENC_FIELD_MAX)) {
                $errors[$key] = "Le champ {$key} doit être une chaîne de " . self::ENC_FIELD_MAX . ' caractères au plus ou null';
                continue;
            }
            $data[$camel] = $v;
        }
        return ['data' => $data, 'errors' => $errors];
    }

    /** @param array $data champs contrat §6 présents à modifier */
    public function updateTask(int $id, array $data): bool
    {
        $colMap = [
            'title'              => 'title',
            'description'        => 'description',
            'dtstart'            => 'dtstart',
            'due'                => 'due',
            'status'             => 'status',
            'priority'           => 'priority',
            'assignee'           => 'assignee',
            'url'                => 'url',
            'sequence'           => 'sequence',
            // Compteurs Pomodoro (#774) — validés par le contrôleur (int ≥ 0 ou null).
            'estimatedPomodoros' => 'estimated_pomodoros',
            'completedPomodoros' => 'completed_pomodoros',
            // Temps prévu / réel en minutes (#810) — validés par le contrôleur.
            'estimatedMinutes'   => 'estimated_minutes',
            'actualMinutes'      => 'actual_minutes',
            // Chiffrement E2E (#775) — validés par prepareEncryption() ; null = retour au clair.
            'encAlg'             => 'enc_alg',
            'encIv'              => 'enc_iv',
        ];
        $sets = []; $params = [];
        foreach ($colMap as $field => $col) {
            if (array_key_exists($field, $data)) {
                $sets[]   = "{$col} = ?";
                $params[] = $data[$field];
            }
        }
        if (array_key_exists('percentComplete', $data)) {
            $sets[] = 'percent_complete = ?';
            $params[] = (int) $data['percentComplete'];
        }
        if (array_key_exists('allDay', $data)) {
            $sets[] = 'all_day = ?';
            $params[] = !empty($data['allDay']) ? 1 : 0;
        }
        if (array_key_exists('categories', $data)) {
            $sets[] = 'categories = ?';
            $params[] = $data['categories'] === null ? null : json_encode(array_values($data['categories']));
        }
        // Rappels (#487) : `notifications` déjà validé par prepareReminders().
        if (array_key_exists('notifications', $data)) {
            $sets[] = 'notifications = ?';
            $params[] = \AuthGroups\Services\ReminderList::toStorage($data['notifications']);
        }
        if (array_key_exists('parentId', $data)) {
            $sets[] = 'parent_id = ?';
            $params[] = $data['parentId'];
        }
        if (array_key_exists('completedAt', $data)) {
            $sets[] = 'completed = ?';
            $params[] = $data['completedAt'];
        }

        if (!empty($sets)) {
            $sets[]   = 'updated_at = NOW()';
            $params[] = $id;
            $sql = 'UPDATE calendar_todos SET ' . implode(', ', $sets) . ' WHERE id = ? AND deleted_at IS NULL';
            $stmt = $this->getDb()->prepare($sql);
            $stmt->execute($params);
        }

        if (array_key_exists('dependsOn', $data)) {
            $this->replaceDependencies($id, $data['dependsOn'] ?? []);
        }
        return true;
    }

    public function setParent(int $id, ?int $parentId): void
    {
        $stmt = $this->getDb()->prepare('UPDATE calendar_todos SET parent_id = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$parentId, $id]);
    }

    public function replaceDependencies(int $taskId, array $deps): void
    {
        $this->getDb()->prepare('DELETE FROM task_dependencies WHERE task_id = ?')->execute([$taskId]);
        if (empty($deps)) { return; }
        $stmt = $this->getDb()->prepare(
            'INSERT INTO task_dependencies (task_id, depends_on_id, type, lag_days) VALUES (?, ?, ?, ?)'
        );
        foreach ($deps as $dep) {
            $stmt->execute([
                $taskId,
                (int) $dep['taskId'],
                strtoupper($dep['type'] ?? 'FS'),
                (int) ($dep['lagDays'] ?? 0),
            ]);
        }
    }

    public function softDeleteTask(int $id): bool
    {
        $stmt = $this->getDb()->prepare(
            'UPDATE calendar_todos SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$id]);
        $ok = $stmt->rowCount() > 0;
        // Cascade : purge des liens croisés référençant cette tâche de projet (directive B2).
        \AuthGroups\Models\Link::purgeTodo($id);
        return $ok;
    }

    // ---------------------------------------------------------------
    // Conversion DB -> contrat §6
    // ---------------------------------------------------------------

    private function rowToContract(array $row, array $dependsOn): array
    {
        $notifs = \AuthGroups\Services\ReminderList::normalize($row['notifications'] ?? null);
        $contract = [
            'id'                 => (int) $row['id'],
            'title'              => $row['title'],
            'description'        => $row['description'],
            'status'             => $row['status'],
            'priority'           => (int) $row['priority'],
            'percentComplete'    => (int) $row['percent_complete'],
            'estimatedPomodoros' => \ICS\Utils\TaskCounters::toOutput($row['estimated_pomodoros'] ?? null),
            'completedPomodoros' => \ICS\Utils\TaskCounters::toOutput($row['completed_pomodoros'] ?? null),
            'estimatedMinutes'   => \ICS\Utils\TaskCounters::toOutput($row['estimated_minutes'] ?? null),
            'actualMinutes'      => \ICS\Utils\TaskCounters::toOutput($row['actual_minutes'] ?? null),
            'encAlg'             => $row['enc_alg'] ?? null,
            'encIv'              => $row['enc_iv'] ?? null,
            'dtstart'            => $row['dtstart'],
            'due'                => $row['due'],
            'allDay'             => (bool) $row['all_day'],
            'completedAt'        => $row['completed'],
            'createdAt'          => $row['created_at'],
            'updatedAt'          => \AuthGroups\Utils\DateHelper::toIso8601Utc($row['updated_at']),
            'sequence'           => (int) $row['sequence'],
            'parentId'           => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
            'dependsOn'          => $dependsOn,
            'assignee'           => $row['assignee'],
            'url'                => $row['url'],
            'categories'         => $row['categories'] !== null ? (json_decode($row['categories'], true) ?? []) : [],
            'notifications'      => $notifs,
        ];

        // Casse uniformisée (#776) : jumelles snake_case (noms VTODO), même valeur.
        foreach (self::SNAKE_TO_CAMEL as $snake => $camel) {
            $contract[$snake] = $contract[$camel];
        }
        $contract['depends_on'] = array_map(
            fn($d) => ['task_id' => $d['taskId'], 'type' => $d['type'], 'lag_days' => $d['lagDays']],
            $dependsOn
        );
        $contract['created_at'] = $contract['createdAt'];
        $contract['updated_at'] = $row['updated_at'];
        return $contract;
    }
}
