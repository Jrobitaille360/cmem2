<?php

namespace AuthGroups\Utils;

/**
 * Âge minimum des comptes — règle unique de /users/register et de la création
 * de personnage Traque.
 */
class MinimumAge
{
    public const YEARS = 16;

    /** Date de naissance AAAA-MM-JJ réelle et passée, ou null. */
    public static function parse(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        // Le format accepte « 2000-02-31 » et le reporte au mois suivant
        if (!$date || $date->format('Y-m-d') !== $value || $date > new \DateTimeImmutable('today')) {
            return null;
        }

        return $date;
    }

    public static function isReached(\DateTimeImmutable $birthdate): bool
    {
        return $birthdate <= new \DateTimeImmutable('today midnight -' . self::YEARS . ' years');
    }
}
