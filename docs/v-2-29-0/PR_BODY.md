# Release v2.29.0 — cmem2_API

## Résumé

Prépare la release `v2.29.0` de **cmem2_API** : défi CAPTCHA Cloudflare Turnstile sur
`POST /users/register` (plan login-bot-defense phase 5, task #550).

- `SignupGuardService::verdictSignup()` : `allow` / `challenge` / `drop`. Seuils de défi
  `SIGNUP_CHALLENGE_PER_IP_HOUR` (3) et `SIGNUP_CHALLENGE_GLOBAL_HOUR` (30) sur 1 h, sous les
  limites dures `SIGNUP_MAX_*` (10 et 100).
- En `RISK_MODE=enforce` : `429 CHALLENGE_REQUIRED` + `site_key`, levé par un `captcha_token`
  valide (échec ouvert si Turnstile est injoignable). Les limites dures restent un
  `RATE_LIMIT_EXCEEDED`, jeton ou non.
- `send-code` inchangé (refus silencieux, pour ne pas révéler qu'un courriel est inconnu).
- Clôture de la phase 2 (#540) dans le journal d'implantation.

Aucune migration. Nouvelles variables facultatives : `SIGNUP_CHALLENGE_PER_IP_HOUR`,
`SIGNUP_CHALLENGE_GLOBAL_HOUR`.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.29.0] — 2026-12-01`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `docs/v-2-29-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-29-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] `PLAN_*.md` associés : `PLAN_login-bot-defense*.md` restent dans `docs/` (phase 4 encore
      ouverte)
- [x] Tests : suite complète 3788/3788 sur dev (`test_signup_captcha.php` 100 %)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [x] Migrations SQL appliquées : aucune
- [ ] Endpoint `/health` répond `version: 2.29.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.29.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
