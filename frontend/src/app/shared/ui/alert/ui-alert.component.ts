import { ChangeDetectionStrategy, Component, input } from '@angular/core';

export type UiAlertTone = 'danger' | 'accent' | 'success' | 'neutral';

@Component({
  selector: 'app-ui-alert',
  standalone: true,
  template: `
    <div
      class="ui-alert"
      [class.is-danger]="tone() === 'danger'"
      [class.is-accent]="tone() === 'accent'"
      [class.is-success]="tone() === 'success'"
      [attr.role]="tone() === 'danger' ? 'alert' : 'status'"
    >
      <div class="ui-alert__content">
        @if (title(); as heading) {
          <p class="ui-alert__title">{{ heading }}</p>
        }
        <div class="ui-alert__body">
          <ng-content />
        </div>
      </div>
      <div class="ui-alert__actions">
        <ng-content select="[actions]" />
      </div>
    </div>
  `,
  styles: `
    .ui-alert {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-3);
      padding: var(--space-3) var(--space-4);
      border-radius: var(--radius-sm);
      border: 1px solid var(--border);
      background: var(--surface-elevated);
      color: var(--text);
      font-size: 0.875rem;
    }
    .ui-alert.is-danger {
      border-color: var(--danger);
      background: var(--danger-soft);
      color: var(--danger);
    }
    .ui-alert.is-accent {
      border-color: var(--accent);
      background: var(--accent-soft);
      color: var(--text);
    }
    .ui-alert.is-success {
      border-color: var(--success);
      background: var(--success-soft);
      color: var(--success);
    }
    .ui-alert__content {
      display: flex;
      flex-direction: column;
      gap: 2px;
      flex: 1 1 240px;
    }
    .ui-alert__title {
      margin: 0;
      font-weight: 700;
    }
    .ui-alert__actions {
      display: flex;
      gap: var(--space-2);
    }
    .ui-alert__actions:empty {
      display: none;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiAlertComponent {
  readonly tone = input<UiAlertTone>('neutral');
  readonly title = input<string>('');
}
