import { Directive, effect, inject, input, TemplateRef, ViewContainerRef } from '@angular/core';

import { AuthStore } from './auth.store';

@Directive({
  selector: '[appCan]',
  standalone: true,
})
export class CanDirective {
  private readonly templateRef = inject<TemplateRef<unknown>>(TemplateRef);
  private readonly viewContainer = inject(ViewContainerRef);
  private readonly authStore = inject(AuthStore);
  private hasView = false;

  readonly appCan = input.required<string | readonly string[]>();

  constructor() {
    effect(() => {
      const required = this.appCan();
      const allowed = this.authStore.hasPermission(required);

      if (allowed && !this.hasView) {
        this.viewContainer.createEmbeddedView(this.templateRef);
        this.hasView = true;
      } else if (!allowed && this.hasView) {
        this.viewContainer.clear();
        this.hasView = false;
      }
    });
  }
}
