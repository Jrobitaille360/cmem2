# RELEASE NOTES — cmem2_API v2.28.0

## Description courte

Sous une attaque de robots, la connexion peut maintenant exiger une vérification CAPTCHA
(Cloudflare Turnstile) au lieu de bloquer : les vrais usagers passent, les robots non.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- Défi CAPTCHA Cloudflare Turnstile sur la connexion, l'envoi de code, la restauration de
  compte, la réinitialisation du mot de passe et le renvoi du courriel de vérification,
  quand un courriel est visé par trop de tentatives (`429 CHALLENGE_REQUIRED`, champ
  `captcha_token`).
- Si Cloudflare est injoignable, la requête passe (échec ouvert).

### Modifié

- La production passe en mode `enforce` après le déploiement : le défi est réellement exigé.
  cmem_web le gère depuis sa v1.27.0 ; les autres clients ont reçu une directive.
- dev : le code OTP fixe n'exempte plus l'envoi de code du défi, pour que les clients
  puissent le tester.

### Corrigé

- Aucun.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

## Instructions de déploiement rapides

```bash
# Tag Git
git tag -a v2.28.0 -m "Release v2.28.0"
git push origin v2.28.0

# GitHub Release (sans artefacts joints)
gh release create v2.28.0 \
  --title "v2.28.0" \
  --notes-file docs/v-2-28-0/RELEASE_NOTES.md \
  --draft
```

Voir `docs/v-2-28-0/2.28.0_PRODUCTION.md` pour la checklist complète (déploiement en
`observe`, puis bascule `enforce`).
