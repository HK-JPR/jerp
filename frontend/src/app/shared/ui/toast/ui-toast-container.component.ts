import { ChangeDetectionStrategy, Component, inject } from '@angular/core';

import { TranslatePipe } from '../../../core/i18n/translate.pipe';
import { UiButtonDirective } from '../button/ui-button.directive';
import { ToastService } from './toast.service';

@Component({
  selector: 'app-ui-toast-container',
  standalone: true,
  imports: [TranslatePipe, UiButtonDirective],
  template: `
    <div class="ui-toast-region" aria-live="polite" aria-atomic="true">
      @for (toast of toastService.toasts(); track toast.id) {
        <div
          class="ui-toast"
          [class.is-success]="toast.tone === 'success'"
          [class.is-danger]="toast.tone === 'danger'"
          [class.is-accent]="toast.tone === 'accent'"
          role="status"
          data-testid="ui-toast"
        >
          <span class="ui-toast__text">{{ toast.message }}</span>
          <button
            type="button"
            appUiButton
            variant="ghost"
            size="sm"
            [attr.aria-label]="'states.closeDialog' | t"
            (click)="toastService.dismiss(toast.id)"
          >
            ×
          </button>
        </div>
      }
    </div>
  `,
  styles: `
    .ui-toast-region {
      position: fixed;
      right: var(--space-4);
      bottom: var(--space-4);
      z-index: 60;
      display: flex;
      flex-direction: column;
      gap: var(--space-2);
      max-width: min(380px, calc(100vw - var(--space-8)));
      pointer-events: none;
    }
    .ui-toast {
      pointer-events: auto;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-3);
      padding: var(--space-2) var(--space-3);
      border-radius: var(--radius);
      border: 1px solid var(--border);
      background: var(--surface-elevated);
      box-shadow: var(--shadow-raised);
      color: var(--text);
      font-size: 0.875rem;
      font-weight: 500;
    }
    .ui-toast.is-success {
      border-color: var(--success);
    }
    .ui-toast.is-danger {
      border-color: var(--danger);
    }
    .ui-toast.is-accent {
      border-color: var(--accent);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiToastContainerComponent {
  readonly toastService = inject(ToastService);
}
