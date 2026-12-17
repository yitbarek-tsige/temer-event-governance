<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_save_report_and_other_event_viewers_see_read_only_report(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/report", [
            'attendance' => 20,
            'no_shows' => 2,
            'feedback_summary' => 'Participants found it useful.',
            'actual_cost' => 25000,
            'outcome_measure' => 'Attendance',
            'outcome_result' => 'Target reached.',
        ])->assertRedirect()->assertSessionHas('ok', 'Report saved.');

        $this->assertDatabaseHas('events', ['id' => $eventId, 'status' => 'Completed']);
        $this->assertDatabaseHas('reports', [
            'event_id' => $eventId,
            'attendance' => 20,
            'no_shows' => 2,
            'actual_cost' => 25000,
            'outcome_result' => 'Target reached.',
        ]);

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Over budget')
            ->assertSee('Cost per participant')
            ->assertSee('1,250.00 ETB')
            ->assertSee('report-metrics', false)
            ->assertSee('report-details', false)
            ->assertSee('Edit report');
        $this->actingAs($owner)->get("/events/{$eventId}?edit_report=1")
            ->assertOk()
            ->assertSee('Update report')
            ->assertSee('value="25000"', false);

        $viewer = User::where('email', 'ld@temer.et')->firstOrFail();
        $this->actingAs($viewer)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Participants found it useful.')
            ->assertDontSee('Update report')
            ->assertDontSee('name="actual_cost"', false);
    }

    public function test_reports_page_lists_completed_events_for_allowed_roles(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Completed']);
        DB::table('reports')->insert([
            'event_id' => $eventId,
            'attendance' => 10,
            'no_shows' => 1,
            'feedback_summary' => 'Participants rated the event highly.',
            'actual_cost' => 15000,
            'outcome_measure' => 'Attendance',
            'outcome_result' => 'Target met',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();
        $this->actingAs($ldManager)->get('/reports')
            ->assertOk()
            ->assertSee('Customer Service Basics')
            ->assertSee('1,500.00 ETB')
            ->assertSee('Participants rated the event highly.')
            ->assertSee('report-card', false)
            ->assertSee('report-metrics', false)
            ->assertSee('report-details', false)
            ->assertSee('<h3 class="report-title">Customer Service Basics</h3>', false)
            ->assertDontSee('<a href="'.route('events.show', $eventId).'"', false);

        $employee = User::where('email', 'emp@temer.et')->firstOrFail();
        $this->actingAs($employee)->get('/reports')->assertForbidden();
    }
}
