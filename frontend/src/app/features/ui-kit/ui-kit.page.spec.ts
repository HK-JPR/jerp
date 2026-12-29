import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { UiKitPage } from './ui-kit.page';

describe('UiKitPage', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [UiKitPage],
      providers: [provideExperimentalZonelessChangeDetection()],
    }).compileComponents();
  });

  it('renders inputs tab with string-formatted Reactive Form payload and switches tabs', async () => {
    const fixture = TestBed.createComponent(UiKitPage);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    const payload = element.querySelector('[data-testid="uikit-form-payload"]')?.textContent ?? '';
    expect(payload).toContain('"makingAmount": "9600.00"');
    expect(payload).toContain('"grossWeight": "12.500"');

    (element.querySelector('[data-testid="tab-feedback"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(element.querySelector('[data-testid="uikit-confirm-btn"]')).not.toBeNull();

    (element.querySelector('[data-testid="tab-table"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(element.querySelector('[data-testid="uikit-table-state"]')).not.toBeNull();
  });
});
