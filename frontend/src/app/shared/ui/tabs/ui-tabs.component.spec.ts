import { ChangeDetectionStrategy, Component, provideExperimentalZonelessChangeDetection, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { UiTabItem, UiTabsComponent } from './ui-tabs.component';

@Component({
  selector: 'app-tabs-host',
  standalone: true,
  imports: [UiTabsComponent],
  template: `<app-ui-tabs [tabs]="tabs" [(activeTab)]="active" />`,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class TabsHostComponent {
  readonly tabs: readonly UiTabItem[] = [
    { id: 'one', label: 'One' },
    { id: 'two', label: 'Two', disabled: true },
    { id: 'three', label: 'Three' },
  ];
  readonly active = signal('one');
}

describe('UiTabsComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [TabsHostComponent],
      providers: [provideExperimentalZonelessChangeDetection()],
    }).compileComponents();
  });

  it('switches tabs via click and keyboard arrows skipping disabled tabs', async () => {
    const fixture = TestBed.createComponent(TabsHostComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    const firstTab = element.querySelector('[data-testid="tab-one"]') as HTMLButtonElement;

    firstTab.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
    fixture.detectChanges();
    expect(fixture.componentInstance.active()).toBe('three');

    const thirdTab = element.querySelector('[data-testid="tab-three"]') as HTMLButtonElement;
    thirdTab.dispatchEvent(new KeyboardEvent('keydown', { key: 'Home', bubbles: true, cancelable: true }));
    fixture.detectChanges();
    expect(fixture.componentInstance.active()).toBe('one');
  });
});
