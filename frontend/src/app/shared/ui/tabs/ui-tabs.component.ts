import { ChangeDetectionStrategy, Component, ElementRef, input, model, viewChildren } from '@angular/core';

export interface UiTabItem {
  readonly id: string;
  readonly label: string;
  readonly badge?: string;
  readonly disabled?: boolean;
}

@Component({
  selector: 'app-ui-tabs',
  standalone: true,
  template: `
    <div
      class="ui-tabs"
      role="tablist"
      [attr.aria-label]="ariaLabel() || null"
    >
      @for (tab of tabs(); track tab.id) {
        <button
          #tabButton
          type="button"
          role="tab"
          class="ui-tab"
          [class.is-active]="activeTab() === tab.id"
          [attr.id]="'ui-tab-' + tab.id"
          [attr.aria-selected]="activeTab() === tab.id"
          [attr.tabindex]="activeTab() === tab.id ? 0 : -1"
          [disabled]="tab.disabled ?? false"
          [attr.data-testid]="'tab-' + tab.id"
          (click)="selectTab(tab)"
          (keydown)="onKeydown($event)"
        >
          <span>{{ tab.label }}</span>
          @if (tab.badge; as badgeText) {
            <span class="ui-tab__badge tabular-nums">{{ badgeText }}</span>
          }
        </button>
      }
    </div>
  `,
  styles: `
    .ui-tabs {
      display: flex;
      flex-wrap: wrap;
      gap: var(--space-2);
      padding: var(--space-1);
      border-radius: var(--radius);
      background: var(--surface);
      box-shadow: var(--shadow-pressed);
    }
    .ui-tab {
      display: inline-flex;
      align-items: center;
      gap: var(--space-2);
      min-height: var(--touch-target);
      padding: 0 var(--space-4);
      border: 1px solid transparent;
      border-radius: var(--radius-sm);
      background: transparent;
      color: var(--text-muted);
      font-family: inherit;
      font-size: 0.875rem;
      font-weight: 600;
      cursor: pointer;
    }
    .ui-tab:hover:not(:disabled) {
      color: var(--text);
    }
    .ui-tab.is-active {
      background: var(--surface-elevated);
      border-color: var(--border-subtle);
      color: var(--accent);
      box-shadow: var(--shadow-raised);
    }
    .ui-tab:disabled {
      opacity: 0.5;
      cursor: not-allowed;
    }
    .ui-tab__badge {
      padding: 1px var(--space-2);
      border-radius: 999px;
      font-size: 0.75rem;
      background: var(--accent-soft);
      color: var(--accent);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiTabsComponent {
  private readonly tabButtons = viewChildren<ElementRef<HTMLButtonElement>>('tabButton');

  readonly tabs = input.required<readonly UiTabItem[]>();
  readonly ariaLabel = input<string>('');
  readonly activeTab = model<string>('');

  selectTab(tab: UiTabItem): void {
    if (tab.disabled) {
      return;
    }
    this.activeTab.set(tab.id);
  }

  onKeydown(event: KeyboardEvent): void {
    const enabledTabs = this.tabs().filter((tab) => !tab.disabled);
    if (enabledTabs.length === 0) {
      return;
    }

    const currentIndex = enabledTabs.findIndex((tab) => tab.id === this.activeTab());
    const startIndex = currentIndex >= 0 ? currentIndex : 0;
    let nextIndex = startIndex;

    switch (event.key) {
      case 'ArrowRight':
        nextIndex = (startIndex + 1) % enabledTabs.length;
        break;
      case 'ArrowLeft':
        nextIndex = (startIndex - 1 + enabledTabs.length) % enabledTabs.length;
        break;
      case 'Home':
        nextIndex = 0;
        break;
      case 'End':
        nextIndex = enabledTabs.length - 1;
        break;
      default:
        return;
    }

    event.preventDefault();
    const targetTab = enabledTabs[nextIndex];
    if (!targetTab) {
      return;
    }
    this.activeTab.set(targetTab.id);

    const allTabs = this.tabs();
    const domIndex = allTabs.findIndex((tab) => tab.id === targetTab.id);
    this.tabButtons()[domIndex]?.nativeElement.focus();
  }
}
