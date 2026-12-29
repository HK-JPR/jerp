import { provideHttpClient, withFetch, withInterceptors, withXsrfConfiguration } from '@angular/common/http';
import {
  ApplicationConfig,
  inject,
  provideAppInitializer,
  provideExperimentalZonelessChangeDetection,
} from '@angular/core';
import { provideRouter } from '@angular/router';

import { routes } from './app.routes';
import { AuthStore } from './core/auth/auth.store';
import { SessionTimeoutService } from './core/auth/session-timeout.service';
import { authErrorInterceptor } from './core/http/auth-error.interceptor';
import { sanctumInterceptor } from './core/http/sanctum.interceptor';

export const appConfig: ApplicationConfig = {
  providers: [
    provideExperimentalZonelessChangeDetection(),
    provideRouter(routes),
    provideHttpClient(
      withFetch(),
      withXsrfConfiguration({
        cookieName: 'XSRF-TOKEN',
        headerName: 'X-XSRF-TOKEN',
      }),
      withInterceptors([sanctumInterceptor, authErrorInterceptor]),
    ),
    provideAppInitializer(() => {
      const sessionTimeout = inject(SessionTimeoutService);
      sessionTimeout.start();
      return inject(AuthStore).restoreSession();
    }),
  ],
};
