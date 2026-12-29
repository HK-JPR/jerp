# Coding standards

## PHP / Laravel
- `declare(strict_types=1)`, typed properties and returns, PSR-12 through Pint, Larastan level 6+.
- Controllers are thin: FormRequest -> Policy -> Action/Service -> Resource.
- Business rules live in services and actions, not controllers, models or observers.
- Decimal math with brick/math (or bcmath) through `app/Support` value objects. Never cast to float.
- One migration per change; foreign keys and indexes always; never edit a released migration.
- Money `DECIMAL(14,2)`, rate `DECIMAL(12,2)`, weight `DECIMAL(12,3)`, purity `DECIMAL(6,3)`,
  carat `DECIMAL(10,3)`.
- Raw SQL is allowed only in report queries, and must apply the scope helper.
- Tests in Pest: unit tests for calculations, feature tests for every endpoint.

## Angular
- Standalone components, zoneless, OnPush, signals. New forms use Reactive Forms.
- No `any`. Typed API models in each feature's `data` folder.
- No global state library; use injectable signal stores.
- Lazy-load every feature. Guard routes by permission; hide actions with `*appCan`.
- Components do not call HttpClient directly; data services do.
- Never calculate money or weight in the browser.
- Use only design tokens and shared UI components; no hard-coded colours.
- Karma/Jasmine (or Vitest) for units, Playwright for main flows.

## General
- Names in English, matching docs/01-product.md words.
- UI text in translation files, not in templates.
- Git: one branch per task `feature/P1.05-user-scope`; commit `P1.05: add location-department scope`.
- Small changes. No unrelated refactoring inside a task.
