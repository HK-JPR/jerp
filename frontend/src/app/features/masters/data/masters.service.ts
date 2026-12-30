import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

import {
  CategoryItem,
  ChargeChartItem,
  MasterListQuery,
  MetalItem,
  PaginatedResult,
  PaymentModeItem,
  ProductItem,
  PurityItem,
  StoneItem,
  TaxCodeItem,
} from './masters.model';

@Injectable({ providedIn: 'root' })
export class MastersService {
  private readonly http = inject(HttpClient);

  private buildParams(query: MasterListQuery = {}): HttpParams {
    let params = new HttpParams().set('per_page', String(query.per_page ?? 100));
    if (query.search?.trim()) {
      params = params.set('search', query.search.trim());
    }
    if (query.is_active === '1' || query.is_active === '0') {
      params = params.set('filter[is_active]', query.is_active);
    }
    return params;
  }

  list<T>(resource: string, query: MasterListQuery = {}): Observable<PaginatedResult<T>> {
    return this.http.get<PaginatedResult<T>>(`/api/v1/masters/${resource}`, {
      params: this.buildParams(query),
    });
  }

  create<T>(resource: string, payload: Record<string, unknown>): Observable<T> {
    return this.http
      .post<{ data: T }>(`/api/v1/masters/${resource}`, payload)
      .pipe(map((r) => r.data));
  }

  update<T>(resource: string, id: number, payload: Record<string, unknown>): Observable<T> {
    return this.http
      .put<{ data: T }>(`/api/v1/masters/${resource}/${id}`, payload)
      .pipe(map((r) => r.data));
  }

  setActive<T>(resource: string, id: number, active: boolean, version: number): Observable<T> {
    const action = active ? 'activate' : 'deactivate';
    return this.http
      .post<{ data: T }>(`/api/v1/masters/${resource}/${id}/${action}`, { version })
      .pipe(map((r) => r.data));
  }

  listMetals(q?: MasterListQuery): Observable<PaginatedResult<MetalItem>> {
    return this.list<MetalItem>('metals', q);
  }
  listPurities(q?: MasterListQuery): Observable<PaginatedResult<PurityItem>> {
    return this.list<PurityItem>('purities', q);
  }
  listCategories(q?: MasterListQuery): Observable<PaginatedResult<CategoryItem>> {
    return this.list<CategoryItem>('categories', q);
  }
  listItems(q?: MasterListQuery): Observable<PaginatedResult<ProductItem>> {
    return this.list<ProductItem>('items', q);
  }
  listStones(q?: MasterListQuery): Observable<PaginatedResult<StoneItem>> {
    return this.list<StoneItem>('stones', q);
  }
  listChargeCharts(q?: MasterListQuery): Observable<PaginatedResult<ChargeChartItem>> {
    return this.list<ChargeChartItem>('charge-charts', q);
  }
  listTaxCodes(q?: MasterListQuery): Observable<PaginatedResult<TaxCodeItem>> {
    return this.list<TaxCodeItem>('tax-codes', q);
  }
  listPaymentModes(q?: MasterListQuery): Observable<PaginatedResult<PaymentModeItem>> {
    return this.list<PaymentModeItem>('payment-modes', q);
  }
}
