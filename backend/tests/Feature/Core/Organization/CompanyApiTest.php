<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Organization\Models\Company;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->seed(OrganizationSeeder::class);
});

it('rejects unauthenticated access to company and reference state code endpoints', function (): void {
    $this->getJson('/api/v1/company')->assertUnauthorized();
    $this->putJson('/api/v1/company', [])->assertUnauthorized();
    $this->getJson('/api/v1/reference/state-codes')->assertUnauthorized();
});

it('returns state codes for authenticated users', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/reference/state-codes')
        ->assertOk()
        ->assertJsonFragment(['code' => '27', 'name' => 'Maharashtra'])
        ->assertJsonFragment(['code' => '08', 'name' => 'Rajasthan']);
});

it('forbids users without company permissions even on invalid payloads', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/company')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $this->actingAs($user)
        ->putJson('/api/v1/company', [])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('returns masked PAN only and keeps pan_encrypted encrypted at rest', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findByName('settings.company.view', 'web'));

    $company = Company::query()->firstOrFail();
    $company->update(['gstin' => null]);

    $rawPan = 'AABCA1234F';
    $rawDbValue = DB::table('companies')->value('pan_encrypted');

    expect($rawDbValue)->toBeString()
        ->and($rawDbValue)->not->toBe($rawPan)
        ->and($rawDbValue)->not->toContain($rawPan);

    $response = $this->actingAs($user)
        ->getJson('/api/v1/company')
        ->assertOk()
        ->assertJsonPath('data.pan_masked', 'AABCA****F')
        ->assertJsonPath('data.has_pan', true)
        ->assertJsonMissingPath('data.pan_encrypted')
        ->assertJsonMissingPath('data.pan');

    expect($response->getContent())->not->toContain($rawPan);
});

it('updates company profile, increments version, and preserves or replaces PAN', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['settings.company.view', 'settings.company.edit']);

    $company = Company::query()->firstOrFail();

    $payload = [
        'legal_name' => 'Alankar Heritage Jewellers Pvt. Ltd.',
        'trade_name' => 'Alankar Heritage',
        'second_language_name' => 'अलंकार ज्वेलर्स',
        'state_code' => '27',
        'gstin' => '27AABCA1234F1Z5',
        'address' => '22 Zaveri Bazaar',
        'city' => 'Mumbai',
        'pincode' => '400002',
        'phone' => '+912222409999',
        'email' => 'info@alankarjewels.in',
        'website' => 'https://alankarjewels.in',
        'fin_year_start_month' => 4,
        'version' => $company->version,
    ];

    $this->actingAs($user)
        ->putJson('/api/v1/company', $payload)
        ->assertOk()
        ->assertJsonPath('data.legal_name', 'Alankar Heritage Jewellers Pvt. Ltd.')
        ->assertJsonPath('data.pan_masked', 'AABCA****F')
        ->assertJsonPath('data.version', 2);

    $payload['version'] = 2;
    $payload['pan'] = 'bcdef5678g';
    $payload['gstin'] = '27BCDEF5678G1Z9';

    $this->actingAs($user)
        ->putJson('/api/v1/company', $payload)
        ->assertOk()
        ->assertJsonPath('data.pan_masked', 'BCDEF****G')
        ->assertJsonPath('data.has_pan', true)
        ->assertJsonPath('data.version', 3);

    $payload['version'] = 3;
    unset($payload['pan']);
    $payload['clear_pan'] = true;

    $this->actingAs($user)
        ->putJson('/api/v1/company', $payload)
        ->assertOk()
        ->assertJsonPath('data.pan_masked', null)
        ->assertJsonPath('data.has_pan', false)
        ->assertJsonPath('data.version', 4);
});

it('rejects invalid GSTIN state mismatch, invalid PAN, and stale version conflicts', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['settings.company.view', 'settings.company.edit']);

    $company = Company::query()->firstOrFail();

    $this->actingAs($user)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Test Jewellers',
            'state_code' => '08',
            'gstin' => '27AABCA1234F1Z5',
            'pan' => 'INVALIDPAN',
            'fin_year_start_month' => 4,
            'version' => $company->version,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors(['pan']);

    $this->actingAs($user)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Test Jewellers',
            'state_code' => '08',
            'gstin' => '27AABCA1234F1Z5',
            'fin_year_start_month' => 4,
            'version' => $company->version,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['gstin']);

    $this->actingAs($user)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Test Jewellers',
            'state_code' => '27',
            'fin_year_start_month' => 4,
            'version' => $company->version + 5,
        ])
        ->assertConflict()
        ->assertJsonPath('code', 'VERSION_CONFLICT');
});
