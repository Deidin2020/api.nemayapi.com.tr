<?php

namespace Tests\Feature;

use App\Models\AgencyCompany;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgencyReportingTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['name' => 'admin']);
        $user = User::query()->create([
            'name' => 'Agency Admin',
            'email' => 'agency-admin@example.com',
            'password' => 'password123',
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id, ['created_at' => now()]);
        $this->token = app(ApiTokenService::class)->issue($user);
    }

    public function test_phone_is_normalized_and_duplicates_are_rejected(): void
    {
        $this->withToken($this->token)->postJson('/api/v1/agencies', [
            'name' => 'First Agency',
            'phone' => '0090 (555) 555-55-55',
        ])->assertCreated()->assertJsonPath('phone', '+905555555555');

        $this->withToken($this->token)->postJson('/api/v1/agencies', [
            'name' => 'Second Agency',
            'phone' => '+90 555 555 55 55',
        ])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_date_filter_returns_agency_and_whatsapp_group_counts(): void
    {
        $oldAgency = AgencyCompany::query()->create([
            'name' => 'Old Agency',
            'normalized_name' => 'old-agency',
            'whatsapp_group_created' => true,
        ]);
        $oldAgency->forceFill(['created_at' => '2026-08-01 10:00:00'])->saveQuietly();

        $newAgencyOne = AgencyCompany::query()->create([
            'name' => 'New Agency One',
            'normalized_name' => 'new-agency-one',
            'whatsapp_group_created' => true,
        ]);
        $newAgencyOne->forceFill(['created_at' => '2026-08-07 10:00:00'])->saveQuietly();

        $newAgencyTwo = AgencyCompany::query()->create([
            'name' => 'New Agency Two',
            'normalized_name' => 'new-agency-two',
            'whatsapp_group_created' => false,
        ]);
        $newAgencyTwo->forceFill(['created_at' => '2026-08-08 10:00:00'])->saveQuietly();

        $this->withToken($this->token)->getJson('/api/v1/agencies?created_from=2026-08-07&created_to=2026-08-08')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.summary.agencies_created', 2)
            ->assertJsonPath('meta.summary.whatsapp_groups_created', 1);
    }

    public function test_whatsapp_group_flag_is_optional_and_defaults_to_false(): void
    {
        $created = $this->withToken($this->token)->postJson('/api/v1/agencies', [
            'name' => 'No Group Agency',
        ])->assertCreated()->assertJsonPath('whatsapp_group_created', false);

        $this->withToken($this->token)->patchJson('/api/v1/agencies/'.$created->json('id'), [
            'whatsapp_group_created' => true,
        ])->assertOk()->assertJsonPath('whatsapp_group_created', true);
    }

    public function test_reusing_the_name_of_a_soft_deleted_agency_returns_a_conflict_instead_of_server_error(): void
    {
        AgencyCompany::query()->create([
            'name' => 'Test',
            'normalized_name' => 'test',
        ])->delete();

        $this->withToken($this->token)->postJson('/api/v1/agencies', [
            'name' => 'test',
            'category' => 'small_agency',
            'whatsapp_group_created' => false,
        ])->assertConflict()->assertJsonPath('error.code', 'AGENCY_NAME_ALREADY_EXISTS');
    }
}
