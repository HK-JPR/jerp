export type TaxMode = 'intra' | 'inter';
export type PaymentMode = 'upi' | 'card' | 'cash' | 'bank';
export type PaymentPreset = 'full_upi' | 'split_cash_upi' | 'cash_compliance_demo';

export interface BillingCustomer {
  readonly id: string;
  readonly name: string;
  readonly phone: string;
  readonly stateName: string;
  readonly taxMode: TaxMode;
  readonly panMasked: string;
}

export interface BillingSampleTag {
  readonly tagCode: string;
  readonly itemName: string;
  readonly purityLabel: string;
  readonly grossWeight: string;
  readonly stoneCarats: string;
  readonly netWeight: string;
  readonly fineWeight: string;
  readonly huid: string;
  readonly makingAmount: string;
  readonly taxableAmount: string;
  readonly intraTaxTotal: string;
  readonly interTaxTotal: string;
  readonly lineTotal: string;
}

export interface BillPreviewSnapshot {
  readonly lines: readonly BillingSampleTag[];
  readonly taxMode: TaxMode;
  readonly metalAmount: string;
  readonly makingAmount: string;
  readonly stoneAmount: string;
  readonly discountAmount: string;
  readonly taxableAmount: string;
  readonly cgstAmount: string;
  readonly sgstAmount: string;
  readonly igstAmount: string;
  readonly roundOffAmount: string;
  readonly invoiceTotal: string;
  readonly oldGoldApplied: boolean;
  readonly oldGoldAmount: string;
  readonly netPayable: string;
  readonly paidAmount: string;
  readonly balanceDue: string;
  readonly abovePanThreshold: boolean;
  readonly cashLimitExceeded: boolean;
}
