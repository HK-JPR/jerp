import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { sanctumInterceptor } from '../../../core/http/sanctum.interceptor';
import { HealthReport } from './health.model';
import { HealthService } from './health.service';

describe('HealthService', () => {
  let service: HealthService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(withInterceptors([sanctumInterceptor])),
        provideHttpClientTesting(),
      ],
    });

    service = TestBed.inject(HealthService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('requests /api/v1/health with credentials and returns report', () => {
    let actual: HealthReport | undefined;

    service.getHealth().subscribe((report) => {
      actual = report;
    });

    const req = httpTesting.expectOne('/api/v1/health');
    expect(req.request.method).toBe('GET');
    expect(req.request.withCredentials).toBeTrue();

    const payload: HealthReport = {
      status: 'ok',
      checks: { database: 'ok' },
      timestamp: '2026-12-26T10:00:00Z',
    };
    req.flush(payload);

    expect(actual).toEqual(payload);
  });

  it('returns structured degraded report when backend responds with 503 health payload', () => {
    let actual: HealthReport | undefined;

    service.getHealth().subscribe((report) => {
      actual = report;
    });

    const req = httpTesting.expectOne('/api/v1/health');
    const degradedPayload: HealthReport = {
      status: 'error',
      checks: { database: 'error' },
      timestamp: '2026-12-26T10:00:00Z',
    };
    req.flush(degradedPayload, { status: 503, statusText: 'Service Unavailable' });

    expect(actual).toEqual(degradedPayload);
  });

  it('propagates transport and non-health errors', () => {
    let errorStatus: number | undefined;

    service.getHealth().subscribe({
      error: (err: { status?: number }) => {
        errorStatus = err.status;
      },
    });

    const req = httpTesting.expectOne('/api/v1/health');
    req.flush('Gateway Timeout', { status: 504, statusText: 'Gateway Timeout' });

    expect(errorStatus).toBe(504);
  });
});
