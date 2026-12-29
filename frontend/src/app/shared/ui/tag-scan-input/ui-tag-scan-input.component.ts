import { ChangeDetectionStrategy, Component, ElementRef, input, output, signal, viewChild } from '@angular/core';

import { UiButtonDirective } from '../button/ui-button.directive';
import { UiInputDirective } from '../field/ui-input.directive';

@Component({
  selector: 'app-ui-tag-scan-input',
  standalone: true,
  imports: [UiButtonDirective, UiInputDirective],
  template: `
    <form class="scan-form" (submit)="onSubmit($event)">
      <label class="sr-only" [attr.for]="inputId()">{{ label() }}</label>
      <div class="scan-form__input-wrap">
        <input
          #scanInput
          appUiInput
          type="text"
          [id]="inputId()"
          [value]="query()"
          [placeholder]="placeholder()"
          [disabled]="disabled()"
          autocomplete="off"
          data-testid="tag-scan-input"
          (input)="onInput($event)"
        />
        @if (query() !== '') {
          <button
            type="button"
            appUiButton
            variant="ghost"
            size="sm"
            class="scan-form__clear"
            [disabled]="disabled()"
            (click)="clearAndFocus()"
          >
            ×
          </button>
        }
      </div>
      <button
        type="submit"
        appUiButton
        variant="primary"
        [disabled]="disabled()"
        data-testid="tag-scan-submit"
      >
        {{ submitLabel() }}
      </button>
    </form>
  `,
  styles: `
    .scan-form {
      display: flex;
      align-items: center;
      gap: var(--space-2);
    }
    .scan-form__input-wrap {
      position: relative;
      flex: 1 1 auto;
      display: flex;
      align-items: center;
    }
    .scan-form__clear {
      position: absolute;
      right: 4px;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiTagScanInputComponent {
  private readonly scanInput = viewChild<ElementRef<HTMLInputElement>>('scanInput');

  readonly inputId = input<string>('tag-scan-box');
  readonly label = input.required<string>();
  readonly placeholder = input<string>('');
  readonly submitLabel = input.required<string>();
  readonly disabled = input<boolean>(false);

  readonly scanned = output<string>();
  readonly query = signal<string>('');

  focusInput(): void {
    this.scanInput()?.nativeElement.focus();
  }

  clearAndFocus(): void {
    this.query.set('');
    this.focusInput();
  }

  onInput(event: Event): void {
    const target = event.target as HTMLInputElement;
    this.query.set(target.value);
  }

  onSubmit(event: Event): void {
    event.preventDefault();
    const code = this.query().trim();
    if (code === '' || this.disabled()) {
      this.focusInput();
      return;
    }

    this.scanned.emit(code);
    this.query.set('');
    this.focusInput();
  }
}
