import { A11yModule } from '@angular/cdk/a11y';
import { ChangeDetectionStrategy, Component, effect, input, output } from '@angular/core';

import { TranslatePipe } from '../../../core/i18n/translate.pipe';
import { UiButtonDirective } from '../button/ui-button.directive';

@Component({
  selector: 'app-ui-dialog',
  standalone: true,
  imports: [A11yModule, TranslatePipe, UiButtonDirective],
  template: `
    @if (open()) {
      <div class="ui-dialog-backdrop">
        <button
          type="button"
          class="ui-dialog-scrim"
          tabindex="-1"
          [attr.aria-label]="'states.closeDialog' | t"
          (click)="closed.emit()"
        ></button>
        <section
          class="ui-dialog"
          [class.is-wide]="wide()"
          role="dialog"
          aria-modal="true"
          [attr.aria-labelledby]="titleId"
          cdkTrapFocus
          [cdkTrapFocusAutoCapture]="true"
        >
          <header class="ui-dialog__header">
            <h2 [id]="titleId" class="ui-dialog__title">{{ title() }}</h2>
            <button
              type="button"
              appUiButton
              variant="ghost"
              size="sm"
              [attr.aria-label]="'states.closeDialog' | t"
              (click)="closed.emit()"
            >
              ×
            </button>
          </header>
          <div class="ui-dialog__body">
            <ng-content />
          </div>
          <footer class="ui-dialog__footer">
            <ng-content select="[footer]" />
          </footer>
        </section>
      </div>
    }
  `,
  styles: `
    .ui-dialog-backdrop {
      position: fixed;
      inset: 0;
      z-index: 50;
      display: grid;
      place-items: center;
      padding: var(--space-4);
    }
    .ui-dialog-scrim {
      position: fixed;
      inset: 0;
      border: 0;
      padding: 0;
      background: var(--backdrop);
      cursor: default;
    }
    .ui-dialog {
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 520px;
      max-height: calc(100vh - var(--space-8));
      overflow-y: auto;
      padding: var(--space-6);
      border-radius: var(--radius);
      background: var(--surface);
      border: 1px solid var(--border-subtle);
      box-shadow: var(--shadow-raised);
    }
    .ui-dialog.is-wide {
      max-width: 820px;
    }
    .ui-dialog__header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-3);
      margin-bottom: var(--space-4);
    }
    .ui-dialog__title {
      margin: 0;
      font-size: 1.125rem;
      font-weight: 700;
    }
    .ui-dialog__body {
      display: flex;
      flex-direction: column;
      gap: var(--space-4);
    }
    .ui-dialog__footer {
      margin-top: var(--space-5);
      display: flex;
      flex-wrap: wrap;
      justify-content: flex-end;
      gap: var(--space-2);
    }
    .ui-dialog__footer:empty {
      display: none;
    }
  `,
  host: {
    '(document:keydown.escape)': 'onEscape($event)',
  },
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiDialogComponent {
  private static nextDialogId = 1;
  readonly titleId = `ui-dialog-title-${UiDialogComponent.nextDialogId++}`;

  readonly open = input.required<boolean>();
  readonly title = input.required<string>();
  readonly wide = input<boolean>(false);
  readonly closed = output<void>();

  private previousActive: HTMLElement | null = null;

  constructor() {
    effect(() => {
      if (this.open()) {
        if (document.activeElement instanceof HTMLElement) {
          this.previousActive = document.activeElement;
        }
      } else if (this.previousActive) {
        const target = this.previousActive;
        this.previousActive = null;
        queueMicrotask(() => target.focus());
      }
    });
  }

  onEscape(event: Event): void {
    if (!this.open()) {
      return;
    }
    event.preventDefault();
    event.stopPropagation();
    this.closed.emit();
  }
}
