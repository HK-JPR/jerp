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
import {
  UiDataTableComponent,
  UiDataTableState,
} from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiEmptyStateComponent } from '../../shared/ui/empty-state/ui-empty-state.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import {
  LocationOption,
  MetalRateHistoryItem,
  TodayRateBoard,
  TodayRateRow,
} from './data/parties-rates.model';
import { PartiesRatesService } from './data/parties-rates.service';

@Component({
  selector: 'app-rate-board-page',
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
    UiDataTableComponent,
    UiDialogComponent,
    UiEmptyStateComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
  ],
  templateUrl: './rate-board.page.html',
  styleUrl: './rate-board.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RateBoardPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly service = inject(PartiesRatesService);
  private readonly toast = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly canView = computed<boolean>(() => this.authStore.hasPermission('masters.rate.view'));
  readonly canCreate = computed<boolean>(() => this.authStore.hasPermission('masters.rate.create'));

  readonly locations = signal<LocationOption[]>([]);
  readonly board = signal<TodayRateBoard | null>(null);
  readonly boardLoading = signal<boolean>(false);
  readonly boardError = signal<string>('');

  readonly history = signal<MetalRateHistoryItem[]>([]);
  readonly historyLoading = signal<boolean>(false);
  readonly historyError = signal<string>('');

  readonly selectedLocationId = signal<string>('');
  readonly selectedDate = signal<string>('');
  readonly historyLocationFilter = signal<string>('');
  readonly historyPurityFilter = signal<string>('');

  readonly dialogOpen = signal<boolean>(false);
  readonly saving = signal<boolean>(false);
  readonly saveError = signal<string>('');
  readonly selectedPurityLabel = signal<string>('');

  readonly form = this.fb.nonNullable.group({
    metal_id: [''],
    purity_id: [''],
    location_id: [''],
    sale_rate: [''],
    buy_rate: [''],
  });

  readonly purityOptions = computed<TodayRateRow[]>(() => this.board()?.rates ?? []);

  readonly historyTableState = computed<UiDataTableState>(() => {
    if (!this.canView()) {
      return 'no-permission';
    }
    if (this.historyLoading()) {
      return 'loading';
    }
    if (this.historyError() !== '') {
      return 'error';
    }
    if (this.history().length === 0) {
      return 'empty';
    }
    return 'ready';
  });

  readonly columnDefs: ColDef<MetalRateHistoryItem>[] = [
    {
      field: 'effective_at',
      headerName: translate('rates.col.effectiveAt'),
      width: 190,
      valueFormatter: (p) => this.formatTimestamp(p.value),
    },
    { field: 'metal_name', headerName: translate('rates.col.metal'), width: 110 },
    { field: 'purity_name', headerName: translate('rates.col.purity'), width: 120 },
    {
      field: 'location_name',
      headerName: translate('rates.col.location'),
      width: 165,
      valueFormatter: (p) =>
        typeof p.value === 'string' && p.value !== ''
          ? p.value
          : translate('rates.companyDefault'),
    },
    {
      field: 'sale_rate',
      headerName: translate('rates.col.saleRate'),
      width: 130,
      cellClass: 'tabular-nums',
      valueFormatter: (p) => (p.value ? `₹${p.value}` : ''),
    },
    {
      field: 'buy_rate',
      headerName: translate('rates.col.buyRate'),
      width: 130,
      cellClass: 'tabular-nums',
      valueFormatter: (p) => (p.value ? `₹${p.value}` : ''),
    },
    {
      field: 'user_name',
      headerName: translate('rates.col.enteredBy'),
      flex: 1,
      minWidth: 140,
    },
  ];

  ngOnInit(): void {
    if (!this.canView()) {
      return;
    }
    const activeLoc = this.authStore.activeScope()?.location_id;
    if (activeLoc) {
      this.selectedLocationId.set(String(activeLoc));
    }
    this.loadLocations();
    this.refreshAll();
  }

  refreshAll(): void {
    this.loadBoard();
    this.loadHistory();
  }

  loadLocations(): void {
    this.service.listLocations().subscribe({
      next: (list) => this.locations.set(list),
      error: () => {
        // Non-fatal; board defaults to company-wide.
      },
    });
  }

  loadBoard(): void {
    this.boardLoading.set(true);
    this.boardError.set('');
    const loc = this.selectedLocationId() ? Number(this.selectedLocationId()) : null;
    const date = this.selectedDate().trim() || null;

    this.service.getTodayRates(loc, date).subscribe({
      next: (data) => {
        this.board.set(data);
        if (!this.selectedDate()) {
          this.selectedDate.set(data.date);
        }
        this.boardLoading.set(false);
      },
      error: (err) => {
        this.boardError.set(extractApiError(err).message);
        this.boardLoading.set(false);
      },
    });
  }

  loadHistory(): void {
    this.historyLoading.set(true);
    this.historyError.set('');
    const purityRaw = this.historyPurityFilter();

    this.service
      .listRateHistory({
        location_id: this.historyLocationFilter() || undefined,
        purity_id: purityRaw ? Number(purityRaw) : undefined,
      })
      .subscribe({
        next: (res) => {
          this.history.set([...res.data]);
          this.historyLoading.set(false);
        },
        error: (err) => {
          this.historyError.set(extractApiError(err).message);
          this.historyLoading.set(false);
        },
      });
  }

  onLocationChange(value: string): void {
    this.selectedLocationId.set(value);
    this.loadBoard();
  }

  onDateChange(value: string): void {
    this.selectedDate.set(value);
    this.loadBoard();
  }

  onHistoryLocationChange(value: string): void {
    this.historyLocationFilter.set(value);
    this.loadHistory();
  }

  onHistoryPurityChange(value: string): void {
    this.historyPurityFilter.set(value);
    this.loadHistory();
  }

  sourceLabel(row: TodayRateRow): string {
    return translate(`rates.source.${row.source}`);
  }

  sourceTone(row: TodayRateRow): 'accent' | 'neutral' | 'danger' {
    if (row.source === 'location') {
      return 'accent';
    }
    if (row.source === 'company') {
      return 'neutral';
    }
    return 'danger';
  }

  openPublishForRow(row: TodayRateRow): void {
    this.saveError.set('');
    this.selectedPurityLabel.set(`${row.metal_name} · ${row.purity_name}`);
    this.form.reset({
      metal_id: String(row.metal_id),
      purity_id: String(row.purity_id),
      location_id: this.selectedLocationId(),
      sale_rate: row.sale_rate ?? '',
      buy_rate: row.buy_rate ?? '',
    });
    this.dialogOpen.set(true);
  }

  openPublishBlank(): void {
    const first = this.purityOptions()[0];
    if (first) {
      this.openPublishForRow(first);
      return;
    }
    this.saveError.set('');
    this.selectedPurityLabel.set('');
    this.form.reset({
      metal_id: '',
      purity_id: '',
      location_id: this.selectedLocationId(),
      sale_rate: '',
      buy_rate: '',
    });
    this.dialogOpen.set(true);
  }

  onDialogPurityChange(purityIdRaw: string): void {
    const match = this.purityOptions().find((p) => String(p.purity_id) === purityIdRaw);
    if (match) {
      this.form.patchValue({ metal_id: String(match.metal_id) });
      this.selectedPurityLabel.set(`${match.metal_name} · ${match.purity_name}`);
    }
  }

  closeDialog(): void {
    this.dialogOpen.set(false);
    this.saveError.set('');
  }

  publishRate(): void {
    const raw = this.form.getRawValue();
    const metalId = Number(raw.metal_id);
    const purityId = Number(raw.purity_id);
    if (!Number.isInteger(metalId) || metalId <= 0 || !Number.isInteger(purityId) || purityId <= 0) {
      this.saveError.set('Select a valid metal purity.');
      return;
    }

    this.saving.set(true);
    this.saveError.set('');

    this.service
      .createRate({
        metal_id: metalId,
        purity_id: purityId,
        location_id: raw.location_id ? Number(raw.location_id) : null,
        sale_rate: raw.sale_rate.trim(),
        buy_rate: raw.buy_rate.trim(),
      })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.dialogOpen.set(false);
          this.toast.show(translate('rates.publishedToast'), 'success');
          this.refreshAll();
        },
        error: (err) => {
          this.saving.set(false);
          this.saveError.set(extractApiError(err).message);
        },
      });
  }

  private formatTimestamp(value: unknown): string {
    if (typeof value !== 'string' || value === '') {
      return '';
    }
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
      return value;
    }
    return parsed.toLocaleString('en-IN', {
      timeZone: 'Asia/Kolkata',
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  }
}
