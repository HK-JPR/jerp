import { Injectable, signal } from '@angular/core';

export interface ConfirmOptions {
  readonly title: string;
  readonly message: string;
  readonly confirmLabel?: string;
  readonly cancelLabel?: string;
  readonly tone?: 'primary' | 'danger';
}

export interface PendingConfirm {
  readonly options: ConfirmOptions;
  readonly resolve: (accepted: boolean) => void;
}

@Injectable({ providedIn: 'root' })
export class ConfirmService {
  readonly pending = signal<PendingConfirm | null>(null);

  confirm(options: ConfirmOptions): Promise<boolean> {
    const existing = this.pending();
    if (existing) {
      existing.resolve(false);
    }

    return new Promise<boolean>((resolve) => {
      this.pending.set({ options, resolve });
    });
  }

  accept(): void {
    const current = this.pending();
    if (!current) {
      return;
    }
    this.pending.set(null);
    current.resolve(true);
  }

  cancel(): void {
    const current = this.pending();
    if (!current) {
      return;
    }
    this.pending.set(null);
    current.resolve(false);
  }
}
