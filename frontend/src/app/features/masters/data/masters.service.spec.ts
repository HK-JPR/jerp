import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { MastersService } from './masters.service';

describe('MastersService', () => {
  let service: MastersService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(MastersService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('lists filtered masters and triggers activate/deactivate with version', () => {
    service.listMetals({ search: 'gold', is_active: '1' }).subscribe((res) => {
      expect(res.meta.total).toBe(1);
    });
    const req = httpTesting.expectOne(
      (r) =>
        r.url === '/api/v1/masters/metals' &&
        r.params.get('search') === 'gold' &&
        r.params.get('filter[is_active]') === '1',
    );
    req.flush({ data: [], meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 } });

    service.setActive('metals', 3, false, 2).subscribe();
    const deactivateReq = httpTesting.expectOne('/api/v1/masters/metals/3/deactivate');
    expect(deactivateReq.request.body).toEqual({ version: 2 });
    deactivateReq.flush({ data: { id: 3, is_active: false, version: 3 } });
  });
});
