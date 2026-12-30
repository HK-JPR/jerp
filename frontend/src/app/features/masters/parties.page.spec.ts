import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { PartiesPage } from './parties.page';

describe('PartiesPage', () => {
  let http: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [PartiesPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();
    http = TestBed.inject(HttpTestingController);
    authStore = TestBed.inject(AuthStore);
  });

  afterEach(() => {
    http.verify();
  });

  it('shows no-permission state without masters.party.view', async () => {
    const fixture = TestBed.createComponent(PartiesPage);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.componentInstance.tableState()).toBe('no-permission');
  });

  it('loads parties with masked PAN and reveals PAN via audited endpoint', async () => {
    spyOn(authStore, 'hasPermission').and.returnValue(true);
    const fixture = TestBed.createComponent(PartiesPage);
    fixture.detectChanges();

    http.expectOne('/api/v1/organization/states').flush({
      data: [{ code: '27', name: 'Maharashtra' }],
    });
    http
      .expectOne((r) => r.url === '/api/v1/masters/parties')
      .flush({
        data: [
          {
            id: 1,
            code: 'PTY-0001',
            name: 'Meera Deshmukh',
            mobile: '+919820112233',
            email: null,
            types: ['customer'],
            state_code: '27',
            state_name: 'Maharashtra',
            gstin: null,
            pan_masked: '******234F',
            has_pan: true,
            address: null,
            credit_limit_money: '250000.00',
            credit_limit_fine: null,
            is_active: true,
            version: 1,
            created_at: null,
            updated_at: null,
          },
        ],
        meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
      });

    await fixture.whenStable();
    fixture.detectChanges();

    const party = fixture.componentInstance.rows()[0];
    fixture.componentInstance.openEdit(party);
    fixture.componentInstance.revealPan();

    http
      .expectOne('/api/v1/masters/parties/1/reveal-pan')
      .flush({ data: { party_id: 1, pan: 'ABCDE1234F', pan_masked: '******234F' } });

    expect(fixture.componentInstance.revealedPan()).toBe('ABCDE1234F');
  });
});
