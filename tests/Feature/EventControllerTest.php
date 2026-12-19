<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EventControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_external_event_without_a_business_case_is_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $response = $this->actingAs($user)->post('/events', $this->eventData([
            'title' => 'External provider briefing',
            'event_type' => 'external',
        ]));

        $response->assertSessionHasErrors('business_case');
        $this->assertDatabaseMissing('events', ['title' => 'External provider briefing']);
    }

    public function test_external_event_with_a_business_case_is_saved(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $response = $this->actingAs($user)->post('/events', $this->eventData([
            'title' => 'External provider briefing',
            'event_type' => 'external',
            'business_case' => 'The required expertise is not available internally.',
        ]));

        $response->assertRedirect();
        $this->assertDatabaseHas('events', [
            'title' => 'External provider briefing',
            'budget_holder' => 'Operations',
            'event_type' => 'external',
            'business_case' => 'The required expertise is not available internally.',
        ]);
    }

    public function test_estimated_cost_per_head_is_saved_when_provided(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($user)->post('/events', $this->eventData([
            'cost_per_head' => 1250.50,
        ]))->assertRedirect();

        $this->assertDatabaseHas('events', [
            'title' => 'Team learning session',
            'cost_per_head' => 1250.50,
        ]);
    }

    public function test_external_provider_requires_justification_when_saving_event(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $response = $this->actingAs($user)->post('/events', $this->eventData([
            'title' => 'External provider without justification',
            'trainer' => 'external',
        ]));

        $response->assertSessionHasErrors('justification');
        $this->assertDatabaseMissing('events', ['title' => 'External provider without justification']);
    }

    public function test_external_provider_with_justification_is_saved(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $response = $this->actingAs($user)->post('/events', $this->eventData([
            'title' => 'External provider with justification',
            'trainer' => 'external',
            'justification' => 'Specialist expertise is needed.',
        ]));

        $response->assertRedirect();
        $this->assertDatabaseHas('events', [
            'title' => 'External provider with justification',
            'justification' => 'Specialist expertise is needed.',
        ]);
    }

    public function test_level_one_event_can_be_submitted_without_quotes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $response = $this->actingAs($user)->post('/events', $this->eventData());

        $response->assertRedirect()
            ->assertSessionHas('ok', 'Saved as Level 1. Your brief is ready to submit for approval.');
        $eventId = DB::table('events')->where('title', 'Team learning session')->value('id');
        $this->assertSame(0, DB::table('quotes')->where('event_id', $eventId)->count());

        $this->actingAs($user)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Submit for approval')
            ->assertDontSee('Add quote')
            ->assertDontSee('No quote required for this event');
    }

    public function test_refreshment_approval_preview_is_part_of_package_step_and_scope_excludes_company_wide_and_overnight(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $response = $this->actingAs($user)->get('/events/new')->assertOk();
        $content = $response->getContent();
        $packageStep = strpos($content, '<h3>2. Package</h3>');
        $preview = strpos($content, 'id="package-preview"');
        $scopeStep = strpos($content, '<h3>3. Scope and cost</h3>');

        $this->assertNotFalse($packageStep);
        $this->assertNotFalse($preview);
        $this->assertNotFalse($scopeStep);
        $this->assertGreaterThan($packageStep, $preview);
        $this->assertLessThan($scopeStep, $preview);
        $response->assertDontSee('Company-wide audience')
            ->assertDontSee('Overnight travel');
    }

    public function test_draft_owner_can_edit_and_update_event_brief(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'budget_holder' => 'Operations',
        ]);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($user)->get("/events/{$eventId}/edit")
            ->assertOk()
            ->assertSee('Edit Event Brief')
            ->assertSee('value="Customer Service Basics"', false)
            ->assertSee('value="Operations"', false);

        $this->actingAs($user)->put("/events/{$eventId}", $this->eventData([
            'title' => 'Updated team learning session',
            'objective' => 'Build advanced shared skills',
        ]))->assertRedirect("/events/{$eventId}");

        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'title' => 'Updated team learning session',
            'objective' => 'Build advanced shared skills',
            'status' => 'Draft',
        ]);
    }

    public function test_only_the_owner_can_edit_a_draft_and_submitted_events_cannot_be_edited(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Draft']);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $otherUser = User::where('email', 'head@temer.et')->firstOrFail();

        $this->actingAs($otherUser)->get("/events/{$eventId}/edit")->assertForbidden();
        $this->actingAs($otherUser)->put("/events/{$eventId}", $this->eventData())->assertForbidden();

        DB::table('events')->where('id', $eventId)->update(['status' => 'Pending']);
        $this->actingAs($owner)->get("/events/{$eventId}/edit")->assertForbidden();
        $this->actingAs($owner)->put("/events/{$eventId}", $this->eventData())->assertForbidden();
    }

    public function test_draft_event_hides_approval_activity_until_submission(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Draft']);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($user)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Edit draft')
            ->assertSee('Submit for approval')
            ->assertDontSee('Approval activity')
            ->assertDontSee('Consulted')
            ->assertDontSee('Approver');

        $this->actingAs($user)->post("/events/{$eventId}/submit")->assertRedirect();
        $this->actingAs($user)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Approval activity')
            ->assertSee('id="event-activity-tab" aria-controls="event-activity" aria-selected="true"', false)
            ->assertSee('Approver');
    }

    public function test_approver_can_open_the_event_details_tab_with_the_complete_brief(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Pending',
            'objective' => 'Improve cross-team coordination.',
            'audience' => 'All branch managers',
            'budget_holder' => 'Operations',
            'event_type' => 'business',
        ]);
        $approver = User::where('email', 'ld@temer.et')->firstOrFail();

        $this->actingAs($approver)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Details')
            ->assertSee('Objective')
            ->assertSee('Improve cross-team coordination.')
            ->assertSee('Audience')
            ->assertSee('All branch managers')
            ->assertSee('Budget holder')
            ->assertSee('Operations')
            ->assertSee('Business');
    }

    public function test_event_with_quote_requirement_mentions_quotes_in_save_message(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $response = $this->actingAs($user)->post('/events', $this->eventData([
            'trainer' => 'external',
            'justification' => 'Specialist expertise is needed.',
            'total_cost' => 1000,
        ]));

        $response->assertRedirect()
            ->assertSessionHas('ok', 'Saved as Level 1. Add required quotes, then submit for approval.');
    }

    public function test_refreshment_options_match_the_four_package_choices(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $response = $this->actingAs($user)->get('/events/new')->assertOk();

        $response->assertDontSee('<option value="none"', false)
            ->assertSee('value="drinks"', false)
            ->assertSee('value="snacks"', false)
            ->assertSee('value="lunch"', false)
            ->assertSee('value="lunch_dinner"', false)
            ->assertSee('Water, tea, coffee + snack')
            ->assertSee('Water, tea, coffee + snack + lunch')
            ->assertSee('Water, tea, coffee + snack + lunch + dinner')
            ->assertSee('Fasting option');
    }

    public function test_calendar_displays_event_times_in_twelve_hour_format(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'event_date' => '2026-12-20',
            'start_time' => '09:00:00',
            'end_time' => '17:30:00',
        ]);
        $calendarUser = User::where('email', 'head@temer.et')->firstOrFail();

        $this->actingAs($calendarUser)->get('/calendar')
            ->assertOk()
            ->assertSee('9:00 AM–5:30 PM');
    }

    public function test_event_submission_has_no_lead_time_exception_or_ceo_step(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'event_date' => now()->addDay()->toDateString(),
            'total_cost' => 300001,
            'company_wide' => true,
        ]);
        DB::table('quotes')->insert([
            ['event_id' => $eventId, 'vendor' => 'Provider One', 'amount' => 100000],
            ['event_id' => $eventId, 'vendor' => 'Provider Two', 'amount' => 100000],
            ['event_id' => $eventId, 'vendor' => 'Provider Three', 'amount' => 100000],
        ]);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($user)->post("/events/{$eventId}/submit")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('approvals', [
            'event_id' => $eventId,
            'role' => 'ld_manager',
            'kind' => 'approve',
        ]);
        $this->assertDatabaseMissing('approvals', ['event_id' => $eventId, 'role' => 'ceo']);
        $this->assertDatabaseMissing('approvals', ['event_id' => $eventId, 'kind' => 'approve', 'role' => 'csco']);
    }

    public function test_business_case_is_saved_only_for_external_events(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        foreach (['learning', 'culture', 'business', 'external'] as $eventType) {
            $title = "Business case normalization {$eventType}";
            $response = $this->actingAs($user)->post('/events', $this->eventData([
                'title' => $title,
                'event_type' => $eventType,
                'business_case' => 'Submitted for every event type.',
            ]));

            $response->assertRedirect();
            $this->assertDatabaseHas('events', [
                'title' => $title,
                'event_type' => $eventType,
                'business_case' => $eventType === 'external' ? 'Submitted for every event type.' : null,
            ]);
        }
    }

    public function test_fasting_option_is_saved_only_for_refreshments_that_include_food(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        foreach (['drinks', 'snacks', 'lunch', 'lunch_dinner'] as $refreshment) {
            $title = "Fasting option normalization {$refreshment}";
            $response = $this->actingAs($user)->post('/events', $this->eventData([
                'title' => $title,
                'refreshment' => $refreshment,
                'fasting_option' => true,
            ]));

            $response->assertRedirect();
            $this->assertDatabaseHas('events', [
                'title' => $title,
                'refreshment' => $refreshment,
                'fasting_option' => $refreshment !== 'drinks',
            ]);
        }
    }

    public function test_event_requires_a_budget_holder_and_valid_event_type(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $data = $this->eventData(['event_type' => 'seminar']);
        unset($data['budget_holder']);
        $response = $this->actingAs($user)->post('/events', $data);

        $response->assertSessionHasErrors(['budget_holder', 'event_type']);
    }

    public function test_invalid_level_policy_inputs_are_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $response = $this->actingAs($user)->post('/events', $this->eventData([
            'trainer' => 'third_party',
            'venue' => 'offsite',
            'refreshment' => 'none',
            'departments' => 0,
            'total_cost' => -10,
        ]));

        $response->assertSessionHasErrors(['trainer', 'venue', 'refreshment', 'departments', 'total_cost']);
    }

    public function test_quote_can_be_saved_without_a_file(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Draft']);
        $response = $this->actingAs($user)->post("/events/{$eventId}/quote", [
            'vendor' => 'Local provider',
            'amount' => 1000,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('quotes', [
            'event_id' => $eventId,
            'vendor' => 'Local provider',
            'file' => null,
        ]);
    }

    public function test_external_provider_draft_without_justification_cannot_be_submitted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'trainer' => 'external',
            'justification' => null,
        ]);
        DB::table('quotes')->insert(['event_id' => $eventId, 'vendor' => 'Provider', 'amount' => 20000]);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $response = $this->actingAs($user)->post("/events/{$eventId}/submit");

        $response->assertSessionHasErrors();
        $this->assertDatabaseMissing('approvals', ['event_id' => $eventId]);
        $this->assertDatabaseHas('events', ['id' => $eventId, 'status' => 'Draft']);
    }

    public function test_quote_policy_requires_one_for_costed_external_meals_and_addons_and_three_above_threshold(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $base = [
            'total_cost' => 1000,
            'trainer' => 'internal',
            'venue' => 'internal',
            'refreshment' => 'drinks',
        ];
        $cases = [
            [['total_cost' => 0, 'trainer' => 'external'], 0],
            [$base, 0],
            [array_merge($base, ['trainer' => 'external']), 1],
            [array_merge($base, ['venue' => 'external']), 1],
            [array_merge($base, ['refreshment' => 'snacks']), 1],
            [array_merge($base, ['addons' => 'PA system']), 1],
            [array_merge($base, ['total_cost' => 30000, 'refreshment' => 'lunch']), 1],
            [array_merge($base, ['total_cost' => 30000.01]), 3],
        ];

        foreach ($cases as [$input, $expectedQuotes]) {
            $this->actingAs($user)->postJson('/events/preview', $input)
                ->assertOk()
                ->assertJsonPath('quotes', $expectedQuotes);
        }
    }

    public function test_event_level_depends_only_on_refreshment_option(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $cases = [
            [['refreshment' => 'drinks', 'total_cost' => 1000000, 'company_wide' => true, 'trainer' => 'external'], 1, 'Water, tea and coffee only'],
            [['refreshment' => 'snacks'], 2, 'Refreshments include food'],
            [['refreshment' => 'lunch'], 2, 'Refreshments include food'],
            [['refreshment' => 'lunch_dinner', 'total_cost' => 0], 2, 'Refreshments include food'],
        ];

        foreach ($cases as [$input, $level, $reason]) {
            $response = $this->actingAs($user)->postJson('/events/preview', $input)->assertOk();
            $response->assertJsonPath('level', $level);
            $this->assertStringContainsString($reason, implode('; ', $response->json('why')));
        }
    }

    private function eventData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Team learning session',
            'objective' => 'Build shared skills',
            'audience' => 'Team members',
            'outcome_measure' => 'Attendance',
            'budget_holder' => 'Operations',
            'event_type' => 'learning',
            'event_date' => now()->addYear()->toDateString(),
            'duration' => 'half',
            'trainer' => 'internal',
            'venue' => 'internal',
            'tier' => 'C',
        ], $overrides);
    }
}
