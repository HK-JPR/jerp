import { ChangeDetectionStrategy, Component, provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { FormControl, ReactiveFormsModule } from '@angular/forms';

import { UiAutocompleteComponent, UiAutocompleteOption } from './ui-autocomplete.component';

@Component({
  selector: 'app-autocomplete-host',
  standalone: true,
  imports: [ReactiveFormsModule, UiAutocompleteComponent],
  template: `
    <app-ui-autocomplete [options]="options" [formControl]="partyCtrl" testId="ac" />
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class AutocompleteHostComponent {
  readonly options: readonly UiAutocompleteOption[] = [
    { value: 'cust-1', label: 'Aarav Mehta', meta: 'MH' },
    { value: 'cust-2', label: 'Priya Nair', meta: 'KA' },
    { value: 'kar-1', label: 'Ramesh Sonar', meta: 'Karigar' },
  ];
  readonly partyCtrl = new FormControl('', { nonNullable: true });
}

describe('UiAutocompleteComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AutocompleteHostComponent],
      providers: [provideExperimentalZonelessChangeDetection()],
    }).compileComponents();
  });

  it('filters options and selects via keyboard navigation', async () => {
    const fixture = TestBed.createComponent(AutocompleteHostComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    const input = element.querySelector('[data-testid="ac"]') as HTMLInputElement;

    input.dispatchEvent(new FocusEvent('focus'));
    input.value = 'Priya';
    input.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', cancelable: true }));
    fixture.detectChanges();

    expect(fixture.componentInstance.partyCtrl.value).toBe('cust-2');
    expect(input.value).toBe('Priya Nair');
  });
});
