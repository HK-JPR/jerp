# Architecture

## Shape
Browser (Angular) -> Laravel API -> MySQL, file storage (dev uses Angular dev proxy; reverse proxy optional in production).
Shop computer -> QZ Tray -> tag printer, receipt printer, weighing scale.
A modular monolith. No microservices. One installation per business; no tenant_id columns.

## Repository
```
backend/
  app/Modules/<Module>/{Models,Services,Actions,Http/{Controllers,Requests,Resources},Policies,Jobs}
  app/Support/            money, weight, scope, numbering, idempotency
  database/{migrations,seeders,factories}
  routes/api.php          includes one route file per module
  tests/{Unit,Feature}
frontend/
  src/app/core/           auth, http interceptors, permission, scope, layout
  src/app/shared/ui/      design-system components
  src/app/features/<module>/   lazy-loaded routes, pages, data services
  src/styles/             tokens and base styles
docker/                   nginx, php, compose files, backup and provisioning scripts
```
Modules: Core, Masters, Inventory, Purchase, Sales, Wholesale, Manufacturing, Accounts, Tax,
Reports, Designer, Integrations. A module calls another only through its services.

## API conventions
- Base `/api/v1`, plural nouns: `GET /tags`, `POST /sales-invoices`.
- State changes are explicit actions: `POST /sales-invoices/{id}/post`, `.../cancel`.
- Lists: `page`, `per_page` (max 200), `sort`, `filter[field]`. Return `data` and `meta`.
- Errors: `{ "message": "", "code": "", "errors": { "field": [""] } }`.
  401 not logged in, 403 no permission, 404 not found or outside scope, 409 conflict, 422 invalid.
- Money, weights, purity and rates are strings. Dates are `YYYY-MM-DD`; timestamps ISO 8601 (UTC).
- `Idempotency-Key` header required on create and post of documents.
- `X-Scope-Location` and `X-Scope-Department` may narrow the user's scope, never widen it.
- Edits send the record `version`; a stale version returns 409.

## Price preview
`POST /calculations/preview` takes lines and returns calculated values. Billing screens use it,
so calculation logic exists only on the server.

## Background jobs
Imports, large exports, PDFs in bulk and messages run on queues. Each job stores the user id,
restores that user's scope and permissions before querying, and reports status to the user.

## Files
Stored outside the web root and served by authorised endpoints only.
