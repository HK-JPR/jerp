import { ChangeDetectionStrategy, Component, input } from '@angular/core';

export type UiCardPadding = 'sm' | 'md' | 'lg';

@Component({
  selector: 'app-ui-card',
  standalone: true,
  template: `<ng-content />`,
  styles: `
    :host {
      display: block;
      background: var(--surface);
      border-radius: var(--radius);
      box-shadow: var(--shadow-raised);
    }
    :host(.is-pad-sm) {
      padding: var(--space-4);
    }
    :host(.is-pad-md) {
      padding: var(--space-6);
    }
    :host(.is-pad-lg) {
      padding: var(--space-8);
    }
    :host(.is-flat) {
      box-shadow: none;
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
    }
  `,
  host: {
    '[class.is-pad-sm]': "padding() === 'sm'",
    '[class.is-pad-md]': "padding() === 'md'",
    '[class.is-pad-lg]': "padding() === 'lg'",
    '[class.is-flat]': 'flat()',
  },
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiCardComponent {
  readonly padding = input<UiCardPadding>('md');
  readonly flat = input<boolean>(false);
}
