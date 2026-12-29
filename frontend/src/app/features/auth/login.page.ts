import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';

import { extractApiError } from '../../core/auth/auth.model';
import { AuthStore } from '../../core/auth/auth.store';
import { translate } from '../../core/i18n/en';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { UiAlertComponent } from '../../shared/ui/alert/ui-alert.component';
import { UiButtonDirective } from '../../shared/ui/button/ui-button.directive';
import { UiCardComponent } from '../../shared/ui/card/ui-card.component';
import { UiCheckboxComponent } from '../../shared/ui/checkbox/ui-checkbox.component';
import { UiFieldComponent } from '../../shared/ui/field/ui-field.component';
import { UiInputDirective } from '../../shared/ui/field/ui-input.directive';
import { ToastService } from '../../shared/ui/toast/toast.service';

@Component({
  selector: 'app-login-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslatePipe,
    UiAlertComponent,
    UiButtonDirective,
    UiCardComponent,
    UiCheckboxComponent,
    UiFieldComponent,
    UiInputDirective,
  ],
  templateUrl: './login.page.html',
  styleUrl: './login.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class LoginPage {
  private readonly fb = inject(FormBuilder);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly toastService = inject(ToastService);
  readonly authStore = inject(AuthStore);

  readonly showPassword = signal<boolean>(false);
  readonly submitting = signal<boolean>(false);
  readonly step = signal<'credentials' | 'totp'>('credentials');
  readonly useRecoveryCode = signal<boolean>(false);
  readonly authErrorMessage = signal<string | null>(null);
  readonly noticeBanner = signal<'timeout' | 'unauthenticated' | null>(null);

  private readonly redirectTarget: string;

  readonly loginForm = this.fb.nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required]],
    remember: [false],
  });

  readonly totpForm = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
  });

  readonly recoveryForm = this.fb.nonNullable.group({
    recovery_code: ['', [Validators.required]],
  });

  constructor() {
    const query = this.route.snapshot.queryParamMap;
    const reason = query.get('reason') ?? this.authStore.sessionExpiredReason();
    if (reason === 'timeout') {
      this.noticeBanner.set('timeout');
    } else if (reason === 'unauthenticated') {
      this.noticeBanner.set('unauthenticated');
    }

    const rawRedirect = query.get('redirect') ?? '/';
    this.redirectTarget =
      rawRedirect.startsWith('/') && !rawRedirect.startsWith('//') ? rawRedirect : '/';

    if (this.authStore.twoFactorPending()) {
      this.step.set('totp');
    }
  }

  alreadySignedInTitle(): string {
    return translate('login.alreadySignedInTitle', {
      name: this.authStore.user()?.name ?? '',
    });
  }

  alreadySignedInBody(): string {
    return translate('login.alreadySignedInBody', {
      email: this.authStore.user()?.email ?? '',
    });
  }

  emailError(): string {
    const control = this.loginForm.controls.email;
    if (!control.touched && !control.dirty) {
      return '';
    }
    if (control.hasError('required')) {
      return translate('login.emailRequired');
    }
    if (control.hasError('email')) {
      return translate('login.emailInvalid');
    }
    return '';
  }

  passwordError(): string {
    const control = this.loginForm.controls.password;
    if (!control.touched && !control.dirty) {
      return '';
    }
    if (control.hasError('required')) {
      return translate('login.passwordRequired');
    }
    return '';
  }

  totpError(): string {
    const control = this.totpForm.controls.code;
    if (!control.touched && !control.dirty) {
      return '';
    }
    if (control.hasError('required')) {
      return translate('login.totpRequired');
    }
    if (control.hasError('pattern')) {
      return translate('login.totpInvalid');
    }
    return '';
  }

  recoveryError(): string {
    const control = this.recoveryForm.controls.recovery_code;
    if (!control.touched && !control.dirty) {
      return '';
    }
    if (control.hasError('required')) {
      return translate('login.recoveryRequired');
    }
    return '';
  }

  togglePasswordVisibility(): void {
    this.showPassword.update((visible) => !visible);
  }

  onRememberChange(checked: boolean): void {
    this.loginForm.controls.remember.setValue(checked);
  }

  toggleRecoveryMode(): void {
    this.useRecoveryCode.update((current) => !current);
    this.authErrorMessage.set(null);
    this.totpForm.reset();
    this.recoveryForm.reset();
  }

  backToCredentials(): void {
    this.step.set('credentials');
    this.useRecoveryCode.set(false);
    this.authErrorMessage.set(null);
    this.authStore.clearTwoFactorPending();
    this.totpForm.reset();
    this.recoveryForm.reset();
  }

  async submitCredentials(): Promise<void> {
    this.authErrorMessage.set(null);

    if (this.loginForm.invalid) {
      this.loginForm.markAllAsTouched();
      return;
    }

    this.submitting.set(true);
    try {
      const { email, password, remember } = this.loginForm.getRawValue();
      const outcome = await this.authStore.login({
        email: email.trim(),
        password,
        remember,
      });

      if (outcome === 'two_factor') {
        this.step.set('totp');
        this.useRecoveryCode.set(false);
        this.totpForm.reset();
        this.recoveryForm.reset();
        return;
      }

      await this.router.navigateByUrl(this.redirectTarget);
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.code === 'ACCOUNT_INACTIVE' || parsed.status === 403) {
        this.authErrorMessage.set(translate('login.accountInactive'));
      } else if (parsed.code === 'RATE_LIMITED' || parsed.status === 429) {
        this.authErrorMessage.set(translate('login.rateLimited'));
      } else if (parsed.status === 422) {
        const emailErr = parsed.fieldErrors['email']?.[0];
        this.authErrorMessage.set(emailErr ?? parsed.message ?? translate('login.invalidCredentials'));
      } else {
        this.authErrorMessage.set(translate('login.genericError'));
      }
    } finally {
      this.submitting.set(false);
    }
  }

  async submitTwoFactor(): Promise<void> {
    this.authErrorMessage.set(null);

    const recoveryMode = this.useRecoveryCode();
    if (recoveryMode) {
      if (this.recoveryForm.invalid) {
        this.recoveryForm.markAllAsTouched();
        return;
      }
    } else if (this.totpForm.invalid) {
      this.totpForm.markAllAsTouched();
      return;
    }

    this.submitting.set(true);
    try {
      const payload = recoveryMode
        ? { recovery_code: this.recoveryForm.controls.recovery_code.value.trim() }
        : { code: this.totpForm.controls.code.value.trim() };

      await this.authStore.verifyTwoFactor(payload);
      await this.router.navigateByUrl(this.redirectTarget);
    } catch (error: unknown) {
      const parsed = extractApiError(error);
      if (parsed.code === 'RATE_LIMITED' || parsed.status === 429) {
        this.authErrorMessage.set(translate('login.rateLimited'));
      } else {
        const fieldError =
          parsed.fieldErrors['code']?.[0] ?? parsed.fieldErrors['recovery_code']?.[0];
        this.authErrorMessage.set(fieldError ?? parsed.message);
      }
    } finally {
      this.submitting.set(false);
    }
  }

  async signOutExisting(): Promise<void> {
    await this.authStore.logout();
    this.toastService.show(translate('auth.signedOutToast'), 'neutral');
  }
}
