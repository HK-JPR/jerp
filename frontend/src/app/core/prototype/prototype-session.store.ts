import { computed, Injectable, signal } from '@angular/core';

import {
  AppPermission,
  MetalRateTicker,
  ModuleId,
  RolePreset,
  RolePresetId,
  ScopeOption,
  ShellNavItem,
} from './prototype-session.model';

const ALL_MODULES_ENABLED: Record<ModuleId, boolean> = {
  home: true,
  sales: true,
  purchase: true,
  stock: true,
  production: true,
  accounts: true,
  reports: true,
  settings: true,
};

export const PROTOTYPE_ROLE_PRESETS: readonly RolePreset[] = [
  {
    id: 'owner',
    labelKey: 'role.owner',
    userName: 'Aarav Shah',
    userEmail: 'aarav@alankarjewels.in',
    permissions: [
      'cost.view',
      'margin.view',
      'sales.invoice.view',
      'sales.invoice.create',
      'stock.tag.view',
      'purchase.order.view',
      'manufacturing.job.view',
      'accounts.ledger.view',
      'reports.view',
      'settings.view',
    ],
  },
  {
    id: 'store_manager',
    labelKey: 'role.store_manager',
    userName: 'Neha Kulkarni',
    userEmail: 'neha@alankarjewels.in',
    permissions: [
      'cost.view',
      'sales.invoice.view',
      'sales.invoice.create',
      'stock.tag.view',
      'purchase.order.view',
      'manufacturing.job.view',
      'reports.view',
    ],
  },
  {
    id: 'salesperson',
    labelKey: 'role.salesperson',
    userName: 'Rohan Verma',
    userEmail: 'rohan@alankarjewels.in',
    permissions: ['sales.invoice.view', 'sales.invoice.create', 'stock.tag.view'],
  },
  {
    id: 'no_access',
    labelKey: 'role.no_access',
    userName: 'Guest Viewer',
    userEmail: 'guest@alankarjewels.in',
    permissions: [],
  },
];

export const PROTOTYPE_SCOPES: readonly ScopeOption[] = [
  {
    id: 'main-retail',
    locationId: 1,
    departmentId: 1,
    locationName: 'Main Showroom',
    departmentName: 'Retail',
    label: 'Main Showroom · Retail',
    stateCode: 'MH',
  },
  {
    id: 'main-general',
    locationId: 1,
    departmentId: 2,
    locationName: 'Main Showroom',
    departmentName: 'General',
    label: 'Main Showroom · General',
    stateCode: 'MH',
  },
  {
    id: 'workshop-mfg',
    locationId: 2,
    departmentId: 3,
    locationName: 'Workshop',
    departmentName: 'Manufacturing',
    label: 'Workshop · Manufacturing',
    stateCode: 'MH',
  },
  {
    id: 'vault-wholesale',
    locationId: 3,
    departmentId: 4,
    locationName: 'Wholesale Vault',
    departmentName: 'Wholesale',
    label: 'Wholesale Vault · Wholesale',
    stateCode: 'MH',
  },
];

export const PROTOTYPE_RATES: readonly MetalRateTicker[] = [
  { code: '24K', labelKey: 'shell.rate24k', ratePerGram: '10,800.00' },
  { code: '22K', labelKey: 'shell.rate22k', ratePerGram: '10,000.00' },
  { code: '18K', labelKey: 'shell.rate18k', ratePerGram: '8,200.00' },
  { code: 'AG', labelKey: 'shell.rateSilver', ratePerGram: '110.00' },
];

const SHELL_NAV_ITEMS: readonly ShellNavItem[] = [
  { id: 'home', labelKey: 'nav.home', route: '/' },
  { id: 'sales', labelKey: 'nav.sales', route: '/sales/billing', requiredPermission: 'sales.invoice.view' },
  {
    id: 'purchase',
    labelKey: 'nav.purchase',
    route: '/modules/purchase',
    requiredPermission: 'purchase.order.view',
  },
  { id: 'stock', labelKey: 'nav.stock', route: '/stock/tags', requiredPermission: 'stock.tag.view' },
  {
    id: 'production',
    labelKey: 'nav.production',
    route: '/modules/production',
    requiredPermission: 'manufacturing.job.view',
  },
  {
    id: 'accounts',
    labelKey: 'nav.accounts',
    route: '/modules/accounts',
    requiredPermission: 'accounts.ledger.view',
  },
  { id: 'reports', labelKey: 'nav.reports', route: '/modules/reports', requiredPermission: 'reports.view' },
  { id: 'settings', labelKey: 'nav.settings', route: '/settings/organization', requiredPermission: 'settings.view' },
];

@Injectable({ providedIn: 'root' })
export class PrototypeSessionStore {
  readonly rolePresets = PROTOTYPE_ROLE_PRESETS;
  readonly scopes = PROTOTYPE_SCOPES;
  readonly rates = PROTOTYPE_RATES;

  readonly roleId = signal<RolePresetId>('owner');
  readonly activeScopeId = signal<string>(PROTOTYPE_SCOPES[0].id);
  readonly ratesConfigured = signal<boolean>(true);
  readonly enabledModules = signal<Record<ModuleId, boolean>>(ALL_MODULES_ENABLED);

  readonly activeRole = computed<RolePreset>(() => {
    const id = this.roleId();
    return PROTOTYPE_ROLE_PRESETS.find((preset) => preset.id === id) ?? PROTOTYPE_ROLE_PRESETS[0];
  });

  readonly activeScope = computed<ScopeOption>(() => {
    const id = this.activeScopeId();
    return PROTOTYPE_SCOPES.find((scope) => scope.id === id) ?? PROTOTYPE_SCOPES[0];
  });

  readonly permissions = computed<readonly AppPermission[]>(() => this.activeRole().permissions);

  readonly canViewCost = computed<boolean>(() => this.permissions().includes('cost.view'));

  readonly visibleNavItems = computed<readonly ShellNavItem[]>(() => {
    const activePermissions = this.permissions();
    const modules = this.enabledModules();

    return SHELL_NAV_ITEMS.filter((item) => {
      if (!modules[item.id]) {
        return false;
      }

      if (!item.requiredPermission) {
        return true;
      }

      return activePermissions.includes(item.requiredPermission);
    });
  });

  hasPermission(required: AppPermission | readonly AppPermission[]): boolean {
    const current = this.permissions();

    if (typeof required === 'string') {
      return current.includes(required);
    }

    return required.some((permission) => current.includes(permission));
  }

  setRole(roleId: RolePresetId): void {
    this.roleId.set(roleId);
  }

  setScope(scopeId: string): void {
    if (PROTOTYPE_SCOPES.some((scope) => scope.id === scopeId)) {
      this.activeScopeId.set(scopeId);
    }
  }

  setRatesConfigured(configured: boolean): void {
    this.ratesConfigured.set(configured);
  }
}
