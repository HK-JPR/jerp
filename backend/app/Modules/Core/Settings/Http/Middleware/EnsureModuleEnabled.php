<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Middleware;

use App\Modules\Core\Settings\Services\SettingService;
use App\Support\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks API access when an optional module is switched off in settings (docs/06-configuration.md).
 */
final class EnsureModuleEnabled
{
    public function __construct(
        private readonly SettingService $settingService,
    ) {
    }

    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! $this->settingService->isModuleEnabled($module)) {
            throw ApiException::forbidden(
                "The '{$module}' module is currently disabled.",
                'MODULE_DISABLED',
            );
        }

        return $next($request);
    }
}
