import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject, Injector } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';

import { AuthStore, SessionExpiredReason } from '../auth/auth.store';
import { translate } from '../i18n/en';
import { ToastService } from '../../shared/ui/toast/toast.service';

const API_PATH_PATTERN = /^\/api\/v1(?:\/|\?|$)/;
const AUTH_EXEMPT_PATTERN = /^\/api\/v1\/auth\/(?:login|two-factor-challenge|logout)(?:\?|$)/;
const ME_PATH_PATTERN = /^\/api\/v1\/auth\/me(?:\?|$)/;

export const authErrorInterceptor: HttpInterceptorFn = (req, next) => {
  if (!API_PATH_PATTERN.test(req.url) || AUTH_EXEMPT_PATTERN.test(req.url)) {
    return next(req);
  }

  const injector = inject(Injector);

  return next(req).pipe(
    catchError((error: unknown) => {
      if (error instanceof HttpErrorResponse && error.status === 401) {
        const authStore = injector.get(AuthStore);
        const router = injector.get(Router);
        const toastService = injector.get(ToastService);

        const wasAuthenticated = authStore.isAuthenticated();
        const code =
          error.error !== null &&
          typeof error.error === 'object' &&
          typeof (error.error as { code?: unknown }).code === 'string'
            ? ((error.error as { code: string }).code)
            : null;

        const reason: SessionExpiredReason =
          code === 'SESSION_TIMEOUT' ? 'timeout' : 'unauthenticated';

        authStore.clearSession(reason);

        const isSilentBootProbe =
          ME_PATH_PATTERN.test(req.url) && !wasAuthenticated && code !== 'SESSION_TIMEOUT';

        if (!isSilentBootProbe) {
          toastService.show(translate('auth.sessionTimeoutToast'), 'danger');

          if (!router.url.startsWith('/login')) {
            void router.navigate(['/login'], {
              queryParams: { reason: reason ?? 'timeout' },
            });
          }
        }
      }

      return throwError(() => error);
    }),
  );
};
