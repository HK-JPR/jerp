import { ChangeDetectionStrategy, Component, provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { FormControl, ReactiveFormsModule } from '@angular/forms';

import { UiMoneyInputComponent } from './ui-money-input.component';
import { UiWeightInputComponent } from '../weight-input/ui-weight-input.component';

@Component({
  selector: 'app-decimal-inputs-host',
  standalone: true,
  imports: [ReactiveFormsModule, UiMoneyInputComponent, UiWeightInputComponent],
  template: `
    <app-ui-money-input [formControl]="moneyControl" testId="money" />
    <app-ui-weight-input [formControl]="weightControl" unit="ct" testId="weight" />
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class DecimalInputsHostComponent {
  readonly moneyControl = new FormControl('143788', { nonNullable: true });
  readonly weightControl = new FormControl('2.5', { nonNullable: true });
}

describe('UiMoneyInputComponent & UiWeightInputComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [DecimalInputsHostComponent],
      providers: [provideExperimentalZonelessChangeDetection()],
    }).compileComponents();
  });

  it('normalizes money and weight controls as strings on init and blur', async () => {
    const fixture = TestBed.createComponent(DecimalInputsHostComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    const moneyInput = element.querySelector('[data-testid="money"]') as HTMLInputElement;
    const weightInput = element.querySelector('[data-testid="weight"]') as HTMLInputElement;

    expect(moneyInput.value).toBe('143788.00');
    expect(weightInput.value).toBe('2.500');

    moneyInput.value = '100588.5';
    moneyInput.dispatchEvent(new Event('input'));
    moneyInput.dispatchEvent(new Event('blur'));
    fixture.detectChanges();

    expect(fixture.componentInstance.moneyControl.value).toBe('100588.50');
    expect(typeof fixture.componentInstance.moneyControl.value).toBe('string');

    weightInput.value = '12.3456';
    weightInput.dispatchEvent(new Event('input'));
    weightInput.dispatchEvent(new Event('blur'));
    fixture.detectChanges();

    expect(fixture.componentInstance.weightControl.value).toBe('12.346');
  });
});
