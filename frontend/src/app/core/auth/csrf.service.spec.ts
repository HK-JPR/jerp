import { DOCUMENT } from '@angular/common';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { sanctumInterceptor } from '../http/sanctum.interceptor';
import { CsrfService } from './csrf.service';

describe('CsrfService', () => {
  let service: CsrfService;
  let httpTesting: HttpTestingController;
  let mockDocument: { cookie: string };

  beforeEach(() => {
    mockDocument = { cookie: '' };

    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        { provide: DOCUMENT, useValue: mockDocument },
        provideHttpClient(withInterceptors([sanctumInterceptor])),
        provideHttpClientTesting(),
      ],
    });

    service = TestBed.inject(CsrfService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('calls /sanctum/csrf-cookie with credentials and detects XSRF-TOKEN cookie', () => {
    expect(service.status()).toBe('idle');
    expect(service.hasToken()).toBeFalse();

    let completed = false;
    service.ensureCsrfCookie().subscribe(() => {
      completed = true;
    });

    expect(service.status()).toBe('loading');

    const req = httpTesting.expectOne('/sanctum/csrf-cookie');
    expect(req.request.method).toBe('GET');
    expect(req.request.withCredentials).toBeTrue();

    mockDocument.cookie = 'jewellery-erp-session=abc; XSRF-TOKEN=csrf%2F123%3D';
    req.flush('', { status: 204, statusText: 'No Content' });

    expect(completed).toBeTrue();
    expect(service.status()).toBe('ready');
    expect(service.hasToken()).toBeTrue();
    expect(service.readXsrfToken()).toBe('csrf/123=');
  });

  it('deduplicates concurrent csrf-cookie requests', () => {
    let completions = 0;

    service.ensureCsrfCookie().subscribe(() => {
      completions += 1;
    });
    service.ensureCsrfCookie().subscribe(() => {
      completions += 1;
    });

    const req = httpTesting.expectOne('/sanctum/csrf-cookie');
    req.flush('', { status: 204, statusText: 'No Content' });

    expect(completions).toBe(2);
  });

  it('sets error status when csrf-cookie request fails', () => {
    let errored = false;

    service.ensureCsrfCookie().subscribe({
      error: () => {
        errored = true;
      },
    });

    const req = httpTesting.expectOne('/sanctum/csrf-cookie');
    req.flush('Server Error', { status: 500, statusText: 'Internal Server Error' });

    expect(errored).toBeTrue();
    expect(service.status()).toBe('error');
  });
});
