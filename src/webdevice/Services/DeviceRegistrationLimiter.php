<?php

namespace WebDevice\Services;

use AuthGroups\Services\RateLimitService;

/**
 * Limite de création d'appareils anonymes par IP (POST /v2/devices/{android|web|windows}/register sans JWT, #893).
 * Un appareil s'enregistre sans preuve d'identité : sans limite, chaque appel crée une ligne
 * et ouvre un espace de sauvegarde. Ne s'applique ni à un appareil connu ni à un compte connecté.
 */
class DeviceRegistrationLimiter
{
    private const BUCKET = 'device_register';

    /** Compte la création et retourne faux si la limite horaire de l'IP est atteinte. */
    public static function allow(): bool
    {
        $max = (int) \DEVICE_REGISTER_MAX_PER_IP_HOUR;
        if ($max <= 0) {
            return true;
        }
        if (!RateLimitService::check('*', self::BUCKET, $max, 60)) {
            return false;
        }
        RateLimitService::record('*', self::BUCKET);
        return true;
    }
}
