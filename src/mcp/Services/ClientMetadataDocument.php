<?php

namespace Mcp\Services;

use Mcp\Controllers\OAuthController;

/**
 * CIMD — Client ID Metadata Document (draft-ietf-oauth-client-id-metadata-document), tâche #735.
 *
 * Le client_id est une URL https ; le serveur va chercher le document JSON à cette adresse
 * (client_id du document = l'URL). Seuls les clients publics (token_endpoint_auth_method none)
 * sont admis. Les URL de retour restent soumises à la même liste fermée que la DCR.
 *
 * Stockage : oauth_clients.client_id est un varchar(64) ; le client y est rangé sous un
 * identifiant interne déterministe cmd_ + 60 hex de SHA-256(URL), sans migration.
 *
 * SSRF : https seulement, toutes les IP résolues doivent être publiques ; la requête est
 * épinglée sur l'IP vérifiée (CURLOPT_RESOLVE), sans redirection, 5 s, 5 Ko au plus.
 */
final class ClientMetadataDocument
{
    public const MAX_BYTES = 5120;
    public const TIMEOUT_SECONDS = 5;

    public static function isMetadataUrl(string $clientId): bool
    {
        return str_starts_with($clientId, 'https://');
    }

    public static function internalId(string $url): string
    {
        return 'cmd_' . substr(hash('sha256', $url), 0, 60);
    }

    /** null si l'URL peut servir de client_id, sinon le motif du refus. */
    public static function checkUrl(string $url): ?string
    {
        if (strlen($url) > 2048) {
            return 'URL trop longue.';
        }
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || ($p['host'] ?? '') === '') {
            return 'client_id : URL https attendue.';
        }
        if (isset($p['user']) || isset($p['pass']) || isset($p['fragment']) || str_contains($url, '#')) {
            return 'client_id : identifiants et fragment interdits.';
        }
        $path = $p['path'] ?? '';
        if ($path === '' || $path === '/') {
            return 'client_id : un chemin est requis.';
        }
        foreach (explode('/', $path) as $seg) {
            if ($seg === '.' || $seg === '..') {
                return 'client_id : segments . et .. interdits.';
            }
        }
        return null;
    }

    /** IP routable publiquement (ni privée, ni réservée, ni lien local, ni CGNAT). */
    public static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $n = ip2long($ip);
            // 100.64.0.0/10 (CGNAT), absente des plages filtrées par PHP.
            return !($n >= ip2long('100.64.0.0') && $n <= ip2long('100.127.255.255'));
        }
        $lower = strtolower($ip);
        return !str_starts_with($lower, 'fc') && !str_starts_with($lower, 'fd') && !str_starts_with($lower, 'fe80');
    }

    /**
     * Corps reçu → ['client_name' => ?string, 'redirect_uris' => string[]], ou motif du refus.
     * @return array{client_name: ?string, redirect_uris: string[]}|string
     */
    public static function parse(string $url, string $body): array|string
    {
        if (strlen($body) > self::MAX_BYTES) {
            return 'Document de métadonnées trop volumineux.';
        }
        $doc = json_decode($body, true);
        if (!is_array($doc) || array_is_list($doc)) {
            return 'Document de métadonnées : objet JSON attendu.';
        }
        if (($doc['client_id'] ?? null) !== $url) {
            return 'Document de métadonnées : client_id différent de son URL.';
        }
        if (array_key_exists('client_secret', $doc) || array_key_exists('client_secret_expires_at', $doc)) {
            return 'Document de métadonnées : client_secret interdit.';
        }
        if (($doc['token_endpoint_auth_method'] ?? 'none') !== 'none') {
            return 'Document de métadonnées : seul token_endpoint_auth_method « none » est pris en charge.';
        }
        $uris = $doc['redirect_uris'] ?? null;
        if (!is_array($uris) || $uris === [] || count($uris) > 10 || !array_is_list($uris)) {
            return 'Document de métadonnées : redirect_uris, liste de 1 à 10 URL requise.';
        }
        foreach ($uris as $u) {
            if (!is_string($u) || !OAuthController::isAllowedRedirectUri($u)) {
                return 'Document de métadonnées : URL de retour non autorisée.';
            }
        }
        // Le document déclare ce que le client sait faire, pas ce qu'il exige : les types en
        // trop (ex. jwt-bearer chez Claude) sont ignorés, /oauth/token les refuse de toute façon.
        // Seul le flux réellement utilisé doit y figurer.
        if (isset($doc['grant_types']) && !in_array('authorization_code', (array) $doc['grant_types'], true)) {
            return 'Document de métadonnées : grant_type authorization_code requis.';
        }
        if (isset($doc['response_types']) && !in_array('code', (array) $doc['response_types'], true)) {
            return 'Document de métadonnées : response_type code requis.';
        }
        $name = isset($doc['client_name']) && is_string($doc['client_name']) ? mb_substr(trim($doc['client_name']), 0, 255) : null;
        return ['client_name' => $name ?: null, 'redirect_uris' => array_values(array_unique($uris))];
    }

    /**
     * Va chercher et valide le document.
     * @return array{client_name: ?string, redirect_uris: string[]}|string
     */
    public static function fetch(string $url): array|string
    {
        $err = self::checkUrl($url);
        if ($err !== null) {
            return $err;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);
        $bare = trim($host, '[]');
        if (filter_var($bare, FILTER_VALIDATE_IP)) {
            $ips = [$bare];
        } else {
            $ips = [];
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $rec) {
                $ips[] = $rec['ip'] ?? $rec['ipv6'] ?? null;
            }
            $ips = array_values(array_filter($ips));
            if ($ips === []) {
                $ips = @gethostbynamel($host) ?: [];
            }
        }
        if ($ips === []) {
            return 'Document de métadonnées : hôte introuvable.';
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return 'Document de métadonnées : adresse non publique refusée.';
            }
        }
        $pin = str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0];

        $body = '';
        $tooBig = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE        => ["{$bare}:{$port}:{$pin}"],
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'cmem2-mcp-oauth',
            CURLOPT_WRITEFUNCTION  => function ($c, $chunk) use (&$body, &$tooBig) {
                $body .= $chunk;
                if (strlen($body) > self::MAX_BYTES) {
                    $tooBig = true;
                    return 0;
                }
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno  = curl_errno($ch);
        curl_close($ch);
        if ($tooBig) {
            return 'Document de métadonnées trop volumineux.';
        }
        if ($errno !== 0 || $status !== 200) {
            return 'Document de métadonnées inaccessible.';
        }
        return self::parse($url, $body);
    }
}
