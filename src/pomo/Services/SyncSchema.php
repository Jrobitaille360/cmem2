<?php

namespace Pomo\Services;

/**
 * SyncSchema — définition, validation et sérialisation des ressources synchronisées
 * du plugin Pomo (directive pomodoro #690).
 *
 * Chaque champ : clé JSON (camelCase) → colonne (snake_case), type et contraintes.
 * Types : uuid, int, bool, datetime, string, text, enum.
 * Les dates entrent en ISO 8601 (tout fuseau) et sortent en UTC « Y-m-d\TH:i:s\Z ».
 */
final class SyncSchema
{
    public const RESOURCES = [
        'sessions' => [
            'table'  => 'pomo_sessions',
            'fields' => [
                'taskId'          => ['col' => 'task_id',          'type' => 'uuid',     'nullable' => true,  'default' => null],
                'plannedDuration' => ['col' => 'planned_duration', 'type' => 'int',      'min' => 0,          'default' => 0],
                'actualDuration'  => ['col' => 'actual_duration',  'type' => 'int',      'min' => 0,          'default' => 0],
                'completed'       => ['col' => 'completed',        'type' => 'bool',     'default' => false],
                'interruptions'   => ['col' => 'interruptions',    'type' => 'int',      'min' => 0,          'default' => 0],
                'startedAt'       => ['col' => 'started_at',       'type' => 'datetime', 'required' => true],
                'endedAt'         => ['col' => 'ended_at',         'type' => 'datetime', 'nullable' => true,  'default' => null],
                'status'          => ['col' => 'status',           'type' => 'string',   'max' => 32,         'default' => ''],
                // Tâche cmemweb liée (directive pomodoro #778) — « project:<id> » ou « todo:<id> »,
                // non vérifiée contre /projets ni /calendars (ordre de synchro libre).
                'cmemTaskKey'     => ['col' => 'cmem_task_key',    'type' => 'string',   'nullable' => true,  'max' => 32,
                                      'pattern' => '/^(project|todo):[1-9][0-9]*\z/', 'default' => null],
            ],
        ],
        'tasks' => [
            'table'  => 'pomo_tasks',
            'filters' => ['cmemProjectId', 'cmemCalendarId'], // GET /pomo/tasks?cmemProjectId=N / ?cmemCalendarId=N
            'fields' => [
                'title'              => ['col' => 'title',               'type' => 'string',   'required' => true, 'min_len' => 1, 'max' => 255],
                'description'        => ['col' => 'description',         'type' => 'text',     'nullable' => true, 'max' => 10000, 'default' => null],
                'priority'           => ['col' => 'priority',            'type' => 'int',      'min' => 1, 'max' => 3, 'default' => 2],
                'estimatedPomodoros' => ['col' => 'estimated_pomodoros', 'type' => 'int',      'min' => 0, 'default' => 1],
                'completedPomodoros' => ['col' => 'completed_pomodoros', 'type' => 'int',      'min' => 0, 'default' => 0],
                'status'             => ['col' => 'status',              'type' => 'enum',     'values' => ['todo', 'in_progress', 'done'], 'default' => 'todo'],
                'orderIndex'         => ['col' => 'order_index',         'type' => 'int',      'default' => 0],
                'createdAt'          => ['col' => 'created_at',          'type' => 'datetime', 'default' => 'now'],
                'completedAt'        => ['col' => 'completed_at',        'type' => 'datetime', 'nullable' => true, 'default' => null],
                // Liens cmemweb (directive pomodoro #744) — non vérifiés contre /projets.
                'cmemProjectId'      => ['col' => 'cmem_project_id',     'type' => 'int',      'nullable' => true, 'min' => 1, 'max' => 4294967295, 'default' => null],
                'cmemTaskId'         => ['col' => 'cmem_task_id',        'type' => 'int',      'nullable' => true, 'min' => 1, 'max' => 4294967295, 'default' => null],
                // Calendrier ordinaire (VTODO hors projet, directive pomodoro #749) — non vérifié contre /calendars.
                'cmemCalendarId'     => ['col' => 'cmem_calendar_id',    'type' => 'int',      'nullable' => true, 'min' => 1, 'max' => 4294967295, 'default' => null],
            ],
        ],
    ];

    private const UUID_RE = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    public static function isUuid(mixed $v): bool
    {
        return is_string($v) && preg_match(self::UUID_RE, strtolower($v)) === 1;
    }

    /** ISO 8601 → 'Y-m-d H:i:s' UTC, ou null si illisible. */
    public static function toDbDate(mixed $v): ?string
    {
        if (!is_string($v) || $v === '' || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $v)) {
            return null;
        }
        try {
            $d = new \DateTimeImmutable($v, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function toIsoDate(?string $db): ?string
    {
        if ($db === null || $db === '') {
            return null;
        }
        return gmdate('Y-m-d\TH:i:s\Z', strtotime($db . ' UTC'));
    }

    /**
     * Valide $input pour $resource. $partial = true (PUT) : seuls les champs présents
     * sont validés ; sinon (POST) les champs absents prennent leur défaut.
     *
     * @return array{columns: array<string, mixed>, errors: array<int, array<string, string>>}
     */
    public static function validate(string $resource, array $input, bool $partial): array
    {
        $columns = [];
        $errors  = [];

        foreach (self::RESOURCES[$resource]['fields'] as $key => $def) {
            if (!array_key_exists($key, $input)) {
                if ($partial) {
                    continue;
                }
                if (!empty($def['required'])) {
                    $errors[] = self::err($key, 'required', "{$key} est requis");
                    continue;
                }
                $columns[$def['col']] = self::defaultValue($def);
                continue;
            }

            $value = $input[$key];
            if ($value === null) {
                if (!empty($def['nullable'])) {
                    $columns[$def['col']] = null;
                } else {
                    $errors[] = self::err($key, 'not_nullable', "{$key} ne peut pas être null");
                }
                continue;
            }

            [$ok, $normalized, $message] = self::coerce($key, $value, $def);
            if (!$ok) {
                $errors[] = self::err($key, 'invalid_value', $message);
                continue;
            }
            $columns[$def['col']] = $normalized;
        }

        return ['columns' => $columns, 'errors' => $errors];
    }

    /** Ligne DB → objet JSON du contrat (camelCase, types natifs, dates ISO UTC). */
    public static function serialize(string $resource, array $row): array
    {
        $out = ['id' => $row['id']];
        foreach (self::RESOURCES[$resource]['fields'] as $key => $def) {
            $v = $row[$def['col']] ?? null;
            $out[$key] = match (true) {
                $v === null              => null,
                $def['type'] === 'int'   => (int) $v,
                $def['type'] === 'bool'  => (bool) (int) $v,
                $def['type'] === 'datetime' => self::toIsoDate($v),
                default                  => (string) $v,
            };
        }
        $out['updatedAt'] = self::toIsoDate($row['updated_at'] ?? null);
        $out['deletedAt'] = self::toIsoDate($row['deleted_at'] ?? null);
        return $out;
    }

    private static function defaultValue(array $def): mixed
    {
        $d = $def['default'] ?? null;
        if ($d === 'now' && $def['type'] === 'datetime') {
            return gmdate('Y-m-d H:i:s');
        }
        if ($def['type'] === 'bool') {
            return $d ? 1 : 0;
        }
        return $d;
    }

    /** @return array{0: bool, 1: mixed, 2: string} */
    private static function coerce(string $key, mixed $value, array $def): array
    {
        switch ($def['type']) {
            case 'uuid':
                return self::isUuid($value)
                    ? [true, strtolower($value), '']
                    : [false, null, "{$key} doit être un UUID v4"];

            case 'int':
                if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
                    return [false, null, "{$key} doit être un entier"];
                }
                $i = (int) $value;
                if (isset($def['min']) && $i < $def['min']) {
                    return [false, null, "{$key} doit être ≥ {$def['min']}"];
                }
                if (isset($def['max']) && $i > $def['max']) {
                    return [false, null, "{$key} doit être ≤ {$def['max']}"];
                }
                return [true, $i, ''];

            case 'bool':
                return is_bool($value)
                    ? [true, $value ? 1 : 0, '']
                    : [false, null, "{$key} doit être un booléen"];

            case 'datetime':
                $d = self::toDbDate($value);
                return $d !== null
                    ? [true, $d, '']
                    : [false, null, "{$key} doit être une date ISO 8601"];

            case 'enum':
                return is_string($value) && in_array($value, $def['values'], true)
                    ? [true, $value, '']
                    : [false, null, "{$key} doit valoir " . implode('|', $def['values'])];

            case 'string':
            case 'text':
                if (!is_string($value)) {
                    return [false, null, "{$key} doit être une chaîne"];
                }
                // Motif vérifié sur la valeur brute, avant trim (aucun espace toléré).
                if (isset($def['pattern']) && preg_match($def['pattern'], $value) !== 1) {
                    return [false, null, "{$key} ne respecte pas le format attendu"];
                }
                $s = $def['type'] === 'string' ? trim($value) : $value;
                if (isset($def['min_len']) && mb_strlen($s) < $def['min_len']) {
                    return [false, null, "{$key} ne peut pas être vide"];
                }
                if (isset($def['max']) && mb_strlen($s) > $def['max']) {
                    return [false, null, "{$key} dépasse {$def['max']} caractères"];
                }
                return [true, $s, ''];
        }
        return [false, null, "{$key} : type inconnu"];
    }

    private static function err(string $field, string $code, string $message): array
    {
        return ['field' => $field, 'code' => $code, 'message' => $message];
    }
}
