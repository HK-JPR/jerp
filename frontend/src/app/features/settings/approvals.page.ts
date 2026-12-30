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
import { UiCheckboxComponent } from '../../shared/ui/checkbox/ui-checkbox.component';
import {
  UiDataTableComponent,
  UiDataTableState,
} from '../../shared/ui/data-table/ui-data-table.component';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { ToastService } from '../../shared/ui/toast/toast.service';
import { ApprovalItem } from './data/workflow.model';
import { WorkflowService } from './data/workflow.service';

@Component({
  selector: 'app-approvals-page',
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
    UiCheckboxComponent,
    UiDataTableComponent,
    UiDialogComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
  ],
  templateUrl: './approvals.page.html',
  styleUrl: './approvals.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ApprovalsPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly workflowService = inject(WorkflowService);
  private readonly toastService = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly tableState = signal<UiDataTableState>('loading');
  readonly rows = signal<readonly ApprovalItem[]>([]);
  readonly total = signal<number>(0);

  readonly filterForm = this.fb.nonNullable.group({
    search: [''],
    status: ['pending'],
    doc_type: [''],
    mine_only: [false],
  });

  // Review dialog
  readonly selected = signal<ApprovalItem | null>(null);
  readonly dialogOpen = signal<boolean>(false);
  readonly deciding = signal<boolean>(false);
  readonly decisionError = signal<string>('');
  readonly decisionForm = this.fb.nonNullable.group({
    note: [''],
  });

  readonly dialogTitle = computed<string>(() => {
    const item = this.selected();
    return translate('approvals.detailTitle', { id: String(item?.id ?? '') });
  });

  readonly docTypeOptions = [
    { key: 'sales_invoice', label: 'Sales Invoice' },
    { key: 'sales_return', label: 'Sales Return / Credit Note' },
    { key: 'wholesale_invoice', label: 'Wholesale Invoice' },
    { key: 'purchase_bill', label: 'Purchase Bill' },
    { key: 'stock_transfer', label: 'Stock Transfer' },
    { key: 'job_card', label: 'Job Card' },
    { key: 'voucher', label: 'Accounting Voucher' },
  ];

  readonly columnDefs: ColDef<ApprovalItem>[] = [
    {
      headerName: translate('approvals.colDoc'),
      minWidth: 190,
      flex: 1.3,
      valueGetter: (params) => {
        const doc = params.data?.document;
        if (!doc) {
          return `${translate('approvals.draftPrefix')}${params.data?.document_id ?? ''}`;
        }
        const ref = doc.number ?? `${translate('approvals.draftPrefix')}${doc.id}`;
        return `${doc.doc_type_label} · ${ref}`;
      },
    },
    {
      headerName: translate('approvals.colArea'),
      minWidth: 170,
      flex: 1,
      valueGetter: (params) => {
        const doc = params.data?.document;
        if (!doc) {
          return '—';
        }
        return `${doc.location_name ?? doc.location_code ?? ''} / ${doc.department_name ?? doc.department_code ?? ''}`;
      },
    },
    {
      field: 'required_role',
      headerName: translate('approvals.colRole'),
      minWidth: 150,
    },
    {
      field: 'requested_by_name',
      headerName: translate('approvals.colRequester'),
      minWidth: 150,
      valueFormatter: (params: ValueFormatterParams<ApprovalItem, string | undefined>) =>
        params.value || '—',
    },
    {
      field: 'requested_at',
      headerName: translate('approvals.colRequestedAt'),
      minWidth: 175,
      valueFormatter: (params: ValueFormatterParams<ApprovalItem, string>) =>
        params.value ? params.value.replace('T', ' ').replace('Z', ' UTC') : '—',
    },
    {
      field: 'status',
      headerName: translate('approvals.colStatus'),
      width: 125,
    },
  ];

  ngOnInit(): void {
    if (!this.authStore.hasPermission('core.approval.view')) {
      this.tableState.set('no-permission');
      return;
    }

    this.loadApprovals();
  }

  loadApprovals(): void {
    this.tableState.set('loading');
    const raw = this.filterForm.getRawValue();
    this.workflowService
      .listApprovals({
        search: raw.search.trim() || undefined,
        status: raw.status || undefined,
        doc_type: raw.doc_type || undefined,
        mine_only: raw.mine_only || undefined,
        per_page: 50,
      })
      .subscribe({
        next: (res) => {
          this.rows.set(res.data);
          this.total.set(res.meta.total);
          this.tableState.set(res.data.length === 0 ? 'empty' : 'ready');
        },
        error: (err: unknown) => {
          const parsed = extractApiError(err);
          this.tableState.set(parsed.status === 403 ? 'no-permission' : 'error');
        },
      });
  }

  resetFilters(): void {
    this.filterForm.reset({
      search: '',
      status: 'pending',
      doc_type: '',
      mine_only: false,
    });
    this.loadApprovals();
  }

  openApproval(item: ApprovalItem): void {
    this.selected.set(item);
    this.decisionForm.reset({ note: item.note ?? '' });
    this.decisionError.set('');
    this.dialogOpen.set(true);
  }

  closeDialog(): void {
    this.dialogOpen.set(false);
    this.decisionError.set('');
  }

  approveSelected(): void {
    const item = this.selected();
    if (!item || this.deciding()) {
      return;
    }

    this.deciding.set(true);
    this.decisionError.set('');
    const note = this.decisionForm.getRawValue().note;

    this.workflowService.approve(item.id, item.version, note).subscribe({
      next: () => {
        this.deciding.set(false);
        this.toastService.show(translate('approvals.approvedToast'), 'success');
        this.closeDialog();
        this.loadApprovals();
      },
      error: (err: unknown) => {
        this.deciding.set(false);
        const parsed = extractApiError(err);
        this.decisionError.set(parsed.message || translate('approvals.decideError'));
      },
    });
  }

  rejectSelected(): void {
    const item = this.selected();
    if (!item || this.deciding()) {
      return;
    }

    const note = this.decisionForm.getRawValue().note.trim();
    if (!note) {
      this.decisionError.set(translate('approvals.rejectNoteRequired'));
      return;
    }

    this.deciding.set(true);
    this.decisionError.set('');

    this.workflowService.reject(item.id, item.version, note).subscribe({
      next: () => {
        this.deciding.set(false);
        this.toastService.show(translate('approvals.rejectedToast'), 'success');
        this.closeDialog();
        this.loadApprovals();
      },
      error: (err: unknown) => {
        this.deciding.set(false);
        const parsed = extractApiError(err);
        this.decisionError.set(parsed.message || translate('approvals.decideError'));
      },
    });
  }

  formatConditionValue(value: string | boolean | null): string {
    if (value === null) {
      return '—';
    }
    return typeof value === 'boolean' ? String(value) : value;
  }

  statusTone(status: string): 'accent' | 'success' | 'danger' | 'neutral' {
    switch (status) {
      case 'approved':
        return 'success';
      case 'rejected':
        return 'danger';
      case 'pending':
        return 'accent';
      default:
        return 'neutral';
    }
  }
}
