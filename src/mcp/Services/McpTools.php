<?php

namespace Mcp\Services;

use Assistant\Services\AssistantTools;
use Database;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use ICS\Models\EventOccurrence;
use PDO;
use Throwable;

/**
 * Outils MCP en lecture (phase 1, tâche #711) — agenda, tâches de calendrier, tâches de projet.
 *
 * Règles (plan docs/PLAN_mcp_cmemweb.md, décisions C3 et C7) :
 *  - l'identité vient TOUJOURS du jeton ($userId du constructeur), jamais des arguments ;
 *  - calendriers visibles = possédés + partagés avec l'usager (directement ou par groupe),
 *    hors calendriers publics d'autres usagers et hors calendriers cachés de projet ;
 *  - tâches de projet : projets possédés seulement, absentes de list_tasks par défaut ;
 *  - tâches chiffrées (enc_alg) jamais renvoyées en clair, jamais cherchées ;
 *  - dates en heure locale de l'usager (YYYY-MM-DDTHH:MM, ou YYYY-MM-DD pour une journée).
 */
class McpTools
{
    public const LIST_LIMIT      = 50;
    public const MAX_RANGE_DAYS  = 62;
    public const DESCRIPTION_MAX = 2000;

    /** Scope requis par outil (un jeton sans ce scope ne voit pas l'outil). */
    public const TOOL_SCOPES = [
        'list_calendars' => 'calendar.read',
        'list_events'    => 'calendar.read',
        'get_event'      => 'calendar.read',
        'search_events'  => 'calendar.read',
        'get_freebusy'   => 'calendar.read',
        'list_tasks'     => 'tasks.read',
        'list_projects'  => 'tasks.read',
    ];

    private PDO $pdo;
    private string $tz;
    /** @var array<int, array>|null calendriers visibles, indexés par id */
    private ?array $calendars = null;

    public function __construct(private readonly int $userId, ?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
        $this->tz  = AssistantTools::userTimezone($this->pdo, $userId);
    }

    // ------------------------------------------------------------------
    // Définitions
    // ------------------------------------------------------------------

    /** @param string[]|null $scopes null = tous les outils */
    public static function definitions(?array $scopes = null): array
    {
        $all = self::allDefinitions();
        if ($scopes === null) {
            return $all;
        }
        return array_values(array_filter($all, fn($d) => in_array(self::TOOL_SCOPES[$d['name']] ?? '', $scopes, true)));
    }

    private static function allDefinitions(): array
    {
        $localDate = "Heure locale de l'usager, format YYYY-MM-DDTHH:MM (ou YYYY-MM-DD pour une journée entière).";
        $read      = fn(string $title) => ['title' => $title, 'readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $empty     = ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];

        // list_tasks : dérivé du schéma strict de l'assistant (B5), élargi à C3 / C7.
        $assistantListTasks = array_values(array_filter(AssistantTools::definitions(), fn($d) => $d['name'] === 'list_tasks'))[0];
        $listTasks          = McpSchema::fromStrict($assistantListTasks);
        $listTasks['description'] = "Liste les tâches de l'usager (50 au plus), triées par échéance : tâches de ses calendriers "
            . "et des calendriers partagés avec lui. Les tâches des projets (backlog) sont exclues par défaut : "
            . "project = \"all\" les inclut, project = identifiant d'un projet (voir list_projects) ne liste que ce projet.";
        $listTasks['inputSchema']['properties']['calendar_id'] = ['type' => 'integer', 'description' => 'Limiter à un calendrier (voir list_calendars).'];
        $listTasks['inputSchema']['properties']['project']     = ['type' => 'string', 'description' => '"none" (défaut) = sans les tâches de projet ; "all" = avec ; identifiant numérique = ce projet seulement.'];
        $listTasks['annotations'] = $read('Lister les tâches');

        return [
            [
                'name'        => 'list_calendars',
                'description' => "Liste les calendriers de l'usager et ceux partagés avec lui, avec leur niveau d'accès.",
                'inputSchema' => $empty,
                'annotations' => $read('Lister les calendriers'),
            ],
            [
                'name'        => 'list_events',
                'description' => "Liste les événements d'agenda sur une période (62 jours au plus, 50 événements au plus). "
                    . "Les événements récurrents sont développés : une entrée par occurrence.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'start'       => ['type' => 'string', 'description' => "Début de la période. {$localDate}"],
                        'end'         => ['type' => 'string', 'description' => "Fin de la période (incluse si c'est une date). {$localDate}"],
                        'calendar_id' => ['type' => 'integer', 'description' => 'Limiter à un calendrier (voir list_calendars).'],
                    ],
                    'required'             => ['start', 'end'],
                    'additionalProperties' => false,
                ],
                'annotations' => $read('Lister les événements'),
            ],
            [
                'name'        => 'get_event',
                'description' => "Détail d'un événement : description, lieu, lien de réunion, règle de récurrence.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'calendar_id' => ['type' => 'integer'],
                        'event_id'    => ['type' => 'integer'],
                    ],
                    'required'             => ['calendar_id', 'event_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $read("Voir un événement"),
            ],
            [
                'name'        => 'search_events',
                'description' => "Cherche des événements par mot dans le titre ou le lieu (50 au plus). "
                    . "Renvoie les séries, pas les occurrences : utiliser list_events pour les dates précises.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'query' => ['type' => 'string', 'description' => 'Texte cherché (2 caractères au moins).'],
                        'start' => ['type' => 'string', 'description' => "Événements commençant à partir de cette date. {$localDate}"],
                        'end'   => ['type' => 'string', 'description' => "Événements commençant au plus tard à cette date. {$localDate}"],
                    ],
                    'required'             => ['query'],
                    'additionalProperties' => false,
                ],
                'annotations' => $read('Chercher des événements'),
            ],
            [
                'name'        => 'get_freebusy',
                'description' => "Plages occupées de l'usager sur une période (62 jours au plus), tous calendriers visibles confondus. "
                    . "Les événements marqués « disponible » (transparents) ne comptent pas.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'start' => ['type' => 'string', 'description' => "Début de la période. {$localDate}"],
                        'end'   => ['type' => 'string', 'description' => "Fin de la période (incluse si c'est une date). {$localDate}"],
                    ],
                    'required'             => ['start', 'end'],
                    'additionalProperties' => false,
                ],
                'annotations' => $read('Disponibilités'),
            ],
            $listTasks,
            [
                'name'        => 'list_projects',
                'description' => "Liste les projets de l'usager (module Projets) avec le nombre de tâches ouvertes. "
                    . "Utiliser l'identifiant dans list_tasks (paramètre project).",
                'inputSchema' => $empty,
                'annotations' => $read('Lister les projets'),
            ],
        ];
    }

    public static function names(?array $scopes = null): array
    {
        return array_column(self::definitions($scopes), 'name');
    }

    // ------------------------------------------------------------------
    // Exécution
    // ------------------------------------------------------------------

    /**
     * Exécute un outil connu. Ne lève jamais : une erreur devient ['error' => …]
     * (renvoyée à Claude en résultat isError).
     */
    public function execute(string $name, array $in): array
    {
        try {
            return match ($name) {
                'list_calendars' => $this->listCalendars(),
                'list_events'    => $this->listEvents($in),
                'get_event'      => $this->getEvent($in),
                'search_events'  => $this->searchEvents($in),
                'get_freebusy'   => $this->getFreebusy($in),
                'list_tasks'     => $this->listTasks($in),
                'list_projects'  => $this->listProjects(),
                default          => ['error' => "Outil inconnu : {$name}"],
            };
        } catch (\Recurr\Exception $e) {
            return ['error' => 'Règle de récurrence non supportée dans un des calendriers.'];
        } catch (Throwable $e) {
            \AuthGroups\Services\LogService::error('MCP : échec outil', ['tool' => $name, 'error' => $e->getMessage()]);
            return ['error' => "Erreur interne pendant l'exécution de l'outil."];
        }
    }

    // ------------------------------------------------------------------
    // Calendriers visibles (C3)
    // ------------------------------------------------------------------

    /** @return array<int, array> calendriers possédés + partagés, indexés par id */
    private function calendars(): array
    {
        if ($this->calendars !== null) {
            return $this->calendars;
        }
        $st = $this->pdo->prepare(
            "SELECT c.id, c.user_id, c.title, c.description, c.color, c.timezone,
                    MAX(cs.permission) AS share_permission
               FROM calendars c
               LEFT JOIN calendar_shares cs ON cs.calendar_id = c.id
                    AND cs.deleted_at IS NULL
                    AND (cs.shared_with_user_id = ?
                         OR cs.shared_with_group_id IN (
                            SELECT gm.group_id FROM group_members gm
                             WHERE gm.user_id = ? AND gm.deleted_at IS NULL))
              WHERE c.deleted_at IS NULL
                AND (c.user_id = ? OR cs.id IS NOT NULL)
                AND NOT EXISTS (SELECT 1 FROM projects p WHERE p.calendar_id = c.id)
              GROUP BY c.id, c.user_id, c.title, c.description, c.color, c.timezone
              ORDER BY (c.user_id = ?) DESC, c.title, c.id"
        );
        $st->execute([$this->userId, $this->userId, $this->userId, $this->userId]);

        $this->calendars = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['access'] = (int) $row['user_id'] === $this->userId
                ? 'owner'
                : 'shared_' . ($row['share_permission'] ?: 'read');
            $this->calendars[(int) $row['id']] = $row;
        }
        return $this->calendars;
    }

    /** Ids des calendriers à parcourir : tous, ou celui demandé s'il est visible ; null si refusé. */
    private function calendarScope(array $in): ?array
    {
        $cals = $this->calendars();
        if (!isset($in['calendar_id'])) {
            return array_keys($cals);
        }
        $id = filter_var($in['calendar_id'], FILTER_VALIDATE_INT);
        return $id !== false && isset($cals[$id]) ? [$id] : null;
    }

    private function listCalendars(): array
    {
        $list = array_map(fn($c) => [
            'id'          => (int) $c['id'],
            'title'       => $c['title'],
            'description' => self::truncate($c['description']),
            'color'       => $c['color'],
            'timezone'    => $c['timezone'],
            'access'      => $c['access'],
        ], array_values($this->calendars()));
        return ['calendars' => $list, 'count' => count($list)];
    }

    // ------------------------------------------------------------------
    // Événements
    // ------------------------------------------------------------------

    private function listEvents(array $in): array
    {
        $range = $this->parseRange($in);
        if (isset($range['error'])) {
            return $range;
        }
        $scope = $this->calendarScope($in);
        if ($scope === null) {
            return ['error' => 'Calendrier introuvable.'];
        }

        $events = [];
        foreach ($scope as $calId) {
            foreach ($this->occurrences($calId, $range, false) as $occ) {
                $events[] = [
                    'event_id'        => (int) $occ['event_id'],
                    'calendar_id'     => $calId,
                    'title'           => $occ['title'],
                    'start'           => $occ['_start'],
                    'end'             => $occ['_end'],
                    'all_day'         => $occ['_all_day'],
                    'location'        => $occ['location'] ?? null,
                    'recurring'       => !empty($occ['recurrence_rule']) || !empty($occ['rdate']),
                    'occurrence_date' => $occ['occurrence_date'] ?? null,
                    'status'          => $occ['status'] ?? null,
                ];
            }
        }
        usort($events, fn($a, $b) => strcmp($a['start'], $b['start']) ?: $a['event_id'] <=> $b['event_id']);

        $total  = count($events);
        $events = array_slice($events, 0, self::LIST_LIMIT);
        $out    = ['events' => $events, 'count' => count($events), 'timezone' => $this->tz];
        if ($total > self::LIST_LIMIT) {
            $out['truncated'] = true;
            $out['note']      = "{$total} événements sur la période : seuls les " . self::LIST_LIMIT . ' premiers sont listés. Réduire la période.';
        }
        return $out;
    }

    private function getEvent(array $in): array
    {
        $calId   = filter_var($in['calendar_id'] ?? null, FILTER_VALIDATE_INT);
        $eventId = filter_var($in['event_id'] ?? null, FILTER_VALIDATE_INT);
        if ($calId === false || $eventId === false || !isset($this->calendars()[$calId])) {
            return ['error' => 'Événement introuvable.'];
        }
        $st = $this->pdo->prepare('SELECT * FROM calendar_events WHERE id = ? AND calendar_id = ? AND deleted_at IS NULL');
        $st->execute([$eventId, $calId]);
        $e = $st->fetch(PDO::FETCH_ASSOC);
        if (!$e) {
            return ['error' => 'Événement introuvable.'];
        }
        $allDay = (bool) $e['all_day'];
        $srcTz  = $e['timezone'] ?: ($this->calendars()[$calId]['timezone'] ?? $this->tz);

        return ['event' => [
            'event_id'        => (int) $e['id'],
            'calendar_id'     => $calId,
            'title'           => $e['title'],
            'description'     => self::truncate($e['description']),
            'start'           => $this->toUser($e['start_datetime'], $srcTz, $allDay),
            'end'             => $this->toUser($e['end_datetime'], $srcTz, $allDay),
            'all_day'         => $allDay,
            'location'        => $e['location'],
            'meeting_link'    => $e['meeting_link'] ?? null,
            'recurrence_rule' => $e['recurrence_rule'],
            'status'          => $e['status'],
            'event_timezone'  => $srcTz,
        ], 'timezone' => $this->tz];
    }

    private function searchEvents(array $in): array
    {
        $query = trim((string) ($in['query'] ?? ''));
        if (mb_strlen($query) < 2) {
            return ['error' => 'Texte cherché : 2 caractères au moins.'];
        }
        $ids = array_keys($this->calendars());
        if (!$ids) {
            return ['events' => [], 'count' => 0, 'timezone' => $this->tz];
        }

        $marks  = implode(',', array_fill(0, count($ids), '?'));
        $like   = '%' . addcslashes($query, '%_\\') . '%';
        $sql    = "SELECT * FROM calendar_events
                    WHERE deleted_at IS NULL AND calendar_id IN ({$marks})
                      AND (title LIKE ? OR location LIKE ?)";
        $params = array_merge($ids, [$like, $like]);
        foreach (['start' => '>=', 'end' => '<='] as $key => $op) {
            if (!empty($in[$key])) {
                $d = $this->parseLocal((string) $in[$key]);
                if ($d === null) {
                    return ['error' => "Date invalide pour {$key} : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu."];
                }
                $bound    = $key === 'end' && $d[1] ? $d[0]->add(new DateInterval('P1D')) : $d[0];
                $sql     .= " AND start_datetime {$op} ?";
                $params[] = $bound->format('Y-m-d H:i:s');
            }
        }
        $sql .= ' ORDER BY start_datetime DESC, id LIMIT ' . self::LIST_LIMIT;

        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $events = array_map(function ($e) {
            $allDay = (bool) $e['all_day'];
            $srcTz  = $e['timezone'] ?: $this->tz;
            return [
                'event_id'    => (int) $e['id'],
                'calendar_id' => (int) $e['calendar_id'],
                'title'       => $e['title'],
                'start'       => $this->toUser($e['start_datetime'], $srcTz, $allDay),
                'end'         => $this->toUser($e['end_datetime'], $srcTz, $allDay),
                'all_day'     => $allDay,
                'location'    => $e['location'],
                'recurring'   => !empty($e['recurrence_rule']) || !empty($e['rdate'] ?? null),
            ];
        }, $st->fetchAll(PDO::FETCH_ASSOC));

        return ['events' => $events, 'count' => count($events), 'timezone' => $this->tz];
    }

    private function getFreebusy(array $in): array
    {
        $range = $this->parseRange($in);
        if (isset($range['error'])) {
            return $range;
        }
        $busy = [];
        foreach (array_keys($this->calendars()) as $calId) {
            foreach ($this->occurrences($calId, $range, true) as $occ) {
                $busy[] = ['start' => $occ['_start'], 'end' => $occ['_end'], 'all_day' => $occ['_all_day'], 'calendar_id' => $calId];
            }
        }
        usort($busy, fn($a, $b) => strcmp($a['start'], $b['start']) ?: strcmp($a['end'], $b['end']));
        return ['busy' => $busy, 'count' => count($busy), 'timezone' => $this->tz];
    }

    /**
     * Occurrences d'un calendrier qui chevauchent la période, converties dans le fuseau de
     * l'usager (clés _start, _end, _all_day). Lecture avec une marge d'un jour de chaque côté
     * (les événements sont stockés dans leur propre fuseau), puis filtrage exact.
     */
    private function occurrences(int $calId, array $range, bool $opaqueOnly): array
    {
        $from = $range['start']->sub(new DateInterval('P1D'))->format('Y-m-d H:i:s');
        $to   = $range['end']->add(new DateInterval('P1D'))->format('Y-m-d H:i:s');
        $rows = $opaqueOnly
            ? EventOccurrence::getExpandedOpaqueByCalendarId($calId, $from, $to)
            : EventOccurrence::getExpandedByCalendarId($calId, $from, $to);

        $userTz  = new DateTimeZone($this->tz);
        $calTz   = $this->calendars()[$calId]['timezone'] ?? $this->tz;
        $startD  = $range['start']->format('Y-m-d');
        $lastD   = $range['end']->modify('-1 second')->format('Y-m-d');
        $out     = [];

        foreach ($rows as $occ) {
            $allDay = !empty($occ['all_day']);
            if ($allDay) {
                $s = substr($occ['start_datetime'], 0, 10);
                $e = substr($occ['end_datetime'], 0, 10);
                // Journée entière : chevauche si elle commence au plus tard le dernier jour
                // de la période et finit au plus tôt le premier.
                if ($s > $lastD || max($s, $e) < $startD) {
                    continue;
                }
                $occ['_start'] = $s;
                $occ['_end']   = $e;
            } else {
                $srcTz = new DateTimeZone($occ['timezone'] ?? null ?: $calTz);
                $s     = (new DateTimeImmutable($occ['start_datetime'], $srcTz))->setTimezone($userTz);
                $e     = (new DateTimeImmutable($occ['end_datetime'], $srcTz))->setTimezone($userTz);
                if ($e <= $range['start'] || $s >= $range['end']) {
                    continue;
                }
                $occ['_start'] = $s->format('Y-m-d\TH:i');
                $occ['_end']   = $e->format('Y-m-d\TH:i');
            }
            $occ['_all_day'] = $allDay;
            $out[]           = $occ;
        }
        return $out;
    }

    // ------------------------------------------------------------------
    // Tâches et projets (C3, C7)
    // ------------------------------------------------------------------

    /** @return array<int, array> projets possédés, indexés par id */
    private function projects(): array
    {
        $st = $this->pdo->prepare(
            "SELECT p.id, p.name, p.calendar_id, p.created_at,
                    (SELECT COUNT(*) FROM calendar_todos t
                      WHERE t.project_id = p.id AND t.deleted_at IS NULL
                        AND t.status NOT IN ('COMPLETED', 'CANCELLED')) AS open_tasks
               FROM projects p
              WHERE p.user_id = ? AND p.deleted_at IS NULL
              ORDER BY p.name, p.id"
        );
        $st->execute([$this->userId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $out[(int) $p['id']] = $p;
        }
        return $out;
    }

    private function listProjects(): array
    {
        $list = array_map(fn($p) => [
            'id'         => (int) $p['id'],
            'name'       => $p['name'],
            'open_tasks' => (int) $p['open_tasks'],
        ], array_values($this->projects()));
        return ['projects' => $list, 'count' => count($list)];
    }

    private function listTasks(array $in): array
    {
        $project  = strtolower(trim((string) ($in['project'] ?? 'none')));
        $calIds   = $this->calendarScope($in);
        if ($calIds === null) {
            return ['error' => 'Calendrier introuvable.'];
        }

        $where  = [];
        $params = [];
        $calCond = fn(array $ids) => $ids
            ? 't.project_id IS NULL AND t.calendar_id IN (' . implode(',', array_map('intval', $ids)) . ')'
            : '0 = 1';

        if ($project === '' || $project === 'none') {
            $where[] = '(' . $calCond($calIds) . ')';
        } elseif ($project === 'all') {
            $projIds = array_keys($this->projects());
            $parts   = ['(' . $calCond($calIds) . ')'];
            if ($projIds && !isset($in['calendar_id'])) {
                $parts[] = 't.project_id IN (' . implode(',', array_map('intval', $projIds)) . ')';
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        } elseif (ctype_digit($project)) {
            if (!isset($this->projects()[(int) $project])) {
                return ['error' => 'Projet introuvable.'];
            }
            $where[]  = 't.project_id = ?';
            $params[] = (int) $project;
        } else {
            return ['error' => 'project : "none", "all" ou identifiant numérique de projet.'];
        }

        if (!empty($in['status'])) {
            if (!in_array($in['status'], ['NEEDS-ACTION', 'IN-PROCESS', 'COMPLETED', 'CANCELLED'], true)) {
                return ['error' => 'Statut invalide.'];
            }
            $where[]  = 't.status = ?';
            $params[] = $in['status'];
        } else {
            $where[] = "t.status NOT IN ('COMPLETED', 'CANCELLED')";
        }
        foreach (['due_after' => '>=', 'due_before' => '<='] as $key => $op) {
            if (!empty($in[$key])) {
                $d = $this->parseLocal((string) $in[$key]);
                if ($d === null) {
                    return ['error' => "Date invalide pour {$key} : format YYYY-MM-DDTHH:MM attendu."];
                }
                $bound    = $key === 'due_before' && $d[1] ? $d[0]->format('Y-m-d') . ' 23:59:59' : $d[0]->format('Y-m-d H:i:s');
                $where[]  = "t.due {$op} ?";
                $params[] = $bound;
            }
        }
        if (!empty($in['search'])) {
            $where[]  = 't.enc_alg IS NULL AND t.title LIKE ?';
            $params[] = '%' . addcslashes((string) $in['search'], '%_\\') . '%';
        }

        $sql = 'SELECT t.* FROM calendar_todos t WHERE t.deleted_at IS NULL AND ' . implode(' AND ', $where)
            . ' ORDER BY t.due IS NULL, t.due, t.id LIMIT ' . self::LIST_LIMIT;
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $tasks = array_map([self::class, 'todoSummary'], $st->fetchAll(PDO::FETCH_ASSOC));
        return ['tasks' => $tasks, 'count' => count($tasks), 'timezone' => $this->tz];
    }

    private static function todoSummary(array $row): array
    {
        $encrypted = !empty($row['enc_alg']);
        $allDay    = (int) ($row['all_day'] ?? 0) === 1;
        return [
            'id'          => (int) $row['id'],
            'title'       => $encrypted ? '(tâche chiffrée — contenu illisible pour Claude)' : $row['title'],
            'description' => $encrypted ? null : self::truncate($row['description'] ?? null),
            'encrypted'   => $encrypted,
            'due'         => $row['due'] !== null
                ? ($allDay ? substr($row['due'], 0, 10) : substr(str_replace(' ', 'T', $row['due']), 0, 16))
                : null,
            'status'      => $row['status'],
            'priority'    => (int) $row['priority'],
            'percent_complete' => (int) ($row['percent_complete'] ?? 0),
            'calendar_id' => (int) $row['calendar_id'],
            'project_id'  => $row['project_id'] !== null ? (int) $row['project_id'] : null,
            'parent_id'   => isset($row['parent_id']) ? (int) $row['parent_id'] : null,
        ];
    }

    // ------------------------------------------------------------------
    // Dates et texte
    // ------------------------------------------------------------------

    /** « YYYY-MM-DDTHH:MM » ou « YYYY-MM-DD » (fuseau de l'usager) → [DateTimeImmutable, journée entière] ; null si invalide. */
    private function parseLocal(string $value): ?array
    {
        $value = trim($value);
        $tz    = new DateTimeZone($this->tz);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
            return $d && $d->format('Y-m-d') === $value ? [$d, true] : null;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?$/', $value, $m)) {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$m[1]} {$m[2]}", $tz);
            return $d && $d->format('Y-m-d H:i') === "{$m[1]} {$m[2]}" ? [$d, false] : null;
        }
        return null;
    }

    /** start/end → période [start, end[ ; une date de fin seule couvre toute la journée. */
    private function parseRange(array $in): array
    {
        $s = $this->parseLocal((string) ($in['start'] ?? ''));
        $e = $this->parseLocal((string) ($in['end'] ?? ''));
        if ($s === null || $e === null) {
            return ['error' => 'Période invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu pour start et end.'];
        }
        $start = $s[0];
        $end   = $e[1] ? $e[0]->add(new DateInterval('P1D')) : $e[0];
        if ($end <= $start) {
            return ['error' => 'La fin de la période doit suivre son début.'];
        }
        if ($start->add(new DateInterval('P' . (self::MAX_RANGE_DAYS + 1) . 'D')) < $end) {
            return ['error' => 'Période trop longue : ' . self::MAX_RANGE_DAYS . ' jours au plus.'];
        }
        return ['start' => $start, 'end' => $end];
    }

    private function toUser(string $datetime, string $srcTz, bool $allDay): string
    {
        if ($allDay) {
            return substr($datetime, 0, 10);
        }
        try {
            $src = new DateTimeZone($srcTz);
        } catch (Throwable $e) {
            $src = new DateTimeZone($this->tz);
        }
        return (new DateTimeImmutable($datetime, $src))->setTimezone(new DateTimeZone($this->tz))->format('Y-m-d\TH:i');
    }

    /** Texte écrit par d'autres (agendas partagés, importés) : tronqué. */
    private static function truncate(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        return mb_strlen($text) > self::DESCRIPTION_MAX ? mb_substr($text, 0, self::DESCRIPTION_MAX) . '…' : $text;
    }
}
