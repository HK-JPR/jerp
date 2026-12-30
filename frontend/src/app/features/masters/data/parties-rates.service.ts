import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable, signal } from '@angular/core';
import { map, Observable, tap } from 'rxjs';

import { PaginatedResult } from './masters.model';
import {
  CreateMetalRatePayload,
  GstStateOption,
  LocationOption,
  MetalRateHistoryItem,
  MetalRateHistoryQuery,
  PartyItem,
  PartyListQuery,
  PartyPanRevealResponse,
  PartySavePayload,
  TodayRateBoard,
} from './parties-rates.model';

@Injectable({ providedIn: 'root' })
export class PartiesRatesService {
  private readonly http = inject(HttpClient);

  /** Incremented whenever a new metal rate is published so shell chips refresh live. */
  readonly ratesRevision = signal<number>(0);

  listParties(query: PartyListQuery = {}): Observable<PaginatedResult<PartyItem>> {
    let params = new HttpParams().set('per_page', String(query.per_page ?? 100));
    if (query.search?.trim()) {
      params = params.set('search', query.search.trim());
    }
    if (query.type) {
      params = params.set('filter[type]', query.type);
    }
    if (query.state_code?.trim()) {
      params = params.set('filter[state_code]', query.state_code.trim());
    }
    if (query.is_active === '1' || query.is_active === '0') {
      params = params.set('filter[is_active]', query.is_active);
    }
    return this.http.get<PaginatedResult<PartyItem>>('/api/v1/masters/parties', { params });
  }

  createParty(payload: PartySavePayload): Observable<PartyItem> {
    return this.http
      .post<{ data: PartyItem }>('/api/v1/masters/parties', payload)
      .pipe(map((r) => r.data));
  }

  updateParty(id: number, payload: PartySavePayload): Observable<PartyItem> {
    return this.http
      .put<{ data: PartyItem }>(`/api/v1/masters/parties/${id}`, payload)
      .pipe(map((r) => r.data));
  }

  setPartyActive(id: number, active: boolean, version: number): Observable<PartyItem> {
    const action = active ? 'activate' : 'deactivate';
    return this.http
      .post<{ data: PartyItem }>(`/api/v1/masters/parties/${id}/${action}`, { version })
      .pipe(map((r) => r.data));
  }

  revealPartyPan(id: number): Observable<PartyPanRevealResponse> {
    return this.http
      .post<{ data: PartyPanRevealResponse }>(`/api/v1/masters/parties/${id}/reveal-pan`, {})
      .pipe(map((r) => r.data));
  }

  listGstStates(): Observable<GstStateOption[]> {
    return this.http
      .get<{ data: GstStateOption[] }>('/api/v1/organization/states')
      .pipe(map((r) => r.data));
  }

  listLocations(): Observable<LocationOption[]> {
    return this.http
      .get<{ data: LocationOption[] }>('/api/v1/organization/locations', {
        params: new HttpParams().set('per_page', '100').set('filter[is_active]', '1'),
      })
      .pipe(map((r) => r.data));
  }

  getTodayRates(locationId?: number | null, date?: string | null): Observable<TodayRateBoard> {
    let params = new HttpParams();
    if (locationId) {
      params = params.set('location_id', String(locationId));
    }
    if (date?.trim()) {
      params = params.set('date', date.trim());
    }
    return this.http
      .get<{ data: TodayRateBoard }>('/api/v1/masters/rates/today', { params })
      .pipe(map((r) => r.data));
  }

  listRateHistory(
    query: MetalRateHistoryQuery = {},
  ): Observable<PaginatedResult<MetalRateHistoryItem>> {
    let params = new HttpParams().set('per_page', String(query.per_page ?? 100));
    if (query.metal_id) {
      params = params.set('filter[metal_id]', String(query.metal_id));
    }
    if (query.purity_id) {
      params = params.set('filter[purity_id]', String(query.purity_id));
    }
    if (query.location_id) {
      params = params.set('filter[location_id]', query.location_id);
    }
    if (query.date_from) {
      params = params.set('filter[date_from]', query.date_from);
    }
    if (query.date_to) {
      params = params.set('filter[date_to]', query.date_to);
    }
    return this.http.get<PaginatedResult<MetalRateHistoryItem>>('/api/v1/masters/rates', {
      params,
    });
  }

  createRate(payload: CreateMetalRatePayload): Observable<MetalRateHistoryItem> {
    return this.http
      .post<{ data: MetalRateHistoryItem }>('/api/v1/masters/rates', payload)
      .pipe(
        map((r) => r.data),
        tap(() => this.ratesRevision.update((v) => v + 1)),
      );
  }
}
