# Security, testing, deployment

## Security
Sanctum cookie auth with CSRF, TOTP two-factor, password policy, login rate limit, session
timeout, optional IP and hour limits, HTTPS only, encrypted sensitive columns, validated uploads
(type and size), no secrets in the repository, dependency audit in CI (composer and npm).

## Tests
- Unit: every example in docs/07
- Feature: the five access tests in docs/05 for every endpoint
- Concurrency: two sales of one tag; double submit with the same idempotency key
- Integrity: balances equal movements; journals balance; cancel restores balances
- End to end (Playwright): login, tag, bill with old gold, print preview, return, day close

## CI
Lint, static analysis, backend tests on MySQL (not SQLite), frontend tests, production build.

## Deployment (per business)
Native server/VM services (or optional reverse proxy): web server, PHP-FPM, MySQL, database queue worker (`queue:work`), scheduler (`schedule:run`); Chromium available to the PDF
worker. Scripts in `docker/scripts` (if added for server automation): provision client, backup, restore, update (backup, migrate,
health check, roll back). Releases go demo -> pilot -> all clients.

## Backups and monitoring
Daily full backup plus binary logs, off-server encrypted copy, monthly restore test.
Health endpoint, error tracking, disk and queue alerts, log rotation.

## Targets
Tag scan under 1 s, invoice save under 2 s, with 200,000 tags and 1,000,000 movements.
