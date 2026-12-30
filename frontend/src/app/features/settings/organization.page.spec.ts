import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { ConfirmService } from '../../shared/ui/confirm/confirm.service';
import { Company, DepartmentItem, LocationItem } from './data/organization.model';
import { OrganizationPage } from './organization.page';

const SAMPLE_STATES = [
  { code: '08', name: 'Rajasthan' },
  { code: '27', name: 'Maharashtra' },
];

const SAMPLE_COMPANY: Company = {
  id: 1,
  legal_name: 'Alankar Jewels Pvt. Ltd.',
  trade_name: 'Alankar Jewels',
  address: '142 Zaveri Bazaar',
  city: 'Mumbai',
  state_code: '27',
  state_name: 'Maharashtra',
  pincode: '400002',
  gstin: '27AAACA1234A1Z5',
  pan: 'AAACA1234A',
  phone: '+912240012345',
  email: 'accounts@alankarjewels.in',
  website: 'https://alankarjewels.in',
  financial_year_start_month: 4,
  timezone: 'Asia/Kolkata',
  currency_code: 'INR',
  version: 1,
  created_at: '2026-12-29T10:00:00Z',
  updated_at: '2026-12-29T10:00:00Z',
};

const SAMPLE_LOCATION: LocationItem = {
  id: 10,
  code: 'MAIN',
  name: 'Main Showroom',
  address: '142 Zaveri Bazaar',
  city: 'Mumbai',
  state_code: '27',
  state_name: 'Maharashtra',
  pincode: '400002',
  gstin: '27AAACA1234A1Z5',
  phone: '+912240012345',
  email: 'main@alankarjewels.in',
  is_active: true,
  version: 1,
  created_at: '2026-12-29T10:00:00Z',
  updated_at: '2026-12-29T10:00:00Z',
};

const SAMPLE_DEPARTMENT: DepartmentItem = {
  id: 20,
  code: 'GEN',
  name: 'General',
  is_general: true,
  is_active: true,
  version: 1,
  created_at: '2026-12-29T10:00:00Z',
  updated_at: '2026-12-29T10:00:00Z',
};

function flushInitialRequests(
  httpTesting: HttpTestingController,
  options?: { company?: Company | null; locations?: LocationItem[]; departments?: DepartmentItem[] },
): void {
  httpTesting.expectOne('/api/v1/organization/states').flush({ data: SAMPLE_STATES });
  httpTesting.expectOne('/api/v1/company').flush({
    data: options?.company === undefined ? SAMPLE_COMPANY : options.company,
  });
  httpTesting
    .expectOne((req) => req.url === '/api/v1/locations')
    .flush({
      data: options?.locations ?? [SAMPLE_LOCATION],
      meta: { current_page: 1, per_page: 200, total: (options?.locations ?? [SAMPLE_LOCATION]).length, last_page: 1 },
    });
  httpTesting
    .expectOne((req) => req.url === '/api/v1/departments')
    .flush({
      data: options?.departments ?? [SAMPLE_DEPARTMENT],
      meta: { current_page: 1, per_page: 200, total: (options?.departments ?? [SAMPLE_DEPARTMENT]).length, last_page: 1 },
    });
}

describe('OrganizationPage', () => {
  let httpTesting: HttpTestingController;
  let confirmService: ConfirmService;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [OrganizationPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    httpTesting = TestBed.inject(HttpTestingController);
    confirmService = TestBed.inject(ConfirmService);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('loads company profile, saves updates with version, and surfaces 409 conflicts', async () => {
    const fixture = TestBed.createComponent(OrganizationPage);
    fixture.detectChanges();
    flushInitialRequests(httpTesting);
    await fixture.whenStable();
    fixture.detectChanges();

    const component = fixture.componentInstance;
    expect(component.companyState()).toBe('ready');
    expect(component.companyForm.controls.legal_name.value).toBe('Alankar Jewels Pvt. Ltd.');

    component.companyForm.controls.legal_name.setValue('Updated Jewels Pvt. Ltd.');
    const savePromise = component.saveCompany();
    const putReq = httpTesting.expectOne('/api/v1/company');
    expect(putReq.request.method).toBe('PUT');
    expect(putReq.request.body.version).toBe(1);
    putReq.flush(
      {
        message: 'Company profile was updated by another user.',
        code: 'VERSION_CONFLICT',
        errors: {},
      },
      { status: 409, statusText: 'Conflict' },
    );
    await savePromise;
    fixture.detectChanges();

    expect(component.companyConflict()).toBeTrue();
    const host = fixture.nativeElement as HTMLElement;
    expect(host.querySelector('[data-testid="company-conflict-alert"]')).not.toBeNull();
  });

  it('shows no-permission state when company API returns 403', async () => {
    const fixture = TestBed.createComponent(OrganizationPage);
    fixture.detectChanges();

    httpTesting.expectOne('/api/v1/organization/states').flush({ data: SAMPLE_STATES });
    httpTesting.expectOne('/api/v1/company').flush(
      { message: 'This action is unauthorized.', code: 'FORBIDDEN', errors: {} },
      { status: 403, statusText: 'Forbidden' },
    );
    httpTesting.expectOne((req) => req.url === '/api/v1/locations').flush(
      { message: 'This action is unauthorized.', code: 'FORBIDDEN', errors: {} },
      { status: 403, statusText: 'Forbidden' },
    );
    httpTesting.expectOne((req) => req.url === '/api/v1/departments').flush(
      { message: 'This action is unauthorized.', code: 'FORBIDDEN', errors: {} },
      { status: 403, statusText: 'Forbidden' },
    );

    await fixture.whenStable();
    fixture.detectChanges();

    expect(fixture.componentInstance.companyState()).toBe('no-permission');
    expect(fixture.componentInstance.locationsState()).toBe('no-permission');
    expect(fixture.componentInstance.departmentsState()).toBe('no-permission');
  });

  it('creates a location and toggles location status after confirmation', async () => {
    const fixture = TestBed.createComponent(OrganizationPage);
    fixture.detectChanges();
    flushInitialRequests(httpTesting);
    await fixture.whenStable();

    const component = fixture.componentInstance;
    component.activeTab.set('locations');
    component.openCreateLocation();
    component.locationForm.patchValue({
      code: 'rj01',
      name: 'Jaipur Vault',
      state_code: '08',
      city: 'Jaipur',
    });

    const createPromise = component.saveLocation();
    const postReq = httpTesting.expectOne('/api/v1/locations');
    expect(postReq.request.body.code).toBe('RJ01');
    const created: LocationItem = {
      ...SAMPLE_LOCATION,
      id: 11,
      code: 'RJ01',
      name: 'Jaipur Vault',
      state_code: '08',
      state_name: 'Rajasthan',
      city: 'Jaipur',
    };
    postReq.flush({ data: created }, { status: 201, statusText: 'Created' });
    await Promise.resolve();
    httpTesting.expectOne((req) => req.url === '/api/v1/locations').flush({
      data: [SAMPLE_LOCATION, created],
      meta: { current_page: 1, per_page: 200, total: 2, last_page: 1 },
    });
    await createPromise;

    expect(component.locationDialogOpen()).toBeFalse();
    expect(component.locations().length).toBe(2);

    spyOn(confirmService, 'confirm').and.resolveTo(true);
    const togglePromise = component.toggleLocationStatus(created);
    await Promise.resolve();
    const deactivateReq = httpTesting.expectOne('/api/v1/locations/11/deactivate');
    expect(deactivateReq.request.body).toEqual({ version: 1 });
    deactivateReq.flush({ data: { ...created, is_active: false, version: 2 } });
    await Promise.resolve();
    httpTesting.expectOne((req) => req.url === '/api/v1/locations').flush({
      data: [SAMPLE_LOCATION, { ...created, is_active: false, version: 2 }],
      meta: { current_page: 1, per_page: 200, total: 2, last_page: 1 },
    });
    await togglePromise;

    expect(component.selectedLocation()?.is_active).toBeFalse();
  });

  it('shows empty and error states on departments tab', async () => {
    const fixture = TestBed.createComponent(OrganizationPage);
    fixture.detectChanges();
    flushInitialRequests(httpTesting, { departments: [] });
    await fixture.whenStable();

    const component = fixture.componentInstance;
    expect(component.departmentsState()).toBe('empty');

    const reloadPromise = component.loadDepartments();
    httpTesting.expectOne((req) => req.url === '/api/v1/departments').flush(
      { message: 'Server error' },
      { status: 500, statusText: 'Server Error' },
    );
    await reloadPromise;

    expect(component.departmentsState()).toBe('error');
  });
});
