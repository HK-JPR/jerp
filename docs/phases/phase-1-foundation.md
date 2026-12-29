# Phase 1: foundation
Read: 04, 05, 06, 07, 08, 12.

- [x] P1.01 UI kit and app shell (from the approved prototype)
- [x] P1.02 Login, logout, two-factor, password rules, session timeout
- [x] P1.03 Company, locations, departments
- [ ] P1.04 Users, roles, permission registry, role grid, permission directive and route guards
- [ ] P1.05 User scope matrix, ScopeContext, ScopedByArea trait, switcher, tests
- [ ] P1.06 Cost visibility field registry and resources, with tests
- [ ] P1.07 Audit log
- [ ] P1.08 Settings with effective dates, number series
- [ ] P1.09 Document base, workflow definitions, approvals
- [ ] P1.10 Masters: metals, purities, categories, items, stones, charge charts, tax, payment modes
- [ ] P1.11 Parties (customer, supplier, karigar) and rate board
- [ ] P1.12 Calculation engine and preview endpoint; all examples in docs/07 pass
- [ ] P1.13 StockService and movements, with integrity tests
- [ ] P1.14 Chart of accounts, posting rules, AccountingService
- [ ] P1.15 MetalLedgerService and DocumentPostingService
- [ ] P1.16 Custom fields and field settings

Done when: a user limited to two locations and two departments cannot see anything else by screen
or API; a user without `cost.view` receives no cost data; the engines' tests pass.
