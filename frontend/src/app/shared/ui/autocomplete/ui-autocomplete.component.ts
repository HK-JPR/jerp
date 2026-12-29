import { OverlayModule } from '@angular/cdk/overlay';
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  ElementRef,
  forwardRef,
  input,
  signal,
  viewChild,
} from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

import { TranslatePipe } from '../../../core/i18n/translate.pipe';
import { UiButtonDirective } from '../button/ui-button.directive';
import { UiInputDirective } from '../field/ui-input.directive';

export interface UiAutocompleteOption {
  readonly value: string;
  readonly label: string;
  readonly meta?: string;
}

@Component({
  selector: 'app-ui-autocomplete',
  standalone: true,
  imports: [OverlayModule, TranslatePipe, UiButtonDirective, UiInputDirective],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => UiAutocompleteComponent),
      multi: true,
    },
  ],
  template: `
    <div #originRef class="ui-ac" cdkOverlayOrigin #trigger="cdkOverlayOrigin">
      <div class="ui-ac__input-wrap">
        <input
          #inputEl
          appUiInput
          type="text"
          role="combobox"
          autocomplete="off"
          aria-autocomplete="list"
          [id]="inputId() || null"
          [value]="query()"
          [placeholder]="placeholder()"
          [disabled]="isDisabled()"
          [attr.aria-invalid]="invalid()"
          [attr.aria-expanded]="open()"
          [attr.aria-controls]="open() ? listboxId : null"
          [attr.aria-activedescendant]="activeOptionDomId()"
          [attr.data-testid]="testId() || null"
          (focus)="openDropdown()"
          (input)="onQueryInput($event)"
          (keydown)="onKeydown($event)"
          (blur)="onInputBlur()"
        />
        @if (query() !== '' && !isDisabled()) {
          <button
            type="button"
            appUiButton
            variant="ghost"
            size="sm"
            class="ui-ac__clear"
            [attr.aria-label]="'ui.clearSelection' | t"
            (mousedown)="$event.preventDefault()"
            (click)="clearSelection()"
          >
            ×
          </button>
        }
      </div>

      <ng-template
        cdkConnectedOverlay
        [cdkConnectedOverlayOrigin]="trigger"
        [cdkConnectedOverlayOpen]="open()"
        [cdkConnectedOverlayWidth]="panelWidth()"
        [cdkConnectedOverlayOffsetY]="4"
        (overlayOutsideClick)="closeDropdown()"
        (detach)="closeDropdown()"
      >
        <div class="ui-ac__panel" [id]="listboxId" role="listbox">
          @if (filteredOptions().length === 0) {
            <p class="ui-ac__empty">{{ noResultsText() || ('ui.noMatches' | t) }}</p>
          } @else {
            @for (option of filteredOptions(); track option.value; let idx = $index) {
              <button
                type="button"
                role="option"
                class="ui-ac__option"
                [id]="optionDomId(idx)"
                [class.is-active]="idx === highlightedIndex()"
                [class.is-selected]="option.value === selectedValue()"
                [attr.aria-selected]="option.value === selectedValue()"
                (mousedown)="$event.preventDefault()"
                (click)="selectOption(option)"
              >
                <span class="ui-ac__option-label">{{ option.label }}</span>
                @if (option.meta; as metaText) {
                  <span class="ui-ac__option-meta tabular-nums">{{ metaText }}</span>
                }
              </button>
            }
          }
        </div>
      </ng-template>
    </div>
  `,
  styles: `
    .ui-ac {
      position: relative;
      width: 100%;
    }
    .ui-ac__input-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }
    .ui-ac__clear {
      position: absolute;
      right: 4px;
    }
    .ui-ac__panel {
      width: 100%;
      max-height: 240px;
      overflow-y: auto;
      padding: var(--space-1);
      border-radius: var(--radius-sm);
      border: 1px solid var(--border);
      background: var(--surface-elevated);
      box-shadow: var(--shadow-raised);
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    .ui-ac__option {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-2);
      width: 100%;
      min-height: var(--space-10);
      padding: var(--space-2) var(--space-3);
      border: 0;
      border-radius: var(--radius-sm);
      background: transparent;
      color: var(--text);
      font-family: inherit;
      font-size: 0.875rem;
      text-align: left;
      cursor: pointer;
    }
    .ui-ac__option:hover,
    .ui-ac__option.is-active {
      background: var(--accent-soft);
      color: var(--accent);
    }
    .ui-ac__option.is-selected {
      font-weight: 700;
    }
    .ui-ac__option-meta {
      font-size: 0.75rem;
      color: var(--text-muted);
    }
    .ui-ac__empty {
      margin: 0;
      padding: var(--space-3);
      font-size: 0.875rem;
      color: var(--text-muted);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiAutocompleteComponent implements ControlValueAccessor {
  private static nextId = 1;
  private readonly instanceId = UiAutocompleteComponent.nextId++;
  readonly listboxId = `ui-ac-listbox-${this.instanceId}`;

  private readonly originRef = viewChild<ElementRef<HTMLElement>>('originRef');
  private readonly inputEl = viewChild<ElementRef<HTMLInputElement>>('inputEl');

  readonly options = input.required<readonly UiAutocompleteOption[]>();
  readonly inputId = input<string>('');
  readonly placeholder = input<string>('');
  readonly noResultsText = input<string>('');
  readonly invalid = input<boolean>(false);
  readonly disabled = input<boolean>(false);
  readonly testId = input<string>('');

  readonly selectedValue = signal<string>('');
  readonly query = signal<string>('');
  readonly open = signal<boolean>(false);
  readonly typing = signal<boolean>(false);
  readonly highlightedIndex = signal<number>(0);
  readonly panelWidth = signal<number>(280);

  private readonly cvaDisabled = signal<boolean>(false);
  readonly isDisabled = computed<boolean>(() => this.disabled() || this.cvaDisabled());

  readonly filteredOptions = computed<readonly UiAutocompleteOption[]>(() => {
    const all = this.options();
    if (!this.typing()) {
      return all;
    }

    const q = this.query().trim().toLowerCase();
    if (q === '') {
      return all;
    }

    return all.filter((opt) => {
      const hay = `${opt.label} ${opt.value} ${opt.meta ?? ''}`.toLowerCase();
      return hay.includes(q);
    });
  });

  readonly activeOptionDomId = computed<string | null>(() => {
    if (!this.open() || this.filteredOptions().length === 0) {
      return null;
    }
    return this.optionDomId(this.highlightedIndex());
  });

  private onChange: (value: string) => void = () => undefined;
  private onTouched: () => void = () => undefined;

  optionDomId(index: number): string {
    return `${this.listboxId}-opt-${index}`;
  }

  writeValue(value: string | null): void {
    const nextValue = value ?? '';
    this.selectedValue.set(nextValue);
    const matched = this.options().find((opt) => opt.value === nextValue);
    this.query.set(matched ? matched.label : nextValue);
    this.typing.set(false);
  }

  registerOnChange(fn: (value: string) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  setDisabledState(isDisabled: boolean): void {
    this.cvaDisabled.set(isDisabled);
  }

  openDropdown(): void {
    if (this.isDisabled()) {
      return;
    }
    const width = this.originRef()?.nativeElement.getBoundingClientRect().width ?? 280;
    this.panelWidth.set(Math.max(200, Math.round(width)));
    this.highlightedIndex.set(0);
    this.open.set(true);
  }

  closeDropdown(): void {
    if (!this.open()) {
      return;
    }
    this.open.set(false);
    this.typing.set(false);
    this.syncQueryToSelection();
  }

  onQueryInput(event: Event): void {
    const text = (event.target as HTMLInputElement).value;
    this.query.set(text);
    this.typing.set(true);
    this.highlightedIndex.set(0);

    if (!this.open()) {
      this.openDropdown();
    }

    if (text.trim() === '' && this.selectedValue() !== '') {
      this.selectedValue.set('');
      this.onChange('');
    }
  }

  selectOption(option: UiAutocompleteOption): void {
    this.selectedValue.set(option.value);
    this.query.set(option.label);
    this.typing.set(false);
    this.open.set(false);
    this.onChange(option.value);
    this.onTouched();
  }

  clearSelection(): void {
    this.selectedValue.set('');
    this.query.set('');
    this.typing.set(false);
    this.highlightedIndex.set(0);
    this.onChange('');
    this.onTouched();
    this.inputEl()?.nativeElement.focus();
  }

  onInputBlur(): void {
    this.onTouched();
    this.closeDropdown();
  }

  onKeydown(event: KeyboardEvent): void {
    const items = this.filteredOptions();

    switch (event.key) {
      case 'ArrowDown':
        event.preventDefault();
        if (!this.open()) {
          this.openDropdown();
        } else if (items.length > 0) {
          this.highlightedIndex.update((idx) => (idx + 1) % items.length);
        }
        break;
      case 'ArrowUp':
        event.preventDefault();
        if (!this.open()) {
          this.openDropdown();
        } else if (items.length > 0) {
          this.highlightedIndex.update((idx) => (idx - 1 + items.length) % items.length);
        }
        break;
      case 'Enter':
        if (this.open() && items.length > 0) {
          event.preventDefault();
          const chosen = items[this.highlightedIndex()];
          if (chosen) {
            this.selectOption(chosen);
          }
        }
        break;
      case 'Escape':
        if (this.open()) {
          event.preventDefault();
          event.stopPropagation();
          this.closeDropdown();
        }
        break;
      case 'Tab':
        this.closeDropdown();
        break;
      default:
        break;
    }
  }

  private syncQueryToSelection(): void {
    const current = this.selectedValue();
    if (current === '') {
      this.query.set('');
      return;
    }
    const matched = this.options().find((opt) => opt.value === current);
    this.query.set(matched ? matched.label : current);
  }
}
