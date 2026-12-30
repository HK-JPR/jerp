import { A11yModule } from '@angular/cdk/a11y';
import { BreakpointObserver } from '@angular/cdk/layout';
import { ChangeDetectionStrategy, Component, computed, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';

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
  readonly authStore = inject(AuthStore);
  readonly sessionStore = inject(PrototypeSessionStore);

  readonly isCompactViewport = signal<boolean>(false);
  readonly drawerOpen = signal<boolean>(false);
  readonly quickSearchQuery = signal<string>('');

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
