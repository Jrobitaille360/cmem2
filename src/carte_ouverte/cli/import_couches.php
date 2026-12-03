<?php
/**
 * Import des couches carte_ouverte d'une municipalité (directive carte_ouverte #595).
 *
 * Usage :
 *   php src/carte_ouverte/cli/import_couches.php --municipalite=64015 --dir=/chemin/vers/donnees
 *   php src/carte_ouverte/cli/import_couches.php --supprimer=64015
 *   php src/carte_ouverte/cli/import_couches.php --services --dir=/chemin/vers/donnees
 *     (écoles, santé, épiceries pour tout le Québec : couches.json + services_*.geojson,
 *      chaque couche présente est remplacée en entier — directive #613)
 *
 * Ré-exécutable : la municipalité est remplacée en entier (transaction).
 * Les fichiers arrivent par SFTP, hors dépôt ; aucun traitement géo lourd ici
 * (GeoJSON déjà en WGS84, découpés et simplifiés chez le requérant).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 3);
require_once $root . '/vendor/autoload.php';
require_once $root . '/src/auth_groups/loader.php';
require_once dirname(__DIR__) . '/autoloader.php';

use CarteOuverte\Services\CarteImportService;

$opts = getopt('', ['municipalite:', 'dir:', 'supprimer:', 'services']);
$say  = function (string $l): void {
    fwrite(STDOUT, $l . PHP_EOL);
};

try {
    $service = new CarteImportService(\Database::getInstance()->getConnection(), $say);

    if (isset($opts['supprimer'])) {
        $code = (string) $opts['supprimer'];
        if (!CarteImportService::codeValide($code)) {
            throw new InvalidArgumentException("Code de municipalité invalide : {$code}");
        }
        $service->supprimer($code);
        exit(0);
    }

    $dir = (string) ($opts['dir'] ?? '');

    if (isset($opts['services'])) {
        if ($dir === '' || !is_dir($dir)) {
            fwrite(STDERR, "Usage : --services --dir=<dossier>\n");
            exit(2);
        }
        $t0 = microtime(true);
        $say("Import des services (tout le Québec) depuis {$dir}");
        $service->importerServices($dir);
        $say(sprintf('Terminé en %.1f s', microtime(true) - $t0));
        exit(0);
    }

    $code = (string) ($opts['municipalite'] ?? '');
    if (!CarteImportService::codeValide($code) || $dir === '' || !is_dir($dir)) {
        fwrite(STDERR, "Usage : --municipalite=<code> --dir=<dossier>  |  --supprimer=<code>  |  --services --dir=<dossier>\n");
        exit(2);
    }

    $t0 = microtime(true);
    $say("Import de la municipalité {$code} depuis {$dir}");
    $service->importer($code, $dir);
    $say(sprintf('Terminé en %.1f s', microtime(true) - $t0));
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Erreur : ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
