import { ChangeDetectionStrategy, Component, computed, forwardRef, input, signal } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

import { UiInputDirective } from '../field/ui-input.directive';
import { normalizeDecimalString } from '../utils/decimal-string';

@Component({
  selector: 'app-ui-money-input',
  standalone: true,
  imports: [UiInputDirective],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => UiMoneyInputComponent),
      multi: true,
    },
  ],
  template: `
    <div class="ui-affix">
      <span class="ui-affix__prefix" aria-hidden="true">{{ currencySymbol() }}</span>
      <input
        appUiInput
        type="text"
        inputmode="decimal"
        class="ui-affix__input tabular-nums"
        [id]="inputId() || null"
        [value]="value()"
        [placeholder]="placeholder()"
        [readonly]="readonly()"
        [disabled]="isDisabled()"
        [attr.aria-invalid]="invalid()"
        [attr.data-testid]="testId() || null"
        (input)="onInput($event)"
        (blur)="onBlur()"
      />
    </div>
  `,
  styles: `
    .ui-affix {
      position: relative;
      display: flex;
      align-items: center;
    }
    .ui-affix__prefix {
      position: absolute;
      left: var(--space-3);
      font-size: 0.875rem;
      font-weight: 600;
      color: var(--text-muted);
      pointer-events: none;
    }
    .ui-affix__input {
      padding-left: var(--space-8);
      text-align: right;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiMoneyInputComponent implements ControlValueAccessor {
  readonly inputId = input<string>('');
  readonly currencySymbol = input<string>('₹');
  readonly decimals = input<number>(2);
  readonly placeholder = input<string>('0.00');
  readonly invalid = input<boolean>(false);
  readonly readonly = input<boolean>(false);
  readonly disabled = input<boolean>(false);
  readonly testId = input<string>('');

  readonly value = signal<string>('');
  private readonly cvaDisabled = signal<boolean>(false);
  readonly isDisabled = computed<boolean>(() => this.disabled() || this.cvaDisabled());

  private onChange: (value: string) => void = () => undefined;
  private onTouched: () => void = () => undefined;

  writeValue(value: string | null): void {
    this.value.set(value === null || value === '' ? '' : normalizeDecimalString(value, this.decimals()));
  }

  registerOnChange(fn: (value: string) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  setDisabledState(isDisabled: boolean): void {
    this.cvaDisabled.set(isDisabled);
  }

  onInput(event: Event): void {
    const raw = (event.target as HTMLInputElement).value;
    this.value.set(raw);
    this.onChange(raw.trim());
  }

  onBlur(): void {
    const normalized = normalizeDecimalString(this.value(), this.decimals());
    this.value.set(normalized);
    this.onChange(normalized);
    this.onTouched();
  }
}
