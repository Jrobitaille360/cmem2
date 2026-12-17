<?php

namespace AuthGroups\Utils;

class DateHelper
{
    /**
     * Reformate un datetime MySQL ('Y-m-d H:i:s') en ISO 8601 UTC ('Y-m-d\TH:i:s\Z').
     * La session DB tourne en UTC (DB_TIMEZONE=+00:00) : simple reformatage, pas de
     * conversion de fuseau nécessaire.
     */
    public static function toIso8601Utc(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        return str_replace(' ', 'T', $mysqlDatetime) . 'Z';
    }

    /**
     * Même instant, en ISO 8601 dans le fuseau de l'application ('2026-12-17T14:25:02-05:00').
     * strtotime() seul lirait l'heure de la base comme une heure locale.
     */
    public static function toIso8601Local(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        return date('c', strtotime($mysqlDatetime . ' ' . ($_ENV['DB_TIMEZONE'] ?? '+00:00')));
    }
}
