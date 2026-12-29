import { ChangeDetectionStrategy, Component, computed, forwardRef, input, model, signal } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

import { TranslatePipe } from '../../../core/i18n/translate.pipe';

@Component({
  selector: 'app-ui-switch',
  standalone: true,
  imports: [TranslatePipe],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => UiSwitchComponent),
      multi: true,
    },
  ],
  template: `
    <div class="ui-switch-row" [class.is-disabled]="isDisabled()">
      <button
        type="button"
        role="switch"
        class="ui-switch-btn"
        [class.is-on]="checked()"
        [attr.aria-checked]="checked()"
        [attr.aria-labelledby]="labelId"
        [disabled]="isDisabled()"
        [attr.data-testid]="testId() || null"
        (click)="toggle()"
        (blur)="onTouched()"
      >
        <span class="ui-switch-track">
          <span class="ui-switch-thumb"></span>
        </span>
        <span class="ui-switch-state">{{ (checked() ? 'ui.on' : 'ui.off') | t }}</span>
      </button>
      <div class="ui-switch-copy">
        <span [id]="labelId" class="ui-switch-label">{{ label() }}</span>
        @if (description(); as desc) {
          <span class="ui-switch-desc">{{ desc }}</span>
        }
      </div>
    </div>
  `,
  styles: `
    .ui-switch-row {
      display: inline-flex;
      align-items: center;
      gap: var(--space-3);
      min-height: var(--touch-target);
    }
    .ui-switch-row.is-disabled {
      opacity: 0.6;
    }
    .ui-switch-btn {
      display: inline-flex;
      align-items: center;
      gap: var(--space-2);
      min-height: var(--touch-target);
      padding: 0 var(--space-2);
      border: 0;
      background: transparent;
      color: var(--text);
      font-family: inherit;
      cursor: pointer;
    }
    .ui-switch-btn:disabled {
      cursor: not-allowed;
    }
    .ui-switch-track {
      position: relative;
      width: 44px;
      height: 24px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: var(--surface-subtle);
      transition: background-color 140ms ease, border-color 140ms ease;
    }
    .ui-switch-btn.is-on .ui-switch-track {
      background: var(--accent);
      border-color: var(--accent);
    }
    .ui-switch-thumb {
      position: absolute;
      top: 2px;
      left: 2px;
      width: 18px;
      height: 18px;
      border-radius: 999px;
      background: var(--surface-elevated);
      box-shadow: var(--shadow-raised);
      transition: transform 140ms ease;
    }
    .ui-switch-btn.is-on .ui-switch-thumb {
      transform: translateX(20px);
    }
    .ui-switch-state {
      min-width: 24px;
      font-size: 0.75rem;
      font-weight: 700;
      color: var(--text-muted);
    }
    .ui-switch-btn.is-on .ui-switch-state {
      color: var(--accent);
    }
    .ui-switch-copy {
      display: flex;
      flex-direction: column;
    }
    .ui-switch-label {
      font-size: 0.875rem;
      font-weight: 500;
      color: var(--text);
    }
    .ui-switch-desc {
      font-size: 0.75rem;
      color: var(--text-muted);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiSwitchComponent implements ControlValueAccessor {
  private static nextId = 1;
  readonly labelId = `ui-switch-label-${UiSwitchComponent.nextId++}`;

  readonly label = input.required<string>();
  readonly description = input<string>('');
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

  toggle(): void {
    if (this.isDisabled()) {
      return;
    }
    const next = !this.checked();
    this.checked.set(next);
    this.onChange(next);
    this.onTouched();
  }
}
