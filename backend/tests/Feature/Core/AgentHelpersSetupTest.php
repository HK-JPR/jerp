<?php

declare(strict_types=1);

use Laravel\Boost\Console\StartCommand;
use Symfony\Component\Process\Process;

it('installs laravel boost and registers the boost:mcp command outside test mode', function (): void {
    expect(class_exists(StartCommand::class))->toBeTrue()
        ->and(config('boost.agents.antigravity.mcp_config_path'))
        ->toBe('../.agents/plugins/jewellery-erp-mcp/mcp_config.json')
        ->and(config('boost.agents.claude_code.mcp_config_path'))
        ->toBe('../.mcp.json')
        ->and(config('boost.skills.exclude'))
        ->toContain('tailwindcss-development');

    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true, 512, JSON_THROW_ON_ERROR);
    expect($composer['require-dev'] ?? [])->toHaveKey('laravel/boost');

    $process = new Process(
        [PHP_BINARY, base_path('artisan'), 'boost:mcp', '--help'],
        base_path(),
        ['APP_ENV' => 'local', 'APP_DEBUG' => 'true'],
    );
    $process->run();

    expect($process->isSuccessful())->toBeTrue()
        ->and($process->getOutput())->toContain('boost:mcp');
});

it('configures boost in backend with mcp and on-demand skills only', function (): void {
    $boostConfigPath = base_path('boost.json');
    $repoRoot = dirname(base_path());

    expect($boostConfigPath)->toBeFile();

    $boostConfig = json_decode((string) file_get_contents($boostConfigPath), true, 512, JSON_THROW_ON_ERROR);

    expect($boostConfig)->toBeArray()
        ->and($boostConfig['guidelines'] ?? null)->toBeFalse()
        ->and($boostConfig['mcp'] ?? null)->toBeTrue()
        ->and($boostConfig['cloud'] ?? null)->toBeFalse()
        ->and($boostConfig['agents'] ?? [])->toBe(['antigravity', 'claude_code']);

    foreach (['infer-conventions', 'laravel-best-practices', 'testing-best-practices'] as $skill) {
        expect($repoRoot.'/.agents/skills/'.$skill.'/SKILL.md')->toBeFile()
            ->and($repoRoot.'/.claude/skills/'.$skill.'/SKILL.md')->toBeFile();
    }

    expect($repoRoot.'/.agents/skills/tailwindcss-development')->not->toBeDirectory()
        ->and($repoRoot.'/.claude/skills/tailwindcss-development')->not->toBeDirectory();
});

it('configures portable repo-level mcp servers for claude code and antigravity', function (): void {
    $repoRoot = dirname(base_path());

    $claudeMcpPath = $repoRoot.'/.mcp.json';
    $pluginManifestPath = $repoRoot.'/.agents/plugins/jewellery-erp-mcp/plugin.json';
    $pluginMcpPath = $repoRoot.'/.agents/plugins/jewellery-erp-mcp/mcp_config.json';

    expect($claudeMcpPath)->toBeFile()
        ->and($pluginManifestPath)->toBeFile()
        ->and($pluginMcpPath)->toBeFile();

    $pluginManifest = json_decode((string) file_get_contents($pluginManifestPath), true, 512, JSON_THROW_ON_ERROR);
    expect($pluginManifest['name'] ?? null)->toBe('jewellery-erp-mcp');

    foreach ([$claudeMcpPath, $pluginMcpPath] as $configPath) {
        $raw = (string) file_get_contents($configPath);
        $config = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        expect($config)->toHaveKey('mcpServers.laravel-boost')
            ->and($config)->toHaveKey('mcpServers.angular-cli');

        $angularArgs = implode(' ', $config['mcpServers']['angular-cli']['args'] ?? []);
        expect($angularArgs)->toContain('@angular/cli@21')
            ->and($angularArgs)->toContain('mcp');

        expect($raw)->not->toMatch('/[A-Za-z]:\\\\|\/Users\/|\/home\//');
    }
});

it('keeps project rules intact and total always-on rules compact', function (): void {
    $repoRoot = dirname(base_path());

    $rootAgents = $repoRoot.'/AGENTS.md';
    $rootClaude = $repoRoot.'/CLAUDE.md';

    expect($rootAgents)->toBeFile()
        ->and($rootClaude)->toBeFile()
        ->and($repoRoot.'/backend/AGENTS.md')->not->toBeFile()
        ->and($repoRoot.'/backend/CLAUDE.md')->not->toBeFile();

    $agentsContent = (string) file_get_contents($rootAgents);
    $claudeContent = (string) file_get_contents($rootClaude);

    expect($agentsContent)->toContain('## Rules that must never be broken')
        ->and($agentsContent)->toContain('Before adding any package')
        ->and($claudeContent)->toContain('@AGENTS.md');

    $totalBytes = strlen($agentsContent) + strlen($claudeContent);
    expect($totalBytes)->toBeLessThan(6000);
});
