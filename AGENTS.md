# Jewellery ERP: agent rules

## Project
Web ERP for jewellery retailers, wholesalers and manufacturers. SaaS, but every business gets its
own installation (own database, files, containers). One codebase for all. India first
(INR, grams, GST, HUID). Open choices and their current answers are in `docs/DECISIONS.md`.

## Stack
- Backend: PHP 8.3, Laravel 13, MySQL 9.7 (local), database queues and cache, Sanctum,
  spatie/laravel-permission, Pest, Pint, Larastan
- Frontend: Angular 19 (standalone, zoneless, OnPush, signals, Reactive Forms), Angular CDK,
  AG Grid Community, SCSS design tokens, Karma/Jasmine or Vitest, Playwright
- Excel: Laravel Excel. PDF: Browsershot (headless Chromium). Printing and scale: QZ Tray
- Run: Native local development (no Docker)

Before adding any package, check that it supports these versions and say why it is needed.
If a pinned version cannot be used, stop and ask.

## Layout
`backend/` Laravel API, `frontend/` Angular app, `docker/`, `docs/` specifications.

## Read before you work
| Task touches | Read |
|---|---|
| Anything new | docs/01-product.md, docs/02-architecture.md |
| Any code | docs/03-coding-standards.md |
| Tables, migrations | docs/04-data-model.md |
| Users, roles, locations, departments, cost | docs/05-access-control.md |
| Flows, approvals, custom fields, numbering | docs/06-configuration.md |
| Weight, purity, price, tax | docs/07-jewellery-rules.md |
| Stock or money movement | docs/08-stock-accounting.md |
| A business module | docs/09-modules.md |
| Invoice or tag design, printing | docs/10-designers.md |
| Reports, import, export | docs/11-reports-import-export.md |
| Any screen | docs/12-ui-design.md |
| GST, PAN, cash, HUID | docs/13-compliance-india.md |
| Security, tests, deployment | docs/14-security-testing-deploy.md |

## Rules that must never be broken
1. Work on ONE task at a time from the current phase file in `docs/phases/`.
2. Only `StockService` changes stock. Only `AccountingService` writes journals.
   Only `MetalLedgerService` writes metal balances.
3. Posting a document writes all its effects in one database transaction.
4. Posted documents are never edited or deleted. Cancel by reversal.
5. No floating point for money, weight, purity or rate. Use DECIMAL columns and decimal math.
   The API sends these values as strings.
6. The server calculates prices, weights and tax. The frontend only displays them.
7. Every scoped query is limited to the user's location and department pairs. No user context
   means no rows. Queued jobs must receive the user context.
8. Cost data never leaves the server unless the user has `cost.view`.
9. Every endpoint has authentication, permission check, validation and tests.
10. No code for one client. Differences between businesses are configuration.
11. Tax rates and legal limits come from dated settings, never constants.
12. Never commit secrets or read production data. Never run destructive commands
    (database wipe outside local, force push, mass delete) without asking.
13. If the specification is unclear or two files disagree, ask. Record the answer in
    `docs/DECISIONS.md`. Do not invent business or tax rules.

## Definition of done
- Code and tests written; backend and frontend tests and linters pass (show the output)
- Migrations run up and down cleanly
- Permission, location/department scope and cost visibility handled and tested
- Screen works for loading, empty, error and no-permission states
- Task ticked in the phase file and a short line added to `docs/PROGRESS.md`

## Commands
- **Setup (`backend/`)**: `composer install`; copy `.env.example` -> `.env` and `.env.testing.example` -> `.env.testing`; create MySQL DBs `jewellery_erp` & `jewellery_erp_test`; `php artisan key:generate`; `php artisan key:generate --env=testing`; `php artisan migrate`
- **Setup (`frontend/`)**: `npm ci`; `npx playwright install chromium`
- **Dev (native)**: `backend/`: `php artisan serve --host=127.0.0.1 --port=8000`, `php artisan queue:work`, `php artisan schedule:work`; `frontend/`: `npm start` (`http://127.0.0.1:4200` proxy -> `:8000`)
- **Backend checks (`backend/`)**: `composer lint` (Pint), `composer stan` (Larastan), `composer test` (Pest), `composer check` (all three), `composer audit --locked --no-interaction`
- **Migrations check (`backend/`)**: `php artisan migrate --env=testing --force`, `php artisan migrate:rollback --env=testing --force`, `php artisan migrate --env=testing --force`
- **Frontend checks (`frontend/`)**: `npm run lint`, `npm run test:ci`, `npm run build`, `npm run e2e` (live backend: `E2E_LIVE_BACKEND=1`), `npm audit --audit-level=high`
