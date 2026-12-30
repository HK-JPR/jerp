import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { SettingsService } from './settings.service';

describe('SettingsService', () => {
  let service: SettingsService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(SettingsService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('sends as_of and location_id when fetching and saves decimal string setting values', async () => {
    const getPromise = service.getSettings('2027-01-01', 2);
    const getReq = httpTesting.expectOne((r) => r.url === '/api/v1/settings');
    expect(getReq.request.params.get('as_of')).toBe('2027-01-01');
    expect(getReq.request.params.get('location_id')).toBe('2');
    getReq.flush({
      data: { as_of: '2027-01-01', location_id: 2, groups: [], settings: [] },
      meta: { locations: [], current_fin_year: '2026-27' },
    });
    await getPromise;

    const savePromise = service.saveSetting({
      key: 'gst.jewellery_rate',
      value: '3.50',
      effective_from: '2027-01-01',
      location_id: null,
    });
    const saveReq = httpTesting.expectOne('/api/v1/settings');
    expect(saveReq.request.method).toBe('PUT');
    expect(saveReq.request.body.value).toBe('3.50');
    saveReq.flush({
      data: {
        id: 1,
        key: 'gst.jewellery_rate',
        location_id: null,
        value: '3.50',
        effective_from: '2027-01-01',
        updated_at: null,
      },
    });
    await savePromise;
  });

  it('sends filters and payloads for number series endpoints', async () => {
    const listPromise = service.listNumberSeries({
      doc_type: 'sales_invoice',
      location_id: 1,
      fin_year: '2026-27',
    });
    const listReq = httpTesting.expectOne((r) => r.url === '/api/v1/number-series');
    expect(listReq.request.params.get('filter[doc_type]')).toBe('sales_invoice');
    expect(listReq.request.params.get('filter[location_id]')).toBe('1');
    expect(listReq.request.params.get('filter[fin_year]')).toBe('2026-27');
    listReq.flush({
      data: [],
      meta: {
        current_page: 1,
        per_page: 50,
        total: 0,
        last_page: 1,
        doc_types: [],
        locations: [],
        current_fin_year: '2026-27',
        gst_max_length: 16,
      },
    });
    await listPromise;

    const createPromise = service.createNumberSeries({
      doc_type: 'sales_invoice',
      location_id: 1,
      fin_year: '2026-27',
      prefix: 'SI/MAIN/',
      next_number: 1,
      padding: 5,
    });
    const createReq = httpTesting.expectOne('/api/v1/number-series');
    expect(createReq.request.method).toBe('POST');
    createReq.flush({ data: { id: 10 } });
    await createPromise;

    const updatePromise = service.updateNumberSeries(10, {
      prefix: 'SI/MUM/',
      next_number: 2,
      padding: 5,
      version: 1,
    });
    const updateReq = httpTesting.expectOne('/api/v1/number-series/10');
    expect(updateReq.request.method).toBe('PUT');
    expect(updateReq.request.body.version).toBe(1);
    updateReq.flush({ data: { id: 10, version: 2 } });
    await updatePromise;
  });
});
