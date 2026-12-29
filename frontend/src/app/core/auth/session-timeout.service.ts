import { DOCUMENT } from '@angular/common';
import { DestroyRef, effect, inject, Injectable, signal } from '@angular/core';
import { Router } from '@angular/router';

import { AuthStore } from './auth.store';
import { translate } from '../i18n/en';
import { ToastService } from '../../shared/ui/toast/toast.service';

const ACTIVITY_THROTTLE_MS = 15_000;
const CHECK_INTERVAL_MS = 30_000;
const WARNING_LEAD_MINUTES = 2;

@Injectable({ providedIn: 'root' })
export class SessionTimeoutService {
  private readonly document = inject(DOCUMENT);
  private readonly destroyRef = inject(DestroyRef);
  private readonly authStore = inject(AuthStore);
  private readonly router = inject(Router);
  private readonly toastService = inject(ToastService);

  private readonly _warningShown = signal<boolean>(false);
  readonly warningShown = this._warningShown.asReadonly();

  private lastActivityMs = Date.now();
  private started = false;
  private checkTimer: ReturnType<typeof setInterval> | null = null;
  private removeListeners: (() => void) | null = null;

  constructor() {
    effect(() => {
      const authenticated = this.authStore.isAuthenticated();
      const idleMinutes = this.authStore.idleTimeoutMinutes();

      if (!this.started) {
        return;
      }

      if (authenticated && idleMinutes > 0) {
        this.resetActivity();
        this.ensureTimer();
      } else {
        this.stopTimer();
        this._warningShown.set(false);
      }
    });

    this.destroyRef.onDestroy(() => {
      this.stop();
    });
  }

  start(): void {
    if (this.started) {
      return;
    }

    this.started = true;
    this.resetActivity();
    this.attachActivityListeners();

    if (this.authStore.isAuthenticated() && this.authStore.idleTimeoutMinutes() > 0) {
      this.ensureTimer();
    }
  }

  stop(): void {
    this.started = false;
    this.stopTimer();
    if (this.removeListeners) {
      this.removeListeners();
      this.removeListeners = null;
    }
  }

  recordActivity(nowMs: number = Date.now()): void {
    if (nowMs - this.lastActivityMs >= ACTIVITY_THROTTLE_MS) {
      this.lastActivityMs = nowMs;
      this._warningShown.set(false);
    }
  }

  async checkIdleTimeout(nowMs: number = Date.now()): Promise<void> {
    if (!this.authStore.isAuthenticated()) {
      return;
    }

    const idleMinutes = this.authStore.idleTimeoutMinutes();
    if (idleMinutes <= 0) {
      return;
    }

    const elapsedMs = nowMs - this.lastActivityMs;
    const limitMs = idleMinutes * 60_000;

    if (elapsedMs >= limitMs) {
      this.stopTimer();
      this._warningShown.set(false);
      await this.authStore.logout();
      this.authStore.clearSession('timeout');
      this.toastService.show(translate('auth.sessionTimeoutToast'), 'danger');
      if (!this.router.url.startsWith('/login')) {
        await this.router.navigate(['/login'], { queryParams: { reason: 'timeout' } });
      }
      return;
    }

    const warningMs =
      idleMinutes > WARNING_LEAD_MINUTES ? (idleMinutes - WARNING_LEAD_MINUTES) * 60_000 : limitMs;

    if (elapsedMs >= warningMs && !this._warningShown()) {
      this._warningShown.set(true);
      this.toastService.show(translate('auth.idleWarningToast'), 'accent');
    }
  }

  private resetActivity(): void {
    this.lastActivityMs = Date.now();
    this._warningShown.set(false);
  }

  private ensureTimer(): void {
    if (this.checkTimer !== null) {
      return;
    }

    this.checkTimer = setInterval(() => {
      void this.checkIdleTimeout();
    }, CHECK_INTERVAL_MS);
  }

  private stopTimer(): void {
    if (this.checkTimer !== null) {
      clearInterval(this.checkTimer);
      this.checkTimer = null;
    }
  }

  private attachActivityListeners(): void {
    const events: readonly (keyof DocumentEventMap)[] = [
      'pointerdown',
      'keydown',
      'click',
      'scroll',
    ];
    const handler = (): void => {
      this.recordActivity();
    };

    for (const eventName of events) {
      this.document.addEventListener(eventName, handler, { passive: true });
    }

    this.removeListeners = (): void => {
      for (const eventName of events) {
        this.document.removeEventListener(eventName, handler);
      }
    };
  }
}
