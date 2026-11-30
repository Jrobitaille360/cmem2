<?php

namespace AuthGroups\Services;

/**
 * Rattrapage des liens compte ↔ application pour les comptes antérieurs au lien
 * (directive #557, phase P5 #566). Déduit les applications utilisées de chaque compte
 * actif à partir des données présentes, puis crée les liens manquants dans user_app_setup.
 *
 * Règles (inventaire prod P0 #561) :
 *  - tables portant app_id → cette application ;
 *  - items catégorie « progression » → xmgame (et items.app_id renseigné) ;
 *  - calendriers, projets, modules accordés → cmemweb ; tables jsq_* → jesaisquand ;
 *  - liens explicites fournis par fichier (--links) pour ce qui ne laisse aucune trace.
 * Seuls les app_id de AppRegistry sont retenus. Jamais de suppression ; un lien
 * soft-deleted (supprimé par l'usager) n'est pas réactivé. Idempotent.
 */
class AppLinkBackfillService
{
    /** [table, colonne propriétaire, app_id fixe ou null = colonne app_id] */
    private const SOURCES = [
        ['android_devices',       'user_id',       null],
        ['web_devices',           'user_id',       null],
        ['app_user_settings',     'user_id',       null],
        ['user_e2e_keys',         'owner_id',      null],
        ['tenant_modules',        'owner_id',      null],
        ['booking_pages',         'owner_id',      null],
        ['push_subscriptions',    'owner_id',      null],
        ['contacts',              'user_id',       null],
        ['interaction',           'user_id',       null],
        ['opportunite',           'user_id',       null],
        ['links',                 'owner_id',      null],
        ['notification_defaults', 'owner_id',      null],
        ['reminder_log',          'owner_id',      null],
        ['items',                 'owner_user_id', null],
        ['calendars',             'user_id',       'cmemweb'],
        ['projects',              'user_id',       'cmemweb'],
        ['user_module_grants',    'user_id',       'cmemweb'],
        ['jsq_paquets',           'owner_id',      'jesaisquand'],
        ['jsq_cartes_journal',    'user_id',       'jesaisquand'],
    ];

    /** Catégorie d'item → application (items.app_id NULL renseigné à l'application). */
    private const ITEM_CATEGORY_APPS = [
        'progression' => 'xmgame',
    ];

    /**
     * @param int[]|null              $onlyUsers  null = tous les comptes actifs
     * @param array<int,string[]>     $explicit   user_id => [app_id…] (liens confirmés hors données)
     */
    public static function run(\PDO $pdo, bool $apply, ?array $onlyUsers = null, array $explicit = []): array
    {
        $users = self::activeUsers($pdo, $onlyUsers);
        $report = [
            'mode'           => $apply ? 'apply' : 'dry-run',
            'users'          => [],
            'unknown_app_ids' => [],
            'totals'         => ['users' => count($users), 'links_created' => 0, 'items_tagged' => 0, 'users_without_link' => 0],
        ];
        if (!$users) {
            return $report;
        }

        $detected = array_fill_keys($users, []);   // user_id => [app_id => [sources]]
        $unknown  = [];
        $tables   = self::existingTables($pdo);
        $in       = implode(',', array_fill(0, count($users), '?'));

        foreach (self::SOURCES as [$table, $ownerCol, $fixedApp]) {
            if (!isset($tables[$table])) {
                continue;
            }
            $appExpr = $fixedApp === null ? '`app_id`' : $pdo->quote($fixedApp);
            $where   = $fixedApp === null ? ' AND `app_id` IS NOT NULL' : '';
            $st = $pdo->prepare("SELECT DISTINCT `{$ownerCol}` AS u, {$appExpr} AS a FROM `{$table}` WHERE `{$ownerCol}` IN ({$in}){$where}");
            $st->execute($users);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                self::add($detected, $unknown, (int) $r['u'], (string) $r['a'], $table);
            }
        }

        $itemsToTag = [];
        foreach (self::ITEM_CATEGORY_APPS as $category => $appId) {
            $st = $pdo->prepare(
                "SELECT id, owner_user_id FROM items
                  WHERE owner_user_id IN ({$in}) AND app_id IS NULL AND deleted_at IS NULL
                    AND JSON_CONTAINS(categories, JSON_QUOTE(?))"
            );
            $st->execute(array_merge($users, [$category]));
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                self::add($detected, $unknown, (int) $r['owner_user_id'], $appId, "items:{$category}");
                $itemsToTag[$appId][] = (int) $r['id'];
            }
        }

        foreach ($explicit as $userId => $apps) {
            if (!isset($detected[(int) $userId])) {
                continue; // compte inactif ou hors filtre --user
            }
            foreach ((array) $apps as $appId) {
                self::add($detected, $unknown, (int) $userId, strtolower(trim((string) $appId)), 'explicit');
            }
        }

        $existing = [];
        $st = $pdo->prepare("SELECT user_id, app_id, deleted_at FROM user_app_setup WHERE user_id IN ({$in})");
        $st->execute($users);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $existing[(int) $r['user_id']][$r['app_id']] = $r['deleted_at'] === null ? 'active' : 'soft_deleted';
        }

        if ($apply) {
            $pdo->beginTransaction();
        }
        try {
            $insert = $pdo->prepare(
                'INSERT INTO user_app_setup (user_id, app_id, json_data, last_seen_at) VALUES (?, ?, NULL, NULL)
                 ON DUPLICATE KEY UPDATE id = id'
            );
            foreach ($detected as $userId => $apps) {
                ksort($apps);
                $u = ['user_id' => $userId, 'apps' => [], 'links_created' => [], 'links_existing' => [], 'links_soft_deleted_skipped' => []];
                foreach ($apps as $appId => $sources) {
                    $u['apps'][$appId] = array_values(array_unique($sources));
                    $state = $existing[$userId][$appId] ?? null;
                    if ($state === 'active') {
                        $u['links_existing'][] = $appId;
                    } elseif ($state === 'soft_deleted') {
                        $u['links_soft_deleted_skipped'][] = $appId;
                    } else {
                        if ($apply) {
                            $insert->execute([$userId, $appId]);
                        }
                        $u['links_created'][] = $appId;
                    }
                }
                $report['totals']['links_created'] += count($u['links_created']);
                if (!$u['links_created'] && !$u['links_existing']) {
                    $report['totals']['users_without_link']++;
                }
                $report['users'][] = $u;
            }

            foreach ($itemsToTag as $appId => $ids) {
                $ids = array_values(array_unique($ids));
                if ($apply) {
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $up = $pdo->prepare("UPDATE items SET app_id = ? WHERE id IN ({$ph}) AND app_id IS NULL");
                    $up->execute(array_merge([$appId], $ids));
                    $report['totals']['items_tagged'] += $up->rowCount();
                } else {
                    $report['totals']['items_tagged'] += count($ids);
                }
            }

            if ($apply) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($apply && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        ksort($unknown);
        $report['unknown_app_ids'] = $unknown;
        return $report;
    }

    private static function add(array &$detected, array &$unknown, int $userId, string $appId, string $source): void
    {
        if (!isset($detected[$userId]) || $appId === '') {
            return;
        }
        if (!AppRegistry::isKnown($appId)) {
            $unknown[$appId] = ($unknown[$appId] ?? 0) + 1;
            return;
        }
        $detected[$userId][$appId][] = $source;
    }

    /** @return int[] */
    private static function activeUsers(\PDO $pdo, ?array $onlyUsers): array
    {
        if ($onlyUsers !== null) {
            $onlyUsers = array_values(array_filter(array_map('intval', $onlyUsers)));
            if (!$onlyUsers) {
                return [];
            }
            $in = implode(',', array_fill(0, count($onlyUsers), '?'));
            $st = $pdo->prepare("SELECT id FROM users WHERE deleted_at IS NULL AND id IN ({$in}) ORDER BY id");
            $st->execute($onlyUsers);
        } else {
            $st = $pdo->query('SELECT id FROM users WHERE deleted_at IS NULL ORDER BY id');
        }
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Tables (et colonnes app_id) présentes : les plugins désactivés n'ont pas leurs tables. */
    private static function existingTables(\PDO $pdo): array
    {
        $tables = array_flip($pdo->query(
            'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_COLUMN));
        // Une table source « app_id » sans colonne app_id est ignorée
        $withApp = array_flip($pdo->query(
            "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'app_id'"
        )->fetchAll(\PDO::FETCH_COLUMN));
        foreach (self::SOURCES as [$table, , $fixedApp]) {
            if ($fixedApp === null && !isset($withApp[$table])) {
                unset($tables[$table]);
            }
        }
        return $tables;
    }
}
