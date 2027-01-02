<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Policies\RolePolicy;
use App\Modules\Core\Access\Policies\UserPolicy;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Audit\Policies\AuditLogPolicy;
use App\Modules\Core\Documents\Models\Approval;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Documents\Policies\ApprovalPolicy;
use App\Modules\Core\Documents\Policies\WorkflowDefinitionPolicy;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Organization\Policies\CompanyPolicy;
use App\Modules\Core\Organization\Policies\DepartmentPolicy;
use App\Modules\Core\Organization\Policies\LocationPolicy;
use App\Modules\Core\Settings\Models\NumberSeries;
use App\Modules\Core\Settings\Models\Setting;
use App\Modules\Core\Settings\Policies\NumberSeriesPolicy;
use App\Modules\Core\Settings\Policies\SettingPolicy;
use App\Modules\Inventory\Console\Commands\CheckStockIntegrityCommand;
use App\Modules\Masters\Models\Category;
use App\Modules\Masters\Models\ChargeChart;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Models\MetalRate;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\PaymentMode;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Models\Stone;
use App\Modules\Masters\Models\TaxCode;
use App\Modules\Masters\Policies\CategoryPolicy;
use App\Modules\Masters\Policies\ChargeChartPolicy;
use App\Modules\Masters\Policies\ItemPolicy;
use App\Modules\Masters\Policies\MetalPolicy;
use App\Modules\Masters\Policies\MetalRatePolicy;
use App\Modules\Masters\Policies\PartyPolicy;
use App\Modules\Masters\Policies\PaymentModePolicy;
use App\Modules\Masters\Policies\PurityPolicy;
use App\Modules\Masters\Policies\StonePolicy;
use App\Modules\Masters\Policies\TaxCodePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ScopeContextHolder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Location::class, LocationPolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(NumberSeries::class, NumberSeriesPolicy::class);
        Gate::policy(WorkflowDefinition::class, WorkflowDefinitionPolicy::class);
        Gate::policy(Approval::class, ApprovalPolicy::class);
        Gate::policy(Metal::class, MetalPolicy::class);
        Gate::policy(Purity::class, PurityPolicy::class);
        Gate::policy(TaxCode::class, TaxCodePolicy::class);
        Gate::policy(ChargeChart::class, ChargeChartPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Item::class, ItemPolicy::class);
        Gate::policy(Stone::class, StonePolicy::class);
        Gate::policy(PaymentMode::class, PaymentModePolicy::class);
        Gate::policy(Party::class, PartyPolicy::class);
        Gate::policy(MetalRate::class, MetalRatePolicy::class);

        $this->commands([
            CheckStockIntegrityCommand::class,
        ]);

        Password::defaults(function (): Password {
            $rule = Password::min((int) config('security.password.min_length', 10));

            if ((bool) config('security.password.require_mixed_case', true)) {
                $rule = $rule->mixedCase();
            }

            if ((bool) config('security.password.require_numbers', true)) {
                $rule = $rule->numbers();
            }

            if ((bool) config('security.password.require_symbols', true)) {
                $rule = $rule->symbols();
            }

            if ((bool) config('security.password.check_uncompromised', false)) {
                $rule = $rule->uncompromised();
            }

            return $rule;
        });

        RateLimiter::for('login', static function (Request $request): Limit {
            $maxAttempts = (int) config('security.auth.login_rate_limit_per_minute', 5);
            $email = Str::transliterate(Str::lower($request->string('email')->toString()));

            return Limit::perMinute($maxAttempts)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('two-factor', static function (Request $request): Limit {
            $maxAttempts = (int) config('security.auth.two_factor_rate_limit_per_minute', 5);
            $challengeUserId = $request->hasSession()
                ? (string) $request->session()->get('auth.two_factor.user_id', 'guest')
                : 'guest';

            return Limit::perMinute($maxAttempts)->by($challengeUserId.'|'.$request->ip());
        });
    }
}
