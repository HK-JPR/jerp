import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { ColDef } from 'ag-grid-community';

import { extractApiError } from '../../core/auth/auth.model';
import { AuthStore } from '../../core/auth/auth.store';
import { CanDirective } from '../../core/auth/can.directive';
import { translate } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiCheckboxComponent } from '../../shared/ui/checkbox/ui-checkbox.component';
import { ConfirmService } from '../../shared/ui/confirm/confirm.service';
import {
  UiDataTableComponent,
  UiDataTableState,
} from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import {
  GstStateOption,
  PartyItem,
  PartySavePayload,
  PartyType,
} from './data/parties-rates.model';
import { PartiesRatesService } from './data/parties-rates.service';

@Component({
  selector: 'app-parties-page',
  standalone: true,
  imports: [
    CanDirective,
    FormsModule,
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
  ],
  templateUrl: './parties.page.html',
  styleUrl: './parties.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PartiesPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly service = inject(PartiesRatesService);
  private readonly confirm = inject(ConfirmService);
  private readonly toast = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly partyTypes: readonly PartyType[] = ['customer', 'supplier', 'karigar'];

  readonly canView = computed<boolean>(() => this.authStore.hasPermission('masters.party.view'));
  readonly canCreate = computed<boolean>(() => this.authStore.hasPermission('masters.party.create'));
  readonly canEdit = computed<boolean>(() => this.authStore.hasPermission('masters.party.edit'));

  readonly rows = signal<PartyItem[]>([]);
  readonly states = signal<GstStateOption[]>([]);
  readonly loading = signal<boolean>(false);
  readonly errorText = signal<string>('');
  readonly saving = signal<boolean>(false);
  readonly saveError = signal<string>('');
  readonly revealing = signal<boolean>(false);
  readonly revealedPan = signal<string | null>(null);

  readonly searchTerm = signal<string>('');
  readonly typeFilter = signal<PartyType | ''>('');
  readonly statusFilter = signal<'all' | '1' | '0'>('1');

  readonly dialogOpen = signal<boolean>(false);
  readonly editingParty = signal<PartyItem | null>(null);
  readonly selectedTypes = signal<PartyType[]>(['customer']);
  readonly clearPanFlag = signal<boolean>(false);

  readonly form = this.fb.nonNullable.group({
    code: [''],
    name: [''],
    mobile: [''],
    email: [''],
    state_code: [''],
    gstin: [''],
    pan: [''],
    address: [''],
    credit_limit_money: [''],
    credit_limit_fine: [''],
  });

  readonly tableState = computed<UiDataTableState>(() => {
    if (!this.canView()) {
      return 'no-permission';
    }
    if (this.loading()) {
      return 'loading';
    }
    if (this.errorText() !== '') {
      return 'error';
    }
    if (this.rows().length === 0) {
      return 'empty';
    }
    return 'ready';
  });

  readonly columnDefs: ColDef<PartyItem>[] = [
    { field: 'code', headerName: translate('parties.col.code'), width: 120 },
    { field: 'name', headerName: translate('parties.col.name'), flex: 1, minWidth: 180 },
    {
      field: 'types',
      headerName: translate('parties.col.types'),
      minWidth: 165,
      valueFormatter: (p) =>
        Array.isArray(p.value)
          ? p.value.map((t: PartyType) => this.typeLabel(t)).join(', ')
          : '',
    },
    { field: 'mobile', headerName: translate('parties.col.mobile'), width: 140 },
    {
      field: 'state_code',
      headerName: translate('parties.col.state'),
      width: 120,
      valueFormatter: (p) => (p.data?.state_name ? `${p.value} · ${p.data.state_name}` : ''),
    },
    { field: 'gstin', headerName: translate('parties.col.gstin'), width: 165 },
    {
      field: 'pan_masked',
      headerName: translate('parties.col.pan'),
      width: 125,
      valueFormatter: (p) => (typeof p.value === 'string' && p.value !== '' ? p.value : '—'),
    },
    {
      field: 'credit_limit_money',
      headerName: translate('parties.col.creditMoney'),
      width: 135,
      cellClass: 'tabular-nums',
      valueFormatter: (p) => (p.value ? `₹${p.value}` : '—'),
    },
    {
      field: 'credit_limit_fine',
      headerName: translate('parties.col.creditFine'),
      width: 125,
      cellClass: 'tabular-nums',
      valueFormatter: (p) => (p.value ? `${p.value} g` : '—'),
    },
    {
      field: 'is_active',
      headerName: translate('parties.col.status'),
      width: 110,
      valueFormatter: (p) => (p.value ? translate('common.active') : translate('common.inactive')),
    },
  ];

  ngOnInit(): void {
    if (!this.canView()) {
      return;
    }
    this.loadStates();
    this.loadParties();
  }

  typeLabel(type: PartyType): string {
    return translate(`parties.type.${type}`);
  }

  hasType(type: PartyType): boolean {
    return this.selectedTypes().includes(type);
  }

  toggleType(type: PartyType, checked: boolean): void {
    this.selectedTypes.update((current) => {
      if (checked && !current.includes(type)) {
        return [...current, type];
      }
      if (!checked) {
        return current.filter((t) => t !== type);
      }
      return current;
    });
  }

  loadStates(): void {
    this.service.listGstStates().subscribe({
      next: (list) => this.states.set(list),
      error: () => {
        // Non-fatal; state select remains optional.
      },
    });
  }

  loadParties(): void {
    this.loading.set(true);
    this.errorText.set('');
    const status = this.statusFilter();
    this.service
      .listParties({
        search: this.searchTerm(),
        type: this.typeFilter(),
        is_active: status === '1' || status === '0' ? status : '',
      })
      .subscribe({
        next: (res) => {
          this.rows.set([...res.data]);
          this.loading.set(false);
        },
        error: (err) => {
          this.errorText.set(extractApiError(err).message);
          this.loading.set(false);
        },
      });
  }

  onSearch(event: Event): void {
    this.searchTerm.set((event.target as HTMLInputElement).value);
  }

  onTypeFilter(value: string): void {
    this.typeFilter.set(value as PartyType | '');
    this.loadParties();
  }

  onStatusFilter(value: string): void {
    this.statusFilter.set(value as 'all' | '1' | '0');
    this.loadParties();
  }

  openCreate(): void {
    this.editingParty.set(null);
    this.revealedPan.set(null);
    this.clearPanFlag.set(false);
    this.saveError.set('');
    this.selectedTypes.set(['customer']);
    this.form.reset({
      code: '',
      name: '',
      mobile: '',
      email: '',
      state_code: '',
      gstin: '',
      pan: '',
      address: '',
      credit_limit_money: '',
      credit_limit_fine: '',
    });
    this.dialogOpen.set(true);
  }

  openEdit(party: PartyItem): void {
    this.editingParty.set(party);
    this.revealedPan.set(null);
    this.clearPanFlag.set(false);
    this.saveError.set('');
    this.selectedTypes.set([...party.types]);
    this.form.reset({
      code: party.code,
      name: party.name,
      mobile: party.mobile ?? '',
      email: party.email ?? '',
      state_code: party.state_code ?? '',
      gstin: party.gstin ?? '',
      pan: '',
      address: party.address ?? '',
      credit_limit_money: party.credit_limit_money ?? '',
      credit_limit_fine: party.credit_limit_fine ?? '',
    });
    this.dialogOpen.set(true);
  }

  closeDialog(): void {
    this.dialogOpen.set(false);
    this.revealedPan.set(null);
    this.saveError.set('');
  }

  save(): void {
    const raw = this.form.getRawValue();
    const editing = this.editingParty();

    if (this.selectedTypes().length === 0) {
      this.saveError.set('Select at least one party type (Customer, Supplier, or Karigar).');
      return;
    }

    const payload: PartySavePayload = {
      code: raw.code.trim() || null,
      name: raw.name.trim(),
      mobile: raw.mobile.trim() || null,
      email: raw.email.trim() || null,
      types: this.selectedTypes(),
      state_code: raw.state_code.trim() || null,
      gstin: raw.gstin.trim().toUpperCase() || null,
      address: raw.address.trim() || null,
      credit_limit_money: raw.credit_limit_money.trim() || null,
      credit_limit_fine: raw.credit_limit_fine.trim() || null,
    };

    const panInput = raw.pan.trim().toUpperCase();
    if (this.clearPanFlag()) {
      payload.clear_pan = true;
    } else if (panInput !== '') {
      payload.pan = panInput;
    }

    if (editing) {
      payload.version = editing.version;
    }

    this.saving.set(true);
    this.saveError.set('');

    const request$ = editing
      ? this.service.updateParty(editing.id, payload)
      : this.service.createParty(payload);

    request$.subscribe({
      next: () => {
        this.saving.set(false);
        this.dialogOpen.set(false);
        this.revealedPan.set(null);
        this.toast.show(translate('parties.savedToast'), 'success');
        this.loadParties();
      },
      error: (err) => {
        this.saving.set(false);
        this.saveError.set(extractApiError(err).message);
      },
    });
  }

  revealPan(): void {
    const party = this.editingParty();
    if (!party || !party.has_pan || !this.canEdit()) {
      return;
    }
    this.revealing.set(true);
    this.service.revealPartyPan(party.id).subscribe({
      next: (res) => {
        this.revealing.set(false);
        this.revealedPan.set(res.pan);
        this.toast.show(translate('parties.panRevealedToast'), 'neutral');
      },
      error: (err) => {
        this.revealing.set(false);
        this.saveError.set(extractApiError(err).message);
      },
    });
  }

  async toggleActive(): Promise<void> {
    const party = this.editingParty();
    if (!party || !this.canEdit()) {
      return;
    }
    const nextActive = !party.is_active;
    const confirmed = await this.confirm.confirm({
      title: translate(nextActive ? 'parties.activateTitle' : 'parties.deactivateTitle'),
      message: translate(nextActive ? 'parties.activateBody' : 'parties.deactivateBody', {
        name: party.name,
      }),
      tone: nextActive ? 'primary' : 'danger',
    });
    if (!confirmed) {
      return;
    }

    this.saving.set(true);
    this.service.setPartyActive(party.id, nextActive, party.version).subscribe({
      next: () => {
        this.saving.set(false);
        this.dialogOpen.set(false);
        this.toast.show(
          translate(nextActive ? 'parties.activatedToast' : 'parties.deactivatedToast'),
          'success',
        );
        this.loadParties();
      },
      error: (err) => {
        this.saving.set(false);
        this.saveError.set(extractApiError(err).message);
      },
    });
  }
}
