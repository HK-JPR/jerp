---
name: review-work
description: Review uncommitted or recent changes against the project rules. Use before committing or closing a phase.
---
Report problems with file and line, most serious first. Do not change code unless asked.
Check:
- Location/department scope on every query, including reports, exports, jobs and search
- Cost fields hidden in API, Excel, PDF, audit log, sorting and filtering
- Stock, journal and metal writes only through their services, inside one transaction
- No float maths; rounding follows docs/07-jewellery-rules.md
- Double submit and two users selling the same tag
- Missing validation, permission checks, indexes (N+1 queries) and tests
- Run the test suites and include the real output
