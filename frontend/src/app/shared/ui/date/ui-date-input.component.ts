import { ChangeDetectionStrategy, Component, computed, forwardRef, input, signal } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

import { UiInputDirective } from '../field/ui-input.directive';

@Component({
  selector: 'app-ui-date-input',
  standalone: true,
  imports: [UiInputDirective],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => UiDateInputComponent),
      multi: true,
    },
  ],
  template: `
    <input
      appUiInput
      type="date"
      class="tabular-nums"
      [id]="inputId() || null"
      [value]="value()"
      [min]="min() || null"
      [max]="max() || null"
      [readonly]="readonly()"
      [disabled]="isDisabled()"
      [attr.aria-invalid]="invalid()"
      [attr.data-testid]="testId() || null"
      (input)="onInput($event)"
      (blur)="onTouched()"
    />
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiDateInputComponent implements ControlValueAccessor {
  readonly inputId = input<string>('');
  readonly min = input<string>('');
  readonly max = input<string>('');
  readonly invalid = input<boolean>(false);
  readonly readonly = input<boolean>(false);
  readonly disabled = input<boolean>(false);
  readonly testId = input<string>('');

  readonly value = signal<string>('');
  private readonly cvaDisabled = signal<boolean>(false);
  readonly isDisabled = computed<boolean>(() => this.disabled() || this.cvaDisabled());

  private onChange: (value: string) => void = () => undefined;
  onTouched: () => void = () => undefined;

  writeValue(value: string | null): void {
    this.value.set(value ?? '');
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
    const next = (event.target as HTMLInputElement).value;
    this.value.set(next);
    this.onChange(next);
  }
}
