<?php

namespace AppWords\Services;

use AuthGroups\Services\LogService;

/**
 * Vérifie sur Wiktionary qu'un mot existe dans une langue (méthode du client Wondloop,
 * src/games/motdujour/dictionary.ts) :
 *
 *  1. opensearch → titres entièrement en minuscules (pas de nom propre), d'un seul mot,
 *     dont la forme normalisée égale le mot proposé (ECOLE → « école ») ;
 *  2. query prop=categories → accepté si un candidat porte une des catégories de la langue.
 *
 * Wiktionary injoignable, en 429 / 5xx ou réponse illisible → UNAVAILABLE (→ 503).
 */
class WiktionaryVerifier
{
    public const VALID       = 'valid';
    public const NOT_FOUND   = 'not_found';
    public const UNAVAILABLE = 'unavailable';

    private const TIMEOUT_SECONDS = 5;

    public const CATEGORIES = [
        'fr' => [
            'Catégorie:Lemmes en français',
            'Catégorie:Formes de verbes en français',
            'Catégorie:Formes de noms communs en français',
            'Catégorie:Formes d’adjectifs en français',
        ],
        'en' => [
            'Category:English lemmas',
            'Category:English non-lemma forms',
        ],
    ];

    /** $word : forme normalisée (A-Z). */
    public function verify(string $lang, string $word): string
    {
        $base = "https://{$lang}.wiktionary.org/w/api.php";

        [$code, $body] = $this->get($base . '?' . http_build_query([
            'action'    => 'opensearch',
            'search'    => strtolower($word),
            'limit'     => 50,
            'namespace' => 0,
            'format'    => 'json',
        ]));
        $candidates = self::candidatesFromOpensearch($word, $code, $body);
        if ($candidates === null) {
            LogService::warning('app_words : Wiktionary opensearch indisponible', ['lang' => $lang, 'http' => $code]);
            return self::UNAVAILABLE;
        }
        if ($candidates === []) {
            return self::NOT_FOUND;
        }

        [$code, $body] = $this->get($base . '?' . http_build_query([
            'action'        => 'query',
            'prop'          => 'categories',
            'titles'        => implode('|', $candidates),
            'clcategories'  => implode('|', self::CATEGORIES[$lang]),
            'cllimit'       => 'max',
            'format'        => 'json',
            'formatversion' => 2,
        ]));
        $accepted = self::acceptedFromCategories($code, $body);
        if ($accepted === null) {
            LogService::warning('app_words : Wiktionary query indisponible', ['lang' => $lang, 'http' => $code]);
            return self::UNAVAILABLE;
        }
        return $accepted ? self::VALID : self::NOT_FOUND;
    }

    /** Titres candidats ; null = réponse inexploitable (indisponible). */
    public static function candidatesFromOpensearch(string $word, int $httpCode, string $body): ?array
    {
        if ($httpCode !== 200) {
            return null;
        }
        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json[1]) || !is_array($json[1])) {
            return null;
        }
        $out = [];
        foreach ($json[1] as $title) {
            if (!is_string($title)
                || mb_strtolower($title, 'UTF-8') !== $title
                || preg_match('/^\p{L}+$/u', $title) !== 1
                || WordNormalizer::normalize($title) !== $word
                || in_array($title, $out, true)) {
                continue;
            }
            $out[] = $title;
        }
        return $out;
    }

    /** true = un candidat a une catégorie retenue ; false = aucune ; null = indisponible. */
    public static function acceptedFromCategories(int $httpCode, string $body): ?bool
    {
        if ($httpCode !== 200) {
            return null;
        }
        $json  = json_decode($body, true);
        $pages = is_array($json) ? ($json['query']['pages'] ?? null) : null;
        if (!is_array($pages)) {
            return null;
        }
        foreach ($pages as $page) {
            if (is_array($page) && !empty($page['categories'])) {
                return true;
            }
        }
        return false;
    }

    /** GET ; [0, ''] si la connexion échoue. */
    protected function get(string $url): array
    {
        $version = defined('APP_VERSION') ? APP_VERSION : 'dev';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 2,
            CURLOPT_USERAGENT      => "cmem2-API/{$version} (https://cmem2.journauxdebord.com; app_words word list)",
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, is_string($body) ? $body : ''];
    }
}
