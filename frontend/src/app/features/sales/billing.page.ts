import {
  afterNextRender,
  ChangeDetectionStrategy,
  Component,
  computed,
  DestroyRef,
  ElementRef,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';

import { translate } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { PrototypeSessionStore } from '../../core/prototype/prototype-session.store';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiEmptyStateComponent } from '../../shared/ui/empty-state/ui-empty-state.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { UiSkeletonComponent } from '../../shared/ui/skeleton/ui-skeleton.component';
import { UiTagScanInputComponent } from '../../shared/ui/tag-scan-input/ui-tag-scan-input.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import {
  BillingCustomer,
  BillPreviewSnapshot,
  PaymentMode,
  PaymentPreset,
} from './data/billing-prototype.model';
import { BillingPrototypeService } from './data/billing-prototype.service';

export type BillingViewState = 'ready' | 'loading' | 'error' | 'no-permission';

@Component({
  selector: 'app-billing-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    TranslatePipe,
    UiAlertComponent,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiDialogComponent,
    UiEmptyStateComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
    UiSkeletonComponent,
    UiTagScanInputComponent,
  ],
  templateUrl: './billing.page.html',
  styleUrl: './billing.page.scss',
  host: {
    '(window:keydown)': 'onWindowKeydown($event)',
  },
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class BillingPage {
  private readonly fb = inject(FormBuilder);
  private readonly route = inject(ActivatedRoute);
  private readonly destroyRef = inject(DestroyRef);
  private readonly billingService = inject(BillingPrototypeService);
  private readonly toastService = inject(ToastService);
  readonly sessionStore = inject(PrototypeSessionStore);

  private readonly scanInput = viewChild(UiTagScanInputComponent);
  private readonly paymentAmountEl = viewChild<ElementRef<HTMLInputElement>>('paymentAmountInput');

  readonly customers = this.billingService.customers;
  readonly sampleTags = this.billingService.sampleTags;

  readonly selectedCustomerId = signal<string>(this.customers[0].id);
  readonly scannedCodes = signal<readonly string[]>(['TAG-1001']);
  readonly oldGoldApplied = signal<boolean>(false);
  readonly paymentPreset = signal<PaymentPreset>('full_upi');
  readonly viewState = signal<BillingViewState>('ready');
  readonly scanError = signal<string>('');
  readonly customerModalOpen = signal<boolean>(false);
  readonly oldGoldModalOpen = signal<boolean>(false);

  readonly paymentForm = this.fb.nonNullable.group({
    mode: ['upi' as PaymentMode],
    preset: ['full_upi' as PaymentPreset],
    reference: [''],
  });

  readonly activeCustomer = computed<BillingCustomer>(
    () =>
      this.customers.find((customer) => customer.id === this.selectedCustomerId()) ??
      this.customers[0],
  );

  readonly preview = computed<BillPreviewSnapshot>(() =>
    this.billingService.getPreview(
      this.scannedCodes(),
      this.activeCustomer().taxMode,
      this.oldGoldApplied(),
      this.paymentPreset(),
    ),
  );

  readonly effectiveState = computed<BillingViewState>(() => {
    if (!this.sessionStore.hasPermission('sales.invoice.create')) {
      return 'no-permission';
    }
    return this.viewState();
  });

  readonly billingBlockedByRate = computed<boolean>(() => !this.sessionStore.ratesConfigured());

  constructor() {
    afterNextRender(() => {
      this.focusScanBox();
    });

    this.route.queryParamMap.pipe(takeUntilDestroyed(this.destroyRef)).subscribe((params) => {
      const scanCode = params.get('scan');
      if (scanCode) {
        this.scanTag(scanCode, false);
      }
    });
  }

  focusScanBox(): void {
    this.scanInput()?.focusInput();
  }

  onViewStateChange(event: Event): void {
    const select = event.target as HTMLSelectElement;
    this.viewState.set(select.value as BillingViewState);
  }

  toggleRatesConfigured(): void {
    this.sessionStore.setRatesConfigured(!this.sessionStore.ratesConfigured());
  }

  scanTag(rawCode: string, notifyAdded = true): void {
    this.scanError.set('');

    if (this.billingBlockedByRate()) {
      this.scanError.set(translate('billing.rateMissingTitle'));
      return;
    }

    const code = rawCode.trim().toUpperCase();
    if (code === '') {
      return;
    }

    const matched = this.billingService.findTag(code);
    if (!matched) {
      this.scanError.set(translate('billing.scanUnknown', { tag: code }));
      return;
    }

    if (this.scannedCodes().includes(matched.tagCode)) {
      this.scanError.set(translate('billing.scanDuplicate', { tag: matched.tagCode }));
      return;
    }

    this.scannedCodes.update((codes) => [...codes, matched.tagCode]);
    if (notifyAdded) {
      this.toastService.show(translate('billing.scanAdded', { tag: matched.tagCode }), 'success');
    }
  }

  removeLine(tagCode: string): void {
    this.scannedCodes.update((codes) => codes.filter((code) => code !== tagCode));
    this.scanError.set('');
    this.focusScanBox();
  }

  newBill(): void {
    this.scannedCodes.set([]);
    this.oldGoldApplied.set(false);
    this.paymentPreset.set('full_upi');
    this.paymentForm.setValue({
      mode: 'upi',
      preset: 'full_upi',
      reference: '',
    });
    this.scanError.set('');
    this.customerModalOpen.set(false);
    this.oldGoldModalOpen.set(false);
    this.toastService.show(translate('billing.newBillReset'), 'neutral');
    queueMicrotask(() => this.focusScanBox());
  }

  openCustomerModal(): void {
    this.customerModalOpen.set(true);
  }

  closeCustomerModal(): void {
    this.customerModalOpen.set(false);
    queueMicrotask(() => this.focusScanBox());
  }

  selectCustomer(customerId: string): void {
    this.selectedCustomerId.set(customerId);
    this.closeCustomerModal();
  }

  openOldGoldModal(): void {
    this.oldGoldModalOpen.set(true);
  }

  closeOldGoldModal(): void {
    this.oldGoldModalOpen.set(false);
    queueMicrotask(() => this.focusScanBox());
  }

  applyOldGold(): void {
    this.oldGoldApplied.set(true);
    this.closeOldGoldModal();
  }

  removeOldGold(): void {
    this.oldGoldApplied.set(false);
    this.closeOldGoldModal();
  }

  onPresetChange(event: Event): void {
    const select = event.target as HTMLSelectElement;
    const preset = select.value as PaymentPreset;
    this.paymentPreset.set(preset);

    if (preset === 'cash_compliance_demo' || preset === 'split_cash_upi') {
      this.paymentForm.controls.mode.setValue('cash');
    } else {
      this.paymentForm.controls.mode.setValue('upi');
    }
  }

  focusPaymentAmount(): void {
    this.paymentAmountEl()?.nativeElement.focus();
  }

  saveBill(): void {
    if (this.billingBlockedByRate()) {
      this.toastService.show(translate('billing.rateMissingTitle'), 'danger');
      return;
    }

    if (this.preview().lines.length === 0) {
      this.toastService.show(translate('billing.saveEmptyError'), 'danger');
      this.focusScanBox();
      return;
    }

    if (this.preview().cashLimitExceeded) {
      this.toastService.show(translate('billing.cashLimitWarning'), 'danger');
      return;
    }

    this.toastService.show(
      translate('billing.saveSuccess', {
        total: `${translate('shell.currencySymbol')}${this.preview().netPayable}`,
      }),
      'success',
    );
  }

  retryLoad(): void {
    this.viewState.set('ready');
    queueMicrotask(() => this.focusScanBox());
  }

  onWindowKeydown(event: KeyboardEvent): void {
    if (this.effectiveState() !== 'ready') {
      return;
    }

    switch (event.key) {
      case 'F2':
        event.preventDefault();
        this.newBill();
        break;
      case 'F4':
        event.preventDefault();
        this.openCustomerModal();
        break;
      case 'F6':
        event.preventDefault();
        this.openOldGoldModal();
        break;
      case 'F8':
        event.preventDefault();
        this.focusPaymentAmount();
        break;
      case 'F9':
        event.preventDefault();
        this.saveBill();
        break;
      case 'Escape':
        if (!this.customerModalOpen() && !this.oldGoldModalOpen()) {
          event.preventDefault();
          this.scanError.set('');
          this.scanInput()?.clearAndFocus();
        }
        break;
      default:
        break;
    }
  }
}
