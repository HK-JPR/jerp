import { TranslationKey } from '../i18n/en';

export type RolePresetId = 'owner' | 'store_manager' | 'salesperson' | 'no_access';

export type AppPermission =
  | 'cost.view'
  | 'margin.view'
  | 'sales.invoice.view'
  | 'sales.invoice.create'
  | 'stock.tag.view'
  | 'purchase.order.view'
  | 'manufacturing.job.view'
  | 'accounts.ledger.view'
  | 'reports.view'
  | 'settings.view';

export type ModuleId =
  | 'home'
  | 'sales'
  | 'purchase'
  | 'stock'
  | 'production'
  | 'accounts'
  | 'reports'
  | 'settings';

export interface RolePreset {
  readonly id: RolePresetId;
  readonly labelKey: TranslationKey;
  readonly userName: string;
  readonly userEmail: string;
  readonly permissions: readonly AppPermission[];
}

export interface ScopeOption {
  readonly id: string;
  readonly locationId: number;
  readonly departmentId: number;
  readonly locationName: string;
  readonly departmentName: string;
  readonly label: string;
  readonly stateCode: string;
}

export interface MetalRateTicker {
  readonly code: string;
  readonly labelKey: TranslationKey;
  readonly ratePerGram: string;
}

export interface ShellNavItem {
  readonly id: ModuleId;
  readonly labelKey: TranslationKey;
  readonly route: string;
  readonly requiredPermission?: AppPermission;
}
