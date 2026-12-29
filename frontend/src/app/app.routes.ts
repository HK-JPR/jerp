import { Routes } from '@angular/router';

import { authGuard } from './core/auth/auth.guard';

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
        path: 'account/security',
        canActivate: [authGuard],
        loadComponent: () =>
          import('./features/account/security.page').then((m) => m.SecurityPage),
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
        path: 'settings',
        pathMatch: 'full',
        redirectTo: 'settings/organization',
      },
      {
        path: 'settings/organization',
        canActivate: [authGuard],
        loadComponent: () =>
          import('./features/settings/organization/organization.page').then(
            (m) => m.OrganizationPage,
          ),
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
