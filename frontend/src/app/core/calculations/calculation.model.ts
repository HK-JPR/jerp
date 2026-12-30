export type CalculationMode =
  | 'retail'
  | 'wholesale'
  | 'rate_cut'
  | 'karigar_reconciliation';

export type MakingType = 'per_gram' | 'per_piece' | 'percent_of_metal' | 'fixed';

export type StoneUnit = 'carat' | 'gram' | 'piece';

export type RateSource = 'location' | 'company' | 'override';

export interface CalculationStoneInput {
  readonly stone_id?: number | null;
  readonly unit?: StoneUnit | null;
  readonly carats?: string | null;
  readonly weight_grams?: string | null;
  readonly qty?: number;
  readonly rate?: string | null;
  readonly amount?: string | null;
}

export interface CalculationStoneResult {
  readonly stone_id: number | null;
  readonly unit: StoneUnit;
  readonly carats: string;
  readonly weight_grams: string;
  readonly qty: number;
  readonly rate: string;
  readonly amount: string;
}

export interface RetailLineInput {
  readonly item_id?: number | null;
  readonly purity_id?: number | null;
  readonly charge_chart_id?: number | null;
  readonly tax_code_id?: number | null;
  readonly tax_code?: string | null;
  readonly hsn_code?: string | null;
  readonly pcs?: number;
  readonly gross_wt: string;
  readonly stone_carats?: string | null;
  readonly stone_wt?: string | null;
  readonly other_wt?: string | null;
  readonly purity_percent?: string | null;
  readonly rate?: string | null;
  readonly wastage_percent?: string | null;
  readonly making_type?: MakingType | null;
  readonly making_value?: string | null;
  readonly stones?: readonly CalculationStoneInput[];
  readonly stone_amount?: string | null;
  readonly stone_rate?: string | null;
  readonly other_amount?: string | null;
  readonly discount?: string | null;
  readonly tax_rate?: string | null;
}

export interface OldGoldLineInput {
  readonly purity_id?: number | null;
  readonly net_wt: string;
  readonly tested_purity?: string | null;
  readonly buy_rate?: string | null;
}

export interface WholesaleLineInput {
  readonly item_id?: number | null;
  readonly purity_id?: number | null;
  readonly net_wt: string;
  readonly purity_percent?: string | null;
  readonly wastage_percent?: string | null;
  readonly labour_rate?: string | null;
  readonly tax_rate?: string | null;
}

export interface RateCutInput {
  readonly purity_id?: number | null;
  readonly fine_wt: string;
  readonly rate?: string | null;
  readonly opening_metal_balance?: string | null;
}

export interface KarigarWeightEntryInput {
  readonly fine_wt?: string | null;
  readonly net_wt?: string | null;
  readonly purity_percent?: string | null;
}

export interface KarigarReconciliationInput {
  readonly item_id?: number | null;
  readonly allowed_loss_percent?: string | null;
  readonly issued: KarigarWeightEntryInput;
  readonly finished: KarigarWeightEntryInput;
  readonly returned?: KarigarWeightEntryInput;
  readonly scrap?: KarigarWeightEntryInput;
}

export interface BaseCalculationRequest {
  readonly as_of?: string | null;
  readonly location_id?: number | null;
  readonly party_id?: number | null;
  readonly place_of_supply_state_code?: string | null;
  readonly is_inter_state?: boolean | null;
}

export interface RetailPreviewRequest extends BaseCalculationRequest {
  readonly mode?: 'retail';
  readonly lines: readonly RetailLineInput[];
  readonly old_gold_lines?: readonly OldGoldLineInput[];
}

export interface WholesalePreviewRequest extends BaseCalculationRequest {
  readonly mode: 'wholesale';
  readonly lines: readonly WholesaleLineInput[];
}

export interface RateCutPreviewRequest extends BaseCalculationRequest {
  readonly mode: 'rate_cut';
  readonly rate_cut: RateCutInput;
}

export interface KarigarReconciliationPreviewRequest extends BaseCalculationRequest {
  readonly mode: 'karigar_reconciliation';
  readonly reconciliation: KarigarReconciliationInput;
}

export interface RetailLineResult {
  readonly item_id: number | null;
  readonly purity_id: number | null;
  readonly charge_chart_id: number | null;
  readonly tax_code_id: number | null;
  readonly hsn_code: string | null;
  readonly pcs: number;
  readonly gross_wt: string;
  readonly stone_carats: string;
  readonly stone_wt: string;
  readonly other_wt: string;
  readonly net_wt: string;
  readonly purity_percent: string;
  readonly fine_wt: string;
  readonly wastage_percent: string;
  readonly wastage_wt: string;
  readonly chargeable_wt: string;
  readonly rate: string;
  readonly rate_source: RateSource;
  readonly rate_is_today: boolean | null;
  readonly metal_amount: string;
  readonly making_type: MakingType;
  readonly making_basis: 'net' | 'gross' | null;
  readonly making_value: string;
  readonly making_amount: string;
  readonly stone_amount: string;
  readonly stones: readonly CalculationStoneResult[];
  readonly other_amount: string;
  readonly discount: string;
  readonly taxable: string;
  readonly tax_rate: string;
  readonly cgst: string;
  readonly sgst: string;
  readonly igst: string;
  readonly tax_total: string;
  readonly line_total: string;
}

export interface OldGoldLineResult {
  readonly purity_id: number | null;
  readonly net_wt: string;
  readonly tested_purity: string;
  readonly fine_wt: string;
  readonly buy_rate: string;
  readonly rate_source: RateSource;
  readonly rate_is_today: boolean | null;
  readonly value: string;
}

export interface RetailTotalsResult {
  readonly metal_amount: string;
  readonly making_amount: string;
  readonly stone_amount: string;
  readonly other_amount: string;
  readonly discount: string;
  readonly taxable: string;
  readonly cgst: string;
  readonly sgst: string;
  readonly igst: string;
  readonly tax_total: string;
  readonly total_before_round_off: string;
  readonly round_off: string;
  readonly invoice_total: string;
  readonly old_gold_fine_wt: string;
  readonly old_gold_total: string;
  readonly payable: string;
  readonly balance_direction: 'receive' | 'refund' | 'settled';
  readonly above_pan_threshold: boolean;
}

export interface RetailPreviewResponse {
  readonly mode: 'retail';
  readonly as_of: string;
  readonly location_id: number | null;
  readonly is_inter_state: boolean;
  readonly tax_supply_type: 'intra_state' | 'inter_state';
  readonly settings: {
    readonly making_per_gram_basis: 'net' | 'gross';
    readonly round_off_enabled: boolean;
    readonly require_today_rate: boolean;
    readonly gst_jewellery_rate: string;
    readonly pan_required_above: string;
  };
  readonly lines: readonly RetailLineResult[];
  readonly old_gold_lines: readonly OldGoldLineResult[];
  readonly totals: RetailTotalsResult;
}

export interface WholesaleLineResult {
  readonly item_id: number | null;
  readonly purity_id: number | null;
  readonly net_wt: string;
  readonly purity_percent: string;
  readonly wastage_percent: string;
  readonly effective_percent: string;
  readonly billed_fine_wt: string;
  readonly labour_rate: string;
  readonly labour_amount: string;
  readonly tax_rate: string;
  readonly cgst: string;
  readonly sgst: string;
  readonly igst: string;
  readonly tax_total: string;
  readonly money_total: string;
}

export interface WholesalePreviewResponse {
  readonly mode: 'wholesale';
  readonly as_of: string;
  readonly location_id: number | null;
  readonly is_inter_state: boolean;
  readonly tax_supply_type: 'intra_state' | 'inter_state';
  readonly unfixed_metal_tax_mode: 'on_invoice' | 'on_rate_cut';
  readonly lines: readonly WholesaleLineResult[];
  readonly totals: {
    readonly net_wt: string;
    readonly billed_fine_wt: string;
    readonly labour_amount: string;
    readonly cgst: string;
    readonly sgst: string;
    readonly igst: string;
    readonly tax_total: string;
    readonly party_metal_delta: string;
    readonly party_money_delta: string;
  };
}

export interface RateCutPreviewResponse {
  readonly mode: 'rate_cut';
  readonly as_of: string;
  readonly location_id: number | null;
  readonly rate_source: RateSource;
  readonly rate_is_today: boolean | null;
  readonly cut_fine_wt: string;
  readonly rate: string;
  readonly metal_delta: string;
  readonly money_amount: string;
  readonly opening_metal_balance: string | null;
  readonly closing_metal_balance: string | null;
}

export interface KarigarReconciliationPreviewResponse {
  readonly mode: 'karigar_reconciliation';
  readonly as_of: string;
  readonly location_id: number | null;
  readonly loss_basis: 'finished' | 'issued';
  readonly allowed_loss_percent: string;
  readonly issued_fine_wt: string;
  readonly finished_fine_wt: string;
  readonly returned_fine_wt: string;
  readonly scrap_fine_wt: string;
  readonly accounted_fine_wt: string;
  readonly loss_fine_wt: string;
  readonly basis_fine_wt: string;
  readonly allowed_loss_fine_wt: string;
  readonly excess_loss_fine_wt: string;
  readonly needs_approval: boolean;
  readonly debit_karigar_fine_wt: string;
}
