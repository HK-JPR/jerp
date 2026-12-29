import { JsonPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ColDef } from 'ag-grid-community';

import { translate } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import {
  UiAutocompleteComponent,
  UiAutocompleteOption,
} from '../../shared/ui/autocomplete/ui-autocomplete.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiCheckboxComponent } from '../../shared/ui/checkbox/ui-checkbox.component';
import { ConfirmService } from '../../shared/ui/confirm/confirm.service';
import {
  UiDataTableComponent,
  UiDataTableState,
} from '../../shared/ui/data-table/ui-data-table.component';
import { UiDateInputComponent } from '../../shared/ui/date/ui-date-input.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiEmptyStateComponent } from '../../shared/ui/empty-state/ui-empty-state.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiMoneyInputComponent } from '../../shared/ui/money-input/ui-money-input.component';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { UiSkeletonComponent } from '../../shared/ui/skeleton/ui-skeleton.component';
import { UiSwitchComponent } from '../../shared/ui/switch/ui-switch.component';
import { UiTabItem, UiTabsComponent } from '../../shared/ui/tabs/ui-tabs.component';
import { UiTagScanInputComponent } from '../../shared/ui/tag-scan-input/ui-tag-scan-input.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import { UiWeightInputComponent } from '../../shared/ui/weight-input/ui-weight-input.component';

interface UiKitSampleRow {
  readonly code: string;
  readonly name: string;
  readonly netWeight: string;
  readonly totalAmount: string;
  readonly status: string;
}

const SAMPLE_ROWS: readonly UiKitSampleRow[] = [
  {
    code: 'TAG-1001',
    name: 'Temple Bridal Necklace',
    netWeight: '12.000',
    totalAmount: '143788.00',
    status: 'In Stock',
  },
  {
    code: 'TAG-1002',
    name: 'Solitaire Accent Ring',
    netWeight: '8.000',
    totalAmount: '75870.00',
    status: 'In Stock',
  },
  {
    code: 'TAG-1003',
    name: 'Kasturi Filigree Bangles',
    netWeight: '24.000',
    totalAmount: '274392.00',
    status: 'Reserved',
  },
];

@Component({
  selector: 'app-ui-kit-page',
  standalone: true,
  imports: [
    JsonPipe,
    ReactiveFormsModule,
    TranslatePipe,
    UiAlertComponent,
    UiAutocompleteComponent,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiCheckboxComponent,
    UiDataTableComponent,
    UiDateInputComponent,
    UiDialogComponent,
    UiEmptyStateComponent,
    UiFieldComponent,
    UiInputDirective,
    UiMoneyInputComponent,
    UiPageHeaderComponent,
    UiSkeletonComponent,
    UiSwitchComponent,
    UiTabsComponent,
    UiTagScanInputComponent,
    UiWeightInputComponent,
  ],
  templateUrl: './ui-kit.page.html',
  styleUrl: './ui-kit.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiKitPage {
  private readonly fb = inject(FormBuilder);
  private readonly toastService = inject(ToastService);
  private readonly confirmService = inject(ConfirmService);

  readonly activeTab = signal<string>('inputs');
  readonly dialogOpen = signal<boolean>(false);
  readonly lastConfirmResult = signal<string>('');
  readonly tableState = signal<UiDataTableState>('ready');

  readonly tabs: readonly UiTabItem[] = [
    { id: 'inputs', label: translate('uiKit.tabInputs'), badge: '10' },
    { id: 'feedback', label: translate('uiKit.tabFeedback'), badge: '7' },
    { id: 'table', label: translate('uiKit.tabTable'), badge: '3' },
  ];

  readonly partyOptions: readonly UiAutocompleteOption[] = [
    { value: 'cust-aarav', label: 'Aarav Mehta', meta: 'MH · Customer' },
    { value: 'cust-priya', label: 'Priya Nair', meta: 'KA · Customer' },
    { value: 'kar-ramesh', label: 'Ramesh Sonar', meta: 'Karigar' },
    { value: 'sup-kaveri', label: 'Kaveri Bullion', meta: 'Supplier' },
  ];

  readonly demoForm = this.fb.nonNullable.group({
    partyId: ['cust-aarav', [Validators.required]],
    purity: ['91.600', [Validators.required]],
    billDate: ['2026-12-26', [Validators.required]],
    makingAmount: ['9600.00', [Validators.required]],
    grossWeight: ['12.500', [Validators.required]],
    stoneCarats: ['2.500'],
    hallmarkRequired: [true],
    applyRoundOff: [true],
  });

  readonly formSnapshot = toSignal(this.demoForm.valueChanges, {
    initialValue: this.demoForm.getRawValue(),
  });

  readonly sampleRows = SAMPLE_ROWS;

  readonly sampleColumns: readonly ColDef<UiKitSampleRow>[] = [
    { field: 'code', headerName: translate('stock.colTag'), minWidth: 105 },
    { field: 'name', headerName: translate('stock.colItem'), minWidth: 180, flex: 1.6 },
    {
      field: 'netWeight',
      headerName: translate('stock.colNet'),
      minWidth: 100,
      cellClass: 'tabular-nums',
      cellStyle: { textAlign: 'right' },
    },
    {
      field: 'totalAmount',
      headerName: translate('billing.colTotal'),
      minWidth: 115,
      cellClass: 'tabular-nums',
      cellStyle: { textAlign: 'right' },
    },
    { field: 'status', headerName: translate('stock.colStatus'), minWidth: 110 },
  ];

  onTagScanned(tagCode: string): void {
    this.toastService.show(translate('uiKit.tagScanScanned', { tag: tagCode }), 'success');
  }

  resetDemoForm(): void {
    this.demoForm.setValue({
      partyId: 'cust-aarav',
      purity: '91.600',
      billDate: '2026-12-26',
      makingAmount: '9600.00',
      grossWeight: '12.500',
      stoneCarats: '2.500',
      hallmarkRequired: true,
      applyRoundOff: true,
    });
  }

  showSampleToast(): void {
    this.toastService.show(translate('uiKit.toastDemoMessage'), 'accent');
  }

  async openSampleConfirm(): Promise<void> {
    const accepted = await this.confirmService.confirm({
      title: translate('uiKit.confirmTitle'),
      message: translate('uiKit.confirmMessage'),
      confirmLabel: translate('uiKit.confirmLabel'),
      cancelLabel: translate('ui.cancel'),
      tone: 'danger',
    });

    const outcome = accepted ? translate('uiKit.confirmAccepted') : translate('uiKit.confirmCancelled');
    this.lastConfirmResult.set(outcome);
    this.toastService.show(outcome, accepted ? 'danger' : 'neutral');
  }

  onTableStateChange(event: Event): void {
    const select = event.target as HTMLSelectElement;
    this.tableState.set(select.value as UiDataTableState);
  }
}
