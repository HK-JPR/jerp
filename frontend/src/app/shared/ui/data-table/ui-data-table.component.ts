import { ChangeDetectionStrategy, Component, computed, input, output } from '@angular/core';
import { AgGridAngular } from 'ag-grid-angular';
import {
  CellStyleModule,
  ClientSideRowModelApiModule,
  ClientSideRowModelModule,
  ColDef,
  ColumnApiModule,
  ColumnAutoSizeModule,
  ModuleRegistry,
  NumberFilterModule,
  PaginationModule,
  QuickFilterModule,
  RowClickedEvent,
  RowSelectionModule,
  RowStyleModule,
  TextFilterModule,
  themeQuartz,
  ValidationModule,
} from 'ag-grid-community';

import { UiAlertComponent } from '../alert/ui-alert.component';
import { UiButtonDirective } from '../button/ui-button.directive';
import { UiEmptyStateComponent } from '../empty-state/ui-empty-state.component';
import { UiSkeletonComponent } from '../skeleton/ui-skeleton.component';

ModuleRegistry.registerModules([
  ClientSideRowModelModule,
  ClientSideRowModelApiModule,
  ColumnAutoSizeModule,
  ColumnApiModule,
  PaginationModule,
  RowSelectionModule,
  TextFilterModule,
  NumberFilterModule,
  QuickFilterModule,
  CellStyleModule,
  RowStyleModule,
  ValidationModule,
]);

export type UiDataTableState = 'ready' | 'loading' | 'empty' | 'error' | 'no-permission';

@Component({
  selector: 'app-ui-data-table',
  standalone: true,
  imports: [
    AgGridAngular,
    UiAlertComponent,
    UiButtonDirective,
    UiEmptyStateComponent,
    UiSkeletonComponent,
  ],
  template: `
    <div class="ui-data-table" [attr.data-state]="effectiveState()">
      @switch (effectiveState()) {
        @case ('loading') {
          <app-ui-skeleton [rows]="6" [ariaLabel]="loadingLabel()" />
        }
        @case ('no-permission') {
          <app-ui-alert tone="danger" [title]="noPermissionTitle()">
            <p class="ui-data-table__msg">{{ noPermissionBody() }}</p>
          </app-ui-alert>
        }
        @case ('error') {
          <app-ui-alert tone="danger" [title]="errorTitle()">
            <p class="ui-data-table__msg">{{ errorBody() }}</p>
            <button actions type="button" appUiButton variant="secondary" size="sm" (click)="retry.emit()">
              {{ retryLabel() }}
            </button>
          </app-ui-alert>
        }
        @case ('empty') {
          <app-ui-empty-state [title]="emptyTitle()" [description]="emptyBody()">
            <div actions>
              <ng-content select="[empty-actions]" />
            </div>
          </app-ui-empty-state>
        }
        @default {
          <div class="ui-data-table__frame">
            <ag-grid-angular
              class="ui-data-table__grid"
              [theme]="gridTheme"
              [rowData]="mutableRowData()"
              [columnDefs]="mutableColumnDefs()"
              [defaultColDef]="defaultColDef"
              [pagination]="pagination()"
              [paginationPageSize]="pageSize()"
              [paginationPageSizeSelector]="[10, 25, 50]"
              [quickFilterText]="quickFilterText()"
              [domLayout]="'autoHeight'"
              [rowHeight]="44"
              [headerHeight]="42"
              [suppressCellFocus]="false"
              (rowClicked)="onRowClicked($event)"
            />
          </div>
        }
      }
    </div>
  `,
  styles: `
    .ui-data-table {
      width: 100%;
    }
    .ui-data-table__frame {
      border-radius: var(--radius-sm);
      overflow: hidden;
      background: var(--surface-elevated);
    }
    .ui-data-table__grid {
      display: block;
      width: 100%;
    }
    .ui-data-table__msg {
      margin: 0;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UiDataTableComponent<TData extends object = Record<string, unknown>> {
  readonly rowData = input<readonly TData[]>([]);
  readonly columnDefs = input.required<readonly ColDef<TData>[]>();
  readonly state = input<UiDataTableState>('ready');
  readonly pagination = input<boolean>(true);
  readonly pageSize = input<number>(10);
  readonly quickFilterText = input<string>('');

  readonly loadingLabel = input<string>('Loading');
  readonly emptyTitle = input<string>('No records');
  readonly emptyBody = input<string>('');
  readonly errorTitle = input<string>('Error');
  readonly errorBody = input<string>('');
  readonly retryLabel = input<string>('Retry');
  readonly noPermissionTitle = input<string>('Access restricted');
  readonly noPermissionBody = input<string>('');

  readonly rowSelected = output<TData>();
  readonly retry = output<void>();

  readonly effectiveState = computed<UiDataTableState>(() => {
    const requested = this.state();
    if (requested !== 'ready') {
      return requested;
    }

    return this.rowData().length === 0 ? 'empty' : 'ready';
  });

  readonly mutableRowData = computed<TData[]>(() => [...this.rowData()]);
  readonly mutableColumnDefs = computed<ColDef<TData>[]>(() => [...this.columnDefs()]);

  readonly defaultColDef: ColDef<TData> = {
    sortable: true,
    resizable: true,
    filter: true,
    flex: 1,
    minWidth: 86,
  };

  readonly gridTheme = themeQuartz.withParams({
    accentColor: 'var(--accent)',
    backgroundColor: 'var(--surface-elevated)',
    borderColor: 'var(--border-subtle)',
    borderRadius: 8,
    cellHorizontalPaddingScale: 0.75,
    chromeBackgroundColor: 'var(--surface)',
    fontFamily: 'var(--font-sans)',
    fontSize: 13.5,
    foregroundColor: 'var(--text)',
    headerBackgroundColor: 'var(--surface)',
    headerFontWeight: 600,
    headerTextColor: 'var(--text-muted)',
    rowHoverColor: 'var(--accent-soft)',
    selectedRowBackgroundColor: 'var(--accent-soft)',
    wrapperBorderRadius: 8,
  });

  onRowClicked(event: RowClickedEvent<TData>): void {
    if (event.data) {
      this.rowSelected.emit(event.data);
    }
  }
}
