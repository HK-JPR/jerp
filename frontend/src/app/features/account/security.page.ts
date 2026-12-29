import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';

import { extractApiError, TwoFactorSetupData } from '../../core/auth/auth.model';
import { AuthStore } from '../../core/auth/auth.store';
import { translate, TranslationKey } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiBadgeComponent } from '../../shared/ui/badge/ui-badge.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { ConfirmService } from '../../shared/ui/confirm/confirm.service';
import { UiDialogComponent } from '../../shared/ui/dialog/ui-dialog.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { UiPageHeaderComponent } from '../../shared/ui/page-header/ui-page-header.component';
import { ToastService } from '../../shared/ui/toast/toast.service';

interface PasswordRuleCheck {
  readonly id: string;
  readonly labelKey: TranslationKey;
  readonly met: boolean;
}

@Component({
  selector: 'app-security-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    TranslatePipe,
    UiAlertComponent,
    UiBadgeComponent,
    UiButtonDirective,
    UiCardComponent,
    UiDialogComponent,
    UiFieldComponent,
    UiInputDirective,
    UiPageHeaderComponent,
  ],
  templateUrl: './security.page.html',
  styleUrl: './security.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SecurityPage {
  private readonly fb = inject(FormBuilder);
  private readonly router = inject(Router);
  private readonly confirmService = inject(ConfirmService);
  private readonly toastService = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly passwordSaving = signal<boolean>(false);
  readonly passwordErrorBanner = signal<string | null>(null);

  readonly twoFactorDialogOpen = signal<boolean>(false);
  readonly setupGenerating = signal<boolean>(false);
  readonly setupConfirming = signal<boolean>(false);
  readonly setupError = signal<string | null>(null);
  readonly setupData = signal<TwoFactorSetupData | null>(null);

  readonly disablingTwoFactor = signal<boolean>(false);
  readonly disableError = signal<string | null>(null);

  readonly passwordForm = this.fb.nonNullable.group({
    current_password: ['', [Validators.required]],
    password: ['', [Validators.required]],
    password_confirmation: ['', [Validators.required]],
  });

  readonly setupPasswordForm = this.fb.nonNullable.group({
    current_password: ['', [Validators.required]],
  });

  readonly confirmCodeForm = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
  });

  readonly disableForm = this.fb.nonNullable.group({
    current_password: ['', [Validators.required]],
  });

  private readonly newPasswordValue = toSignal(
    this.passwordForm.controls.password.valueChanges,
    { initialValue: '' },
  );

  private readonly confirmPasswordValue = toSignal(
    this.passwordForm.controls.password_confirmation.valueChanges,
    { initialValue: '' },
  );

  readonly passwordRules = computed<readonly PasswordRuleCheck[]>(() => {
    const value = this.newPasswordValue();
    return [
      { id: 'length', labelKey: 'security.ruleMinLength', met: value.length >= 10 },
      { id: 'upper', labelKey: 'security.ruleUppercase', met: /[A-Z]/.test(value) },
      { id: 'lower', labelKey: 'security.ruleLowercase', met: /[a-z]/.test(value) },
      { id: 'number', labelKey: 'security.ruleNumber', met: /\d/.test(value) },
      { id: 'symbol', labelKey: 'security.ruleSymbol', met: /[^A-Za-z0-9\s]/.test(value) },
    ];
  });

  readonly allPasswordRulesMet = computed<boolean>(() =>
    this.passwordRules().every((rule) => rule.met),
  );

  readonly passwordsMatch = computed<boolean>(
    () => this.newPasswordValue() !== '' && this.newPasswordValue() === this.confirmPasswordValue(),
  );

  idleLimitText(): string {
    return translate('security.idleLimitValue', {
      minutes: String(this.authStore.idleTimeoutMinutes()),
    });
  }

  currentPasswordError(): string {
    const ctrl = this.passwordForm.controls.current_password;
    if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
      return translate('security.currentPasswordRequired');
    }
    return '';
  }

  newPasswordError(): string {
    const ctrl = this.passwordForm.controls.password;
    if (!ctrl.touched && !ctrl.dirty) {
      return '';
    }
    if (ctrl.hasError('required')) {
      return translate('security.newPasswordRequired');
    }
    return '';
  }

  confirmPasswordError(): string {
    const ctrl = this.passwordForm.controls.password_confirmation;
    if (!ctrl.touched && !ctrl.dirty) {
      return '';
    }
    if (ctrl.value !== this.passwordForm.controls.password.value) {
      return translate('security.confirmPasswordMismatch');
    }
    return '';
  }

  setupPasswordError(): string {
    const ctrl = this.setupPasswordForm.controls.current_password;
    if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
      return translate('security.currentPasswordRequired');
    }
    return '';
  }

  confirmCodeError(): string {
    const ctrl = this.confirmCodeForm.controls.code;
    if (!ctrl.touched && !ctrl.dirty) {
      return '';
    }
    if (ctrl.hasError('required')) {
      return translate('login.totpRequired');
    }
    if (ctrl.hasError('pattern')) {
      return translate('login.totpInvalid');
    }
    return '';
  }

  disablePasswordError(): string {
    const ctrl = this.disableForm.controls.current_password;
    if ((ctrl.touched || ctrl.dirty) && ctrl.hasError('required')) {
      return translate('security.currentPasswordRequired');
    }
    return '';
  }

  async submitPasswordChange(): Promise<void> {
    this.passwordErrorBanner.set(null);
    if (
      this.passwordForm.invalid ||
      !this.allPasswordRulesMet() ||
      !this.passwordsMatch()
    ) {
      this.passwordForm.markAllAsTouched();
      return;
    }

    this.passwordSaving.set(true);
    try {
      await this.authStore.changePassword(this.passwordForm.getRawValue());
      this.passwordForm.reset();
      this.toastService.show(translate('security.passwordUpdatedToast'), 'success');
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      const fieldMsg =
        parsed.fieldErrors['current_password']?.[0] ??
        parsed.fieldErrors['password']?.[0];
      this.passwordErrorBanner.set(fieldMsg ?? parsed.message);
    } finally {
      this.passwordSaving.set(false);
    }
  }

  openTwoFactorSetup(): void {
    this.setupData.set(null);
    this.setupError.set(null);
    this.setupPasswordForm.reset();
    this.confirmCodeForm.reset();
    this.twoFactorDialogOpen.set(true);
  }

  closeTwoFactorSetup(): void {
    this.twoFactorDialogOpen.set(false);
    this.setupData.set(null);
    this.setupError.set(null);
  }

  async generateTwoFactorSecret(): Promise<void> {
    this.setupError.set(null);
    if (this.setupPasswordForm.invalid) {
      this.setupPasswordForm.markAllAsTouched();
      return;
    }

    this.setupGenerating.set(true);
    try {
      const data = await this.authStore.enableTwoFactor(
        this.setupPasswordForm.controls.current_password.value,
      );
      this.setupData.set(data);
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      const fieldMsg = parsed.fieldErrors['current_password']?.[0];
      this.setupError.set(fieldMsg ?? parsed.message);
    } finally {
      this.setupGenerating.set(false);
    }
  }

  async confirmTwoFactor(): Promise<void> {
    this.setupError.set(null);
    if (this.confirmCodeForm.invalid) {
      this.confirmCodeForm.markAllAsTouched();
      return;
    }

    this.setupConfirming.set(true);
    try {
      await this.authStore.confirmTwoFactor(this.confirmCodeForm.controls.code.value.trim());
      this.closeTwoFactorSetup();
      this.toastService.show(translate('security.twoFactorEnabledToast'), 'success');
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      const fieldMsg = parsed.fieldErrors['code']?.[0];
      this.setupError.set(fieldMsg ?? parsed.message);
    } finally {
      this.setupConfirming.set(false);
    }
  }

  async disableTwoFactor(): Promise<void> {
    this.disableError.set(null);
    if (this.disableForm.invalid) {
      this.disableForm.markAllAsTouched();
      return;
    }

    const accepted = await this.confirmService.confirm({
      title: translate('security.disableConfirmTitle'),
      message: translate('security.disableConfirmMessage'),
      confirmLabel: translate('security.disableConfirmAction'),
      tone: 'danger',
    });

    if (!accepted) {
      return;
    }

    this.disablingTwoFactor.set(true);
    try {
      await this.authStore.disableTwoFactor(this.disableForm.controls.current_password.value);
      this.disableForm.reset();
      this.toastService.show(translate('security.twoFactorDisabledToast'), 'neutral');
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      const fieldMsg = parsed.fieldErrors['current_password']?.[0];
      this.disableError.set(fieldMsg ?? parsed.message);
    } finally {
      this.disablingTwoFactor.set(false);
    }
  }

  async signOut(): Promise<void> {
    await this.authStore.logout();
    this.toastService.show(translate('auth.signedOutToast'), 'neutral');
    await this.router.navigate(['/login']);
  }
}
