import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { PrototypeSessionStore } from './prototype-session.store';

describe('PrototypeSessionStore', () => {
  let store: PrototypeSessionStore;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideExperimentalZonelessChangeDetection()],
    });
    store = TestBed.inject(PrototypeSessionStore);
  });

  it('defaults to owner with all 8 nav modules and cost.view', () => {
    expect(store.roleId()).toBe('owner');
    expect(store.canViewCost()).toBeTrue();
    expect(store.visibleNavItems().map((item) => item.id)).toEqual([
      'home',
      'sales',
      'purchase',
      'stock',
      'production',
      'accounts',
      'reports',
      'settings',
    ]);
  });

  it('hides restricted modules and cost.view when switched to salesperson', () => {
    store.setRole('salesperson');

    expect(store.canViewCost()).toBeFalse();
    expect(store.hasPermission('sales.invoice.create')).toBeTrue();
    expect(store.hasPermission('settings.view')).toBeFalse();
    expect(store.visibleNavItems().map((item) => item.id)).toEqual(['home', 'sales', 'stock']);
  });

  it('switches scope and toggles daily rates configured flag', () => {
    store.setScope('workshop-mfg');
    expect(store.activeScope().label).toBe('Workshop · Manufacturing');

    store.setRatesConfigured(false);
    expect(store.ratesConfigured()).toBeFalse();
  });
});
