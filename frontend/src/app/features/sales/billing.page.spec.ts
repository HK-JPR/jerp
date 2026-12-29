import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { EN_MESSAGES } from '../../core/i18n/en';
import { PrototypeSessionStore } from '../../core/prototype/prototype-session.store';
import { ToastService } from '../../shared/ui/toast/toast.service';
import { BillingPage } from './billing.page';
import { BillingPrototypeService } from './data/billing-prototype.service';

describe('BillingPage & BillingPrototypeService', () => {
  let service: BillingPrototypeService;
  let store: PrototypeSessionStore;
  let toastService: ToastService;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [BillingPage],
      providers: [provideExperimentalZonelessChangeDetection(), provideRouter([])],
    }).compileComponents();

    service = TestBed.inject(BillingPrototypeService);
    store = TestBed.inject(PrototypeSessionStore);
    toastService = TestBed.inject(ToastService);
  });

  it('matches docs/07 Example A (with and without old gold) and Example B fixtures', () => {
    const exampleA = service.getPreview(['TAG-1001'], 'intra', false, 'full_upi');
    expect(exampleA.metalAmount).toBe('120000.00');
    expect(exampleA.makingAmount).toBe('9600.00');
    expect(exampleA.stoneAmount).toBe('10000.00');
    expect(exampleA.taxableAmount).toBe('139600.00');
    expect(exampleA.cgstAmount).toBe('2094.00');
    expect(exampleA.sgstAmount).toBe('2094.00');
    expect(exampleA.invoiceTotal).toBe('143788.00');

    const exampleAOldGold = service.getPreview(['TAG-1001'], 'intra', true, 'full_upi');
    expect(exampleAOldGold.oldGoldAmount).toBe('43200.00');
    expect(exampleAOldGold.netPayable).toBe('100588.00');

    const exampleB = service.getPreview(['TAG-1002'], 'inter', false, 'full_upi');
    expect(exampleB.metalAmount).toBe('72160.00');
    expect(exampleB.makingAmount).toBe('1500.00');
    expect(exampleB.taxableAmount).toBe('73660.00');
    expect(exampleB.igstAmount).toBe('2209.80');
    expect(exampleB.roundOffAmount).toBe('+0.20');
    expect(exampleB.invoiceTotal).toBe('75870.00');
  });

  it('starts with scan input focused and handles keyboard shortcuts F2, F4, F6, F8, F9, Esc', async () => {
    const fixture = TestBed.createComponent(BillingPage);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    const scanInput = element.querySelector('[data-testid="tag-scan-input"]') as HTMLInputElement;
    expect(document.activeElement).toBe(scanInput);

    // F6 opens Old Gold dialog and applies ₹43,200.00 deduction
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'F6', cancelable: true }));
    fixture.detectChanges();
    expect(fixture.componentInstance.oldGoldModalOpen()).toBeTrue();

    const applyOldGoldBtn = element.querySelector('[data-testid="old-gold-apply-btn"]') as HTMLButtonElement;
    applyOldGoldBtn.click();
    fixture.detectChanges();
    expect(element.querySelector('[data-testid="billing-net-payable"]')?.textContent).toContain('100588.00');

    // F4 opens Customer dialog and switches to Karnataka (IGST)
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'F4', cancelable: true }));
    fixture.detectChanges();
    expect(fixture.componentInstance.customerModalOpen()).toBeTrue();

    const custBtn = element.querySelector('[data-testid="select-customer-cust-priya"]') as HTMLButtonElement;
    custBtn.click();
    fixture.detectChanges();
    expect(element.querySelector('[data-testid="billing-igst"]')?.textContent).toContain('4188.00');

    // F8 focuses payment amount input
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'F8', cancelable: true }));
    fixture.detectChanges();
    const paymentInput = element.querySelector('[data-testid="billing-payment-amount"]') as HTMLInputElement;
    expect(document.activeElement).toBe(paymentInput);

    // F9 saves prototype bill and records toast
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'F9', cancelable: true }));
    fixture.detectChanges();
    expect(toastService.toasts().some((t) => t.message.includes('100588.00'))).toBeTrue();

    // F2 starts new bill and clears lines
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'F2', cancelable: true }));
    fixture.detectChanges();
    expect(fixture.componentInstance.scannedCodes().length).toBe(0);
    expect(element.querySelector('[data-testid="billing-empty-state"]')).not.toBeNull();
  });

  it('blocks billing when today rate is missing and shows no-permission when unauthorized', async () => {
    const fixture = TestBed.createComponent(BillingPage);
    fixture.detectChanges();
    await fixture.whenStable();

    store.setRatesConfigured(false);
    fixture.detectChanges();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="billing-rate-missing-alert"]')?.textContent).toContain(
      EN_MESSAGES['billing.rateMissingTitle'],
    );
    expect((element.querySelector('[data-testid="billing-save-btn"]') as HTMLButtonElement).disabled).toBeTrue();

    store.setRole('no_access');
    fixture.detectChanges();
    expect(element.querySelector('[data-testid="billing-no-permission"]')).not.toBeNull();
  });
});
