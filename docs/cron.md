# Tâches Cron — cmem2_API

Snapshot du crontab serveur (`lmdkhdg5@15.235.14.237:27`), relevé le 2026-12-06 (`MAILTO` et `SHELL=/bin/bash` en tête ; copie `~/carte_donnees/crontab.bak-20261206` avant l'ajout des limites).

## Tâches actuelles

| Minute | Heure | Jour | Mois | Jour sem. | Commande |
| - | - | - | - | - | - |
| 0 | 2 | * | * | * | `/usr/local/bin/php /home/lmdkhdg5/cmem2.journauxdebord.com/src/cron/backup/run_all.php >> /home/lmdkhdg5/logs/cron_backup.log 2>&1` |
| * | * | * | * | * | `/usr/local/bin/php /home/lmdkhdg5/cmem2.journauxdebord.com/src/notifications/send_email_notifications.php >> /home/lmdkhdg5/logs/notifications-$(date +\%Y-\%m-\%d).log 2>&1` |
| 5 | 0 | * | * | * | `find /home/lmdkhdg5/logs/ -name "notifications-*.log" -mtime +2 -delete` |
| 0 | 3 | * | * | * | `/usr/local/bin/php /home/lmdkhdg5/cmem2.journauxdebord.com/src/cron/maintenance.php >> /home/lmdkhdg5/logs/maintenance-$(date +\%Y-\%m-\%d).log 2>&1` |
| 5 | 3 | * | * | * | `find /home/lmdkhdg5/logs/ -name "maintenance-*.log" -mtime +7 -delete` |
| */5 | * | * | * | * | `/usr/local/bin/php /home/lmdkhdg5/cmem2.journauxdebord.com/src/push/send_push_notifications.php >> /home/lmdkhdg5/logs/push-$(date +\%Y-\%m-\%d).log 2>&1` |
| 0 | 4 | * | * | * | `/usr/local/bin/php /home/lmdkhdg5/cmem2.journauxdebord.com/src/cron/booking_regenerate.php >> /home/lmdkhdg5/logs/booking-$(date +\%Y-\%m-\%d).log 2>&1` |
| 15 | 4 | 5 | * | * | `cd /home/lmdkhdg5/dev-cmem2.journauxdebord.com && /usr/local/bin/php src/carte_ouverte/cli/import_couches.php --limites --dir=/home/lmdkhdg5/carte_donnees/limites --telecharger-meq >> /home/lmdkhdg5/logs/carte_limites_dev.log 2>&1` |
| 45 | 4 | 5 | * | * | `cd /home/lmdkhdg5/cmem2.journauxdebord.com && /usr/local/bin/php src/carte_ouverte/cli/import_couches.php --limites --dir=/home/lmdkhdg5/carte_donnees/limites --telecharger-meq >> /home/lmdkhdg5/logs/carte_limites_prod.log 2>&1` |

## Notes

- Le lock file (`sys_get_temp_dir() . '/cmem2_maintenance.lock'`) empêche une exécution
  concurrente si les deux créneaux se chevauchaient dans le temps — pas le cas ici (`0 3` et
  `25 3` sont séquentiels), donc les deux tournent bien l'une après l'autre, en double.
- `notifications/send_email_notifications.php` tourne **chaque minute** sur prod (plus sur dev) — ce
  n'est pas un cron cmem2_API géré via `src/cron/maintenance.php`, à ne pas confondre.
- Référence complète du script maintenance : `src/cron/maintenance.php` (en-tête du fichier).

## Rappels unifiés — courriel et push (#487)

Depuis v2.22.0, `send_email_notifications.php` (canal `EMAIL`, chaque minute) et
`src/push/send_push_notifications.php` (canal `DISPLAY`, toutes les 5 minutes) sont de simples
enveloppes du cron unifié `src/notifications/send_reminders.php`. La crontab ne change pas.

La sélection lit directement `notifications` de chaque élément (sinon le défaut du type,
`notification_defaults`) ; les occurrences des séries sont traitées une à une, dans le fuseau de
l'événement. L'idempotence repose sur `reminder_log`. L'ancienne file `email_notification_queue`
(planification `--plan-only`, `--horizon`) est supprimée depuis v2.26.0 (#497) ; ces options sont
sans effet.

```bash
php src/notifications/send_email_notifications.php --dry-run   # liste les envois courriel dus, n'écrit rien
php src/notifications/send_reminders.php --dry-run --verbose   # tous canaux
```

Panne de la base (connexion refusée, « MySQL server has gone away », coupure de l'hébergeur) :
le passage s'arrête avec la ligne « Base de données indisponible — reprise au prochain passage »
et un `WARNING` « Cron rappels — base de données indisponible » dans `logs/app-*.log`, sans trace
(task #532). Le passage suivant envoie les rappels restés dans la tolérance (60 minutes ; 7 jours
pour `contact_followup`) : une panne plus courte ne fait perdre aucun rappel. Les autres erreurs
restent des `ERROR` « Cron rappels — erreur fatale » avec trace.

## Roulement d'horizon booking (réservation publique)

`src/cron/booking_regenerate.php` — pour chaque `booking_pages.active = 1`, régénère les zones
non réservées futures sur l'horizon configuré (même moteur que `PUT /booking/page`) et resynchronise
contre le calendrier courant de l'hôte. Les zones réservées ne sont jamais touchées.

**Installée sur le crontab prod le 2026-08-14** :

```cron
0 4 * * * /usr/local/bin/php /home/lmdkhdg5/cmem2.journauxdebord.com/src/cron/booking_regenerate.php >> /home/lmdkhdg5/logs/booking-$(date +\%Y-\%m-\%d).log 2>&1
```

Pas d'entrée sur dev-cmem2 — aucune page de réservation active n'y tourne en continu, la
régénération manuelle (`PUT /booking/page`) suffit pour les tests.

Exécution manuelle (vérification) :

```bash
php src/cron/booking_regenerate.php
```

## Purge des comptes supprimés (Loi 25)

L'effacement physique des comptes au-delà du délai de grâce (`ACCOUNT_PURGE_GRACE_DAYS`, 30 jours)
est une tâche de `maintenance.php` — **aucune entrée crontab supplémentaire n'est requise**.

Le script `src/cron/purge_accounts.php` permet de la déclencher seule, pour vérification ou
exécution manuelle :

```bash
php src/cron/purge_accounts.php --dry-run   # compte sans rien supprimer
php src/cron/purge_accounts.php             # exécution réelle
php src/cron/purge_accounts.php --user=78   # un seul compte (délai de grâce quand même exigé)
php src/cron/purge_accounts.php --json      # rapport machine
```

> Avant la première exécution réelle en production, lancer `--dry-run` : la purge traitera d'un
> seul coup tous les comptes soft-deleted de plus de 30 jours accumulés jusque-là.

## Limites administratives carte_ouverte (#652)

Le 5 de chaque mois, dev à 04:15 puis prod à 04:45 : `import_couches.php --limites --telecharger-meq`
télécharge les 3 fichiers de territoires scolaires du MEQ (données Québec, mis à jour chaque mois)
dans `~/carte_donnees/limites/`, met à jour leur provenance dans son `couches.json`, puis
réimporte les 5 découpages (≈ 25 s, 335 Mo). Les copies SDA (régions, MRC, municipalités) du même
dossier ne changent pas : leur mise à jour passe par un nouveau dépôt de carte_ouverte.

- Journaux : `~/logs/carte_limites_dev.log`, `~/logs/carte_limites_prod.log` (ajout, sans rotation :
  quelques lignes par mois).
- Échec (téléchargement, fichier invalide) : sortie 1, transaction annulée, données inchangées.
- Relance manuelle : même commande, depuis le dossier de l'app cible (son `.env`).

## Travaux routiers et PQI carte_ouverte (#670)

> **À installer** (pas encore dans le crontab réel) : lignes prévues ci-dessous, à ajouter au
> crontab avec la mise en production de la phase 9. Dev d'abord, prod ensuite.

`import_travaux.php` télécharge et remplace chaque source (voir
[GUIDE carte_ouverte](docs-api/carte_ouverte/GUIDE.md#travaux-et-pqi-ingestion-planifiée)).
Durée totale ≈ 8 s (Laval, 42 Mo, ≈ 4 s), mémoire < 512 Mo.

| Minute | Heure | Jour | Mois | Jour sem. | Commande (`$APP` = dossier de l'app, `$L` = `/home/lmdkhdg5/logs`) |
| - | - | - | - | - | - |
| 10 | * | * | * | * | dev : `cd $APP && php src/carte_ouverte/cli/import_travaux.php --source=mtmd,quebec,saguenay >> $L/carte_travaux_dev-$(date +\%Y-\%m-\%d).log 2>&1` |
| 20 | 5 | * | * | * | dev : `… --source=montreal,laval,trois_rivieres >> (même journal)` |
| 30 | 5 | * | * | 1 | dev : `… --source=pqi >> (même journal)` |
| 40 | * | * | * | * | prod : `cd $APP && php src/carte_ouverte/cli/import_travaux.php --source=mtmd,quebec,saguenay >> $L/carte_travaux_prod-$(date +\%Y-\%m-\%d).log 2>&1` |
| 50 | 5 | * | * | * | prod : `… --source=montreal,laval,trois_rivieres >> (même journal)` |
| 0 | 6 | * | * | 1 | prod : `… --source=pqi >> (même journal)` |
| 15 | 7 | * | * | * | prod : `cd $APP && out=$(php src/carte_ouverte/cli/import_travaux.php --surveiller) \|\| echo "$out"` |
| 10 | 0 | * | * | * | `find $L -name "carte_travaux_*.log" -mtime +7 -delete` |

- Surveillance : `--surveiller` journalise un avertissement (journal de l'API) et sort en `3`
  pour toute source sans ingestion réussie depuis 48 h (PQI : 8 jours). La ligne de prod
  n'écrit rien quand tout va bien : en cas d'alerte, la sortie part par courriel (`MAILTO`).
- Échec d'une source : sortie 1, ses données et sa date restent ; les autres sources de la
  même ligne sont quand même ingérées.
- Relance manuelle : `import_travaux.php --source=<id>` (ou `--toutes`) depuis le dossier de
  l'app cible.
