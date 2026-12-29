import { Directive, input } from '@angular/core';

export type UiButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost';
export type UiButtonSize = 'md' | 'sm';

@Directive({
  selector: 'button[appUiButton], a[appUiButton]',
  standalone: true,
  host: {
    class: 'ui-btn',
    '[class.ui-btn--primary]': "variant() === 'primary'",
    '[class.ui-btn--secondary]': "variant() === 'secondary'",
    '[class.ui-btn--danger]': "variant() === 'danger'",
    '[class.ui-btn--ghost]': "variant() === 'ghost'",
    '[class.ui-btn--sm]': "size() === 'sm'",
  },
})
export class UiButtonDirective {
  readonly variant = input<UiButtonVariant>('secondary');
  readonly size = input<UiButtonSize>('md');
}
