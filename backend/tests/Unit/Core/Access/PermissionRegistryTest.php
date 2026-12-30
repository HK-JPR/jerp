<?php

declare(strict_types=1);

use App\Modules\Core\Access\Support\PermissionRegistry;

it('registers valid module.entity.action permissions and all 8 special permissions without duplicates', function (): void {
    $all = PermissionRegistry::allPermissionNames();
    $specials = PermissionRegistry::specialPermissionNames();
    $expectedSpecials = [
        'cost.view',
        'margin.view',
        'price.override',
        'discount.limit',
        'entry.backdate',
        'party.balance.all',
        'accounts.consolidated',
        'tag.weight.manual',
    ];

    expect(count($all))->toBe(count(array_unique($all)))
        ->and($specials)->toEqualCanonicalizing($expectedSpecials);

    foreach ($all as $permission) {
        if (in_array($permission, $expectedSpecials, true)) {
            continue;
        }

        $parts = explode('.', $permission);
        expect($parts)->toHaveCount(3)
            ->and(PermissionRegistry::ACTIONS)->toContain($parts[2]);
    }
});

it('defines all 9 default roles with Owner holding every permission and Auditor read/export only', function (): void {
    $roles = collect(PermissionRegistry::seedRoles())->keyBy('name');
    $expectedRoles = [
        'Owner',
        'Admin',
        'Store manager',
        'Sales',
        'Cashier',
        'Stock keeper',
        'Production manager',
        'Accountant',
        'Auditor',
    ];

    expect($roles->keys()->all())->toEqualCanonicalizing($expectedRoles)
        ->and($roles['Owner']['is_system'])->toBeTrue()
        ->and($roles['Owner']['permissions'])->toEqualCanonicalizing(PermissionRegistry::allPermissionNames())
        ->and($roles['Sales']['max_discount_percent'])->toBe('3.00');

    foreach ($roles['Auditor']['permissions'] as $perm) {
        $isReadExport = str_ends_with($perm, '.view') || str_ends_with($perm, '.export');
        $isReadSpecial = in_array($perm, ['cost.view', 'margin.view', 'party.balance.all', 'accounts.consolidated'], true);
        expect($isReadExport || $isReadSpecial)->toBeTrue();
    }
});
