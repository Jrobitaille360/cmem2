# PLAN — Défense du login contre les bots : implantation

<!-- markdownlint-disable MD013 -->

- Plan : [PLAN_login-bot-defense.md](PLAN_login-bot-defense.md)
- Tâches cmem : #538 (plan), #539 (phase 1)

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
