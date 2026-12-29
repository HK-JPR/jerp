import { DOCUMENT } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import { inject, Injectable, signal } from '@angular/core';
import { catchError, finalize, map, Observable, shareReplay, tap, throwError } from 'rxjs';

export type CsrfStatus = 'idle' | 'loading' | 'ready' | 'error';

@Injectable({ providedIn: 'root' })
export class CsrfService {
  private readonly http = inject(HttpClient);
  private readonly document = inject(DOCUMENT);

  readonly status = signal<CsrfStatus>('idle');
  readonly hasToken = signal<boolean>(this.readXsrfToken() !== null);

  private inFlight$: Observable<void> | null = null;

  ensureCsrfCookie(): Observable<void> {
    if (this.inFlight$) {
      return this.inFlight$;
    }

    this.status.set('loading');

    this.inFlight$ = this.http.get('/sanctum/csrf-cookie', { responseType: 'text' }).pipe(
      map(() => undefined),
      tap(() => {
        this.hasToken.set(this.readXsrfToken() !== null);
        this.status.set('ready');
      }),
      catchError((error: unknown) => {
        this.hasToken.set(this.readXsrfToken() !== null);
        this.status.set('error');
        return throwError(() => error);
      }),
      finalize(() => {
        this.inFlight$ = null;
      }),
      shareReplay(1),
    );

    return this.inFlight$;
  }

  readXsrfToken(): string | null {
    const rawCookie = this.document.cookie ?? '';

    if (rawCookie === '') {
      return null;
    }

    for (const part of rawCookie.split(';')) {
      const trimmed = part.trim();

      if (!trimmed.startsWith('XSRF-TOKEN=')) {
        continue;
      }

      const rawValue = trimmed.slice('XSRF-TOKEN='.length);

      if (rawValue === '') {
        return null;
      }

      try {
        return decodeURIComponent(rawValue);
      } catch {
        return rawValue;
      }
    }

    return null;
  }
}
