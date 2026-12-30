import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

import {
  KarigarReconciliationPreviewRequest,
  KarigarReconciliationPreviewResponse,
  RateCutPreviewRequest,
  RateCutPreviewResponse,
  RetailPreviewRequest,
  RetailPreviewResponse,
  WholesalePreviewRequest,
  WholesalePreviewResponse,
} from './calculation.model';

/**
 * Thin client wrapper around POST /api/v1/calculations/preview.
 * All price, weight, purity, wastage, tax, and reconciliation math stays on the server.
 */
@Injectable({ providedIn: 'root' })
export class CalculationService {
  private readonly http = inject(HttpClient);
  private readonly endpoint = '/api/v1/calculations/preview';

  previewRetail(payload: RetailPreviewRequest): Observable<RetailPreviewResponse> {
    return this.http
      .post<{ data: RetailPreviewResponse }>(this.endpoint, {
        ...payload,
        mode: 'retail',
      })
      .pipe(map((r) => r.data));
  }

  previewWholesale(payload: WholesalePreviewRequest): Observable<WholesalePreviewResponse> {
    return this.http
      .post<{ data: WholesalePreviewResponse }>(this.endpoint, payload)
      .pipe(map((r) => r.data));
  }

  previewRateCut(payload: RateCutPreviewRequest): Observable<RateCutPreviewResponse> {
    return this.http
      .post<{ data: RateCutPreviewResponse }>(this.endpoint, payload)
      .pipe(map((r) => r.data));
  }

  previewKarigarReconciliation(
    payload: KarigarReconciliationPreviewRequest,
  ): Observable<KarigarReconciliationPreviewResponse> {
    return this.http
      .post<{ data: KarigarReconciliationPreviewResponse }>(this.endpoint, payload)
      .pipe(map((r) => r.data));
  }
}
