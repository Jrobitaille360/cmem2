<?php

namespace ICS\Utils;

/**
 * Compteurs de suivi des tâches (calendar_todos), partagés par /calendars/{id}/todos et /projets/*.
 *
 * - estimated_minutes / actual_minutes : temps prévu / réel en minutes (directive pomodoro #810).
 * - estimated_pomodoros / completed_pomodoros : DÉPRÉCIÉS (#774) — toujours acceptés et
 *   restitués ; retrait futur = BREAKING, version à annoncer.
 *
 * Tenus par le client : toujours en clair (même avec enc_alg) ; aucune logique serveur
 * sur percent_complete.
 */
final class TaskCounters
{
    /** Colonne DB => [clé snake_case, clé camelCase, valeur max] acceptées en entrée. */
    public const FIELDS = [
        'estimated_pomodoros' => ['estimated_pomodoros', 'estimatedPomodoros', self::MAX_POMODOROS],
        'completed_pomodoros' => ['completed_pomodoros', 'completedPomodoros', self::MAX_POMODOROS],
        'estimated_minutes'   => ['estimated_minutes', 'estimatedMinutes', self::MAX_MINUTES],
        'actual_minutes'      => ['actual_minutes', 'actualMinutes', self::MAX_MINUTES],
    ];

    /** Borne de SMALLINT UNSIGNED. */
    public const MAX_POMODOROS = 65535;

    /** Borne de MEDIUMINT UNSIGNED. */
    public const MAX_MINUTES = 16777215;

    /** Valide une valeur : null ou entier 0..max. */
    public static function isValid($v, int $max): bool
    {
        return $v === null || (is_int($v) && $v >= 0 && $v <= $max);
    }

    /**
     * Extrait les compteurs présents dans l'entrée (snake_case ou camelCase).
     * Clé absente = champ omis (inchangé) ; null explicite = remise à null.
     *
     * @param array $input corps de la requête
     * @param bool  $acceptCamel accepter aussi les clés camelCase
     * @return array{values: array<string,?int>, errors: array<string,string>}
     *         values indexé par colonne DB, uniquement les champs présents
     */
    public static function extract(array $input, bool $acceptCamel = false): array
    {
        $values = [];
        $errors = [];
        foreach (self::FIELDS as $col => [$snake, $camel, $max]) {
            $keys = $acceptCamel ? [$camel, $snake] : [$snake];
            foreach ($keys as $key) {
                if (!array_key_exists($key, $input)) {
                    continue;
                }
                $v = $input[$key];
                if (self::isValid($v, $max)) {
                    $values[$col] = $v;
                } else {
                    $errors[$key] = "Le champ {$key} doit être un entier entre 0 et {$max} ou null";
                }
                break;
            }
        }
        return ['values' => $values, 'errors' => $errors];
    }

    /** Cast DB → int|null pour la sortie. */
    public static function toOutput($v): ?int
    {
        return $v === null ? null : (int) $v;
    }
}
