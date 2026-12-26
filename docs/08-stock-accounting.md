# Stock, metal and accounting

## Posting pipeline
`DocumentPostingService::post()` in ONE transaction:
lock rows (`SELECT ... FOR UPDATE`) -> validate status and stock -> assign number ->
StockService -> AccountingService -> MetalLedgerService -> audit -> commit.
Messages and PDFs are queued after commit.

## Rules
- Movements and journals are insert only. Cancel creates reversing rows linked to the originals.
- A tag can be sold only from `in_stock` or `reserved` for that document.
- Journal debit total must equal credit total, or the transaction fails.
- Cancel is blocked if later documents depend on it (e.g. returned or settled).
- Period lock blocks posting and cancel on or before the lock date.
- Nightly check: balances equal the sum of movements; trial balance is zero.

## Effects by transaction
| Transaction | Stock | Accounts (Dr / Cr) |
|---|---|---|
| Purchase | in | Stock or Purchase, Input GST / Supplier |
| Purchase return | out | reverse of purchase |
| Sale | out | Cash, Bank or Customer / Sales, Output GST; COGS / Stock |
| Sales return | in | Sales return, Output GST / Customer; Stock / COGS |
| Old gold | in | Old gold stock / Customer or Cash |
| Advance received | none | Cash or Bank / Customer advance |
| Transfer, same GSTIN | out, transit, in | none |
| Transfer, different GSTIN | out, transit, in | taxable supply with invoice |
| Issue to karigar | to karigar | metal ledger only |
| Receipt from karigar | in | labour: Making expense / Karigar |
| Approval issue / return | status only | none |
| Adjustment | in or out | Stock / Stock adjustment |

## Valuation
Tagged pieces: actual cost of the piece. Loose metal: weighted average. CA to confirm.

## Accounts
Seed a chart: Cash, Bank, Debtors, Creditors, Stock, Old gold stock, Input and Output CGST/SGST/IGST,
Customer advances, Sales, Sales return, Purchase, COGS, Making expense, Discount, Round off,
Stock adjustment, Capital. `posting_rules` maps each event line to an account; admin can remap.

## Vouchers
Receipt, payment, journal, contra, debit note, credit note. Payments may be allocated to bills.
