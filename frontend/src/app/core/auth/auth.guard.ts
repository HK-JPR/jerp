import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

import { AuthStore } from './auth.store';

export const authGuard: CanActivateFn = async (_route, state) => {
  const authStore = inject(AuthStore);
  const router = inject(Router);

  if (!authStore.initialized()) {
    await authStore.restoreSession();
  }

  if (authStore.isAuthenticated()) {
    return true;
  }

  const reason = authStore.sessionExpiredReason();
  return router.createUrlTree(['/login'], {
    queryParams: {
      ...(reason !== null ? { reason } : {}),
      redirect: state.url,
    },
  });
};
