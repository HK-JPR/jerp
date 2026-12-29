import { ChangeDetectionStrategy, Component, computed, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed, toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { ColDef, ValueFormatterParams } from 'ag-grid-community';

import { CanDirective } from '../../core/auth/can.directive';
import { translate, TranslationKey } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { PrototypeSessionStore } from '../../core/prototype/prototype-session.store';
import { UiBadgeComponent, UiBadgeTone } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiCheckboxComponent } from '../../shared/ui/checkbox/ui-checkbox.component';
import { UiDataTableComponent, UiDataTableState } from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import { TagListRow, TagStatus } from './data/tags-prototype.model';
import { TagsPrototypeService } from './data/tags-prototype.service';

type OptionalColumnKey = 'huid' | 'stoneCarats' | 'fineWeight' | 'scopeLabel';

const STATUS_LABEL_KEYS: Record<TagStatus, TranslationKey> = {
  in_stock: 'stock.statusInStock',
  reserved: 'stock.statusReserved',
  sold: 'stock.statusSold',
  in_transit: 'stock.statusInTransit',
};

const STATUS_BADGE_TONES: Record<TagStatus, UiBadgeTone> = {
  in_stock: 'success',
  reserved: 'accent',
  sold: 'neutral',
  in_transit: 'danger',
};

@Component({
  selector: 'app-tags-list-page',
  standalone: true,
  imports: [
    CanDirective,
    ReactiveFormsModule,
    TranslatePipe,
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
  templateUrl: './tags-list.page.html',
  styleUrl: './tags-list.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class TagsListPage {
  private readonly fb = inject(FormBuilder);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly tagsService = inject(TagsPrototypeService);
  private readonly toastService = inject(ToastService);
  readonly sessionStore = inject(PrototypeSessionStore);

  readonly filterForm = this.fb.nonNullable.group({
    search: [''],
    category: ['all'],
    purity: ['all'],
    status: ['all'],
  });

  private readonly filterValue = toSignal(this.filterForm.valueChanges, {
    initialValue: this.filterForm.getRawValue(),
  });

  readonly viewState = signal<UiDataTableState>('ready');
  readonly columnChooserOpen = signal<boolean>(false);
  readonly selectedTag = signal<TagListRow | null>(null);

  readonly visibleOptionalColumns = signal<Record<OptionalColumnKey, boolean>>({
    huid: true,
    stoneCarats: false,
    fineWeight: true,
    scopeLabel: false,
  });

  readonly optionalColumnOptions: readonly { key: OptionalColumnKey; labelKey: TranslationKey }[] = [
    { key: 'huid', labelKey: 'stock.colHuid' },
    { key: 'stoneCarats', labelKey: 'stock.colStone' },
    { key: 'fineWeight', labelKey: 'stock.colFine' },
    { key: 'scopeLabel', labelKey: 'stock.colScope' },
  ];

  readonly categories = ['Necklace', 'Ring', 'Bangle', 'Earrings', 'Chain'] as const;
  readonly purities = ['91.600', '75.000', '99.900'] as const;
  readonly statuses: readonly { value: TagStatus; labelKey: TranslationKey }[] = [
    { value: 'in_stock', labelKey: 'stock.statusInStock' },
    { value: 'reserved', labelKey: 'stock.statusReserved' },
    { value: 'sold', labelKey: 'stock.statusSold' },
    { value: 'in_transit', labelKey: 'stock.statusInTransit' },
  ];

  readonly scopedTags = computed<readonly TagListRow[]>(() =>
    this.tagsService.getTagsForScope(
      this.sessionStore.activeScopeId(),
      this.sessionStore.canViewCost(),
    ),
  );

  readonly filteredTags = computed<readonly TagListRow[]>(() => {
    const rows = this.scopedTags();
    const filter = this.filterValue();
    const query = (filter.search ?? '').trim().toLowerCase();
    const category = filter.category ?? 'all';
    const purity = filter.purity ?? 'all';
    const status = filter.status ?? 'all';

    return rows.filter((row) => {
      if (category !== 'all' && row.category !== category) {
        return false;
      }
      if (purity !== 'all' && row.purity !== purity) {
        return false;
      }
      if (status !== 'all' && row.status !== status) {
        return false;
      }
      if (query !== '') {
        const hay = `${row.tagCode} ${row.itemName} ${row.huid}`.toLowerCase();
        return hay.includes(query);
      }
      return true;
    });
  });

  readonly effectiveTableState = computed<UiDataTableState>(() => {
    if (!this.sessionStore.hasPermission('stock.tag.view')) {
      return 'no-permission';
    }
    return this.viewState();
  });

  readonly columnDefs = computed<readonly ColDef<TagListRow>[]>(() => {
    const optional = this.visibleOptionalColumns();
    const canViewCost = this.sessionStore.canViewCost();

    const cols: ColDef<TagListRow>[] = [
      { field: 'tagCode', headerName: translate('stock.colTag'), minWidth: 96, maxWidth: 112 },
      { field: 'itemName', headerName: translate('stock.colItem'), minWidth: 170, flex: 1.8 },
      { field: 'category', headerName: translate('stock.colCategory'), minWidth: 92, maxWidth: 110 },
      { field: 'purityLabel', headerName: translate('stock.colPurity'), minWidth: 108, maxWidth: 125 },
      {
        field: 'grossWeight',
        headerName: translate('stock.colGross'),
        minWidth: 86,
        maxWidth: 100,
        cellClass: 'tabular-nums',
        cellStyle: { textAlign: 'right' },
      },
    ];

    if (optional.stoneCarats) {
      cols.push({
        field: 'stoneCarats',
        headerName: translate('stock.colStone'),
        minWidth: 86,
        maxWidth: 100,
        cellClass: 'tabular-nums',
        cellStyle: { textAlign: 'right' },
      });
    }

    cols.push({
      field: 'netWeight',
      headerName: translate('stock.colNet'),
      minWidth: 84,
      maxWidth: 98,
      cellClass: 'tabular-nums',
      cellStyle: { textAlign: 'right' },
    });

    if (optional.fineWeight) {
      cols.push({
        field: 'fineWeight',
        headerName: translate('stock.colFine'),
        minWidth: 84,
        maxWidth: 98,
        cellClass: 'tabular-nums',
        cellStyle: { textAlign: 'right' },
      });
    }

    if (optional.huid) {
      cols.push({
        field: 'huid',
        headerName: translate('stock.colHuid'),
        minWidth: 82,
        maxWidth: 96,
        cellClass: 'tabular-nums',
      });
    }

    if (optional.scopeLabel) {
      cols.push({
        field: 'scopeLabel',
        headerName: translate('stock.colScope'),
        minWidth: 165,
      });
    }

    cols.push({
      field: 'status',
      headerName: translate('stock.colStatus'),
      minWidth: 96,
      maxWidth: 112,
      valueFormatter: (params: ValueFormatterParams<TagListRow, TagStatus>) => {
        const value = params.value;
        return value ? translate(STATUS_LABEL_KEYS[value]) : '';
      },
    });

    if (canViewCost) {
      cols.push({
        field: 'costValue',
        headerName: translate('stock.colCost'),
        minWidth: 102,
        maxWidth: 118,
        cellClass: 'tabular-nums',
        cellStyle: { textAlign: 'right' },
      });
    }

    return cols;
  });

  readonly showingText = computed<string>(() =>
    translate('stock.showingCount', {
      shown: String(this.filteredTags().length),
      total: String(this.scopedTags().length),
    }),
  );

  constructor() {
    this.route.queryParamMap.pipe(takeUntilDestroyed(this.destroyRef)).subscribe((params) => {
      const q = params.get('q');
      if (q !== null) {
        this.filterForm.controls.search.setValue(q);
      }
    });
  }

  statusLabelKey(status: TagStatus): TranslationKey {
    return STATUS_LABEL_KEYS[status];
  }

  statusTone(status: TagStatus): UiBadgeTone {
    return STATUS_BADGE_TONES[status];
  }

  onStateSelect(event: Event): void {
    const select = event.target as HTMLSelectElement;
    this.viewState.set(select.value as UiDataTableState);
  }

  clearFilters(): void {
    this.filterForm.setValue({
      search: '',
      category: 'all',
      purity: 'all',
      status: 'all',
    });
  }

  toggleColumn(key: OptionalColumnKey, checked: boolean): void {
    this.visibleOptionalColumns.update((current) => ({ ...current, [key]: checked }));
  }

  openColumnChooser(): void {
    this.columnChooserOpen.set(true);
  }

  closeColumnChooser(): void {
    this.columnChooserOpen.set(false);
  }

  exportExcel(): void {
    this.toastService.show(translate('stock.exportExcelToast'), 'accent');
  }

  exportPdf(): void {
    this.toastService.show(translate('stock.exportPdfToast'), 'accent');
  }

  onRowSelected(tag: TagListRow): void {
    this.selectedTag.set(tag);
  }

  closeSelectedTag(): void {
    this.selectedTag.set(null);
  }

  sendToBilling(tagCode: string): void {
    void this.router.navigate(['/sales/billing'], {
      queryParams: { scan: tagCode },
    });
  }

  retryLoad(): void {
    this.viewState.set('ready');
  }
}
