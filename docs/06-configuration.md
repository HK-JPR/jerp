# Configuration (change flow without code)

The admin arranges fixed building blocks. No scripts, no formulas typed as code, no eval.

## Settings
Key/value with optional location and `effective_from`. Every key has a type, default and
validation in one registry file.

## Modules
A module switched off hides its menu and blocks its API.

## Workflow definition (JSON, versioned)
```json
{
  "doc_type": "sales_invoice",
  "statuses": ["draft", "pending_approval", "posted", "cancelled"],
  "transitions": [
    {"from": "draft", "to": "posted", "action": "post",
     "permission": "sales.invoice.create",
     "approval": {"when": [{"field": "discount_percent", "op": ">", "value": "5"}],
                  "role": "Store manager"},
     "effects": ["post_stock", "post_accounts"],
     "notify": ["customer_invoice"]}
  ]
}
```
- `field` comes from a whitelist per document type; `op` is one of > >= = != < <=.
- `effects` come from a fixed list: reserve_stock, release_stock, post_stock, post_accounts,
  post_metal, print, notify.
- Publishing validates the definition: posting documents must include their required effects and
  cancel must reverse them. Admin cannot remove these.
- Each document stores its workflow version and finishes on that version.
- Optional steps (estimate, order, approval issue) are switches in setup.

## Forms
Show, hide, require and default per field (never hide fields that calculations need).
Custom fields: text, number, date, list, yes/no; stored in the `custom` JSON column; available in
list columns, exports and templates.

## Numbering
Per document type, location and financial year, assigned at posting under a row lock. GST invoice
numbers: at most 16 characters, unique in the financial year.

## Presets
Seeders for Retail, Wholesale, Manufacturer and Combined set modules, workflows, roles, posting
rules and templates. Admin edits afterwards.
