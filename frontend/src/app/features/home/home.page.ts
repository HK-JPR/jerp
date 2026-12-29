import { ChangeDetectionStrategy, Component, computed, DestroyRef, inject, OnInit, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { catchError, forkJoin, map, of, Subject, switchMap } from 'rxjs';

import { CsrfService } from '../../core/auth/csrf.service';
import { TranslationKey } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent, UiBadgeTone } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { HealthReport } from './data/health.model';
import { HealthService } from './data/health.service';

@Component({
  selector: 'app-home-page',
  standalone: true,
  imports: [
    RouterLink,
    TranslatePipe,
    UiAlertComponent,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiPageHeaderComponent,
  ],
  templateUrl: './home.page.html',
  styleUrl: './home.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class HomePage implements OnInit {
  private readonly destroyRef = inject(DestroyRef);
  private readonly healthService = inject(HealthService);
  private readonly csrfService = inject(CsrfService);
  private readonly refreshTrigger$ = new Subject<void>();

  readonly statusKey = signal<TranslationKey>('home.statusReady');
  readonly loading = signal<boolean>(true);
  readonly health = signal<HealthReport | null>(null);
  readonly unreachable = signal<boolean>(false);

  readonly apiStatusKey = computed<TranslationKey>(() => {
    if (this.loading()) {
      return 'home.apiChecking';
    }

    if (this.unreachable()) {
      return 'home.apiUnreachable';
    }

    const report = this.health();

    if (!report) {
      return 'home.apiUnreachable';
    }

    return report.status === 'ok' ? 'home.apiHealthy' : 'home.apiDegraded';
  });

  readonly apiBadgeTone = computed<UiBadgeTone>(() => {
    if (this.loading()) {
      return 'neutral';
    }

    const report = this.health();

    if (this.unreachable() || !report) {
      return 'danger';
    }

    return report.status === 'ok' ? 'success' : 'danger';
  });

  readonly databaseStatusKey = computed<TranslationKey>(() => {
    if (this.loading()) {
      return 'home.apiChecking';
    }

    const report = this.health();

    if (this.unreachable() || !report) {
      return 'home.databaseUnavailable';
    }

    return report.checks.database === 'ok' ? 'home.databaseOk' : 'home.databaseError';
  });

  readonly databaseBadgeTone = computed<UiBadgeTone>(() => {
    if (this.loading()) {
      return 'neutral';
    }

    const report = this.health();

    if (this.unreachable() || !report) {
      return 'danger';
    }

    return report.checks.database === 'ok' ? 'success' : 'danger';
  });

  readonly csrfStatusKey = computed<TranslationKey>(() => {
    const csrfStatus = this.csrfService.status();

    if (csrfStatus === 'idle' || csrfStatus === 'loading') {
      return 'home.csrfChecking';
    }

    if (csrfStatus === 'error') {
      return 'home.csrfError';
    }

    return this.csrfService.hasToken() ? 'home.csrfReady' : 'home.csrfPending';
  });

  readonly csrfBadgeTone = computed<UiBadgeTone>(() => {
    const csrfStatus = this.csrfService.status();

    if (csrfStatus === 'idle' || csrfStatus === 'loading') {
      return 'neutral';
    }

    if (csrfStatus === 'error') {
      return 'danger';
    }

    return this.csrfService.hasToken() ? 'success' : 'neutral';
  });

  readonly checkedTimestamp = computed<string | null>(() => {
    if (this.loading()) {
      return null;
    }

    return this.health()?.timestamp ?? null;
  });

  constructor() {
    this.refreshTrigger$
      .pipe(
        switchMap(() => {
          this.loading.set(true);
          this.unreachable.set(false);

          return forkJoin({
            csrfOk: this.csrfService.ensureCsrfCookie().pipe(
              map(() => true),
              catchError(() => of(false)),
            ),
            healthResult: this.healthService.getHealth().pipe(
              map((report) => ({ ok: true as const, report })),
              catchError(() => of({ ok: false as const })),
            ),
          });
        }),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe(({ healthResult }) => {
        if (healthResult.ok) {
          this.health.set(healthResult.report);
          this.unreachable.set(false);
        } else {
          this.health.set(null);
          this.unreachable.set(true);
        }

        this.loading.set(false);
      });
  }

  ngOnInit(): void {
    this.recheck();
  }

  recheck(): void {
    this.refreshTrigger$.next();
  }
}
