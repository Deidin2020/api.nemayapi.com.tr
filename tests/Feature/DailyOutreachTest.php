<?php

namespace Tests\Feature;

use App\Models\AgencyCompany;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiTokenService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyOutreachTest extends TestCase
{
    use RefreshDatabase;

    private const OUTREACH = '/api/v1/daily-outreach';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.report_timezone' => 'Europe/Istanbul']);
        $this->travelTo(Carbon::parse('2026-12-17 21:30:00', 'UTC'));
    }

    public function test_saved_communication_and_legacy_contact_survive_a_new_session(): void
    {
        $token = $this->tokenFor('employee@example.com', name: 'Sales Employee');
        $agency = $this->legacyAgency('Legacy Agency');
        $contact = $this->withToken($token)->getJson($this->contextUrl($agency))
            ->assertOk()
            ->assertJsonCount(1, 'contacts')
            ->assertJsonPath('contacts.0.name', 'Legacy Contact')
            ->json('contacts.0.id');

        $id = $this->postJson(self::OUTREACH, $this->communication($agency, $contact))
            ->assertCreated()
            ->assertJsonPath('agencyId', (string) $agency->id)
            ->assertJsonPath('contactId', $contact)
            ->assertJsonPath('salesEmployee', 'Sales Employee')
            ->json('id');
        $this->assertDatabaseHas('outreach_communications', ['id' => $id]);

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->getJson(self::OUTREACH)->assertUnauthorized();
        $newToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'employee@example.com',
            'password' => 'outreach-test-password',
        ])->assertOk()->json('access_token');

        $this->withToken($newToken)->patchJson(self::OUTREACH.'/'.$id, [
            'response' => 'responded',
            'notes' => 'Confirmed the next visit.',
        ])->assertOk()->assertJsonPath('response', 'responded');

        $this->getJson(self::OUTREACH.'?agency_id='.$agency->id.'&from=2026-12-18&to=2026-12-18')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.notes', 'Confirmed the next visit.');
        $this->getJson($this->contextUrl($agency))
            ->assertOk()
            ->assertJsonCount(1, 'contacts')
            ->assertJsonPath('contacts.0.id', $contact);
    }

    public function test_daily_report_aggregates_by_employee_contact_and_local_day_and_counts_group_creation_date(): void
    {
        $first = $this->tokenFor('first@example.com');
        $second = $this->tokenFor('second@example.com');
        $agency = $this->legacyAgency('Group Agency');
        $contact = $this->contactId($first, $agency);

        $this->withToken($first)->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'whatsappGroup' => 'new',
            'groupFollowUp' => 'no',
            'groupCreatedDate' => '2026-12-17',
        ]))->assertCreated();
        $this->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'dateTime' => '2026-12-18T10:15',
            'channel' => 'whatsapp',
            'response' => 'responded',
            'notes' => 'The contact responded on the second attempt.',
        ]))->assertCreated();
        $this->withToken($second)->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'dateTime' => '2026-12-18T11:00',
        ]))->assertCreated();
        $this->withToken($first)->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'dateTime' => '2026-12-19T09:00',
        ]))->assertCreated();

        $today = [
            'totalContacts' => 2,
            'effectiveContacts' => 1,
            'noResponse' => 1,
            'newWhatsAppGroups' => 0,
        ];
        $this->getJson(self::OUTREACH.'?from=2026-12-18&to=2026-12-18&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('stats', $today);
        $this->getJson('/api/v1/reports/daily?range=today')
            ->assertOk()
            ->assertJsonPath('range.from', '2026-12-18')
            ->assertJsonPath('outreach', $today)
            ->assertJsonStructure(['project_visits', 'company_visits', 'presentations', 'clients', 'summary']);
        $this->getJson('/api/v1/reports/daily?range=yesterday')
            ->assertOk()
            ->assertJsonPath('outreach', [
                'totalContacts' => 0,
                'effectiveContacts' => 0,
                'noResponse' => 0,
                'newWhatsAppGroups' => 1,
            ]);
        $this->getJson('/api/v1/reports/daily?from=2026-12-17&to=2026-12-19')
            ->assertOk()
            ->assertJsonPath('outreach', [
                'totalContacts' => 3,
                'effectiveContacts' => 1,
                'noResponse' => 2,
                'newWhatsAppGroups' => 1,
            ]);
    }

    public function test_write_permissions_and_contact_agency_association_are_enforced(): void
    {
        $this->getJson(self::OUTREACH)->assertUnauthorized();
        $owner = $this->tokenFor('owner@example.com');
        $otherSalesperson = $this->tokenFor('other@example.com');
        $viewer = $this->tokenFor('viewer@example.com', 'viewer');
        $manager = $this->tokenFor('manager@example.com', 'sales_manager');
        $agency = $this->legacyAgency('First Agency');
        $contact = $this->contactId($owner, $agency);
        $foreignContact = $this->contactId($owner, $this->legacyAgency('Second Agency'));

        $this->postJson(self::OUTREACH, $this->communication($agency, $foreignContact))
            ->assertUnprocessable();
        $this->assertDatabaseCount('outreach_communications', 0);

        $id = $this->postJson(self::OUTREACH, $this->communication($agency, $contact))
            ->assertCreated()->json('id');

        $this->withToken($viewer)->getJson(self::OUTREACH.'?from=2026-12-18&to=2026-12-18')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.canEdit', false);
        $this->postJson(self::OUTREACH, $this->communication($agency, $contact))->assertForbidden();
        $this->patchJson(self::OUTREACH.'/'.$id, ['notes' => 'Viewer edit'])->assertForbidden();
        $this->postJson('/api/v1/agencies/'.$agency->id.'/contacts', ['name' => 'Viewer contact'])->assertForbidden();

        $this->withToken($otherSalesperson)->patchJson(self::OUTREACH.'/'.$id, ['notes' => 'Wrong author'])
            ->assertForbidden();
        $this->withToken($manager)->patchJson(self::OUTREACH.'/'.$id, ['notes' => 'Manager edit'])
            ->assertOk()->assertJsonPath('notes', 'Manager edit');
    }

    public function test_explicit_follow_up_completion_preserves_a_backdated_successor_schedule(): void
    {
        $token = $this->tokenFor('employee@example.com');
        $agency = $this->legacyAgency('Follow-up Agency');
        $contact = $this->contactId($token, $agency);
        $otherContact = $this->postJson('/api/v1/agencies/'.$agency->id.'/contacts', ['name' => 'Other Contact'])
            ->assertCreated()->json('id');

        $id = $this->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'dateTime' => '2026-12-17T15:00',
            'nextFollowUp' => '2026-12-18',
        ]))->assertCreated()->json('id');
        $this->getJson(self::OUTREACH.'?tab=today')->assertOk()->assertJsonPath('data.0.id', $id);

        $this->postJson(self::OUTREACH, $this->communication($agency, $otherContact, [
            'completedFollowUpId' => $id,
        ]))->assertUnprocessable();
        $nextId = $this->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'dateTime' => '2026-12-17T11:00',
            'completedFollowUpId' => $id,
            'nextFollowUp' => '2026-12-19',
        ]))->assertCreated()->assertJsonPath('completedFollowUpId', $id)->json('id');

        $this->getJson(self::OUTREACH.'?tab=today')->assertOk()->assertJsonCount(0, 'data');
        $this->travelTo(Carbon::parse('2026-12-18 21:30:00', 'UTC'));
        $this->getJson(self::OUTREACH.'?tab=today')->assertOk()->assertJsonPath('data.0.id', $nextId);
        $this->travelTo(Carbon::parse('2026-12-19 21:30:00', 'UTC'));
        $this->getJson(self::OUTREACH.'?tab=overdue')->assertOk()->assertJsonPath('data.0.id', $nextId);
    }

    public function test_a_newer_attempt_closes_the_authors_follow_up_and_cannot_close_another_employees(): void
    {
        $owner = $this->tokenFor('owner@example.com');
        $other = $this->tokenFor('other@example.com');
        $agency = $this->legacyAgency('Follow-up Ownership Agency');
        $contact = $this->contactId($owner, $agency);
        $id = $this->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'dateTime' => '2026-12-17T15:00',
            'nextFollowUp' => '2026-12-18',
        ]))->assertCreated()->json('id');

        $this->withToken($other)->postJson(self::OUTREACH, $this->communication($agency, $contact))->assertCreated();
        $this->postJson(self::OUTREACH, $this->communication($agency, $contact, [
            'nextFollowUp' => '2026-12-19',
        ]))->assertForbidden();
        $this->getJson(self::OUTREACH.'?tab=today')->assertOk()->assertJsonPath('data.0.id', $id);

        $this->withToken($owner)->postJson(self::OUTREACH, $this->communication($agency, $contact))->assertCreated();
        $this->getJson(self::OUTREACH.'?tab=today')->assertOk()->assertJsonCount(0, 'data');
    }

    private function tokenFor(string $email, string $role = 'salesperson', string $name = 'Same Display Name'): string
    {
        $user = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'outreach-test-password',
            'is_active' => true,
        ]);
        $user->profile()->create(['full_name' => $name, 'email' => $email, 'is_active' => true]);
        $user->roles()->attach(Role::query()->firstOrCreate(['name' => $role])->id, ['created_at' => now()]);

        return app(ApiTokenService::class)->issue($user);
    }

    private function legacyAgency(string $name): AgencyCompany
    {
        return AgencyCompany::query()->create([
            'name' => $name,
            'normalized_name' => strtolower($name),
            'contact_person' => 'Legacy Contact',
        ]);
    }

    private function contextUrl(AgencyCompany $agency): string
    {
        return '/api/v1/agencies/'.$agency->id.'/outreach-context';
    }

    private function contactId(string $token, AgencyCompany $agency): string
    {
        return $this->withToken($token)->getJson($this->contextUrl($agency))
            ->assertOk()->json('contacts.0.id');
    }

    private function communication(AgencyCompany $agency, string $contact, array $overrides = []): array
    {
        return array_replace([
            'agencyId' => (string) $agency->id,
            'contactId' => $contact,
            'dateTime' => '2026-12-18T00:15',
            'channel' => 'phone',
            'response' => 'no_response',
            'whatsappGroup' => 'none',
            'visitedProject' => 'unknown',
        ], $overrides);
    }
}
