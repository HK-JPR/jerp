import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { WorkflowService } from './workflow.service';

describe('WorkflowService', () => {
  let service: WorkflowService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(WorkflowService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('loads workflow registry and lists filtered workflows', () => {
    service.getRegistry().subscribe((meta) => {
      expect(meta.effects).toContain('post_stock');
    });
    httpTesting.expectOne('/api/v1/workflows/registry').flush({
      data: {
        doc_types: [],
        effects: ['post_stock', 'post_accounts'],
        operators: ['>'],
        equality_operators: ['='],
        permissions: [],
        roles: ['Owner'],
      },
    });

    service.listWorkflows({ doc_type: 'sales_invoice', status: 'published' }).subscribe((res) => {
      expect(res.meta.total).toBe(1);
    });
    const req = httpTesting.expectOne(
      (r) =>
        r.url === '/api/v1/workflows' &&
        r.params.get('filter[doc_type]') === 'sales_invoice' &&
        r.params.get('filter[status]') === 'published',
    );
    req.flush({ data: [], meta: { current_page: 1, per_page: 50, total: 1, last_page: 1 } });
  });

  it('submits approve and reject decisions with optimistic version', () => {
    service.approve(7, 2, 'OK').subscribe((item) => {
      expect(item.status).toBe('approved');
    });
    const approveReq = httpTesting.expectOne('/api/v1/approvals/7/approve');
    expect(approveReq.request.body).toEqual({ version: 2, note: 'OK' });
    approveReq.flush({ data: { id: 7, status: 'approved' } });

    service.reject(8, 1, 'Discount too high').subscribe((item) => {
      expect(item.status).toBe('rejected');
    });
    const rejectReq = httpTesting.expectOne('/api/v1/approvals/8/reject');
    expect(rejectReq.request.body).toEqual({ version: 1, note: 'Discount too high' });
    rejectReq.flush({ data: { id: 8, status: 'rejected' } });
  });
});
