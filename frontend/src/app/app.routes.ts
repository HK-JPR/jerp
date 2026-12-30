import { Routes } from '@angular/router';

import { authGuard } from './core/auth/auth.guard';
import { permissionGuard } from './core/auth/permission.guard';

export const routes: Routes = [
  {
    path: 'login',
    loadComponent: () => import('./features/auth/login.page').then((m) => m.LoginPage),
  },
  {
    path: '',
    loadComponent: () =>
      import('./core/layout/app-shell.component').then((m) => m.AppShellComponent),
    children: [
      {
        path: '',
        loadComponent: () => import('./features/home/home.page').then((m) => m.HomePage),
      },
      {
        path: 'forbidden',
        loadComponent: () =>
          import('./features/auth/forbidden.page').then((m) => m.ForbiddenPage),
      },
      {
        path: 'account/security',
        canActivate: [authGuard],
        loadComponent: () =>
          import('./features/account/security.page').then((m) => m.SecurityPage),
      },
      {
        path: 'settings/organization',
        canActivate: [
          permissionGuard(['core.company.view', 'core.location.view', 'core.department.view']),
        ],
        loadComponent: () =>
          import('./features/settings/organization.page').then((m) => m.OrganizationPage),
      },
      {
        path: 'settings/access',
        canActivate: [permissionGuard(['core.user.view', 'core.role.view'])],
        loadComponent: () =>
          import('./features/settings/access.page').then((m) => m.AccessPage),
      },
      {
        path: 'settings/masters',
        canActivate: [
          permissionGuard([
            'masters.metal.view',
            'masters.item.view',
            'masters.tax.view',
            'masters.payment_mode.view',
          ]),
        ],
        loadComponent: () =>
          import('./features/masters/masters.page').then((m) => m.MastersPage),
      },
      {
        path: 'settings/parties',
        canActivate: [permissionGuard('masters.party.view')],
        loadComponent: () =>
          import('./features/masters/parties.page').then((m) => m.PartiesPage),
      },
      {
        path: 'settings/rates',
        canActivate: [permissionGuard('masters.rate.view')],
        loadComponent: () =>
          import('./features/masters/rate-board.page').then((m) => m.RateBoardPage),
      },
      {
        path: 'settings/configuration',
        canActivate: [permissionGuard('core.setting.view')],
        loadComponent: () =>
          import('./features/settings/configuration.page').then((m) => m.ConfigurationPage),
      },
      {
        path: 'settings/workflows',
        canActivate: [permissionGuard('core.setting.view')],
        loadComponent: () =>
          import('./features/settings/workflows.page').then((m) => m.WorkflowsPage),
      },
      {
        path: 'settings/approvals',
        canActivate: [permissionGuard('core.approval.view')],
        loadComponent: () =>
          import('./features/settings/approvals.page').then((m) => m.ApprovalsPage),
      },
      {
        path: 'settings/audit',
        canActivate: [permissionGuard('core.audit.view')],
        loadComponent: () =>
          import('./features/settings/audit-logs.page').then((m) => m.AuditLogsPage),
      },
      {
        path: 'stock/tags',
        loadComponent: () =>
          import('./features/stock/tags-list.page').then((m) => m.TagsListPage),
      },
      {
        path: 'sales/billing',
        loadComponent: () =>
          import('./features/sales/billing.page').then((m) => m.BillingPage),
      },
      {
        path: 'ui-kit',
        loadComponent: () =>
          import('./features/ui-kit/ui-kit.page').then((m) => m.UiKitPage),
      },
      {
        path: 'modules/:moduleId',
        loadComponent: () =>
          import('./features/modules/module-preview.page').then((m) => m.ModulePreviewPage),
      },
    ],
  },
  {
    path: '**',
    redirectTo: '',
  },
];
