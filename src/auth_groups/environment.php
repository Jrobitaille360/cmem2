<?php
/**
 * Configuration de l'environnement partagée
 * Module: shared - configuration commune à tous les modules
 */

// Charger les fichiers .env modulaires s'ils existent
$envFiles = [
    __DIR__ . '/../../.env',                     // Infrastructure obligatoire (à la racine du projet)
    ];

foreach ($envFiles as $envFile) {
    if (file_exists($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '#') === 0) continue;
            
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $name = trim($parts[0]);
                $value = trim($parts[1]);
                $_ENV[$name] = $value;
            }
        }
    }
}

// Fallback : charger .env unique s'il existe (compatibilité)
if (file_exists(__DIR__ . '/../../../.env')) {
    $lines = file(__DIR__ . '/../../../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0) continue;
        
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            // Ne pas écraser si déjà défini par les .env modulaires
            if (!isset($_ENV[$name])) {
                $_ENV[$name] = $value;
            }
        }
    }
}

// Configuration de l'environnement
define('APP_ENV', $_ENV['APP_ENV'] ?? 'development');
define('APP_DEBUG', filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN));
define('APP_URL', $_ENV['APP_URL'] ?? 'http://localhost');
define('APP_NAME', $_ENV['APP_NAME'] ?? 'Collective Memories API');
define('APP_VERSION', $_ENV['APP_VERSION'] ?? '2.4.0');

define('BASE_URL',  $_ENV['BASE_URL']  ?? (APP_ENV === 'production' ? 'https://cmem1.journauxdebord.com' : 'http://localhost'));
define('BASE_PATH', $_ENV['BASE_PATH'] ?? '/cmem2_API');

// Charger les configurations de plugins en attente maintenant que BASE_URL est définie
if (isset($GLOBALS['pending_config_loads'])) {
    foreach ($GLOBALS['pending_config_loads'] as $pluginName => $configFiles) {
        foreach ($configFiles as $configFile) {
            if (file_exists($configFile)) {
                require_once $configFile;
                
                \AuthGroups\Services\LogService::debug("Configuration plugin chargée: {$pluginName} - " . basename($configFile));
            }
        }
    }
    
    // Nettoyer les configurations en attente
    unset($GLOBALS['pending_config_loads']);
}

// Configuration CORS - Variables d'environnement
$allowedOrigins = $_ENV['ALLOWED_ORIGINS'] ?? 'https://cmem1.journauxdebord.com,http://localhost:3000,http://localhost:8080,http://127.0.0.1:3000';
define('ALLOWED_ORIGINS', explode(',', $allowedOrigins));
define('ALLOWED_METHODS', explode(',', $_ENV['ALLOWED_METHODS'] ?? 'GET,POST,PUT,PATCH,DELETE,OPTIONS'));
// X-App-Id (lien compte ↔ application, #557) et If-None-Match (revalidation ETag,
// /apps/{app}/words #600) font partie du contrat : toujours autorisés, quel que soit
// ALLOWED_HEADERS dans .env (évite une dérive entre .env dev et prod).
define('ALLOWED_HEADERS', array_values(array_unique(array_merge(
    array_map('trim', explode(',', $_ENV['ALLOWED_HEADERS'] ?? 'Content-Type,Authorization,X-Requested-With,If-Unmodified-Since')),
    ['X-App-Id', 'If-None-Match']
))));

// Configuration du timezone
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'America/Montreal');

// Configuration des uploads généraux
define('UPLOAD_DIR', __DIR__ . '/../../' . ($_ENV['UPLOAD_DIR'] ?? 'uploads/'));
if (!defined('TMP_ASSETS_DIR')) define('TMP_ASSETS_DIR', __DIR__ . '/../../' . ($_ENV['TMP_ASSETS_DIR'] ?? 'tmp_assets/'));

// Configuration de sécurité
define('ENABLE_RATE_LIMITING', filter_var($_ENV['ENABLE_RATE_LIMITING'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('MAX_REQUESTS_PER_MINUTE', (int)($_ENV['MAX_REQUESTS_PER_MINUTE'] ?? 60));
define('ENABLE_REQUEST_LOGGING', filter_var($_ENV['ENABLE_REQUEST_LOGGING'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration de la maintenance
define('MAINTENANCE_MODE', filter_var($_ENV['MAINTENANCE_MODE'] ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('MAINTENANCE_MESSAGE', $_ENV['MAINTENANCE_MESSAGE'] ?? 'Application en maintenance. Veuillez réessayer plus tard.');

// Configuration des uploads spécifiques
define('MAX_IMAGE_SIZE', (int)($_ENV['MAX_IMAGE_SIZE'] ?? 10485760)); // 10MB par défaut
define('MAX_VIDEO_SIZE', (int)($_ENV['MAX_VIDEO_SIZE'] ?? 52428800)); // 50MB par défaut
define('MAX_AUDIO_SIZE', (int)($_ENV['MAX_AUDIO_SIZE'] ?? 20971520)); // 20MB par défaut
define('MAX_DOCUMENT_SIZE', (int)($_ENV['MAX_DOCUMENT_SIZE'] ?? 10485760)); // 10MB par défaut
define('MAX_EXECUTABLE_SIZE', (int)($_ENV['MAX_EXECUTABLE_SIZE'] ?? 209715200)); // 200MB par défaut
// Plafond dur de POST /files, aligné sur upload_max_filesize / post_max_size (user.ini)
define('FILES_MAX_UPLOAD_MB', (int)($_ENV['FILES_MAX_UPLOAD_MB'] ?? 100));

// Types de fichiers autorisés
define('ALLOWED_IMAGE_TYPES', explode(',', $_ENV['ALLOWED_IMAGE_TYPES'] ?? 'image/jpeg,image/png,image/gif'));
define('ALLOWED_VIDEO_TYPES', explode(',', $_ENV['ALLOWED_VIDEO_TYPES'] ?? 'video/mp4,video/webm'));
define('ALLOWED_DOCUMENT_TYPES', explode(',', $_ENV['ALLOWED_DOCUMENT_TYPES'] ?? 'application/pdf'));
define('ALLOWED_AUDIO_TYPES', explode(',', $_ENV['ALLOWED_AUDIO_TYPES'] ?? 'audio/mpeg,audio/wav'));

define('ALLOWED_FILE_TYPES', array_merge(
    ALLOWED_IMAGE_TYPES,
    ALLOWED_VIDEO_TYPES,
    ALLOWED_DOCUMENT_TYPES,
    ALLOWED_AUDIO_TYPES
));

// Configuration des erreurs
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Création du dossier uploads s'il n'existe pas
if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
    mkdir(UPLOAD_DIR . 'temp/', 0755, true);
}

// Création du dossier tmp_assets s'il n'existe pas
if (!file_exists(TMP_ASSETS_DIR)) {
    mkdir(TMP_ASSETS_DIR, 0755, true);
    mkdir(TMP_ASSETS_DIR . 'downloads/', 0755, true);
}



// Configuration des logs
define('LOG_ENABLED', filter_var($_ENV['LOG_ENABLED'] ?? true, FILTER_VALIDATE_BOOLEAN));
define('LOG_LEVEL', $_ENV['LOG_LEVEL'] ?? 'debug');
// LOG_DIR accepte un chemin relatif à la racine du projet ou un chemin absolu
$logDirEnv = $_ENV['LOG_DIR'] ?? 'logs/';
$logDirIsAbsolute = preg_match('#^(/|[A-Za-z]:[\\\\/])#', $logDirEnv) === 1;
define('LOG_DIR', rtrim($logDirIsAbsolute ? $logDirEnv : __DIR__ . '/../../' . $logDirEnv, '/\\') . '/');
unset($logDirEnv, $logDirIsAbsolute);
define('LOG_MAX_FILE_SIZE', (int)($_ENV['LOG_MAX_FILE_SIZE'] ?? 10485760)); // 10MB par défaut
define('LOG_ARCHIVE_AFTER_DAYS', (int)($_ENV['LOG_ARCHIVE_AFTER_DAYS'] ?? 7));
define('LOG_DELETE_AFTER_WEEKS', (int)($_ENV['LOG_DELETE_AFTER_WEEKS'] ?? 12));
define('LOG_TIMEZONE', $_ENV['LOG_TIMEZONE'] ?? 'America/Toronto');

// Configuration des niveaux de log
define('LOG_LEVELS', [
    'emergency' => 0,
    'alert'     => 1,
    'critical'  => 2,
    'error'     => 3,
    'warning'   => 4,
    'notice'    => 5,
    'info'      => 6,
    'debug'     => 7
]);

// Configuration des fichiers de log par module
define('LOG_FILES', [
    'auth_groups' => 'auth_groups.log',
    'shared' => 'shared.log',
    'api' => 'api.log',
    'database' => 'database.log',
    'errors' => 'errors.log',
    'security' => 'security.log'
]);

// Configuration de rotation des logs
define('LOG_ROTATION_ENABLED', filter_var($_ENV['LOG_ROTATION_ENABLED'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('LOG_ROTATION_MAX_FILES', (int)($_ENV['LOG_ROTATION_MAX_FILES'] ?? 10));
define('LOG_COMPRESS_ROTATED', filter_var($_ENV['LOG_COMPRESS_ROTATED'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration des logs de performance
define('LOG_PERFORMANCE', filter_var($_ENV['LOG_PERFORMANCE'] ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('LOG_SLOW_QUERIES', filter_var($_ENV['LOG_SLOW_QUERIES'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('SLOW_QUERY_THRESHOLD', (float)($_ENV['SLOW_QUERY_THRESHOLD'] ?? 1.0)); // secondes

// Configuration des logs de sécurité
define('LOG_SECURITY_EVENTS', filter_var($_ENV['LOG_SECURITY_EVENTS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('LOG_FAILED_LOGINS', filter_var($_ENV['LOG_FAILED_LOGINS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('LOG_SUSPICIOUS_ACTIVITY', filter_var($_ENV['LOG_SUSPICIOUS_ACTIVITY'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration d'envoi des logs critiques
define('EMAIL_SIMULATION',    filter_var($_ENV['EMAIL_SIMULATION']    ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('EMAIL_CRITICAL_LOGS', filter_var($_ENV['EMAIL_CRITICAL_LOGS'] ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('CRITICAL_LOG_EMAIL', $_ENV['CRITICAL_LOG_EMAIL'] ?? '');
define('LOG_EMAIL_THRESHOLD', $_ENV['LOG_EMAIL_THRESHOLD'] ?? 'error');

// Création du dossier logs s'il n'existe pas
if (LOG_ENABLED && !file_exists(LOG_DIR)) {
    mkdir(LOG_DIR, 0755, true);
}

    
  /**
 * Configuration de l'authentification et des groupes
 * Module: auth_groups
 */

// Configuration de l'authentification
define('AUTH_AUTO_LOGOUT_BEFORE_LOGIN', filter_var($_ENV['AUTH_AUTO_LOGOUT_BEFORE_LOGIN'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('AUTH_AUTO_LOGOUT_LOG_LEVEL', $_ENV['AUTH_AUTO_LOGOUT_LOG_LEVEL'] ?? 'info');
define('AUTH_AUTO_LOGOUT_ALL_TOKENS', filter_var($_ENV['AUTH_AUTO_LOGOUT_ALL_TOKENS'] ?? 'false', FILTER_VALIDATE_BOOLEAN));

// Configuration des tokens de validation
define('VALID_TOKEN_EXPIRATION', (int)($_ENV['VALID_TOKEN_EXPIRATION'] ?? 3600)); // 1 heure par défaut
define('VALID_TOKEN_CLEANUP_INTERVAL', (int)($_ENV['VALID_TOKEN_CLEANUP_INTERVAL'] ?? 1800)); // 30 minutes

// Configuration de l'administration secrète
define('SECRET_ADMIN_ENDPOINT', $_ENV['SECRET_ADMIN_ENDPOINT'] ?? 'super_secret_admin_endpoint_change_this_in_production');
define('ADMIN_SECRET_KEY', $_ENV['ADMIN_SECRET_KEY'] ?? 'ultra_secret_admin_token_change_this_immediately_in_production');

// Configuration de l'administration
define('ADMIN_SESSION_TIMEOUT', (int)($_ENV['ADMIN_SESSION_TIMEOUT'] ?? 1800)); // 30 minutes par défaut
define('ADMIN_MAX_FAILED_ATTEMPTS', (int)($_ENV['ADMIN_MAX_FAILED_ATTEMPTS'] ?? 3));
define('ADMIN_LOCKOUT_DURATION', (int)($_ENV['ADMIN_LOCKOUT_DURATION'] ?? 900)); // 15 minutes
define('ADMIN_REQUIRE_IP_WHITELIST', filter_var($_ENV['ADMIN_REQUIRE_IP_WHITELIST'] ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('ADMIN_ALLOWED_IPS', $_ENV['ADMIN_ALLOWED_IPS'] ?? '127.0.0.1,::1');

// Logs d'administration
define('LOG_ADMIN_ACCESS', filter_var($_ENV['LOG_ADMIN_ACCESS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('LOG_ADMIN_ACTIONS', filter_var($_ENV['LOG_ADMIN_ACTIONS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('ADMIN_LOG_RETENTION_DAYS', (int)($_ENV['ADMIN_LOG_RETENTION_DAYS'] ?? 90));

// Sécurité renforcée pour l'admin
define('ADMIN_REQUIRE_2FA', filter_var($_ENV['ADMIN_REQUIRE_2FA'] ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('ADMIN_SESSION_REGENERATE_ID', filter_var($_ENV['ADMIN_SESSION_REGENERATE_ID'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('ADMIN_CSRF_PROTECTION', filter_var($_ENV['ADMIN_CSRF_PROTECTION'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration des invitations de groupes
define('GROUP_INVITATION_EXPIRATION', (int)($_ENV['GROUP_INVITATION_EXPIRATION'] ?? 604800)); // 7 jours par défaut
define('MAX_GROUP_MEMBERS', (int)($_ENV['MAX_GROUP_MEMBERS'] ?? 50));
define('MAX_GROUPS_PER_USER', (int)($_ENV['MAX_GROUPS_PER_USER'] ?? 10));

// Configuration des utilisateurs
define('MAX_USERNAME_LENGTH', (int)($_ENV['MAX_USERNAME_LENGTH'] ?? 50));
define('MIN_PASSWORD_LENGTH', (int)($_ENV['MIN_PASSWORD_LENGTH'] ?? 8));
define('REQUIRE_EMAIL_VERIFICATION', filter_var($_ENV['REQUIRE_EMAIL_VERIFICATION'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration des sessions utilisateur
define('MAX_CONCURRENT_SESSIONS', (int)($_ENV['MAX_CONCURRENT_SESSIONS'] ?? 5));
define('SESSION_TIMEOUT', (int)($_ENV['SESSION_TIMEOUT'] ?? 3600)); // 1 heure par défaut

// ============================================
// RATE LIMITING — Authentification
// ============================================
define('RATE_LIMIT_AUTH_MAX_ATTEMPTS',   (int)($_ENV['RATE_LIMIT_AUTH_MAX_ATTEMPTS']   ?? 5));
define('RATE_LIMIT_AUTH_WINDOW_MINUTES', (int)($_ENV['RATE_LIMIT_AUTH_WINDOW_MINUTES'] ?? 10));

// Tri de risque avant bcrypt / avant envoi de courriel (RiskService, login-bot-defense phase 2)
define('RISK_ENABLED',         filter_var($_ENV['RISK_ENABLED'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('RISK_MODE',            in_array($_ENV['RISK_MODE'] ?? 'observe', ['observe', 'enforce'], true) ? $_ENV['RISK_MODE'] ?? 'observe' : 'observe');
define('RISK_WINDOW_MINUTES',  (int)($_ENV['RISK_WINDOW_MINUTES']  ?? 15));
define('RISK_EMAIL_CHALLENGE', (int)($_ENV['RISK_EMAIL_CHALLENGE'] ?? 10));
define('RISK_EMAIL_DROP',      (int)($_ENV['RISK_EMAIL_DROP']      ?? 50));
define('RISK_GLOBAL_PER_MIN',  (int)($_ENV['RISK_GLOBAL_PER_MIN']  ?? 100));

// Défi CAPTCHA Cloudflare Turnstile (CaptchaService, login-bot-defense phase 3) :
// vérifié seulement sur un verdict « challenge » en RISK_MODE=enforce.
// Simulation (jeton factice XXXX.DUMMY.TOKEN.XXXX) : développement seulement.
define('TURNSTILE_SECRET',   trim($_ENV['TURNSTILE_SECRET'] ?? ''));
define('TURNSTILE_SITE_KEY', trim($_ENV['TURNSTILE_SITE_KEY'] ?? ''));
define('CAPTCHA_SIMULATION', APP_ENV === 'development' && filter_var($_ENV['CAPTCHA_SIMULATION'] ?? 'false', FILTER_VALIDATE_BOOLEAN));

// Inscription (SignupGuardService, login-bot-defense phase 5) : limites sur 1 h glissante
// (0 = désactivé) et purge des comptes pending jamais vérifiés (0 = jamais).
define('SIGNUP_MAX_PER_IP_HOUR',    (int)($_ENV['SIGNUP_MAX_PER_IP_HOUR']    ?? 10));
define('SIGNUP_MAX_GLOBAL_HOUR',    (int)($_ENV['SIGNUP_MAX_GLOBAL_HOUR']    ?? 100));
define('SIGNUP_CHALLENGE_PER_IP_HOUR', (int)($_ENV['SIGNUP_CHALLENGE_PER_IP_HOUR'] ?? 3));
define('SIGNUP_CHALLENGE_GLOBAL_HOUR', (int)($_ENV['SIGNUP_CHALLENGE_GLOBAL_HOUR'] ?? 30));
define('SIGNUP_PENDING_PURGE_DAYS', (int)($_ENV['SIGNUP_PENDING_PURGE_DAYS'] ?? 7));

// Nouveaux appareils anonymes (POST /v2/devices/*/register sans JWT) par IP, sur 1 h glissante (0 = désactivé)
define('DEVICE_REGISTER_MAX_PER_IP_HOUR', (int)($_ENV['DEVICE_REGISTER_MAX_PER_IP_HOUR'] ?? 30));

// Proxies de confiance (liste séparée par des virgules) : seuls eux peuvent fournir
// X-Forwarded-For. Vide = API servie en direct, l'en-tête est ignoré.
define('TRUSTED_PROXIES', array_values(array_filter(array_map('trim', explode(',', (string)($_ENV['TRUSTED_PROXIES'] ?? ''))))));

// ============================================
// SUPPRESSION DE COMPTE — délai de grâce (Loi 25)
// ============================================
// Nombre de jours entre le soft delete et l'effacement physique du compte.
// Valeur annoncée aux usagers dans la politique de confidentialité : 30 jours.
define('ACCOUNT_PURGE_GRACE_DAYS', (int)($_ENV['ACCOUNT_PURGE_GRACE_DAYS'] ?? 30));

// ============================================
// JWT - JSON Web Tokens
// ============================================
define('JWT_SECRET', $_ENV['JWT_SECRET'] ?? '');
define('JWT_EXPIRY_DAYS', (int)($_ENV['JWT_EXPIRY_DAYS'] ?? 15));

// ============================================
// OTP - One-Time Password (connexion par code)
// ============================================
define('OTP_EXPIRY_MINUTES', (int)($_ENV['OTP_EXPIRY_MINUTES'] ?? 15));
define('OTP_MAX_ATTEMPTS', (int)($_ENV['OTP_MAX_ATTEMPTS'] ?? 5));
define('TMP_CODE', $_ENV['TMP_CODE'] ?? '');
// Compte de test E2E à code OTP fixe (dev seulement — vars absentes en prod)
define('OTP_TEST_ACCOUNT_EMAIL', strtolower(trim($_ENV['OTP_TEST_ACCOUNT_EMAIL'] ?? '')));
// Plusieurs comptes possibles, séparés par des virgules (ex. e2e@test.local,e2e-ia@test.local) — même code fixe
define('OTP_TEST_ACCOUNT_EMAILS', array_values(array_filter(array_map('trim', explode(',', OTP_TEST_ACCOUNT_EMAIL)))));
define('OTP_TEST_ACCOUNT_CODE', trim($_ENV['OTP_TEST_ACCOUNT_CODE'] ?? ''));
// Code OTP fixe pour TOUTE adresse (dev seulement) — ignoré si APP_ENV !== 'development'.
// send-code : aucun courriel envoyé, code fixe, exempt du rate limit.
define('AUTH_TEST_CODE', APP_ENV === 'development' ? trim($_ENV['AUTH_TEST_CODE'] ?? '') : '');
// Trace la présence de la variable hors développement (configuration à corriger)
define('AUTH_TEST_CODE_IGNORED', APP_ENV !== 'development' && trim($_ENV['AUTH_TEST_CODE'] ?? '') !== '');
// Domaine de courriel en échec simulé (dev seulement) — ignoré si APP_ENV !== 'development'.
// Toute adresse @<domaine> fait échouer EmailService::sendEmail et échappe à AUTH_TEST_CODE.
define('EMAIL_TEST_FAIL_DOMAIN', APP_ENV === 'development' ? strtolower(trim($_ENV['EMAIL_TEST_FAIL_DOMAIN'] ?? '')) : '');

// ============================================
// RESET DE MOT DE PASSE (code par courriel)
// ============================================
define('PASSWORD_RESET_EXPIRY_MINUTES', (int)($_ENV['PASSWORD_RESET_EXPIRY_MINUTES'] ?? 60));
define('PASSWORD_RESET_MAX_ATTEMPTS', (int)($_ENV['PASSWORD_RESET_MAX_ATTEMPTS'] ?? ($_ENV['OTP_MAX_ATTEMPTS'] ?? 5)));
// Code de reset fixe (dev seulement) — ignoré si APP_ENV === 'production'
define('PASSWORD_RESET_TEST_CODE', APP_ENV === 'production' ? '' : trim($_ENV['PASSWORD_RESET_TEST_CODE'] ?? ''));
// Trace la présence de la variable en production (configuration à corriger)
define('PASSWORD_RESET_TEST_CODE_IGNORED', APP_ENV === 'production' && trim($_ENV['PASSWORD_RESET_TEST_CODE'] ?? '') !== '');

// ============================================
// VÉRIFICATION DE COURRIEL (token par courriel)
// ============================================
define('EMAIL_VERIFICATION_EXPIRY_HOURS', (int)($_ENV['EMAIL_VERIFICATION_EXPIRY_HOURS'] ?? 24));
define('EMAIL_VERIFICATION_MAX_ATTEMPTS', (int)($_ENV['EMAIL_VERIFICATION_MAX_ATTEMPTS'] ?? ($_ENV['OTP_MAX_ATTEMPTS'] ?? 5)));
// Token de vérification fixe (dev seulement) — ignoré si APP_ENV === 'production'
define('EMAIL_VERIFICATION_TEST_CODE', APP_ENV === 'production' ? '' : trim($_ENV['EMAIL_VERIFICATION_TEST_CODE'] ?? ''));
// Trace la présence de la variable en production (configuration à corriger)
define('EMAIL_VERIFICATION_TEST_CODE_IGNORED', APP_ENV === 'production' && trim($_ENV['EMAIL_VERIFICATION_TEST_CODE'] ?? '') !== '');

// ============================================
// PROXY IA — POST /ai/summarize (directive cmem_web ai-proxy)
// ============================================
define('ANTHROPIC_API_KEY', $_ENV['ANTHROPIC_API_KEY'] ?? '');
// Haiku 5.5 : modèle le moins cher (0.10 $ / 0.50 $ par M tokens) — tarifs dans src/access/Config/AiPricing.php
define('AI_SUMMARIZE_MODEL', $_ENV['AI_SUMMARIZE_MODEL'] ?? 'claude-haiku-5-5');
// Plafond de sortie d'un résumé (2 à 4 phrases ≈ 150 tokens) ; borne aussi l'estimation pré-appel du budget
define('AI_SUMMARIZE_MAX_TOKENS', (int)($_ENV['AI_SUMMARIZE_MAX_TOKENS'] ?? 512));
// Budget IA mensuel en dollars — par personne (admin inclus, NULL en base = ce défaut) et global serveur
define('AI_DEFAULT_BUDGET_USD', (float)($_ENV['AI_DEFAULT_BUDGET_USD'] ?? 10));
define('AI_GLOBAL_BUDGET_USD_MONTHLY', (float)($_ENV['AI_GLOBAL_BUDGET_USD_MONTHLY'] ?? 30));

// SMTP par usager (module Assistant, #252) : clé sodium_crypto_secretbox, 32 octets en base64
define('SMTP_ENCRYPTION_KEY', trim($_ENV['SMTP_ENCRYPTION_KEY'] ?? ''));

// ============================================
// MODULE ASSISTANT — POST /assistant/chat (plan docs/v-2-23-0/PLAN_module-assistant.md)
// ============================================
// Modèle distinct du résumé ; réflexion adaptative + effort AI_ASSISTANT_EFFORT (défaut low)
define('AI_ASSISTANT_MODEL', $_ENV['AI_ASSISTANT_MODEL'] ?? 'claude-haiku-5-5');
define('AI_ASSISTANT_EFFORT', $_ENV['AI_ASSISTANT_EFFORT'] ?? 'low');
// Plafond de sortie d'UN tour d'appel modèle (borne aussi la réservation de budget du tour)
define('AI_ASSISTANT_MAX_TOKENS', (int)($_ENV['AI_ASSISTANT_MAX_TOKENS'] ?? 4096));
// Nombre de messages d'historique renvoyés au modèle
define('AI_ASSISTANT_HISTORY_LIMIT', (int)($_ENV['AI_ASSISTANT_HISTORY_LIMIT'] ?? 20));
// Nombre maximal de tours d'outils par message usager
define('AI_ASSISTANT_MAX_TOOL_ROUNDS', (int)($_ENV['AI_ASSISTANT_MAX_TOOL_ROUNDS'] ?? 5));

// ============================================
// DEVICE TOKENS - Appareils de confiance
// ============================================
define('DEVICE_TOKEN_EXPIRY_DAYS', (int)($_ENV['DEVICE_TOKEN_EXPIRY_DAYS'] ?? 365));

/**
 * Configuration des uploads pour le module auth_groups
 * Module: auth_groups - avatars, fichiers de profil et documents groupes
 */

// Configuration des avatars utilisateur
define('AVATAR_UPLOAD_DIR', UPLOAD_DIR . 'avatars/');
define('MAX_AVATAR_SIZE', (int)($_ENV['MAX_AVATAR_SIZE'] ?? 2097152)); // 2MB par défaut
define('AVATAR_MAX_WIDTH', (int)($_ENV['AVATAR_MAX_WIDTH'] ?? 400));
define('AVATAR_MAX_HEIGHT', (int)($_ENV['AVATAR_MAX_HEIGHT'] ?? 400));
define('ALLOWED_AVATAR_TYPES', explode(',', $_ENV['ALLOWED_AVATAR_TYPES'] ?? 'image/jpeg,image/png,image/webp'));

// Configuration des fichiers de groupes
define('GROUP_FILES_UPLOAD_DIR', UPLOAD_DIR . 'groups/');
define('MAX_GROUP_FILE_SIZE', (int)($_ENV['MAX_GROUP_FILE_SIZE'] ?? 10485760)); // 10MB par défaut
define('MAX_FILES_PER_GROUP', (int)($_ENV['MAX_FILES_PER_GROUP'] ?? 100));

// Configuration des documents partagés dans les groupes
define('GROUP_DOCUMENTS_DIR', UPLOAD_DIR . 'groups/documents/');
define('ALLOWED_GROUP_DOCUMENT_TYPES', explode(',', $_ENV['ALLOWED_GROUP_DOCUMENT_TYPES'] ?? 'application/pdf,text/plain,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document'));

// Configuration des images de groupes (bannières, logos)
define('GROUP_IMAGES_DIR', UPLOAD_DIR . 'groups/images/');
define('MAX_GROUP_IMAGE_SIZE', (int)($_ENV['MAX_GROUP_IMAGE_SIZE'] ?? 5242880)); // 5MB par défaut
define('GROUP_IMAGE_MAX_WIDTH', (int)($_ENV['GROUP_IMAGE_MAX_WIDTH'] ?? 1200));
define('GROUP_IMAGE_MAX_HEIGHT', (int)($_ENV['GROUP_IMAGE_MAX_HEIGHT'] ?? 600));

// Configuration des fichiers temporaires pour les groupes
define('GROUP_TEMP_DIR', TMP_ASSETS_DIR . 'groups/');

// Création des dossiers s'ils n'existent pas
if (!file_exists(AVATAR_UPLOAD_DIR)) {
    mkdir(AVATAR_UPLOAD_DIR, 0755, true);
}

if (!file_exists(GROUP_FILES_UPLOAD_DIR)) {
    mkdir(GROUP_FILES_UPLOAD_DIR, 0755, true);
    mkdir(GROUP_DOCUMENTS_DIR, 0755, true);
    mkdir(GROUP_IMAGES_DIR, 0755, true);
}

if (!file_exists(GROUP_TEMP_DIR)) {
    mkdir(GROUP_TEMP_DIR, 0755, true);
}


/**
 * Configuration des tags pour le module auth_groups
 * Module: auth_groups - gestion des étiquettes et catégories
 */

// Configuration des tags
define('MAX_TAGS_PER_ITEM', (int)($_ENV['MAX_TAGS_PER_ITEM'] ?? 10));
define('MAX_TAG_LENGTH', (int)($_ENV['MAX_TAG_LENGTH'] ?? 50));
define('MIN_TAG_LENGTH', (int)($_ENV['MIN_TAG_LENGTH'] ?? 2));

// Configuration des catégories de tags
define('MAX_TAG_CATEGORIES', (int)($_ENV['MAX_TAG_CATEGORIES'] ?? 20));
define('MAX_CATEGORY_NAME_LENGTH', (int)($_ENV['MAX_CATEGORY_NAME_LENGTH'] ?? 30));

// Configuration des couleurs de tags
define('DEFAULT_TAG_COLORS', explode(',', $_ENV['DEFAULT_TAG_COLORS'] ?? '#007bff,#28a745,#ffc107,#dc3545,#6f42c1,#fd7e14,#20c997,#6c757d'));
define('ALLOW_CUSTOM_TAG_COLORS', filter_var($_ENV['ALLOW_CUSTOM_TAG_COLORS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration des permissions de tags
define('ALLOW_USER_CREATE_TAGS', filter_var($_ENV['ALLOW_USER_CREATE_TAGS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('REQUIRE_TAG_APPROVAL', filter_var($_ENV['REQUIRE_TAG_APPROVAL'] ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('ALLOW_TAG_SUGGESTIONS', filter_var($_ENV['ALLOW_TAG_SUGGESTIONS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration de la recherche de tags
define('TAG_SEARCH_MIN_LENGTH', (int)($_ENV['TAG_SEARCH_MIN_LENGTH'] ?? 1));
define('TAG_SEARCH_MAX_RESULTS', (int)($_ENV['TAG_SEARCH_MAX_RESULTS'] ?? 50));
define('ENABLE_TAG_AUTOCOMPLETE', filter_var($_ENV['ENABLE_TAG_AUTOCOMPLETE'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Configuration de la popularité des tags
define('TRACK_TAG_USAGE', filter_var($_ENV['TRACK_TAG_USAGE'] ?? 'true', FILTER_VALIDATE_BOOLEAN));
define('TAG_TRENDING_PERIOD_DAYS', (int)($_ENV['TAG_TRENDING_PERIOD_DAYS'] ?? 30));
define('MAX_TRENDING_TAGS', (int)($_ENV['MAX_TRENDING_TAGS'] ?? 20));

// Configuration de la pagination
define('DEFAULT_PAGE_SIZE', (int)($_ENV['DEFAULT_PAGE_SIZE'] ?? 20));
define('MAX_PAGE_SIZE', (int)($_ENV['MAX_PAGE_SIZE'] ?? 100));
