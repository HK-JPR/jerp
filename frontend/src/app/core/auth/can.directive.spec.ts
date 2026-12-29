import { ChangeDetectionStrategy, Component, inject, provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { PrototypeSessionStore } from '../prototype/prototype-session.store';
import { CanDirective } from './can.directive';

@Component({
  selector: 'app-can-test-host',
  standalone: true,
  imports: [CanDirective],
  template: `
    <div *appCan="'cost.view'" data-testid="cost-secret">Secret Cost</div>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class TestHostComponent {
  readonly store = inject(PrototypeSessionStore);
}

describe('CanDirective', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [TestHostComponent],
      providers: [provideExperimentalZonelessChangeDetection()],
    }).compileComponents();
  });

  it('shows and hides protected element reactively based on permissions', async () => {
    const fixture = TestBed.createComponent(TestHostComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="cost-secret"]')).not.toBeNull();

    fixture.componentInstance.store.setRole('salesperson');
    fixture.detectChanges();
    await fixture.whenStable();

    expect(element.querySelector('[data-testid="cost-secret"]')).toBeNull();
  });
});
