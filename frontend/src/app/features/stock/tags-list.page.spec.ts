import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { EN_MESSAGES } from '../../core/i18n/en';
import { PrototypeSessionStore } from '../../core/prototype/prototype-session.store';
import { TagsPrototypeService } from './data/tags-prototype.service';
import { TagsListPage } from './tags-list.page';

describe('TagsListPage & TagsPrototypeService', () => {
  let service: TagsPrototypeService;
  let store: PrototypeSessionStore;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [TagsListPage],
      providers: [provideExperimentalZonelessChangeDetection(), provideRouter([])],
    }).compileComponents();

    service = TestBed.inject(TagsPrototypeService);
    store = TestBed.inject(PrototypeSessionStore);
  });

  it('omits costValue keys completely when cost.view is false', () => {
    const withCost = service.getTagsForScope('main-retail', true);
    const withoutCost = service.getTagsForScope('main-retail', false);

    expect(withCost.length).toBeGreaterThan(0);
    expect(withCost[0]?.costValue).toBeDefined();
    expect(withoutCost[0]?.costValue).toBeUndefined();
    expect('costValue' in (withoutCost[0] ?? {})).toBeFalse();
  });

  it('hides cost column for salesperson and shows no-permission state for no_access role', async () => {
    const fixture = TestBed.createComponent(TagsListPage);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.componentInstance.columnDefs().some((col) => col.field === 'costValue')).toBeTrue();

    store.setRole('salesperson');
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.componentInstance.columnDefs().some((col) => col.field === 'costValue')).toBeFalse();
    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="stock-cost-hidden-badge"]')?.textContent).toContain(
      EN_MESSAGES['stock.costHiddenHint'],
    );

    store.setRole('no_access');
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.componentInstance.effectiveTableState()).toBe('no-permission');
    expect(element.querySelector('[data-state="no-permission"]')).not.toBeNull();
  });

  it('filters rows by search query and supports loading, empty, and error view states', async () => {
    const fixture = TestBed.createComponent(TagsListPage);
    fixture.detectChanges();
    await fixture.whenStable();

    const page = fixture.componentInstance;
    page.filterForm.controls.search.setValue('TAG-1002');
    fixture.detectChanges();

    expect(page.filteredTags().map((row) => row.tagCode)).toEqual(['TAG-1002']);

    page.viewState.set('loading');
    fixture.detectChanges();
    expect((fixture.nativeElement as HTMLElement).querySelector('[data-state="loading"]')).not.toBeNull();

    page.viewState.set('error');
    fixture.detectChanges();
    expect((fixture.nativeElement as HTMLElement).querySelector('[data-state="error"]')).not.toBeNull();

    page.viewState.set('empty');
    fixture.detectChanges();
    expect((fixture.nativeElement as HTMLElement).querySelector('[data-state="empty"]')).not.toBeNull();
  });
});
