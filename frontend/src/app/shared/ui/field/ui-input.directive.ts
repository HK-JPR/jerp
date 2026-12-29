import { Directive, input } from '@angular/core';

@Directive({
  selector: 'input[appUiInput], select[appUiSelect], textarea[appUiInput]',
  standalone: true,
  host: {
    class: 'ui-control',
    '[class.ui-control--sm]': 'compact()',
  },
})
export class UiInputDirective {
  readonly compact = input<boolean>(false);
}
