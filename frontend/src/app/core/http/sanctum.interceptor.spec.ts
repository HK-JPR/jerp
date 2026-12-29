import { DOCUMENT } from '@angular/common';
import { HttpClient, provideHttpClient, withInterceptors, withXsrfConfiguration } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { sanctumInterceptor } from './sanctum.interceptor';

describe('sanctumInterceptor', () => {
  let http: HttpClient;
  let httpTesting: HttpTestingController;
  let mockDocument: { cookie: string };

  beforeEach(() => {
    mockDocument = { cookie: '' };

    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        { provide: DOCUMENT, useValue: mockDocument },
        provideHttpClient(
          withXsrfConfiguration({
            cookieName: 'XSRF-TOKEN',
            headerName: 'X-XSRF-TOKEN',
          }),
          withInterceptors([sanctumInterceptor]),
        ),
        provideHttpClientTesting(),
      ],
    });

    http = TestBed.inject(HttpClient);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('adds withCredentials and Accept application/json to /api requests', () => {
    http.get('/api/v1/health').subscribe();

    const req = httpTesting.expectOne('/api/v1/health');
    expect(req.request.withCredentials).toBeTrue();
    expect(req.request.headers.get('Accept')).toBe('application/json');
    req.flush({ status: 'ok' });
  });

  it('adds withCredentials to /sanctum/csrf-cookie requests', () => {
    http.get('/sanctum/csrf-cookie', { responseType: 'text' }).subscribe();

    const req = httpTesting.expectOne('/sanctum/csrf-cookie');
    expect(req.request.withCredentials).toBeTrue();
    expect(req.request.headers.get('Accept')).toBe('application/json');
    req.flush('');
  });

  it('attaches X-XSRF-TOKEN header on mutating /api requests when cookie is set', () => {
    mockDocument.cookie = 'XSRF-TOKEN=encoded%2Btoken%3D1';

    http.post('/api/v1/probe', { ping: true }).subscribe();

    const req = httpTesting.expectOne('/api/v1/probe');
    expect(req.request.withCredentials).toBeTrue();
    expect(req.request.headers.get('X-XSRF-TOKEN')).toBe('encoded+token=1');
    req.flush({ ok: true });
  });

  it('leaves external URLs untouched without credentials', () => {
    http.get('https://external.example/api/v1/health').subscribe();

    const req = httpTesting.expectOne('https://external.example/api/v1/health');
    expect(req.request.withCredentials).toBeFalse();
    expect(req.request.headers.has('Accept')).toBeFalse();
    req.flush({});
  });
});
