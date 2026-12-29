# Decisions
Edit this file before starting. The agent follows these answers.

| # | Question | Current answer |
|---|---|---|
| 1 | Markets | India only. Tax and limits are settings |
| 2 | First client type | Retail, then wholesale, then manufacturing |
| 3 | Offline billing | No. Online only |
| 4 | Saving schemes, gold loan (girvi) | Not in version 1 |
| 5 | Tag printer and size | TSPL thermal printer via QZ Tray; 100 x 15 mm preset (change to the real stock) |
| 6 | Data migration | Excel import |
| 7 | Different roles per location | No. A user's roles apply to all assigned locations |
| 8 | Languages | English screens; optional second language on invoices |
| 9 | Time zone, financial year | Asia/Kolkata; April to March |

## Added during development
| Date | Question | Answer |
|---|---|---|
| 2026-12-26 | Local runtime without Docker (`P0.02`) | Run natively on Windows without Docker (`php artisan serve`, `php artisan queue:work`, `php artisan schedule:work`, `ng serve` proxy). Remove `P0.02` (Docker Compose) from Phase 0. |
| 2026-12-26 | Backend versions & queues/cache | Use local PHP 8.3 (with Laravel 13) and local MySQL 9.7 (`mysql-lts`). Use Laravel `database` queues and cache everywhere; drop Redis and Horizon requirements. |
| 2026-12-26 | Frontend versions & forms | Use local Node.js 22.15 and Angular 19 (`19.2.10`) with **Reactive Forms** (`@angular/forms`) instead of Signal Forms (which requires Angular 21+/22), and Karma/Jasmine or Vitest for unit tests. |
| 2026-12-26 | Agent helpers (`P0.07`) | Run Angular CLI MCP via `npx -y @angular/cli@21 mcp` (compatible with Node `22.15.0`) while keeping `frontend/` pinned to Angular 19 (`@angular/cli` 19 lacks `mcp`; `@angular/cli@latest` 22 requires Node `>=22.22.3`). Configure Laravel Boost (`laravel/boost` `^2.11`) for MCP and on-demand skills only (no always-on guidelines), and keep MCP configs inside the repo (`.mcp.json`, `backend/boost.json`, `.agents/plugins/jewellery-erp-mcp/`). |
