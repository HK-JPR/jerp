import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { PartiesRatesService } from './parties-rates.service';

describe('PartiesRatesService', () => {
  let service: PartiesRatesService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(PartiesRatesService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  it('lists parties with filters and calls audited PAN reveal endpoint', () => {
    service.listParties({ search: 'Meera', type: 'customer', is_active: '1' }).subscribe((res) => {
      expect(res.data.length).toBe(1);
    });

    const listReq = http.expectOne(
      (r) =>
        r.url === '/api/v1/masters/parties' &&
        r.params.get('search') === 'Meera' &&
        r.params.get('filter[type]') === 'customer' &&
        r.params.get('filter[is_active]') === '1',
    );
    listReq.flush({
      data: [{ id: 1, code: 'PTY-0001', name: 'Meera', pan_masked: '******234F', has_pan: true }],
      meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
    });

    service.revealPartyPan(1).subscribe((res) => {
      expect(res.pan).toBe('ABCDE1234F');
    });

    const revealReq = http.expectOne('/api/v1/masters/parties/1/reveal-pan');
    expect(revealReq.request.method).toBe('POST');
    revealReq.flush({ data: { party_id: 1, pan: 'ABCDE1234F', pan_masked: '******234F' } });
  });

  it('fetches today rate board and increments ratesRevision when publishing a rate', () => {
    expect(service.ratesRevision()).toBe(0);

    service.getTodayRates(2, '2026-12-30').subscribe((board) => {
      expect(board.location_id).toBe(2);
    });

    const boardReq = http.expectOne(
      (r) =>
        r.url === '/api/v1/masters/rates/today' &&
        r.params.get('location_id') === '2' &&
        r.params.get('date') === '2026-12-30',
    );
    boardReq.flush({
      data: {
        date: '2026-12-30',
        timezone: 'Asia/Kolkata',
        location_id: 2,
        has_any_today_rate: true,
        has_all_today_rates: false,
        rates: [],
      },
    });

    service
      .createRate({ metal_id: 1, purity_id: 2, sale_rate: '7100.00', buy_rate: '6900.00' })
      .subscribe((rate) => {
        expect(rate.sale_rate).toBe('7100.00');
      });

    const postReq = http.expectOne('/api/v1/masters/rates');
    expect(postReq.request.method).toBe('POST');
    postReq.flush({
      data: {
        id: 10,
        metal_id: 1,
        purity_id: 2,
        location_id: null,
        sale_rate: '7100.00',
        buy_rate: '6900.00',
        effective_at: '2026-12-30T05:00:00Z',
        user_id: 1,
        created_at: '2026-12-30T05:00:00Z',
      },
    });

    expect(service.ratesRevision()).toBe(1);
  });
});
