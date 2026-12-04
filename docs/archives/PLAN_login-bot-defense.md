# PLAN — Défense du login contre les bots distribués

<!-- markdownlint-disable MD013 -->

- Date : 2026-11-23
- Projet cmem : #7 (cmem2_API)
- Statut : **terminé le 2026-12-04** — phases 1, 2, 3 et 5 livrées (v2.27.0 à v2.29.0), phase 4 non réalisée (optionnelle). Tâche plan #538 close. Journal : [PLAN_login-bot-defense_implantation.md](PLAN_login-bot-defense_implantation.md).
- Source : [How to Stop 10,000 Bots Attacking Your Login API (calculusphile)](https://youtube.com/shorts/ipImiS-hOug?si=gn_E3uSOxVUQjw6O)

## Résumé de la source

Idée centrale : évaluer chaque requête à faible coût, soumettre les cas douteux à un défi, et protéger l'étape lente et coûteuse qui vient après.

- Bloquer des IP ne fonctionne pas contre un botnet distribué (10 000 IP).
- bcrypt est lent volontairement ; les bots en abusent pour brûler le CPU.
- Credential stuffing : mots de passe fuités, 1 à 2 essais par compte, donc sous tout seuil par compte.
- Rate limits et verrouillages de compte se retournent contre les vrais usagers (lockout volontaire).
- Correctif : un contrôle de risque peu coûteux devant le contrôle coûteux.
- Signaux de risque : empreinte TLS, taux d'échec, appareil connu.
- Réponse proportionnée : laisser passer, CAPTCHA ou rejeter.

## Analyse de cmem2 (état au 2026-11-23)

| Constat | Emplacement | Effet |
| - | - | - |
| Limite par couple courriel + IP seulement | `src/auth_groups/Services/RateLimitService.php:45` | Un botnet à 1 essai par compte et par IP ne la déclenche jamais |
| bcrypt exécuté sans tri préalable | `AuthController.php:58-85` → `User::authenticate()` | Chaque requête de bot coûte un `password_verify` (~50-100 ms CPU) ; saturation possible des workers PHP sur l'hébergement mutualisé |
| Jusqu'à 2 bcrypt par requête | `AuthController.php:74` (compte en délai de grâce) puis `authenticate()` | Coût doublé dans ce cas, mineur |
| Pas de bcrypt si le courriel est inconnu | `src/auth_groups/Models/User.php:194` (`$user && password_verify`) | Oracle temporel : énumération des comptes existants, ce qui aide le credential stuffing |
| Envoi d'OTP limité par courriel + IP seulement | `AuthController.php:153` et `:346` (`send-code`) | Chaque requête envoie un courriel ; le quota WHC (25/h) bloque la prod bien avant le CPU |
| Même schéma sur la réinitialisation du mot de passe et la vérification de courriel | `UserPasswordController.php:70`, `UserManagerController.php:858` | Mêmes faiblesses, également coûteuses en courriels |
| `send-code` crée automatiquement le compte d'un courriel inconnu (« Option A ») avec `email_verified = 1`, avant toute vérification de l'OTP | `AuthController.php:189-214` | Un simple envoi de code crée un compte `pending` réputé vérifié, envoie un courriel à un tiers et prévient l'admin (constaté le 2026-11-28 : compte #115 `a@b.com`, purgé) |
| Notification admin à chaque compte `pending` créé, vérifié ou non | `AuthController.php:211`, `UserManagerController.php:224` → `AccessApprovalService::notifyAdminPendingSignup()` | Chaque inscription de bot coûte un courriel de plus et du bruit dans la boîte admin |
| Aucune limite propre à l'inscription (`POST /users/register`, création via `send-code`) | `PublicRouteHandler.php:107`, `UserManagerController.php:152` | Création de comptes en masse limitée seulement par le rate limit général (60 req/min) |
| Aucun nettoyage des comptes `pending` jamais vérifiés | `MaintenanceService` | Les comptes de bots s'accumulent dans `users` |

Limites de l'environnement :

- L'empreinte TLS (JA3/JA4) n'est pas visible depuis PHP sur cPanel ; il faut un proxy en amont (Cloudflare).
- Le CAPTCHA (ex. Cloudflare Turnstile, gratuit) exige un widget côté client, donc une directive vers cmem_web (#8) et les autres clients (Flutter).

## Idées

### 1. Temps de réponse constant au login

- Déjà en place : `password_verify` sur le hash stocké quand le compte existe.
- Améliorations : si le courriel est inconnu, exécuter `password_verify` contre un hash factice constant (même coût bcrypt). Même message d'erreur générique (déjà le cas : « Email ou mot de passe incorrect »).
- Maintenance : garder le hash factice au même `cost` que `PASSWORD_DEFAULT` ; le régénérer si le coût change.

### 2. Tri de risque bon marché avant bcrypt et avant l'envoi de courriel

- Déjà en place : `login_attempts` (courriel, IP, endpoint, created_at), `RateLimitService::check/record/clear`, `device_tokens` / `device_id`.
- Améliorations :
  - compteur d'échecs **par courriel, toutes IP confondues** (fenêtre glissante) ;
  - compteur d'échecs **global** par endpoint sur 1 min : au-delà d'un seuil, mode « défi requis » pour tous les appareils inconnus ;
  - signal **appareil connu** : `device_id` déjà associé au compte, donc dispense de défi ;
  - score simple : `allow` / `challenge` / `drop`, calculé avant `authenticate()` et avant l'envoi d'OTP ;
  - réponse `challenge` : 401/429 avec `error: CHALLENGE_REQUIRED` au lieu d'un verrouillage.
- Maintenance : seuils dans `.env` (`.env.example` documenté) ; purge des compteurs via `MaintenanceService` (déjà en place pour `login_attempts`) ; index SQL adapté aux nouvelles requêtes.

### 3. Vérification CAPTCHA côté serveur

- Déjà en place : rien.
- Améliorations : `CaptchaService` (Turnstile, `siteverify`) appelé seulement quand le score vaut `challenge` ; jeton passé dans le corps (`captcha_token`) ; appliqué à `login`, `send-code`, `pwd-reset-req`, `verify-email-req`.
- Maintenance : clé secrète dans `.env` serveur (jamais affichée) ; mode simulation pour les tests et le dev ; surveillance du taux de défis dans les logs.

### 4. Filtrage en amont (Cloudflare)

- Déjà en place : rien, l'API est servie directement par cPanel.
- Améliorations : proxy Cloudflare devant `cmem2.journauxdebord.com` (empreinte TLS, Bot Fight Mode, règles de rate limit avant PHP) ; transmission de l'IP réelle (`CF-Connecting-IP`) prise en compte par `RateLimitService::getClientIp()`.
- Maintenance : DNS, certificats, liste des IP Cloudflare de confiance.

### 5. Défense anti-bot à l'inscription

- Déjà en place : approbation manuelle des comptes (`access_status = pending`, aucun accès avant approbation) ; validation `name` min:2 sur `/users/register` ; jeton de vérification de courriel ; `AccountPurgeService` pour la purge physique.
- Améliorations :
  - **création différée via `send-code`** : ne créer le compte qu'à la vérification réussie de l'OTP (`verify-code`), ou le créer avec `email_verified = 0` et ne passer à 1 qu'après vérification ;
  - **notification admin après vérification** : appeler `notifyAdminPendingSignup()` seulement quand le courriel est vérifié (OTP validé ou `verify-email` réussi) ;
  - **limites propres à l'inscription** : par IP et globale, sur `/users/register` et sur la création via `send-code` (réutiliser `RiskService` de la phase 2) ;
  - **filtre bon marché** : domaines jetables (liste locale), parties locales triviales (1 caractère, `test`, `a`, etc.), noms trop courts ; réponse générique pour ne pas révéler le filtre ;
  - **défi CAPTCHA** : `captcha_token` sur `/users/register` et sur `send-code` quand le score vaut `challenge` (réutiliser `CaptchaService` de la phase 3) ;
  - **purge automatique** : comptes `pending` jamais vérifiés depuis plus de N jours, via `MaintenanceService` → `AccountPurgeService::purgeUser()`.
- Maintenance : liste des domaines jetables à rafraîchir ; seuils `.env` (`SIGNUP_MAX_PER_IP_HOUR`, `SIGNUP_MAX_GLOBAL_HOUR`, `SIGNUP_PENDING_PURGE_DAYS`) documentés dans `.env.example` ; suivi du nombre de comptes purgés dans les logs de maintenance.

## Phases d'implantation (par priorité)

### Phase 1 — Temps de réponse constant (bcrypt factice)

- Actions :
  - dans `User::authenticate()`, exécuter `password_verify($password, DUMMY_HASH)` quand le compte est introuvable ;
  - vérifier que le chemin « compte en délai de grâce » ne crée pas d'autre écart mesurable.
- Enjeux : correctif d'une ligne, sans migration ni changement de contrat ; ferme l'énumération de comptes par mesure du temps de réponse.
- Tests :
  - `test_auth_*` : un login avec courriel inconnu et un login avec mauvais mot de passe renvoient le même code et le même message ;
  - écart de temps moyen < 20 % sur N essais (test indicatif, tolérant au bruit réseau).
- Conditions de fin : tests verts sur dev, suite complète sans régression, CHANGELOG mis à jour.

### Phase 2 — Compteurs de risque et score

- Actions :
  - migration `docs/YYYYMMDD_login_risk_indexes.sql` (index `login_attempts(endpoint, created_at)` et `(email, endpoint, created_at)`, ou table dédiée si nécessaire) — **STOP avant application** ;
  - `RiskService::assess($email, $endpoint, $deviceId)` → `allow|challenge|drop` ;
  - appel avant `authenticate()` et avant chaque envoi de courriel (`send-code`, `pwd-reset-req`, `verify-email-req`) ;
  - seuils `.env` : `RISK_EMAIL_FAILS`, `RISK_GLOBAL_FAILS_PER_MIN`, `RISK_WINDOW_MINUTES` ;
  - réponse `CHALLENGE_REQUIRED` documentée dans `docs/docs-api/auth_groups/` et `docs/entrypoints.md`.
- Enjeux : ne pas verrouiller les vrais usagers ; les appareils connus doivent passer même en mode attaque ; coût SQL par requête limité (index).
- Tests :
  - N échecs sur un même courriel depuis des IP simulées différentes donnent `CHALLENGE_REQUIRED` ;
  - un appareil connu passe sans défi malgré le mode attaque ;
  - un usager normal (1 échec puis succès) n'est jamais défié ;
  - aucun courriel envoyé quand le score vaut `challenge` ou `drop`.
- Conditions de fin : migration appliquée sur dev puis prod (avec confirmation), tests verts, docs API à jour.

### Phase 3 — CAPTCHA (Turnstile)

- Actions :
  - `CaptchaService` + variables `.env` (`TURNSTILE_SECRET`, `CAPTCHA_SIMULATION`) ;
  - accepter `captcha_token` sur les 4 endpoints ; un jeton valide transforme `challenge` en `allow` ;
  - directive vers cmem_web (#8) pour afficher le widget sur `CHALLENGE_REQUIRED` ; évaluer les clients Flutter.
- Enjeux : dépendance à un service externe (en cas de panne de `siteverify` : **échec ouvert**, décidé le 2026-11-28 — la requête passe et un avertissement est journalisé ; `drop` reste appliqué par `RiskService`) ; aucun client ne doit casser tant qu'il ne gère pas `CHALLENGE_REQUIRED`.
- Tests :
  - jeton valide (simulation) donne `allow` ;
  - jeton absent ou invalide donne `CHALLENGE_REQUIRED` ;
  - mode simulation actif sur dev.
- Conditions de fin : directive cmem_web livrée et retour reçu, tests verts, production configurée (avec confirmation).

### Phase 4 — Cloudflare en amont (optionnelle)

- Actions : évaluer le passage du DNS de `cmem2.journauxdebord.com` derrière Cloudflare ; adapter `getClientIp()` à `CF-Connecting-IP` en ne faisant confiance qu'aux plages IP de Cloudflare.
- Enjeux : changement d'infrastructure en production (STOP et confirmation) ; impact sur les autres sous-domaines et sur les webhooks entrants.
- Tests : `/health` via Cloudflare ; IP réelle journalisée ; rate limit toujours actif.
- Conditions de fin : trafic servi par Cloudflare, aucune régression des clients, signaux TLS et bots disponibles.
- Statut : **non réalisée** — fermée le 2026-12-04 (#542 annulée). Optionnelle ; les protections applicatives des phases 1, 2, 3 et 5 couvrent le besoin. À rouvrir dans un nouveau plan si une attaque distribuée dépasse ces défenses (signal : logs `RiskService` en `drop` massif, CPU bcrypt).

### Phase 5 — Inscription : défense anti-bot

- Tâche cmem : #550 (parente #538).
- Actions :
  - `send-code` : différer la création du compte à la vérification de l'OTP, ou créer avec `email_verified = 0` et mettre à 1 dans `verify-code` (choix à valider : impact sur les clients cmem_web et Flutter) ;
  - déplacer `notifyAdminPendingSignup()` après la vérification du courriel (OTP ou `verify-email`) ;
  - limites d'inscription par IP et globales (`SIGNUP_MAX_PER_IP_HOUR`, `SIGNUP_MAX_GLOBAL_HOUR`), via `RiskService` (phase 2) ;
  - filtre des domaines jetables et des parties locales triviales, avec réponse générique ;
  - `captcha_token` sur `/users/register` et `send-code` en mode `challenge` (phase 3) ;
  - tâche `MaintenanceService` : purge des comptes `pending` non vérifiés de plus de `SIGNUP_PENDING_PURGE_DAYS` jours ;
  - migration éventuelle (index `users(access_status, email_verified, created_at)`) dans `docs/YYYYMMDD_signup_pending_index.sql` — **STOP avant application** ;
  - docs API (`docs/docs-api/auth_groups/`, `docs/docs-api/access/`) et `docs/entrypoints.md` à jour.
- Enjeux : ne pas casser le flux OTP des clients existants (création implicite du compte) ; ne pas retarder l'approbation des vrais usagers ; ne jamais purger un compte approuvé ou invité ; ne pas révéler l'existence d'un compte (réponses génériques).
- Tests :
  - `send-code` sur un courriel inconnu ne produit ni compte vérifié ni notification admin tant que l'OTP n'est pas validé ;
  - après `verify-code` réussi : compte vérifié, notification admin envoyée une seule fois ;
  - au-delà du seuil par IP ou global, l'inscription est refusée ou défiée (`CHALLENGE_REQUIRED`) ;
  - domaine jetable ou partie locale triviale : réponse générique, aucun compte créé, aucun courriel envoyé ;
  - la purge supprime un compte `pending` non vérifié âgé et épargne les comptes `approved`, les invités et les comptes récents ;
  - non-régression : `test_auth_otp.php`, `test_access_approval.php`, `test_email_verification.php`, `test_account_deletion.php`.
- Conditions de fin : tests verts sur dev, suite complète sans régression, directive cmem_web si le contrat de `send-code` ou `verify-code` change (retour reçu), CHANGELOG mis à jour, déploiement prod avec confirmation.
