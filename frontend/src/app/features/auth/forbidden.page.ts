import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink } from '@angular/router';

import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';

@Component({
  selector: 'app-forbidden-page',
  standalone: true,
  imports: [RouterLink, TranslatePipe, UiAlertComponent, UiButtonDirective, UiCardComponent, UiPageHeaderComponent],
  template: `
    <section class="forbidden-page" data-testid="forbidden-page">
      <app-ui-page-header
        [eyebrow]="'forbidden.eyebrow' | t"
        [title]="'forbidden.title' | t"
        [subtitle]="'forbidden.subtitle' | t"
      />
      <app-ui-card>
        <app-ui-alert tone="danger" [title]="'forbidden.alertTitle' | t">
          <p class="forbidden-msg">{{ 'forbidden.alertBody' | t }}</p>
          <a actions appUiButton variant="secondary" size="sm" routerLink="/">
            {{ 'forbidden.backHome' | t }}
          </a>
        </app-ui-alert>
      </app-ui-card>
    </section>
  `,
  styles: `
    .forbidden-page {
      display: flex;
      flex-direction: column;
      gap: var(--space-5);
    }
    .forbidden-msg {
      margin: 0;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ForbiddenPage {}
