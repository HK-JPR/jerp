# Data model

All tables: `id`, `created_at`, `updated_at`; business tables also `created_by`, `updated_by`.
Editable records have `version`. Masters use `is_active` instead of delete. Refine columns when
building, and update this file.

## Access
- users(name, email, mobile, password, two_factor_secret, two_factor_recovery_codes,
  two_factor_confirmed_at, is_active, last_login_at, password_changed_at, version)
- roles(+max_discount_percent, is_system, version), permissions, model_has_roles, role_has_permissions (spatie)
- companies(legal_name, trade_name, address, city, state_code, pincode, gstin, pan, phone, email,
  website, financial_year_start_month, timezone, currency_code, version)
- locations(code, name, address, city, state_code, pincode, gstin, phone, email, is_active, version)
- departments(code, name, is_general, is_active, version)
- user_scopes(user_id, location_id, department_id) unique together

## Masters
- metals(code, name, is_active, version); purities(metal_id, name, percent, is_active, version)
- categories(parent_id?, parent_key generated COALESCE(parent_id, 0), name, metal_id?, hsn_code?,
  tax_code_id?, allowed_loss_percent, is_active, version)
- items(category_id, code?, name, unit: gram|carat|piece, stock_type: tagged|loose|stone,
  default_making_chart_id?, huid_exempt, is_active, version)
- designs(code, category_id, image, notes); design_bom(design_id, item_id, weight, pcs)
- stones(name, type, unit: carat|gram|piece, rate, is_active, version)
- charge_charts(name, party_id?, rules JSON: making type and value, wastage percent, slabs,
  is_active, version)
- parties(code, name, mobile?, email?, types: customer|supplier|karigar[], state_code?, gstin?,
  pan_encrypted?, pan_masked?, address?, credit_limit_money?, credit_limit_fine?, is_active, version)
- metal_rates(metal_id, purity_id, location_id?, sale_rate, buy_rate, effective_at, user_id,
  created_at) insert only
- tax_codes(code, name, rate, effective_from, is_active, version)
- payment_modes(code, name, ledger_account_id?, is_cash, requires_reference, is_active, version)

## Inventory
- tags(tag_no unique, item_id, design_id?, purity_id, huid?, active_huid generated CASE WHEN active THEN huid END unique,
  gross_wt, stone_wt, net_wt, fine_wt, pcs, size?, status, reserved_document_id?, location_id, department_id,
  holder_party_id?, cost_metal, cost_making, cost_stone, cost_other, cost_code?, image?, version)
  status: in_stock|reserved|on_approval|in_transit|with_karigar|sold|returned_to_supplier|melted
- tag_stones(tag_id, stone_id, pcs, carat, rate, amount, certificate_no?)
- stock_movements(occurred_at, doc_type, doc_id, tag_id?, item_id, purity_id, from_location_id?,
  from_department_id?, from_holder_id?, to_location_id?, to_department_id?, to_holder_id?, pcs,
  gross_wt, net_wt, fine_wt, reversal_of_id? unique) insert only
- stock_balances(item_id, purity_id, location_id, department_id, holder_party_id?, holder_party_key generated COALESCE(holder_party_id, 0),
  pcs, gross_wt, net_wt, fine_wt) cache, rebuildable from movements

## Documents
- documents(doc_type, number?, fin_year?, doc_date, party_id?, location_id, department_id,
  to_location_id?, to_department_id?, status, workflow_version_id, subtotal, discount,
  taxable, tax_total, round_off, total, rate_snapshot JSON?, custom JSON?, cancelled_reason?,
  posted_at?, posted_by?, cancelled_at?, cancelled_by?, version)
  unique(doc_type, fin_year, number)
- document_lines(document_id, tag_id?, item_id, purity_id, pcs, gross_wt, stone_wt, net_wt,
  fine_wt, rate, wastage_percent, making_type?, making_value, making_amount, metal_amount,
  stone_amount, other_amount, discount, taxable, tax_rate, cgst, sgst, igst, line_total, huid?)
- payments(document_id, payment_mode_id, amount, reference, received_at)
- document_links(from_document_id, to_document_id, relation) unique together

## Ledgers
- accounts(code, name, type: asset|liability|income|expense|equity, parent_id, is_system)
- journal_entries(entry_date, voucher_type, doc_type, doc_id, location_id, department_id,
  narration, reversal_of_id?) insert only
- journal_lines(journal_entry_id, account_id, party_id?, debit, credit)
- metal_ledger(party_id, metal_id, entry_date, fine_in, fine_out, rate_status: fixed|unfixed,
  doc_type, doc_id, location_id, department_id) insert only

## Manufacturing
- job_cards(number, order_document_id?, design_id?, karigar_party_id, category_id, status,
  due_date, location_id, department_id)
- process_stages(category_id, name, sequence); job_stages(job_card_id, stage_id, status, times)
- material_issues / material_receipts are documents with job_card_id

## Configuration and control
- settings(key, location_id?, location_key generated COALESCE(location_id, 0), value JSON, effective_from)
- workflow_definitions(doc_type, version, definition JSON, status: draft|published, lock_version, published_at?, published_by?)
  unique(doc_type, version)
- custom_fields(entity, key, label, type, options, is_required, sort)
- field_settings(form, field, is_visible, is_required, default_value)
- number_series(doc_type, location_id, fin_year, prefix, next_number, padding, version)
- posting_rules(event, line_key, account_id)
- templates(kind: invoice|tag, doc_type?, location_id?, name, version, definition JSON, is_default)
- approvals(document_id, workflow_version_id, transition_action, target_status, rule JSON, required_role,
  status: pending|approved|rejected|cancelled, requested_by, requested_at, decided_by?, decided_at?, decision?, note?, version)
- audit_logs(user_id?, action, entity, entity_id?, location_id?, department_id?, old JSON?, new JSON?, ip?, user_agent?, created_at) insert only
- import_batches(type, file, status, mapping JSON, errors JSON); idempotency_keys
