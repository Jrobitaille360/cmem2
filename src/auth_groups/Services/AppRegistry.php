<?php

namespace AuthGroups\Services;

/**
 * Liste officielle des applications clientes (directive #557, décision #560).
 *
 * Source de vérité versionnée des app_id acceptés par le lien compte ↔ application
 * (connexion, GET/DELETE /users/me/apps, items.app_id, export). Ajouter une
 * application ici quand son client commence à envoyer un app_id.
 */
final class AppRegistry
{
    public const APP_IDS = [
        'cmemweb',
        'puzzle',
        'xmgame',
        'jesaisquand',
        'carteouverte',
        'kestyon',
        'pomodoro',
    ];

    public static function isKnown(?string $appId): bool
    {
        return $appId !== null && in_array($appId, self::APP_IDS, true);
    }

    /**
     * app_id de la requête : champ app_id (corps ou query) prioritaire, sinon en-tête X-App-Id.
     * Renvoie la valeur brute normalisée (trim + minuscules), connue ou non ; null si absente.
     */
    public static function fromRequest(array $input): ?string
    {
        $raw = $input['app_id'] ?? ($_SERVER['HTTP_X_APP_ID'] ?? null);
        if (!is_string($raw)) {
            return null;
        }
        $appId = strtolower(trim($raw));
        return $appId === '' ? null : $appId;
    }
}
