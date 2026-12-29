import { ChangeDetectionStrategy, Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-page-header',
  standalone: true,
  template: `
    <header class="ui-page-header">
      <div class="ui-page-header__meta">
        @if (eyebrow(); as eyebrowText) {
          <p class="ui-page-header__eyebrow">{{ eyebrowText }}</p>
        }
        <h1 class="ui-page-header__title">{{ title() }}</h1>
        @if (subtitle(); as subtitleText) {
          <p class="ui-page-header__subtitle">{{ subtitleText }}</p>
        }
      </div>
      <div class="ui-page-header__actions">
        <ng-content select="[actions]" />
      </div>
    </header>
  `,
  styles: `
    .ui-page-header {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      justify-content: space-between;
      gap: var(--space-4);
      margin-bottom: var(--space-5);
    }
    .ui-page-header__eyebrow {
      margin: 0 0 var(--space-1);
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: var(--accent);
    }
    .ui-page-header__title {
      margin: 0;
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--text);
      line-height: 1.25;
    }
    .ui-page-header__subtitle {
      margin: var(--space-1) 0 0;
      font-size: 0.875rem;
      color: var(--text-muted);
    }
    .ui-page-header__actions {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: var(--space-2);
    }
    .ui-page-header__actions:empty {
      display: none;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiPageHeaderComponent {
  readonly title = input.required<string>();
  readonly eyebrow = input<string>('');
  readonly subtitle = input<string>('');
}
