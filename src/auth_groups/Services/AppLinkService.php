<?php

namespace AuthGroups\Services;

/**
 * Lien compte ↔ application (directive #557).
 *
 * Le lien est une ligne de user_app_setup : created_at = date de liaison,
 * deleted_at NULL = lien actif, last_seen_at = dernière connexion à l'application.
 */
class AppLinkService
{
    /**
     * Crée ou réactive le lien et pose last_seen_at. Appelé après une connexion réussie.
     * Un app_id absent ou inconnu est ignoré (journalisé) : la connexion n'échoue jamais pour ça.
     */
    public static function touchFromRequest(int $userId, array $input): void
    {
        $appId = AppRegistry::fromRequest($input);
        if ($appId === null) {
            return;
        }
        if (!AppRegistry::isKnown($appId)) {
            LogService::warning('app_id inconnu ignoré à la connexion', ['user_id' => $userId, 'app_id' => $appId]);
            return;
        }
        try {
            self::touch($userId, $appId);
        } catch (\Throwable $e) {
            LogService::error('Lien compte ↔ application non enregistré', [
                'user_id' => $userId,
                'app_id'  => $appId,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    public static function touch(int $userId, string $appId): void
    {
        $pdo  = \Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO user_app_setup (user_id, app_id, json_data, last_seen_at)
             VALUES (?, ?, NULL, NOW())
             ON DUPLICATE KEY UPDATE deleted_at = NULL, last_seen_at = NOW()'
        );
        $stmt->execute([$userId, $appId]);
    }

    /**
     * Délie une application (DELETE /users/me/apps/{app_id}, décision B de #560) :
     * supprime physiquement le lien et les données à portée de cette application,
     * ne supprime JAMAIS le compte. Les modules transverses (calendriers, projets,
     * contacts, groupes) et les clés e2e (qui protègent ces données) sont conservés.
     *
     * @return array{unlinked:string, items_deleted:int, deleted:array<string,int>, last_link:bool, account_deleted:false}|null
     *         null si rien n'est lié ni rattaché à cette application.
     */
    public static function unlink(int $userId, string $appId): ?array
    {
        $pdo = \Database::getInstance()->getConnection();

        // Tables à portée d'application : table => colonne propriétaire
        $scoped = [
            'items'              => 'owner_user_id',
            'user_app_setup'     => 'user_id',
            'app_user_settings'  => 'user_id',
            'android_devices'    => 'user_id',
            'web_devices'        => 'user_id',
            'push_subscriptions' => 'owner_id',
        ];

        $pdo->beginTransaction();
        try {
            $link = $pdo->prepare('SELECT COUNT(*) FROM user_app_setup WHERE user_id = ? AND app_id = ? AND deleted_at IS NULL');
            $link->execute([$userId, $appId]);
            $linked = (int) $link->fetchColumn() > 0;

            $deleted = [];
            foreach ($scoped as $table => $ownerCol) {
                $st = $pdo->prepare("DELETE FROM `{$table}` WHERE `{$ownerCol}` = ? AND app_id = ?");
                $st->execute([$userId, $appId]);
                $deleted[$table] = $st->rowCount();
            }

            // Rien de lié ni de rattaché : aucun effet (les DELETE n'ont rien touché)
            $dataDeleted = array_sum($deleted) - $deleted['user_app_setup'];
            if (!$linked && $dataDeleted === 0) {
                $pdo->rollBack();
                return null;
            }

            $left = $pdo->prepare('SELECT COUNT(*) FROM user_app_setup WHERE user_id = ? AND deleted_at IS NULL');
            $left->execute([$userId]);
            $lastLink = (int) $left->fetchColumn() === 0;

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        LogService::info('Application déliée', ['user_id' => $userId, 'app_id' => $appId, 'deleted' => $deleted, 'last_link' => $lastLink]);

        return [
            'unlinked'        => $appId,
            'items_deleted'   => $deleted['items'],
            'deleted'         => $deleted,
            'last_link'       => $lastLink,
            'account_deleted' => false,
        ];
    }

    /** Liens actifs : [{app_id, linked_at, last_seen_at}], du plus ancien au plus récent. */
    public static function listForUser(int $userId): array
    {
        $pdo  = \Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'SELECT app_id, created_at AS linked_at, last_seen_at
               FROM user_app_setup
              WHERE user_id = ? AND deleted_at IS NULL
              ORDER BY created_at, id'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
