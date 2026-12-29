import { ChangeDetectionStrategy, Component, provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { FormControl, ReactiveFormsModule } from '@angular/forms';

import { UiDateInputComponent } from '../date/ui-date-input.component';
import { UiSwitchComponent } from '../switch/ui-switch.component';
import { UiCheckboxComponent } from './ui-checkbox.component';

@Component({
  selector: 'app-toggle-controls-host',
  standalone: true,
  imports: [ReactiveFormsModule, UiCheckboxComponent, UiSwitchComponent, UiDateInputComponent],
  template: `
    <app-ui-checkbox label="Hallmark" [formControl]="checkCtrl" testId="cb" />
    <app-ui-switch label="Round Off" [formControl]="switchCtrl" testId="sw" />
    <app-ui-date-input [formControl]="dateCtrl" testId="dt" />
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class ToggleControlsHostComponent {
  readonly checkCtrl = new FormControl(false, { nonNullable: true });
  readonly switchCtrl = new FormControl(true, { nonNullable: true });
  readonly dateCtrl = new FormControl('2026-12-26', { nonNullable: true });
}

describe('UiCheckboxComponent, UiSwitchComponent, UiDateInputComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [ToggleControlsHostComponent],
      providers: [provideExperimentalZonelessChangeDetection()],
    }).compileComponents();
  });

  it('binds checkbox, switch, and date strings through Reactive Forms', async () => {
    const fixture = TestBed.createComponent(ToggleControlsHostComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    const cb = element.querySelector('[data-testid="cb"]') as HTMLInputElement;
    const sw = element.querySelector('[data-testid="sw"]') as HTMLButtonElement;
    const dt = element.querySelector('[data-testid="dt"]') as HTMLInputElement;

    expect(cb.checked).toBeFalse();
    cb.click();
    fixture.detectChanges();
    expect(fixture.componentInstance.checkCtrl.value).toBeTrue();

    expect(sw.getAttribute('aria-checked')).toBe('true');
    sw.click();
    fixture.detectChanges();
    expect(fixture.componentInstance.switchCtrl.value).toBeFalse();
    expect(sw.getAttribute('aria-checked')).toBe('false');

    expect(dt.value).toBe('2026-12-26');
    dt.value = '2026-12-31';
    dt.dispatchEvent(new Event('input'));
    fixture.detectChanges();
    expect(fixture.componentInstance.dateCtrl.value).toBe('2026-12-31');
  });
});
