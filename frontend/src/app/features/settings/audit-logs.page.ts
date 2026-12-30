import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { ColDef, ValueFormatterParams } from 'ag-grid-community';

import { extractApiError } from '../../core/auth/auth.model';
import { AuthStore } from '../../core/auth/auth.store';
import { CanDirective } from '../../core/auth/can.directive';
import { translate } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiDataTableComponent, UiDataTableState } from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import { AuditLogItem, AuditLogQuery } from './data/audit.model';
import { AuditService } from './data/audit.service';

interface DiffRow {
  readonly field: string;
  readonly oldValue: string;
  readonly newValue: string;
}

@Component({
  selector: 'app-audit-logs-page',
  standalone: true,
  imports: [
    CanDirective,
    ReactiveFormsModule,
    RouterLink,
    RouterLinkActive,
    TranslatePipe,
    UiAlertComponent,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiDataTableComponent,
    UiDialogComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
  ],
  templateUrl: './audit-logs.page.html',
  styleUrl: './audit-logs.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class AuditLogsPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly auditService = inject(AuditService);
  private readonly toastService = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly state = signal<UiDataTableState>('loading');
  readonly logs = signal<readonly AuditLogItem[]>([]);
  readonly totalCount = signal<number>(0);
  readonly selectedLog = signal<AuditLogItem | null>(null);
  readonly detailOpen = signal<boolean>(false);
  readonly exporting = signal<boolean>(false);

  readonly filterForm = this.fb.nonNullable.group({
    search: [''],
    action: [''],
    entity: [''],
    date_from: [''],
    date_to: [''],
  });

  readonly diffRows = computed<readonly DiffRow[]>(() => {
    const entry = this.selectedLog();
    if (!entry) {
      return [];
    }

    const oldMap = entry.old ?? {};
    const newMap = entry.new ?? {};
    const keys = new Set<string>([...Object.keys(oldMap), ...Object.keys(newMap)]);
    const sorted = [...keys].sort();

    return sorted.map((field) => ({
      field,
      oldValue: this.formatValue(oldMap[field]),
      newValue: this.formatValue(newMap[field]),
    }));
  });

  readonly columnDefs: readonly ColDef<AuditLogItem>[] = [
    {
      field: 'created_at',
      headerName: translate('audit.colTimestamp'),
      minWidth: 170,
      valueFormatter: (params: ValueFormatterParams<AuditLogItem, string>): string =>
        params.value ? params.value.replace('T', ' ').replace('Z', ' UTC') : '--',
    },
    {
      field: 'user',
      headerName: translate('audit.colActor'),
      minWidth: 160,
      valueFormatter: (params: ValueFormatterParams<AuditLogItem, AuditLogItem['user']>): string =>
        params.value ? params.value.name : translate('audit.systemActor'),
    },
    { field: 'action', headerName: translate('audit.colAction'), minWidth: 165 },
    { field: 'entity', headerName: translate('audit.colEntity'), maxWidth: 130 },
    {
      field: 'entity_id',
      headerName: translate('audit.colEntityId'),
      maxWidth: 110,
      valueFormatter: (params: ValueFormatterParams<AuditLogItem, string | null>): string =>
        params.value ?? '--',
    },
    {
      field: 'changed_fields',
      headerName: translate('audit.colChanges'),
      minWidth: 170,
      valueFormatter: (params: ValueFormatterParams<AuditLogItem, readonly string[]>): string => {
        const list = params.value ?? [];
        return list.length > 0 ? list.join(', ') : '--';
      },
    },
    {
      field: 'ip',
      headerName: translate('audit.colIp'),
      maxWidth: 135,
      valueFormatter: (params: ValueFormatterParams<AuditLogItem, string | null>): string =>
        params.value ?? '--',
    },
  ];

  ngOnInit(): void {
    if (!this.authStore.hasPermission('core.audit.view')) {
      this.state.set('no-permission');
      return;
    }

    void this.loadLogs();
  }

  async loadLogs(): Promise<void> {
    this.state.set('loading');
    try {
      const response = await this.auditService.list(this.buildQuery());
      this.logs.set(response.data);
      this.totalCount.set(response.meta.total);
      this.state.set(response.data.length === 0 ? 'empty' : 'ready');
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.state.set(parsed.status === 403 ? 'no-permission' : 'error');
    }
  }

  resetFilters(): void {
    this.filterForm.reset({
      search: '',
      action: '',
      entity: '',
      date_from: '',
      date_to: '',
    });
    void this.loadLogs();
  }

  onRowSelected(entry: AuditLogItem | null): void {
    this.selectedLog.set(entry);
    if (entry) {
      this.detailOpen.set(true);
    }
  }

  closeDetail(): void {
    this.detailOpen.set(false);
  }

  async exportCsv(): Promise<void> {
    if (this.exporting()) {
      return;
    }
    this.exporting.set(true);
    try {
      const blob = await this.auditService.exportCsv(this.buildQuery());
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = `audit-logs-${new Date().toISOString().slice(0, 10)}.csv`;
      anchor.click();
      URL.revokeObjectURL(url);
      this.toastService.show(translate('audit.exportSuccessToast'), 'success');
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      this.toastService.show(parsed.message, 'danger');
    } finally {
      this.exporting.set(false);
    }
  }

  detailTitle(): string {
    const entry = this.selectedLog();
    return entry
      ? translate('audit.detailTitle', { action: entry.action, id: String(entry.id) })
      : '';
  }

  countText(): string {
    return translate('audit.totalCount', { count: String(this.totalCount()) });
  }

  formatTimestamp(iso: string): string {
    return iso.replace('T', ' ').replace('Z', ' UTC');
  }

  private buildQuery(): AuditLogQuery {
    const raw = this.filterForm.getRawValue();
    return {
      per_page: 100,
      sort: '-created_at',
      search: raw.search,
      action: raw.action,
      entity: raw.entity,
      date_from: raw.date_from,
      date_to: raw.date_to,
    };
  }

  private formatValue(value: unknown): string {
    if (value === undefined || value === null) {
      return '--';
    }
    if (typeof value === 'string') {
      return value;
    }
    if (typeof value === 'number' || typeof value === 'boolean') {
      return String(value);
    }
    return JSON.stringify(value);
  }
}
