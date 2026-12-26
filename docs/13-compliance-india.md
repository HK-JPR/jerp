# India compliance (summary checked December 2026)
Not legal advice. A CA must confirm before go-live. All values are dated settings.

| Setting key | Default | Note |
|---|---|---|
| gst.jewellery_rate | 3 | On jewellery sale, including making charges on the same sale |
| gst.job_work_rate | 5 | Job work for a registered business |
| cash.receipt_limit | 200000 | Block receiving this much or more in cash |
| pan.required_above | 200000 | PAN or the prescribed declaration |
| pmla.cash_threshold | 1000000 | Flag for KYC and reporting review |

- Cash limit applies per person per day, per transaction and per event or occasion. Add up all
  cash from the same party that day, and across linked bills (order advance plus final).
- Require a party record with mobile number for cash bills above a configurable amount.
- HUID: hallmarking is mandatory for gold jewellery in notified districts, with exemptions
  (for example under 2 g, kundan, polki, jadau, and small-turnover sellers). Silver is voluntary.
  Settings: required per location; exemption flag per item. Store HUID per tag, 6 characters,
  unique among active tags. Block billing when required and missing.
- HSN per category (jewellery commonly 7113). GSTR-1 and 3B data, HSN summary.
- e-invoice and e-way bill through an adapter where the business is liable.
- Privacy (DPDP Act): collect only what is needed, encrypt PAN and ID numbers, show them masked,
  log access, and support a customer's request to see or correct data.
