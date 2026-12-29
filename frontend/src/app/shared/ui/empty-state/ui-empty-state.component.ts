import { ChangeDetectionStrategy, Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-empty-state',
  standalone: true,
  template: `
    <div class="ui-empty">
      <p class="ui-empty__title">{{ title() }}</p>
      @if (description(); as body) {
        <p class="ui-empty__body">{{ body }}</p>
      }
      <div class="ui-empty__actions">
        <ng-content select="[actions]" />
      </div>
    </div>
  `,
  styles: `
    .ui-empty {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding: var(--space-8) var(--space-4);
      border: 1px dashed var(--border);
      border-radius: var(--radius);
      background: var(--surface-elevated);
      gap: var(--space-2);
    }
    .ui-empty__title {
      margin: 0;
      font-size: 1rem;
      font-weight: 700;
      color: var(--text);
    }
    .ui-empty__body {
      margin: 0;
      max-width: 440px;
      font-size: 0.875rem;
      color: var(--text-muted);
    }
    .ui-empty__actions {
      margin-top: var(--space-2);
      display: flex;
      flex-wrap: wrap;
      gap: var(--space-2);
    }
    .ui-empty__actions:empty {
      display: none;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiEmptyStateComponent {
  readonly title = input.required<string>();
  readonly description = input<string>('');
}
