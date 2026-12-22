<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EventBriefSubmittedForReview;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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
            'budget_holder' => '',
            'total_cost' => 0,
            'event_type' => 'external',
            'business_case' => 'The required expertise is not available internally.',
        ]);
    }

    public function test_employee_cannot_set_budget_fields_when_creating_a_brief(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($user)->post('/events', $this->eventData([
            'budget_holder' => 'Untrusted budget holder',
            'total_cost' => 25000,
            'cost_per_event' => 25000,
            'cost_per_head' => 1250.50,
        ]))->assertRedirect();

        $this->assertDatabaseHas('events', [
            'title' => 'Team learning session',
            'budget_holder' => '',
            'total_cost' => 0,
            'cost_per_event' => null,
            'cost_per_head' => null,
        ]);
    }

    public function test_employee_brief_form_hides_budget_fields(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $response = $this->actingAs($user)->get('/events/new')->assertOk();

        $response->assertDontSee('name="budget_holder"', false)
            ->assertDontSee('name="total_cost"', false)
            ->assertDontSee('name="cost_per_event"', false)
            ->assertDontSee('name="cost_per_head"', false)
            ->assertSee('L&D will add the budget holder and cost estimates');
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

    public function test_recurring_daily_brief_calculates_total_and_shows_each_calendar_occurrence(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'ld@temer.et')->firstOrFail();
        $data = $this->eventData([
            'is_recurring' => '1',
            'recurrence_frequency' => 'daily',
            'recurrence_start' => '2027-01-10',
            'recurrence_end' => '2027-01-12',
            'cost_per_event' => '1250.50',
        ]);
        unset($data['event_date']);

        $this->actingAs($user)->post('/events', $data)
            ->assertRedirect();

        $event = DB::table('events')->where('title', 'Team learning session')->first();
        $this->assertSame('2027-01-10', $event->event_date);
        $this->assertSame(1, $event->is_recurring);
        $this->assertSame('daily', $event->recurrence_frequency);
        $this->assertSame('2027-01-10', $event->recurrence_start);
        $this->assertSame('2027-01-12', $event->recurrence_end);
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'cost_per_event' => 1250.50,
            'total_cost' => 3751.50,
        ]);

        $this->actingAs($user)->get("/events/{$event->id}")
            ->assertOk()
            ->assertSee('Occurrence dates (3): 2027-01-10, 2027-01-11, 2027-01-12');

        DB::table('events')->where('id', $event->id)->update(['status' => 'Approved', 'cal_status' => 'Approved']);
        $calendarUser = User::where('email', 'head@temer.et')->firstOrFail();
        $calendarResponse = $this->actingAs($calendarUser)->get('/calendar')->assertOk();
        $calendarResponse->assertSee('2027-01-10')
            ->assertSee('2027-01-11')
            ->assertSee('2027-01-12');
    }

    public function test_recurring_brief_rejects_an_end_date_more_than_three_months_after_start(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $data = $this->eventData([
            'is_recurring' => '1',
            'recurrence_frequency' => 'weekly',
            'recurrence_start' => '2027-01-01',
            'recurrence_end' => '2027-04-02',
            'cost_per_event' => '500',
        ]);
        unset($data['event_date']);

        $this->actingAs($user)->from('/events/new')->post('/events', $data)
            ->assertRedirect('/events/new')
            ->assertSessionHasErrors([
                'recurrence_end' => 'Recurring events can span a maximum of three months.',
            ]);

        $this->assertDatabaseMissing('events', ['title' => 'Team learning session']);
    }

    public function test_recurring_schedule_frequency_generates_expected_dates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $cases = [
            ['daily', '2027-01-01', '2027-01-03', ['2027-01-01', '2027-01-02', '2027-01-03']],
            ['weekly', '2027-01-01', '2027-01-20', ['2027-01-01', '2027-01-08', '2027-01-15']],
            ['biweekly', '2027-01-01', '2027-01-30', ['2027-01-01', '2027-01-15', '2027-01-29']],
            ['monthly', '2027-01-31', '2027-04-30', ['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30']],
        ];

        foreach ($cases as [$frequency, $startDate, $endDate, $expectedDates]) {
            $data = $this->eventData([
                'title' => "Recurring {$frequency} event",
                'is_recurring' => '1',
                'recurrence_frequency' => $frequency,
                'recurrence_start' => $startDate,
                'recurrence_end' => $endDate,
                'cost_per_event' => '100',
            ]);
            unset($data['event_date']);

            $this->actingAs($user)->post('/events', $data)->assertRedirect();

            $event = DB::table('events')->where('title', "Recurring {$frequency} event")->first();
            $response = $this->actingAs($user)->get("/events/{$event->id}")->assertOk();
            foreach ($expectedDates as $date) {
                $response->assertSee($date);
            }
        }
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
            ->assertDontSee('name="budget_holder"', false);

        $this->actingAs($user)->put("/events/{$eventId}", $this->eventData([
            'title' => 'Updated team learning session',
            'objective' => 'Build advanced shared skills',
        ]))->assertRedirect("/events/{$eventId}");

        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'title' => 'Updated team learning session',
            'objective' => 'Build advanced shared skills',
            'status' => 'Draft',
            'budget_holder' => '',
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
        Notification::fake();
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
        Notification::assertSentTo(User::where('email', 'ld@temer.et')->firstOrFail(), EventBriefSubmittedForReview::class);
        $this->actingAs($user)->post("/events/{$eventId}/submit")->assertForbidden();
        $this->assertSame(1, DB::table('approvals')->where('event_id', $eventId)->where('kind', 'brief')->count());
        $this->actingAs($user)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Approval activity')
            ->assertSee('id="event-activity-tab" aria-controls="event-activity" aria-selected="true"', false)
            ->assertSee('Brief and budget review')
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

    public function test_employee_cannot_open_another_owners_pending_event_but_can_open_their_own(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        $employee = User::where('email', 'emp@temer.et')->firstOrFail();
        $owner = User::create([
            'name' => 'Another employee',
            'email' => 'another.employee@temer.et',
            'password' => 'password',
            'roles' => ['employee'],
            'department' => 'Sales',
        ]);
        DB::table('events')->where('id', $eventId)->update([
            'owner_id' => $owner->id,
            'status' => 'Pending',
        ]);

        $this->actingAs($employee)->get("/events/{$eventId}")->assertNotFound();
        $this->actingAs($owner)->get("/events/{$eventId}")->assertOk();
    }

    public function test_employee_cannot_download_a_quote_for_an_unapproved_event_they_cannot_view(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $eventId = DB::table('events')->value('id');
        $employee = User::where('email', 'emp@temer.et')->firstOrFail();
        $owner = User::create([
            'name' => 'Another employee',
            'email' => 'another.employee@temer.et',
            'password' => 'password',
            'roles' => ['employee'],
            'department' => 'Sales',
        ]);
        DB::table('events')->where('id', $eventId)->update([
            'owner_id' => $owner->id,
            'status' => 'Pending',
        ]);
        Storage::disk('local')->put('quotes/private.pdf', 'private quote');
        $quoteId = DB::table('quotes')->insertGetId([
            'event_id' => $eventId,
            'vendor' => 'Private vendor',
            'amount' => 100,
            'file' => 'quotes/private.pdf',
        ]);

        $this->actingAs($employee)
            ->get("/events/{$eventId}/quotes/{$quoteId}/download")
            ->assertNotFound();

        DB::table('events')->where('id', $eventId)->update(['status' => 'Approved']);

        $this->actingAs($employee)
            ->get("/events/{$eventId}/quotes/{$quoteId}/download")
            ->assertOk();
    }

    public function test_event_with_quote_requirement_mentions_quotes_in_save_message(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'ld@temer.et')->firstOrFail();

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
        Notification::fake();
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
            'kind' => 'brief',
        ]);
        $briefApproval = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'brief')->first();
        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();
        $this->actingAs($ldManager)->post("/approvals/{$briefApproval->id}", [
            'approve' => '1',
            'budget_holder' => 'Operations',
            'total_cost' => 300001,
            'cost_per_head' => 1000,
        ])->assertRedirect();
        $this->assertDatabaseHas('approvals', [
            'event_id' => $eventId,
            'role' => 'ld_manager',
            'kind' => 'approve',
        ]);
        $this->assertDatabaseMissing('approvals', ['event_id' => $eventId, 'role' => 'ceo']);
        $this->assertDatabaseMissing('approvals', ['event_id' => $eventId, 'kind' => 'approve', 'role' => 'csco']);
        Notification::assertSentTo(User::where('email', 'ld@temer.et')->firstOrFail(), EventBriefSubmittedForReview::class);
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

    public function test_employee_can_omit_budget_holder_but_invalid_event_type_is_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $data = $this->eventData(['event_type' => 'seminar']);
        unset($data['budget_holder']);
        $response = $this->actingAs($user)->post('/events', $data);

        $response->assertSessionHasErrors(['event_type']);
    }

    public function test_invalid_level_policy_inputs_are_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'ld@temer.et')->firstOrFail();
        $response = $this->actingAs($user)->post('/events', $this->eventData([
            'trainer' => 'third_party',
            'venue' => 'offsite',
            'refreshment' => 'none',
            'departments' => 0,
            'total_cost' => -10,
        ]));

        $response->assertSessionHasErrors(['trainer', 'venue', 'refreshment', 'departments', 'total_cost']);
    }

    public function test_regular_employee_cannot_add_quotes_to_a_draft_event(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'refreshment' => 'lunch',
        ]);
        $this->actingAs($user)->get("/events/{$eventId}")
            ->assertOk()
            ->assertDontSee('Add quote')
            ->assertDontSee('Upload at least');

        $response = $this->actingAs($user)->post("/events/{$eventId}/quote", [
            'vendor' => 'Local provider',
            'amount' => 1000,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('quotes', ['event_id' => $eventId, 'vendor' => 'Local provider']);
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

        $user = User::where('email', 'ld@temer.et')->firstOrFail();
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
