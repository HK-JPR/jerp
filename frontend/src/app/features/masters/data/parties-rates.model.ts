export type PartyType = 'customer' | 'supplier' | 'karigar';

export interface PartyItem {
  id: number;
  code: string;
  name: string;
  mobile: string | null;
  email: string | null;
  types: PartyType[];
  state_code: string | null;
  state_name: string | null;
  gstin: string | null;
  pan_masked: string | null;
  has_pan: boolean;
  address: string | null;
  credit_limit_money: string | null;
  credit_limit_fine: string | null;
  is_active: boolean;
  version: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface PartyListQuery {
  search?: string;
  type?: PartyType | '';
  state_code?: string;
  is_active?: '1' | '0' | '';
  per_page?: number;
}

export interface PartySavePayload {
  code?: string | null;
  name: string;
  mobile?: string | null;
  email?: string | null;
  types: PartyType[];
  state_code?: string | null;
  gstin?: string | null;
  pan?: string | null;
  clear_pan?: boolean;
  address?: string | null;
  credit_limit_money?: string | null;
  credit_limit_fine?: string | null;
  version?: number;
}

export interface PartyPanRevealResponse {
  party_id: number;
  pan: string;
  pan_masked: string | null;
}

export interface GstStateOption {
  code: string;
  name: string;
}

export interface LocationOption {
  id: number;
  code: string;
  name: string;
  is_active: boolean;
}

export type RateSource = 'location' | 'company' | 'missing';

export interface TodayRateRow {
  metal_id: number;
  metal_code: string;
  metal_name: string;
  purity_id: number;
  purity_name: string;
  purity_percent: string;
  rate_id: number | null;
  location_id: number | null;
  location_name: string | null;
  sale_rate: string | null;
  buy_rate: string | null;
  effective_at: string | null;
  source: RateSource;
  is_today: boolean;
}

export interface TodayRateBoard {
  date: string;
  timezone: string;
  location_id: number | null;
  has_any_today_rate: boolean;
  has_all_today_rates: boolean;
  rates: TodayRateRow[];
}

export interface MetalRateHistoryItem {
  id: number;
  metal_id: number;
  metal_code?: string | null;
  metal_name?: string | null;
  purity_id: number;
  purity_name?: string | null;
  purity_percent?: string | null;
  location_id: number | null;
  location_name?: string | null;
  sale_rate: string;
  buy_rate: string;
  effective_at: string;
  user_id: number;
  user_name?: string | null;
  created_at: string;
}

export interface MetalRateHistoryQuery {
  metal_id?: number | '';
  purity_id?: number | '';
  location_id?: string;
  date_from?: string;
  date_to?: string;
  per_page?: number;
}

export interface CreateMetalRatePayload {
  metal_id: number;
  purity_id: number;
  location_id?: number | null;
  sale_rate: string;
  buy_rate: string;
  effective_at?: string | null;
}
