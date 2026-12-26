# Phase 0: setup and prototype
Read: 01, 02, 03, 12, 14.

- [ ] P0.01 Git repository, folder layout, .gitignore, .editorconfig
- [ ] P0.02 Docker Compose for development: nginx, PHP 8.4, MySQL 8.4, Redis, Horizon, scheduler
- [ ] P0.03 Laravel 13 app in `backend/` with Pest, Pint, Larastan; health endpoint
- [ ] P0.04 Angular 22 app in `frontend/` with SCSS, ESLint, Vitest, Playwright
- [ ] P0.05 Frontend calls the health endpoint through a proxy; Sanctum cookie setup
- [ ] P0.06 CI workflow: lint, tests, build
- [ ] P0.07 Agent helpers: Laravel Boost in `backend/` (`composer require laravel/boost --dev`,
      `php artisan boost:install`) and the Angular CLI MCP server (`ng mcp`). Keep this project's
      rules intact and total always-on rules small
- [ ] P0.08 Clickable prototype with design tokens: shell, login, list page, billing screen
      (static data)
- [ ] P0.09 Write setup and run commands into AGENTS.md "Commands" and README.md

Done when: a fresh clone starts with the documented commands, CI is green, and the owner has
approved the prototype screens.
Human tasks: confirm docs/DECISIONS.md; test the real tag printer and scale with QZ Tray.
