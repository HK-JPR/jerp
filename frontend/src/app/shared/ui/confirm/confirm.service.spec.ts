import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { ConfirmService } from './confirm.service';
import { UiConfirmDialogComponent } from './ui-confirm-dialog.component';

describe('ConfirmService & UiConfirmDialogComponent', () => {
  let service: ConfirmService;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [UiConfirmDialogComponent],
      providers: [provideExperimentalZonelessChangeDetection()],
    }).compileComponents();
    service = TestBed.inject(ConfirmService);
  });

  it('resolves true when accepted and false when cancelled', async () => {
    const fixture = TestBed.createComponent(UiConfirmDialogComponent);

    const acceptPromise = service.confirm({
      title: 'Reverse Invoice',
      message: 'Proceed with reversal?',
      tone: 'danger',
    });
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="confirm-dialog-message"]')?.textContent).toContain(
      'Proceed with reversal?',
    );
    (element.querySelector('[data-testid="confirm-dialog-accept"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(await acceptPromise).toBeTrue();

    const cancelPromise = service.confirm({
      title: 'Discard Draft',
      message: 'Discard unsaved edits?',
    });
    fixture.detectChanges();
    await fixture.whenStable();
    (element.querySelector('[data-testid="confirm-dialog-cancel"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(await cancelPromise).toBeFalse();
  });
});
