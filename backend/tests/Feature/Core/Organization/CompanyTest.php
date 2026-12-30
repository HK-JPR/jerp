<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Organization\Models\Company;
use Database\Seeders\AccessSeeder;

beforeEach(function (): void {
    $this->seed(AccessSeeder::class);
});

it('rejects unauthenticated access to company endpoints', function (): void {
    $this->getJson('/api/v1/company')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $this->putJson('/api/v1/company', ['legal_name' => 'Test Jewels'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('forbids inactive users and users without company permissions from company endpoints', function (): void {
    $inactive = User::factory()->create(['is_active' => false]);
    $inactive->assignRole('Owner');

    $this->actingAs($inactive)
        ->getJson('/api/v1/company')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $this->actingAs($inactive)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Blocked Co',
            'financial_year_start_month' => 4,
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $this->actingAs($sales)
        ->getJson('/api/v1/company')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $this->actingAs($sales)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Blocked Co',
            'financial_year_start_month' => 4,
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('returns null when company profile is not yet configured', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('Owner');

    $this->actingAs($user)
        ->getJson('/api/v1/company')
        ->assertOk()
        ->assertJsonPath('data', null);
});

it('creates and updates company profile with optimistic locking and audit user fields', function (): void {
    $creator = User::factory()->create(['is_active' => true]);
    $creator->assignRole('Owner');
    $editor = User::factory()->create(['is_active' => true]);
    $editor->assignRole('Admin');

    $createResponse = $this->actingAs($creator)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Alankar Jewels Pvt. Ltd.',
            'trade_name' => 'Alankar Jewels',
            'address' => '142 Zaveri Bazaar',
            'city' => 'Mumbai',
            'state_code' => '27',
            'pincode' => '400002',
            'gstin' => '27aaaca1234a1z5',
            'pan' => 'aaaca1234a',
            'phone' => '+912240012345',
            'email' => 'accounts@alankarjewels.in',
            'website' => 'https://alankarjewels.in',
            'financial_year_start_month' => 4,
        ])
        ->assertOk()
        ->assertJsonPath('data.legal_name', 'Alankar Jewels Pvt. Ltd.')
        ->assertJsonPath('data.state_code', '27')
        ->assertJsonPath('data.state_name', 'Maharashtra')
        ->assertJsonPath('data.gstin', '27AAACA1234A1Z5')
        ->assertJsonPath('data.pan', 'AAACA1234A')
        ->assertJsonPath('data.timezone', 'Asia/Kolkata')
        ->assertJsonPath('data.currency_code', 'INR')
        ->assertJsonPath('data.version', 1);

    $companyId = $createResponse->json('data.id');
    expect(Company::query()->findOrFail($companyId)->created_by)->toBe($creator->id);

    $this->actingAs($editor)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Alankar Fine Jewels Pvt. Ltd.',
            'state_code' => '27',
            'gstin' => '27AAACA1234A1Z5',
            'pan' => 'AAACA1234A',
            'financial_year_start_month' => 4,
            'version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.id', $companyId)
        ->assertJsonPath('data.legal_name', 'Alankar Fine Jewels Pvt. Ltd.')
        ->assertJsonPath('data.version', 2);

    $updated = Company::query()->findOrFail($companyId);
    expect($updated->created_by)->toBe($creator->id)
        ->and($updated->updated_by)->toBe($editor->id);

    // Stale version rejected with 409 VERSION_CONFLICT
    $this->actingAs($creator)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Stale Overwrite',
            'financial_year_start_month' => 4,
            'version' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');
});

it('validates GSTIN, PAN, state code, pincode, and financial year month', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('Owner');

    $this->actingAs($user)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Bad GST Co',
            'state_code' => '27',
            'gstin' => '08AAACA1234A1Z5',
            'pan' => 'BBBBB9999B',
            'pincode' => '4000',
            'financial_year_start_month' => 13,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors(['gstin', 'pincode', 'financial_year_start_month']);

    $this->actingAs($user)
        ->putJson('/api/v1/company', [
            'legal_name' => 'Bad State Co',
            'state_code' => 'MH',
            'pan' => 'INVALID',
            'financial_year_start_month' => 4,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['state_code', 'pan']);
});
