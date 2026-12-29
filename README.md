# Jewellery ERP

Web ERP for Indian jewellery retailers, wholesalers, and manufacturers (INR, grams, GST, HUID). Runs natively in local development without Docker (see [docs/DECISIONS.md](docs/DECISIONS.md), [AGENTS.md](AGENTS.md), and [START-HERE.md](START-HERE.md)).

## Stack & Prerequisites

- **PHP 8.3** with extensions: `mbstring`, `xml`, `ctype`, `iconv`, `intl`, `pdo_mysql`, `bcmath`
- **Composer 2**
- **MySQL 9.7** running locally on `127.0.0.1:3306`
- **Node.js 22 LTS** & **npm**
- **Chromium / Chrome** (for Karma unit tests and Playwright E2E)

## Fresh-Clone Setup

### 1. Create local MySQL databases

```sql
CREATE DATABASE IF NOT EXISTS jewellery_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS jewellery_erp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Or from a terminal:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS jewellery_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE IF NOT EXISTS jewellery_erp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### 2. Backend (`backend/`)

```bash
cd backend
composer install
```

Copy environment files (adjust `DB_USERNAME` / `DB_PASSWORD` if your local MySQL root uses a password):

- **Bash (macOS / Linux / Git Bash)**:
  ```bash
  cp .env.example .env
  cp .env.testing.example .env.testing
  ```
- **Windows PowerShell**:
  ```powershell
  Copy-Item .env.example .env
  Copy-Item .env.testing.example .env.testing
  ```

Generate application keys and run migrations:

```bash
php artisan key:generate
php artisan key:generate --env=testing
php artisan migrate
php artisan migrate --env=testing
```

*(Note: avoid `composer setup`, which invokes Laravel's unused starter Vite npm build inside `backend/`.)*

### 3. Frontend (`frontend/`)

```bash
cd frontend
npm ci
npx playwright install chromium
```

## Running Locally (Native, No Docker)

Start the backend API and Angular dev server in separate terminals:

1. **Laravel API** (`backend/`):
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```
2. **Database queue worker** (`backend/`, needed for queued jobs/exports):
   ```bash
   php artisan queue:work
   ```
3. **Laravel scheduler** (`backend/`, needed for scheduled tasks):
   ```bash
   php artisan schedule:work
   ```
4. **Angular dev server** (`frontend/`):
   ```bash
   npm start
   ```
   Opens on `http://127.0.0.1:4200` (and `http://localhost:4200`), proxying `/api/*` and `/sanctum/*` to `http://127.0.0.1:8000` via `frontend/proxy.conf.mjs`.

### Key Local URLs (Phase 0)

- `/` — Home dashboard inside the App Shell (includes live Sanctum CSRF & `/api/v1/health` probe)
- `/login` — Staff login & 2FA TOTP prototype screen
- `/stock/tags` — Tagged stock AG Grid list prototype
- `/sales/billing` — Fast counter billing prototype (`F2`, `F4`, `F6`, `F8`, `F9`, `Esc`)
- `http://127.0.0.1:8000/api/v1/health` — Backend health check

## Lint, Tests & Builds

### Backend (`backend/`)

```bash
composer lint      # Pint code style check
composer stan      # Larastan static analysis (level 6+)
composer test      # Clear config cache + Pest unit/feature tests (MySQL)
composer check     # Runs lint + stan + test
composer audit --locked --no-interaction
```

Verify migrations run up and down cleanly on the testing database:

```bash
php artisan migrate --env=testing --force
php artisan migrate:rollback --env=testing --force
php artisan migrate --env=testing --force
```

### Frontend (`frontend/`)

```bash
npm run lint       # Angular ESLint & template accessibility checks
npm run test:ci    # Karma/Jasmine headless unit tests (ChromeHeadlessNoSandbox)
npm run build      # Production build (dist/jewellery-erp)
npm run e2e        # Playwright E2E tests (mocked API)
npm audit --audit-level=high
```

Run the full Playwright E2E suite against a live Laravel + MySQL backend (`php artisan serve --host=127.0.0.1 --port=8000`):

- **Bash**:
  ```bash
  E2E_LIVE_BACKEND=1 npm run e2e
  ```
- **Windows PowerShell**:
  ```powershell
  $env:E2E_LIVE_BACKEND = '1'; npm run e2e
  ```

## Project Documentation

- [docs/DECISIONS.md](docs/DECISIONS.md) — product and local runtime decisions
- [docs/PROGRESS.md](docs/PROGRESS.md) — completed task log
- [docs/phases/](docs/phases/) — phased task checklists
- [AGENTS.md](AGENTS.md) — architecture rules, stack constraints, and command reference
