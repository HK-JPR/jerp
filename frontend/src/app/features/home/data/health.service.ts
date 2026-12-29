import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { catchError, Observable, of, throwError } from 'rxjs';

import { HealthReport } from './health.model';

function isHealthReport(value: unknown): value is HealthReport {
  if (typeof value !== 'object' || value === null) {
    return false;
  }

  const candidate = value as Record<string, unknown>;
  const checks = candidate['checks'];

  if (typeof checks !== 'object' || checks === null) {
    return false;
  }

  const database = (checks as Record<string, unknown>)['database'];

  return (
    (candidate['status'] === 'ok' || candidate['status'] === 'error') &&
    (database === 'ok' || database === 'error') &&
    typeof candidate['timestamp'] === 'string'
  );
}

@Injectable({ providedIn: 'root' })
export class HealthService {
  private readonly http = inject(HttpClient);

  getHealth(): Observable<HealthReport> {
    return this.http.get<HealthReport>('/api/v1/health').pipe(
      catchError((error: unknown) => {
        if (error instanceof HttpErrorResponse && error.status === 503 && isHealthReport(error.error)) {
          return of(error.error);
        }

        return throwError(() => error);
      }),
    );
  }
}
