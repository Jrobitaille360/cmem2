<?php

namespace Mcp\Services;

use Access\Services\EntitlementService;
use Assistant\Services\AssistantTools;
use AuthGroups\Models\Link;
use AuthGroups\Services\LogService;
use AuthGroups\Services\ReminderList;
use Database;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use ICS\Models\CalendarEvent;
use ICS\Models\CalendarTodo;
use ICS\Models\EventOccurrence;
use PDO;
use Throwable;

/**
 * Outils MCP — lecture (phase 1, #711) : agenda, tâches de calendrier, tâches de projet ;
 * écriture (phase 3, #727) : événements et tâches de calendrier, journalisée dans mcp_audit.
 *
 * Règles (plan docs/PLAN_mcp_cmemweb.md, décisions C3 et C7) :
 *  - l'identité vient TOUJOURS du jeton ($userId du constructeur), jamais des arguments ;
 *  - calendriers visibles = possédés + partagés avec l'usager (directement ou par groupe),
 *    hors calendriers publics d'autres usagers et hors calendriers cachés de projet ;
 *  - tâches de projet : projets possédés seulement, absentes de list_tasks par défaut ;
 *  - tâches chiffrées (enc_alg) jamais renvoyées en clair, jamais cherchées ;
 *  - dates en heure locale de l'usager (YYYY-MM-DDTHH:MM, ou YYYY-MM-DD pour une journée) ;
 *  - écriture : calendrier possédé ou partagé avec permission write (C3), jamais un calendrier
 *    caché de projet ni une tâche de projet (phase 4), jamais une tâche chiffrée ; suppressions
 *    douces (corbeille) ; chaque appel d'écriture → une ligne mcp_audit (identifiants, sans contenu).
 */
class McpTools
{
    public const LIST_LIMIT      = 50;
    public const MAX_RANGE_DAYS  = 62;
    public const DESCRIPTION_MAX = 2000;

    /** Scope requis par outil (un jeton sans ce scope ne voit pas l'outil) ; liste = l'un ou l'autre suffit. */
    public const TOOL_SCOPES = [
        'list_calendars' => 'calendar.read',
        'list_events'    => 'calendar.read',
        'get_event'      => 'calendar.read',
        'search_events'  => 'calendar.read',
        'get_freebusy'   => 'calendar.read',
        'list_tasks'     => 'tasks.read',
        'list_projects'  => 'tasks.read',
        'list_links'     => ['calendar.read', 'tasks.read'],
        'create_event'   => 'calendar.write',
        'update_event'   => 'calendar.write',
        'delete_event'   => 'calendar.write',
        'create_task'    => 'tasks.write',
        'update_task'    => 'tasks.write',
        'delete_task'    => 'tasks.write',
    ];

    public const TITLE_MAX            = 255;
    public const TEXT_MAX             = 10000;
    public const MAX_DURATION_MINUTES = 20160; // 14 jours
    public const TASK_STATUSES        = ['NEEDS-ACTION', 'IN-PROCESS', 'COMPLETED', 'CANCELLED'];

    private PDO $pdo;
    private string $tz;
    /** @var array<int, array>|null calendriers visibles, indexés par id */
    private ?array $calendars = null;

    /** @param string|null $clientId client OAuth (journal mcp_audit) ; null = JWT de dev */
    /** @param string[]|null $scopes scopes du jeton (null = lecture complète) : filtrent les types de list_links */
    public function __construct(private readonly int $userId, private readonly ?string $clientId = null, ?PDO $pdo = null, private readonly ?array $scopes = null)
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
        return array_values(array_filter($all, fn($d) => array_intersect((array) (self::TOOL_SCOPES[$d['name']] ?? []), $scopes) !== []));
    }

    private static function allDefinitions(): array
    {
        $localDate = "Heure locale de l'usager, format YYYY-MM-DDTHH:MM (ou YYYY-MM-DD pour une journée entière).";
        $read      = fn(string $title) => ['title' => $title, 'readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $empty     = ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
        $write     = fn(string $title, bool $destructive, bool $idempotent) => ['title' => $title, 'readOnlyHint' => false, 'destructiveHint' => $destructive, 'idempotentHint' => $idempotent, 'openWorldHint' => false];
        // Rappels : même format que l'API (ReminderList) et que l'assistant.
        $occurrenceDate = ['type' => 'string', 'description' => "Date d'origine (YYYY-MM-DD) d'une occurrence d'un événement récurrent, telle que donnée par list_events (occurrence_date)."];
        $reminders = [
            'type'        => 'array',
            'description' => "Rappels. [] = aucun rappel. Canal EMAIL (courriel) ou DISPLAY (notification push) ; minutes_before = délai avant le début ou l'échéance.",
            'items'       => [
                'type'                 => 'object',
                'properties'           => [
                    'type'           => ['type' => 'string', 'enum' => ['EMAIL', 'DISPLAY']],
                    'minutes_before' => ['type' => 'integer'],
                ],
                'required'             => ['type', 'minutes_before'],
                'additionalProperties' => false,
            ],
        ];

        // depends_on : tâches préalables du même projet (lien fin → début), liste complète remplacée à chaque écriture.
        $dependsOn = [
            'type'        => 'array',
            'items'       => ['type' => 'integer'],
            'description' => 'Tâche de projet : identifiants des tâches préalables du même projet (fin → début). Remplace la liste ; [] = aucune.',
        ];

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
            [
                'name'        => 'list_links',
                'description' => "Liens croisés créés dans Cmemweb autour d'un événement, d'une tâche (de calendrier ou de projet) ou d'un projet, "
                    . "dans les deux sens. Montre les événements, tâches et projets liés (titre, identifiant) ; les liens vers des contacts, "
                    . "fichiers ou journaux sont seulement comptés (hidden_count). Événements et projets de l'usager seulement.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'type' => ['type' => 'string', 'enum' => ['event', 'task', 'project'], 'description' => "Type de l'élément de départ."],
                        'id'   => ['type' => 'integer', 'description' => "Identifiant (event_id, id de tâche ou de projet)."],
                    ],
                    'required'             => ['type', 'id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $read('Lister les liens croisés'),
            ],
            // ---------------- Écriture (phase 3) : calendar.write / tasks.write
            [
                'name'        => 'create_event',
                'description' => "Crée un événement. Sans calendar_id : premier calendrier de l'usager. "
                    . "Calendrier partagé : permission d'écriture requise (access = shared_write dans list_calendars). "
                    . "Fin : end, ou duration_minutes (60 par défaut). Une date seule (YYYY-MM-DD) = journée entière.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'title'            => ['type' => 'string', 'description' => 'Titre (255 caractères au plus).'],
                        'start'            => ['type' => 'string', 'description' => "Début. {$localDate}"],
                        'end'              => ['type' => 'string', 'description' => "Fin (dernier jour inclus pour une journée entière). {$localDate}"],
                        'duration_minutes' => ['type' => 'integer', 'description' => 'Durée, si end est absent (1 à 20160).'],
                        'all_day'          => ['type' => 'boolean', 'description' => 'Journée entière (déduit si start est une date seule).'],
                        'calendar_id'      => ['type' => 'integer', 'description' => 'Calendrier cible (voir list_calendars).'],
                        'description'      => ['type' => 'string'],
                        'location'         => ['type' => 'string'],
                        'recurrence_rule'  => ['type' => 'string', 'description' => 'Règle RRULE RFC 5545, ex. FREQ=WEEKLY;BYDAY=MO;COUNT=10.'],
                        'notifications'    => $reminders,
                    ],
                    'required'             => ['title', 'start'],
                    'additionalProperties' => false,
                ],
                'annotations' => $write('Créer un événement', false, false),
            ],
            [
                'name'        => 'update_event',
                'description' => "Modifie un événement (toute la série s'il est récurrent, sauf avec occurrence_date). Les champs absents restent inchangés ; "
                    . "chaîne vide = effacer (description, location, recurrence_rule). Si seul start change, la durée est conservée. "
                    . "occurrence_date (valeur de list_events) : ne modifie que cette occurrence de la série (title, start, end, description, location).",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'calendar_id'     => ['type' => 'integer'],
                        'event_id'        => ['type' => 'integer'],
                        'title'           => ['type' => 'string'],
                        'start'           => ['type' => 'string', 'description' => "Nouveau début. {$localDate}"],
                        'end'             => ['type' => 'string', 'description' => "Nouvelle fin. {$localDate}"],
                        'description'     => ['type' => 'string'],
                        'location'        => ['type' => 'string'],
                        'recurrence_rule' => ['type' => 'string'],
                        'notifications'   => $reminders,
                        'occurrence_date' => $occurrenceDate,
                    ],
                    'required'             => ['calendar_id', 'event_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $write('Modifier un événement', false, true),
            ],
            [
                'name'        => 'delete_event',
                'description' => "Supprime un événement (toute la série s'il est récurrent). Il va à la corbeille de Cmemweb "
                    . "(restaurable 30 jours). Avec occurrence_date (valeur de list_events) : annule seulement cette occurrence, la série reste. "
                    . "Confirmer avec l'usager avant d'appeler.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'calendar_id'     => ['type' => 'integer'],
                        'event_id'        => ['type' => 'integer'],
                        'occurrence_date' => $occurrenceDate,
                    ],
                    'required'             => ['calendar_id', 'event_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $write('Supprimer un événement', true, true),
            ],
            [
                'name'        => 'create_task',
                'description' => "Crée une tâche. Sans project_id : tâche de calendrier (calendar_id, ou premier calendrier de l'usager). "
                    . "Avec project_id (voir list_projects) : tâche du backlog de ce projet, avec parent_id et depends_on facultatifs.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'title'         => ['type' => 'string', 'description' => 'Titre (255 caractères au plus).'],
                        'due'           => ['type' => 'string', 'description' => "Échéance. {$localDate}"],
                        'description'   => ['type' => 'string'],
                        'priority'      => ['type' => 'integer', 'description' => '1 = haute, 5 = moyenne, 9 = basse, 0 = aucune.'],
                        'calendar_id'   => ['type' => 'integer', 'description' => 'Calendrier cible (voir list_calendars). Exclut project_id.'],
                        'project_id'    => ['type' => 'integer', 'description' => 'Projet cible (voir list_projects). Exclut calendar_id.'],
                        'parent_id'     => ['type' => 'integer', 'description' => 'Tâche parente, du même projet (avec project_id seulement).'],
                        'depends_on'    => $dependsOn,
                        'notifications' => $reminders,
                    ],
                    'required'             => ['title'],
                    'additionalProperties' => false,
                ],
                'annotations' => $write('Créer une tâche', false, false),
            ],
            [
                'name'        => 'update_task',
                'description' => "Modifie une tâche de calendrier ou de projet (statut, titre, échéance, priorité, avancement, rappels ; "
                    . "pour une tâche de projet : parent_id et depends_on). Les champs absents restent inchangés. Tâches chiffrées : non modifiables ici.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'task_id'       => ['type' => 'integer'],
                        'title'         => ['type' => 'string'],
                        'due'           => ['type' => 'string', 'description' => "Nouvelle échéance. {$localDate}"],
                        'status'        => ['type' => 'string', 'enum' => self::TASK_STATUSES],
                        'priority'      => ['type' => 'integer'],
                        'percent_complete' => ['type' => 'integer', 'description' => 'Avancement, de 0 à 100. Sans status : 100 passe la tâche à COMPLETED, 1 à 99 passe une tâche NEEDS-ACTION à IN-PROCESS.'],
                        'description'   => ['type' => 'string'],
                        'notifications' => $reminders,
                        'parent_id'     => ['type' => ['integer', 'null'], 'description' => 'Tâche de projet : nouvelle tâche parente du même projet ; null = retirer le parent.'],
                        'depends_on'    => $dependsOn,
                    ],
                    'required'             => ['task_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $write('Modifier une tâche', false, true),
            ],
            [
                'name'        => 'delete_task',
                'description' => "Supprime une tâche de calendrier ou de projet. Elle va à la corbeille de Cmemweb (restaurable 30 jours). "
                    . "Confirmer avec l'usager avant d'appeler.",
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'task_id' => ['type' => 'integer'],
                    ],
                    'required'             => ['task_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $write('Supprimer une tâche', true, true),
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
            $out = match ($name) {
                'list_calendars' => $this->listCalendars(),
                'list_events'    => $this->listEvents($in),
                'get_event'      => $this->getEvent($in),
                'search_events'  => $this->searchEvents($in),
                'get_freebusy'   => $this->getFreebusy($in),
                'list_tasks'     => $this->listTasks($in),
                'list_projects'  => $this->listProjects(),
                'list_links'     => $this->listLinks($in),
                'create_event'   => $this->createEvent($in),
                'update_event'   => $this->updateEvent($in),
                'delete_event'   => $this->deleteEvent($in),
                'create_task'    => $this->createTask($in),
                'update_task'    => $this->updateTask($in),
                'delete_task'    => $this->deleteTask($in),
                default          => ['error' => "Outil inconnu : {$name}"],
            };
        } catch (\Recurr\Exception $e) {
            $out = ['error' => 'Règle de récurrence non supportée dans un des calendriers.'];
        } catch (Throwable $e) {
            LogService::error('MCP : échec outil', ['tool' => $name, 'error' => $e->getMessage()]);
            $out = ['error' => "Erreur interne pendant l'exécution de l'outil."];
        }

        if (is_string(self::TOOL_SCOPES[$name] ?? null) && str_ends_with(self::TOOL_SCOPES[$name], '.write')) {
            $this->audit($name, $in, $out);
        }
        return $out;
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

    // ------------------------------------------------------------------
    // Liens croisés (phase 4, #737) — table links, app cmemweb, portée owner-strict
    // ------------------------------------------------------------------

    public const LINKS_APP = 'cmemweb';

    /** Le jeton porte-t-il ce scope ? (null = jeton de lecture complète) */
    private function hasScope(string $scope): bool
    {
        return $this->scopes === null || in_array($scope, $this->scopes, true);
    }

    private function listLinks(array $in): array
    {
        $type = (string) ($in['type'] ?? '');
        $id   = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
        $need = ['event' => 'calendar.read', 'task' => 'tasks.read', 'project' => 'tasks.read'];
        if (!isset($need[$type]) || $id === false) {
            return ['error' => 'type : event, task ou project ; id : entier.'];
        }
        if (!$this->hasScope($need[$type])) {
            return ['error' => "Accès non accordé pour ce type d'élément."];
        }

        $model = new Link();
        // Une tâche est rangée sous « task » (calendrier) ou « project_task » selon project_id.
        $types  = $type === 'task' ? ['task', 'project_task'] : [$type];
        $source = null;
        $srcKey = null;
        foreach ($types as $t) {
            $source = $model->resolveEntity($this->userId, $t, (int) $id);
            if ($source) {
                $srcKey = $t;
                break;
            }
        }
        if (!$source) {
            return ['error' => 'Élément introuvable.'];
        }

        $shown = [
            'event'        => $this->hasScope('calendar.read'),
            'task'         => $this->hasScope('tasks.read'),
            'project_task' => $this->hasScope('tasks.read'),
            'project'      => $this->hasScope('tasks.read'),
        ];
        $links  = [];
        $hidden = 0;
        $taskIds = [];
        foreach ($model->getForEntity(self::LINKS_APP, $this->userId, $srcKey, (int) $id) as $l) {
            if (empty($shown[$l['other_type']])) {
                $hidden++;
                continue;
            }
            if ($l['other_title'] === null) {
                continue; // cible supprimée ou d'un autre usager : rien à montrer
            }
            $isTask  = in_array($l['other_type'], ['task', 'project_task'], true);
            $links[] = [
                'link_id'   => $l['id'],
                'type'      => $isTask ? 'task' : $l['other_type'],
                'id'        => $l['other_id'],
                'title'     => $l['other_title'],
                'direction' => $l['direction'],
            ];
            if ($isTask) {
                $taskIds[] = $l['other_id'];
            }
        }

        // Tâches : project_id, et titre masqué si chiffré (le titre stocké est alors opaque).
        $taskMeta = [];
        if ($taskIds) {
            $st = $this->pdo->query('SELECT id, project_id, enc_alg FROM calendar_todos WHERE id IN (' . implode(',', array_map('intval', $taskIds)) . ')');
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $taskMeta[(int) $r['id']] = $r;
            }
        }
        foreach ($links as &$l) {
            if ($l['type'] !== 'task') {
                continue;
            }
            $meta = $taskMeta[$l['id']] ?? [];
            $l['project_id'] = isset($meta['project_id']) ? (int) $meta['project_id'] : null;
            if (!empty($meta['enc_alg'])) {
                $l['title']     = null;
                $l['encrypted'] = true;
            }
        }
        unset($l);

        $srcTitle = $source['title'];
        if ($type === 'task' && $this->pdo->query('SELECT enc_alg FROM calendar_todos WHERE id = ' . (int) $id)->fetchColumn()) {
            $srcTitle = null;
        }
        $out = [
            'source'       => ['type' => $type, 'id' => (int) $id, 'title' => $srcTitle],
            'links'        => $links,
            'count'        => count($links),
            'hidden_count' => $hidden,
        ];
        if ($hidden > 0) {
            $out['note'] = "{$hidden} lien(s) vers des éléments hors de l'accès accordé (contacts, fichiers, journaux…) non affichés.";
        }
        return $out;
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
        $tasks = array_map([$this, 'todoSummary'], $st->fetchAll(PDO::FETCH_ASSOC));
        return ['tasks' => $tasks, 'count' => count($tasks), 'timezone' => $this->tz];
    }

    /** Tâche → résumé. Échéance en heure locale : les tâches de projet sont stockées en UTC (contrat projets), les autres en heure locale. */
    private function todoSummary(array $row): array
    {
        $encrypted = !empty($row['enc_alg']);
        $allDay    = !empty($row['is_all_day']) || !empty($row['all_day']);
        $due       = null;
        if ($row['due'] !== null) {
            $due = match (true) {
                $allDay                    => substr($row['due'], 0, 10),
                $row['project_id'] !== null => (new DateTimeImmutable($row['due'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($this->tz))->format('Y-m-d\TH:i'),
                default                    => substr(str_replace(' ', 'T', $row['due']), 0, 16),
            };
        }
        return [
            'id'          => (int) $row['id'],
            'title'       => $encrypted ? '(tâche chiffrée — contenu illisible pour Claude)' : $row['title'],
            'description' => $encrypted ? null : self::truncate($row['description'] ?? null),
            'encrypted'   => $encrypted,
            'due'         => $due,
            'status'      => $row['status'],
            'priority'    => (int) $row['priority'],
            'percent_complete' => (int) ($row['percent_complete'] ?? 0),
            'calendar_id' => (int) $row['calendar_id'],
            'project_id'  => $row['project_id'] !== null ? (int) $row['project_id'] : null,
            'parent_id'   => isset($row['parent_id']) ? (int) $row['parent_id'] : null,
            'notifications' => $encrypted ? null
                : (is_string($row['notifications'] ?? null) ? json_decode($row['notifications'], true) : ($row['notifications'] ?? null)),
        ];
    }

    // ------------------------------------------------------------------
    // Écriture (phase 3) — événements
    // ------------------------------------------------------------------

    /** Calendrier où l'usager peut écrire : possédé ou partagé en écriture, visible (hors calendrier de projet). */
    private function writableCalendar(mixed $id): ?int
    {
        $id  = filter_var($id, FILTER_VALIDATE_INT);
        $cal = $id !== false ? ($this->calendars()[$id] ?? null) : null;
        return $cal && in_array($cal['access'], ['owner', 'shared_write'], true) ? (int) $id : null;
    }

    /** calendar_id fourni (doit être accessible en écriture) ou premier calendrier possédé ; ['error'] sinon. */
    private function targetCalendar(array $in): array
    {
        if (isset($in['calendar_id'])) {
            $id = $this->writableCalendar($in['calendar_id']);
            return $id !== null ? ['id' => $id] : ['error' => "Calendrier introuvable ou sans permission d'écriture (voir list_calendars)."];
        }
        foreach ($this->calendars() as $id => $cal) {
            if ($cal['access'] === 'owner') {
                return ['id' => (int) $id];
            }
        }
        return ['error' => "L'usager n'a aucun calendrier : il doit en créer un dans Cmemweb."];
    }

    private static function textOrError(array $in, string $key, int $max): array
    {
        if (!array_key_exists($key, $in) || $in[$key] === null) {
            return ['absent' => true];
        }
        if (!is_string($in[$key]) || mb_strlen($in[$key]) > $max) {
            return ['error' => "{$key} : texte de {$max} caractères au plus."];
        }
        return ['value' => trim($in[$key])];
    }

    private static function reminders(array $in): array
    {
        if (!array_key_exists('notifications', $in)) {
            return ['absent' => true];
        }
        $check = ReminderList::validate($in['notifications']);
        return $check['ok'] ? ['value' => $check['value']] : ['error' => 'notifications : ' . $check['error']['message']];
    }

    /** Événement non supprimé d'un calendrier accessible en écriture, ou ['error']. */
    private function writableEvent(array $in): array
    {
        $calId   = $this->writableCalendar($in['calendar_id'] ?? null);
        $eventId = filter_var($in['event_id'] ?? null, FILTER_VALIDATE_INT);
        if ($calId === null || $eventId === false) {
            return ['error' => "Événement introuvable ou sans permission d'écriture."];
        }
        $st = $this->pdo->prepare('SELECT * FROM calendar_events WHERE id = ? AND calendar_id = ? AND deleted_at IS NULL');
        $st->execute([$eventId, $calId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ? ['row' => $row] : ['error' => "Événement introuvable ou sans permission d'écriture."];
    }

    private function createEvent(array $in): array
    {
        $title = trim((string) ($in['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            return ['error' => 'Titre requis (' . self::TITLE_MAX . ' caractères au plus).'];
        }
        $start = $this->parseLocal((string) ($in['start'] ?? ''));
        if ($start === null) {
            return ['error' => 'start invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu.'];
        }
        $allDay = $start[1] || !empty($in['all_day']);
        $times  = $this->eventTimes($start[0], $allDay, $in);
        if (isset($times['error'])) {
            return $times;
        }
        $desc = self::textOrError($in, 'description', self::TEXT_MAX);
        $loc  = self::textOrError($in, 'location', self::TITLE_MAX);
        $rem  = self::reminders($in);
        foreach ([$desc, $loc, $rem] as $c) {
            if (isset($c['error'])) {
                return $c;
            }
        }
        $rrule = trim((string) ($in['recurrence_rule'] ?? ''));
        if ($rrule !== '' && (strlen($rrule) > 255 || !CalendarEvent::isValidRecurrenceRule($rrule))) {
            return ['error' => 'Règle de récurrence invalide (RRULE RFC 5545 attendue, ex. FREQ=WEEKLY;COUNT=5).'];
        }
        $cal = $this->targetCalendar($in);
        if (isset($cal['error'])) {
            return $cal;
        }

        $event                 = new CalendarEvent();
        $event->calendarId     = $cal['id'];
        $event->userId         = $this->userId;
        $event->title          = $title;
        $event->startDatetime  = $times['start'];
        $event->endDatetime    = $times['end'];
        $event->allDay         = $allDay;
        $event->description    = ($desc['value'] ?? '') !== '' ? $desc['value'] : null;
        $event->location       = ($loc['value'] ?? '') !== '' ? $loc['value'] : null;
        $event->recurrenceRule = $rrule !== '' ? $rrule : null;
        $event->timezone       = $this->tz;
        $event->notifications  = $rem['value'] ?? null;
        $created               = $event->create();

        return $this->getEvent(['calendar_id' => $cal['id'], 'event_id' => (int) $created['id']]);
    }

    /**
     * Début / fin stockés (heure locale de l'usager, fuseau de l'événement = celui de l'usager).
     * Journée entière : fin = dernier jour inclus. Sinon : end, ou duration_minutes (60 par défaut).
     */
    private function eventTimes(DateTimeImmutable $start, bool $allDay, array $in, ?DateTimeImmutable $keepEnd = null): array
    {
        $end = null;
        if (isset($in['end']) && $in['end'] !== '') {
            $e = $this->parseLocal((string) $in['end']);
            if ($e === null) {
                return ['error' => 'end invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu.'];
            }
            $end = $e[0];
        } elseif (isset($in['duration_minutes'])) {
            $min = filter_var($in['duration_minutes'], FILTER_VALIDATE_INT);
            if ($min === false || $min < 1 || $min > self::MAX_DURATION_MINUTES) {
                return ['error' => 'duration_minutes : entier de 1 à ' . self::MAX_DURATION_MINUTES . '.'];
            }
            $end = $start->add(new DateInterval("PT{$min}M"));
        } elseif ($keepEnd !== null) {
            $end = $keepEnd;
        }

        if ($allDay) {
            $last = $end ?? $start;
            if ($last->format('Y-m-d') < $start->format('Y-m-d')) {
                return ['error' => 'La fin doit suivre le début.'];
            }
            return ['start' => $start->format('Y-m-d 00:00:00'), 'end' => $last->format('Y-m-d 23:59:59')];
        }
        $end ??= $start->add(new DateInterval('PT60M'));
        if ($end <= $start) {
            return ['error' => 'La fin doit suivre le début.'];
        }
        return ['start' => $start->format('Y-m-d H:i:s'), 'end' => $end->format('Y-m-d H:i:s')];
    }

    private function updateEvent(array $in): array
    {
        $found = $this->writableEvent($in);
        if (isset($found['error'])) {
            return $found;
        }
        $row   = $found['row'];
        if (array_key_exists('occurrence_date', $in)) {
            return $this->updateOccurrence($row, $in);
        }
        $event = new CalendarEvent();
        $event->id = (int) $row['id'];
        $changed   = false;

        if (isset($in['title'])) {
            $title = trim((string) $in['title']);
            if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
                return ['error' => 'Titre invalide (' . self::TITLE_MAX . ' caractères au plus).'];
            }
            $event->title = $title;
            $changed      = true;
        }

        if ((isset($in['start']) && $in['start'] !== '') || (isset($in['end']) && $in['end'] !== '')) {
            // Horaire ramené dans le fuseau de l'usager (l'événement a pu être créé dans un autre).
            $allDay = (bool) $row['all_day'];
            $srcTz  = $row['timezone'] ?: ($this->calendars()[(int) $row['calendar_id']]['timezone'] ?? $this->tz);
            $oldS   = $this->parseLocal($this->toUser($row['start_datetime'], $srcTz, $allDay))[0];
            $oldE   = $this->parseLocal($this->toUser($row['end_datetime'], $srcTz, $allDay))[0];
            $start  = $oldS;
            if (isset($in['start']) && $in['start'] !== '') {
                $s = $this->parseLocal((string) $in['start']);
                if ($s === null) {
                    return ['error' => 'start invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu.'];
                }
                [$start, $allDay] = $s;
            }
            // Seul start change : la durée est conservée.
            $keepEnd = $start->add($oldS->diff($oldE));
            $times   = $this->eventTimes($start, $allDay, $in, $keepEnd);
            if (isset($times['error'])) {
                return $times;
            }
            $event->startDatetime = $times['start'];
            $event->endDatetime   = $times['end'];
            $event->allDay        = $allDay ? 1 : 0;
            $event->timezone      = $this->tz;
            $changed              = true;
        }

        foreach (['description' => ['description', self::TEXT_MAX], 'location' => ['location', self::TITLE_MAX]] as $key => [$prop, $max]) {
            $t = self::textOrError($in, $key, $max);
            if (isset($t['error'])) {
                return $t;
            }
            if (isset($t['value'])) {
                if ($t['value'] === '') {
                    $event->nullFields[] = $key;
                } else {
                    $event->{$prop} = $t['value'];
                }
                $changed = true;
            }
        }
        if (isset($in['recurrence_rule'])) {
            $rrule = trim((string) $in['recurrence_rule']);
            if ($rrule === '') {
                $event->nullFields[] = 'recurrence_rule';
            } elseif (strlen($rrule) > 255 || !CalendarEvent::isValidRecurrenceRule($rrule)) {
                return ['error' => 'Règle de récurrence invalide (RRULE RFC 5545 attendue).'];
            } else {
                $event->recurrenceRule = $rrule;
            }
            $changed = true;
        }
        $rem = self::reminders($in);
        if (isset($rem['error'])) {
            return $rem;
        }
        if (!isset($rem['absent'])) {
            $event->notifications    = $rem['value'];
            $event->notificationsSet = true;
            $changed                 = true;
        }
        if (!$changed) {
            return ['error' => 'Aucun champ à modifier.'];
        }

        $event->update();
        return $this->getEvent(['calendar_id' => (int) $row['calendar_id'], 'event_id' => (int) $row['id']]);
    }

    private function deleteEvent(array $in): array
    {
        $found = $this->writableEvent($in);
        if (isset($found['error'])) {
            return $found;
        }
        if (array_key_exists('occurrence_date', $in)) {
            return $this->cancelOccurrence($found['row'], $in);
        }
        $id        = (int) $found['row']['id'];
        $event     = new CalendarEvent();
        $event->id = $id;
        $event->softDelete();
        EventOccurrence::cancelAllForEvent($id);
        return ['deleted' => true, 'event_id' => $id, 'calendar_id' => (int) $found['row']['calendar_id'],
                'note' => 'Événement placé dans la corbeille de Cmemweb (restaurable 30 jours).'];
    }

    // ------------------------------------------------------------------
    // Écriture (phase 4, #736) — une occurrence d'un événement récurrent
    // ------------------------------------------------------------------

    /** Fuseau de rangement de l'événement (le sien, sinon celui du calendrier, sinon l'usager). */
    private function eventTz(array $row): DateTimeZone
    {
        $name = $row['timezone'] ?: ($this->calendars()[(int) $row['calendar_id']]['timezone'] ?? $this->tz);
        try {
            return new DateTimeZone($name);
        } catch (Throwable $e) {
            return new DateTimeZone($this->tz);
        }
    }

    /**
     * Occurrence d'une série à sa date d'origine (RECURRENCE-ID, occurrence_date de list_events),
     * matérialisée au besoin dans event_occurrences. → ['row' => …, 'date' => …] ou ['error' => …].
     */
    private function seriesOccurrence(array $row, array $in): array
    {
        $date = $in['occurrence_date'] ?? null;
        $d    = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (!$d || $d->format('Y-m-d') !== $date) {
            return ['error' => "occurrence_date : format YYYY-MM-DD attendu (valeur occurrence_date de list_events)."];
        }
        if (empty($row['recurrence_rule'])) {
            return ['error' => "Cet événement n'est pas récurrent : omettre occurrence_date."];
        }
        $occ = EventOccurrence::resolveOrMaterializeByDate($row, $date);
        if (!$occ) {
            return ['error' => "Aucune occurrence de cette série le {$date}."];
        }
        if (!empty($occ['is_cancelled'])) {
            return ['error' => "L'occurrence du {$date} est déjà annulée."];
        }
        return ['row' => $occ, 'date' => $date];
    }

    /** Occurrence telle que list_events la montre (exceptions appliquées, heure de l'usager). */
    private function occurrenceOut(array $row, string $date): ?array
    {
        $from = (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
        $to   = (new DateTimeImmutable($date))->modify('+2 days')->format('Y-m-d');
        foreach (EventOccurrence::getExpandedByEventId((int) $row['id'], (int) $row['calendar_id'], $from, $to) as $o) {
            if (($o['occurrence_date'] ?? null) !== $date) {
                continue;
            }
            $allDay = !empty($row['all_day']);
            $tz     = $this->eventTz($row)->getName();
            return [
                'occurrence_date' => $date,
                'title'           => $o['title'],
                'start'           => $this->toUser($o['start_datetime'], $tz, $allDay),
                'end'             => $this->toUser($o['end_datetime'], $tz, $allDay),
                'all_day'         => $allDay,
                'location'        => $o['location'] ?? null,
                'description'     => self::truncate($o['description'] ?? null),
            ];
        }
        return null;
    }

    private function updateOccurrence(array $row, array $in): array
    {
        foreach (['recurrence_rule', 'notifications'] as $k) {
            if (array_key_exists($k, $in)) {
                return ['error' => "{$k} : s'applique à toute la série ; omettre occurrence_date pour le modifier."];
            }
        }
        $found = $this->seriesOccurrence($row, $in);
        if (isset($found['error'])) {
            return $found;
        }
        $occ  = $found['row'];
        $mods = [];

        if (isset($in['title'])) {
            $title = trim((string) $in['title']);
            if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
                return ['error' => 'Titre invalide (' . self::TITLE_MAX . ' caractères au plus).'];
            }
            $mods['title'] = $title;
        }
        foreach (['description' => self::TEXT_MAX, 'location' => self::TITLE_MAX] as $key => $max) {
            $t = self::textOrError($in, $key, $max);
            if (isset($t['error'])) {
                return $t;
            }
            if (isset($t['value'])) {
                $mods[$key] = $t['value'];
            }
        }
        if ((isset($in['start']) && $in['start'] !== '') || (isset($in['end']) && $in['end'] !== '')) {
            $allDay = (bool) $row['all_day'];
            $evTz   = $this->eventTz($row);
            $cur    = EventOccurrence::applyModifications($occ);
            $oldS   = $this->parseLocal($this->toUser($cur['start_datetime'], $evTz->getName(), $allDay))[0];
            $oldE   = $this->parseLocal($this->toUser($cur['end_datetime'], $evTz->getName(), $allDay))[0];
            $start  = $oldS;
            if (isset($in['start']) && $in['start'] !== '') {
                $s = $this->parseLocal((string) $in['start']);
                if ($s === null) {
                    return ['error' => 'start invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu.'];
                }
                if ($s[1] !== $allDay) {
                    return ['error' => $allDay ? 'Événement sur la journée entière : start au format YYYY-MM-DD.' : 'start au format YYYY-MM-DDTHH:MM attendu.'];
                }
                $start = $s[0];
            }
            $times = $this->eventTimes($start, $allDay, $in, $start->add($oldS->diff($oldE)));
            if (isset($times['error'])) {
                return $times;
            }
            if ($allDay) {
                $mods['start_datetime'] = $times['start'];
                $mods['end_datetime']   = $times['end'];
            } else {
                $userTz = new DateTimeZone($this->tz);
                $mods['start_datetime'] = (new DateTimeImmutable($times['start'], $userTz))->setTimezone($evTz)->format('Y-m-d H:i:s');
                $mods['end_datetime']   = (new DateTimeImmutable($times['end'], $userTz))->setTimezone($evTz)->format('Y-m-d H:i:s');
            }
        }
        if ($mods === []) {
            return ['error' => 'Aucun champ à modifier.'];
        }

        $model          = new EventOccurrence();
        $model->id      = (int) $occ['id'];
        $model->eventId = (int) $row['id'];
        if (!$model->modify($mods)) {
            return ['error' => "Échec de la modification de l'occurrence."];
        }
        return ['event_id' => (int) $row['id'], 'calendar_id' => (int) $row['calendar_id'],
                'occurrence' => $this->occurrenceOut($row, $found['date'])];
    }

    private function cancelOccurrence(array $row, array $in): array
    {
        $found = $this->seriesOccurrence($row, $in);
        if (isset($found['error'])) {
            return $found;
        }
        $model          = new EventOccurrence();
        $model->id      = (int) $found['row']['id'];
        $model->eventId = (int) $row['id'];
        if (!$model->cancel()) {
            return ['error' => "Échec de l'annulation de l'occurrence."];
        }
        return ['deleted' => true, 'event_id' => (int) $row['id'], 'calendar_id' => (int) $row['calendar_id'],
                'occurrence_date' => $found['date'],
                'note' => 'Seule cette occurrence est annulée ; le reste de la série est conservé.'];
    }

    // ------------------------------------------------------------------
    // Écriture (phase 3) — tâches de calendrier
    // ------------------------------------------------------------------

    /** Tâche modifiable : non supprimée, non chiffrée, d'un projet possédé ou d'un calendrier accessible en écriture. */
    private function writableTask(array $in): array
    {
        $id = filter_var($in['task_id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false) {
            return ['error' => 'Tâche introuvable.'];
        }
        $st = $this->pdo->prepare('SELECT * FROM calendar_todos WHERE id = ? AND deleted_at IS NULL');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['error' => 'Tâche introuvable.'];
        }
        if ($row['project_id'] !== null) {
            $project = $this->projects()[(int) $row['project_id']] ?? null;
            if ($project === null) {
                return ['error' => 'Tâche introuvable.'];
            }
            if (!empty($row['enc_alg'])) {
                return ['error' => "Tâche chiffrée de bout en bout : modifiable seulement dans l'application Cmemweb."];
            }
            return ['row' => $row, 'project' => $project];
        }
        if ($this->writableCalendar($row['calendar_id']) === null) {
            return ['error' => isset($this->calendars()[(int) $row['calendar_id']])
                ? "Calendrier partagé en lecture seule : modification impossible."
                : 'Tâche introuvable.'];
        }
        if (!empty($row['enc_alg'])) {
            return ['error' => "Tâche chiffrée de bout en bout : modifiable seulement dans l'application Cmemweb."];
        }
        return ['row' => $row];
    }

    private function createTask(array $in): array
    {
        $title = trim((string) ($in['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            return ['error' => 'Titre requis (' . self::TITLE_MAX . ' caractères au plus).'];
        }
        $due = null;
        if (isset($in['due']) && $in['due'] !== '') {
            $due = $this->parseLocal((string) $in['due']);
            if ($due === null) {
                return ['error' => 'due invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu.'];
            }
        }
        $priority = $in['priority'] ?? 0;
        if (!is_int($priority) || $priority < 0 || $priority > 9) {
            return ['error' => 'priority : entier de 0 à 9.'];
        }
        $desc = self::textOrError($in, 'description', self::TEXT_MAX);
        $rem  = self::reminders($in);
        foreach ([$desc, $rem] as $c) {
            if (isset($c['error'])) {
                return $c;
            }
        }
        if (isset($in['project_id'])) {
            return $this->createProjectTask($in, $title, $due, $priority, $desc, $rem);
        }
        if (array_key_exists('parent_id', $in) || array_key_exists('depends_on', $in)) {
            return ['error' => 'parent_id et depends_on : réservés aux tâches de projet (project_id).'];
        }
        $cal = $this->targetCalendar($in);
        if (isset($cal['error'])) {
            return $cal;
        }
        $model = new CalendarTodo();
        if (EntitlementService::checkQuota($this->userId, 'max_tasks', $model->countByUserId($this->userId))) {
            return ['error' => 'Quota de tâches atteint pour ce compte.'];
        }

        $todo                  = new CalendarTodo();
        $todo->calendarId      = $cal['id'];
        $todo->userId          = $this->userId;
        $todo->title           = $title;
        $todo->description     = ($desc['value'] ?? '') !== '' ? $desc['value'] : null;
        $todo->due             = $due ? ($due[1] ? $due[0]->format('Y-m-d 00:00:00') : $due[0]->format('Y-m-d H:i:s')) : null;
        $todo->isAllDay        = $due[1] ?? false;
        $todo->status          = 'NEEDS-ACTION';
        $todo->priority        = $priority;
        $todo->percentComplete = 0;
        $todo->timezone        = $this->tz;
        $todo->notifications   = $rem['value'] ?? null;
        $row                   = $todo->create();

        return ['task' => $this->todoSummary($row), 'timezone' => $this->tz];
    }

    private function updateTask(array $in): array
    {
        $found = $this->writableTask($in);
        if (isset($found['error'])) {
            return $found;
        }
        if (isset($found['project'])) {
            return $this->updateProjectTask($found['row'], $found['project'], $in);
        }
        if (array_key_exists('parent_id', $in) || array_key_exists('depends_on', $in)) {
            return ['error' => 'parent_id et depends_on : réservés aux tâches de projet.'];
        }
        $id       = (int) $found['row']['id'];
        $todo     = new CalendarTodo();
        $todo->id = $id;
        $changed  = false;

        if (isset($in['title'])) {
            $title = trim((string) $in['title']);
            if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
                return ['error' => 'Titre invalide (' . self::TITLE_MAX . ' caractères au plus).'];
            }
            $todo->title = $title;
            $changed     = true;
        }
        if (isset($in['due']) && $in['due'] !== '') {
            $due = $this->parseLocal((string) $in['due']);
            if ($due === null) {
                return ['error' => 'due invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu.'];
            }
            $todo->due      = $due[1] ? $due[0]->format('Y-m-d 00:00:00') : $due[0]->format('Y-m-d H:i:s');
            $todo->isAllDay = $due[1] ? 1 : 0;
            $todo->timezone = $this->tz;
            $changed        = true;
        }
        if (isset($in['status'])) {
            if (!in_array($in['status'], self::TASK_STATUSES, true)) {
                return ['error' => 'Statut invalide : ' . implode(', ', self::TASK_STATUSES) . '.'];
            }
            $todo->status = $in['status'];
            if ($in['status'] === 'COMPLETED') {
                $todo->completed       = date('Y-m-d H:i:s');
                $todo->percentComplete = 100;
            }
            $changed = true;
        }
        if (isset($in['priority'])) {
            if (!is_int($in['priority']) || $in['priority'] < 0 || $in['priority'] > 9) {
                return ['error' => 'priority : entier de 0 à 9.'];
            }
            $todo->priority = $in['priority'];
            $changed        = true;
        }
        if (isset($in['percent_complete'])) {
            if (!is_int($in['percent_complete']) || $in['percent_complete'] < 0 || $in['percent_complete'] > 100) {
                return ['error' => 'percent_complete : entier de 0 à 100.'];
            }
            $todo->percentComplete = $in['percent_complete'];
            $changed               = true;
            $implied = isset($in['status']) ? null : self::statusFromPercent($in['percent_complete'], (string) ($found['row']['status'] ?? ''));
            if ($implied !== null) {
                $todo->status = $implied;
                if ($implied === 'COMPLETED') {
                    $todo->completed = date('Y-m-d H:i:s');
                }
            }
        }
        $desc = self::textOrError($in, 'description', self::TEXT_MAX);
        if (isset($desc['error'])) {
            return $desc;
        }
        if (isset($desc['value'])) {
            $todo->description = $desc['value'];
            $changed           = true;
        }
        $rem = self::reminders($in);
        if (isset($rem['error'])) {
            return $rem;
        }
        if (!isset($rem['absent'])) {
            $todo->notifications    = $rem['value'];
            $todo->notificationsSet = true;
            $changed                = true;
        }
        if (!$changed) {
            return ['error' => 'Aucun champ à modifier.'];
        }

        $todo->update();
        return ['task' => $this->todoSummary((new CalendarTodo())->getById($id)), 'timezone' => $this->tz];
    }

    private function deleteTask(array $in): array
    {
        $found = $this->writableTask($in);
        if (isset($found['error'])) {
            return $found;
        }
        $id = (int) $found['row']['id'];
        if (isset($found['project'])) {
            self::projectTasks()->softDeleteTask($id);
            return ['deleted' => true, 'task_id' => $id, 'project_id' => (int) $found['project']['id'],
                    'note' => 'Tâche placée dans la corbeille du projet (restaurable 30 jours).'];
        }
        (new CalendarTodo())->softDeleteById($id);
        return ['deleted' => true, 'task_id' => $id, 'calendar_id' => (int) $found['row']['calendar_id'],
                'note' => 'Tâche placée dans la corbeille de Cmemweb (restaurable 30 jours).'];
    }

    // ------------------------------------------------------------------
    // Écriture (phase 4) — tâches de projet (B4, C7)
    // ------------------------------------------------------------------

    /** Modèle des tâches de projet (plugin projets, chargé à la demande). */
    private static function projectTasks(): \Projets\Models\Task
    {
        if (!class_exists(\Projets\Models\Task::class)) {
            require_once dirname(__DIR__, 2) . '/projets/autoloader.php';
        }
        return new \Projets\Models\Task();
    }

    /** Échéance locale → valeur stockée d'une tâche de projet : UTC (contrat projets), ou date seule si journée entière. */
    private static function projectDue(array $due): string
    {
        return $due[1] ? $due[0]->format('Y-m-d') : $due[0]->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** parent_id / depends_on → champs du contrat projets, vérifiés dans le projet ; ['error'] sinon. */
    private function projectLinks(int $projectId, array $in, \Projets\Models\Task $model): array
    {
        $data = [];
        if (array_key_exists('parent_id', $in)) {
            if ($in['parent_id'] === null) {
                $data['parentId'] = null;
            } elseif (!is_int($in['parent_id']) || !$model->taskExistsInProject($in['parent_id'], $projectId)) {
                return ['error' => 'parent_id : tâche introuvable dans ce projet.'];
            } else {
                $data['parentId'] = $in['parent_id'];
            }
        }
        if (array_key_exists('depends_on', $in)) {
            if (!is_array($in['depends_on']) || !array_is_list($in['depends_on'])) {
                return ['error' => "depends_on : liste d'identifiants de tâches du projet."];
            }
            $deps = [];
            foreach (array_unique($in['depends_on'], SORT_REGULAR) as $dep) {
                if (!is_int($dep) || !$model->taskExistsInProject($dep, $projectId)) {
                    return ['error' => 'depends_on : tâche introuvable dans ce projet.'];
                }
                $deps[] = ['taskId' => $dep, 'type' => 'FS', 'lagDays' => 0];
            }
            $data['dependsOn'] = $deps;
        }
        return ['data' => $data];
    }

    /** Écrit dans une transaction puis vérifie arbre et DAG (GraphValidator) ; un cycle annule tout. */
    private function inProjectTransaction(int $projectId, \Projets\Models\Task $model, callable $write): array
    {
        $this->pdo->beginTransaction();
        try {
            $id = $write();
            (new \Projets\Services\GraphValidator())->assertAcyclique($model->findByProject($projectId));
            $this->pdo->commit();
            return ['id' => (int) $id];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof \RuntimeException && str_starts_with($e->getMessage(), 'Cycle')) {
                return ['error' => 'Refusé : ce lien créerait une boucle (hiérarchie ou dépendances). Rien n\'a été modifié.'];
            }
            throw $e;
        }
    }

    /** Tâche de projet renvoyée à Claude : résumé + dépendances. */
    private function projectTaskOut(int $id): array
    {
        $st = $this->pdo->prepare('SELECT * FROM calendar_todos WHERE id = ?');
        $st->execute([$id]);
        $task = $this->todoSummary($st->fetch(PDO::FETCH_ASSOC));
        $st   = $this->pdo->prepare('SELECT depends_on_id FROM task_dependencies WHERE task_id = ? ORDER BY depends_on_id');
        $st->execute([$id]);
        $task['depends_on'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        return ['task' => $task, 'timezone' => $this->tz];
    }

    private function createProjectTask(array $in, string $title, ?array $due, int $priority, array $desc, array $rem): array
    {
        if (isset($in['calendar_id'])) {
            return ['error' => "project_id et calendar_id : indiquer l'un ou l'autre."];
        }
        $pid     = filter_var($in['project_id'], FILTER_VALIDATE_INT);
        $project = $pid !== false ? ($this->projects()[$pid] ?? null) : null;
        if ($project === null) {
            return ['error' => 'Projet introuvable (voir list_projects).'];
        }
        $model = self::projectTasks();
        $links = $this->projectLinks($pid, $in, $model);
        if (isset($links['error'])) {
            return $links;
        }
        $data = $links['data'] + [
            'title'       => $title,
            'description' => ($desc['value'] ?? '') !== '' ? $desc['value'] : null,
            'priority'    => $priority,
            'due'         => $due ? self::projectDue($due) : null,
            'allDay'      => $due[1] ?? false,
        ];
        if (!isset($rem['absent'])) {
            $data['notifications'] = $rem['value'];
        }
        $r = $this->inProjectTransaction($pid, $model, fn() => $model->createTask($pid, (int) $project['calendar_id'], $this->userId, $data));
        return isset($r['error']) ? $r : $this->projectTaskOut($r['id']);
    }

    /**
     * Statut déduit d'un pourcentage fourni sans statut explicite :
     * 100 % → COMPLETED (sauf si déjà terminée) ; 1–99 % sur une tâche « À faire » → IN-PROCESS.
     * Sinon null (statut inchangé).
     */
    private static function statusFromPercent(int $pct, string $current): ?string
    {
        if ($pct === 100) {
            return $current === 'COMPLETED' ? null : 'COMPLETED';
        }
        return ($pct > 0 && $current === 'NEEDS-ACTION') ? 'IN-PROCESS' : null;
    }

    private function updateProjectTask(array $row, array $project, array $in): array
    {
        $pid   = (int) $project['id'];
        $id    = (int) $row['id'];
        $model = self::projectTasks();
        $data  = [];

        if (isset($in['title'])) {
            $title = trim((string) $in['title']);
            if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
                return ['error' => 'Titre invalide (' . self::TITLE_MAX . ' caractères au plus).'];
            }
            $data['title'] = $title;
        }
        if (isset($in['due']) && $in['due'] !== '') {
            $due = $this->parseLocal((string) $in['due']);
            if ($due === null) {
                return ['error' => 'due invalide : format YYYY-MM-DDTHH:MM ou YYYY-MM-DD attendu.'];
            }
            $data['due']    = self::projectDue($due);
            $data['allDay'] = $due[1];
        }
        if (isset($in['status'])) {
            if (!in_array($in['status'], self::TASK_STATUSES, true)) {
                return ['error' => 'Statut invalide : ' . implode(', ', self::TASK_STATUSES) . '.'];
            }
            $data['status'] = $in['status'];
            if ($in['status'] === 'COMPLETED') {
                $data['completedAt']     = date('Y-m-d H:i:s');
                $data['percentComplete'] = 100;
            }
        }
        if (isset($in['percent_complete'])) {
            if (!is_int($in['percent_complete']) || $in['percent_complete'] < 0 || $in['percent_complete'] > 100) {
                return ['error' => 'percent_complete : entier de 0 à 100.'];
            }
            $data['percentComplete'] = $in['percent_complete'];
            $implied = isset($in['status']) ? null : self::statusFromPercent($in['percent_complete'], (string) ($row['status'] ?? ''));
            if ($implied !== null) {
                $data['status'] = $implied;
                if ($implied === 'COMPLETED') {
                    $data['completedAt'] = date('Y-m-d H:i:s');
                }
            }
        }
        if (isset($in['priority'])) {
            if (!is_int($in['priority']) || $in['priority'] < 0 || $in['priority'] > 9) {
                return ['error' => 'priority : entier de 0 à 9.'];
            }
            $data['priority'] = $in['priority'];
        }
        $desc = self::textOrError($in, 'description', self::TEXT_MAX);
        if (isset($desc['error'])) {
            return $desc;
        }
        if (isset($desc['value'])) {
            $data['description'] = $desc['value'] !== '' ? $desc['value'] : null;
        }
        $rem = self::reminders($in);
        if (isset($rem['error'])) {
            return $rem;
        }
        if (!isset($rem['absent'])) {
            $data['notifications'] = $rem['value'];
        }
        $links = $this->projectLinks($pid, $in, $model);
        if (isset($links['error'])) {
            return $links;
        }
        $data += $links['data'];
        if (!$data) {
            return ['error' => 'Aucun champ à modifier.'];
        }

        $r = $this->inProjectTransaction($pid, $model, function () use ($model, $id, $data) {
            $model->updateTask($id, $data);
            return $id;
        });
        return isset($r['error']) ? $r : $this->projectTaskOut($id);
    }

    // ------------------------------------------------------------------
    // Journal mcp_audit (B2) : identifiants touchés, jamais le contenu
    // ------------------------------------------------------------------

    private function audit(string $tool, array $in, array $out): void
    {
        $isEvent = str_ends_with($tool, '_event');
        $ids     = $isEvent
            ? ['event_id' => $out['event']['event_id'] ?? $out['event_id'] ?? $in['event_id'] ?? null]
            : ['task_id' => $out['task']['id'] ?? $out['task_id'] ?? $in['task_id'] ?? null];
        $ids['calendar_id'] = $out['event']['calendar_id'] ?? $out['task']['calendar_id'] ?? $out['calendar_id'] ?? $in['calendar_id'] ?? null;
        if (!$isEvent) {
            $ids['project_id'] = $out['task']['project_id'] ?? $out['project_id'] ?? $in['project_id'] ?? null;
        }

        $targets = [];
        foreach ($ids as $k => $v) {
            $v = filter_var($v, FILTER_VALIDATE_INT);
            if ($v !== false) {
                $targets[$k] = [$v];
            }
        }
        $occDate = $out['occurrence_date'] ?? $out['occurrence']['occurrence_date'] ?? $in['occurrence_date'] ?? null;
        if ($isEvent && is_string($occDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $occDate)) {
            $targets['occurrence_date'] = [$occDate];
        }
        try {
            $this->pdo->prepare('INSERT INTO mcp_audit (user_id, client_id, tool, target_ids, status) VALUES (?, ?, ?, ?, ?)')
                ->execute([$this->userId, $this->clientId, $tool, $targets ? json_encode($targets) : null, isset($out['error']) ? 'FAILED' : 'DONE']);
        } catch (Throwable $e) {
            LogService::error('MCP : échec journal mcp_audit', ['tool' => $tool, 'error' => $e->getMessage()]);
        }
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
