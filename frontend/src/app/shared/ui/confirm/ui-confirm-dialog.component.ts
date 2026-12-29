import { ChangeDetectionStrategy, Component, inject } from '@angular/core';

import { TranslatePipe } from '../../../core/i18n/translate.pipe';
import { UiButtonDirective } from '../button/ui-button.directive';
import { UiDialogComponent } from '../dialog/ui-dialog.component';
import { ConfirmService } from './confirm.service';

@Component({
  selector: 'app-ui-confirm-dialog',
  standalone: true,
  imports: [TranslatePipe, UiButtonDirective, UiDialogComponent],
  template: `
    @if (confirmService.pending(); as req) {
      <app-ui-dialog
        [open]="true"
        [title]="req.options.title"
        (closed)="confirmService.cancel()"
      >
        <p class="ui-confirm__msg" data-testid="confirm-dialog-message">{{ req.options.message }}</p>

        <div footer class="ui-confirm__actions">
          <button
            type="button"
            appUiButton
            variant="secondary"
            size="sm"
            data-testid="confirm-dialog-cancel"
            (click)="confirmService.cancel()"
          >
            {{ req.options.cancelLabel ?? ('ui.cancel' | t) }}
          </button>
          <button
            type="button"
            appUiButton
            [variant]="req.options.tone === 'danger' ? 'danger' : 'primary'"
            size="sm"
            data-testid="confirm-dialog-accept"
            (click)="confirmService.accept()"
          >
            {{ req.options.confirmLabel ?? ('ui.confirm' | t) }}
          </button>
        </div>
      </app-ui-dialog>
    }
  `,
  styles: `
    .ui-confirm__msg {
      margin: 0;
      font-size: 0.9375rem;
      color: var(--text);
    }
    .ui-confirm__actions {
      display: flex;
      gap: var(--space-2);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiConfirmDialogComponent {
  readonly confirmService = inject(ConfirmService);
}
