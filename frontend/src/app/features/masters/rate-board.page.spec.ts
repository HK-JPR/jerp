import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { RateBoardPage } from './rate-board.page';

describe('RateBoardPage', () => {
  let http: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [RateBoardPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();
    http = TestBed.inject(HttpTestingController);
    authStore = TestBed.inject(AuthStore);
  });

  afterEach(() => {
    http.verify();
  });

  it('shows no-permission state without masters.rate.view', async () => {
    const fixture = TestBed.createComponent(RateBoardPage);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.componentInstance.historyTableState()).toBe('no-permission');
  });

  it('loads today board and publishes a new append-only rate entry', async () => {
    spyOn(authStore, 'hasPermission').and.returnValue(true);
    const fixture = TestBed.createComponent(RateBoardPage);
    fixture.detectChanges();

    http.expectOne((r) => r.url === '/api/v1/organization/locations').flush({ data: [] });
    http.expectOne((r) => r.url === '/api/v1/masters/rates/today').flush({
      data: {
        date: '2026-12-30',
        timezone: 'Asia/Kolkata',
        location_id: null,
        has_any_today_rate: true,
        has_all_today_rates: true,
        rates: [
          {
            metal_id: 1,
            metal_code: 'GOLD',
            metal_name: 'Gold',
            purity_id: 2,
            purity_name: '22K',
            purity_percent: '91.600',
            rate_id: 1,
            location_id: null,
            location_name: null,
            sale_rate: '7040.00',
            buy_rate: '6840.00',
            effective_at: '2026-12-30T04:30:00Z',
            source: 'company',
            is_today: true,
          },
        ],
      },
    });
    http.expectOne((r) => r.url === '/api/v1/masters/rates').flush({
      data: [],
      meta: { current_page: 1, per_page: 100, total: 0, last_page: 1 },
    });

    await fixture.whenStable();
    fixture.detectChanges();

    const row = fixture.componentInstance.purityOptions()[0];
    fixture.componentInstance.openPublishForRow(row);
    fixture.componentInstance.form.patchValue({ sale_rate: '7090.00', buy_rate: '6890.00' });
    fixture.componentInstance.publishRate();

    const postReq = http.expectOne('/api/v1/masters/rates');
    expect(postReq.request.method).toBe('POST');
    postReq.flush({
      data: {
        id: 2,
        metal_id: 1,
        purity_id: 2,
        location_id: null,
        sale_rate: '7090.00',
        buy_rate: '6890.00',
        effective_at: '2026-12-30T05:00:00Z',
        user_id: 1,
        created_at: '2026-12-30T05:00:00Z',
      },
    });

    http.expectOne((r) => r.url === '/api/v1/masters/rates/today').flush({
      data: {
        date: '2026-12-30',
        timezone: 'Asia/Kolkata',
        location_id: null,
        has_any_today_rate: true,
        has_all_today_rates: true,
        rates: [],
      },
    });
    http.expectOne((r) => r.url === '/api/v1/masters/rates').flush({
      data: [],
      meta: { current_page: 1, per_page: 100, total: 0, last_page: 1 },
    });

    expect(fixture.componentInstance.dialogOpen()).toBeFalse();
  });
});
