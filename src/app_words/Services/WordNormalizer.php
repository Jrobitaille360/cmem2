<?php

namespace AppWords\Services;

/**
 * Forme canonique d'un mot : majuscules A-Z sans diacritiques (école → ECOLE).
 *
 * Même règle que le client Wondloop (NFD + retrait des diacritiques + majuscules), avec en
 * plus les ligatures œ → OE et æ → AE. L'extension intl n'est pas garantie : table de
 * translittération en repli.
 */
final class WordNormalizer
{
    public const PATTERN = '/^[A-Z]{5,7}$/';

    private const LIGATURES = ['œ' => 'oe', 'Œ' => 'OE', 'æ' => 'ae', 'Æ' => 'AE'];

    private const FALLBACK = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
        'Ç' => 'C', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ñ' => 'N',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y', 'Ÿ' => 'Y',
    ];

    public static function normalize(string $raw): string
    {
        $s = strtr(trim($raw), self::LIGATURES);
        if (class_exists(\Normalizer::class)) {
            $d = \Normalizer::normalize($s, \Normalizer::FORM_D);
            $s = is_string($d) ? (preg_replace('/\p{Mn}+/u', '', $d) ?? $s) : $s;
        } else {
            $s = strtr($s, self::FALLBACK);
        }
        return mb_strtoupper($s, 'UTF-8');
    }

    public static function isValid(string $normalized): bool
    {
        return preg_match(self::PATTERN, $normalized) === 1;
    }
}
