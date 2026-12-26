# Reports, import, export

## Report framework
One class per report: filters, columns (key, label, type, required permission), scoped query,
totals. The same definition drives screen, Excel and PDF. Common filters: date range, location,
department, category, purity, party. Saved views per user. Large exports are queued.

## Reports
- Sales: daily, by item, salesperson, location; returns; discounts; old gold
- Purchase: by supplier and purity; pending orders
- Stock: by location, department, category, purity; tag history; ageing; audit differences
- Production: job status, karigar metal balance, loss analysis, delayed orders
- Parties: money and metal outstanding, ageing, statements
- Accounts: day book, cash and bank book, ledgers, trial balance, P&L, balance sheet
- Control: GST and HSN summaries, large cash, cancellations, rate changes, audit log

## Import
Download template -> upload -> map columns -> dry run with errors by row -> confirm -> queued
commit in chunks -> batch undo while no imported record has been used.
Types: items, tags, opening stock, parties, opening money and metal balances, ledgers, rates.
Imports go through the same services and validation as the screens; scope applies.
Protect against spreadsheet formula injection in exported text cells.
