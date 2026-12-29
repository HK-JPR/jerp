import { Injectable } from '@angular/core';

import {
  BILL_COMBO_FIXTURES,
  OLD_GOLD_FIXTURE_VALUE,
  PROTOTYPE_BILLING_TAGS,
  PROTOTYPE_CUSTOMERS,
} from './billing-fixtures';
import {
  BillingCustomer,
  BillingSampleTag,
  BillPreviewSnapshot,
  PaymentPreset,
  TaxMode,
} from './billing-prototype.model';

@Injectable({ providedIn: 'root' })
export class BillingPrototypeService {
  readonly customers: readonly BillingCustomer[] = PROTOTYPE_CUSTOMERS;
  readonly sampleTags: readonly BillingSampleTag[] = PROTOTYPE_BILLING_TAGS;

  findTag(rawCode: string): BillingSampleTag | null {
    const normalized = rawCode.trim().toUpperCase();
    return this.sampleTags.find((tag) => tag.tagCode === normalized) ?? null;
  }

  getPreview(
    tagCodes: readonly string[],
    taxMode: TaxMode,
    oldGoldApplied: boolean,
    paymentPreset: PaymentPreset,
  ): BillPreviewSnapshot {
    const lines = tagCodes
      .map((code) => this.findTag(code))
      .filter((tag): tag is BillingSampleTag => tag !== null);

    const sortedKey = [...new Set(lines.map((line) => line.tagCode))].sort().join(',');
    const combo = BILL_COMBO_FIXTURES[sortedKey] ?? BILL_COMBO_FIXTURES[''];

    const hasItems = lines.length > 0;
    const effectiveOldGold = hasItems && oldGoldApplied;
    const netPayable = effectiveOldGold ? combo.payableWithOldGold : combo.invoiceTotal;

    return {
      lines,
      taxMode,
      metalAmount: combo.metalAmount,
      makingAmount: combo.makingAmount,
      stoneAmount: combo.stoneAmount,
      discountAmount: '0.00',
      taxableAmount: combo.taxableAmount,
      cgstAmount: taxMode === 'intra' ? combo.cgstAmount : '0.00',
      sgstAmount: taxMode === 'intra' ? combo.sgstAmount : '0.00',
      igstAmount: taxMode === 'inter' ? combo.igstAmount : '0.00',
      roundOffAmount: combo.roundOffAmount,
      invoiceTotal: combo.invoiceTotal,
      oldGoldApplied: effectiveOldGold,
      oldGoldAmount: effectiveOldGold ? OLD_GOLD_FIXTURE_VALUE : '0.00',
      netPayable,
      paidAmount: hasItems ? netPayable : '0.00',
      balanceDue: '0.00',
      abovePanThreshold: combo.abovePanThreshold,
      cashLimitExceeded: hasItems && paymentPreset === 'cash_compliance_demo',
    };
  }
}
