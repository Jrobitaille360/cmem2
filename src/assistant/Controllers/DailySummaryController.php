<?php

namespace Assistant\Controllers;

use Assistant\Models\DailySummaryStore;
use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Utils\Response;

/**
 * Résumé quotidien par courriel (API-09, task #259, directive cmem_web #589) — garde module
 * assistant appliquée en amont par AssistantRouteHandler.
 *
 *   GET /assistant/daily-summary   { enabled, send_time "HH:MM" } ; défaut si jamais réglé
 *   PUT /assistant/daily-summary   { enabled?: bool, send_time?: "HH:MM" } ; champ absent = conservé
 *
 * send_time : heure locale du compte (users.timezone, repli habituel), à la minute.
 * L'envoi est fait par le cron des rappels (src/notifications/send_reminders.php).
 */
class DailySummaryController
{
    private DailySummaryStore $store;

    public function __construct()
    {
        $this->store = new DailySummaryStore();
    }

    public function get(int $userId): void
    {
        Response::success('Résumé quotidien', DailySummaryStore::format($this->store->find($userId)));
    }

    public function put(int $userId): void
    {
        $in      = Response::getRequestParams();
        $current = DailySummaryStore::format($this->store->find($userId));
        $errors  = [];

        if (array_key_exists('enabled', $in) && !is_bool($in['enabled'])) {
            $errors['enabled'] = 'Booléen attendu (true ou false)';
        }
        if (array_key_exists('send_time', $in)
            && (!is_string($in['send_time']) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $in['send_time']))) {
            $errors['send_time'] = 'Heure attendue au format HH:MM (00:00 à 23:59)';
        }
        if ($errors) {
            LoggingMiddleware::logExit(422);
            Response::error('Données invalides', $errors, 422);
            return;
        }

        $enabled  = array_key_exists('enabled', $in) ? $in['enabled'] : $current['enabled'];
        $sendTime = array_key_exists('send_time', $in) ? $in['send_time'] : $current['send_time'];
        $this->store->save($userId, $enabled, $sendTime);

        Response::success('Résumé quotidien enregistré', DailySummaryStore::format($this->store->find($userId)));
    }
}
