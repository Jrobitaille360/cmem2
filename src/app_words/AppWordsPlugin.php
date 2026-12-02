<?php

namespace AppWords;

use AppWords\Routing\AppWordsRouteHandler;
use Core\AbstractPlugin;
use Core\PluginManager;

/**
 * Plugin app_words — listes de mots validés partagées par application (directive XMGame #600).
 */
class AppWordsPlugin extends AbstractPlugin
{
    public function initialize(): void
    {
        PluginManager::getInstance()->registerPluginRoutes('app_words', $this->getRouteHandlers());
    }

    public function getRouteHandlers(): array
    {
        return [
            'apps' => function ($authService) {
                return new AppWordsRouteHandler($authService);
            }
        ];
    }

    public function getInfo(): array
    {
        return [
            'name'        => 'AppWords',
            'version'     => '1.0.0',
            'description' => 'Listes de mots validés partagées par application',
            'status'      => 'active'
        ];
    }

    public function deactivate(): void
    {
        if (defined('LOG_ENABLED') && LOG_ENABLED) {
            $this->safeLog('info', 'Plugin AppWords désactivé');
        }
    }

    public function getDependencies(): array
    {
        return [
            'cmem2_core' => '>=2.29.0'
        ];
    }
}
