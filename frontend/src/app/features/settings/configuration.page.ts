import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { ColDef, ValueFormatterParams } from 'ag-grid-community';

import { extractApiError } from '../../core/auth/auth.model';
import { AuthStore } from '../../core/auth/auth.store';
import { CanDirective } from '../../core/auth/can.directive';
import { translate } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import {
  UiDataTableComponent,
  UiDataTableState,
} from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { UiSkeletonComponent } from '../../shared/ui/skeleton/ui-skeleton.component';
import { UiSwitchComponent } from '../../shared/ui/switch/ui-switch.component';
import { UiTabItem, UiTabsComponent } from '../../shared/ui/tabs/ui-tabs.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import {
  DocTypeOption,
  LocationOption,
  NumberSeriesItem,
  SettingGroupMeta,
  SettingItem,
} from './data/settings.model';
import { SettingsService } from './data/settings.service';

type PanelState = 'loading' | 'ready' | 'error' | 'no-permission';

@Component({
  selector: 'app-configuration-page',
  standalone: true,
  imports: [
    CanDirective,
    ReactiveFormsModule,
    RouterLink,
    RouterLinkActive,
    TranslatePipe,
    UiAlertComponent,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiDataTableComponent,
    UiDialogComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
    UiSkeletonComponent,
    UiSwitchComponent,
    UiTabsComponent,
  ],
  templateUrl: './configuration.page.html',
  styleUrl: './configuration.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ConfigurationPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly settingsService = inject(SettingsService);
  private readonly toastService = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly activeTab = signal<string>('settings');
  readonly tabs = computed<readonly UiTabItem[]>(() => [
    { id: 'settings', label: translate('config.tabs.settings') },
    { id: 'series', label: translate('config.tabs.series') },
  ]);

  // Shared metadata
  readonly locations = signal<readonly LocationOption[]>([]);
  readonly docTypes = signal<readonly DocTypeOption[]>([]);
  readonly currentFinYear = signal<string>('2026-27');
  readonly gstMaxLength = signal<number>(16);

  // Settings tab state
  readonly settingsState = signal<PanelState>('loading');
  readonly groups = signal<readonly SettingGroupMeta[]>([]);
  readonly settingsList = signal<readonly SettingItem[]>([]);
  readonly settingsFilterForm = this.fb.nonNullable.group({
    as_of: [''],
    location_id: [''],
  });

  // Edit setting dialog
  readonly settingDialogOpen = signal<boolean>(false);
  readonly editingSetting = signal<SettingItem | null>(null);
  readonly savingSetting = signal<boolean>(false);
  readonly settingError = signal<string>('');
  readonly settingForm = this.fb.nonNullable.group({
    stringValue: [''],
    boolValue: [false],
    effective_from: ['', [Validators.required]],
    location_id: [''],
  });

  // Number series tab state
  readonly seriesState = signal<UiDataTableState>('loading');
  readonly seriesList = signal<readonly NumberSeriesItem[]>([]);
  readonly seriesLoaded = signal<boolean>(false);
  readonly seriesFilterForm = this.fb.nonNullable.group({
    doc_type: [''],
    location_id: [''],
    fin_year: [''],
  });

  // Number series create/edit dialog
  readonly seriesDialogOpen = signal<boolean>(false);
  readonly editingSeries = signal<NumberSeriesItem | null>(null);
  readonly savingSeries = signal<boolean>(false);
  readonly seriesError = signal<string>('');
  readonly seriesConflict = signal<boolean>(false);
  readonly seriesForm = this.fb.nonNullable.group({
    doc_type: ['sales_invoice', [Validators.required]],
    location_id: ['', [Validators.required]],
    fin_year: ['', [Validators.required, Validators.pattern(/^\d{4}-\d{2}$/)]],
    prefix: ['', [Validators.required, Validators.maxLength(12)]],
    next_number: [1, [Validators.required, Validators.min(1)]],
    padding: [5, [Validators.required, Validators.min(1), Validators.max(9)]],
  });

  readonly previewDocType = signal<string>('sales_invoice');
  readonly previewPrefix = signal<string>('');
  readonly previewNextNumber = signal<number>(1);
  readonly previewPadding = signal<number>(5);

  readonly seriesPreview = computed<string>(() => {
    const prefix = this.previewPrefix().trim().toUpperCase();
    const padded = String(Math.max(1, this.previewNextNumber())).padStart(
      Math.max(1, Math.min(9, this.previewPadding())),
      '0',
    );
    return `${prefix}${padded}`;
  });

  readonly seriesMaxLength = computed<number>(
    () => this.previewPrefix().trim().length + Math.max(1, Math.min(9, this.previewPadding())),
  );

  readonly previewIsGst = computed<boolean>(() => {
    const key = this.editingSeries()?.doc_type ?? this.previewDocType();
    return this.docTypes().find((d) => d.key === key)?.is_gst_document ?? false;
  });

  readonly previewExceedsGstLimit = computed<boolean>(
    () => this.previewIsGst() && this.seriesMaxLength() > this.gstMaxLength(),
  );

  readonly seriesColumnDefs: readonly ColDef<NumberSeriesItem>[] = [
    { field: 'doc_type_label', headerName: translate('config.series.colDocType'), minWidth: 165 },
    {
      field: 'location_code',
      headerName: translate('config.series.colLocation'),
      minWidth: 145,
      valueFormatter: (params: ValueFormatterParams<NumberSeriesItem, string | null>): string => {
        const row = params.data;
        if (!row) {
          return '--';
        }
        return row.location_code ? `${row.location_code} · ${row.location_name ?? ''}` : `#${row.location_id}`;
      },
    },
    { field: 'fin_year', headerName: translate('config.series.colFinYear'), maxWidth: 115 },
    { field: 'prefix', headerName: translate('config.series.colPrefix'), maxWidth: 130 },
    { field: 'next_number', headerName: translate('config.series.colNext'), maxWidth: 100 },
    { field: 'padding', headerName: translate('config.series.colPadding'), maxWidth: 95 },
    { field: 'preview', headerName: translate('config.series.colPreview'), minWidth: 165 },
    {
      field: 'is_gst_document',
      headerName: translate('config.series.colGst'),
      maxWidth: 100,
      valueFormatter: (params: ValueFormatterParams<NumberSeriesItem, boolean>): string =>
        params.value ? translate('config.series.gstYes') : translate('config.series.gstNo'),
    },
  ];

  readonly groupedSettings = computed(() =>
    this.groups().map((group) => ({
      ...group,
      items: this.settingsList().filter((item) => item.group === group.key),
    })),
  );

  ngOnInit(): void {
    const today = this.todayIso();
    this.settingsFilterForm.patchValue({ as_of: today });

    this.seriesForm.valueChanges.subscribe((value) => {
      this.previewDocType.set(value.doc_type ?? 'sales_invoice');
      this.previewPrefix.set(value.prefix ?? '');
      this.previewNextNumber.set(Number(value.next_number ?? 1));
      this.previewPadding.set(Number(value.padding ?? 5));
    });

    void this.loadSettings();
  }

  onTabChange(tabId: string): void {
    this.activeTab.set(tabId);
    if (tabId === 'series' && !this.seriesLoaded()) {
      void this.loadSeries();
    }
  }

  async loadSettings(): Promise<void> {
    this.settingsState.set('loading');
    const raw = this.settingsFilterForm.getRawValue();
    const locationId = raw.location_id ? Number(raw.location_id) : null;

    try {
      const response = await this.settingsService.getSettings(raw.as_of || undefined, locationId);
      this.groups.set(response.data.groups);
      this.settingsList.set(response.data.settings);
      this.locations.set(response.meta.locations);
      this.currentFinYear.set(response.meta.current_fin_year);
      if (!this.settingsFilterForm.controls.as_of.value) {
        this.settingsFilterForm.controls.as_of.setValue(response.data.as_of);
      }
      this.settingsState.set('ready');
    } catch (error) {
      const parsed = extractApiError(error);
      this.settingsState.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  openEditSetting(item: SettingItem): void {
    this.editingSetting.set(item);
    this.settingError.set('');

    const currentLocation = this.settingsFilterForm.controls.location_id.value;
    this.settingForm.setValue({
      stringValue: item.type === 'boolean' ? '' : String(item.effective_value),
      boolValue: item.type === 'boolean' ? item.effective_value === true : false,
      effective_from: this.settingsFilterForm.controls.as_of.value || this.todayIso(),
      location_id: item.allow_location_override ? currentLocation : '',
    });

    this.settingDialogOpen.set(true);
  }

  closeSettingDialog(): void {
    this.settingDialogOpen.set(false);
    this.editingSetting.set(null);
    this.settingError.set('');
  }

  async saveSetting(): Promise<void> {
    const item = this.editingSetting();
    if (!item || this.savingSetting()) {
      return;
    }

    const raw = this.settingForm.getRawValue();
    const value = item.type === 'boolean' ? raw.boolValue : raw.stringValue.trim();
    const locationId = item.allow_location_override && raw.location_id ? Number(raw.location_id) : null;

    this.savingSetting.set(true);
    this.settingError.set('');

    try {
      await this.settingsService.saveSetting({
        key: item.key,
        value,
        effective_from: raw.effective_from,
        location_id: locationId,
      });
      this.toastService.show(translate('config.settings.savedToast', { label: item.label }), 'success');
      this.closeSettingDialog();
      await this.loadSettings();
    } catch (error) {
      const parsed = extractApiError(error);
      this.settingError.set(parsed.message || translate('config.settings.saveError'));
    } finally {
      this.savingSetting.set(false);
    }
  }

  async loadSeries(): Promise<void> {
    this.seriesState.set('loading');
    const raw = this.seriesFilterForm.getRawValue();

    try {
      const response = await this.settingsService.listNumberSeries({
        doc_type: raw.doc_type || undefined,
        location_id: raw.location_id ? Number(raw.location_id) : null,
        fin_year: raw.fin_year || undefined,
        per_page: 200,
      });
      this.seriesList.set(response.data);
      this.docTypes.set(response.meta.doc_types);
      this.locations.set(response.meta.locations);
      this.currentFinYear.set(response.meta.current_fin_year);
      this.gstMaxLength.set(response.meta.gst_max_length);
      this.seriesLoaded.set(true);
      this.seriesState.set(response.data.length === 0 ? 'empty' : 'ready');
    } catch (error) {
      const parsed = extractApiError(error);
      this.seriesState.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  resetSeriesFilters(): void {
    this.seriesFilterForm.reset({ doc_type: '', location_id: '', fin_year: '' });
    void this.loadSeries();
  }

  openCreateSeries(): void {
    const defaultLoc = this.locations().find((loc) => loc.is_active) ?? this.locations()[0];
    this.editingSeries.set(null);
    this.seriesError.set('');
    this.seriesConflict.set(false);

    this.seriesForm.controls.doc_type.enable();
    this.seriesForm.controls.location_id.enable();
    this.seriesForm.controls.fin_year.enable();

    const prefix = defaultLoc ? `SI/${defaultLoc.code.slice(0, 4)}/` : 'SI/';
    this.seriesForm.setValue({
      doc_type: 'sales_invoice',
      location_id: defaultLoc ? String(defaultLoc.id) : '',
      fin_year: this.currentFinYear(),
      prefix,
      next_number: 1,
      padding: 5,
    });
    this.seriesDialogOpen.set(true);
  }

  openEditSeries(series: NumberSeriesItem): void {
    this.editingSeries.set(series);
    this.seriesError.set('');
    this.seriesConflict.set(false);

    this.seriesForm.setValue({
      doc_type: series.doc_type,
      location_id: String(series.location_id),
      fin_year: series.fin_year,
      prefix: series.prefix,
      next_number: series.next_number,
      padding: series.padding,
    });
    this.seriesForm.controls.doc_type.disable();
    this.seriesForm.controls.location_id.disable();
    this.seriesForm.controls.fin_year.disable();

    this.seriesDialogOpen.set(true);
  }

  closeSeriesDialog(): void {
    this.seriesDialogOpen.set(false);
    this.editingSeries.set(null);
    this.seriesError.set('');
    this.seriesConflict.set(false);
  }

  async saveSeries(): Promise<void> {
    if (this.seriesForm.invalid || this.savingSeries() || this.previewExceedsGstLimit()) {
      this.seriesForm.markAllAsTouched();
      return;
    }

    const raw = this.seriesForm.getRawValue();
    const editing = this.editingSeries();

    this.savingSeries.set(true);
    this.seriesError.set('');
    this.seriesConflict.set(false);

    try {
      if (editing) {
        await this.settingsService.updateNumberSeries(editing.id, {
          prefix: raw.prefix.trim().toUpperCase(),
          next_number: Number(raw.next_number),
          padding: Number(raw.padding),
          version: editing.version,
        });
        this.toastService.show(translate('config.series.updatedToast'), 'success');
      } else {
        await this.settingsService.createNumberSeries({
          doc_type: raw.doc_type,
          location_id: Number(raw.location_id),
          fin_year: raw.fin_year.trim(),
          prefix: raw.prefix.trim().toUpperCase(),
          next_number: Number(raw.next_number),
          padding: Number(raw.padding),
        });
        this.toastService.show(translate('config.series.createdToast'), 'success');
      }

      this.closeSeriesDialog();
      await this.loadSeries();
    } catch (error) {
      const parsed = extractApiError(error);
      this.seriesError.set(parsed.message || translate('config.series.saveError'));
      this.seriesConflict.set(parsed.code === 'VERSION_CONFLICT' || parsed.status === 409);
    } finally {
      this.savingSeries.set(false);
    }
  }

  async reloadSeriesAfterConflict(): Promise<void> {
    const editing = this.editingSeries();
    await this.loadSeries();
    if (!editing) {
      return;
    }
    const latest = this.seriesList().find((row) => row.id === editing.id);
    if (latest) {
      this.openEditSeries(latest);
    } else {
      this.closeSeriesDialog();
    }
  }

  sourceTone(source: SettingItem['source']): 'neutral' | 'accent' | 'success' {
    switch (source) {
      case 'location':
        return 'success';
      case 'company':
        return 'accent';
      default:
        return 'neutral';
    }
  }

  formatSettingValue(item: SettingItem): string {
    if (item.type === 'boolean') {
      return item.effective_value ? translate('config.value.enabled') : translate('config.value.disabled');
    }
    return item.unit ? `${String(item.effective_value)} ${item.unit}` : String(item.effective_value);
  }

  formatHistoryValue(value: string | boolean): string {
    if (typeof value === 'boolean') {
      return value ? translate('config.value.enabled') : translate('config.value.disabled');
    }
    return value;
  }

  private todayIso(): string {
    return new Date().toISOString().slice(0, 10);
  }
}
