import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { AccessService } from './access.service';

describe('AccessService', () => {
  let service: AccessService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(AccessService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('fetches permission registry and roles list', async () => {
    const regPromise = service.getPermissionRegistry();
    httpTesting.expectOne('/api/v1/access/permissions').flush({
      data: { actions: ['view'], modules: [], special: [] },
    });
    await regPromise;

    const rolesPromise = service.listRoles(100);
    const req = httpTesting.expectOne((r) => r.url === '/api/v1/roles');
    expect(req.request.params.get('per_page')).toBe('100');
    req.flush({ data: [], meta: { current_page: 1, per_page: 100, total: 0, last_page: 1 } });
    await rolesPromise;
  });

  it('sends delete version in body for role deletion and builds user filter params', async () => {
    const delPromise = service.deleteRole(7, 3);
    const delReq = httpTesting.expectOne('/api/v1/roles/7');
    expect(delReq.request.method).toBe('DELETE');
    expect(delReq.request.body).toEqual({ version: 3 });
    delReq.flush(null, { status: 204, statusText: 'No Content' });
    await delPromise;

    const usersPromise = service.listUsers({
      search: 'priya',
      is_active: 'true',
      role_id: '2',
    });
    const usersReq = httpTesting.expectOne((r) => r.url === '/api/v1/users');
    expect(usersReq.request.params.get('search')).toBe('priya');
    expect(usersReq.request.params.get('filter[is_active]')).toBe('true');
    expect(usersReq.request.params.get('filter[role_id]')).toBe('2');
    usersReq.flush({ data: [], meta: { current_page: 1, per_page: 25, total: 0, last_page: 1 } });
    await usersPromise;
  });

  it('fetches and updates a user scope matrix', async () => {
    const getPromise = service.getUserScopes(12);
    const getReq = httpTesting.expectOne('/api/v1/users/12/scopes');
    expect(getReq.request.method).toBe('GET');
    getReq.flush({
      data: { user_id: 12, version: 2, locations: [], departments: [], scopes: [] },
    });
    await getPromise;

    const putPromise = service.updateUserScopes(12, {
      version: 2,
      scopes: [{ location_id: 1, department_id: 3 }],
    });
    const putReq = httpTesting.expectOne('/api/v1/users/12/scopes');
    expect(putReq.request.method).toBe('PUT');
    expect(putReq.request.body).toEqual({
      version: 2,
      scopes: [{ location_id: 1, department_id: 3 }],
    });
    putReq.flush({
      data: {
        user_id: 12,
        version: 3,
        locations: [],
        departments: [],
        scopes: [{ location_id: 1, department_id: 3, is_active: true }],
      },
    });
    await putPromise;
  });
});
