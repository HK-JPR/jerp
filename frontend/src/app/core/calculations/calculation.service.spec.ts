import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { CalculationService } from './calculation.service';

describe('CalculationService', () => {
  let service: CalculationService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(CalculationService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  it('posts retail preview payload with mode=retail and unwraps data', () => {
    service
      .previewRetail({
        is_inter_state: false,
        lines: [{ gross_wt: '12.500', purity_percent: '91.600', rate: '10000.00' }],
      })
      .subscribe((res) => {
        expect(res.mode).toBe('retail');
        expect(res.totals.payable).toBe('143788.00');
      });

    const req = http.expectOne('/api/v1/calculations/preview');
    expect(req.request.method).toBe('POST');
    expect(req.request.body.mode).toBe('retail');
    expect(req.request.body.lines[0].gross_wt).toBe('12.500');

    req.flush({
      data: {
        mode: 'retail',
        totals: { payable: '143788.00' },
      },
    });
  });

  it('posts wholesale, rate_cut, and karigar_reconciliation previews to the same endpoint', () => {
    service
      .previewWholesale({
        mode: 'wholesale',
        lines: [{ net_wt: '200.000', purity_percent: '91.600', wastage_percent: '2.000', labour_rate: '250.00' }],
      })
      .subscribe((res) => {
        expect(res.totals.billed_fine_wt).toBe('187.200');
      });

    const wholesaleReq = http.expectOne('/api/v1/calculations/preview');
    expect(wholesaleReq.request.body.mode).toBe('wholesale');
    wholesaleReq.flush({ data: { mode: 'wholesale', totals: { billed_fine_wt: '187.200' } } });

    service
      .previewRateCut({
        mode: 'rate_cut',
        rate_cut: { fine_wt: '100.000', rate: '10900.00', opening_metal_balance: '187.200' },
      })
      .subscribe((res) => {
        expect(res.closing_metal_balance).toBe('87.200');
      });

    const rateCutReq = http.expectOne('/api/v1/calculations/preview');
    expect(rateCutReq.request.body.mode).toBe('rate_cut');
    rateCutReq.flush({ data: { mode: 'rate_cut', closing_metal_balance: '87.200' } });

    service
      .previewKarigarReconciliation({
        mode: 'karigar_reconciliation',
        reconciliation: {
          issued: { net_wt: '100.000', purity_percent: '91.600' },
          finished: { net_wt: '92.000', purity_percent: '91.600' },
          allowed_loss_percent: '1.500',
        },
      })
      .subscribe((res) => {
        expect(res.excess_loss_fine_wt).toBe('0.568');
      });

    const recReq = http.expectOne('/api/v1/calculations/preview');
    expect(recReq.request.body.mode).toBe('karigar_reconciliation');
    recReq.flush({ data: { mode: 'karigar_reconciliation', excess_loss_fine_wt: '0.568' } });
  });
});
