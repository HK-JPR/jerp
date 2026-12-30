import { A11yModule } from '@angular/cdk/a11y';
import { BreakpointObserver } from '@angular/cdk/layout';
import { ChangeDetectionStrategy, Component, computed, DestroyRef, effect, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';

import { TodayRateRow } from '../../features/masters/data/parties-rates.model';
import { PartiesRatesService } from '../../features/masters/data/parties-rates.service';
import { AuthStore, scopeOptionKey } from '../auth/auth.store';
import { translate } from '../i18n/en';
import { TranslatePipe } from '../i18n/translate.pipe';
import { RolePresetId } from '../prototype/prototype-session.model';
import { PrototypeSessionStore } from '../prototype/prototype-session.store';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiConfirmDialogComponent } from '../../shared/ui/confirm/ui-confirm-dialog.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { ToastService } from '../../shared/ui/toast/toast.service';
import { UiToastContainerComponent } from '../../shared/ui/toast/ui-toast-container.component';

interface TopbarRateChip {
  code: string;
  label: string;
  rate: string;
  isToday: boolean;
}

@Component({
  selector: 'app-shell',
  standalone: true,
  imports: [
    A11yModule,
    RouterLink,
    RouterLinkActive,
    RouterOutlet,
    TranslatePipe,
    UiBadgeComponent,
    UiButtonDirective,
    UiConfirmDialogComponent,
    UiInputDirective,
    UiToastContainerComponent,
  ],
  templateUrl: './app-shell.component.html',
  styleUrl: './app-shell.component.scss',
  host: {
    '(document:keydown.escape)': 'onEscape($event)',
  },
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class AppShellComponent {
  private readonly breakpointObserver = inject(BreakpointObserver);
  private readonly destroyRef = inject(DestroyRef);
  private readonly router = inject(Router);
  private readonly toastService = inject(ToastService);
  private readonly partiesRatesService = inject(PartiesRatesService);
  readonly authStore = inject(AuthStore);
  readonly sessionStore = inject(PrototypeSessionStore);

  readonly isCompactViewport = signal<boolean>(false);
  readonly drawerOpen = signal<boolean>(false);
  readonly quickSearchQuery = signal<string>('');
  readonly liveRatesLoaded = signal<boolean>(false);
  readonly liveRateChips = signal<TopbarRateChip[]>([]);
  readonly liveRatesMissing = signal<boolean>(false);

  readonly showLiveRates = computed<boolean>(
    () =>
      this.authStore.isAuthenticated() &&
      this.authStore.hasPermission('masters.rate.view') &&
      this.liveRatesLoaded(),
  );

  readonly sidebarVisible = computed<boolean>(() => !this.isCompactViewport() || this.drawerOpen());

  constructor() {
    this.breakpointObserver
      .observe('(max-width: 1023px)')
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((state) => {
        this.isCompactViewport.set(state.matches);
        if (!state.matches) {
          this.drawerOpen.set(false);
        }
      });

    effect(() => {
      const authed = this.authStore.isAuthenticated();
      const canViewRates = this.authStore.hasPermission('masters.rate.view');
      const locationId = this.authStore.activeScope()?.location_id ?? null;
      // Subscribe to revision so publishing a rate refreshes the top bar immediately.
      this.partiesRatesService.ratesRevision();

      if (!authed || !canViewRates) {
        this.liveRatesLoaded.set(false);
        this.liveRateChips.set([]);
        this.liveRatesMissing.set(false);
        return;
      }

      this.partiesRatesService
        .getTodayRates(locationId)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({
          next: (board) => {
            this.liveRateChips.set(this.pickTopbarChips(board.rates));
            this.liveRatesMissing.set(!board.has_any_today_rate);
            this.liveRatesLoaded.set(true);
          },
          error: () => {
            this.liveRatesLoaded.set(false);
          },
        });
    });
  }

  private pickTopbarChips(rows: TodayRateRow[]): TopbarRateChip[] {
    const preferred = ['24K', '22K', '18K', '999 Fine'];
    const chips: TopbarRateChip[] = [];

    for (const purityName of preferred) {
      const found = rows.find((r) => r.purity_name === purityName && r.sale_rate !== null);
      if (found && found.sale_rate) {
        chips.push({
          code: `${found.metal_code}-${found.purity_name}`,
          label: found.purity_name === '999 Fine' ? 'AG' : found.purity_name,
          rate: found.sale_rate.replace(/\.00$/, ''),
          isToday: found.is_today,
        });
      }
    }

    if (chips.length === 0) {
      for (const row of rows.filter((r) => r.sale_rate !== null).slice(0, 3)) {
        chips.push({
          code: `${row.metal_code}-${row.purity_name}`,
          label: row.purity_name,
          rate: (row.sale_rate ?? '').replace(/\.00$/, ''),
          isToday: row.is_today,
        });
      }
    }

    return chips;
  }

  toggleDrawer(): void {
    this.drawerOpen.update((open) => !open);
  }

  closeDrawer(): void {
    this.drawerOpen.set(false);
  }

  onNavClick(): void {
    if (this.isCompactViewport()) {
      this.drawerOpen.set(false);
    }
  }

  onScopeChange(event: Event): void {
    const select = event.target as HTMLSelectElement;
    this.sessionStore.setScope(select.value);
  }

  scopeKey(locationId: number, departmentId: number): string {
    return scopeOptionKey(locationId, departmentId);
  }

  allAssignedLabel(): string {
    return translate('scope.allAssigned', { count: String(this.authStore.scopes().length) });
  }

  async onLiveScopeChange(event: Event): Promise<void> {
    const select = event.target as HTMLSelectElement;
    const raw = select.value;

    let locationId: number | null = null;
    let departmentId: number | null = null;

    if (raw !== '') {
      const [locStr, deptStr] = raw.split(':');
      const parsedLoc = Number(locStr);
      const parsedDept = Number(deptStr);
      if (Number.isInteger(parsedLoc) && Number.isInteger(parsedDept) && parsedLoc > 0 && parsedDept > 0) {
        locationId = parsedLoc;
        departmentId = parsedDept;
      }
    }

    try {
      const active = await this.authStore.switchScope(locationId, departmentId);
      if (active) {
        this.toastService.show(translate('scope.switchedToast', { label: active.label }), 'neutral');
      } else {
        this.toastService.show(translate('scope.switchedAllToast'), 'neutral');
      }
    } catch {
      select.value = this.authStore.activeScopeKey();
      this.toastService.show(translate('scope.switchErrorToast'), 'danger');
    }
  }

  onRoleChange(event: Event): void {
    const select = event.target as HTMLSelectElement;
    this.sessionStore.setRole(select.value as RolePresetId);
  }

  onSearchInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.quickSearchQuery.set(input.value);
  }

  onQuickSearch(event: Event): void {
    event.preventDefault();
    const raw = this.quickSearchQuery().trim();

    if (raw === '') {
      return;
    }

    if (/^tag-/i.test(raw)) {
      void this.router.navigate(['/sales/billing'], {
        queryParams: { scan: raw.toUpperCase() },
      });
    } else {
      void this.router.navigate(['/stock/tags'], {
        queryParams: { q: raw },
      });
    }

    this.onNavClick();
  }

  async signOut(): Promise<void> {
    await this.authStore.logout();
    this.onNavClick();
    this.toastService.show(translate('auth.signedOutToast'), 'neutral');
    await this.router.navigate(['/login']);
  }

  onEscape(event: Event): void {
    if (this.isCompactViewport() && this.drawerOpen()) {
      event.preventDefault();
      this.drawerOpen.set(false);
    }
  }
}
