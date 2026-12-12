<?php

namespace Mcp;

use Core\AbstractPlugin;
use Core\PluginManager;
use Mcp\Routing\McpRouteHandler;
use Mcp\Services\McpConfig;

/**
 * Serveur MCP pour Claude — tâche racine cmem #703, plan docs/PLAN_mcp_cmemweb.md.
 * Phase 1 (#711) : POST /mcp (JSON-RPC sans état), outils en lecture.
 */
class McpPlugin extends AbstractPlugin
{
    public function initialize(): void
    {
        if (McpConfig::devJwtRequestedInProduction()) {
            $this->safeLog('error', 'MCP_DEV_ALLOW_JWT=true ignoré en production : seuls les jetons OAuth seront acceptés');
        }
        PluginManager::getInstance()->registerPluginRoutes('mcp', $this->getRouteHandlers());
    }

    public function getRouteHandlers(): array
    {
        return [
            'mcp' => function ($authService) {
                return new McpRouteHandler($authService);
            }
        ];
    }

    public function getInfo(): array
    {
        return [
            'name'        => 'Mcp',
            'version'     => '1.0.0',
            'description' => 'Serveur MCP pour Claude — agenda, tâches et projets',
            'status'      => 'active'
        ];
    }

    public function deactivate(): void
    {
        if (defined('LOG_ENABLED') && LOG_ENABLED) {
            $this->safeLog('info', 'Plugin Mcp désactivé');
        }
    }

    public function getDependencies(): array
    {
        return [
            'cmem2_core' => '>=2.22.0'
        ];
    }
}
