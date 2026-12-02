<?php

namespace Assistant\Services;

use Assistant\Controllers\AssistantController;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Résumé quotidien par courriel (API-09, task #259, directive cmem_web #589).
 * Pur gabarit : aucun appel au modèle, rien d'imputé au budget IA.
 *
 * Fenêtre : le résumé du jour local D part quand l'heure locale du compte est dans
 * [D send_time, D send_time + 60 min[ et que last_sent_on <> D. Un cron manqué est
 * rattrapé dans l'heure ; activer après la fenêtre n'envoie rien avant le lendemain.
 *
 * Contenu : tâches (calendar_todos, tâches de projet comprises) non terminées et non
 * annulées, dues le jour D (heure locale du compte), puis section « En retard » (dues
 * avant D, 20 au plus). Aucune tâche → rien. Tâche chiffrée → titre générique.
 */
class DailySummaryService
{
    public const WINDOW_MINUTES = 60;
    public const OVERDUE_MAX    = 20;
    public const TODAY_MAX      = 50;
    public const ENCRYPTED_TITLE = 'Tâche chiffrée';

    public function __construct(private PDO $db)
    {
    }

    /**
     * Comptes au résumé activé, courriels activés, non supprimés.
     * @return list<array{user_id:int,email:string,send_time:string,last_sent_on:?string}>
     */
    public function candidates(?int $onlyUser = null): array
    {
        $sql = 'SELECT s.user_id, u.email, s.send_time, s.last_sent_on
                  FROM assistant_daily_summary s
                  JOIN users u ON u.id = s.user_id
                 WHERE s.enabled = 1 AND u.deleted_at IS NULL
                   AND u.email_notifications_enabled = 1 AND u.email IS NOT NULL AND u.email <> \'\'';
        $params = [];
        if ($onlyUser !== null) {
            $sql     .= ' AND s.user_id = ?';
            $params[] = $onlyUser;
        }
        $st = $this->db->prepare($sql . ' ORDER BY s.user_id');
        $st->execute($params);
        return array_map(fn($r) => [
            'user_id'      => (int) $r['user_id'],
            'email'        => (string) $r['email'],
            'send_time'    => substr((string) $r['send_time'], 0, 5),
            'last_sent_on' => $r['last_sent_on'] !== null ? (string) $r['last_sent_on'] : null,
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Jour local (Y-m-d) dont le résumé est à envoyer maintenant, ou null.
     * La veille est examinée aussi : une fenêtre ouverte à 23:30 déborde sur minuit.
     */
    public static function dueDate(string $sendTime, ?string $lastSentOn, string $userTz, DateTimeImmutable $nowUtc): ?string
    {
        $tz  = new DateTimeZone($userTz);
        $now = $nowUtc->setTimezone($tz);
        foreach ([$now, $now->modify('-1 day')] as $day) {
            $date  = $day->format('Y-m-d');
            $start = new DateTimeImmutable("{$date} {$sendTime}:00", $tz);
            $end   = $start->modify('+' . self::WINDOW_MINUTES . ' minutes');
            if ($now >= $start && $now < $end && $lastSentOn !== $date) {
                return $date;
            }
        }
        return null;
    }

    /** Module assistant coché et activé. */
    public static function moduleActive(int $userId): bool
    {
        try {
            [$available, $enabled] = AssistantController::moduleState($userId);
            return $available && $enabled;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Tâches du jour $date et en retard, dans le fuseau du compte.
     * @return array{today: list<string>, today_total: int, overdue: list<string>, overdue_total: int}
     */
    public function collect(int $userId, string $userTz, string $date): array
    {
        // Borne large en SQL (fuseaux des tâches), tri fin en PHP sur la date locale.
        $limit = (new DateTimeImmutable($date))->modify('+2 days')->format('Y-m-d 00:00:00');
        $st = $this->db->prepare(
            "SELECT id, project_id, title, due, is_all_day, all_day, timezone, enc_alg
               FROM calendar_todos
              WHERE user_id = ? AND deleted_at IS NULL AND due IS NOT NULL
                AND status NOT IN ('COMPLETED', 'CANCELLED')
                AND due < ?
              ORDER BY due ASC, id ASC"
        );
        $st->execute([$userId, $limit]);

        $today = [];
        $late  = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $local = self::localDate($row, $userTz);
            if ($local === null || $local > $date) {
                continue;
            }
            $title = !empty($row['enc_alg']) ? self::ENCRYPTED_TITLE : trim((string) $row['title']);
            if ($title === '') {
                $title = 'Sans titre';
            }
            if ($local === $date) {
                $today[] = $title;
            } else {
                $late[] = $title;
            }
        }
        $late = array_reverse($late); // plus récentes d'abord

        return [
            'today'         => array_slice($today, 0, self::TODAY_MAX),
            'today_total'   => count($today),
            'overdue'       => array_slice($late, 0, self::OVERDUE_MAX),
            'overdue_total' => count($late),
        ];
    }

    /**
     * Date locale d'échéance, mêmes règles que ReminderScanner::scanTodos : tâche de projet
     * ou toute la journée = date naïve dans le fuseau du compte ; sinon fuseau de la tâche.
     */
    private static function localDate(array $row, string $userTz): ?string
    {
        $due       = (string) $row['due'];
        $isProject = $row['project_id'] !== null;
        $allDay    = $isProject ? ((bool) $row['all_day'] || substr($due, 11) === '00:00:00') : (bool) $row['is_all_day'];
        if ($allDay || $isProject) {
            return substr($due, 0, 10);
        }
        try {
            return (new DateTimeImmutable($due, new DateTimeZone($row['timezone'] ?: 'America/Montreal')))
                ->setTimezone(new DateTimeZone($userTz))->format('Y-m-d');
        } catch (Throwable $e) {
            return null;
        }
    }

    /** Réserve l'envoi du jour (idempotence, passages concurrents) ; ancienne valeur pour annuler. */
    public function claim(int $userId, string $date): bool
    {
        $st = $this->db->prepare(
            'UPDATE assistant_daily_summary SET last_sent_on = ?
              WHERE user_id = ? AND enabled = 1 AND (last_sent_on IS NULL OR last_sent_on <> ?)'
        );
        $st->execute([$date, $userId, $date]);
        return $st->rowCount() === 1;
    }

    /** Envoi échoué : rend la main au passage suivant (dans la fenêtre). */
    public function release(int $userId, ?string $previous): void
    {
        $this->db->prepare('UPDATE assistant_daily_summary SET last_sent_on = ? WHERE user_id = ?')
            ->execute([$previous, $userId]);
    }

    /** @return array{0: string, 1: string} [sujet, corps texte] */
    public static function compose(string $date, array $tasks): array
    {
        $subject = 'Vos tâches du ' . self::formatDateFr($date);
        $lines   = [];
        if ($tasks['today_total'] > 0) {
            $lines[] = "Aujourd'hui (" . $tasks['today_total'] . ') :';
            foreach ($tasks['today'] as $t) {
                $lines[] = '  • ' . $t;
            }
            if ($tasks['today_total'] > count($tasks['today'])) {
                $lines[] = '  + ' . ($tasks['today_total'] - count($tasks['today'])) . ' autres';
            }
        }
        if ($tasks['overdue_total'] > 0) {
            if ($lines) {
                $lines[] = '';
            }
            $lines[] = 'En retard (' . $tasks['overdue_total'] . ') :';
            foreach ($tasks['overdue'] as $t) {
                $lines[] = '  • ' . $t;
            }
            if ($tasks['overdue_total'] > count($tasks['overdue'])) {
                $lines[] = '  + ' . ($tasks['overdue_total'] - count($tasks['overdue'])) . ' autres';
            }
        }
        $lines[] = '';
        $lines[] = 'Résumé quotidien de l\'Assistant — désactivable dans les préférences du module.';
        $lines[] = '— Journaux de Bord';
        return [$subject, implode("\n", $lines)];
    }

    private static function formatDateFr(string $date): string
    {
        $mois  = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $d = new DateTimeImmutable($date);
        return $jours[(int) $d->format('w')] . ' ' . (int) $d->format('j') . ' ' . $mois[(int) $d->format('n') - 1];
    }
}
