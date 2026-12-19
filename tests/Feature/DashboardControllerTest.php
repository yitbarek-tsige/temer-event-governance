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

        $this->createEvent($owner->id, 'Pending facilitator brief', 'Pending');
        $this->createEvent($owner->id, 'Draft facilitator brief', 'Draft');

        $response = $this->actingAs($eventUser)->get('/');

        $response->assertOk()
            ->assertSee('Customer Service Basics')
            ->assertSee('Pending facilitator brief')
            ->assertSee('Draft facilitator brief')
            ->assertSee('Main Hall')
            ->assertSee('External provider')
            ->assertSee('LED screen')
            ->assertSee('External expertise is required.');

        $this->actingAs($eventUser)->get('/events')
            ->assertOk()
            ->assertSee('Customer Service Basics')
            ->assertSee('Pending facilitator brief')
            ->assertSee('Draft facilitator brief');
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

    private function createEvent(int $ownerId, string $title, string $status): void
    {
        DB::table('events')->insert([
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
