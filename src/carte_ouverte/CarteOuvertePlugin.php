<?php

namespace CarteOuverte;

use Core\AbstractPlugin;
use Core\PluginManager;
use CarteOuverte\Routing\CarteRouteHandler;

/**
 * Plugin carte_ouverte — routes publiques /carte/* (directive carte_ouverte #595).
 */
class CarteOuvertePlugin extends AbstractPlugin
{
    public function initialize(): void
    {
        PluginManager::getInstance()->registerPluginRoutes('carte_ouverte', $this->getRouteHandlers());
    }

    public function getRouteHandlers(): array
    {
        return [
            'carte' => function ($authService) {
                return new CarteRouteHandler($authService);
            }
        ];
    }

    public function getInfo(): array
    {
        return [
            'name'        => 'CarteOuverte',
            'version'     => '1.0.0',
            'description' => 'Carte ouverte — couches de données ouvertes, fiche « terrain »',
            'status'      => 'active'
        ];
    }

    public function deactivate(): void
    {
        if (defined('LOG_ENABLED') && LOG_ENABLED) {
            $this->safeLog('info', 'Plugin CarteOuverte désactivé');
        }
    }

    public function getDependencies(): array
    {
        return [
            'cmem2_core' => '>=2.29.0'
        ];
    }
}
