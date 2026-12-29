# Phase 0: setup and prototype
Read: 01, 02, 03, 12, 14.

- [x] P0.01 Git repository, folder layout, .gitignore, .editorconfig
- [x] P0.03 Laravel 13 app in `backend/` with Pest, Pint, Larastan; health endpoint
- [x] P0.04 Angular 19 app in `frontend/` with SCSS, ESLint, unit tests (Karma/Jasmine or Vitest), Playwright
- [x] P0.05 Frontend calls the health endpoint through a proxy; Sanctum cookie setup
- [x] P0.06 CI workflow: lint, tests, build
- [x] P0.07 Agent helpers: Laravel Boost in `backend/` (`composer require laravel/boost --dev`,
      `php artisan boost:install`) and the Angular CLI MCP server (`ng mcp`). Keep this project's
      rules intact and total always-on rules small
- [x] P0.08 Clickable prototype with design tokens: shell, login, list page, billing screen
      (static data)
- [x] P0.09 Write setup and run commands into AGENTS.md "Commands" and README.md

Done when: a fresh clone starts with the documented commands, CI is green, and the owner has
approved the prototype screens.
Human tasks: confirm docs/DECISIONS.md; test the real tag printer and scale with QZ Tray.
Note: P0.02 (Docker Compose) was removed per docs/DECISIONS.md (2026-12-26) to run natively without Docker.
