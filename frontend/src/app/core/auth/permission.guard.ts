import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

import { AuthStore } from './auth.store';

export function permissionGuard(required: string | readonly string[]): CanActivateFn {
  return async (_route, state) => {
    const authStore = inject(AuthStore);
    const router = inject(Router);

    if (!authStore.initialized()) {
      await authStore.restoreSession();
    }

    if (!authStore.isAuthenticated()) {
      const reason = authStore.sessionExpiredReason();
      return router.createUrlTree(['/login'], {
        queryParams: {
          ...(reason !== null ? { reason } : {}),
          redirect: state.url,
        },
      });
    }

    if (authStore.hasPermission(required)) {
      return true;
    }

    return router.createUrlTree(['/forbidden']);
  };
}
