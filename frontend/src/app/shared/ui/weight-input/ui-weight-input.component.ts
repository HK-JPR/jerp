import { ChangeDetectionStrategy, Component, computed, forwardRef, input, signal } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

import { UiInputDirective } from '../field/ui-input.directive';
import { normalizeDecimalString } from '../utils/decimal-string';

@Component({
  selector: 'app-ui-weight-input',
  standalone: true,
  imports: [UiInputDirective],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => UiWeightInputComponent),
      multi: true,
    },
  ],
  template: `
    <div class="ui-weight">
      <input
        appUiInput
        type="text"
        inputmode="decimal"
        class="ui-weight__input tabular-nums"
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
      <span class="ui-weight__unit" aria-hidden="true">{{ unit() }}</span>
    </div>
  `,
  styles: `
    .ui-weight {
      position: relative;
      display: flex;
      align-items: center;
    }
    .ui-weight__input {
      padding-right: var(--space-10);
      text-align: right;
    }
    .ui-weight__unit {
      position: absolute;
      right: var(--space-3);
      font-size: 0.8125rem;
      font-weight: 600;
      color: var(--text-muted);
      pointer-events: none;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiWeightInputComponent implements ControlValueAccessor {
  readonly inputId = input<string>('');
  readonly unit = input<'g' | 'ct'>('g');
  readonly decimals = input<number>(3);
  readonly placeholder = input<string>('0.000');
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
