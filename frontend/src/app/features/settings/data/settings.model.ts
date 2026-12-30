export type SettingType = 'decimal' | 'boolean' | 'enum';
export type SettingSource = 'location' | 'company' | 'default';

export interface SettingGroupMeta {
  readonly key: string;
  readonly label: string;
  readonly description: string;
}

export interface SettingHistoryItem {
  readonly id: number;
  readonly location_id: number | null;
  readonly location_code: string | null;
  readonly location_name: string | null;
  readonly value: string | boolean;
  readonly effective_from: string;
  readonly updated_at: string | null;
}

export interface SettingItem {
  readonly key: string;
  readonly group: string;
  readonly label: string;
  readonly description: string;
  readonly type: SettingType;
  readonly default: string | boolean;
  readonly allow_location_override: boolean;
  readonly options: readonly string[] | null;
  readonly scale: number | null;
  readonly min: string | null;
  readonly max: string | null;
  readonly unit: string | null;
  readonly effective_value: string | boolean;
  readonly source: SettingSource;
  readonly effective_from: string | null;
  readonly effective_location_id: number | null;
  readonly history: readonly SettingHistoryItem[];
}

export interface LocationOption {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly is_active: boolean;
}

export interface SettingsResponse {
  readonly data: {
    readonly as_of: string;
    readonly location_id: number | null;
    readonly groups: readonly SettingGroupMeta[];
    readonly settings: readonly SettingItem[];
  };
  readonly meta: {
    readonly locations: readonly LocationOption[];
    readonly current_fin_year: string;
  };
}

export interface SaveSettingPayload {
  readonly key: string;
  readonly value: string | boolean;
  readonly effective_from: string;
  readonly location_id: number | null;
}

export interface SaveSettingResponse {
  readonly data: {
    readonly id: number;
    readonly key: string;
    readonly location_id: number | null;
    readonly value: string | boolean;
    readonly effective_from: string;
    readonly updated_at: string | null;
  };
}

export interface DocTypeOption {
  readonly key: string;
  readonly label: string;
  readonly default_prefix_stem: string;
  readonly is_gst_document: boolean;
}

export interface NumberSeriesItem {
  readonly id: number;
  readonly doc_type: string;
  readonly doc_type_label: string;
  readonly is_gst_document: boolean;
  readonly location_id: number;
  readonly location_code: string | null;
  readonly location_name: string | null;
  readonly fin_year: string;
  readonly prefix: string;
  readonly next_number: number;
  readonly padding: number;
  readonly preview: string;
  readonly max_length: number;
  readonly version: number;
  readonly created_at: string | null;
  readonly updated_at: string | null;
}

export interface NumberSeriesQuery {
  readonly search?: string;
  readonly doc_type?: string;
  readonly location_id?: number | null;
  readonly fin_year?: string;
  readonly page?: number;
  readonly per_page?: number;
}

export interface NumberSeriesListResponse {
  readonly data: readonly NumberSeriesItem[];
  readonly meta: {
    readonly current_page: number;
    readonly per_page: number;
    readonly total: number;
    readonly last_page: number;
    readonly doc_types: readonly DocTypeOption[];
    readonly locations: readonly LocationOption[];
    readonly current_fin_year: string;
    readonly gst_max_length: number;
  };
}

export interface NumberSeriesResponse {
  readonly data: NumberSeriesItem;
}

export interface CreateNumberSeriesPayload {
  readonly doc_type: string;
  readonly location_id: number;
  readonly fin_year: string;
  readonly prefix: string;
  readonly next_number: number;
  readonly padding: number;
}

export interface UpdateNumberSeriesPayload {
  readonly prefix: string;
  readonly next_number: number;
  readonly padding: number;
  readonly version: number;
}
