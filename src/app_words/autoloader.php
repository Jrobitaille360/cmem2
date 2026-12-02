<?php
/**
 * Autoloader pour le plugin AppWords
 * Module: app_words — listes de mots validés partagées par application
 */

spl_autoload_register(function ($className) {
    if (strpos($className, 'Core\\') !== 0) {
        return;
    }
    $classFile = __DIR__ . '/../Core/' . str_replace('\\', '/', substr($className, 5)) . '.php';
    if (file_exists($classFile)) {
        require_once $classFile;
    }
});

spl_autoload_register(function ($className) {
    $prefix = 'AppWords\\';
    if (strpos($className, $prefix) !== 0) {
        return;
    }
    $classFile = __DIR__ . '/' . str_replace('\\', '/', substr($className, strlen($prefix))) . '.php';
    if (file_exists($classFile)) {
        require_once $classFile;
    }
});
