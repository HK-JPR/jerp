<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Models\UserScope;
use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use App\Modules\Core\Access\Scope\ScopedByArea;
use App\Modules\Core\Access\Scope\ScopeQueryHelper;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Support\Exceptions\ApiException;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('rejects unauthenticated and unauthorized user scope management requests', function (): void {
    $this->seed(AccessSeeder::class);
    $target = User::factory()->create(['is_active' => true]);

    $this->getJson("/api/v1/users/{$target->id}/scopes")->assertUnauthorized();
    $this->putJson("/api/v1/users/{$target->id}/scopes", ['version' => 1, 'scopes' => []])->assertUnauthorized();
    $this->getJson('/api/v1/auth/scopes')->assertUnauthorized();
    $this->putJson('/api/v1/auth/scope', ['location_id' => null, 'department_id' => null])->assertUnauthorized();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $this->actingAs($sales)
        ->getJson("/api/v1/users/{$target->id}/scopes")
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $this->actingAs($sales)
        ->putJson("/api/v1/users/{$target->id}/scopes", ['version' => $target->version, 'scopes' => []])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('syncs user scope matrix with deduplication, optimistic locking, and inactive guards', function (): void {
    $this->seed(AccessSeeder::class);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $staff = User::factory()->create(['is_active' => true, 'version' => 1]);
    $staff->assignRole('Sales');

    $locA = Location::factory()->create(['code' => 'LOCA', 'name' => 'Showroom A', 'is_active' => true]);
    $locB = Location::factory()->create(['code' => 'LOCB', 'name' => 'Showroom B', 'is_active' => true]);
    $inactiveLoc = Location::factory()->create(['code' => 'LOCC', 'name' => 'Closed Branch', 'is_active' => false]);

    $deptGen = Department::factory()->create(['code' => 'GEN', 'name' => 'General', 'is_general' => true, 'is_active' => true]);
    $deptRet = Department::factory()->create(['code' => 'RET', 'name' => 'Retail', 'is_active' => true]);

    // Pre-existing inactive assignment should be visible and removable/preservable.
    UserScope::query()->create([
        'user_id' => $staff->id,
        'location_id' => $inactiveLoc->id,
        'department_id' => $deptGen->id,
        'created_by' => $owner->id,
    ]);

    $initial = $this->actingAs($owner)
        ->getJson("/api/v1/users/{$staff->id}/scopes")
        ->assertOk()
        ->assertJsonPath('data.user_id', $staff->id)
        ->assertJsonPath('data.version', 1);

    expect($initial->json('data.locations'))->toHaveCount(2)
        ->and($initial->json('data.departments'))->toHaveCount(2)
        ->and($initial->json('data.scopes'))->toHaveCount(1)
        ->and($initial->json('data.scopes.0.is_active'))->toBeFalse();

    // Reject newly adding an inactive location.
    $this->actingAs($owner)
        ->putJson("/api/v1/users/{$staff->id}/scopes", [
            'version' => 1,
            'scopes' => [
                ['location_id' => $inactiveLoc->id, 'department_id' => $deptRet->id],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'INACTIVE_LOCATION');

    // Sync active pairs (with duplicate) and preserve existing inactive pair.
    $updated = $this->actingAs($owner)
        ->putJson("/api/v1/users/{$staff->id}/scopes", [
            'version' => 1,
            'scopes' => [
                ['location_id' => $locA->id, 'department_id' => $deptRet->id],
                ['location_id' => $locA->id, 'department_id' => $deptRet->id],
                ['location_id' => $locB->id, 'department_id' => $deptGen->id],
                ['location_id' => $inactiveLoc->id, 'department_id' => $deptGen->id],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.version', 2);

    expect($updated->json('data.scopes'))->toHaveCount(3);

    // Stale version fails with 409 VERSION_CONFLICT.
    $this->actingAs($owner)
        ->putJson("/api/v1/users/{$staff->id}/scopes", [
            'version' => 1,
            'scopes' => [],
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // Empty matrix is allowed (removes all scopes -> user sees nothing).
    $cleared = $this->actingAs($owner)
        ->putJson("/api/v1/users/{$staff->id}/scopes", [
            'version' => 2,
            'scopes' => [],
        ])
        ->assertOk()
        ->assertJsonPath('data.version', 3);

    expect($cleared->json('data.scopes'))->toBe([]);
});

it('switches active session scope, rejects out-of-scope switches, and clears revoked selections', function (): void {
    $this->seed(AccessSeeder::class);

    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('Sales');

    $locA = Location::factory()->create(['code' => 'MAIN', 'name' => 'Main Showroom', 'is_active' => true]);
    $locB = Location::factory()->create(['code' => 'WH01', 'name' => 'Wholesale Vault', 'is_active' => true]);
    $deptRet = Department::factory()->create(['code' => 'RET', 'name' => 'Retail', 'is_active' => true]);
    $deptWhl = Department::factory()->create(['code' => 'WHL', 'name' => 'Wholesale', 'is_active' => true]);

    UserScope::query()->create(['user_id' => $user->id, 'location_id' => $locA->id, 'department_id' => $deptRet->id]);
    UserScope::query()->create(['user_id' => $user->id, 'location_id' => $locB->id, 'department_id' => $deptWhl->id]);

    $headers = [
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ];

    $this->actingAs($user)->withHeaders($headers)
        ->getJson('/api/v1/auth/scopes')
        ->assertOk()
        ->assertJsonCount(2, 'data.scopes')
        ->assertJsonPath('data.active_scope', null);

    // Out-of-scope pair rejected with 403 SCOPE_NOT_ALLOWED.
    $this->actingAs($user)->withHeaders($headers)
        ->putJson('/api/v1/auth/scope', [
            'location_id' => $locA->id,
            'department_id' => $deptWhl->id,
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'SCOPE_NOT_ALLOWED');

    // Valid pair stored in session and reflected in /auth/me.
    $this->actingAs($user)->withHeaders($headers)
        ->putJson('/api/v1/auth/scope', [
            'location_id' => $locA->id,
            'department_id' => $deptRet->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.active_scope.location_id', $locA->id)
        ->assertJsonPath('data.active_scope.department_id', $deptRet->id);

    $this->actingAs($user)->withHeaders($headers)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.scope.active_scope.location_id', $locA->id)
        ->assertJsonPath('data.scope.active_scope.department_id', $deptRet->id);

    // Clearing active scope returns to all assigned areas (null).
    $this->actingAs($user)->withHeaders($headers)
        ->putJson('/api/v1/auth/scope', [
            'location_id' => null,
            'department_id' => null,
        ])
        ->assertOk()
        ->assertJsonPath('data.active_scope', null);

    // Re-select locA/deptRet then revoke it to verify stale session clearing.
    $this->actingAs($user)->withHeaders($headers)
        ->putJson('/api/v1/auth/scope', [
            'location_id' => $locA->id,
            'department_id' => $deptRet->id,
        ])
        ->assertOk();

    UserScope::query()
        ->where('user_id', $user->id)
        ->where('location_id', $locA->id)
        ->where('department_id', $deptRet->id)
        ->delete();

    $meAfterRevoke = $this->actingAs($user)->withHeaders($headers)
        ->getJson('/api/v1/auth/me')
        ->assertOk();

    // Only one active pair remains, so switcher defaults to it automatically.
    expect($meAfterRevoke->json('data.scope.scopes'))->toHaveCount(1)
        ->and($meAfterRevoke->json('data.scope.active_scope.location_id'))->toBe($locB->id);
});

it('enforces fail-closed ScopedByArea, active narrowing, report helper, transfers, and queued job context', function (): void {
    Schema::dropIfExists('scoped_test_transfers');
    Schema::dropIfExists('scoped_test_items');

    Schema::create('scoped_test_items', function (Blueprint $table): void {
        $table->id();
        $table->string('label');
        $table->unsignedBigInteger('location_id');
        $table->unsignedBigInteger('department_id');
    });

    Schema::create('scoped_test_transfers', function (Blueprint $table): void {
        $table->id();
        $table->string('label');
        $table->unsignedBigInteger('from_location_id');
        $table->unsignedBigInteger('from_department_id');
        $table->unsignedBigInteger('to_location_id');
        $table->unsignedBigInteger('to_department_id');
    });

    $loc1 = Location::factory()->create(['code' => 'L1', 'name' => 'Loc 1']);
    $loc2 = Location::factory()->create(['code' => 'L2', 'name' => 'Loc 2']);
    $loc3 = Location::factory()->create(['code' => 'L3', 'name' => 'Loc 3']);

    $dept1 = Department::factory()->create(['code' => 'D1', 'name' => 'Dept 1']);
    $dept2 = Department::factory()->create(['code' => 'D2', 'name' => 'Dept 2']);
    $dept3 = Department::factory()->create(['code' => 'D3', 'name' => 'Dept 3']);

    $user = User::factory()->create(['is_active' => true]);
    // User assigned to 2 locations x 2 departments pairs: (L1,D1), (L1,D2), (L2,D1), (L2,D2).
    UserScope::query()->insert([
        ['user_id' => $user->id, 'location_id' => $loc1->id, 'department_id' => $dept1->id],
        ['user_id' => $user->id, 'location_id' => $loc1->id, 'department_id' => $dept2->id],
        ['user_id' => $user->id, 'location_id' => $loc2->id, 'department_id' => $dept1->id],
        ['user_id' => $user->id, 'location_id' => $loc2->id, 'department_id' => $dept2->id],
    ]);

    DB::table('scoped_test_items')->insert([
        ['label' => 'l1-d1', 'location_id' => $loc1->id, 'department_id' => $dept1->id],
        ['label' => 'l2-d2', 'location_id' => $loc2->id, 'department_id' => $dept2->id],
        ['label' => 'l1-other-dept', 'location_id' => $loc1->id, 'department_id' => $dept3->id],
        ['label' => 'other-loc-d1', 'location_id' => $loc3->id, 'department_id' => $dept1->id],
    ]);

    /** @var ScopeContextHolder $holder */
    $holder = app(ScopeContextHolder::class);

    $model = new class () extends Model {
        use ScopedByArea;

        protected $table = 'scoped_test_items';

        public $timestamps = false;

        protected $guarded = [];
    };

    // 1. No context => fail closed (0 rows).
    expect($model->newQuery()->count())->toBe(0);

    // 2. Explicit bypass with reason returns all rows, then restores fail-closed.
    $allLabels = $holder->bypass('test fixture inspection', static fn () => $model->newQuery()->pluck('label')->all());
    expect($allLabels)->toEqualCanonicalizing(['l1-d1', 'l2-d2', 'l1-other-dept', 'other-loc-d1'])
        ->and($model->newQuery()->count())->toBe(0);

    // 3. Empty bypass reason throws.
    expect(fn () => $holder->bypass('   ', static fn () => true))->toThrow(InvalidArgumentException::class);

    // 4. Scoped user sees only assigned pairs (other location AND same-location other-dept hidden).
    $ctx = ScopeContext::forUser($user, $loc1->id, $dept1->id);
    $holder->runWith($ctx, function () use ($ctx, $model): void {
        expect($model->newQuery()->pluck('label')->all())->toEqualCanonicalizing(['l1-d1', 'l2-d2'])
            ->and($model->newQuery()->inActiveArea()->pluck('label')->all())->toBe(['l1-d1']);

        // Out-of-scope assertion throws 404 with tag-scan wording.
        $outsideItem = $model->newQuery()->withoutAreaScope()->where('label', 'other-loc-d1')->firstOrFail();
        try {
            $outsideItem->assertInScope($ctx, 'Not available in your locations');
            $this->fail('Expected 404 ApiException.');
        } catch (ApiException $e) {
            expect($e->statusCode)->toBe(404)
                ->and($e->getMessage())->toBe('Not available in your locations');
        }
    });

    // 5. Raw Query Builder report helper matches Eloquent visibleTo() identically.
    $qbLabels = ScopeQueryHelper::applyVisibleTo(DB::table('scoped_test_items'), $ctx)
        ->pluck('label')
        ->all();
    expect($qbLabels)->toEqualCanonicalizing(['l1-d1', 'l2-d2'])
        ->and(ScopeQueryHelper::applyVisibleTo(DB::table('scoped_test_items'), null)->count())->toBe(0);

    // 6. Dual-sided transfer visibility (source OR destination in scope).
    DB::table('scoped_test_transfers')->insert([
        ['label' => 'src-in', 'from_location_id' => $loc1->id, 'from_department_id' => $dept1->id, 'to_location_id' => $loc3->id, 'to_department_id' => $dept3->id],
        ['label' => 'dst-in', 'from_location_id' => $loc3->id, 'from_department_id' => $dept3->id, 'to_location_id' => $loc2->id, 'to_department_id' => $dept2->id],
        ['label' => 'neither-in', 'from_location_id' => $loc3->id, 'from_department_id' => $dept1->id, 'to_location_id' => $loc1->id, 'to_department_id' => $dept3->id],
    ]);

    $transferLabels = ScopeQueryHelper::applyVisibleToAnyPair(
        DB::table('scoped_test_transfers'),
        $ctx,
        'from_location_id',
        'from_department_id',
        'to_location_id',
        'to_department_id',
    )->pluck('label')->all();
    expect($transferLabels)->toEqualCanonicalizing(['src-in', 'dst-in']);

    // 7. Queued job simulation: serialize identity -> rebuild inside handle() -> holder restored after.
    $payload = $ctx->toArray();
    $jobResult = $holder->runWith(
        ScopeContext::fromSerialized($payload),
        static fn (): array => $model->newQuery()->inActiveArea()->pluck('label')->all(),
    );
    expect($jobResult)->toBe(['l1-d1'])
        ->and($holder->current())->toBeNull()
        ->and($model->newQuery()->count())->toBe(0);

    Schema::dropIfExists('scoped_test_transfers');
    Schema::dropIfExists('scoped_test_items');
});

it('seeds Owner scopes idempotently across active locations and departments', function (): void {
    $this->seed(DatabaseSeeder::class);
    $firstCount = UserScope::query()->count();

    $activeLocCount = Location::query()->where('is_active', true)->count();
    $activeDeptCount = Department::query()->where('is_active', true)->count();

    expect($firstCount)->toBe($activeLocCount * $activeDeptCount);

    $this->seed(DatabaseSeeder::class);
    expect(UserScope::query()->count())->toBe($firstCount);
});
