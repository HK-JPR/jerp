import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { of, throwError } from 'rxjs';

import { ConfirmService } from '../../../shared/ui/confirm/confirm.service';
import { ToastService } from '../../../shared/ui/toast/toast.service';
import { CompanyProfile, DepartmentRecord, LocationRecord } from './data/organization.model';
import { OrganizationService } from './data/organization.service';
import { OrganizationPage } from './organization.page';

const SAMPLE_COMPANY: CompanyProfile = {
  id: 1,
  legal_name: 'Alankar Jewellers Pvt. Ltd.',
  trade_name: 'Alankar Jewels',
  second_language_name: null,
  gstin: '27AABCA1234F1Z5',
  pan_masked: 'AABCA****F',
  has_pan: true,
  state_code: '27',
  address: '14 Zaveri Bazaar',
  city: 'Mumbai',
  pincode: '400002',
  phone: '+912222401122',
  email: 'accounts@alankarjewels.in',
  website: 'https://alankarjewels.in',
  fin_year_start_month: 4,
  version: 1,
  updated_at: '2026-12-29T10:00:00Z',
};

const SAMPLE_LOCATIONS: readonly LocationRecord[] = [
  {
    id: 1,
    code: 'MAIN',
    name: 'Main Showroom',
    address: '14 Zaveri Bazaar',
    city: 'Mumbai',
    pincode: '400002',
    state_code: '27',
    gstin: '27AABCA1234F1Z5',
    phone: '+912222401122',
    email: 'main@alankarjewels.in',
    is_active: true,
    version: 1,
    created_at: '2026-12-29T10:00:00Z',
    updated_at: '2026-12-29T10:00:00Z',
  },
];

const SAMPLE_DEPARTMENTS: readonly DepartmentRecord[] = [
  {
    id: 1,
    code: 'GEN',
    name: 'General',
    is_general: true,
    is_active: true,
    version: 1,
    created_at: '2026-12-29T10:00:00Z',
    updated_at: '2026-12-29T10:00:00Z',
  },
  {
    id: 2,
    code: 'RTL',
    name: 'Retail',
    is_general: false,
    is_active: true,
    version: 1,
    created_at: '2026-12-29T10:00:00Z',
    updated_at: '2026-12-29T10:00:00Z',
  },
];

describe('OrganizationPage', () => {
  let orgServiceSpy: jasmine.SpyObj<OrganizationService>;
  let confirmSpy: jasmine.SpyObj<ConfirmService>;
  let toastSpy: jasmine.SpyObj<ToastService>;

  beforeEach(async () => {
    orgServiceSpy = jasmine.createSpyObj<OrganizationService>('OrganizationService', [
      'getStateCodes',
      'getCompany',
      'updateCompany',
      'listLocations',
      'createLocation',
      'updateLocation',
      'listDepartments',
      'createDepartment',
      'updateDepartment',
    ]);
    confirmSpy = jasmine.createSpyObj<ConfirmService>('ConfirmService', ['confirm']);
    toastSpy = jasmine.createSpyObj<ToastService>('ToastService', ['show']);

    orgServiceSpy.getStateCodes.and.returnValue(of({ data: [{ code: '27', name: 'Maharashtra' }, { code: '08', name: 'Rajasthan' }] }));
    orgServiceSpy.getCompany.and.returnValue(of({ data: SAMPLE_COMPANY }));
    orgServiceSpy.listLocations.and.returnValue(
      of({ data: SAMPLE_LOCATIONS, meta: { current_page: 1, per_page: 200, total: 1, last_page: 1 } }),
    );
    orgServiceSpy.listDepartments.and.returnValue(
      of({ data: SAMPLE_DEPARTMENTS, meta: { current_page: 1, per_page: 200, total: 2, last_page: 1 } }),
    );

    await TestBed.configureTestingModule({
      imports: [OrganizationPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        { provide: OrganizationService, useValue: orgServiceSpy },
        { provide: ConfirmService, useValue: confirmSpy },
        { provide: ToastService, useValue: toastSpy },
      ],
    }).compileComponents();
  });

  async function createFixture(): Promise<ComponentFixture<OrganizationPage>> {
    const fixture = TestBed.createComponent(OrganizationPage);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();
    return fixture;
  }

  it('loads company profile with masked PAN and handles save', async () => {
    orgServiceSpy.updateCompany.and.returnValue(
      of({ data: { ...SAMPLE_COMPANY, trade_name: 'Alankar Flagship', version: 2 } }),
    );

    const fixture = await createFixture();
    const cmp = fixture.componentInstance;

    expect(cmp.companyState()).toBe('ready');
    expect(cmp.company()?.pan_masked).toBe('AABCA****F');

    cmp.companyForm.controls.trade_name.setValue('Alankar Flagship');
    await cmp.saveCompany();

    expect(orgServiceSpy.updateCompany).toHaveBeenCalledTimes(1);
    expect(cmp.company()?.version).toBe(2);
    expect(toastSpy.show).toHaveBeenCalled();
  });

  it('shows no-permission state on HTTP 403 for company, locations, and departments', async () => {
    orgServiceSpy.getCompany.and.returnValue(throwError(() => ({ status: 403, error: { code: 'FORBIDDEN' } })));
    orgServiceSpy.listLocations.and.returnValue(throwError(() => ({ status: 403, error: { code: 'FORBIDDEN' } })));
    orgServiceSpy.listDepartments.and.returnValue(throwError(() => ({ status: 403, error: { code: 'FORBIDDEN' } })));

    const fixture = await createFixture();
    const cmp = fixture.componentInstance;

    expect(cmp.companyState()).toBe('no-permission');
    expect(cmp.locationsState()).toBe('no-permission');
    expect(cmp.departmentsState()).toBe('no-permission');
  });

  it('shows version conflict warning on HTTP 409', async () => {
    orgServiceSpy.updateCompany.and.returnValue(
      throwError(() => ({ status: 409, error: { code: 'VERSION_CONFLICT', message: 'Conflict' } })),
    );

    const fixture = await createFixture();
    const cmp = fixture.componentInstance;

    await cmp.saveCompany();
    fixture.detectChanges();

    expect(cmp.companyConflict()).toBeTrue();
    expect(cmp.companyError()).toContain('updated by someone else');
  });

  it('disables active switch when editing the protected General department', async () => {
    const fixture = await createFixture();
    const cmp = fixture.componentInstance;

    cmp.openEditDepartment(SAMPLE_DEPARTMENTS[0]);
    expect(cmp.departmentForm.controls.is_active.disabled).toBeTrue();

    cmp.openEditDepartment(SAMPLE_DEPARTMENTS[1]);
    expect(cmp.departmentForm.controls.is_active.enabled).toBeTrue();
  });
});
