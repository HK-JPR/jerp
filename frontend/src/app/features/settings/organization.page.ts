import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { ColDef, ValueFormatterParams } from 'ag-grid-community';

import { extractApiError } from '../../core/auth/auth.model';
import { CanDirective } from '../../core/auth/can.directive';
import { translate, TranslationKey } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { ConfirmService } from '../../shared/ui/confirm/confirm.service';
import { UiDataTableComponent, UiDataTableState } from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { UiSkeletonComponent } from '../../shared/ui/skeleton/ui-skeleton.component';
import { UiSwitchComponent } from '../../shared/ui/switch/ui-switch.component';
import { UiTabItem, UiTabsComponent } from '../../shared/ui/tabs/ui-tabs.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import {
  Company,
  DepartmentItem,
  GstStateOption,
  LocationItem,
  SaveDepartmentPayload,
  SaveLocationPayload,
  UpdateCompanyPayload,
} from './data/organization.model';
import { OrganizationService } from './data/organization.service';

type OrgTabId = 'company' | 'locations' | 'departments';
type PanelState = 'loading' | 'ready' | 'error' | 'no-permission';

@Component({
  selector: 'app-organization-page',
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
  templateUrl: './organization.page.html',
  styleUrl: './organization.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class OrganizationPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly organizationService = inject(OrganizationService);
  private readonly confirmService = inject(ConfirmService);
  private readonly toastService = inject(ToastService);

  readonly activeTab = signal<string>('company');
  readonly states = signal<readonly GstStateOption[]>([]);

  readonly monthOptions: readonly { value: number; labelKey: TranslationKey }[] = [
    { value: 1, labelKey: 'month.1' },
    { value: 2, labelKey: 'month.2' },
    { value: 3, labelKey: 'month.3' },
    { value: 4, labelKey: 'month.4' },
    { value: 5, labelKey: 'month.5' },
    { value: 6, labelKey: 'month.6' },
    { value: 7, labelKey: 'month.7' },
    { value: 8, labelKey: 'month.8' },
    { value: 9, labelKey: 'month.9' },
    { value: 10, labelKey: 'month.10' },
    { value: 11, labelKey: 'month.11' },
    { value: 12, labelKey: 'month.12' },
  ];

  // Company state
  readonly companyState = signal<PanelState>('loading');
  readonly company = signal<Company | null>(null);
  readonly companySaving = signal<boolean>(false);
  readonly companyError = signal<string | null>(null);
  readonly companyConflict = signal<boolean>(false);
  readonly companyFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});

  // Locations state
  readonly locationsState = signal<UiDataTableState>('loading');
  readonly locations = signal<readonly LocationItem[]>([]);
  readonly selectedLocation = signal<LocationItem | null>(null);
  readonly locationDialogOpen = signal<boolean>(false);
  readonly editingLocation = signal<LocationItem | null>(null);
  readonly locationSaving = signal<boolean>(false);
  readonly locationDialogError = signal<string | null>(null);
  readonly locationConflict = signal<boolean>(false);
  readonly locationFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});

  // Departments state
  readonly departmentsState = signal<UiDataTableState>('loading');
  readonly departments = signal<readonly DepartmentItem[]>([]);
  readonly selectedDepartment = signal<DepartmentItem | null>(null);
  readonly departmentDialogOpen = signal<boolean>(false);
  readonly editingDepartment = signal<DepartmentItem | null>(null);
  readonly departmentSaving = signal<boolean>(false);
  readonly departmentDialogError = signal<string | null>(null);
  readonly departmentConflict = signal<boolean>(false);
  readonly departmentFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});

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

  readonly companyForm = this.fb.nonNullable.group({
    legal_name: ['', [Validators.required, Validators.maxLength(150)]],
    trade_name: [''],
    state_code: [''],
    gstin: [''],
    pan: [''],
    address: [''],
    city: [''],
    pincode: [''],
    phone: [''],
    email: [''],
    website: [''],
    financial_year_start_month: [4, [Validators.required]],
  });

  readonly locationFilterForm = this.fb.nonNullable.group({
    search: [''],
    is_active: ['' as '' | 'true' | 'false'],
    state_code: [''],
  });

  readonly locationForm = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(20)]],
    name: ['', [Validators.required, Validators.maxLength(150)]],
    state_code: ['27', [Validators.required]],
    gstin: [''],
    address: [''],
    city: [''],
    pincode: [''],
    phone: [''],
    email: [''],
  });

  readonly departmentFilterForm = this.fb.nonNullable.group({
    search: [''],
    is_active: ['' as '' | 'true' | 'false'],
  });

  readonly departmentForm = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(20)]],
    name: ['', [Validators.required, Validators.maxLength(150)]],
    is_general: [false],
  });

  readonly locationColumnDefs: readonly ColDef<LocationItem>[] = [
    { field: 'code', headerName: translate('org.locations.colCode'), maxWidth: 130 },
    { field: 'name', headerName: translate('org.locations.colName'), minWidth: 180 },
    {
      field: 'city',
      headerName: translate('org.locations.colCity'),
      valueFormatter: (params: ValueFormatterParams<LocationItem, string | null>): string =>
        params.value ?? '--',
    },
    {
      field: 'state_name',
      headerName: translate('org.locations.colState'),
      valueFormatter: (params: ValueFormatterParams<LocationItem, string | null>): string => {
        const row = params.data;
        if (!row) {
          return '--';
        }
        return row.state_name ? `${row.state_code} - ${row.state_name}` : row.state_code;
      },
    },
    {
      field: 'gstin',
      headerName: translate('org.locations.colGstin'),
      minWidth: 170,
      valueFormatter: (params: ValueFormatterParams<LocationItem, string | null>): string =>
        params.value ?? '--',
    },
    {
      field: 'is_active',
      headerName: translate('org.locations.colStatus'),
      maxWidth: 120,
      valueFormatter: (params: ValueFormatterParams<LocationItem, boolean>): string =>
        params.value ? translate('org.statusActive') : translate('org.statusInactive'),
    },
  ];

  readonly departmentColumnDefs: readonly ColDef<DepartmentItem>[] = [
    { field: 'code', headerName: translate('org.departments.colCode'), maxWidth: 140 },
    { field: 'name', headerName: translate('org.departments.colName'), minWidth: 200 },
    {
      field: 'is_general',
      headerName: translate('org.departments.colGeneral'),
      maxWidth: 160,
      valueFormatter: (params: ValueFormatterParams<DepartmentItem, boolean>): string =>
        params.value ? translate('org.badgeGeneral') : '--',
    },
    {
      field: 'is_active',
      headerName: translate('org.departments.colStatus'),
      maxWidth: 130,
      valueFormatter: (params: ValueFormatterParams<DepartmentItem, boolean>): string =>
        params.value ? translate('org.statusActive') : translate('org.statusInactive'),
    },
  ];

  ngOnInit(): void {
    void this.loadInitialData();
  }

  private async loadInitialData(): Promise<void> {
    await Promise.all([this.loadStates(), this.loadCompany(), this.loadLocations(), this.loadDepartments()]);
  }

  async loadStates(): Promise<void> {
    try {
      const response = await this.organizationService.getStates();
      this.states.set(response.data);
    } catch {
      this.states.set([]);
    }
  }

  async loadCompany(): Promise<void> {
    this.companyState.set('loading');
    this.companyError.set(null);
    this.companyConflict.set(false);
    this.companyFieldErrors.set({});

    try {
      const response = await this.organizationService.getCompany();
      const record = response.data;
      this.company.set(record);

      if (record) {
        this.companyForm.patchValue({
          legal_name: record.legal_name,
          trade_name: record.trade_name ?? '',
          state_code: record.state_code ?? '',
          gstin: record.gstin ?? '',
          pan: record.pan ?? '',
          address: record.address ?? '',
          city: record.city ?? '',
          pincode: record.pincode ?? '',
          phone: record.phone ?? '',
          email: record.email ?? '',
          website: record.website ?? '',
          financial_year_start_month: record.financial_year_start_month,
        });
      }

      this.companyState.set('ready');
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.companyState.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  async saveCompany(): Promise<void> {
    this.companyError.set(null);
    this.companyConflict.set(false);
    this.companyFieldErrors.set({});

    if (this.companyForm.invalid) {
      this.companyForm.markAllAsTouched();
      return;
    }

    const raw = this.companyForm.getRawValue();
    const existing = this.company();
    const payload: UpdateCompanyPayload = {
      legal_name: raw.legal_name.trim(),
      trade_name: this.nullable(raw.trade_name),
      state_code: this.nullable(raw.state_code),
      gstin: this.nullableUpper(raw.gstin),
      pan: this.nullableUpper(raw.pan),
      address: this.nullable(raw.address),
      city: this.nullable(raw.city),
      pincode: this.nullable(raw.pincode),
      phone: this.nullable(raw.phone),
      email: this.nullable(raw.email),
      website: this.nullable(raw.website),
      financial_year_start_month: Number(raw.financial_year_start_month),
      ...(existing ? { version: existing.version } : {}),
    };

    this.companySaving.set(true);
    try {
      const response = await this.organizationService.saveCompany(payload);
      this.company.set(response.data);
      this.companyForm.patchValue({
        legal_name: response.data.legal_name,
        trade_name: response.data.trade_name ?? '',
        state_code: response.data.state_code ?? '',
        gstin: response.data.gstin ?? '',
        pan: response.data.pan ?? '',
        address: response.data.address ?? '',
        city: response.data.city ?? '',
        pincode: response.data.pincode ?? '',
        phone: response.data.phone ?? '',
        email: response.data.email ?? '',
        website: response.data.website ?? '',
        financial_year_start_month: response.data.financial_year_start_month,
      });
      this.toastService.show(translate('org.company.savedToast'), 'success');
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.status === 403) {
        this.companyState.set('no-permission');
        return;
      }
      if (parsed.status === 409) {
        this.companyConflict.set(true);
      }
      this.companyFieldErrors.set(parsed.fieldErrors);
      this.companyError.set(parsed.message);
    } finally {
      this.companySaving.set(false);
    }
  }

  async loadLocations(): Promise<void> {
    this.locationsState.set('loading');
    const filter = this.locationFilterForm.getRawValue();

    try {
      const response = await this.organizationService.listLocations({
        per_page: 200,
        search: filter.search,
        is_active: filter.is_active,
        state_code: filter.state_code,
      });
      this.locations.set(response.data);
      this.locationsState.set(response.data.length === 0 ? 'empty' : 'ready');

      const selected = this.selectedLocation();
      if (selected) {
        const refreshed = response.data.find((item) => item.id === selected.id) ?? null;
        this.selectedLocation.set(refreshed);
      }
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.locationsState.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  openCreateLocation(): void {
    this.editingLocation.set(null);
    this.locationDialogError.set(null);
    this.locationConflict.set(false);
    this.locationFieldErrors.set({});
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
    });
    this.locationDialogOpen.set(true);
  }

  openEditLocation(location: LocationItem): void {
    this.editingLocation.set(location);
    this.locationDialogError.set(null);
    this.locationConflict.set(false);
    this.locationFieldErrors.set({});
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
    });
    this.locationDialogOpen.set(true);
  }

  closeLocationDialog(): void {
    this.locationDialogOpen.set(false);
    this.editingLocation.set(null);
  }

  async saveLocation(): Promise<void> {
    this.locationDialogError.set(null);
    this.locationConflict.set(false);
    this.locationFieldErrors.set({});

    if (this.locationForm.invalid) {
      this.locationForm.markAllAsTouched();
      return;
    }

    const raw = this.locationForm.getRawValue();
    const editing = this.editingLocation();
    const payload: SaveLocationPayload = {
      code: raw.code.trim().toUpperCase(),
      name: raw.name.trim(),
      state_code: raw.state_code.trim(),
      gstin: this.nullableUpper(raw.gstin),
      address: this.nullable(raw.address),
      city: this.nullable(raw.city),
      pincode: this.nullable(raw.pincode),
      phone: this.nullable(raw.phone),
      email: this.nullable(raw.email),
      ...(editing ? { version: editing.version } : {}),
    };

    this.locationSaving.set(true);
    try {
      const response = editing
        ? await this.organizationService.updateLocation(editing.id, payload)
        : await this.organizationService.createLocation(payload);

      this.toastService.show(
        translate(editing ? 'org.locations.updatedToast' : 'org.locations.createdToast', {
          name: response.data.name,
        }),
        'success',
      );
      this.selectedLocation.set(response.data);
      this.closeLocationDialog();
      await this.loadLocations();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.status === 409) {
        this.locationConflict.set(true);
      }
      this.locationFieldErrors.set(parsed.fieldErrors);
      this.locationDialogError.set(parsed.message);
    } finally {
      this.locationSaving.set(false);
    }
  }

  async toggleLocationStatus(location: LocationItem): Promise<void> {
    const activating = !location.is_active;
    const accepted = await this.confirmService.confirm({
      title: translate(
        activating ? 'org.locations.activateConfirmTitle' : 'org.locations.deactivateConfirmTitle',
      ),
      message: translate(
        activating ? 'org.locations.activateConfirmBody' : 'org.locations.deactivateConfirmBody',
        { name: location.name },
      ),
      confirmLabel: translate(activating ? 'org.activate' : 'org.deactivate'),
      tone: activating ? 'primary' : 'danger',
    });

    if (!accepted) {
      return;
    }

    try {
      const response = activating
        ? await this.organizationService.activateLocation(location.id, location.version)
        : await this.organizationService.deactivateLocation(location.id, location.version);

      this.selectedLocation.set(response.data);
      this.toastService.show(
        translate(activating ? 'org.locations.activatedToast' : 'org.locations.deactivatedToast', {
          name: response.data.name,
        }),
        activating ? 'success' : 'neutral',
      );
      await this.loadLocations();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.toastService.show(parsed.message, 'danger');
      await this.loadLocations();
    }
  }

  async loadDepartments(): Promise<void> {
    this.departmentsState.set('loading');
    const filter = this.departmentFilterForm.getRawValue();

    try {
      const response = await this.organizationService.listDepartments({
        per_page: 200,
        search: filter.search,
        is_active: filter.is_active,
      });
      this.departments.set(response.data);
      this.departmentsState.set(response.data.length === 0 ? 'empty' : 'ready');

      const selected = this.selectedDepartment();
      if (selected) {
        const refreshed = response.data.find((item) => item.id === selected.id) ?? null;
        this.selectedDepartment.set(refreshed);
      }
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.departmentsState.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  openCreateDepartment(): void {
    this.editingDepartment.set(null);
    this.departmentDialogError.set(null);
    this.departmentConflict.set(false);
    this.departmentFieldErrors.set({});
    this.departmentForm.reset({
      code: '',
      name: '',
      is_general: false,
    });
    this.departmentDialogOpen.set(true);
  }

  openEditDepartment(department: DepartmentItem): void {
    this.editingDepartment.set(department);
    this.departmentDialogError.set(null);
    this.departmentConflict.set(false);
    this.departmentFieldErrors.set({});
    this.departmentForm.reset({
      code: department.code,
      name: department.name,
      is_general: department.is_general,
    });
    this.departmentDialogOpen.set(true);
  }

  closeDepartmentDialog(): void {
    this.departmentDialogOpen.set(false);
    this.editingDepartment.set(null);
  }

  async saveDepartment(): Promise<void> {
    this.departmentDialogError.set(null);
    this.departmentConflict.set(false);
    this.departmentFieldErrors.set({});

    if (this.departmentForm.invalid) {
      this.departmentForm.markAllAsTouched();
      return;
    }

    const raw = this.departmentForm.getRawValue();
    const editing = this.editingDepartment();
    const payload: SaveDepartmentPayload = {
      code: raw.code.trim().toUpperCase(),
      name: raw.name.trim(),
      is_general: raw.is_general,
      ...(editing ? { version: editing.version } : {}),
    };

    this.departmentSaving.set(true);
    try {
      const response = editing
        ? await this.organizationService.updateDepartment(editing.id, payload)
        : await this.organizationService.createDepartment(payload);

      this.toastService.show(
        translate(editing ? 'org.departments.updatedToast' : 'org.departments.createdToast', {
          name: response.data.name,
        }),
        'success',
      );
      this.selectedDepartment.set(response.data);
      this.closeDepartmentDialog();
      await this.loadDepartments();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.status === 409) {
        this.departmentConflict.set(true);
      }
      this.departmentFieldErrors.set(parsed.fieldErrors);
      this.departmentDialogError.set(parsed.message);
    } finally {
      this.departmentSaving.set(false);
    }
  }

  async toggleDepartmentStatus(department: DepartmentItem): Promise<void> {
    const activating = !department.is_active;
    const accepted = await this.confirmService.confirm({
      title: translate(
        activating
          ? 'org.departments.activateConfirmTitle'
          : 'org.departments.deactivateConfirmTitle',
      ),
      message: translate(
        activating
          ? 'org.departments.activateConfirmBody'
          : 'org.departments.deactivateConfirmBody',
        { name: department.name },
      ),
      confirmLabel: translate(activating ? 'org.activate' : 'org.deactivate'),
      tone: activating ? 'primary' : 'danger',
    });

    if (!accepted) {
      return;
    }

    try {
      const response = activating
        ? await this.organizationService.activateDepartment(department.id, department.version)
        : await this.organizationService.deactivateDepartment(department.id, department.version);

      this.selectedDepartment.set(response.data);
      this.toastService.show(
        translate(
          activating ? 'org.departments.activatedToast' : 'org.departments.deactivatedToast',
          { name: response.data.name },
        ),
        activating ? 'success' : 'neutral',
      );
      await this.loadDepartments();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.toastService.show(parsed.message, 'danger');
      await this.loadDepartments();
    }
  }

  async reloadEditingLocation(): Promise<void> {
    await this.loadLocations();
    const editing = this.editingLocation();
    if (!editing) {
      return;
    }
    const latest = this.locations().find((item) => item.id === editing.id);
    if (latest) {
      this.openEditLocation(latest);
    }
  }

  async reloadEditingDepartment(): Promise<void> {
    await this.loadDepartments();
    const editing = this.editingDepartment();
    if (!editing) {
      return;
    }
    const latest = this.departments().find((item) => item.id === editing.id);
    if (latest) {
      this.openEditDepartment(latest);
    }
  }

  companyFieldError(field: string): string {
    const serverError = this.companyFieldErrors()[field]?.[0];
    if (serverError) {
      return serverError;
    }
    if (field === 'legal_name') {
      const ctrl = this.companyForm.controls.legal_name;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('org.company.legalNameRequired');
      }
    }
    return '';
  }

  locationFieldError(field: string): string {
    const serverError = this.locationFieldErrors()[field]?.[0];
    if (serverError) {
      return serverError;
    }
    if (field === 'code') {
      const ctrl = this.locationForm.controls.code;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('org.locations.codeRequired');
      }
    }
    if (field === 'name') {
      const ctrl = this.locationForm.controls.name;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('org.locations.nameRequired');
      }
    }
    if (field === 'state_code') {
      const ctrl = this.locationForm.controls.state_code;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('org.locations.stateRequired');
      }
    }
    return '';
  }

  departmentFieldError(field: string): string {
    const serverError = this.departmentFieldErrors()[field]?.[0];
    if (serverError) {
      return serverError;
    }
    if (field === 'code') {
      const ctrl = this.departmentForm.controls.code;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('org.departments.codeRequired');
      }
    }
    if (field === 'name') {
      const ctrl = this.departmentForm.controls.name;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('org.departments.nameRequired');
      }
    }
    return '';
  }

  versionText(version: number): string {
    return translate('org.versionBadge', { version: String(version) });
  }

  selectedLocationHint(location: LocationItem): string {
    return translate('org.locations.selectedHint', { name: location.name, code: location.code });
  }

  selectedDepartmentHint(department: DepartmentItem): string {
    return translate('org.departments.selectedHint', {
      name: department.name,
      code: department.code,
    });
  }

  isTab(tab: OrgTabId): boolean {
    return this.activeTab() === tab;
  }

  private nullable(value: string): string | null {
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
  }

  private nullableUpper(value: string): string | null {
    const trimmed = value.trim().toUpperCase();
    return trimmed === '' ? null : trimmed;
  }
}
