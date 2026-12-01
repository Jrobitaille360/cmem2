# Release v2.28.0 — cmem2_API

## Résumé

Prépare la release `v2.28.0` de **cmem2_API** : défi CAPTCHA Cloudflare Turnstile sur les
verdicts « challenge » du tri de risque (plan login-bot-defense phase 3, task #541).

- `CaptchaService` : vérification `siteverify`, appelée seulement sur un défi appliqué ; échec
  ouvert si Cloudflare est injoignable ; simulation réservée au développement.
- `captcha_token` accepté sur login, send-code, restore-account, request-password-reset et
  resend-verification-email ; `429 CHALLENGE_REQUIRED` porte `errors.site_key`.
- Un jeton valide ne lève jamais un `RATE_LIMIT_EXCEEDED`.
- dev : le code OTP fixe n'exempte plus send-code du tri de risque (#573).

Aucune migration. Nouvelles variables : `TURNSTILE_SECRET`, `TURNSTILE_SITE_KEY`,
`CAPTCHA_SIMULATION`.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.28.0] — 2026-11-30`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `docs/v-2-28-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-28-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] `PLAN_*.md` associés : `PLAN_login-bot-defense*.md` restent dans `docs/` (phases 4 et 5
      encore ouvertes)
- [x] Tests : suite complète 3756/3756 sur dev (`test_captcha.php` 42/42)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [x] Migrations SQL appliquées : aucune
- [ ] Endpoint `/health` répond `version: 2.28.0`
- [ ] Bascule `RISK_MODE=enforce` (voir `docs/v-2-28-0/2.28.0_PRODUCTION.md`)

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, tagger le commit :
  `git tag -a v2.28.0 -m "Release v2.28.0"` puis `git push origin v2.28.0`.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
