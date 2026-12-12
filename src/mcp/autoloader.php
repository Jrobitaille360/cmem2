<?php
/**
 * Autoloader pour le plugin Mcp — serveur MCP pour Claude (plan docs/PLAN_mcp_cmemweb.md).
 */

// Autoloader pour le namespace Core (PluginInterface, AbstractPlugin, PluginManager)
spl_autoload_register(function ($className) {
    if (strpos($className, 'Core\\') !== 0) {
        return;
    }

    $classFile = __DIR__ . '/../Core/' . str_replace('\\', '/', substr($className, 5)) . '.php';
    if (file_exists($classFile)) {
        require_once $classFile;
    }
});

// Mcp\Xxx → src/mcp/Xxx.php
spl_autoload_register(function ($className) {
    if (strpos($className, 'Mcp\\') !== 0) {
        return;
    }

    $classFile = __DIR__ . '/' . str_replace('\\', '/', substr($className, 4)) . '.php';
    if (file_exists($classFile)) {
        require_once $classFile;
    }
});
