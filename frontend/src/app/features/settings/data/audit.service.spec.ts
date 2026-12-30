import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { AuditService } from './audit.service';

describe('AuditService', () => {
  let service: AuditService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(AuditService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('sends filter params when listing and exporting CSV', async () => {
    const listPromise = service.list({
      search: 'showroom',
      action: 'location.updated',
      entity: 'location',
      date_from: '2026-12-01',
      date_to: '2026-12-30',
      sort: '-created_at',
    });

    const listReq = httpTesting.expectOne((r) => r.url === '/api/v1/audit-logs');
    expect(listReq.request.params.get('search')).toBe('showroom');
    expect(listReq.request.params.get('filter[action]')).toBe('location.updated');
    expect(listReq.request.params.get('filter[entity]')).toBe('location');
    expect(listReq.request.params.get('filter[date_from]')).toBe('2026-12-01');
    expect(listReq.request.params.get('filter[date_to]')).toBe('2026-12-30');
    listReq.flush({
      data: [],
      meta: { current_page: 1, per_page: 25, total: 0, last_page: 1 },
    });
    await listPromise;

    const exportPromise = service.exportCsv({ entity: 'location' });
    const exportReq = httpTesting.expectOne((r) => r.url === '/api/v1/audit-logs/export');
    expect(exportReq.request.responseType).toBe('blob');
    expect(exportReq.request.params.get('filter[entity]')).toBe('location');
    exportReq.flush(new Blob(['ID,Action\n1,location.created'], { type: 'text/csv' }));
    const blob = await exportPromise;
    expect(blob.size).toBeGreaterThan(0);
  });
});
