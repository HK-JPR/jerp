import { Injectable, signal } from '@angular/core';

export type ToastTone = 'neutral' | 'success' | 'danger' | 'accent';

export interface ToastMessage {
  readonly id: number;
  readonly message: string;
  readonly tone: ToastTone;
}

@Injectable({ providedIn: 'root' })
export class ToastService {
  private nextId = 1;
  readonly toasts = signal<readonly ToastMessage[]>([]);

  show(message: string, tone: ToastTone = 'neutral', durationMs = 3600): number {
    const id = this.nextId;
    this.nextId += 1;

    this.toasts.update((items) => [...items, { id, message, tone }]);

    if (durationMs > 0) {
      setTimeout(() => {
        this.dismiss(id);
      }, durationMs);
    }

    return id;
  }

  dismiss(id: number): void {
    this.toasts.update((items) => items.filter((item) => item.id !== id));
  }
}
