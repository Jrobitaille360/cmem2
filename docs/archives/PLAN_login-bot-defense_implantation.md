# PLAN — Défense du login contre les bots : implantation

<!-- markdownlint-disable MD013 -->

- Plan : [PLAN_login-bot-defense.md](PLAN_login-bot-defense.md)
- Tâches cmem : #538 (plan), #539 (phase 1), #540 (phase 2), #541 (phase 3), #550 (phase 5)

## Phase 1 — Temps de réponse constant (bcrypt factice)

- Début : 2026-11-28

### Critères d'acceptation

1. `User::authenticate()` avec un courriel inconnu coûte un `password_verify` (même ordre de durée qu'un mauvais mot de passe sur un compte existant).
2. Le hash factice a le même coût bcrypt que `PASSWORD_DEFAULT`.
3. Un courriel inconnu et un mauvais mot de passe renvoient le même code HTTP (401) et le même message.
4. Le login valide fonctionne toujours (non-régression, suite complète).

### Étapes

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Tests en échec (`private/tests/test_auth_constant_time.php`) | 2026-11-28 | 2026-11-28 | 2 échecs attendus : médiane 12,3 ms (inconnu) contre 70 ms (connu) ; constante absente. Section HTTP déjà conforme (401, même message) |
| Implémentation : `User::DUMMY_PASSWORD_HASH` (coût 10) + `password_verify` factice dans `authenticate()` | 2026-11-28 | 2026-11-28 | 5/5 ; médiane en processus 80 ms (inconnu) contre 99 ms (connu) |
| Non-régression : suite complète (cible dev-cmem) | 2026-11-28 | 2026-11-28 | 3439/3439, 0 échec |
| Déploiement dev (`e57639b`) puis vérification HTTP (section 4) | 2026-11-28 | 2026-11-28 | 5/5 ; médiane HTTP avant 119 ms (connu) contre 84 ms (inconnu), après 112-114 ms contre 121-134 ms : l'écart n'est plus que du bruit réseau |

- Fin de la phase 1 : 2026-11-28. Déploiement prod à faire avec la prochaine release.

### Notes

- Compte en délai de grâce + mauvais mot de passe : 2 bcrypt (vérification du compte en attente de suppression, puis le hash factice), contre 1 pour les autres cas. Écart mineur, déjà présent avant (1 contre 0) ; à revoir avec la phase 2 si nécessaire.
- Le hash factice suit le coût bcrypt de PHP 8.3 (10). Si PHP passe en 8.4 (coût par défaut 12), la section 2 du test échoue : régénérer la constante.

## Phase 2 — Compteurs de risque et score

- Début : 2026-11-28 ; tâche cmem #540.
- Décisions (utilisateur) : mode `observe` tant que le CAPTCHA n'existe pas (challenge journalisé, drop appliqué) ; correctif `X-Forwarded-For` inclus dans la phase (`TRUSTED_PROXIES`).
- Choix d'implantation : un appareil connu passe aussi le seuil `drop` (sinon un attaquant verrouille le vrai usager, l'effet que la source dénonce) ; une requête login bloquée est enregistrée comme échec, pour que le blocage tienne pendant toute l'attaque ; aucune nouvelle table (`login_attempts` suffit), seulement deux index.

### Critères d'acceptation

1. IP client : `X-Forwarded-For` ignoré sauf si `REMOTE_ADDR` est dans `TRUSTED_PROXIES`.
2. `decide()` : seuil courriel toutes IP → challenge ; seuil drop → drop ; mode attaque global → challenge pour un appareil inconnu ; appareil connu → allow ; `RISK_ENABLED=false` → allow.
3. `effective()` : `observe` laisse passer challenge et applique drop ; `enforce` applique les deux.
4. `assess()` : compte un courriel toutes IP confondues, par endpoint ; usager normal (1 échec) jamais défié ; appareil connu = device token actif (non révoqué, non expiré).
5. Rétention de `login_attempts` >= fenêtre de risque.
6. Migration d'index présente ; `.env.example` documente `RISK_*` et `TRUSTED_PROXIES`.
7. HTTP : login et send-code au-delà du seuil drop → 429 `RATE_LIMIT_EXCEEDED`, aucun OTP stocké ; en mode observe, un challenge donne la réponse normale.

### Étapes

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Tests en échec (`private/tests/test_auth_risk.php`) | 2026-11-28 | 2026-11-28 | 1/16 : classe et méthodes absentes, login 401 et send-code 200 au-delà du seuil |
| Implémentation : `RiskService`, `RateLimitService::resolveClientIp()` / `retentionMinutes()`, branchement dans 5 endpoints, `environment.php`, `.env.example`, migration | 2026-11-28 | 2026-11-28 | En processus 46/50 ; HTTP en attente du déploiement dev |
| Déploiement dev (arbre de travail) | 2026-11-28 | 2026-11-28 | Login 429 OK ; send-code exempté sur dev par `AUTH_TEST_CODE` (code fixe, aucun courriel) : test déplacé sur le domaine `EMAIL_TEST_FAIL_DOMAIN`, qui emprunte le vrai chemin d'envoi. 50/50 |
| Docs API (`docs/docs-api/core/`), CHANGELOG | 2026-11-28 | 2026-11-28 | 429 `RATE_LIMIT_EXCEEDED` étendu, `CHALLENGE_REQUIRED` annoncé (non émis en observe), conseil d'envoyer `device_id` |
| Non-régression : suite complète (cible dev-cmem) | 2026-11-28 | 2026-11-28 | 3512/3512, 0 échec. `REMOTE_ADDR` sur dev = IP réelle du client (aucun proxy en amont) : `TRUSTED_PROXIES` vide correct |

| Migration `20261128_login_risk_indexes.sql` sur dev (`lmdkhdg5_dev_cmem2`, PDO via `.env` local) | 2026-11-28 | 2026-11-28 | `idx_risk_email` et `idx_risk_global` créés ; `test_auth_risk.php` 50/50 |

### Mise en production (phase 2)

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Migration `20261128_login_risk_indexes.sql` en prod (release v2.27.0) | 2026-11-28 | 2026-11-28 | Appliquée, vérifiée par `SHOW INDEX FROM login_attempts` (`docs/versions-old/v-2-27-0/2.27.0_PRODUCTION.md`) |
| `RISK_MODE=enforce` en prod (avec la phase 3, release v2.28.0) | 2026-11-30 22:31 | 2026-11-30 22:31 | Voir « Mise en production » de la phase 3 |

- Fin de la phase 2 : 2026-12-01 (clôture de #540, aucun reste).

## Phase 5 — Inscription : défense anti-bot (partielle)

- Début : 2026-11-28
- Décision : création différée du compte OTP (choix de l'utilisateur). `otp_codes` est indexé par courriel, sans `user_id` : aucune migration nécessaire.
- Périmètre de cette itération : création différée (`send-code` → `verify-code`) et notification admin après vérification du courriel. Reportés : limites d'inscription et défi CAPTCHA (dépendent des phases 2 et 3), filtre des domaines jetables, purge des comptes `pending` non vérifiés.

### Critères d'acceptation

1. `send-code` sur un courriel inconnu : 200 générique, aucun compte créé (même au 2e appel).
2. `verify-code` avec un mauvais code : 401 `INVALID_CODE`, aucun compte créé.
3. `verify-code` avec le bon code : 200 + JWT ; compte créé avec `email_verified = 1`, `access_status = pending`, nom = partie locale du courriel.
4. Un second cycle send-code / verify-code réutilise le compte (pas de doublon).
5. `/users/register` : notification admin envoyée à `verify-email`, plus à la création (vérifié par lecture du code : la notification ne passe que par courriel, non observable par les tests sur dev où `ACCESS_ADMIN_NOTIFY_EMAIL` est vide).

### Étapes

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Tests en échec (`test_auth_deferred_signup.php`, section 21 de `test_users.php`) contre dev (ancien code) | 2026-11-28 | 2026-11-28 | 16/19 : les 3 échecs attendus (compte créé dès `send-code`) |
| Implémentation : `AuthController::sendCode()` sans création, `createOtpAccount()` appelé par `verifyCode()`, notification déplacée dans `UserManagerController::confirmEmail()` | 2026-11-28 | 2026-11-28 | En local : `test_auth_deferred_signup` 19/19, `test_users` 128/128, `test_auth_otp` 25/25, `test_email_verification` 28/28 |
| Adaptation de `test_access_approval.php` 1.4 (supposait la création par `send-code`) | 2026-11-28 | 2026-11-28 | 102/102 en local |
| Docs API (`docs/docs-api/core/`), CHANGELOG | 2026-11-28 | 2026-11-28 | « Option A » remplacée par « création différée » |
| Déploiement dev (arbre de travail) et suite complète | 2026-11-28 | 2026-11-28 | 3462/3462, 0 échec (inclut `test_auth_constant_time` et `test_auth_deferred_signup`) |

### Itération 2 — filtre, limites d'inscription, purge

- Décision : finir la phase 5 avant la phase 3 (aucune dépendance externe). Le défi CAPTCHA sur register et send-code reste lié à la phase 3.
- Choix : la partie locale triviale est une liste exacte (pas d'heuristique) ; `register` refuse explicitement (422, il révèle déjà l'existence d'un compte par 409), `send-code` refuse en silence (réponse générique) ; limites exemptées sur le chemin `AUTH_TEST_CODE` (aucun courriel), comme le rate limit existant ; aucune migration (`idx_users_created_at` et `idx_risk_global` suffisent).
- Seuils dev : `SIGNUP_MAX_PER_IP_HOUR=500`, `SIGNUP_MAX_GLOBAL_HOUR=1000` dans `private/utilitaires/.env.dev.online` et le `.env` local (une passe de la suite crée ~28 comptes depuis la même IP).

Critères d'acceptation :

1. Filtre : domaine jetable (ou sous-domaine) et partie locale triviale refusés ; adresses normales et de test acceptées.
2. `/users/register` refusé : 422 `EMAIL_NOT_ACCEPTED`, aucun compte créé.
3. `send-code` vers une adresse refusée et inconnue : 200 générique, aucun OTP.
4. Limites par IP et globale sur 1 h (0 = désactivé) : register 429 `RATE_LIMIT_EXCEEDED`.
5. Rétention de `login_attempts` >= 60 min.
6. Purge `MaintenanceService` des comptes pending non vérifiés, jamais connectés, plus vieux que N jours ; épargne récents, approuvés, vérifiés, connectés ; dry-run respecté.
7. `.env.example` documente `SIGNUP_*`.

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Tests en échec (`private/tests/test_signup_guard.php`) | 2026-11-28 | 2026-11-28 | 2/14 : classe absente, rétention 15 min, register 201 sur mailinator et `a@…`, OTP stocké |
| Implémentation : `SignupGuardService`, liste `disposable_domains.txt`, branchement register + send-code, purge `MaintenanceService`, `environment.php`, `.env.example` | 2026-11-28 | 2026-11-28 | En processus 43/49 ; HTTP en attente du déploiement |
| Déploiement dev (arbre de travail) | 2026-11-28 | 2026-11-28 | 49/49 |
| Docs API (`docs/docs-api/core/`), CHANGELOG | 2026-11-28 | 2026-11-28 | register : 422 `EMAIL_NOT_ACCEPTED`, 429, purge ; send-code : refus silencieux |
| Non-régression : suite complète (cible dev-cmem) | 2026-11-28 | 2026-11-28 | 3561/3561, 0 échec. Prod (lecture seule) : 0 compte pending non vérifié, la première purge n'effacera rien |

Reste (phase 5) : défi CAPTCHA sur register et send-code (phase 3) ; avant la prod, compter les comptes que la première purge effacera.

## Phase 3 — CAPTCHA Turnstile côté serveur

- Début : 2026-11-30 ; tâche cmem #541.
- Choix : siteverify appelé seulement sur un verdict « challenge » appliqué (enforce) ; échec ouvert (décision du 2026-11-28) aussi quand `TURNSTILE_SECRET` est absent ; un jeton valide ne lève jamais un `drop` ; `site_key` renvoyée dans la réponse `CHALLENGE_REQUIRED` (les clients n'ont pas à la configurer) ; simulation forcée à false hors `APP_ENV=development`, jeton factice = celui des clés de test Cloudflare (`XXXX.DUMMY.TOKEN.XXXX`) pour que cmem_web puisse tester avec le vrai widget.
- dev-cmem2 : `RISK_MODE=enforce`, `CAPTCHA_SIMULATION=true`, `TURNSTILE_SITE_KEY=1x00000000000000000000AA` (`private/utilitaires/.env.dev.online` et `.env` local). Prod : inchangée (`observe`).

### Critères d'acceptation

1. `CaptchaService::verify()` en simulation : jeton factice → valid, `SIMULATE.UNAVAILABLE` → unavailable, autre → invalid, vide → missing.
2. `parseSiteverify()` : success → valid ; `invalid-input-response` / `timeout-or-duplicate` → invalid ; `internal-error`, HTTP ≠ 200, JSON illisible → unavailable ; secret absent → unavailable.
3. `RiskService::resolveChallenge()` : valid / unavailable → allow ; invalid / missing → challenge.
4. `drop` jamais levé par un jeton valide.
5. `CAPTCHA_SIMULATION` forcé à false hors développement ; `.env.example` documente `TURNSTILE_*` et `CAPTCHA_SIMULATION`.
6. HTTP : login / send-code au-delà du seuil challenge → 429 `CHALLENGE_REQUIRED` (+ `site_key`) sans jeton ou jeton invalide ; jeton valide ou Turnstile indisponible → réponse normale ; aucun OTP stocké sur un défi.
7. Les 5 points d'appel transmettent `captcha_token`.

### Étapes

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Tests en échec (`private/tests/test_captcha.php`) | 2026-11-30 | 2026-11-30 | 0/13 : classe, méthodes, constantes et transmission absentes |
| Implémentation : `CaptchaService`, `RiskService::resolveChallenge()` + jeton dans `blockIfRisky()`, 5 points d'appel, `environment.php`, `.env.example`, `.env` dev | 2026-11-30 | 2026-11-30 | En processus 32/37 ; HTTP en attente du déploiement dev |
| Déploiement dev (arbre de travail) | 2026-11-30 | 2026-11-30 | `test_captcha` 37/37 ; `test_auth_risk` 50/50 (assertion observe rendue dépendante du mode) |
| Docs API (`docs/docs-api/core/`), CHANGELOG | 2026-11-30 | 2026-11-30 | `captcha_token` sur les 5 endpoints, contrat `CHALLENGE_REQUIRED` + `site_key` |
| Non-régression : suite complète (cible dev-cmem, enforce + simulation) | 2026-11-30 | 2026-11-30 | 3751/3751, 0 échec |
| Directive cmem_web #572 | 2026-11-30 | 2026-11-30 | Créée (widget Turnstile sur les 5 formulaires) |

### Directive cmem_web #573 — comptes de test du défi

- Constat : sur dev, `AUTH_TEST_CODE` faisait sauter le tri de risque de `send-code` en plus du rate limit : aucun client ne pouvait y voir `CHALLENGE_REQUIRED`.

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Tests en échec (section 8 de `test_captcha.php`) | 2026-11-30 | 2026-11-30 | 41/42 : send-code (code fixe) 200 au lieu de 429 |
| Tri de risque sorti de la garde `!$useFixedCode` (`AuthController::sendCode`), déploiement dev | 2026-11-30 | 2026-11-30 | 42/42 ; `test_auth_risk`, `test_auth_otp`, `test_auth_deferred_signup`, `test_signup_guard`, `test_auth_otp_send_failure` verts |
| Script `private/utilitaires/arm_challenge.php` (comptes `challenge-send@test.local`, `challenge-restore@test.local`) | 2026-11-30 | 2026-11-30 | Vérifié par HTTP : 429 sans jeton, 200 avec jeton factice, appareil connu non défié |
| Non-régression : suite complète (cible dev-cmem) | 2026-11-30 | 2026-11-30 | 3756/3756, 0 échec |

### Mise en production

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Retour cmem_web #577 : v1.27.0 en prod, widget Turnstile sur send-code et restore-account | 2026-11-30 | 2026-11-30 | Feu vert client |
| Directives #578 à #581 vers puzzle, kestyon, jesaisquand, XMGame | 2026-11-30 | 2026-11-30 | Créées (minimum : message clair sur `CHALLENGE_REQUIRED`, `device_id`) |
| Release v2.28.0 (PR #44, tag, GitHub Release Latest) | 2026-11-30 | 2026-11-30 | Fusionnée `c3e9a37` |
| Déploiement prod en `observe` | 2026-11-30 22:27 | 2026-11-30 22:27 | `/health` 2.28.0, aucune erreur |
| Bascule prod `RISK_MODE=enforce` (widget : hostname `journauxdebord.com`, mode Managed) | 2026-11-30 22:31 | 2026-11-30 22:31 | `/health` OK, `.env` serveur vérifié, aucune erreur |

Phase 3 terminée (#541). Test de bout en bout en prod (défi armé sur un compte réel, widget sur cmem-web) proposé, en attente du choix d'un compte.

### Reste à faire (après phase 3)

- Clients Flutter (puzzle, kestyon, jesaisquand, XMGame) : suivre les directives #578 à #581 ; d'ici là, un usager défié y voit un 429 générique (rare hors attaque).
- Phase 5 : défi CAPTCHA sur `/users/register` (les limites d'inscription y restent un refus 429 franc).

## Phase 5, itération 3 — défi CAPTCHA sur `/users/register`

- Début : 2026-12-01 ; tâche cmem #550.
- Décisions (utilisateur) : seuils de défi 3 inscriptions par IP et 30 au total sur 1 h (sous les limites dures 10 et 100) ; directive vers jdb, qui appelle `/users/register`.
- Choix : `send-code` n'est pas défié pour un courriel inconnu (un défi réservé aux courriels inconnus révélerait qu'un compte n'existe pas) ; il garde le refus silencieux et le tri par courriel de la phase 2. Seuils dev : 300 par IP et 800 au total (`.env` local et `private/utilitaires/.env.dev.online`), sous les limites dures de dev (500 et 1000).

### Critères d'acceptation

1. `verdictSignup()` : `drop` au-delà des limites `SIGNUP_MAX_*`, `challenge` au-delà des seuils `SIGNUP_CHALLENGE_*`, 0 = désactivé, `ENABLE_RATE_LIMITING=false` = `allow`.
2. `finalVerdict()` : `observe` laisse passer `challenge` sans appeler Turnstile ; en `enforce`, un jeton valide ou Turnstile indisponible donne `allow`, un jeton invalide ou absent donne `challenge` ; `drop` n'est jamais levé.
3. `.env.example` documente `SIGNUP_CHALLENGE_PER_IP_HOUR=3` et `SIGNUP_CHALLENGE_GLOBAL_HOUR=30`.
4. HTTP `register` : sans jeton ou avec un jeton invalide → 429 `CHALLENGE_REQUIRED` + `site_key`, aucun compte ; jeton valide ou Turnstile indisponible → 201 ; limite dure → 429 `RATE_LIMIT_EXCEEDED` même avec un jeton valide.

### Étapes

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Tests en échec (`private/tests/test_signup_captcha.php`) | 2026-12-01 | 2026-12-01 | 40 % : méthodes et variables absentes, register 201 au-delà du seuil de défi |
| Implémentation : `SignupGuardService::verdictSignup()`, `finalVerdict()`, `checkSignup()`, branchement dans `UserManagerController::register`, `environment.php`, `.env.example`, `.env` dev | 2026-12-01 | 2026-12-01 | En processus : tout vert sauf HTTP (déploiement dev requis) |
| Déploiement dev (arbre de travail) | 2026-12-01 | 2026-12-01 | `test_signup_captcha` 100 % ; `test_signup_guard`, `test_users`, `test_auth_otp`, `test_auth_deferred_signup`, `test_captcha`, `test_auth_risk`, `test_access_approval`, `test_email_verification` verts |
| Docs API (`docs/docs-api/core/`), CHANGELOG | 2026-12-01 | 2026-12-01 | `captcha_token` sur register, contrat `CHALLENGE_REQUIRED` |
| Non-régression : suite complète (cible dev-cmem) | 2026-12-01 | 2026-12-01 | 3788/3788, 0 échec |
| Directive jdb #586 | 2026-12-01 | 2026-12-01 | Créée (`CHALLENGE_REQUIRED` sur le formulaire d'inscription) |
| Release v2.29.0 (PR #45, GitHub Release Latest), déploiement prod | 2026-12-01 14:11 | 2026-12-01 14:11 | `/health` 2.29.0, aucune erreur ; seuils par défaut 3 / 30 (`SIGNUP_CHALLENGE_*` absents de `.env.prod`), `RISK_MODE=enforce` |

### Suites

- Suivre la directive jdb #586 ; kestyon appelle aussi register (couvert par la directive #579).
- Fin de la phase 5 : 2026-12-01 (#550 close). Plan #538 : seule la phase 4 (Cloudflare, optionnelle, #542) reste ouverte.

## Clôture du plan

| Étape | Début | Fin | Résultat |
| - | - | - | - |
| Essai de bout en bout du défi d'inscription par jdb sur dev (directive #629, retour #631) | 2026-12-04 09:13 | 2026-12-04 09:20 | Compteur armé pour l'IP de test, inscription défiée réussie (compte de test supprimé), compteur désarmé |
| Phase 4 (Cloudflare en amont) | 2026-12-04 | 2026-12-04 | Non réalisée, décision de l'utilisateur : optionnelle, #542 annulée |
| Clôture du plan #538 et archivage dans `docs/archives/` | 2026-12-04 | 2026-12-04 | Plan terminé (phases 1, 2, 3, 5 en prod depuis v2.27.0 à v2.29.0) |
