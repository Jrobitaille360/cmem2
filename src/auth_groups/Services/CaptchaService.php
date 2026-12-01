<?php

namespace AuthGroups\Services;

/**
 * Vérification côté serveur d'un jeton Cloudflare Turnstile (plan login-bot-defense,
 * phase 3). Appelée seulement quand RiskService rend un verdict « challenge » appliqué
 * (RISK_MODE=enforce) : aucun appel réseau pour les requêtes ordinaires.
 *
 * Résultats : valid | invalid | missing | unavailable.
 * « unavailable » (Turnstile en panne, réseau, secret absent) = échec ouvert : la
 * requête passe, un avertissement est journalisé (décision du 2026-11-28).
 *
 * Simulation (dev seulement, CAPTCHA_SIMULATION) : le jeton factice émis par les
 * clés de test Cloudflare (XXXX.DUMMY.TOKEN.XXXX) est valide ; SIMULATE.UNAVAILABLE
 * simule une panne ; tout autre jeton est invalide.
 */
class CaptchaService
{
    public const VALID       = 'valid';
    public const INVALID     = 'invalid';
    public const MISSING     = 'missing';
    public const UNAVAILABLE = 'unavailable';

    public const DUMMY_TOKEN       = 'XXXX.DUMMY.TOKEN.XXXX';
    public const UNAVAILABLE_TOKEN = 'SIMULATE.UNAVAILABLE';

    private const SITEVERIFY_URL  = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    private const TIMEOUT_SECONDS = 5;

    public static function verify(?string $token, ?bool $simulation = null): string
    {
        $token = trim((string) $token);
        if ($token === '') {
            return self::MISSING;
        }

        $simulation ??= defined('CAPTCHA_SIMULATION') && CAPTCHA_SIMULATION;
        if ($simulation) {
            return match ($token) {
                self::DUMMY_TOKEN       => self::VALID,
                self::UNAVAILABLE_TOKEN => self::UNAVAILABLE,
                default                 => self::INVALID,
            };
        }

        return self::verifyWithSecret($token, defined('TURNSTILE_SECRET') ? (string) TURNSTILE_SECRET : '');
    }

    /** Appel siteverify ; secret absent = non configuré = indisponible (aucun appel). */
    public static function verifyWithSecret(string $token, string $secret): string
    {
        if ($secret === '') {
            LogService::warning('CAPTCHA : TURNSTILE_SECRET absent, défi non vérifiable (échec ouvert)');
            return self::UNAVAILABLE;
        }

        $ch = curl_init(self::SITEVERIFY_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'secret'   => $secret,
                'response' => $token,
                'remoteip' => RateLimitService::getClientIp(),
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return self::parseSiteverify($code, is_string($body) ? $body : '');
    }

    /** Interprète la réponse siteverify (fonction pure, testable). */
    public static function parseSiteverify(int $httpCode, string $body): string
    {
        if ($httpCode !== 200) {
            return self::UNAVAILABLE;
        }
        $json = json_decode($body, true);
        if (!is_array($json) || !array_key_exists('success', $json)) {
            return self::UNAVAILABLE;
        }
        if ($json['success'] === true) {
            return self::VALID;
        }
        if (in_array('internal-error', (array) ($json['error-codes'] ?? []), true)) {
            return self::UNAVAILABLE;
        }
        return self::INVALID;
    }

    public static function siteKey(): string
    {
        return defined('TURNSTILE_SITE_KEY') ? (string) TURNSTILE_SITE_KEY : '';
    }
}
