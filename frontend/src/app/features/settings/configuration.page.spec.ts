import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { ConfigurationPage } from './configuration.page';

describe('ConfigurationPage', () => {
  let fixture: ComponentFixture<ConfigurationPage>;
  let component: ConfigurationPage;
  let httpTesting: HttpTestingController;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [ConfigurationPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
      ],
    }).compileComponents();

    const authStore = TestBed.inject(AuthStore);
    spyOn(authStore, 'hasPermission').and.returnValue(true);

    fixture = TestBed.createComponent(ConfigurationPage);
    component = fixture.componentInstance;
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('loads effective-dated settings and saves updated decimal string value', async () => {
    fixture.detectChanges();

    const req = httpTesting.expectOne((r) => r.url === '/api/v1/settings');
    req.flush({
      data: {
        as_of: '2026-12-30',
        location_id: null,
        groups: [{ key: 'compliance', label: 'Compliance & Tax', description: 'Tax settings' }],
        settings: [
          {
            key: 'gst.jewellery_rate',
            group: 'compliance',
            label: 'GST Jewellery Rate (%)',
            description: 'GST rate',
            type: 'decimal',
            default: '3.00',
            allow_location_override: false,
            options: null,
            scale: 2,
            min: '0.00',
            max: '100.00',
            unit: '%',
            effective_value: '3.00',
            source: 'default',
            effective_from: null,
            effective_location_id: null,
            history: [],
          },
        ],
      },
      meta: {
        locations: [{ id: 1, code: 'MAIN', name: 'Main Showroom', is_active: true }],
        current_fin_year: '2026-27',
      },
    });
    await Promise.resolve();
    fixture.detectChanges();

    expect(component.settingsState()).toBe('ready');
    const item = component.settingsList()[0];
    component.openEditSetting(item);
    component.settingForm.patchValue({ stringValue: '3.50', effective_from: '2027-01-01' });

    const savePromise = component.saveSetting();
    const saveReq = httpTesting.expectOne('/api/v1/settings');
    expect(saveReq.request.method).toBe('PUT');
    expect(saveReq.request.body.value).toBe('3.50');
    saveReq.flush({
      data: {
        id: 1,
        key: 'gst.jewellery_rate',
        location_id: null,
        value: '3.50',
        effective_from: '2027-01-01',
        updated_at: null,
      },
    });
    await Promise.resolve();

    const reloadReq = httpTesting.expectOne((r) => r.url === '/api/v1/settings');
    reloadReq.flush({
      data: { as_of: '2026-12-30', location_id: null, groups: [], settings: [] },
      meta: { locations: [], current_fin_year: '2026-27' },
    });
    await savePromise;
  });

  it('surfaces no-permission state on 403 and enforces GST 16-char preview check on number series', async () => {
    fixture.detectChanges();

    const settingsReq = httpTesting.expectOne((r) => r.url === '/api/v1/settings');
    settingsReq.flush({ message: 'Forbidden' }, { status: 403, statusText: 'Forbidden' });
    await Promise.resolve();
    fixture.detectChanges();

    expect(component.settingsState()).toBe('no-permission');

    component.onTabChange('series');
    const seriesReq = httpTesting.expectOne((r) => r.url === '/api/v1/number-series');
    seriesReq.flush({
      data: [],
      meta: {
        current_page: 1,
        per_page: 200,
        total: 0,
        last_page: 1,
        doc_types: [
          {
            key: 'sales_invoice',
            label: 'Sales Invoice',
            default_prefix_stem: 'SI',
            is_gst_document: true,
          },
        ],
        locations: [{ id: 1, code: 'MAIN', name: 'Main Showroom', is_active: true }],
        current_fin_year: '2026-27',
        gst_max_length: 16,
      },
    });
    await Promise.resolve();
    fixture.detectChanges();

    expect(component.seriesState()).toBe('empty');

    component.openCreateSeries();
    component.seriesForm.patchValue({ prefix: 'INV/MUM/262/', padding: 5 });
    expect(component.previewExceedsGstLimit()).toBeTrue();
  });
});
