import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { OrganizationService } from './organization.service';

describe('OrganizationService', () => {
  let service: OrganizationService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(OrganizationService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('fetches GST states and company profile', async () => {
    const statesPromise = service.getStates();
    httpTesting.expectOne('/api/v1/organization/states').flush({
      data: [{ code: '27', name: 'Maharashtra' }],
    });
    const statesResult = await statesPromise;
    expect(statesResult.data[0].code).toBe('27');

    const companyPromise = service.getCompany();
    httpTesting.expectOne('/api/v1/company').flush({ data: null });
    const companyResult = await companyPromise;
    expect(companyResult.data).toBeNull();
  });

  it('builds query parameters when listing locations and departments', async () => {
    const locationsPromise = service.listLocations({
      page: 2,
      per_page: 50,
      search: 'Main',
      sort: '-code',
      is_active: 'true',
      state_code: '27',
    });

    const locReq = httpTesting.expectOne((req) => req.url === '/api/v1/locations');
    expect(locReq.request.params.get('page')).toBe('2');
    expect(locReq.request.params.get('per_page')).toBe('50');
    expect(locReq.request.params.get('search')).toBe('Main');
    expect(locReq.request.params.get('sort')).toBe('-code');
    expect(locReq.request.params.get('filter[is_active]')).toBe('true');
    expect(locReq.request.params.get('filter[state_code]')).toBe('27');
    locReq.flush({
      data: [],
      meta: { current_page: 2, per_page: 50, total: 0, last_page: 1 },
    });
    await locationsPromise;

    const depPromise = service.listDepartments({ is_general: 'true', is_active: 'false' });
    const depReq = httpTesting.expectOne((req) => req.url === '/api/v1/departments');
    expect(depReq.request.params.get('filter[is_general]')).toBe('true');
    expect(depReq.request.params.get('filter[is_active]')).toBe('false');
    depReq.flush({
      data: [],
      meta: { current_page: 1, per_page: 25, total: 0, last_page: 1 },
    });
    await depPromise;
  });

  it('calls explicit activate and deactivate endpoints with optimistic version', async () => {
    const deactivateLoc = service.deactivateLocation(5, 2);
    const req1 = httpTesting.expectOne('/api/v1/locations/5/deactivate');
    expect(req1.request.method).toBe('POST');
    expect(req1.request.body).toEqual({ version: 2 });
    req1.flush({ data: { id: 5, is_active: false, version: 3 } });
    await deactivateLoc;

    const activateDep = service.activateDepartment(9, 4);
    const req2 = httpTesting.expectOne('/api/v1/departments/9/activate');
    expect(req2.request.method).toBe('POST');
    expect(req2.request.body).toEqual({ version: 4 });
    req2.flush({ data: { id: 9, is_active: true, version: 5 } });
    await activateDep;
  });
});
