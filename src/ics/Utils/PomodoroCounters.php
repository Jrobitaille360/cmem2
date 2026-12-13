<?php

namespace ICS\Utils;

/**
 * Compteurs Pomodoro des tâches (calendar_todos.estimated_pomodoros / completed_pomodoros).
 * Directive pomodoro #774 — partagé par /calendars/{id}/todos et /projets/*.
 *
 * Toujours en clair (même avec enc_alg) ; aucune logique serveur sur percent_complete.
 */
final class PomodoroCounters
{
    /** Colonne DB => [clé snake_case, clé camelCase] acceptées en entrée. */
    public const FIELDS = [
        'estimated_pomodoros' => ['estimated_pomodoros', 'estimatedPomodoros'],
        'completed_pomodoros' => ['completed_pomodoros', 'completedPomodoros'],
    ];

    /** Borne de SMALLINT UNSIGNED. */
    public const MAX = 65535;

    /**
     * Extrait les compteurs présents dans l'entrée (snake_case ou camelCase).
     * Clé absente = champ omis (inchangé) ; null explicite = remise à null.
     *
     * @param array $input corps de la requête
     * @param bool  $acceptCamel accepter aussi estimatedPomodoros / completedPomodoros
     * @return array{values: array<string,?int>, errors: array<string,string>}
     *         values indexé par colonne DB, uniquement les champs présents
     */
    public static function extract(array $input, bool $acceptCamel = false): array
    {
        $values = [];
        $errors = [];
        foreach (self::FIELDS as $col => [$snake, $camel]) {
            $keys = $acceptCamel ? [$camel, $snake] : [$snake];
            foreach ($keys as $key) {
                if (!array_key_exists($key, $input)) {
                    continue;
                }
                $v = $input[$key];
                if ($v === null) {
                    $values[$col] = null;
                } elseif (is_int($v) && $v >= 0 && $v <= self::MAX) {
                    $values[$col] = $v;
                } else {
                    $errors[$key] = "Le champ {$key} doit être un entier entre 0 et " . self::MAX . ' ou null';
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
