<?php

namespace AppWords\Controllers;

use AppWords\Models\AppWordStore;
use AppWords\Services\WiktionaryVerifier;
use AppWords\Services\WordNormalizer;
use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Services\DeviceTokenService;
use AuthGroups\Services\RateLimitService;
use AuthGroups\Utils\DateHelper;
use AuthGroups\Utils\Response;

/**
 * Listes de mots validés partagées par application — directive XMGame #600.
 *
 *   GET    /apps/{app}/words?lang=                    public, ETag / 304
 *   POST   /apps/{app}/words                          public (invités), revérifié sur Wiktionary
 *   GET    /apps/{app}/admin/words?lang=              admin : lignes avec auteur et dates
 *   DELETE /apps/{app}/admin/words/{lang}/{word}      admin : retrait (bloqué) ; ?purge=1 efface
 */
class AppWordsController
{
    /** Applications dotées d'une liste, et leurs langues. */
    public const APPS = [
        'xmgame' => ['fr', 'en'],
    ];

    /** Nouvelles vérifications (mot absent de la liste) par appareil + IP, par heure. */
    public const RATE_DEVICE_PER_HOUR = 20;
    /** Toutes vérifications confondues par IP, par heure (rotation de device_id). */
    public const RATE_IP_PER_HOUR = 100;

    private AppWordStore $store;

    public function __construct(?AppWordStore $store = null)
    {
        $this->store = $store ?? new AppWordStore();
    }

    public static function knownApp(string $appId): bool
    {
        return isset(self::APPS[$appId]);
    }

    private function langOrFail(string $appId, $lang): string
    {
        $lang = is_string($lang) ? strtolower(trim($lang)) : '';
        if (!in_array($lang, self::APPS[$appId], true)) {
            Response::error('Langue invalide (' . implode(', ', self::APPS[$appId]) . ').', ['error' => 'INVALID_LANG', 'lang' => $lang], 422);
        }
        return $lang;
    }

    /** GET /apps/{app}/words?lang= */
    public function list(string $appId): void
    {
        $lang = $this->langOrFail($appId, $_GET['lang'] ?? null);
        $list = $this->store->listActive($appId, $lang);
        $etag = '"' . sha1($lang . '|' . implode(',', $list['words'])) . '"';

        header('ETag: ' . $etag);
        header('Cache-Control: public, no-cache');
        header('Access-Control-Expose-Headers: ETag');

        if (self::etagMatches($_SERVER['HTTP_IF_NONE_MATCH'] ?? '', $etag)) {
            LoggingMiddleware::logExit(304);
            http_response_code(304);
            exit;
        }

        Response::success('OK', [
            'lang'       => $lang,
            'words'      => $list['words'],
            'updated_at' => DateHelper::toIso8601Utc($list['updated_at']),
        ]);
    }

    public static function etagMatches(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            $c = trim($candidate);
            if ($c === '*' || preg_replace('/^W\//', '', $c) === $etag) {
                return true;
            }
        }
        return false;
    }

    /** POST /apps/{app}/words  { lang, word, device_id? } */
    public function add(string $appId, ?array $user): void
    {
        $input = Response::getRequestParams();
        $lang  = $this->langOrFail($appId, $input['lang'] ?? null);

        $word = WordNormalizer::normalize(is_string($input['word'] ?? null) ? $input['word'] : '');
        if (!WordNormalizer::isValid($word)) {
            Response::error('Mot invalide : 5 à 7 lettres A-Z.', ['error' => 'INVALID_WORD'], 422);
        }

        $deviceId = trim((string) ($input['device_id'] ?? ''));
        if ($deviceId !== '' && !DeviceTokenService::isValidDeviceId($deviceId)) {
            Response::error('Données invalides', ['device_id' => 'device_id doit être un UUID valide (format 8-4-4-4-12).'], 422);
        }
        $deviceId = $deviceId === '' ? null : strtolower($deviceId);
        $userId   = isset($user['user_id']) ? (int) $user['user_id'] : null;

        $existing = $this->store->find($appId, $lang, $word);
        if ($existing !== null) {
            if ($existing['removed_at'] !== null) {
                Response::error('Mot retiré de la liste par un administrateur.', ['error' => 'WORD_REMOVED'], 422);
            }
            Response::success('Mot déjà présent', ['lang' => $lang, 'word' => $word]);
        }

        // Limite de débit : seules les vérifications Wiktionary comptent.
        $deviceKey = $deviceId ?? 'anonyme';
        if (!RateLimitService::check($deviceKey, 'appwords_device', self::RATE_DEVICE_PER_HOUR, 60)
            || !RateLimitService::check('*', 'appwords_ip', self::RATE_IP_PER_HOUR, 60)) {
            header('Retry-After: 3600');
            Response::error('Trop d\'ajouts, réessayez plus tard.', ['error' => 'RATE_LIMITED'], 429);
        }
        RateLimitService::record($deviceKey, 'appwords_device');
        RateLimitService::record('*', 'appwords_ip');

        $verdict = (new WiktionaryVerifier())->verify($lang, $word);
        if ($verdict === WiktionaryVerifier::UNAVAILABLE) {
            header('Retry-After: 60');
            Response::error('Wiktionary est indisponible, réessayez plus tard.', ['error' => 'DICTIONARY_UNAVAILABLE'], 503);
        }
        if ($verdict === WiktionaryVerifier::NOT_FOUND) {
            Response::error('Mot introuvable dans le Wiktionary (' . $lang . ').', ['error' => 'WORD_NOT_FOUND'], 422);
        }

        $created = $this->store->insert($appId, $lang, $word, $deviceId, $userId);
        Response::success($created ? 'Mot ajouté' : 'Mot déjà présent', ['lang' => $lang, 'word' => $word], $created ? 201 : 200);
    }

    /** GET /apps/{app}/admin/words?lang= */
    public function adminList(string $appId): void
    {
        $lang = $this->langOrFail($appId, $_GET['lang'] ?? null);
        $rows = array_map(static function (array $r): array {
            return [
                'word'               => $r['word'],
                'added_by_device_id' => $r['added_by_device_id'],
                'added_by_user_id'   => $r['added_by_user_id'] !== null ? (int) $r['added_by_user_id'] : null,
                'created_at'         => DateHelper::toIso8601Utc($r['created_at']),
                'removed_at'         => DateHelper::toIso8601Utc($r['removed_at']),
                'removed_by_user_id' => $r['removed_by_user_id'] !== null ? (int) $r['removed_by_user_id'] : null,
            ];
        }, $this->store->listAll($appId, $lang));

        Response::success('OK', ['lang' => $lang, 'words' => $rows]);
    }

    /** DELETE /apps/{app}/admin/words/{lang}/{word}[?purge=1] */
    public function adminDelete(string $appId, string $lang, string $word, array $admin): void
    {
        $lang = $this->langOrFail($appId, $lang);
        $word = WordNormalizer::normalize(rawurldecode($word));
        $row  = WordNormalizer::isValid($word) ? $this->store->find($appId, $lang, $word) : null;
        if ($row === null) {
            Response::error('Mot introuvable dans la liste.', ['error' => 'WORD_NOT_IN_LIST'], 404);
        }

        $purge = in_array(strtolower((string) ($_GET['purge'] ?? '')), ['1', 'true'], true);
        if ($purge) {
            $this->store->purge((int) $row['id']);
            Response::success('Mot effacé', ['lang' => $lang, 'word' => $word, 'purged' => true]);
        }

        $this->store->block((int) $row['id'], (int) $admin['user_id']);
        Response::success('Mot retiré', ['lang' => $lang, 'word' => $word, 'purged' => false]);
    }
}
