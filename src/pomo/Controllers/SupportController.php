<?php

namespace Pomo\Controllers;

use AuthGroups\Controllers\SupportController as CoreSupportController;

/**
 * SupportController — POST /pomo/support (Ph1B, directive pomodoro #690).
 *
 * DÉPRÉCIÉ (directive pomodoro #743) : alias de POST /support avec app_id forcé à
 * « pomodoro ». Même contrat { email, message, infos } → 201 { reference_id } ;
 * stockage dans support_requests, limite 5 / heure / compte partagée avec /support.
 * Retiré une fois la PWA Pomodoro basculée sur /support.
 */
class SupportController
{
    public function submit(array $user): void
    {
        (new CoreSupportController())->submit($user, 'pomodoro');
    }
}
