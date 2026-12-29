import { ChangeDetectionStrategy, Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-field',
  standalone: true,
  template: `
    <div class="ui-field">
      <label class="ui-field__label" [attr.for]="forId() || null">
        {{ label() }}
        @if (required()) {
          <span class="ui-field__required" aria-hidden="true">*</span>
        }
      </label>
      <ng-content />
      @if (error(); as errorMessage) {
        <p class="ui-field__error" role="alert">{{ errorMessage }}</p>
      } @else if (hint() !== '') {
        <p class="ui-field__hint">{{ hint() }}</p>
      }
    </div>
  `,
  styles: `
    .ui-field {
      display: flex;
      flex-direction: column;
      gap: var(--space-1);
    }
    .ui-field__label {
      font-size: 0.8125rem;
      font-weight: 600;
      color: var(--text-muted);
    }
    .ui-field__required {
      color: var(--danger);
    }
    .ui-field__hint {
      margin: 0;
      font-size: 0.75rem;
      color: var(--text-muted);
    }
    .ui-field__error {
      margin: 0;
      font-size: 0.75rem;
      font-weight: 600;
      color: var(--danger);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiFieldComponent {
  readonly label = input.required<string>();
  readonly forId = input<string>('');
  readonly hint = input<string>('');
  readonly error = input<string>('');
  readonly required = input<boolean>(false);
}
