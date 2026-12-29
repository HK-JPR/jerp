import { Directive, effect, inject, input, TemplateRef, ViewContainerRef } from '@angular/core';

import { AppPermission } from '../prototype/prototype-session.model';
import { PrototypeSessionStore } from '../prototype/prototype-session.store';

@Directive({
  selector: '[appCan]',
  standalone: true,
})
export class CanDirective {
  private readonly templateRef = inject<TemplateRef<unknown>>(TemplateRef);
  private readonly viewContainer = inject(ViewContainerRef);
  private readonly sessionStore = inject(PrototypeSessionStore);
  private hasView = false;

  readonly appCan = input.required<AppPermission | readonly AppPermission[]>();

  constructor() {
    effect(() => {
      const required = this.appCan();
      const allowed = this.sessionStore.hasPermission(required);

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
