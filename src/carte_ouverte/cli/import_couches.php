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
 *   php src/carte_ouverte/cli/import_couches.php --vague=/chemin/vers/vague
 *     (vague régionale : municipalites.json + un dossier <code>/ par municipalité,
 *      chaque municipalité importée comme --municipalite ; un échec n'arrête pas les
 *      suivantes, sortie 1 s'il y en a — directive #635)
 *   php src/carte_ouverte/cli/import_couches.php --limites --dir=/chemin/vers/limites [--telecharger-meq]
 *     (limites administratives, tout le Québec : couches.json + regions, mrc, municipalites
 *      .geojson (copies carte_ouverte, code + nom) et cs_fra/cs_ang/cs_sta_sda.geojson (MEQ) ;
 *      chaque découpage présent est remplacé en entier, tout ou rien — directive #652.
 *      --telecharger-meq rafraîchit d'abord les 3 fichiers MEQ et leur provenance : mise à
 *      jour mensuelle des territoires scolaires)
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

$opts = getopt('', ['municipalite:', 'dir:', 'supprimer:', 'services', 'vague:', 'limites', 'telecharger-meq']);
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

    // Le plus gros GeoJSON d'une vague (42,8 Mo) occupe ~440 Mo une fois décodé (#635).
    if (ini_get('memory_limit') !== '-1' && (int) ini_get('memory_limit') < 1536) {
        ini_set('memory_limit', '1536M');
    }

    if (isset($opts['vague'])) {
        $vague = rtrim((string) $opts['vague'], '/\\');
        $liste = json_decode((string) @file_get_contents("{$vague}/municipalites.json"), true);
        if (!is_array($liste) || $liste === []) {
            fwrite(STDERR, "Usage : --vague=<dossier> (municipalites.json absent ou invalide)\n");
            exit(2);
        }
        $t0 = microtime(true);
        $n = count($liste);
        $echecs = [];
        $say("Vague {$vague} : {$n} municipalité(s)");
        foreach (array_values($liste) as $i => $m) {
            $code = (string) ($m['code'] ?? '');
            $nom  = (string) ($m['nom'] ?? '');
            $rang = sprintf('[%d/%d] %s %s', $i + 1, $n, $code, $nom);
            if (function_exists('memory_reset_peak_usage')) {
                memory_reset_peak_usage();
            }
            $t1 = microtime(true);
            try {
                if (!CarteImportService::codeValide($code)) {
                    throw new InvalidArgumentException("code de municipalité invalide : « {$code} »");
                }
                if (!is_dir("{$vague}/{$code}")) {
                    throw new RuntimeException("dossier {$vague}/{$code} absent");
                }
                $say($rang);
                $service->importer($code, "{$vague}/{$code}");
                $say(sprintf('  %s : %.1f s, mémoire max %d Mo', $code, microtime(true) - $t1, memory_get_peak_usage(true) / 1048576));
            } catch (Throwable $e) {
                $echecs[] = $code;
                fwrite(STDERR, "{$rang} : ÉCHEC — {$e->getMessage()}\n");
            }
            gc_collect_cycles();
        }
        $say(sprintf('Vague terminée en %.1f s : %d importée(s), %d échec(s)%s',
            microtime(true) - $t0, $n - count($echecs), count($echecs), $echecs ? ' (' . implode(', ', $echecs) . ')' : ''));
        exit($echecs ? 1 : 0);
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

    if (isset($opts['limites'])) {
        if ($dir === '' || !is_dir($dir)) {
            fwrite(STDERR, "Usage : --limites --dir=<dossier> [--telecharger-meq]\n");
            exit(2);
        }
        $t0 = microtime(true);
        if (isset($opts['telecharger-meq'])) {
            $say("Téléchargement des territoires scolaires (MEQ) dans {$dir}");
            $service->telechargerMeq($dir);
        }
        $say("Import des limites administratives (tout le Québec) depuis {$dir}");
        $service->importerLimites($dir);
        $say(sprintf('Terminé en %.1f s, mémoire max %d Mo', microtime(true) - $t0, memory_get_peak_usage(true) / 1048576));
        exit(0);
    }

    $code = (string) ($opts['municipalite'] ?? '');
    if (!CarteImportService::codeValide($code) || $dir === '' || !is_dir($dir)) {
        fwrite(STDERR, "Usage : --municipalite=<code> --dir=<dossier>  |  --supprimer=<code>  |  --services --dir=<dossier>  |  --vague=<dossier>  |  --limites --dir=<dossier> [--telecharger-meq]\n");
        exit(2);
    }

    $t0 = microtime(true);
    $say("Import de la municipalité {$code} depuis {$dir}");
    $service->importer($code, $dir);
    $say(sprintf('Terminé en %.1f s, mémoire max %d Mo', microtime(true) - $t0, memory_get_peak_usage(true) / 1048576));
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Erreur : ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
