export type TagStatus = 'in_stock' | 'reserved' | 'sold' | 'in_transit';

export type TagCategory = 'Necklace' | 'Ring' | 'Bangle' | 'Earrings' | 'Chain';

export interface TagListRow {
  readonly tagCode: string;
  readonly itemName: string;
  readonly category: TagCategory;
  readonly purity: string;
  readonly purityLabel: string;
  readonly grossWeight: string;
  readonly stoneCarats: string;
  readonly netWeight: string;
  readonly fineWeight: string;
  readonly huid: string;
  readonly scopeId: string;
  readonly scopeLabel: string;
  readonly status: TagStatus;
  readonly costValue?: string;
}
