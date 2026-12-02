<?php
/**
 * Autoloader pour le plugin CarteOuverte
 * Module: carte_ouverte — couches de données ouvertes, fiche « terrain »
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
    $prefix = 'CarteOuverte\\';
    if (strpos($className, $prefix) !== 0) {
        return;
    }
    $classFile = __DIR__ . '/' . str_replace('\\', '/', substr($className, strlen($prefix))) . '.php';
    if (file_exists($classFile)) {
        require_once $classFile;
    }
});
