import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ColDef, ValueFormatterParams } from 'ag-grid-community';
import { firstValueFrom } from 'rxjs';

import { translate, TranslationKey } from '../../../core/i18n/en';
import { TranslatePipe } from '../../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../../shared/ui/card/ui-card.component';
import { UiCheckboxComponent } from '../../../shared/ui/checkbox/ui-checkbox.component';
import { ConfirmService } from '../../../shared/ui/confirm/confirm.service';
import { UiDataTableComponent, UiDataTableState } from '../../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../../shared/ui/page-header/ui-page-header.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiSwitchComponent } from '../../../shared/ui/switch/ui-switch.component';
import { UiTabItem, UiTabsComponent } from '../../../shared/ui/tabs/ui-tabs.component';
import { ToastService } from '../../../shared/ui/toast/toast.service';
import {
  CompanyProfile,
  DepartmentRecord,
  extractOrganizationApiError,
  LocationRecord,
  StateCodeOption,
} from './data/organization.model';
import { OrganizationService } from './data/organization.service';

type OrgTab = 'company' | 'locations' | 'departments';
type PanelState = 'loading' | 'ready' | 'error' | 'no-permission';

@Component({
  selector: 'app-organization-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    TranslatePipe,
    UiAlertComponent,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiCheckboxComponent,
    UiDataTableComponent,
    UiDialogComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
    UiSkeletonComponent,
    UiSwitchComponent,
    UiTabsComponent,
  ],
  templateUrl: './organization.page.html',
  styleUrl: './organization.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class OrganizationPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly orgService = inject(OrganizationService);
  private readonly confirmService = inject(ConfirmService);
  private readonly toastService = inject(ToastService);

  readonly activeTab = signal<string>('company');
  readonly stateCodes = signal<readonly StateCodeOption[]>([]);

  readonly tabs = computed<readonly UiTabItem[]>(() => [
    { id: 'company', label: translate('org.tabCompany') },
    {
      id: 'locations',
      label: translate('org.tabLocations'),
      badge: this.locationsState() === 'ready' ? String(this.locations().length) : undefined,
    },
    {
      id: 'departments',
      label: translate('org.tabDepartments'),
      badge: this.departmentsState() === 'ready' ? String(this.departments().length) : undefined,
    },
  ]);

  readonly monthOptions: readonly { readonly value: number; readonly labelKey: TranslationKey }[] = [
    { value: 1, labelKey: 'org.month.1' },
    { value: 2, labelKey: 'org.month.2' },
    { value: 3, labelKey: 'org.month.3' },
    { value: 4, labelKey: 'org.month.4' },
    { value: 5, labelKey: 'org.month.5' },
    { value: 6, labelKey: 'org.month.6' },
    { value: 7, labelKey: 'org.month.7' },
    { value: 8, labelKey: 'org.month.8' },
    { value: 9, labelKey: 'org.month.9' },
    { value: 10, labelKey: 'org.month.10' },
    { value: 11, labelKey: 'org.month.11' },
    { value: 12, labelKey: 'org.month.12' },
  ];

  // Company state
  readonly company = signal<CompanyProfile | null>(null);
  readonly companyState = signal<PanelState>('loading');
  readonly companySaving = signal<boolean>(false);
  readonly companyError = signal<string | null>(null);
  readonly companyFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});
  readonly companyConflict = signal<boolean>(false);

  readonly companyForm = this.fb.nonNullable.group({
    legal_name: ['', [Validators.required, Validators.maxLength(150)]],
    trade_name: [''],
    second_language_name: [''],
    state_code: ['27', [Validators.required]],
    gstin: [''],
    pan: [''],
    clear_pan: [false],
    address: [''],
    city: [''],
    pincode: [''],
    phone: [''],
    email: [''],
    website: [''],
    fin_year_start_month: [4, [Validators.required]],
  });

  // Locations state
  readonly locations = signal<readonly LocationRecord[]>([]);
  readonly locationsState = signal<UiDataTableState>('loading');
  readonly locationsError = signal<string | null>(null);
  readonly locationSearch = signal<string>('');
  readonly locationStatusFilter = signal<'' | '1' | '0'>('');
  readonly locationDialogOpen = signal<boolean>(false);
  readonly editingLocation = signal<LocationRecord | null>(null);
  readonly locationSaving = signal<boolean>(false);
  readonly locationDialogError = signal<string | null>(null);
  readonly locationFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});
  readonly locationConflict = signal<boolean>(false);

  readonly locationForm = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(20)]],
    name: ['', [Validators.required, Validators.maxLength(120)]],
    state_code: ['27', [Validators.required]],
    gstin: [''],
    address: [''],
    city: [''],
    pincode: [''],
    phone: [''],
    email: [''],
    is_active: [true],
  });

  readonly locationColumns = computed<readonly ColDef<LocationRecord>[]>(() => {
    const stateMap = new Map(this.stateCodes().map((s) => [s.code, s.name]));
    return [
      { field: 'code', headerName: translate('org.colCode'), width: 120 },
      { field: 'name', headerName: translate('org.colName'), flex: 1.4, minWidth: 180 },
      {
        field: 'city',
        headerName: translate('org.colCity'),
        flex: 1,
        minWidth: 120,
        valueFormatter: (p: ValueFormatterParams<LocationRecord>) => p.value ?? '—',
      },
      {
        field: 'state_code',
        headerName: translate('org.colState'),
        flex: 1,
        minWidth: 140,
        valueFormatter: (p: ValueFormatterParams<LocationRecord>) => {
          const code = typeof p.value === 'string' ? p.value : '';
          const name = stateMap.get(code);
          return name ? `${code} · ${name}` : code;
        },
      },
      {
        field: 'gstin',
        headerName: translate('org.colGstin'),
        minWidth: 165,
        valueFormatter: (p: ValueFormatterParams<LocationRecord>) => p.value ?? '—',
      },
      {
        field: 'is_active',
        headerName: translate('org.colStatus'),
        width: 120,
        valueFormatter: (p: ValueFormatterParams<LocationRecord>) =>
          p.value ? translate('org.active') : translate('org.inactive'),
      },
    ];
  });

  // Departments state
  readonly departments = signal<readonly DepartmentRecord[]>([]);
  readonly departmentsState = signal<UiDataTableState>('loading');
  readonly departmentsError = signal<string | null>(null);
  readonly departmentSearch = signal<string>('');
  readonly departmentStatusFilter = signal<'' | '1' | '0'>('');
  readonly departmentDialogOpen = signal<boolean>(false);
  readonly editingDepartment = signal<DepartmentRecord | null>(null);
  readonly departmentSaving = signal<boolean>(false);
  readonly departmentDialogError = signal<string | null>(null);
  readonly departmentFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});
  readonly departmentConflict = signal<boolean>(false);

  readonly departmentForm = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(20)]],
    name: ['', [Validators.required, Validators.maxLength(120)]],
    is_active: [true],
  });

  readonly departmentColumns: readonly ColDef<DepartmentRecord>[] = [
    { field: 'code', headerName: translate('org.colCode'), width: 130 },
    { field: 'name', headerName: translate('org.colName'), flex: 1.5, minWidth: 180 },
    {
      field: 'is_general',
      headerName: translate('org.departmentType'),
      width: 190,
      valueFormatter: (p: ValueFormatterParams<DepartmentRecord>) =>
        p.value ? translate('org.departmentGeneralBadge') : translate('org.departmentStandardBadge'),
    },
    {
      field: 'is_active',
      headerName: translate('org.colStatus'),
      width: 130,
      valueFormatter: (p: ValueFormatterParams<DepartmentRecord>) =>
        p.value ? translate('org.active') : translate('org.inactive'),
    },
  ];

  readonly activeTabTyped = computed<OrgTab>(() => {
    const id = this.activeTab();
    if (id === 'locations' || id === 'departments') {
      return id;
    }
    return 'company';
  });

  readonly companyVersionLabel = computed<string>(() => {
    const profile = this.company();
    return profile ? translate('org.versionLabel', { version: String(profile.version) }) : '';
  });

  ngOnInit(): void {
    void this.loadStateCodes();
    void this.loadCompany();
    void this.loadLocations();
    void this.loadDepartments();
  }

  async loadStateCodes(): Promise<void> {
    try {
      const response = await firstValueFrom(this.orgService.getStateCodes());
      this.stateCodes.set(response.data);
    } catch {
      // State codes fallback gracefully to raw code values if lookup fails.
    }
  }

  async loadCompany(): Promise<void> {
    this.companyState.set('loading');
    this.companyError.set(null);
    this.companyFieldErrors.set({});
    this.companyConflict.set(false);

    try {
      const response = await firstValueFrom(this.orgService.getCompany());
      this.applyCompanyProfile(response.data);
      this.companyState.set('ready');
    } catch (error) {
      const detail = extractOrganizationApiError(error, translate('org.loadErrorBody'));
      if (detail.status === 403) {
        this.companyState.set('no-permission');
        return;
      }
      this.companyError.set(detail.message);
      this.companyState.set('error');
    }
  }

  async saveCompany(): Promise<void> {
    const current = this.company();
    if (!current || this.companySaving()) {
      return;
    }

    if (this.companyForm.invalid) {
      this.companyForm.markAllAsTouched();
      return;
    }

    this.companySaving.set(true);
    this.companyError.set(null);
    this.companyFieldErrors.set({});
    this.companyConflict.set(false);

    const raw = this.companyForm.getRawValue();
    try {
      const response = await firstValueFrom(
        this.orgService.updateCompany({
          legal_name: raw.legal_name,
          trade_name: this.nullableText(raw.trade_name),
          second_language_name: this.nullableText(raw.second_language_name),
          state_code: raw.state_code,
          gstin: this.nullableText(raw.gstin),
          pan: raw.clear_pan ? null : this.nullableText(raw.pan),
          clear_pan: raw.clear_pan,
          address: this.nullableText(raw.address),
          city: this.nullableText(raw.city),
          pincode: this.nullableText(raw.pincode),
          phone: this.nullableText(raw.phone),
          email: this.nullableText(raw.email),
          website: this.nullableText(raw.website),
          fin_year_start_month: Number(raw.fin_year_start_month),
          version: current.version,
        }),
      );

      this.applyCompanyProfile(response.data);
      this.toastService.show(translate('org.companySavedToast'), 'success');
    } catch (error) {
      const detail = extractOrganizationApiError(error, translate('org.companySaveError'));
      this.companyFieldErrors.set(detail.fieldErrors);
      if (detail.status === 409 && detail.code === 'VERSION_CONFLICT') {
        this.companyConflict.set(true);
        this.companyError.set(translate('org.versionConflict'));
      } else {
        this.companyError.set(detail.message);
      }
    } finally {
      this.companySaving.set(false);
    }
  }

  async loadLocations(): Promise<void> {
    this.locationsState.set('loading');
    this.locationsError.set(null);

    try {
      const response = await firstValueFrom(
        this.orgService.listLocations({
          q: this.locationSearch(),
          isActive: this.locationStatusFilter(),
        }),
      );
      this.locations.set(response.data);
      this.locationsState.set(response.data.length === 0 ? 'empty' : 'ready');
    } catch (error) {
      const detail = extractOrganizationApiError(error, translate('org.loadErrorBody'));
      if (detail.status === 403) {
        this.locationsState.set('no-permission');
        return;
      }
      this.locationsError.set(detail.message);
      this.locationsState.set('error');
    }
  }

  onLocationSearchInput(event: Event): void {
    this.locationSearch.set((event.target as HTMLInputElement).value);
  }

  onLocationStatusChange(event: Event): void {
    const val = (event.target as HTMLSelectElement).value;
    this.locationStatusFilter.set(val === '1' || val === '0' ? val : '');
    void this.loadLocations();
  }

  openCreateLocation(): void {
    this.editingLocation.set(null);
    this.locationDialogError.set(null);
    this.locationFieldErrors.set({});
    this.locationConflict.set(false);
    this.locationForm.reset({
      code: '',
      name: '',
      state_code: this.company()?.state_code ?? '27',
      gstin: '',
      address: '',
      city: '',
      pincode: '',
      phone: '',
      email: '',
      is_active: true,
    });
    this.locationDialogOpen.set(true);
  }

  openEditLocation(location: LocationRecord): void {
    this.editingLocation.set(location);
    this.locationDialogError.set(null);
    this.locationFieldErrors.set({});
    this.locationConflict.set(false);
    this.locationForm.reset({
      code: location.code,
      name: location.name,
      state_code: location.state_code,
      gstin: location.gstin ?? '',
      address: location.address ?? '',
      city: location.city ?? '',
      pincode: location.pincode ?? '',
      phone: location.phone ?? '',
      email: location.email ?? '',
      is_active: location.is_active,
    });
    this.locationDialogOpen.set(true);
  }

  closeLocationDialog(): void {
    this.locationDialogOpen.set(false);
  }

  async saveLocation(): Promise<void> {
    if (this.locationSaving()) {
      return;
    }

    if (this.locationForm.invalid) {
      this.locationForm.markAllAsTouched();
      return;
    }

    const editing = this.editingLocation();
    const raw = this.locationForm.getRawValue();

    if (editing && editing.is_active && !raw.is_active) {
      const confirmed = await this.confirmService.confirm({
        title: translate('org.locationDeactivateTitle'),
        message: translate('org.locationDeactivateMsg'),
        confirmLabel: translate('org.locationDeactivateConfirm'),
        cancelLabel: translate('org.cancel'),
        tone: 'danger',
      });
      if (!confirmed) {
        return;
      }
    }

    this.locationSaving.set(true);
    this.locationDialogError.set(null);
    this.locationFieldErrors.set({});
    this.locationConflict.set(false);

    const payload = {
      code: raw.code,
      name: raw.name,
      state_code: raw.state_code,
      gstin: this.nullableText(raw.gstin),
      address: this.nullableText(raw.address),
      city: this.nullableText(raw.city),
      pincode: this.nullableText(raw.pincode),
      phone: this.nullableText(raw.phone),
      email: this.nullableText(raw.email),
      is_active: raw.is_active,
      ...(editing ? { version: editing.version } : {}),
    };

    try {
      if (editing) {
        await firstValueFrom(this.orgService.updateLocation(editing.id, payload));
      } else {
        await firstValueFrom(this.orgService.createLocation(payload));
      }
      this.locationDialogOpen.set(false);
      this.toastService.show(translate('org.locationSavedToast'), 'success');
      await this.loadLocations();
    } catch (error) {
      const detail = extractOrganizationApiError(error, translate('org.locationSaveError'));
      this.locationFieldErrors.set(detail.fieldErrors);
      if (detail.status === 409 && detail.code === 'VERSION_CONFLICT') {
        this.locationConflict.set(true);
        this.locationDialogError.set(translate('org.versionConflict'));
      } else {
        this.locationDialogError.set(detail.message);
      }
    } finally {
      this.locationSaving.set(false);
    }
  }

  async reloadLocationsAfterConflict(): Promise<void> {
    this.locationDialogOpen.set(false);
    await this.loadLocations();
  }

  async loadDepartments(): Promise<void> {
    this.departmentsState.set('loading');
    this.departmentsError.set(null);

    try {
      const response = await firstValueFrom(
        this.orgService.listDepartments({
          q: this.departmentSearch(),
          isActive: this.departmentStatusFilter(),
        }),
      );
      this.departments.set(response.data);
      this.departmentsState.set(response.data.length === 0 ? 'empty' : 'ready');
    } catch (error) {
      const detail = extractOrganizationApiError(error, translate('org.loadErrorBody'));
      if (detail.status === 403) {
        this.departmentsState.set('no-permission');
        return;
      }
      this.departmentsError.set(detail.message);
      this.departmentsState.set('error');
    }
  }

  onDepartmentSearchInput(event: Event): void {
    this.departmentSearch.set((event.target as HTMLInputElement).value);
  }

  onDepartmentStatusChange(event: Event): void {
    const val = (event.target as HTMLSelectElement).value;
    this.departmentStatusFilter.set(val === '1' || val === '0' ? val : '');
    void this.loadDepartments();
  }

  openCreateDepartment(): void {
    this.editingDepartment.set(null);
    this.departmentDialogError.set(null);
    this.departmentFieldErrors.set({});
    this.departmentConflict.set(false);
    this.departmentForm.controls.is_active.enable();
    this.departmentForm.reset({
      code: '',
      name: '',
      is_active: true,
    });
    this.departmentDialogOpen.set(true);
  }

  openEditDepartment(department: DepartmentRecord): void {
    this.editingDepartment.set(department);
    this.departmentDialogError.set(null);
    this.departmentFieldErrors.set({});
    this.departmentConflict.set(false);
    this.departmentForm.reset({
      code: department.code,
      name: department.name,
      is_active: department.is_active,
    });
    if (department.is_general) {
      this.departmentForm.controls.is_active.disable();
    } else {
      this.departmentForm.controls.is_active.enable();
    }
    this.departmentDialogOpen.set(true);
  }

  closeDepartmentDialog(): void {
    this.departmentDialogOpen.set(false);
  }

  async saveDepartment(): Promise<void> {
    if (this.departmentSaving()) {
      return;
    }

    if (this.departmentForm.invalid) {
      this.departmentForm.markAllAsTouched();
      return;
    }

    const editing = this.editingDepartment();
    const raw = this.departmentForm.getRawValue();
    const isActive = editing?.is_general ? true : raw.is_active;

    if (editing && !editing.is_general && editing.is_active && !isActive) {
      const confirmed = await this.confirmService.confirm({
        title: translate('org.departmentDeactivateTitle'),
        message: translate('org.departmentDeactivateMsg'),
        confirmLabel: translate('org.departmentDeactivateConfirm'),
        cancelLabel: translate('org.cancel'),
        tone: 'danger',
      });
      if (!confirmed) {
        return;
      }
    }

    this.departmentSaving.set(true);
    this.departmentDialogError.set(null);
    this.departmentFieldErrors.set({});
    this.departmentConflict.set(false);

    const payload = {
      code: raw.code,
      name: raw.name,
      is_active: isActive,
      ...(editing ? { version: editing.version } : {}),
    };

    try {
      if (editing) {
        await firstValueFrom(this.orgService.updateDepartment(editing.id, payload));
      } else {
        await firstValueFrom(this.orgService.createDepartment(payload));
      }
      this.departmentDialogOpen.set(false);
      this.toastService.show(translate('org.departmentSavedToast'), 'success');
      await this.loadDepartments();
    } catch (error) {
      const detail = extractOrganizationApiError(error, translate('org.departmentSaveError'));
      this.departmentFieldErrors.set(detail.fieldErrors);
      if (detail.status === 409 && detail.code === 'VERSION_CONFLICT') {
        this.departmentConflict.set(true);
        this.departmentDialogError.set(translate('org.versionConflict'));
      } else {
        this.departmentDialogError.set(detail.message);
      }
    } finally {
      this.departmentSaving.set(false);
    }
  }

  async reloadDepartmentsAfterConflict(): Promise<void> {
    this.departmentDialogOpen.set(false);
    await this.loadDepartments();
  }

  fieldError(
    errors: Readonly<Record<string, readonly string[]>>,
    field: string,
  ): string {
    return errors[field]?.[0] ?? '';
  }

  private applyCompanyProfile(profile: CompanyProfile): void {
    this.company.set(profile);
    this.companyForm.reset({
      legal_name: profile.legal_name,
      trade_name: profile.trade_name ?? '',
      second_language_name: profile.second_language_name ?? '',
      state_code: profile.state_code,
      gstin: profile.gstin ?? '',
      pan: '',
      clear_pan: false,
      address: profile.address ?? '',
      city: profile.city ?? '',
      pincode: profile.pincode ?? '',
      phone: profile.phone ?? '',
      email: profile.email ?? '',
      website: profile.website ?? '',
      fin_year_start_month: profile.fin_year_start_month,
    });
  }

  private nullableText(value: string): string | null {
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
  }
}
