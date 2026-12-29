import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { OrganizationService } from './organization.service';

describe('OrganizationService', () => {
  let service: OrganizationService;
  let httpMock: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(OrganizationService);
    httpMock = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpMock.verify();
  });

  it('requests state codes and company profile', () => {
    service.getStateCodes().subscribe();
    const stateReq = httpMock.expectOne('/api/v1/reference/state-codes');
    expect(stateReq.request.method).toBe('GET');
    stateReq.flush({ data: [{ code: '27', name: 'Maharashtra' }] });

    service.getCompany().subscribe();
    const companyReq = httpMock.expectOne('/api/v1/company');
    expect(companyReq.request.method).toBe('GET');
    companyReq.flush({ data: { id: 1 } });
  });

  it('sends query filters for locations and departments', () => {
    service.listLocations({ q: 'Jaipur', isActive: '1', stateCode: '08', sort: '-code' }).subscribe();
    const req = httpMock.expectOne((r) => r.url === '/api/v1/locations');
    expect(req.request.method).toBe('GET');
    expect(req.request.params.get('q')).toBe('Jaipur');
    expect(req.request.params.get('filter[is_active]')).toBe('1');
    expect(req.request.params.get('filter[state_code]')).toBe('08');
    expect(req.request.params.get('sort')).toBe('-code');
    expect(req.request.params.get('per_page')).toBe('200');
    req.flush({ data: [], meta: { current_page: 1, per_page: 200, total: 0, last_page: 1 } });
  });

  it('sends PUT with version when updating locations and departments', () => {
    service
      .updateLocation(7, {
        code: 'MAIN',
        name: 'Main Showroom',
        state_code: '27',
        gstin: null,
        address: null,
        city: 'Mumbai',
        pincode: null,
        phone: null,
        email: null,
        is_active: false,
        version: 3,
      })
      .subscribe();
    const locReq = httpMock.expectOne('/api/v1/locations/7');
    expect(locReq.request.method).toBe('PUT');
    expect(locReq.request.body.version).toBe(3);
    locReq.flush({ data: { id: 7 } });

    service
      .updateDepartment(4, {
        code: 'VLT',
        name: 'Vault',
        is_active: true,
        version: 2,
      })
      .subscribe();
    const deptReq = httpMock.expectOne('/api/v1/departments/4');
    expect(deptReq.request.method).toBe('PUT');
    expect(deptReq.request.body.version).toBe(2);
    deptReq.flush({ data: { id: 4 } });
  });
});
