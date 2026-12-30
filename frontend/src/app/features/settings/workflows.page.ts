import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule } from '@angular/forms';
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
import {
  WorkflowCondition,
  WorkflowConditionField,
  WorkflowDefinitionItem,
  WorkflowDefinitionPayload,
  WorkflowDocTypeSpec,
  WorkflowRegistryMetadata,
  WorkflowTransition,
} from './data/workflow.model';
import { WorkflowService } from './data/workflow.service';

interface EditableCondition {
  field: string;
  op: string;
  value: string;
  boolValue: boolean;
}

interface EditableTransition {
  from: string;
  to: string;
  action: string;
  permission: string;
  effects: string[];
  notifyText: string;
  hasApproval: boolean;
  approvalRole: string;
  conditions: EditableCondition[];
}

@Component({
  selector: 'app-workflows-page',
  standalone: true,
  imports: [
    CanDirective,
    FormsModule,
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
  templateUrl: './workflows.page.html',
  styleUrl: './workflows.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class WorkflowsPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly workflowService = inject(WorkflowService);
  private readonly toastService = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly registry = signal<WorkflowRegistryMetadata | null>(null);
  readonly tableState = signal<UiDataTableState>('loading');
  readonly rows = signal<readonly WorkflowDefinitionItem[]>([]);
  readonly total = signal<number>(0);

  readonly filterForm = this.fb.nonNullable.group({
    doc_type: [''],
    status: [''],
  });

  // Editor dialog state
  readonly dialogOpen = signal<boolean>(false);
  readonly editingItem = signal<WorkflowDefinitionItem | null>(null);
  readonly draftDocType = signal<string>('sales_invoice');
  readonly statusesText = signal<string>('draft, pending_approval, posted, cancelled');
  readonly transitions = signal<readonly EditableTransition[]>([]);
  readonly saving = signal<boolean>(false);
  readonly dialogError = signal<string>('');
  readonly dialogConflict = signal<boolean>(false);

  readonly canEdit = computed<boolean>(() => this.authStore.hasPermission('core.setting.edit'));
  readonly isReadOnly = computed<boolean>(() => {
    const item = this.editingItem();
    return !this.canEdit() || (item !== null && item.status === 'published');
  });

  readonly activeDocSpec = computed<WorkflowDocTypeSpec | null>(() => {
    const reg = this.registry();
    if (!reg) {
      return null;
    }
    return reg.doc_types.find((d) => d.key === this.draftDocType()) ?? null;
  });

  readonly dialogTitle = computed<string>(() => {
    const item = this.editingItem();
    if (item === null) {
      return translate('workflows.createTitle');
    }
    return item.status === 'published'
      ? `${translate('workflows.viewTitle')} — ${item.doc_type_label} v${item.version}`
      : `${translate('workflows.editTitle')} — ${item.doc_type_label} v${item.version}`;
  });

  readonly columnDefs: ColDef<WorkflowDefinitionItem>[] = [
    {
      field: 'doc_type_label',
      headerName: translate('workflows.colDocType'),
      minWidth: 190,
      flex: 1.3,
    },
    {
      field: 'version',
      headerName: translate('workflows.colVersion'),
      width: 100,
      valueFormatter: (params: ValueFormatterParams<WorkflowDefinitionItem, number>) =>
        params.value ? `v${params.value}` : '',
    },
    {
      field: 'status',
      headerName: translate('workflows.colStatus'),
      width: 130,
      valueFormatter: (params: ValueFormatterParams<WorkflowDefinitionItem, string>) =>
        params.value === 'published'
          ? translate('workflows.statusPublished')
          : translate('workflows.statusDraft'),
    },
    {
      headerName: translate('workflows.colTransitions'),
      width: 120,
      valueGetter: (params) => params.data?.definition.transitions.length ?? 0,
    },
    {
      headerName: translate('workflows.colRequiredEffects'),
      minWidth: 200,
      flex: 1.2,
      valueGetter: (params) => {
        const effects = params.data?.required_post_effects ?? [];
        return effects.length > 0 ? effects.join(', ') : translate('workflows.noEffectsRequired');
      },
    },
    {
      field: 'published_at',
      headerName: translate('workflows.colPublishedAt'),
      minWidth: 170,
      valueFormatter: (params: ValueFormatterParams<WorkflowDefinitionItem, string | null>) =>
        params.value ? params.value.replace('T', ' ').replace('Z', ' UTC') : '—',
    },
    {
      field: 'published_by_name',
      headerName: translate('workflows.colPublishedBy'),
      minWidth: 140,
      valueFormatter: (params: ValueFormatterParams<WorkflowDefinitionItem, string | null>) =>
        params.value || '—',
    },
  ];

  ngOnInit(): void {
    if (!this.authStore.hasPermission('core.setting.view')) {
      this.tableState.set('no-permission');
      return;
    }

    this.workflowService.getRegistry().subscribe({
      next: (meta) => {
        this.registry.set(meta);
        this.loadWorkflows();
      },
      error: () => {
        this.tableState.set('error');
      },
    });
  }

  loadWorkflows(): void {
    this.tableState.set('loading');
    const raw = this.filterForm.getRawValue();
    this.workflowService
      .listWorkflows({
        doc_type: raw.doc_type || undefined,
        status: raw.status || undefined,
        per_page: 100,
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
    this.filterForm.reset({ doc_type: '', status: '' });
    this.loadWorkflows();
  }

  openCreateDraft(): void {
    const reg = this.registry();
    const defaultDocType = reg?.doc_types[0]?.key ?? 'sales_invoice';
    this.editingItem.set(null);
    this.draftDocType.set(defaultDocType);
    this.statusesText.set('draft, pending_approval, posted, cancelled');
    this.dialogError.set('');
    this.dialogConflict.set(false);
    this.transitions.set(this.buildDefaultTransitions(defaultDocType));
    this.dialogOpen.set(true);
  }

  openWorkflow(item: WorkflowDefinitionItem): void {
    this.editingItem.set(item);
    this.draftDocType.set(item.doc_type);
    this.statusesText.set(item.definition.statuses.join(', '));
    this.dialogError.set('');
    this.dialogConflict.set(false);
    this.transitions.set(item.definition.transitions.map((t) => this.toEditableTransition(item.doc_type, t)));
    this.dialogOpen.set(true);
  }

  closeDialog(): void {
    this.dialogOpen.set(false);
    this.dialogError.set('');
    this.dialogConflict.set(false);
  }

  onDocTypeChange(docType: string): void {
    this.draftDocType.set(docType);
    if (this.editingItem() === null) {
      this.transitions.set(this.buildDefaultTransitions(docType));
    }
  }

  isEffectRequired(effect: string): boolean {
    return this.activeDocSpec()?.required_post_effects.includes(effect) ?? false;
  }

  toggleEffect(index: number, effect: string, checked: boolean): void {
    if (this.isReadOnly()) {
      return;
    }
    this.transitions.update((list) =>
      list.map((t, i) => {
        if (i !== index) {
          return t;
        }
        if (this.isEffectLockedForTransition(t, effect)) {
          return t;
        }
        const nextEffects = checked
          ? Array.from(new Set([...t.effects, effect]))
          : t.effects.filter((e) => e !== effect);
        return { ...t, effects: nextEffects };
      }),
    );
  }

  isEffectLockedForTransition(t: EditableTransition, effect: string): boolean {
    const isRequired = this.isEffectRequired(effect);
    return isRequired && (t.to === 'posted' || (t.from === 'posted' && t.to === 'cancelled' && t.action === 'cancel'));
  }

  updateTransitionField(
    index: number,
    patch: Partial<EditableTransition>,
  ): void {
    this.transitions.update((list) =>
      list.map((t, i) => (i === index ? { ...t, ...patch } : t)),
    );
  }

  addTransition(): void {
    const defaultPerm = this.registry()?.permissions[0] ?? 'sales.invoice.create';
    this.transitions.update((list) => [
      ...list,
      {
        from: 'draft',
        to: 'posted',
        action: 'post',
        permission: defaultPerm,
        effects: [...(this.activeDocSpec()?.required_post_effects ?? [])],
        notifyText: '',
        hasApproval: false,
        approvalRole: this.registry()?.roles[0] ?? 'Store manager',
        conditions: [],
      },
    ]);
  }

  removeTransition(index: number): void {
    this.transitions.update((list) => list.filter((_, i) => i !== index));
  }

  toggleApproval(index: number, enabled: boolean): void {
    const firstField = this.activeDocSpec()?.condition_fields[0];
    this.transitions.update((list) =>
      list.map((t, i) => {
        if (i !== index) {
          return t;
        }
        return {
          ...t,
          hasApproval: enabled,
          approvalRole: t.approvalRole || this.registry()?.roles[0] || 'Store manager',
          conditions:
            enabled && t.conditions.length === 0 && firstField
              ? [
                  {
                    field: firstField.key,
                    op: firstField.type === 'decimal' ? '>' : '=',
                    value: firstField.type === 'decimal' ? '5.00' : '',
                    boolValue: true,
                  },
                ]
              : t.conditions,
        };
      }),
    );
  }

  addCondition(transitionIndex: number): void {
    const firstField = this.activeDocSpec()?.condition_fields[0];
    if (!firstField) {
      return;
    }
    this.transitions.update((list) =>
      list.map((t, i) =>
        i !== transitionIndex
          ? t
          : {
              ...t,
              conditions: [
                ...t.conditions,
                {
                  field: firstField.key,
                  op: firstField.type === 'decimal' ? '>' : '=',
                  value: firstField.type === 'decimal' ? '5.00' : '',
                  boolValue: true,
                },
              ],
            },
      ),
    );
  }

  removeCondition(transitionIndex: number, condIndex: number): void {
    this.transitions.update((list) =>
      list.map((t, i) =>
        i !== transitionIndex
          ? t
          : { ...t, conditions: t.conditions.filter((_, ci) => ci !== condIndex) },
      ),
    );
  }

  updateCondition(
    transitionIndex: number,
    condIndex: number,
    patch: Partial<EditableCondition>,
  ): void {
    this.transitions.update((list) =>
      list.map((t, i) => {
        if (i !== transitionIndex) {
          return t;
        }
        return {
          ...t,
          conditions: t.conditions.map((c, ci) => (ci === condIndex ? { ...c, ...patch } : c)),
        };
      }),
    );
  }

  conditionFieldSpec(fieldKey: string): WorkflowConditionField | undefined {
    return this.activeDocSpec()?.condition_fields.find((f) => f.key === fieldKey);
  }

  operatorsForField(fieldKey: string): readonly string[] {
    const spec = this.conditionFieldSpec(fieldKey);
    const reg = this.registry();
    if (!reg) {
      return ['='];
    }
    return spec?.type === 'decimal' ? reg.operators : reg.equality_operators;
  }

  saveDraft(): void {
    if (this.saving()) {
      return;
    }

    this.saving.set(true);
    this.dialogError.set('');
    this.dialogConflict.set(false);

    const payload = this.buildPayload();
    const editing = this.editingItem();

    const obs = editing
      ? this.workflowService.updateDraft(editing.id, payload, editing.lock_version)
      : this.workflowService.createDraft(this.draftDocType(), payload);

    obs.subscribe({
      next: (saved) => {
        this.saving.set(false);
        this.editingItem.set(saved);
        this.toastService.show(translate('workflows.savedToast'), 'success');
        this.loadWorkflows();
      },
      error: (err: unknown) => {
        this.saving.set(false);
        const parsed = extractApiError(err);
        this.dialogConflict.set(parsed.status === 409);
        this.dialogError.set(parsed.message || translate('workflows.saveError'));
      },
    });
  }

  publishCurrent(): void {
    const editing = this.editingItem();
    if (!editing || this.saving()) {
      return;
    }

    this.saving.set(true);
    this.dialogError.set('');
    this.dialogConflict.set(false);

    this.workflowService.publishWorkflow(editing.id, editing.lock_version).subscribe({
      next: (published) => {
        this.saving.set(false);
        this.editingItem.set(published);
        this.toastService.show(translate('workflows.publishedToast'), 'success');
        this.loadWorkflows();
        this.closeDialog();
      },
      error: (err: unknown) => {
        this.saving.set(false);
        const parsed = extractApiError(err);
        this.dialogConflict.set(parsed.status === 409);
        this.dialogError.set(parsed.message || translate('workflows.saveError'));
      },
    });
  }

  cloneCurrent(): void {
    const editing = this.editingItem();
    if (!editing || this.saving()) {
      return;
    }

    this.saving.set(true);
    this.dialogError.set('');

    this.workflowService.cloneWorkflow(editing.id).subscribe({
      next: (cloned) => {
        this.saving.set(false);
        this.toastService.show(translate('workflows.clonedToast'), 'success');
        this.loadWorkflows();
        this.openWorkflow(cloned);
      },
      error: (err: unknown) => {
        this.saving.set(false);
        const parsed = extractApiError(err);
        this.dialogError.set(parsed.message || translate('workflows.saveError'));
      },
    });
  }

  reloadLatest(): void {
    this.loadWorkflows();
    this.closeDialog();
  }

  private buildPayload(): WorkflowDefinitionPayload {
    const statuses = this.statusesText()
      .split(',')
      .map((s) => s.trim())
      .filter((s) => s.length > 0);

    const transitions: WorkflowTransition[] = this.transitions().map((t) => {
      const notify = t.notifyText
        .split(',')
        .map((n) => n.trim())
        .filter((n) => n.length > 0);

      const conditions: WorkflowCondition[] = t.conditions.map((c) => {
        const spec = this.conditionFieldSpec(c.field);
        return {
          field: c.field,
          op: c.op,
          value: spec?.type === 'boolean' ? c.boolValue : c.value.trim(),
        };
      });

      const base: WorkflowTransition = {
        from: t.from.trim(),
        to: t.to.trim(),
        action: t.action.trim(),
        permission: t.permission.trim(),
        effects: [...t.effects],
        notify,
        approval: t.hasApproval ? { role: t.approvalRole, when: conditions } : null,
      };
      return base;
    });

    return {
      doc_type: this.draftDocType(),
      statuses,
      transitions,
    };
  }

  private buildDefaultTransitions(docType: string): EditableTransition[] {
    const spec = this.registry()?.doc_types.find((d) => d.key === docType);
    const reqEffects = spec ? [...spec.required_post_effects] : [];
    const basePerm = spec?.approve_permission?.replace('.approve', '') ?? 'sales.invoice';
    const allPerms = this.registry()?.permissions ?? [];
    const createPerm = allPerms.includes(`${basePerm}.create`)
      ? `${basePerm}.create`
      : allPerms[0] ?? 'sales.invoice.create';
    const cancelPerm = allPerms.includes(`${basePerm}.cancel`)
      ? `${basePerm}.cancel`
      : createPerm;

    return [
      {
        from: 'draft',
        to: 'posted',
        action: 'post',
        permission: createPerm,
        effects: [...reqEffects],
        notifyText: '',
        hasApproval: false,
        approvalRole: this.registry()?.roles[0] ?? 'Store manager',
        conditions: [],
      },
      {
        from: 'posted',
        to: 'cancelled',
        action: 'cancel',
        permission: cancelPerm,
        effects: [...reqEffects],
        notifyText: '',
        hasApproval: false,
        approvalRole: this.registry()?.roles[0] ?? 'Store manager',
        conditions: [],
      },
    ];
  }

  private toEditableTransition(docType: string, t: WorkflowTransition): EditableTransition {
    const spec = this.registry()?.doc_types.find((d) => d.key === docType);
    const conditions: EditableCondition[] = (t.approval?.when ?? []).map((c) => {
      const fieldType = spec?.condition_fields.find((f) => f.key === c.field)?.type;
      return {
        field: c.field,
        op: c.op,
        value: typeof c.value === 'string' ? c.value : '',
        boolValue: fieldType === 'boolean' ? Boolean(c.value) : true,
      };
    });

    return {
      from: t.from,
      to: t.to,
      action: t.action,
      permission: t.permission,
      effects: [...t.effects],
      notifyText: t.notify.join(', '),
      hasApproval: Boolean(t.approval),
      approvalRole: t.approval?.role ?? (this.registry()?.roles[0] ?? 'Store manager'),
      conditions,
    };
  }
}
