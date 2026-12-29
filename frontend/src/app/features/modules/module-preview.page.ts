import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { map } from 'rxjs';

import { TranslationKey } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';

interface ModulePreviewMeta {
  readonly titleKey: TranslationKey;
  readonly bodyKey: TranslationKey;
  readonly phase: string;
}

const MODULE_PREVIEWS: Record<string, ModulePreviewMeta> = {
  purchase: {
    titleKey: 'modulePreview.purchaseTitle',
    bodyKey: 'modulePreview.purchaseBody',
    phase: 'Phase 2 (P2.05)',
  },
  production: {
    titleKey: 'modulePreview.productionTitle',
    bodyKey: 'modulePreview.productionBody',
    phase: 'Phase 6 (P6.01–P6.06)',
  },
  accounts: {
    titleKey: 'modulePreview.accountsTitle',
    bodyKey: 'modulePreview.accountsBody',
    phase: 'Phase 1 & Phase 4 (P1.14, P4.01–P4.05)',
  },
  reports: {
    titleKey: 'modulePreview.reportsTitle',
    bodyKey: 'modulePreview.reportsBody',
    phase: 'Phase 2–4 (P2.03, P2.11, P3.11)',
  },
  settings: {
    titleKey: 'modulePreview.settingsTitle',
    bodyKey: 'modulePreview.settingsBody',
    phase: 'Phase 1 (P1.03–P1.09)',
  },
};

@Component({
  selector: 'app-module-preview-page',
  standalone: true,
  imports: [
    RouterLink,
    TranslatePipe,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiPageHeaderComponent,
  ],
  template: `
    <app-ui-page-header
      [eyebrow]="'modulePreview.eyebrow' | t"
      [title]="meta().titleKey | t"
    >
      <app-ui-badge actions tone="accent">
        {{ 'modulePreview.plannedPhase' | t: { phase: meta().phase } }}
      </app-ui-badge>
    </app-ui-page-header>

    <app-ui-card padding="lg">
      <p class="preview-body">{{ meta().bodyKey | t }}</p>
      <div class="preview-actions">
        <a appUiButton variant="primary" routerLink="/sales/billing">
          {{ 'modulePreview.openBilling' | t }}
        </a>
        <a appUiButton variant="secondary" routerLink="/stock/tags">
          {{ 'modulePreview.openStock' | t }}
        </a>
        <a appUiButton variant="ghost" routerLink="/">
          {{ 'modulePreview.backHome' | t }}
        </a>
      </div>
    </app-ui-card>
  `,
  styles: `
    .preview-body {
      margin: 0 0 var(--space-5);
      max-width: 640px;
      color: var(--text-muted);
    }
    .preview-actions {
      display: flex;
      flex-wrap: wrap;
      gap: var(--space-3);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ModulePreviewPage {
  private readonly route = inject(ActivatedRoute);
  private readonly moduleId = toSignal(
    this.route.paramMap.pipe(map((params) => params.get('moduleId') ?? 'purchase')),
    { initialValue: 'purchase' },
  );

  readonly meta = computed<ModulePreviewMeta>(() => {
    const id = this.moduleId();
    return MODULE_PREVIEWS[id] ?? MODULE_PREVIEWS['purchase'];
  });
}
