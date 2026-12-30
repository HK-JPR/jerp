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
import { UiTabItem, UiTabsComponent } from '../../shared/ui/tabs/ui-tabs.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import {
  CategoryItem,
  ChargeChartItem,
  ChargeChartSlab,
  ItemStockType,
  ItemUnit,
  MakingType,
  MasterTabId,
  MetalItem,
  PaymentModeItem,
  ProductItem,
  PurityItem,
  StoneItem,
  StoneType,
  TaxCodeItem,
} from './data/masters.model';
import { MastersService } from './data/masters.service';

interface EditableSlab {
  min_wt: string;
  max_wt: string;
  making_type: MakingType;
  making_value: string;
  wastage_percent: string;
}

interface AnyMasterRow {
  id: number;
  name: string;
  is_active: boolean;
  version: number;
}

interface TabMeta {
  readonly id: MasterTabId;
  readonly label: string;
  readonly entitySingular: string;
  readonly viewPerm: string;
  readonly createPerm: string;
  readonly editPerm: string;
}

@Component({
  selector: 'app-masters-page',
  standalone: true,
  imports: [
    CanDirective,
    FormsModule,
    ReactiveFormsModule,
    RouterLink,
    RouterLinkActive,
    TranslatePipe,
    UiAlertComponent,
    UiButtonDirective,
    UiCardComponent,
    UiCheckboxComponent,
    UiDataTableComponent,
    UiDialogComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
    UiTabsComponent,
  ],
  templateUrl: './masters.page.html',
  styleUrl: './masters.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class MastersPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly mastersService = inject(MastersService);
  private readonly toastService = inject(ToastService);
  private readonly confirmService = inject(ConfirmService);
  readonly authStore = inject(AuthStore);

  private readonly allTabMetas: readonly TabMeta[] = [
    { id: 'metals', label: translate('masters.tab.metals'), entitySingular: 'Metal', viewPerm: 'masters.metal.view', createPerm: 'masters.metal.create', editPerm: 'masters.metal.edit' },
    { id: 'purities', label: translate('masters.tab.purities'), entitySingular: 'Purity', viewPerm: 'masters.metal.view', createPerm: 'masters.metal.create', editPerm: 'masters.metal.edit' },
    { id: 'categories', label: translate('masters.tab.categories'), entitySingular: 'Category', viewPerm: 'masters.item.view', createPerm: 'masters.item.create', editPerm: 'masters.item.edit' },
    { id: 'items', label: translate('masters.tab.items'), entitySingular: 'Item', viewPerm: 'masters.item.view', createPerm: 'masters.item.create', editPerm: 'masters.item.edit' },
    { id: 'stones', label: translate('masters.tab.stones'), entitySingular: 'Stone', viewPerm: 'masters.item.view', createPerm: 'masters.item.create', editPerm: 'masters.item.edit' },
    { id: 'charge-charts', label: translate('masters.tab.charge-charts'), entitySingular: 'Charge Chart', viewPerm: 'masters.item.view', createPerm: 'masters.item.create', editPerm: 'masters.item.edit' },
    { id: 'tax-codes', label: translate('masters.tab.tax-codes'), entitySingular: 'Tax Code', viewPerm: 'masters.tax.view', createPerm: 'masters.tax.create', editPerm: 'masters.tax.edit' },
    { id: 'payment-modes', label: translate('masters.tab.payment-modes'), entitySingular: 'Payment Mode', viewPerm: 'masters.payment_mode.view', createPerm: 'masters.payment_mode.create', editPerm: 'masters.payment_mode.edit' },
  ];

  readonly visibleTabMetas = computed<readonly TabMeta[]>(() =>
    this.allTabMetas.filter((t) => this.authStore.hasPermission(t.viewPerm)),
  );
  readonly tabItems = computed<readonly UiTabItem[]>(() =>
    this.visibleTabMetas().map((t) => ({ id: t.id, label: t.label })),
  );

  readonly activeTab = signal<MasterTabId>('metals');
  readonly tableState = signal<UiDataTableState>('loading');

  readonly metals = signal<readonly MetalItem[]>([]);
  readonly purities = signal<readonly PurityItem[]>([]);
  readonly categories = signal<readonly CategoryItem[]>([]);
  readonly items = signal<readonly ProductItem[]>([]);
  readonly stones = signal<readonly StoneItem[]>([]);
  readonly chargeCharts = signal<readonly ChargeChartItem[]>([]);
  readonly taxCodes = signal<readonly TaxCodeItem[]>([]);
  readonly paymentModes = signal<readonly PaymentModeItem[]>([]);

  readonly filterForm = this.fb.nonNullable.group({
    search: [''],
    is_active: ['' as '' | '1' | '0'],
  });

  readonly currentTabMeta = computed<TabMeta>(() =>
    this.allTabMetas.find((t) => t.id === this.activeTab()) ?? this.allTabMetas[0],
  );
  readonly canCreateCurrent = computed<boolean>(() =>
    this.authStore.hasPermission(this.currentTabMeta().createPerm),
  );
  readonly canEditCurrent = computed<boolean>(() =>
    this.authStore.hasPermission(this.currentTabMeta().editPerm),
  );

  readonly addButtonLabel = computed<string>(() =>
    translate('masters.addBtn', { entity: this.currentTabMeta().entitySingular }),
  );

  readonly activeRows = computed<readonly Record<string, unknown>[]>(() => {
    switch (this.activeTab()) {
      case 'metals': return this.metals() as unknown as Record<string, unknown>[];
      case 'purities': return this.purities() as unknown as Record<string, unknown>[];
      case 'categories': return this.categories() as unknown as Record<string, unknown>[];
      case 'items': return this.items() as unknown as Record<string, unknown>[];
      case 'stones': return this.stones() as unknown as Record<string, unknown>[];
      case 'charge-charts': return this.chargeCharts() as unknown as Record<string, unknown>[];
      case 'tax-codes': return this.taxCodes() as unknown as Record<string, unknown>[];
      case 'payment-modes': return this.paymentModes() as unknown as Record<string, unknown>[];
    }
  });

  readonly activeColumns = computed<ColDef<Record<string, unknown>>[]>(() => {
    const statusCol: ColDef<Record<string, unknown>> = {
      field: 'is_active',
      headerName: 'Status',
      width: 115,
      valueFormatter: (p) => (p.value ? 'Active' : 'Inactive'),
    };
    switch (this.activeTab()) {
      case 'metals':
        return [
          { field: 'code', headerName: 'Code', width: 120 },
          { field: 'name', headerName: 'Name', flex: 1.5 },
          { field: 'purities_count', headerName: 'Purities', width: 110 },
          statusCol,
        ];
      case 'purities':
        return [
          { field: 'metal_name', headerName: 'Metal', width: 150 },
          { field: 'name', headerName: 'Name', flex: 1.2 },
          { field: 'percent', headerName: 'Purity (%)', width: 130 },
          statusCol,
        ];
      case 'categories':
        return [
          { field: 'name', headerName: 'Name', flex: 1.3 },
          { field: 'parent_name', headerName: 'Parent', width: 150, valueFormatter: (p) => String(p.value || '—') },
          { field: 'metal_name', headerName: 'Metal', width: 120, valueFormatter: (p) => String(p.value || '—') },
          { field: 'hsn_code', headerName: 'HSN', width: 100, valueFormatter: (p) => String(p.value || '—') },
          { field: 'tax_code', headerName: 'Tax', width: 100, valueFormatter: (p) => String(p.value || '—') },
          { field: 'allowed_loss_percent', headerName: 'Loss %', width: 105 },
          statusCol,
        ];
      case 'items':
        return [
          { field: 'code', headerName: 'Code', width: 110, valueFormatter: (p) => String(p.value || '—') },
          { field: 'name', headerName: 'Name', flex: 1.4 },
          { field: 'category_name', headerName: 'Category', width: 150 },
          { field: 'stock_type', headerName: 'Stock Type', width: 115 },
          { field: 'unit', headerName: 'Unit', width: 95 },
          { field: 'huid_exempt', headerName: 'HUID Exempt', width: 120, valueFormatter: (p) => (p.value ? 'Yes' : 'No') },
          statusCol,
        ];
      case 'stones':
        return [
          { field: 'name', headerName: 'Name', flex: 1.5 },
          { field: 'type', headerName: 'Type', width: 140 },
          { field: 'unit', headerName: 'Unit', width: 100 },
          { field: 'rate', headerName: 'Rate (INR)', width: 130 },
          statusCol,
        ];
      case 'charge-charts':
        return [
          { field: 'name', headerName: 'Name', flex: 1.5 },
          { headerName: 'Making Type', width: 150, valueGetter: (p) => (p.data as unknown as ChargeChartItem | undefined)?.rules.making_type ?? '' },
          { headerName: 'Value', width: 110, valueGetter: (p) => (p.data as unknown as ChargeChartItem | undefined)?.rules.making_value ?? '' },
          { headerName: 'Wastage %', width: 110, valueGetter: (p) => (p.data as unknown as ChargeChartItem | undefined)?.rules.wastage_percent ?? '' },
          { headerName: 'Slabs', width: 90, valueGetter: (p) => (p.data as unknown as ChargeChartItem | undefined)?.rules.slabs.length ?? 0 },
          statusCol,
        ];
      case 'tax-codes':
        return [
          { field: 'code', headerName: 'Code', width: 120 },
          { field: 'name', headerName: 'Name', flex: 1.4 },
          { field: 'rate', headerName: 'Rate (%)', width: 110 },
          { field: 'effective_from', headerName: 'Effective From', width: 140 },
          statusCol,
        ];
      case 'payment-modes':
        return [
          { field: 'code', headerName: 'Code', width: 120 },
          { field: 'name', headerName: 'Name', flex: 1.4 },
          { field: 'is_cash', headerName: 'Cash', width: 90, valueFormatter: (p) => (p.value ? 'Yes' : 'No') },
          { field: 'requires_reference', headerName: 'Ref Req.', width: 105, valueFormatter: (p) => (p.value ? 'Yes' : 'No') },
          statusCol,
        ];
    }
  });

  // Editor dialog state
  readonly dialogOpen = signal<boolean>(false);
  readonly editingRow = signal<AnyMasterRow | null>(null);
  readonly saving = signal<boolean>(false);
  readonly dialogError = signal<string>('');
  readonly dialogConflict = signal<boolean>(false);

  readonly dialogTitle = computed<string>(() => {
    const entity = this.currentTabMeta().entitySingular;
    return this.editingRow()
      ? translate('masters.editTitle', { entity })
      : translate('masters.createTitle', { entity });
  });

  readonly form = this.fb.nonNullable.group({
    code: [''],
    name: [''],
    metal_id: [''],
    percent: ['91.600'],
    parent_id: [''],
    hsn_code: [''],
    tax_code_id: [''],
    allowed_loss_percent: ['0.000'],
    category_id: [''],
    unit: ['gram' as ItemUnit],
    stock_type: ['tagged' as ItemStockType],
    default_making_chart_id: [''],
    huid_exempt: [false],
    stone_type: ['diamond' as StoneType],
    rate: ['0.00'],
    tax_rate: ['3.000'],
    effective_from: ['2026-04-01'],
    is_cash: [false],
    requires_reference: [false],
    making_type: ['per_gram' as MakingType],
    making_value: ['800.00'],
    wastage_percent: ['0.000'],
  });

  readonly slabs = signal<readonly EditableSlab[]>([]);

  readonly makingTypes: readonly MakingType[] = ['per_gram', 'per_piece', 'percent_of_metal', 'fixed'];
  readonly units: readonly ItemUnit[] = ['gram', 'carat', 'piece'];
  readonly stockTypes: readonly ItemStockType[] = ['tagged', 'loose', 'stone'];
  readonly stoneTypes: readonly StoneType[] = ['diamond', 'precious', 'semi_precious', 'pearl', 'other'];

  ngOnInit(): void {
    const visible = this.visibleTabMetas();
    if (visible.length === 0) {
      this.tableState.set('no-permission');
      return;
    }

    this.activeTab.set(visible[0].id);
    this.loadLookupsAndCurrent();
  }

  onTabChange(tabId: string): void {
    this.activeTab.set(tabId as MasterTabId);
    this.filterForm.reset({ search: '', is_active: '' });
    this.loadCurrentTab();
  }

  resetFilters(): void {
    this.filterForm.reset({ search: '', is_active: '' });
    this.loadCurrentTab();
  }

  loadCurrentTab(): void {
    if (!this.authStore.hasPermission(this.currentTabMeta().viewPerm)) {
      this.tableState.set('no-permission');
      return;
    }

    this.tableState.set('loading');
    const q = this.filterForm.getRawValue();
    const tab = this.activeTab();

    const finish = (count: number): void => {
      this.tableState.set(count === 0 ? 'empty' : 'ready');
    };
    const onError = (err: unknown): void => {
      const parsed = extractApiError(err);
      this.tableState.set(parsed.status === 403 && parsed.code !== 'MODULE_DISABLED' ? 'no-permission' : 'error');
    };

    switch (tab) {
      case 'metals':
        this.mastersService.listMetals(q).subscribe({ next: (r) => { this.metals.set(r.data); finish(r.data.length); }, error: onError });
        break;
      case 'purities':
        this.mastersService.listPurities(q).subscribe({ next: (r) => { this.purities.set(r.data); finish(r.data.length); }, error: onError });
        break;
      case 'categories':
        this.mastersService.listCategories(q).subscribe({ next: (r) => { this.categories.set(r.data); finish(r.data.length); }, error: onError });
        break;
      case 'items':
        this.mastersService.listItems(q).subscribe({ next: (r) => { this.items.set(r.data); finish(r.data.length); }, error: onError });
        break;
      case 'stones':
        this.mastersService.listStones(q).subscribe({ next: (r) => { this.stones.set(r.data); finish(r.data.length); }, error: onError });
        break;
      case 'charge-charts':
        this.mastersService.listChargeCharts(q).subscribe({ next: (r) => { this.chargeCharts.set(r.data); finish(r.data.length); }, error: onError });
        break;
      case 'tax-codes':
        this.mastersService.listTaxCodes(q).subscribe({ next: (r) => { this.taxCodes.set(r.data); finish(r.data.length); }, error: onError });
        break;
      case 'payment-modes':
        this.mastersService.listPaymentModes(q).subscribe({ next: (r) => { this.paymentModes.set(r.data); finish(r.data.length); }, error: onError });
        break;
    }
  }

  private loadLookupsAndCurrent(): void {
    if (this.authStore.hasPermission('masters.metal.view')) {
      this.mastersService.listMetals().subscribe({ next: (r) => this.metals.set(r.data), error: () => undefined });
    }
    if (this.authStore.hasPermission('masters.tax.view')) {
      this.mastersService.listTaxCodes().subscribe({ next: (r) => this.taxCodes.set(r.data), error: () => undefined });
    }
    if (this.authStore.hasPermission('masters.item.view')) {
      this.mastersService.listCategories().subscribe({ next: (r) => this.categories.set(r.data), error: () => undefined });
      this.mastersService.listChargeCharts().subscribe({ next: (r) => this.chargeCharts.set(r.data), error: () => undefined });
    }
    this.loadCurrentTab();
  }

  openCreate(): void {
    this.editingRow.set(null);
    this.dialogError.set('');
    this.dialogConflict.set(false);
    this.slabs.set([]);
    this.form.reset({
      code: '',
      name: '',
      metal_id: this.metals()[0] ? String(this.metals()[0].id) : '',
      percent: '91.600',
      parent_id: '',
      hsn_code: '7113',
      tax_code_id: this.taxCodes()[0] ? String(this.taxCodes()[0].id) : '',
      allowed_loss_percent: '0.000',
      category_id: this.categories()[0] ? String(this.categories()[0].id) : '',
      unit: 'gram',
      stock_type: 'tagged',
      default_making_chart_id: '',
      huid_exempt: false,
      stone_type: 'diamond',
      rate: '0.00',
      tax_rate: '3.000',
      effective_from: '2026-04-01',
      is_cash: false,
      requires_reference: false,
      making_type: 'per_gram',
      making_value: '800.00',
      wastage_percent: '0.000',
    });
    this.dialogOpen.set(true);
  }

  openEdit(rawRow: Record<string, unknown>): void {
    const row = rawRow as unknown as AnyMasterRow;
    this.editingRow.set(row);
    this.dialogError.set('');
    this.dialogConflict.set(false);
    this.slabs.set([]);

    switch (this.activeTab()) {
      case 'metals': {
        const m = rawRow as unknown as MetalItem;
        this.form.patchValue({ code: m.code, name: m.name });
        break;
      }
      case 'purities': {
        const p = rawRow as unknown as PurityItem;
        this.form.patchValue({ metal_id: String(p.metal_id), name: p.name, percent: p.percent });
        break;
      }
      case 'categories': {
        const c = rawRow as unknown as CategoryItem;
        this.form.patchValue({
          parent_id: c.parent_id ? String(c.parent_id) : '',
          name: c.name,
          metal_id: c.metal_id ? String(c.metal_id) : '',
          hsn_code: c.hsn_code ?? '',
          tax_code_id: c.tax_code_id ? String(c.tax_code_id) : '',
          allowed_loss_percent: c.allowed_loss_percent,
        });
        break;
      }
      case 'items': {
        const i = rawRow as unknown as ProductItem;
        this.form.patchValue({
          category_id: String(i.category_id),
          code: i.code ?? '',
          name: i.name,
          unit: i.unit,
          stock_type: i.stock_type,
          default_making_chart_id: i.default_making_chart_id ? String(i.default_making_chart_id) : '',
          huid_exempt: i.huid_exempt,
        });
        break;
      }
      case 'stones': {
        const s = rawRow as unknown as StoneItem;
        this.form.patchValue({ name: s.name, stone_type: s.type, unit: s.unit, rate: s.rate });
        break;
      }
      case 'charge-charts': {
        const cc = rawRow as unknown as ChargeChartItem;
        this.form.patchValue({
          name: cc.name,
          making_type: cc.rules.making_type,
          making_value: cc.rules.making_value,
          wastage_percent: cc.rules.wastage_percent,
        });
        this.slabs.set(
          cc.rules.slabs.map((sl) => ({
            min_wt: sl.min_wt,
            max_wt: sl.max_wt ?? '',
            making_type: sl.making_type,
            making_value: sl.making_value,
            wastage_percent: sl.wastage_percent,
          })),
        );
        break;
      }
      case 'tax-codes': {
        const t = rawRow as unknown as TaxCodeItem;
        this.form.patchValue({ code: t.code, name: t.name, tax_rate: t.rate, effective_from: t.effective_from });
        break;
      }
      case 'payment-modes': {
        const pm = rawRow as unknown as PaymentModeItem;
        this.form.patchValue({
          code: pm.code,
          name: pm.name,
          is_cash: pm.is_cash,
          requires_reference: pm.requires_reference,
        });
        break;
      }
    }

    this.dialogOpen.set(true);
  }

  closeDialog(): void {
    this.dialogOpen.set(false);
    this.dialogError.set('');
    this.dialogConflict.set(false);
  }

  addSlab(): void {
    this.slabs.update((list) => [
      ...list,
      { min_wt: '0.000', max_wt: '', making_type: 'per_gram', making_value: '800.00', wastage_percent: '0.000' },
    ]);
  }

  removeSlab(index: number): void {
    this.slabs.update((list) => list.filter((_, i) => i !== index));
  }

  updateSlab(index: number, patch: Partial<EditableSlab>): void {
    this.slabs.update((list) => list.map((s, i) => (i === index ? { ...s, ...patch } : s)));
  }

  save(): void {
    if (this.saving()) {
      return;
    }

    const editing = this.editingRow();
    const payload = this.buildPayload(editing?.version);
    const resource = this.activeTab();

    this.saving.set(true);
    this.dialogError.set('');
    this.dialogConflict.set(false);

    const obs = editing
      ? this.mastersService.update(resource, editing.id, payload)
      : this.mastersService.create(resource, payload);

    obs.subscribe({
      next: () => {
        this.saving.set(false);
        this.toastService.show(
          translate('masters.savedToast', { entity: this.currentTabMeta().entitySingular }),
          'success',
        );
        this.closeDialog();
        this.loadCurrentTab();
      },
      error: (err: unknown) => {
        this.saving.set(false);
        const parsed = extractApiError(err);
        this.dialogConflict.set(parsed.status === 409);
        this.dialogError.set(parsed.message || translate('masters.saveError'));
      },
    });
  }

  async toggleActive(): Promise<void> {
    const editing = this.editingRow();
    if (!editing) {
      return;
    }

    const targetActive = !editing.is_active;
    const confirmed = await this.confirmService.confirm({
      title: translate(targetActive ? 'masters.activateTitle' : 'masters.deactivateTitle'),
      message: translate(targetActive ? 'masters.activateBody' : 'masters.deactivateBody', {
        name: editing.name,
      }),
      confirmLabel: translate(targetActive ? 'masters.activateBtn' : 'masters.deactivateBtn'),
      tone: targetActive ? 'primary' : 'danger',
    });

    if (!confirmed) {
      return;
    }

    this.saving.set(true);
    this.mastersService.setActive(this.activeTab(), editing.id, targetActive, editing.version).subscribe({
      next: () => {
        this.saving.set(false);
        this.toastService.show(
          translate(targetActive ? 'masters.activatedToast' : 'masters.deactivatedToast', {
            entity: this.currentTabMeta().entitySingular,
          }),
          'success',
        );
        this.closeDialog();
        this.loadCurrentTab();
      },
      error: (err: unknown) => {
        this.saving.set(false);
        const parsed = extractApiError(err);
        this.dialogConflict.set(parsed.status === 409);
        this.dialogError.set(parsed.message || translate('masters.saveError'));
      },
    });
  }

  reloadLatest(): void {
    this.closeDialog();
    this.loadCurrentTab();
  }

  private buildPayload(version?: number): Record<string, unknown> {
    const v = this.form.getRawValue();
    const base: Record<string, unknown> = version ? { version } : {};

    switch (this.activeTab()) {
      case 'metals':
        return { ...base, code: v.code.trim(), name: v.name.trim() };
      case 'purities':
        return { ...base, metal_id: Number(v.metal_id), name: v.name.trim(), percent: v.percent.trim() };
      case 'categories':
        return {
          ...base,
          parent_id: v.parent_id ? Number(v.parent_id) : null,
          name: v.name.trim(),
          metal_id: v.metal_id ? Number(v.metal_id) : null,
          hsn_code: v.hsn_code.trim() || null,
          tax_code_id: v.tax_code_id ? Number(v.tax_code_id) : null,
          allowed_loss_percent: v.allowed_loss_percent.trim() || '0.000',
        };
      case 'items':
        return {
          ...base,
          category_id: Number(v.category_id),
          code: v.code.trim() || null,
          name: v.name.trim(),
          unit: v.unit,
          stock_type: v.stock_type,
          default_making_chart_id: v.default_making_chart_id ? Number(v.default_making_chart_id) : null,
          huid_exempt: v.huid_exempt,
        };
      case 'stones':
        return { ...base, name: v.name.trim(), type: v.stone_type, unit: v.unit, rate: v.rate.trim() };
      case 'charge-charts': {
        const mappedSlabs: ChargeChartSlab[] = this.slabs().map((s) => ({
          min_wt: s.min_wt.trim(),
          max_wt: s.max_wt.trim() || null,
          making_type: s.making_type,
          making_value: s.making_value.trim(),
          wastage_percent: s.wastage_percent.trim() || '0.000',
        }));
        return {
          ...base,
          name: v.name.trim(),
          rules: {
            making_type: v.making_type,
            making_value: v.making_value.trim(),
            wastage_percent: v.wastage_percent.trim() || '0.000',
            slabs: mappedSlabs,
          },
        };
      }
      case 'tax-codes':
        return {
          ...base,
          code: v.code.trim(),
          name: v.name.trim(),
          rate: v.tax_rate.trim(),
          effective_from: v.effective_from.trim(),
        };
      case 'payment-modes':
        return {
          ...base,
          code: v.code.trim(),
          name: v.name.trim(),
          is_cash: v.is_cash,
          requires_reference: v.requires_reference,
        };
    }
  }
}
