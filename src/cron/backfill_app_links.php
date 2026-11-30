<?php

/**
 * CLI — Rattrapage des liens compte ↔ application (directive #557, phase P5 #566).
 *
 * Usage (CLI uniquement) :
 *   php src/cron/backfill_app_links.php [--apply] [--user=ID[,ID…]] [--links=fichier.json] [--json]
 *
 * Options :
 *   (défaut)     Dry-run : rapport seulement, aucune écriture
 *   --apply      Crée les liens manquants (user_app_setup) et renseigne items.app_id reconnus
 *   --user=IDs   Limite à ces comptes
 *   --links=F    Liens explicites, hors dépôt : { "1": ["cmemweb", "puzzle"], "81": [...] } (ids seulement)
 *   --json       Rapport JSON
 *
 * Idempotent, jamais de suppression, un lien supprimé par l'usager n'est pas réactivé.
 * Exécution unique ; pas une tâche cron récurrente.
 */

if (isset($_SERVER['HTTP_HOST']) || isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Accès refusé — script CLI uniquement.' . PHP_EOL);
}

define('RUNNING_AS_CRON', true);

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/vendor/autoload.php';
require_once $rootDir . '/src/auth_groups/loader.php';

use AuthGroups\Services\AppLinkBackfillService;

$args      = $argv ?? [];
$apply     = in_array('--apply', $args, true);
$asJson    = in_array('--json', $args, true);
$onlyUsers = null;
$explicit  = [];

foreach ($args as $arg) {
    if (strpos($arg, '--user=') === 0) {
        $onlyUsers = array_map('intval', explode(',', substr($arg, 7)));
    }
    if (strpos($arg, '--links=') === 0) {
        $file = substr($arg, 8);
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($data)) {
            fwrite(STDERR, "Fichier --links illisible ou JSON invalide : {$file}\n");
            exit(1);
        }
        $explicit = $data;
    }
}

$pdo    = Database::getInstance()->getConnection();
$report = AppLinkBackfillService::run($pdo, $apply, $onlyUsers, $explicit);
$report['database'] = $pdo->query('SELECT DATABASE()')->fetchColumn();

if ($asJson) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(0);
}

echo "Rattrapage des liens compte ↔ application — {$report['mode']} — base {$report['database']}\n\n";
foreach ($report['users'] as $u) {
    $apps = [];
    foreach ($u['apps'] as $appId => $sources) {
        $apps[] = "{$appId} (" . implode(', ', $sources) . ')';
    }
    echo "user {$u['user_id']} : " . ($apps ? implode(' ; ', $apps) : 'aucune application détectée') . "\n";
    echo '   créés : ' . (implode(', ', $u['links_created']) ?: '—')
        . ' | existants : ' . (implode(', ', $u['links_existing']) ?: '—')
        . ($u['links_soft_deleted_skipped'] ? ' | supprimés par l\'usager (non réactivés) : ' . implode(', ', $u['links_soft_deleted_skipped']) : '')
        . "\n";
}
if ($report['unknown_app_ids']) {
    echo "\napp_id hors AppRegistry ignorés : " . json_encode($report['unknown_app_ids']) . "\n";
}
$t = $report['totals'];
echo "\nTotal : {$t['users']} compte(s), {$t['links_created']} lien(s) " . ($apply ? 'créé(s)' : 'à créer')
    . ", {$t['items_tagged']} item(s) " . ($apply ? 'rattaché(s)' : 'à rattacher')
    . ", {$t['users_without_link']} compte(s) sans aucun lien\n";
