import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { ColDef, ValueFormatterParams } from 'ag-grid-community';

import { extractApiError } from '../../core/auth/auth.model';
import { AuthStore, scopeOptionKey } from '../../core/auth/auth.store';
import { CanDirective } from '../../core/auth/can.directive';
import { translate, TranslationKey } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiCheckboxComponent } from '../../shared/ui/checkbox/ui-checkbox.component';
import { ConfirmService } from '../../shared/ui/confirm/confirm.service';
import { UiDataTableComponent, UiDataTableState } from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { UiSkeletonComponent } from '../../shared/ui/skeleton/ui-skeleton.component';
import { UiTabItem, UiTabsComponent } from '../../shared/ui/tabs/ui-tabs.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import {
  ManagedUserItem,
  PermissionRegistryDefinition,
  RoleItem,
  SaveRolePayload,
  SaveUserPayload,
  SaveUserScopesPayload,
  UserScopeMatrix,
} from './data/access.model';
import { AccessService } from './data/access.service';

type AccessTabId = 'users' | 'roles';
type PanelState = 'loading' | 'ready' | 'empty' | 'error' | 'no-permission';

const ACTION_LABEL_KEYS: Record<string, TranslationKey> = {
  view: 'access.action.view',
  create: 'access.action.create',
  edit: 'access.action.edit',
  cancel: 'access.action.cancel',
  approve: 'access.action.approve',
  print: 'access.action.print',
  export: 'access.action.export',
  import: 'access.action.import',
};

@Component({
  selector: 'app-access-page',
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
    UiCheckboxComponent,
    UiDataTableComponent,
    UiDialogComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
    UiSkeletonComponent,
    UiTabsComponent,
  ],
  templateUrl: './access.page.html',
  styleUrl: './access.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class AccessPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly accessService = inject(AccessService);
  private readonly confirmService = inject(ConfirmService);
  private readonly toastService = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly activeTab = signal<string>('users');

  // Users state
  readonly usersState = signal<UiDataTableState>('loading');
  readonly users = signal<readonly ManagedUserItem[]>([]);
  readonly selectedUser = signal<ManagedUserItem | null>(null);
  readonly userDialogOpen = signal<boolean>(false);
  readonly editingUser = signal<ManagedUserItem | null>(null);
  readonly userRoleIds = signal<readonly number[]>([]);
  readonly userSaving = signal<boolean>(false);
  readonly userDialogError = signal<string | null>(null);
  readonly userConflict = signal<boolean>(false);
  readonly userFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});

  // User scope matrix state (P1.05)
  readonly scopeDialogOpen = signal<boolean>(false);
  readonly scopeDialogState = signal<PanelState>('loading');
  readonly scopeTargetUser = signal<ManagedUserItem | null>(null);
  readonly scopeMatrix = signal<UserScopeMatrix | null>(null);
  readonly selectedScopeKeys = signal<readonly string[]>([]);
  readonly preservedInactiveScopes = signal<readonly { readonly location_id: number; readonly department_id: number }[]>([]);
  readonly scopeSaving = signal<boolean>(false);
  readonly scopeError = signal<string | null>(null);
  readonly scopeConflict = signal<boolean>(false);

  // Roles & permission registry state
  readonly rolesState = signal<PanelState>('loading');
  readonly registry = signal<PermissionRegistryDefinition | null>(null);
  readonly roles = signal<readonly RoleItem[]>([]);
  readonly selectedRoleId = signal<number | null>(null);
  readonly isCreatingRole = signal<boolean>(false);
  readonly rolePermissions = signal<readonly string[]>([]);
  readonly roleSaving = signal<boolean>(false);
  readonly roleError = signal<string | null>(null);
  readonly roleConflict = signal<boolean>(false);
  readonly roleFieldErrors = signal<Readonly<Record<string, readonly string[]>>>({});

  readonly selectedRole = computed<RoleItem | null>(() => {
    if (this.isCreatingRole()) {
      return null;
    }
    const id = this.selectedRoleId();
    return this.roles().find((role) => role.id === id) ?? null;
  });

  readonly hasDiscountLimitPermission = computed<boolean>(() =>
    this.rolePermissions().includes('discount.limit'),
  );

  readonly isSystemRoleEditing = computed<boolean>(
    () => !this.isCreatingRole() && Boolean(this.selectedRole()?.is_system),
  );

  readonly tabs = computed<readonly UiTabItem[]>(() => [
    {
      id: 'users',
      label: translate('access.tabUsers'),
      badge: this.usersState() === 'ready' ? String(this.users().length) : undefined,
    },
    {
      id: 'roles',
      label: translate('access.tabRoles'),
      badge: this.rolesState() === 'ready' ? String(this.roles().length) : undefined,
    },
  ]);

  readonly userFilterForm = this.fb.nonNullable.group({
    search: [''],
    is_active: ['' as '' | 'true' | 'false'],
    role_id: [''],
  });

  readonly userForm = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(150)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
    mobile: [''],
    password: [''],
  });

  readonly roleForm = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(100)]],
    max_discount_percent: [''],
  });

  readonly userColumnDefs: readonly ColDef<ManagedUserItem>[] = [
    { field: 'name', headerName: translate('access.users.colName'), minWidth: 160 },
    { field: 'email', headerName: translate('access.users.colEmail'), minWidth: 200 },
    {
      field: 'roles',
      headerName: translate('access.users.colRoles'),
      minWidth: 180,
      valueFormatter: (params: ValueFormatterParams<ManagedUserItem, ManagedUserItem['roles']>): string => {
        const list = params.value ?? [];
        return list.length > 0 ? list.map((role) => role.name).join(', ') : '--';
      },
    },
    {
      field: 'max_discount_percent',
      headerName: translate('access.users.colDiscount'),
      maxWidth: 130,
      valueFormatter: (params: ValueFormatterParams<ManagedUserItem, string | null>): string =>
        params.value ? `${params.value}%` : '--',
    },
    {
      field: 'is_active',
      headerName: translate('access.users.colStatus'),
      maxWidth: 120,
      valueFormatter: (params: ValueFormatterParams<ManagedUserItem, boolean>): string =>
        params.value ? translate('org.statusActive') : translate('org.statusInactive'),
    },
  ];

  ngOnInit(): void {
    const canViewUsers = this.authStore.hasPermission('core.user.view');
    const canViewRoles = this.authStore.hasPermission('core.role.view');

    if (!canViewUsers && canViewRoles) {
      this.activeTab.set('roles');
    }

    if (canViewUsers) {
      void this.loadUsers();
    } else {
      this.usersState.set('no-permission');
    }

    if (canViewRoles) {
      void this.loadRolesAndRegistry();
    } else {
      this.rolesState.set('no-permission');
    }
  }

  async loadUsers(): Promise<void> {
    this.usersState.set('loading');
    const filter = this.userFilterForm.getRawValue();

    try {
      const response = await this.accessService.listUsers({
        per_page: 200,
        search: filter.search,
        is_active: filter.is_active,
        role_id: filter.role_id,
      });
      this.users.set(response.data);
      this.usersState.set(response.data.length === 0 ? 'empty' : 'ready');

      const selected = this.selectedUser();
      if (selected) {
        const refreshed = response.data.find((item) => item.id === selected.id) ?? null;
        this.selectedUser.set(refreshed);
      }
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.usersState.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  async loadRolesAndRegistry(): Promise<void> {
    this.rolesState.set('loading');
    this.roleError.set(null);
    this.roleConflict.set(false);
    this.roleFieldErrors.set({});

    try {
      const [registryResp, rolesResp] = await Promise.all([
        this.accessService.getPermissionRegistry(),
        this.accessService.listRoles(200),
      ]);
      this.registry.set(registryResp.data);
      this.roles.set(rolesResp.data);

      if (rolesResp.data.length === 0) {
        this.rolesState.set('empty');
        this.selectedRoleId.set(null);
        return;
      }

      this.rolesState.set('ready');
      if (!this.isCreatingRole()) {
        const currentId = this.selectedRoleId();
        const found = rolesResp.data.find((item) => item.id === currentId) ?? rolesResp.data[0];
        this.selectRole(found);
      }
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.rolesState.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  openCreateUser(): void {
    this.editingUser.set(null);
    this.userDialogError.set(null);
    this.userConflict.set(false);
    this.userFieldErrors.set({});
    this.userRoleIds.set([]);
    this.userForm.reset({
      name: '',
      email: '',
      mobile: '',
      password: '',
    });
    this.userDialogOpen.set(true);
  }

  openEditUser(user: ManagedUserItem): void {
    this.editingUser.set(user);
    this.userDialogError.set(null);
    this.userConflict.set(false);
    this.userFieldErrors.set({});
    this.userRoleIds.set(user.roles.map((role) => role.id));
    this.userForm.reset({
      name: user.name,
      email: user.email,
      mobile: user.mobile ?? '',
      password: '',
    });
    this.userDialogOpen.set(true);
  }

  closeUserDialog(): void {
    this.userDialogOpen.set(false);
    this.editingUser.set(null);
  }

  toggleUserRole(roleId: number, checked: boolean): void {
    const current = this.userRoleIds();
    if (checked && !current.includes(roleId)) {
      this.userRoleIds.set([...current, roleId]);
    } else if (!checked) {
      this.userRoleIds.set(current.filter((id) => id !== roleId));
    }
  }

  hasUserRole(roleId: number): boolean {
    return this.userRoleIds().includes(roleId);
  }

  async saveUser(): Promise<void> {
    this.userDialogError.set(null);
    this.userConflict.set(false);
    this.userFieldErrors.set({});

    const editing = this.editingUser();
    if (this.userForm.invalid) {
      this.userForm.markAllAsTouched();
      return;
    }

    const raw = this.userForm.getRawValue();
    if (!editing && raw.password.trim() === '') {
      this.userFieldErrors.set({ password: [translate('access.users.passwordRequired')] });
      return;
    }

    const payload: SaveUserPayload = {
      name: raw.name.trim(),
      email: raw.email.trim().toLowerCase(),
      mobile: raw.mobile.trim() === '' ? null : raw.mobile.trim(),
      role_ids: this.userRoleIds(),
      ...(raw.password.trim() !== '' ? { password: raw.password } : {}),
      ...(editing ? { version: editing.version } : { is_active: true }),
    };

    this.userSaving.set(true);
    try {
      const response = editing
        ? await this.accessService.updateUser(editing.id, payload)
        : await this.accessService.createUser(payload);

      this.toastService.show(
        translate(editing ? 'access.users.updatedToast' : 'access.users.createdToast', {
          name: response.data.name,
        }),
        'success',
      );
      this.selectedUser.set(response.data);
      this.closeUserDialog();
      await this.loadUsers();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.status === 409) {
        this.userConflict.set(true);
      }
      this.userFieldErrors.set(parsed.fieldErrors);
      this.userDialogError.set(parsed.message);
    } finally {
      this.userSaving.set(false);
    }
  }

  async toggleUserStatus(user: ManagedUserItem): Promise<void> {
    const activating = !user.is_active;
    const accepted = await this.confirmService.confirm({
      title: translate(
        activating ? 'access.users.activateConfirmTitle' : 'access.users.deactivateConfirmTitle',
      ),
      message: translate(
        activating ? 'access.users.activateConfirmBody' : 'access.users.deactivateConfirmBody',
        { name: user.name },
      ),
      confirmLabel: translate(activating ? 'org.activate' : 'org.deactivate'),
      tone: activating ? 'primary' : 'danger',
    });

    if (!accepted) {
      return;
    }

    try {
      const response = activating
        ? await this.accessService.activateUser(user.id, user.version)
        : await this.accessService.deactivateUser(user.id, user.version);

      this.selectedUser.set(response.data);
      this.toastService.show(
        translate(activating ? 'access.users.activatedToast' : 'access.users.deactivatedToast', {
          name: response.data.name,
        }),
        activating ? 'success' : 'neutral',
      );
      await this.loadUsers();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.toastService.show(parsed.message, 'danger');
      await this.loadUsers();
    }
  }

  async reloadEditingUser(): Promise<void> {
    await this.loadUsers();
    const editing = this.editingUser();
    if (!editing) {
      return;
    }
    const latest = this.users().find((item) => item.id === editing.id);
    if (latest) {
      this.openEditUser(latest);
    }
  }

  startCreateRole(): void {
    this.isCreatingRole.set(true);
    this.selectedRoleId.set(null);
    this.roleError.set(null);
    this.roleConflict.set(false);
    this.roleFieldErrors.set({});
    this.rolePermissions.set([]);
    this.roleForm.reset({
      name: '',
      max_discount_percent: '',
    });
  }

  selectRole(role: RoleItem): void {
    this.isCreatingRole.set(false);
    this.selectedRoleId.set(role.id);
    this.roleError.set(null);
    this.roleConflict.set(false);
    this.roleFieldErrors.set({});
    this.rolePermissions.set([...role.permissions]);
    this.roleForm.reset({
      name: role.name,
      max_discount_percent: role.max_discount_percent ?? '',
    });
  }

  hasRolePermission(permission: string): boolean {
    return this.rolePermissions().includes(permission);
  }

  toggleRolePermission(permission: string, checked: boolean): void {
    if (this.isSystemRoleEditing()) {
      return;
    }
    const current = this.rolePermissions();
    if (checked && !current.includes(permission)) {
      this.rolePermissions.set([...current, permission]);
    } else if (!checked) {
      this.rolePermissions.set(current.filter((item) => item !== permission));
    }
  }

  async saveRole(): Promise<void> {
    this.roleError.set(null);
    this.roleConflict.set(false);
    this.roleFieldErrors.set({});

    if (this.roleForm.invalid) {
      this.roleForm.markAllAsTouched();
      return;
    }

    const raw = this.roleForm.getRawValue();
    const editing = this.selectedRole();
    const payload: SaveRolePayload = {
      name: raw.name.trim(),
      permissions: this.rolePermissions(),
      max_discount_percent: this.hasDiscountLimitPermission()
        ? (raw.max_discount_percent.trim() === '' ? '0.00' : raw.max_discount_percent.trim())
        : null,
      ...(editing ? { version: editing.version } : {}),
    };

    this.roleSaving.set(true);
    try {
      const response = editing
        ? await this.accessService.updateRole(editing.id, payload)
        : await this.accessService.createRole(payload);

      this.isCreatingRole.set(false);
      this.selectedRoleId.set(response.data.id);
      this.toastService.show(
        translate(editing ? 'access.roles.updatedToast' : 'access.roles.createdToast', {
          name: response.data.name,
        }),
        'success',
      );
      await this.loadRolesAndRegistry();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.status === 409) {
        this.roleConflict.set(true);
      }
      this.roleFieldErrors.set(parsed.fieldErrors);
      this.roleError.set(parsed.message);
    } finally {
      this.roleSaving.set(false);
    }
  }

  async deleteRole(role: RoleItem): Promise<void> {
    const accepted = await this.confirmService.confirm({
      title: translate('access.roles.deleteConfirmTitle'),
      message: translate('access.roles.deleteConfirmBody', { name: role.name }),
      confirmLabel: translate('access.roles.deleteBtn'),
      tone: 'danger',
    });

    if (!accepted) {
      return;
    }

    try {
      await this.accessService.deleteRole(role.id, role.version);
      this.toastService.show(
        translate('access.roles.deletedToast', { name: role.name }),
        'neutral',
      );
      this.selectedRoleId.set(null);
      await this.loadRolesAndRegistry();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.toastService.show(parsed.message, 'danger');
      await this.loadRolesAndRegistry();
    }
  }

  actionLabel(action: string): string {
    const key = ACTION_LABEL_KEYS[action];
    return key ? translate(key) : action;
  }

  permissionKey(entityKey: string, action: string): string {
    return `${entityKey}.${action}`;
  }

  userFieldError(field: string): string {
    const serverError = this.userFieldErrors()[field]?.[0];
    if (serverError) {
      return serverError;
    }
    if (field === 'name') {
      const ctrl = this.userForm.controls.name;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('access.users.nameRequired');
      }
    }
    if (field === 'email') {
      const ctrl = this.userForm.controls.email;
      if ((ctrl.touched || ctrl.dirty) && ctrl.invalid) {
        return translate('access.users.emailRequired');
      }
    }
    return '';
  }

  roleFieldError(field: string): string {
    const serverError = this.roleFieldErrors()[field]?.[0];
    if (serverError) {
      return serverError;
    }
    if (field === 'name') {
      const ctrl = this.roleForm.controls.name;
      if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
        return translate('access.roles.nameRequired');
      }
    }
    return '';
  }

  permissionsCountText(count: number): string {
    return translate('access.permissionsCount', { count: String(count) });
  }

  usersCountText(count: number): string {
    return translate('access.usersCount', { count: String(count) });
  }

  selectedUserHint(user: ManagedUserItem): string {
    return translate('access.users.selectedHint', { name: user.name, email: user.email });
  }

  roleInUseHint(count: number): string {
    return translate('access.roles.inUseHint', { count: String(count) });
  }

  editRoleTitle(name: string): string {
    return translate('access.roles.editTitle', { name });
  }

  versionText(version: number): string {
    return translate('org.versionBadge', { version: String(version) });
  }

  isSelfUser(user: ManagedUserItem): boolean {
    return this.authStore.user()?.id === user.id;
  }

  isTab(tab: AccessTabId): boolean {
    return this.activeTab() === tab;
  }

  // User Scope Matrix handlers (P1.05)
  canEditUserScope(): boolean {
    return this.authStore.hasPermission('core.user.edit');
  }

  scopeDialogTitle(): string {
    return translate('access.scopes.dialogTitle', {
      name: this.scopeTargetUser()?.name ?? '',
    });
  }

  selectedScopeCountText(): string {
    return translate('access.scopes.selectedCount', {
      count: String(this.selectedScopeKeys().length + this.preservedInactiveScopes().length),
    });
  }

  inactiveScopeCount(): number {
    return this.preservedInactiveScopes().length;
  }

  inactiveScopeWarningText(): string {
    return translate('access.scopes.inactiveWarning', {
      count: String(this.preservedInactiveScopes().length),
    });
  }

  rowToggleAria(locationName: string): string {
    return translate('access.scopes.rowToggleAria', { location: locationName });
  }

  colToggleAria(departmentName: string): string {
    return translate('access.scopes.colToggleAria', { department: departmentName });
  }

  async openScopeDialog(user: ManagedUserItem): Promise<void> {
    this.scopeTargetUser.set(user);
    this.scopeDialogOpen.set(true);
    this.scopeError.set(null);
    this.scopeConflict.set(false);
    await this.loadScopeMatrix(user.id);
  }

  closeScopeDialog(): void {
    this.scopeDialogOpen.set(false);
    this.scopeTargetUser.set(null);
    this.scopeMatrix.set(null);
    this.selectedScopeKeys.set([]);
    this.preservedInactiveScopes.set([]);
    this.scopeError.set(null);
    this.scopeConflict.set(false);
  }

  async reloadScopeMatrix(): Promise<void> {
    const target = this.scopeTargetUser();
    if (!target) {
      return;
    }
    this.scopeError.set(null);
    this.scopeConflict.set(false);
    await this.loadScopeMatrix(target.id);
  }

  hasScopePair(locationId: number, departmentId: number): boolean {
    return this.selectedScopeKeys().includes(scopeOptionKey(locationId, departmentId));
  }

  toggleScopePair(locationId: number, departmentId: number, checked: boolean): void {
    if (!this.canEditUserScope()) {
      return;
    }
    const key = scopeOptionKey(locationId, departmentId);
    const current = new Set(this.selectedScopeKeys());
    if (checked) {
      current.add(key);
    } else {
      current.delete(key);
    }
    this.selectedScopeKeys.set([...current]);
  }

  selectAllScopes(): void {
    const matrix = this.scopeMatrix();
    if (!matrix || !this.canEditUserScope()) {
      return;
    }
    const keys: string[] = [];
    for (const loc of matrix.locations) {
      for (const dept of matrix.departments) {
        keys.push(scopeOptionKey(loc.id, dept.id));
      }
    }
    this.selectedScopeKeys.set(keys);
  }

  clearAllScopes(): void {
    if (!this.canEditUserScope()) {
      return;
    }
    this.selectedScopeKeys.set([]);
    this.preservedInactiveScopes.set([]);
  }

  isLocationAllSelected(locationId: number): boolean {
    const matrix = this.scopeMatrix();
    if (!matrix || matrix.departments.length === 0) {
      return false;
    }
    return matrix.departments.every((dept) => this.hasScopePair(locationId, dept.id));
  }

  isLocationPartial(locationId: number): boolean {
    const matrix = this.scopeMatrix();
    if (!matrix || matrix.departments.length === 0) {
      return false;
    }
    const count = matrix.departments.filter((dept) => this.hasScopePair(locationId, dept.id)).length;
    return count > 0 && count < matrix.departments.length;
  }

  toggleLocationRow(locationId: number, checked: boolean): void {
    const matrix = this.scopeMatrix();
    if (!matrix || !this.canEditUserScope()) {
      return;
    }
    const current = new Set(this.selectedScopeKeys());
    for (const dept of matrix.departments) {
      const key = scopeOptionKey(locationId, dept.id);
      if (checked) {
        current.add(key);
      } else {
        current.delete(key);
      }
    }
    this.selectedScopeKeys.set([...current]);
  }

  isDepartmentAllSelected(departmentId: number): boolean {
    const matrix = this.scopeMatrix();
    if (!matrix || matrix.locations.length === 0) {
      return false;
    }
    return matrix.locations.every((loc) => this.hasScopePair(loc.id, departmentId));
  }

  isDepartmentPartial(departmentId: number): boolean {
    const matrix = this.scopeMatrix();
    if (!matrix || matrix.locations.length === 0) {
      return false;
    }
    const count = matrix.locations.filter((loc) => this.hasScopePair(loc.id, departmentId)).length;
    return count > 0 && count < matrix.locations.length;
  }

  toggleDepartmentColumn(departmentId: number, checked: boolean): void {
    const matrix = this.scopeMatrix();
    if (!matrix || !this.canEditUserScope()) {
      return;
    }
    const current = new Set(this.selectedScopeKeys());
    for (const loc of matrix.locations) {
      const key = scopeOptionKey(loc.id, departmentId);
      if (checked) {
        current.add(key);
      } else {
        current.delete(key);
      }
    }
    this.selectedScopeKeys.set([...current]);
  }

  async saveScopes(): Promise<void> {
    const target = this.scopeTargetUser();
    const matrix = this.scopeMatrix();
    if (!target || !matrix || !this.canEditUserScope()) {
      return;
    }

    const pairs: { location_id: number; department_id: number }[] = [];
    for (const key of this.selectedScopeKeys()) {
      const [locStr, deptStr] = key.split(':');
      pairs.push({
        location_id: Number(locStr),
        department_id: Number(deptStr),
      });
    }
    for (const inactive of this.preservedInactiveScopes()) {
      pairs.push({
        location_id: inactive.location_id,
        department_id: inactive.department_id,
      });
    }

    const payload: SaveUserScopesPayload = {
      version: matrix.version,
      scopes: pairs,
    };

    this.scopeSaving.set(true);
    this.scopeError.set(null);
    this.scopeConflict.set(false);

    try {
      const response = await this.accessService.updateUserScopes(target.id, payload);
      this.applyScopeMatrix(response.data);
      this.toastService.show(
        translate('access.scopes.savedToast', { name: target.name }),
        'success',
      );
      if (this.authStore.user()?.id === target.id) {
        await this.authStore.refreshScopes();
      }
      await this.loadUsers();
      this.closeScopeDialog();
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.status === 409) {
        this.scopeConflict.set(true);
      }
      this.scopeError.set(parsed.message);
    } finally {
      this.scopeSaving.set(false);
    }
  }

  private async loadScopeMatrix(userId: number): Promise<void> {
    this.scopeDialogState.set('loading');
    try {
      const response = await this.accessService.getUserScopes(userId);
      this.applyScopeMatrix(response.data);
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.status === 403) {
        this.scopeDialogState.set('no-permission');
      } else {
        this.scopeDialogState.set('error');
        this.scopeError.set(parsed.message);
      }
    }
  }

  private applyScopeMatrix(matrix: UserScopeMatrix): void {
    this.scopeMatrix.set(matrix);

    const activeLocIds = new Set(matrix.locations.map((loc) => loc.id));
    const activeDeptIds = new Set(matrix.departments.map((dept) => dept.id));

    const activeKeys: string[] = [];
    const inactivePairs: { location_id: number; department_id: number }[] = [];

    for (const pair of matrix.scopes) {
      if (activeLocIds.has(pair.location_id) && activeDeptIds.has(pair.department_id)) {
        activeKeys.push(scopeOptionKey(pair.location_id, pair.department_id));
      } else {
        inactivePairs.push({
          location_id: pair.location_id,
          department_id: pair.department_id,
        });
      }
    }

    this.selectedScopeKeys.set(activeKeys);
    this.preservedInactiveScopes.set(inactivePairs);

    if (matrix.locations.length === 0 || matrix.departments.length === 0) {
      this.scopeDialogState.set('empty');
    } else {
      this.scopeDialogState.set('ready');
    }
  }
}
