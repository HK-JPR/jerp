import { ChangeDetectionStrategy, Component, computed, forwardRef, input, model, signal } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

@Component({
  selector: 'app-ui-checkbox',
  standalone: true,
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => UiCheckboxComponent),
      multi: true,
    },
  ],
  template: `
    <label class="ui-checkbox" [class.is-disabled]="isDisabled()">
      <input
        type="checkbox"
        class="ui-checkbox__native"
        [checked]="checked()"
        [indeterminate]="indeterminate()"
        [disabled]="isDisabled()"
        [attr.aria-label]="ariaLabel() || null"
        [attr.data-testid]="testId() || null"
        (change)="onNativeChange($event)"
        (blur)="onTouched()"
      />
      <span class="ui-checkbox__body">
        <span class="ui-checkbox__label">{{ label() }}</span>
        @if (hint(); as hintText) {
          <span class="ui-checkbox__hint">{{ hintText }}</span>
        }
      </span>
    </label>
  `,
  styles: `
    .ui-checkbox {
      display: inline-flex;
      align-items: center;
      gap: var(--space-2);
      min-height: var(--touch-target);
      cursor: pointer;
      user-select: none;
    }
    .ui-checkbox.is-disabled {
      opacity: 0.6;
      cursor: not-allowed;
    }
    .ui-checkbox__native {
      width: 18px;
      height: 18px;
      margin: 0;
      accent-color: var(--accent);
      cursor: inherit;
    }
    .ui-checkbox__body {
      display: flex;
      flex-direction: column;
    }
    .ui-checkbox__label {
      font-size: 0.875rem;
      color: var(--text);
    }
    .ui-checkbox__hint {
      font-size: 0.75rem;
      color: var(--text-muted);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiCheckboxComponent implements ControlValueAccessor {
  readonly label = input.required<string>();
  readonly ariaLabel = input<string>('');
  readonly hint = input<string>('');
  readonly indeterminate = input<boolean>(false);
  readonly disabled = input<boolean>(false);
  readonly testId = input<string>('');

  readonly checked = model<boolean>(false);

  private readonly cvaDisabled = signal<boolean>(false);
  readonly isDisabled = computed<boolean>(() => this.disabled() || this.cvaDisabled());

  private onChange: (value: boolean) => void = () => undefined;
  onTouched: () => void = () => undefined;

  writeValue(value: boolean | null): void {
    this.checked.set(Boolean(value));
  }

  registerOnChange(fn: (value: boolean) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  setDisabledState(isDisabled: boolean): void {
    this.cvaDisabled.set(isDisabled);
  }

  onNativeChange(event: Event): void {
    if (this.isDisabled()) {
      return;
    }
    const next = (event.target as HTMLInputElement).checked;
    this.checked.set(next);
    this.onChange(next);
    this.onTouched();
  }
}
