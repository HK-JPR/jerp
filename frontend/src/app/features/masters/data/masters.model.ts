export interface PaginatedResult<T> {
  readonly data: readonly T[];
  readonly meta: {
    readonly current_page: number;
    readonly per_page: number;
    readonly total: number;
    readonly last_page: number;
  };
}

export interface MetalItem {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly purities_count?: number;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export interface PurityItem {
  readonly id: number;
  readonly metal_id: number;
  readonly metal_name?: string;
  readonly metal_code?: string;
  readonly name: string;
  readonly percent: string;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export interface TaxCodeItem {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly rate: string;
  readonly effective_from: string;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export type MakingType = 'per_gram' | 'per_piece' | 'percent_of_metal' | 'fixed';

export interface ChargeChartSlab {
  readonly min_wt: string;
  readonly max_wt: string | null;
  readonly making_type: MakingType;
  readonly making_value: string;
  readonly wastage_percent: string;
}

export interface ChargeChartRules {
  readonly making_type: MakingType;
  readonly making_value: string;
  readonly wastage_percent: string;
  readonly slabs: readonly ChargeChartSlab[];
}

export interface ChargeChartItem {
  readonly id: number;
  readonly name: string;
  readonly party_id: number | null;
  readonly rules: ChargeChartRules;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export interface CategoryItem {
  readonly id: number;
  readonly parent_id: number | null;
  readonly parent_name?: string | null;
  readonly name: string;
  readonly metal_id: number | null;
  readonly metal_name?: string | null;
  readonly hsn_code: string | null;
  readonly tax_code_id: number | null;
  readonly tax_code?: string | null;
  readonly tax_rate?: string | null;
  readonly allowed_loss_percent: string;
  readonly children_count?: number;
  readonly items_count?: number;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export type ItemUnit = 'gram' | 'carat' | 'piece';
export type ItemStockType = 'tagged' | 'loose' | 'stone';

export interface ProductItem {
  readonly id: number;
  readonly category_id: number;
  readonly category_name?: string;
  readonly code: string | null;
  readonly name: string;
  readonly unit: ItemUnit;
  readonly stock_type: ItemStockType;
  readonly default_making_chart_id: number | null;
  readonly default_making_chart_name?: string | null;
  readonly huid_exempt: boolean;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export type StoneType = 'diamond' | 'precious' | 'semi_precious' | 'pearl' | 'other';

export interface StoneItem {
  readonly id: number;
  readonly name: string;
  readonly type: StoneType;
  readonly unit: ItemUnit;
  readonly rate: string;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export interface PaymentModeItem {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly ledger_account_id: number | null;
  readonly is_cash: boolean;
  readonly requires_reference: boolean;
  readonly is_active: boolean;
  readonly version: number;
  readonly updated_at: string | null;
}

export interface MasterListQuery {
  readonly search?: string;
  readonly is_active?: '' | '1' | '0';
  readonly per_page?: number;
}

export type MasterTabId =
  | 'metals'
  | 'purities'
  | 'categories'
  | 'items'
  | 'stones'
  | 'charge-charts'
  | 'tax-codes'
  | 'payment-modes';
