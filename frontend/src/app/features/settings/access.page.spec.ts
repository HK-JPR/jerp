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
});
