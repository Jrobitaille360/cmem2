<?php
/**
 * Ingestion des travaux routiers et des projets du PQI (directive carte_ouverte #670, phase 9).
 *
 * Usage :
 *   php src/carte_ouverte/cli/import_travaux.php --source=mtmd,quebec,saguenay   (cron horaire)
 *   php src/carte_ouverte/cli/import_travaux.php --source=montreal,laval,trois_rivieres   (cron quotidien)
 *   php src/carte_ouverte/cli/import_travaux.php --source=pqi   (cron hebdomadaire)
 *   php src/carte_ouverte/cli/import_travaux.php --toutes
 *   php src/carte_ouverte/cli/import_travaux.php --source=<id> --fichier=<chemin>   (fichier local, une source)
 *   php src/carte_ouverte/cli/import_travaux.php --surveiller   (alerte si une source a plus de 48 h ; PQI : 8 j)
 *
 * Sources : mtmd, montreal, quebec, laval, saguenay, trois_rivieres, pqi.
 * Chaque source est remplacée en entier (transaction) ; une source en échec garde ses
 * dernières données. Les chantiers terminés de toutes les sources sont purgés à chaque ingestion.
 *
 * Sortie : 0 succès ; 1 au moins une source en échec ; 2 usage ; 3 alerte de surveillance.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 3);
require_once $root . '/vendor/autoload.php';
require_once $root . '/src/auth_groups/loader.php';
require_once dirname(__DIR__) . '/autoloader.php';

use CarteOuverte\Services\CarteTravauxService;

$opts = getopt('', ['source:', 'toutes', 'fichier:', 'surveiller']);
$say  = function (string $l): void {
    fwrite(STDOUT, $l . PHP_EOL);
};
$usage = "Usage : --source=<id>[,<id>…] [--fichier=<chemin>]  |  --toutes  |  --surveiller\n"
       . 'Sources : ' . implode(', ', array_keys(CarteTravauxService::SOURCES)) . "\n";

// Laval : GeoJSON de ~42 Mo, ~300 Mo une fois décodé.
if (ini_get('memory_limit') !== '-1' && (int) ini_get('memory_limit') < 1024) {
    ini_set('memory_limit', '1024M');
}

try {
    $service = new CarteTravauxService(\Database::getInstance()->getConnection(), $say);

    if (isset($opts['surveiller'])) {
        $retard = $service->surveiller();
        foreach ($retard as $r) {
            $say(sprintf('ALERTE %s : dernière ingestion réussie %s%s', $r['source'], $r['derniere_reussite'] ?? 'jamais',
                $r['derniere_erreur'] ? " — dernière erreur : {$r['derniere_erreur']}" : ''));
        }
        if ($retard === []) {
            $say('Toutes les sources de travaux sont à jour.');
        }
        exit($retard ? 3 : 0);
    }

    $sources = isset($opts['toutes'])
        ? array_keys(CarteTravauxService::SOURCES)
        : array_values(array_filter(array_map('trim', explode(',', (string) ($opts['source'] ?? '')))));
    $inconnues = array_diff($sources, array_keys(CarteTravauxService::SOURCES));
    $fichier = isset($opts['fichier']) ? (string) $opts['fichier'] : null;
    if ($sources === [] || $inconnues !== [] || ($fichier !== null && count($sources) !== 1)) {
        fwrite(STDERR, ($inconnues ? 'Source inconnue : ' . implode(', ', $inconnues) . "\n" : '') . $usage);
        exit(2);
    }

    $echecs = [];
    foreach ($sources as $source) {
        $t0 = microtime(true);
        try {
            $service->ingerer($source, $fichier);
            $say(sprintf('  %s : %.1f s', $source, microtime(true) - $t0));
        } catch (Throwable $e) {
            $echecs[] = $source;
            fwrite(STDERR, "{$source} : ÉCHEC — {$e->getMessage()}\n");
        }
        gc_collect_cycles();
    }
    exit($echecs ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Erreur : ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
