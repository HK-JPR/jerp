# Access control

## Roles and permissions
Admin creates roles. A user may hold several; permissions add up.
Permission name: `module.entity.action`, action in view, create, edit, cancel, approve, print,
export, import. Keep one registry file; seed from it; the role screen is a grid built from it.

Special permissions: `cost.view`, `margin.view`, `price.override`, `discount.limit` (role stores
maximum percent), `entry.backdate`, `party.balance.all`, `accounts.consolidated`, `tag.weight.manual`.

Seed roles: Owner, Admin, Store manager, Sales, Cashier, Stock keeper, Production manager,
Accountant, Auditor (view and export only). All editable except Owner cannot be removed.

## Location and department scope
A user has rows in `user_scopes` (location, department pairs). The UI is a matrix of checkboxes.
A record is visible only if its pair is in the user's rows.

Implementation:
- Middleware builds a `ScopeContext` for the request (and jobs do the same).
- A `ScopedByArea` trait adds a global scope:
  `EXISTS (SELECT 1 FROM user_scopes s WHERE s.user_id = ? AND s.location_id = t.location_id
   AND s.department_id = t.department_id)`
- With no context the query returns nothing (fail closed). Only named system services may bypass,
  explicitly and with a comment.
- Query builder and report queries use the same `visibleTo($context)` helper.
- Writes check that the target pair is in scope.
- Out-of-scope records return 404. Tag scan outside scope: "Not available in your locations".

Special cases:
- Transfers are visible if source or destination is in scope; only the matching side's stock
  is shown. Dispatch needs source scope, receive needs destination scope.
- Parties are shared. Their transactions are scoped.
- Credit limit checks use the full balance. Without `party.balance.all` return only allowed/blocked.
- Entries with no natural department use the location's "General" department.
- Trial balance and balance sheet for the whole company need `accounts.consolidated`.

## Cost visibility
Cost fields: cost_metal, cost_making, cost_stone, cost_other, purchase rate, purchase documents'
prices, karigar labour charges, stock value, profit and margin.
Without `cost.view` (or `margin.view` for margin):
- API Resources omit the keys entirely.
- Sorting and filtering by those fields returns 403.
- Excel and PDF column registries drop the columns.
- Audit log and notifications remove the values.
- Cost and valuation reports are absent from menu and blocked in API.
Tag templates may include a coded cost; only a user with `cost.view` can add or edit that field.
The print job sends the code, never the figure.

## Required tests for every endpoint
1. No login -> 401. 2. No permission -> 403. 3. Record in another location -> not visible.
4. Same location, other department -> not visible. 5. No `cost.view` -> no cost keys anywhere in
the response. Include exports and queued jobs.
