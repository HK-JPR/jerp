import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import {
  CreateNumberSeriesPayload,
  NumberSeriesListResponse,
  NumberSeriesQuery,
  NumberSeriesResponse,
  SaveSettingPayload,
  SaveSettingResponse,
  SettingsResponse,
  UpdateNumberSeriesPayload,
} from './settings.model';

@Injectable({ providedIn: 'root' })
export class SettingsService {
  private readonly http = inject(HttpClient);

  getSettings(asOf?: string, locationId?: number | null): Promise<SettingsResponse> {
    let params = new HttpParams();
    if (asOf && asOf.trim() !== '') {
      params = params.set('as_of', asOf.trim());
    }
    if (locationId !== null && locationId !== undefined) {
      params = params.set('location_id', String(locationId));
    }

    return firstValueFrom(this.http.get<SettingsResponse>('/api/v1/settings', { params }));
  }

  saveSetting(payload: SaveSettingPayload): Promise<SaveSettingResponse> {
    return firstValueFrom(this.http.put<SaveSettingResponse>('/api/v1/settings', payload));
  }

  listNumberSeries(query: NumberSeriesQuery = {}): Promise<NumberSeriesListResponse> {
    let params = new HttpParams();
    if (query.page !== undefined) {
      params = params.set('page', String(query.page));
    }
    if (query.per_page !== undefined) {
      params = params.set('per_page', String(query.per_page));
    }
    if (query.search && query.search.trim() !== '') {
      params = params.set('search', query.search.trim());
    }
    if (query.doc_type && query.doc_type.trim() !== '') {
      params = params.set('filter[doc_type]', query.doc_type.trim());
    }
    if (query.location_id !== null && query.location_id !== undefined) {
      params = params.set('filter[location_id]', String(query.location_id));
    }
    if (query.fin_year && query.fin_year.trim() !== '') {
      params = params.set('filter[fin_year]', query.fin_year.trim());
    }

    return firstValueFrom(
      this.http.get<NumberSeriesListResponse>('/api/v1/number-series', { params }),
    );
  }

  createNumberSeries(payload: CreateNumberSeriesPayload): Promise<NumberSeriesResponse> {
    return firstValueFrom(
      this.http.post<NumberSeriesResponse>('/api/v1/number-series', payload),
    );
  }

  updateNumberSeries(
    id: number,
    payload: UpdateNumberSeriesPayload,
  ): Promise<NumberSeriesResponse> {
    return firstValueFrom(
      this.http.put<NumberSeriesResponse>(`/api/v1/number-series/${id}`, payload),
    );
  }
}
