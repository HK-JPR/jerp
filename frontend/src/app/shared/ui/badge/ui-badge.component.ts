import { ChangeDetectionStrategy, Component, input } from '@angular/core';

export type UiBadgeTone = 'neutral' | 'accent' | 'success' | 'danger';

@Component({
  selector: 'app-ui-badge',
  standalone: true,
  template: `<ng-content />`,
  styles: `
    :host {
      display: inline-flex;
      align-items: center;
      gap: var(--space-1);
      padding: 2px var(--space-2);
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 600;
      line-height: 1.4;
      border: 1px solid var(--border-subtle);
      background: var(--surface-elevated);
      color: var(--text-muted);
      white-space: nowrap;
    }
    :host(.is-accent) {
      background: var(--accent-soft);
      border-color: var(--accent);
      color: var(--accent);
    }
    :host(.is-success) {
      background: var(--success-soft);
      border-color: var(--success);
      color: var(--success);
    }
    :host(.is-danger) {
      background: var(--danger-soft);
      border-color: var(--danger);
      color: var(--danger);
    }
  `,
  host: {
    '[class.is-accent]': "tone() === 'accent'",
    '[class.is-success]': "tone() === 'success'",
    '[class.is-danger]': "tone() === 'danger'",
  },
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiBadgeComponent {
  readonly tone = input<UiBadgeTone>('neutral');
}
