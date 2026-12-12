<?php

namespace AuthGroups\Services;

/**
 * Export des données d'un compte (Loi 25, droit d'accès) — GET /users/me/export.
 * Directive #557, phase P6 (#567).
 *
 * Export complet : profil + toutes les données rattachées au compte.
 * Export par application : profil + le périmètre de cette application, le même que
 * celui que supprime le délier (DELETE /users/me/apps/{app_id}).
 *
 * Aucun secret : profil par liste blanche de colonnes, et pour toutes les sections
 * suppression des colonnes dont le nom évoque un secret (SECRET_COLUMN).
 */
class UserExportService
{
    public const EXPORT_VERSION = 1;

    /** Colonnes jamais exportées, quelle que soit la table. */
    private const SECRET_COLUMN = '/(password|token|secret|_hash$|^hash$|p256dh|^auth$|wrapped|verifier|salt|api_key|^endpoint$|file_path)/i';

    private const PROFILE_COLUMNS = [
        'id', 'name', 'email', 'role', 'profile_image', 'bio', 'phone', 'date_of_birth', 'location',
        'timezone', 'timezone_mode', 'email_verified', 'access_status', 'last_login', 'created_at', 'updated_at',
    ];

    /** Sections à portée d'application : section => [table, colonne propriétaire]. */
    private const APP_SECTIONS = [
        'app_setups'         => ['user_app_setup', 'user_id'],
        'app_user_settings'  => ['app_user_settings', 'user_id'],
        'items'              => ['items', 'owner_user_id'],
        'android_devices'    => ['android_devices', 'user_id'],
        'web_devices'        => ['web_devices', 'user_id'],
        'push_subscriptions' => ['push_subscriptions', 'owner_id'],
    ];

    /** Sections transverses (export complet seulement). */
    private const ACCOUNT_SECTIONS = [
        'module_grants'         => ['user_module_grants', 'user_id'],
        'calendars'             => ['calendars', 'user_id'],
        'calendar_events'       => ['calendar_events', 'user_id'],
        'calendar_todos'        => ['calendar_todos', 'user_id'],
        'calendar_journals'     => ['calendar_journals', 'user_id'],
        'projects'              => ['projects', 'user_id'],
        'contacts'              => ['contacts', 'user_id'],
        'interactions'          => ['interaction', 'user_id'],
        'opportunites'          => ['opportunite', 'user_id'],
        'links'                 => ['links', 'owner_id'],
        'notification_defaults' => ['notification_defaults', 'owner_id'],
        'reminder_log'          => ['reminder_log', 'owner_id'],
        'groups'                => ['groups', 'owner_id'],
        'group_memberships'     => ['group_members', 'user_id'],
        'files'                 => ['files', 'uploaded_by'],
        'tags'                  => ['tags', 'tag_owner'],
        'quizzes'               => ['quiz_quizzes', 'user_id'],
        'jsq_paquets'           => ['jsq_paquets', 'owner_id'],
        'jsq_cartes_journal'    => ['jsq_cartes_journal', 'user_id'],
        'booking_pages'         => ['booking_pages', 'owner_id'],
        'tenant_modules'        => ['tenant_modules', 'owner_id'],
        'ai_usage'              => ['ai_usage', 'user_id'],
        'pomo_sessions'         => ['pomo_sessions', 'user_id'],
        'pomo_tasks'            => ['pomo_tasks', 'user_id'],
        'pomo_settings'         => ['pomo_settings', 'user_id'],
        'pomo_support_requests' => ['pomo_support_requests', 'user_id'],
        'support_requests'      => ['support_requests', 'user_id'],
        'oauth_tokens'          => ['oauth_tokens', 'user_id'],
        'mcp_audit'             => ['mcp_audit', 'user_id'],
    ];

    public static function build(int $userId, ?string $appId = null): array
    {
        $pdo     = \Database::getInstance()->getConnection();
        $columns = self::columnsByTable($pdo);

        $cols = array_values(array_intersect(self::PROFILE_COLUMNS, $columns['users'] ?? []));
        $st   = $pdo->prepare('SELECT `' . implode('`, `', $cols) . '` FROM users WHERE id = ?');
        $st->execute([$userId]);
        $profile = $st->fetch(\PDO::FETCH_ASSOC) ?: null;

        $apps = AppLinkService::listForUser($userId);
        if ($appId !== null) {
            $apps = array_values(array_filter($apps, fn($a) => $a['app_id'] === $appId));
        }
        $sections = ['apps' => $apps];

        foreach (self::APP_SECTIONS as $name => [$table, $owner]) {
            $sections[$name] = self::rows($pdo, $columns, $table, $owner, $userId, $appId);
        }

        if ($appId === null) {
            $e2e = [];
            if (isset($columns['user_e2e_keys'])) {
                $st = $pdo->prepare('SELECT app_id, kdf, kdf_iterations, created_at, updated_at FROM user_e2e_keys WHERE owner_id = ? ORDER BY app_id');
                $st->execute([$userId]);
                $e2e = $st->fetchAll(\PDO::FETCH_ASSOC);
            }
            $sections['e2e_keys'] = $e2e;
            foreach (self::ACCOUNT_SECTIONS as $name => [$table, $owner]) {
                $sections[$name] = self::rows($pdo, $columns, $table, $owner, $userId, null);
            }
        }

        foreach (['items' => ['categories', 'json_item'], 'app_setups' => ['json_data']] as $name => $jsonCols) {
            foreach ($sections[$name] as &$row) {
                foreach ($jsonCols as $c) {
                    if (isset($row[$c]) && is_string($row[$c])) {
                        $decoded = json_decode($row[$c], true);
                        $row[$c] = json_last_error() === JSON_ERROR_NONE ? $decoded : $row[$c];
                    }
                }
            }
            unset($row);
        }

        return [
            'export_version' => self::EXPORT_VERSION,
            'generated_at'   => date('c'),
            'app_id'         => $appId,
            'profile'        => $profile,
            'sections'       => $sections,
        ];
    }

    private static function rows(\PDO $pdo, array $columns, string $table, string $owner, int $userId, ?string $appId): array
    {
        $tableCols = $columns[$table] ?? null;
        if ($tableCols === null || !in_array($owner, $tableCols, true)) {
            return [];
        }
        $keep = array_values(array_filter($tableCols, fn($c) => !preg_match(self::SECRET_COLUMN, $c)));
        if (!$keep) {
            return [];
        }
        $sql    = 'SELECT `' . implode('`, `', $keep) . "` FROM `{$table}` WHERE `{$owner}` = ?";
        $params = [$userId];
        if ($appId !== null) {
            if (!in_array('app_id', $tableCols, true)) {
                return [];
            }
            $sql     .= ' AND app_id = ?';
            $params[] = $appId;
        }
        if (in_array('id', $tableCols, true)) {
            $sql .= ' ORDER BY id';
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string,string[]> table => colonnes (ordre de la table) */
    private static function columnsByTable(\PDO $pdo): array
    {
        $out = [];
        $st  = $pdo->query(
            'SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION'
        );
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as [$t, $c]) {
            $out[$t][] = $c;
        }
        return $out;
    }
}
