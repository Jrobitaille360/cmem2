<?php
/**
 * Configuration du module Puzzle
 * Plugin: Puzzle — Carrousel d'images, thèmes, sauvegarde en ligne, casse-têtes partagés
 */

// ============================================================================
// URL DE BASE API
// ============================================================================

if (!defined('API_BASE_URL')) {
    define('API_BASE_URL', defined('BASE_URL') ? \BASE_URL : '');
}

// ============================================================================
// CONFIGURATION FICHIERS
// ============================================================================

if (!defined('PUZZLE_UPLOAD_DIR')) {
    define('PUZZLE_UPLOAD_DIR', $_ENV['PUZZLE_UPLOAD_DIR'] ?? __DIR__ . '/../../../uploads/puzzle');
}

// ============================================================================
// CONFIGURATION APPAREIL
// ============================================================================

if (!defined('PUZZLE_DEVICE_TOKEN_DAYS')) {
    define('PUZZLE_DEVICE_TOKEN_DAYS', (int) ($_ENV['PUZZLE_DEVICE_TOKEN_DAYS'] ?? 365));
}

// ============================================================================
// CONFIGURATION CASSE-TÊTES PARTAGÉS
// ============================================================================

if (!defined('PUZZLE_POLL_ACTIVE_WINDOW_SECONDS')) {
    define('PUZZLE_POLL_ACTIVE_WINDOW_SECONDS', (int) ($_ENV['PUZZLE_POLL_ACTIVE_WINDOW_SECONDS'] ?? 10));
}

if (!defined('PUZZLE_EVENT_RETENTION_HOURS')) {
    define('PUZZLE_EVENT_RETENTION_HOURS', (int) ($_ENV['PUZZLE_EVENT_RETENTION_HOURS'] ?? 24));
}

// ============================================================================
// PARTIES PAR LIEN, SANS COMPTE (#896)
// ============================================================================

foreach ([
    'PUZZLE_SHARED_MAX_PLAYERS'          => 6,    // joueurs par partie
    'PUZZLE_SHARED_MAX_GAMES_PER_DEVICE' => 10,   // parties actives par appareil
    'PUZZLE_SHARED_MAX_PIECES'           => 1000, // pièces par partie partagée
    'PUZZLE_SHARED_INVITE_HOURS'         => 48,   // validité du lien
    'PUZZLE_JOIN_MAX_FAILS_PER_IP_HOUR'  => 20,   // codes erronés par IP et par heure (0 = sans limite)
] as $puzzleKey => $puzzleDefault) {
    if (!defined($puzzleKey)) {
        define($puzzleKey, (int) ($_ENV[$puzzleKey] ?? $puzzleDefault));
    }
}

// ============================================================================
// SAUVEGARDE EN LIGNE — ouverte à tout appareil, même anonyme (#893)
// ============================================================================

/** POST /puzzle/backup par appareil, sur 1 h glissante (0 = désactivé) */
if (!defined('PUZZLE_BACKUP_MAX_PER_DEVICE_HOUR')) {
    define('PUZZLE_BACKUP_MAX_PER_DEVICE_HOUR', (int) ($_ENV['PUZZLE_BACKUP_MAX_PER_DEVICE_HOUR'] ?? 30));
}

/** Jours d'inactivité avant purge de la sauvegarde d'un appareil sans compte (0 = jamais) */
if (!defined('PUZZLE_ANON_BACKUP_PURGE_DAYS')) {
    define('PUZZLE_ANON_BACKUP_PURGE_DAYS', (int) ($_ENV['PUZZLE_ANON_BACKUP_PURGE_DAYS'] ?? 180));
}

// ============================================================================
// CONFIGURATION CASSE-TÊTES PARTAGÉS — MÉCANIQUE DE JEU
// ============================================================================

/** Tolérance snap : fraction de la largeur d'une pièce (ex. 0.15 = 15 %) */
if (!defined('PUZZLE_SNAP_TOLERANCE')) {
    define('PUZZLE_SNAP_TOLERANCE', (float) ($_ENV['PUZZLE_SNAP_TOLERANCE'] ?? 0.15));
}

/** TTL pièce tenue (secondes) avant relâchement automatique */
if (!defined('PUZZLE_HELD_TTL_SECONDS')) {
    define('PUZZLE_HELD_TTL_SECONDS', (int) ($_ENV['PUZZLE_HELD_TTL_SECONDS'] ?? 30));
}

// ============================================================================
// CONFIGURATION GOOGLE PLAY
// ============================================================================

/** Identifiant fixe du package Android pour ce déploiement du plugin Puzzle. */
if (!defined('PUZZLE_GOOGLE_PLAY_PACKAGE')) {
    define('PUZZLE_GOOGLE_PLAY_PACKAGE', 'com.journauxdebord.puzzle');
}

/**
 * Chemin vers le fichier JSON du service account Google Play.
 * Obligatoire en production — à définir dans .env.
 * Chemin relatif → résolu depuis la racine du projet.
 * Absent ou fichier inexistant → validation Google Play désactivée silencieusement.
 */
if (!defined('PUZZLE_GOOGLE_SERVICE_ACCOUNT_JSON')) {
    $sa = $_ENV['PUZZLE_GOOGLE_SERVICE_ACCOUNT_JSON'] ?? '';
    if ($sa !== '' && $sa[0] !== '/' && !(strlen($sa) > 1 && $sa[1] === ':')) {
        $sa = dirname(__DIR__, 3) . '/' . $sa;
    }
    define('PUZZLE_GOOGLE_SERVICE_ACCOUNT_JSON', $sa);
    unset($sa);
}
