# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

### Dev server

```bash
composer serve
# → php -S localhost:8080 index.php
```

### Tests

Run a single module:

```bash
php private/tests/test_access.php
php private/tests/test_access_approval.php
php private/tests/test_account_deletion.php
php private/tests/test_ai_summarize.php
php private/tests/test_ai_budget.php
php private/tests/test_app_links.php
php private/tests/test_app_links_backfill.php
php private/tests/test_app_words.php
php private/tests/test_assistant.php
php private/tests/test_assistant_smtp.php
php private/tests/test_assistant_daily_summary.php
php private/tests/test_auth_otp.php
php private/tests/test_auth_otp_send_failure.php
php private/tests/test_auth_device_id.php
php private/tests/test_auth_constant_time.php
php private/tests/test_auth_deferred_signup.php
php private/tests/test_auth_risk.php
php private/tests/test_signup_guard.php
php private/tests/test_signup_captcha.php
php private/tests/test_auth_test_code.php
php private/tests/test_booking.php
php private/tests/test_calendars.php
php private/tests/test_calendar_hidden.php
php private/tests/test_captcha.php
php private/tests/test_carte_ouverte.php
php private/tests/test_carte_travaux.php
php private/tests/test_contacts.php
php private/tests/test_contacts_e2e.php
php private/tests/test_contacts_messages.php
php private/tests/test_contacts_interactions.php
php private/tests/test_contacts_opportunites.php
php private/tests/test_cors_e2e_account.php
php private/tests/test_cron_db_unavailable.php
php private/tests/test_email_verification.php
php private/tests/test_entrypoints.php
php private/tests/test_files.php
php private/tests/test_files_accessibility.php
php private/tests/test_files_types.php
php private/tests/test_freebusy_multi_members.php
php private/tests/test_group_modules.php
php private/tests/test_groups.php
php private/tests/test_ics_email_notifications.php
php private/tests/test_ics_email_recurring_reminders.php
php private/tests/test_ics_freebusy_recurrence.php
php private/tests/test_ics_generator_uid_dtstamp.php
php private/tests/test_ics_journals_e2e.php
php private/tests/test_ics_null_erasure.php
php private/tests/test_ics_occurrences_end_date_bound.php
php private/tests/test_ics_occurrences_exceptions_by_date.php
php private/tests/test_ics_occurrences_expand.php
php private/tests/test_ics_tags.php
php private/tests/test_ics_todos_e2e.php
php private/tests/test_items.php
php private/tests/test_jesaisquand.php
php private/tests/test_jesaisquand_regles.php
php private/tests/test_kestyon_tags.php
php private/tests/test_kestyon_upload.php
php private/tests/test_links.php
php private/tests/test_links_ged.php
php private/tests/test_maintenance.php
php private/tests/test_mcp.php
php private/tests/test_mcp_oauth.php
php private/tests/test_mcp_cimd.php
php private/tests/test_mcp_write.php
php private/tests/test_modules.php
php private/tests/test_notification_settings.php
php private/tests/test_module_grants.php
php private/tests/test_password_reset.php
php private/tests/test_payment_removal.php
php private/tests/test_pomo.php
php private/tests/test_pomo_sync.php
php private/tests/test_pomodoro_counters.php
php private/tests/test_pseudo.php
php private/tests/test_public.php
php private/tests/test_projets.php
php private/tests/test_projets_e2e.php
php private/tests/test_projets_casing.php
php private/tests/test_push.php
php private/tests/test_reminders.php
php private/tests/test_reminders_cron.php
php private/tests/test_reminders_text.php
php private/tests/test_reminders_deprecations_removed.php
php private/tests/test_puzzle_admin.php
php private/tests/test_puzzle_free_access.php
php private/tests/test_puzzle_share.php
php private/tests/test_puzzle_shared_link.php
php private/tests/test_puzzle_shared_blocks.php
php private/tests/test_quiz.php
php private/tests/test_quiz2.php
php private/tests/test_quiz3.php
php private/tests/test_quiz_timer.php
php private/tests/test_resource_caps.php
php private/tests/test_secret_admin.php
php private/tests/test_stats.php
php private/tests/test_support.php
php private/tests/test_tags.php
php private/tests/test_task_minutes.php
php private/tests/test_time_sessions.php
php private/tests/test_traque.php
php private/tests/test_traque_rest.php
php private/tests/test_traque_roles.php
php private/tests/test_traque_admin.php
php private/tests/test_traque_gm.php
php private/tests/test_traque_combat.php
php private/tests/test_users.php
php private/tests/test_user_export.php
php private/tests/test_user_e2e_key.php
php private/tests/test_user_timezone.php
```

Run all tests:

```bash
php private/tests/run_all_tests.php
```

Tests execute real HTTP requests via cURL against a running server. Each test file includes `private/tests/test_new_base.php` for shared helpers (`callNewApi`, `testNewResult`, `printNewSection`).

### Database initialization

```bash
mysql -u root -p < docs/v-2-42-0/build_DB-v-2.42.0.sql
```

## Architecture

This is a **modular REST API** built in PHP 8.3+ on a custom micro-framework (no Laravel/Symfony). All requests enter via `index.php`, which bootstraps the app and delegates to a `Router` instance.

### Boot sequence

`index.php` → `src/auth_groups/loader.php` (validates .env, creates runtime dirs, loads plugins) → `PluginManager` (registers plugin routes) → `Router` (dispatches request)

### Module layout

Each module lives under `src/` and follows the same internal pattern:

```tree
src/<module>/
  Controllers/   # Request handlers
  Models/        # PDO queries
  Services/      # Business logic
  Routing/       # Route registration
```

| Module | Namespace | Purpose |
| - | - | - |
| `src/auth_groups/` | `AuthGroups\` | Core: users, JWT auth, groups, files, tags, webhooks, cross-entity links (`/links`), shared app support (`/support`) |
| `src/ics/` | `ICS\` | CalDAV/ICS calendar sync (RFC 5545) |
| `src/jesaisquand/` | `Jesaisquand\` | « Je sais quand » — card decks, server-authoritative turn-based multiplayer (guest player tokens), admin card illustration/credit |
| `src/quiz/` | `Quiz\` | Real-time quiz sessions with participant tokens |
| `src/items/` | `Items\` | Generic item manager — private / public / shared |
| `src/contacts/` | `Contacts\` | Contacts pillar — CRUD `/contacts`, vCard 4.0 import/export, `max_contacts` cap, CRM interactions and `/opportunites` pipeline |
| `src/projets/` | `Projets\` | Project management — tasks, hierarchy, dependencies, JSON round-trip, .ics export |
| `src/booking/` | `Booking\` | Public booking — host slot page, materialized zones, token-based cancellation |
| `src/carte_ouverte/` | `CarteOuverte\` | Carte ouverte — public `/carte/couches` (provenance), `/carte/fiche` (point × 5 "terrain" layers, MariaDB spatial + PHP point-in-polygon, road works within 500 m, PQI projects by municipality) and `/carte/travaux` (raw GeoJSON), CLI import per municipality, cron ingestion of 6 road-works sources + PQI (`import_travaux.php`), coordinates never logged |
| `src/app_words/` | `AppWords\` | Shared validated word lists per app (Wondloop « Mot du jour ») — public `GET/POST /apps/{app}/words` (ETag/304, guest adds re-verified on Wiktionary, rate-limited), admin block/purge |
| `src/pomo/` | `Pomo\` | Pomodoro PWA backend — support form, sessions/tasks/settings sync |
| `src/puzzle/` | `Puzzle\` | Collaborative puzzle with pick/drop mechanics |
| `src/access/` | `Access\` | Approval-based access: account status, invitations, module grants, resource caps, AI budget, `/v2/access/status` |
| `src/mcp/` | `Mcp\` | MCP server for Claude — `POST /mcp` (stateless JSON-RPC, read tools over calendars owned + shared, recurrence-expanded events, calendar and project tasks, cross-entity links ; write tools for events (whole series or one occurrence), calendar and project tasks under `calendar.write` / `tasks.write`, audited in `mcp_audit`), `mcp` module grant, per-user rate limit ; OAuth 2.1 authorization server (`/.well-known/*`, `/oauth/register` + CIMD URL client_ids, `/oauth/authorize`, `/oauth/token`, `/oauth/revoke`, `/oauth/clients`), dev JWT outside production |
| `src/assistant/` | `Assistant\` | Claude chat assistant — `/assistant/*` (JSON/SSE chat, history, Loi 25 consent, task/reminder tools, PENDING delete confirmation), shared AI budget, per-user SMTP for reminder emails (`/assistant/smtp`) |
| `src/traque/` | `Traque\` | Game plugin: combat, monsters, OSM biomes, achievements, minimum age at character creation, admin of players and monsters, game master profile and sector |
| `src/webdevice/` | `WebDevice\` | Device registration (Android, web, Windows) — `/v2/devices/*`, device_token, pseudonym |
| `src/push/` | `Push\` | Web Push (VAPID) — `/push/*`, subscriptions per device, prefs per account, send cron |
| `src/notifications/` | *(scripts)* | Email notification scripts (no routing) |
| `src/cron/` | *(scripts)* | Backup cron scripts (no routing) |
| `src/Core/` | `Core\` | `PluginInterface`, `PluginManager`, `AbstractPlugin` |

Plugins are activated in `.env` and loaded dynamically; they register their own routes through `PluginManager`.

### Authentication

JWT (HS256, 15-day expiry) + OTP (email codes). Anti-brute-force: 5 attempts per 10 min per email+IP. Rate limiting: 60 req/min (configurable). Device tokens enable persistent login.

### Response format

All endpoints return:

```json
{ "success": bool, "message": "...", "data": {}, "errors": [] }
```

Standard HTTP codes used: 200, 201, 401, 403, 404, 409, 422, 429.

### Configuration

All settings live in a single `.env` file (see `.env.example` for the full 170+ variable reference). `src/auth_groups/loader.php` validates required keys on startup.

## Conventions

- Namespaces: PascalCase matching module name (e.g., `AuthGroups\Controllers\UserController`)
- Methods: camelCase; DB columns: snake_case
- SQL via PDO with prepared statements — no ORM
- API docs per module: `docs/docs-api/<module>/GUIDE.md` and `docs/docs-api/<module>/API_*_ENDPOINTS.json`, indexed in `docs/entrypoints.md` (keep the index in sync)
- Version history: `CHANGELOG.md`; project roadmap: `docs/PLAN_GLOBAL_CMEM2.md`

## SQL migrations

- Pending migrations (between releases) go in `docs/` as `YYYYMMDD_description.sql`.
- **Never modify** a `build_DB-v-x-x-x.sql` that belongs to an already-released version.
- At the next version bump: integrate the pending `docs/*.sql` files into the new `build_DB-v-x-x-x.sql`, then move those files into `docs/v-x-x-x/`.

## Cross-Project Directives & Plans

- Before implementing changes that span multiple projects or have architectural implications, present a plan for approval FIRST. Do not apply DB migrations, code changes, or commits to production without explicit confirmation.
- When a user says 'pas le bon chemin' or rejects an approach, immediately revert all related commits before proposing a new direction.

## Personal Data & Memory

- Never auto-fill contact info, emails, or personal identifiers from MEMORY.md or persistent memory into public-facing pages, docs, or code. Always ask the user what value to use.

## Git & Release Discipline

- Never use `git add -f` to bypass .gitignore. If a file seems needed, ask the user.
- Do not create git tags until the corresponding PR is merged.
- Do not commit/push until tests pass locally; for PHP backend always run the full test suite before commit.

## Windows / File Editing

- Files in this environment use CRLF line endings. If the Edit tool fails, fall back to PowerShell line-by-line replacement rather than retrying Edit.

## Changelog Workflow

- After every user-visible change, update CHANGELOG.md before committing. Inspect git history if unsure what to include. Disable MD013 (line length) rather than wrapping changelog entries.
