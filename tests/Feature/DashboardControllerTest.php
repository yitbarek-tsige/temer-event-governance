<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_role_sees_all_events_and_their_requested_details(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $eventUser = User::where('email', 'event@temer.et')->firstOrFail();
        $upcomingDate = now()->addDays(10)->toDateString();
        DB::table('events')->where('title', 'Customer Service Basics')->update(['event_date' => $upcomingDate]);

        $this->createEvent($owner->id, 'Pending facilitator brief', 'Pending');
        $this->createEvent($owner->id, 'Draft facilitator brief', 'Draft');
        $this->createEvent($owner->id, 'Completed facilitator brief', 'Completed');

        $response = $this->actingAs($eventUser)->get('/');

        $response->assertOk()
            ->assertSee('Customer Service Basics')
            ->assertSee('Pending facilitator brief')
            ->assertSee('Draft facilitator brief')
            ->assertSee('Completed facilitator brief')
            ->assertSee('Pending')
            ->assertSee('Approved')
            ->assertSee('Completed')
            ->assertDontSee('Main Hall')
            ->assertDontSee('External provider')
            ->assertDontSee('LED screen')
            ->assertSee('Upcoming events (next 60 days)')
            ->assertSee('Open central calendar')
            ->assertSee('href="/calendar"', false)
            ->assertDontSee('href="/events/new"', false);
        $this->assertSame(['Customer Service Basics'], $response->viewData('upcoming')->pluck('title')->all());

        $pendingEventId = DB::table('events')->where('title', 'Pending facilitator brief')->value('id');
        $this->actingAs($eventUser)->get("/events/{$pendingEventId}")
            ->assertOk()
            ->assertSee('Event details')
            ->assertSee('Main Hall')
            ->assertSee('External provider')
            ->assertSee('Refreshments')
            ->assertSee('LED screen')
            ->assertSee('External expertise is required.')
            ->assertSee('Pending')
            ->assertDontSee('Approval activity');

        $this->actingAs($eventUser)->get('/events')
            ->assertOk()
            ->assertSee('Customer Service Basics')
            ->assertSee('Pending facilitator brief')
            ->assertSee('Draft facilitator brief')
            ->assertSee('Completed facilitator brief');

        $this->actingAs($eventUser)->get('/events/new')->assertForbidden();
        $this->actingAs($eventUser)->post('/events', [])->assertForbidden();
    }

    public function test_event_role_detail_hides_approver_comments_and_post_event_reports(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $eventUser = User::where('email', 'event@temer.et')->firstOrFail();
        $eventId = $this->createEvent($owner->id, 'Completed coordinator event', 'Approved');
        DB::table('events')->where('id', $eventId)->update(['event_date' => '2025-01-10']);
        DB::table('approvals')->insert([
            [
                'event_id' => $eventId,
                'round' => 1,
                'seq' => 1,
                'role' => 'ld_manager',
                'kind' => 'consult',
                'status' => 'Responded',
                'note' => 'Private L&D comment',
            ],
            [
                'event_id' => $eventId,
                'round' => 1,
                'seq' => 2,
                'role' => 'csco',
                'kind' => 'approve',
                'status' => 'Approved',
                'note' => 'Private CCSO note',
            ],
        ]);
        DB::table('reports')->insert([
            'event_id' => $eventId,
            'attendance' => 20,
            'no_shows' => 2,
            'feedback_summary' => 'Private report feedback',
            'actual_cost' => 12000,
            'outcome_measure' => 'Attendance',
            'outcome_result' => 'Complete',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($eventUser)->get("/events/{$eventId}");
        $response
            ->assertOk()
            ->assertSee('Completed coordinator event')
            ->assertSee('Approved')
            ->assertSee('Refreshments')
            ->assertDontSee('Approval activity')
            ->assertDontSee('Private L&D comment')
            ->assertDontSee('Private CCSO note')
            ->assertDontSee('Post-event report')
            ->assertDontSee('Private report feedback')
            ->assertDontSee('Attendance');
        $this->assertMatchesRegularExpression('/<section id="event-details"[^>]*>/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/<section id="event-details"[^>]*\shidden(?:\s|>)/', $response->getContent());
    }

    public function test_event_role_can_view_approved_events_in_the_central_calendar(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $eventUser = User::where('email', 'event@temer.et')->firstOrFail();
        $approvedId = $this->createEvent($owner->id, 'Approved preparation event', 'Approved');
        $pendingId = $this->createEvent($owner->id, 'Pending preparation event', 'Pending');
        $draftId = $this->createEvent($owner->id, 'Draft preparation event', 'Draft');
        DB::table('events')->whereIn('id', [$approvedId, $pendingId, $draftId])->update([
            'event_date' => now()->addDays(5)->toDateString(),
        ]);

        $response = $this->actingAs($eventUser)->get('/calendar');

        $response->assertOk()
            ->assertSee('Approved preparation event')
            ->assertDontSee('Pending preparation event')
            ->assertDontSee('Draft preparation event');
    }

    public function test_event_lists_and_event_dashboard_are_paginated(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $eventUser = User::where('email', 'event@temer.et')->firstOrFail();
        for ($index = 1; $index <= 26; $index++) {
            $this->createEvent($owner->id, "Coordinator pagination event {$index}", 'Draft');
        }

        $dashboard = $this->actingAs($eventUser)->get('/')->assertOk()->viewData('eventRequests');
        $this->assertCount(25, $dashboard);
        $this->assertTrue($dashboard->hasMorePages());

        $secondDashboardPage = $this->actingAs($eventUser)->get('/?page=2')->assertOk()->viewData('eventRequests');
        $this->assertCount(2, $secondDashboardPage);

        $events = $this->actingAs($eventUser)->get('/events')->assertOk()->viewData('events');
        $this->assertCount(25, $events);
        $this->assertTrue($events->hasMorePages());
    }

    public function test_calendar_clash_detection_only_compares_events_at_the_same_venue_and_date(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $calendarUser = User::where('email', 'head@temer.et')->firstOrFail();
        $eventDate = '2027-05-01';
        $originalEventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $originalEventId)->update([
            'title' => 'Calendar original',
            'event_date' => $eventDate,
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'venue_name' => 'Main Hall',
        ]);
        $overlapId = $this->createEvent($owner->id, 'Calendar overlap', 'Approved');
        $otherVenueId = $this->createEvent($owner->id, 'Different venue', 'Approved');
        $otherDateId = $this->createEvent($owner->id, 'Different date', 'Approved');
        DB::table('events')->where('id', $overlapId)->update([
            'event_date' => $eventDate,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'venue_name' => 'Main Hall',
        ]);
        DB::table('events')->where('id', $otherVenueId)->update([
            'event_date' => $eventDate,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'venue_name' => 'Another Hall',
        ]);
        DB::table('events')->where('id', $otherDateId)->update([
            'event_date' => '2027-05-02',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'venue_name' => 'Main Hall',
        ]);

        $clashes = $this->actingAs($calendarUser)->get('/calendar')->assertOk()->viewData('clash');

        $this->assertCount(1, $clashes);
        $this->assertStringContainsString('Calendar original and Calendar overlap overlap at Main Hall', $clashes[0]);
    }

    public function test_employee_only_sees_their_own_and_approved_events(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $otherOwner = User::where('email', 'head@temer.et')->firstOrFail();
        $this->createEvent($otherOwner->id, 'Private draft brief', 'Draft');

        $this->actingAs($owner)->get('/events')
            ->assertOk()
            ->assertSee('Customer Service Basics')
            ->assertDontSee('Private draft brief');
    }

    public function test_dashboard_does_not_show_the_budget_vs_actual_graph(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertDontSee('Budget vs actual')
            ->assertDontSee('data-labels=\'["Budget","Actual"]\'', false);
    }

    public function test_employee_dashboard_keeps_event_lists_and_hides_approval_summary_and_graphs(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Approved',
            'event_date' => now()->addDays(10)->toDateString(),
        ]);
        $employee = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($employee)->get('/')
            ->assertOk()
            ->assertSee('dashboard-summary--employee', false)
            ->assertSee('Upcoming events (next 60 days)')
            ->assertSee('Customer Service Basics')
            ->assertSee('Your events')
            ->assertDontSee('waiting for your input or decision')
            ->assertDontSee('Events by level')
            ->assertDontSee('Events by status');
    }

    public function test_approver_dashboard_retains_the_approval_summary_and_graphs(): void
    {
        $this->seed(DatabaseSeeder::class);
        $approver = User::where('email', 'head@temer.et')->firstOrFail();

        $this->actingAs($approver)->get('/')
            ->assertOk()
            ->assertSee('waiting for your input or decision')
            ->assertSee('Events by level')
            ->assertSee('Events by status');
    }

    private function createEvent(int $ownerId, string $title, string $status): int
    {
        return DB::table('events')->insertGetId([
            'owner_id' => $ownerId,
            'budget_holder' => 'Corporate',
            'title' => $title,
            'objective' => 'Coordinate external expertise.',
            'audience' => 'All departments',
            'outcome_measure' => 'Participant feedback',
            'event_type' => 'external',
            'business_case' => 'External expertise is required.',
            'event_date' => '2025-01-10',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'duration' => 'half',
            'trainer' => 'external',
            'venue' => 'external',
            'venue_name' => 'Main Hall',
            'tier' => 'B',
            'refreshment' => 'lunch',
            'departments' => 3,
            'addons' => 'LED screen',
            'justification' => 'An external specialist is required.',
            'total_cost' => 12000,
            'level' => 2,
            'status' => $status,
            'cal_status' => 'Proposed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
