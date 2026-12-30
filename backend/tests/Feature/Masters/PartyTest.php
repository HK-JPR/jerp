<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Settings\Services\SettingService;
use App\Modules\Masters\Models\ChargeChart;
use App\Modules\Masters\Models\Party;
use Database\Seeders\AccessSeeder;
use Database\Seeders\MastersSeeder;
use Database\Seeders\PartiesAndRatesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('enforces authentication, permissions, and module flag for parties endpoints', function (): void {
    $this->seed([AccessSeeder::class]);

    $this->getJson('/api/v1/masters/parties')->assertUnauthorized();
    $this->postJson('/api/v1/masters/parties', [])->assertUnauthorized();

    $noPermUser = User::factory()->create(['is_active' => true]);
    $this->actingAs($noPermUser)->getJson('/api/v1/masters/parties')->assertForbidden();

    $party = Party::query()->create([
        'code' => 'PTY-9001',
        'name' => 'Permission Test Party',
        'types' => ['customer'],
        'pan_encrypted' => 'ABCDE1234F',
        'pan_masked' => Party::maskPan('ABCDE1234F'),
        'is_active' => true,
        'version' => 1,
    ]);

    // Cashier can view/create customers? Test reveals PAN requires masters.party.edit.
    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->givePermissionTo('masters.party.view');
    $this->actingAs($viewer)->getJson('/api/v1/masters/parties')->assertOk();
    $this->actingAs($viewer)->getJson("/api/v1/masters/parties/{$party->id}")->assertOk();
    $this->actingAs($viewer)->postJson('/api/v1/masters/parties', [
        'name' => 'Blocked Party',
        'types' => ['customer'],
    ])->assertForbidden();
    $this->actingAs($viewer)->postJson("/api/v1/masters/parties/{$party->id}/reveal-pan")->assertForbidden();

    // Module disabled blocks access with 403 MODULE_DISABLED.
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');
    app(SettingService::class)->save('module.masters.enabled', false, '2026-04-01', null, $owner);
    $this->actingAs($owner)
        ->getJson('/api/v1/masters/parties')
        ->assertForbidden()
        ->assertJsonPath('code', 'MODULE_DISABLED');
});

it('creates, validates, encrypts PAN, masks responses, and audits PAN reveal without plaintext PAN', function (): void {
    $this->seed([AccessSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    // Auto-generates code, stores encrypted PAN, returns masked PAN and exact decimal strings.
    $res = $this->actingAs($owner)->postJson('/api/v1/masters/parties', [
        'name' => 'Priya Jewellers',
        'mobile' => '+919820001111',
        'email' => 'priya@example.in',
        'types' => ['customer', 'supplier'],
        'state_code' => '27',
        'gstin' => '27AAACP1234F1Z5',
        'pan' => 'aaacp1234f',
        'address' => 'Zaveri Bazaar, Mumbai',
        'credit_limit_money' => '250000.5',
        'credit_limit_fine' => '12.5',
    ]);

    $res->assertCreated()
        ->assertJsonPath('data.code', 'PTY-0001')
        ->assertJsonPath('data.name', 'Priya Jewellers')
        ->assertJsonPath('data.types', ['customer', 'supplier'])
        ->assertJsonPath('data.state_code', '27')
        ->assertJsonPath('data.gstin', '27AAACP1234F1Z5')
        ->assertJsonPath('data.pan_masked', '******234F')
        ->assertJsonPath('data.has_pan', true)
        ->assertJsonPath('data.credit_limit_money', '250000.50')
        ->assertJsonPath('data.credit_limit_fine', '12.500')
        ->assertJsonMissingPath('data.pan')
        ->assertJsonMissingPath('data.pan_encrypted');

    $partyId = (int) $res->json('data.id');

    // Raw DB value must be encrypted, never plaintext.
    $rawDbPan = (string) DB::table('parties')->where('id', $partyId)->value('pan_encrypted');
    expect($rawDbPan)->not->toBe('AAACP1234F')->not->toContain('AAACP1234F');

    // List and show must never expose plaintext or encrypted PAN.
    $this->actingAs($owner)->getJson('/api/v1/masters/parties')
        ->assertOk()
        ->assertJsonPath('data.0.pan_masked', '******234F')
        ->assertJsonMissingPath('data.0.pan')
        ->assertJsonMissingPath('data.0.pan_encrypted');

    $this->actingAs($owner)->getJson("/api/v1/masters/parties/{$partyId}")
        ->assertOk()
        ->assertJsonPath('data.pan_masked', '******234F')
        ->assertJsonMissingPath('data.pan')
        ->assertJsonMissingPath('data.pan_encrypted');

    // Audit log for create must never contain raw or encrypted PAN keys.
    $createAudit = AuditLog::query()->where('action', 'master.party.created')->where('entity_id', (string) $partyId)->firstOrFail();
    expect($createAudit->new)
        ->not->toHaveKey('pan')
        ->not->toHaveKey('pan_encrypted')
        ->and($createAudit->new['pan_masked'] ?? null)->toBe('******234F');

    // DPDP audited reveal returns PAN and logs party.pan_viewed with zero plaintext PAN.
    $this->actingAs($owner)->postJson("/api/v1/masters/parties/{$partyId}/reveal-pan")
        ->assertOk()
        ->assertJsonPath('data.party_id', $partyId)
        ->assertJsonPath('data.pan', 'AAACP1234F')
        ->assertJsonPath('data.pan_masked', '******234F');

    $revealAudit = AuditLog::query()->where('action', 'party.pan_viewed')->where('entity_id', (string) $partyId)->firstOrFail();
    expect(json_encode($revealAudit->new))->not->toContain('AAACP1234F');

    // Defense-in-depth: AuditService strips any 'pan' key passed directly.
    $guardAudit = app(AuditService::class)->record('test.pan_guard', 'party', $partyId, null, ['pan' => 'AAACP1234F', 'note' => 'ok'], $owner);
    expect($guardAudit->new)->not->toHaveKey('pan');
});

it('rejects invalid GSTIN/state/PAN mismatches, float credit limits, and invalid types', function (): void {
    $this->seed([AccessSeeder::class]);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    // GSTIN state prefix mismatch.
    $this->actingAs($owner)->postJson('/api/v1/masters/parties', [
        'name' => 'Mismatch State Party',
        'types' => ['supplier'],
        'state_code' => '08',
        'gstin' => '27AAACP1234F1Z5',
    ])->assertUnprocessable()->assertJsonValidationErrors(['gstin']);

    // GSTIN PAN mismatch.
    $this->actingAs($owner)->postJson('/api/v1/masters/parties', [
        'name' => 'Mismatch PAN Party',
        'types' => ['supplier'],
        'state_code' => '27',
        'pan' => 'BBBBB1234F',
        'gstin' => '27AAACP1234F1Z5',
    ])->assertUnprocessable()->assertJsonValidationErrors(['gstin']);

    // Float credit limit rejected.
    $this->actingAs($owner)->postJson('/api/v1/masters/parties', [
        'name' => 'Float Party',
        'types' => ['customer'],
        'credit_limit_money' => 1000.5,
    ])->assertUnprocessable()->assertJsonValidationErrors(['credit_limit_money']);

    // Invalid party type rejected.
    $this->actingAs($owner)->postJson('/api/v1/masters/parties', [
        'name' => 'Bad Type Party',
        'types' => ['broker'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['types.0']);
});

it('handles updates with optimistic version conflicts, preserve/clear PAN, activate/deactivate, filters, and FK restrictions', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class, PartiesAndRatesSeeder::class]);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    // Idempotent seeding check.
    $initialCount = Party::query()->count();
    $this->seed([PartiesAndRatesSeeder::class]);
    expect(Party::query()->count())->toBe($initialCount);

    // Multi-type filter returns dual customer+supplier party.
    $this->actingAs($owner)->getJson('/api/v1/masters/parties?filter[type]=karigar')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $party = Party::query()->where('code', 'PTY-0001')->firstOrFail();

    // Update omitting pan preserves existing encrypted PAN.
    $this->actingAs($owner)->putJson("/api/v1/masters/parties/{$party->id}", [
        'name' => 'Meera Deshmukh Updated',
        'types' => ['customer'],
        'version' => $party->version,
    ])->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.has_pan', true)
        ->assertJsonPath('data.pan_masked', '******234F');

    // Stale version fails with 409 VERSION_CONFLICT.
    $this->actingAs($owner)->putJson("/api/v1/masters/parties/{$party->id}", [
        'name' => 'Stale Edit',
        'types' => ['customer'],
        'version' => 1,
    ])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');

    // Deactivate & activate.
    $this->actingAs($owner)->postJson("/api/v1/masters/parties/{$party->id}/deactivate", ['version' => 2])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.version', 3);

    $this->actingAs($owner)->postJson("/api/v1/masters/parties/{$party->id}/activate", ['version' => 3])
        ->assertOk()
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.version', 4);

    // Clear PAN.
    $this->actingAs($owner)->putJson("/api/v1/masters/parties/{$party->id}", [
        'name' => 'Meera Deshmukh Updated',
        'types' => ['customer'],
        'clear_pan' => true,
        'version' => 4,
    ])->assertOk()
        ->assertJsonPath('data.has_pan', false)
        ->assertJsonPath('data.pan_masked', null);

    $this->actingAs($owner)->postJson("/api/v1/masters/parties/{$party->id}/reveal-pan")
        ->assertNotFound()
        ->assertJsonPath('code', 'PAN_NOT_FOUND');

    // Deferred FK check: charge_charts.party_id rejects nonexistent party.
    expect(fn () => ChargeChart::query()->create([
        'name' => 'Invalid FK Chart',
        'party_id' => 999999,
        'rules' => ['making_type' => 'per_gram', 'making_value' => '100.00', 'wastage_percent' => '0.000', 'slabs' => []],
    ]))->toThrow(QueryException::class);
});
