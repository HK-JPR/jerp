import { ChangeDetectionStrategy, Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-skeleton',
  standalone: true,
  template: `
    <div class="ui-skeleton-group" role="status" aria-busy="true" [attr.aria-label]="ariaLabel()">
      @for (row of rowsList(); track row) {
        <div class="ui-skeleton-line" [style.width]="widthForRow(row)"></div>
      }
    </div>
  `,
  styles: `
    .ui-skeleton-group {
      display: flex;
      flex-direction: column;
      gap: var(--space-3);
      padding: var(--space-4);
      border-radius: var(--radius-sm);
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
    }
    .ui-skeleton-line {
      height: 16px;
      border-radius: var(--radius-sm);
      background: linear-gradient(
        90deg,
        var(--surface-subtle) 0%,
        var(--surface) 50%,
        var(--surface-subtle) 100%
      );
      background-size: 200% 100%;
      animation: ui-shimmer 1.4s ease-in-out infinite;
    }
    @keyframes ui-shimmer {
      0% {
        background-position: 200% 0;
      }
      100% {
        background-position: -200% 0;
      }
    }
    @media (prefers-reduced-motion: reduce) {
      .ui-skeleton-line {
        animation: none;
      }
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiSkeletonComponent {
  readonly rows = input<number>(5);
  readonly ariaLabel = input<string>('Loading');

  rowsList(): number[] {
    const count = Math.max(1, this.rows());
    return Array.from({ length: count }, (_, idx) => idx);
  }

  widthForRow(index: number): string {
    const widths = ['100%', '92%', '96%', '88%', '94%', '84%'];
    return widths[index % widths.length] ?? '100%';
  }
}
