import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { AccessPage } from './access.page';
import { ManagedUserItem, PermissionRegistryDefinition, RoleItem } from './data/access.model';

const SAMPLE_REGISTRY: PermissionRegistryDefinition = {
  actions: ['view', 'create', 'edit', 'cancel'],
  modules: [
    {
      key: 'core',
      label: 'Core & Settings',
      entities: [
        { key: 'core.user', label: 'Users', actions: ['view', 'create', 'edit'] },
      ],
    },
  ],
  special: [
    { name: 'discount.limit', label: 'Discount Limit', description: 'Apply discounts up to max %.' },
  ],
};

const SAMPLE_ROLES: RoleItem[] = [
  {
    id: 1,
    name: 'Owner',
    is_system: true,
    max_discount_percent: '100.00',
    permissions_count: 4,
    users_count: 1,
    permissions: ['core.user.view', 'core.user.create', 'core.user.edit', 'discount.limit'],
    version: 1,
    created_at: null,
    updated_at: null,
  },
  {
    id: 2,
    name: 'Sales',
    is_system: false,
    max_discount_percent: '3.00',
    permissions_count: 1,
    users_count: 0,
    permissions: ['discount.limit'],
    version: 1,
    created_at: null,
    updated_at: null,
  },
];

const SAMPLE_USERS: ManagedUserItem[] = [
  {
    id: 1,
    name: 'Aarav Shah',
    email: 'aarav@alankarjewels.in',
    mobile: null,
    is_active: true,
    two_factor_enabled: false,
    roles: [{ id: 1, name: 'Owner' }],
    permissions: ['core.user.view', 'core.user.create', 'core.user.edit', 'core.role.view', 'core.role.create', 'core.role.edit', 'core.role.cancel'],
    max_discount_percent: '100.00',
    version: 1,
    last_login_at: null,
    password_changed_at: null,
    created_at: null,
    updated_at: null,
  },
];

describe('AccessPage', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [AccessPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    httpTesting = TestBed.inject(HttpTestingController);
    authStore = TestBed.inject(AuthStore);

    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: SAMPLE_USERS[0],
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restore;
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('loads users and role permission grid and creates a custom role with decimal discount percent', async () => {
    const fixture = TestBed.createComponent(AccessPage);
    fixture.detectChanges();

    httpTesting.expectOne((r) => r.url === '/api/v1/users').flush({
      data: SAMPLE_USERS,
      meta: { current_page: 1, per_page: 200, total: 1, last_page: 1 },
    });
    httpTesting.expectOne('/api/v1/access/permissions').flush({ data: SAMPLE_REGISTRY });
    httpTesting.expectOne((r) => r.url === '/api/v1/roles').flush({
      data: SAMPLE_ROLES,
      meta: { current_page: 1, per_page: 200, total: 2, last_page: 1 },
    });

    await Promise.resolve();
    await Promise.resolve();
    await fixture.whenStable();
    fixture.detectChanges();

    const component = fixture.componentInstance;
    expect(component.usersState()).toBe('ready');
    expect(component.rolesState()).toBe('ready');
    expect(component.isSystemRoleEditing()).toBeTrue();

    component.startCreateRole();
    component.roleForm.patchValue({ name: 'Senior Sales', max_discount_percent: '6.50' });
    component.toggleRolePermission('discount.limit', true);
    component.toggleRolePermission('core.user.view', true);

    const savePromise = component.saveRole();
    const postReq = httpTesting.expectOne('/api/v1/roles');
    expect(postReq.request.method).toBe('POST');
    expect(postReq.request.body).toEqual({
      name: 'Senior Sales',
      permissions: ['discount.limit', 'core.user.view'],
      max_discount_percent: '6.50',
    });
    postReq.flush(
      {
        data: {
          ...SAMPLE_ROLES[1],
          id: 3,
          name: 'Senior Sales',
          max_discount_percent: '6.50',
          permissions: ['discount.limit', 'core.user.view'],
        },
      },
      { status: 201, statusText: 'Created' },
    );

    await Promise.resolve();
    httpTesting.expectOne('/api/v1/access/permissions').flush({ data: SAMPLE_REGISTRY });
    httpTesting.expectOne((r) => r.url === '/api/v1/roles').flush({
      data: SAMPLE_ROLES,
      meta: { current_page: 1, per_page: 200, total: 2, last_page: 1 },
    });
    await savePromise;

    expect(component.isCreatingRole()).toBeFalse();
  });

  it('loads, toggles, saves user scope matrix and flags 409 version conflict', async () => {
    const fixture = TestBed.createComponent(AccessPage);
    fixture.detectChanges();

    httpTesting.expectOne((r) => r.url === '/api/v1/users').flush({
      data: SAMPLE_USERS,
      meta: { current_page: 1, per_page: 200, total: 1, last_page: 1 },
    });
    httpTesting.expectOne('/api/v1/access/permissions').flush({ data: SAMPLE_REGISTRY });
    httpTesting.expectOne((r) => r.url === '/api/v1/roles').flush({
      data: SAMPLE_ROLES,
      meta: { current_page: 1, per_page: 200, total: 2, last_page: 1 },
    });

    await Promise.resolve();
    await fixture.whenStable();

    const component = fixture.componentInstance;
    const openPromise = component.openScopeDialog(SAMPLE_USERS[0]);
    httpTesting.expectOne('/api/v1/users/1/scopes').flush({
      data: {
        user_id: 1,
        version: 1,
        locations: [
          { id: 1, code: 'MAIN', name: 'Main Showroom', city: 'Mumbai', state_code: '27', is_active: true },
          { id: 2, code: 'WH01', name: 'Wholesale Vault', city: 'Jaipur', state_code: '08', is_active: true },
        ],
        departments: [
          { id: 1, code: 'GEN', name: 'General', is_general: true, is_active: true },
          { id: 2, code: 'RET', name: 'Retail', is_general: false, is_active: true },
        ],
        scopes: [{ location_id: 1, department_id: 2, is_active: true }],
      },
    });
    await openPromise;

    expect(component.scopeDialogState()).toBe('ready');
    expect(component.hasScopePair(1, 2)).toBeTrue();
    expect(component.isLocationPartial(1)).toBeTrue();

    component.toggleLocationRow(1, true);
    expect(component.isLocationAllSelected(1)).toBeTrue();

    component.toggleDepartmentColumn(1, true);
    expect(component.hasScopePair(2, 1)).toBeTrue();

    const conflictSave = component.saveScopes();
    const conflictReq = httpTesting.expectOne('/api/v1/users/1/scopes');
    expect(conflictReq.request.method).toBe('PUT');
    conflictReq.flush(
      { message: 'User scopes were updated by another user.', code: 'VERSION_CONFLICT', errors: {} },
      { status: 409, statusText: 'Conflict' },
    );
    await conflictSave;

    expect(component.scopeConflict()).toBeTrue();

    const reloadPromise = component.reloadScopeMatrix();
    httpTesting.expectOne('/api/v1/users/1/scopes').flush({
      data: {
        user_id: 1,
        version: 2,
        locations: [
          { id: 1, code: 'MAIN', name: 'Main Showroom', city: 'Mumbai', state_code: '27', is_active: true },
        ],
        departments: [
          { id: 2, code: 'RET', name: 'Retail', is_general: false, is_active: true },
        ],
        scopes: [],
      },
    });
    await reloadPromise;

    expect(component.scopeConflict()).toBeFalse();
    component.toggleScopePair(1, 2, true);

    const saveOk = component.saveScopes();
    const putReq = httpTesting.expectOne('/api/v1/users/1/scopes');
    expect(putReq.request.body).toEqual({
      version: 2,
      scopes: [{ location_id: 1, department_id: 2 }],
    });
    putReq.flush({
      data: {
        user_id: 1,
        version: 3,
        locations: [
          { id: 1, code: 'MAIN', name: 'Main Showroom', city: 'Mumbai', state_code: '27', is_active: true },
        ],
        departments: [
          { id: 2, code: 'RET', name: 'Retail', is_general: false, is_active: true },
        ],
        scopes: [{ location_id: 1, department_id: 2, is_active: true }],
      },
    });
    await Promise.resolve();
    httpTesting.expectOne('/api/v1/auth/scopes').flush({
      data: {
        scopes: [
          {
            location_id: 1,
            location_code: 'MAIN',
            location_name: 'Main Showroom',
            state_code: '27',
            department_id: 2,
            department_code: 'RET',
            department_name: 'Retail',
            is_general: false,
            label: 'Main Showroom · Retail',
          },
        ],
        active_scope: {
          location_id: 1,
          location_code: 'MAIN',
          location_name: 'Main Showroom',
          state_code: '27',
          department_id: 2,
          department_code: 'RET',
          department_name: 'Retail',
          is_general: false,
          label: 'Main Showroom · Retail',
        },
      },
    });
    await Promise.resolve();
    await Promise.resolve();
    httpTesting.expectOne((r) => r.url === '/api/v1/users').flush({
      data: SAMPLE_USERS,
      meta: { current_page: 1, per_page: 200, total: 1, last_page: 1 },
    });
    await saveOk;

    expect(component.scopeDialogOpen()).toBeFalse();
  });
});
