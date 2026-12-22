<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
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
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Approved',
            'event_date' => now()->subDay()->toDateString(),
            'end_time' => '12:00:00',
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Post-event report')
            ->assertSee('Save report');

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

    public function test_report_is_hidden_and_cannot_be_saved_before_event_approval(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Pending',
            'event_date' => now()->subDay()->toDateString(),
            'end_time' => '12:00:00',
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertDontSee('Post-event report')
            ->assertDontSee('name="attendance"', false);

        $this->actingAs($owner)->post("/events/{$eventId}/report", [
            'attendance' => 20,
            'no_shows' => 2,
            'actual_cost' => 25000,
            'outcome_measure' => 'Attendance',
        ])->assertForbidden();

        $this->assertDatabaseMissing('reports', ['event_id' => $eventId]);
    }

    public function test_report_is_hidden_until_approved_event_end_time_passes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        $this->travelTo(Carbon::parse('2030-01-15 10:00:00', 'Africa/Addis_Ababa'));
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Approved',
            'event_date' => '2030-01-15',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertDontSee('Post-event report')
            ->assertDontSee('name="attendance"', false);

        $this->actingAs($owner)->post("/events/{$eventId}/report", [
            'attendance' => 20,
            'no_shows' => 2,
            'actual_cost' => 25000,
            'outcome_measure' => 'Attendance',
        ])->assertForbidden();

        $this->assertDatabaseMissing('reports', ['event_id' => $eventId]);
    }

    public function test_owner_can_save_report_after_completed_event_end_time_in_addis_ababa(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        $this->travelTo(Carbon::parse('2030-01-15 18:30:00', 'UTC'));
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Completed',
            'event_date' => '2030-01-15',
            'start_time' => '09:00:00',
            'end_time' => '21:00:00',
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Post-event report')
            ->assertSee('Save report');

        $this->actingAs($owner)->post("/events/{$eventId}/report", [
            'attendance' => 20,
            'no_shows' => 2,
            'actual_cost' => 25000,
            'outcome_measure' => 'Attendance',
        ])->assertRedirect()->assertSessionHas('ok', 'Report saved.');

        $this->assertDatabaseHas('reports', [
            'event_id' => $eventId,
            'attendance' => 20,
            'no_shows' => 2,
            'actual_cost' => 25000,
        ]);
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

    public function test_completed_reports_are_paginated(): void
    {
        $this->seed(DatabaseSeeder::class);
        $template = (array) DB::table('events')->first();
        $eventId = $template['id'];
        unset($template['id']);
        DB::table('events')->where('id', $eventId)->update(['status' => 'Completed']);
        $reportData = [
            'attendance' => 10,
            'no_shows' => 1,
            'actual_cost' => 15000,
            'outcome_measure' => 'Attendance',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('reports')->insert($reportData + ['event_id' => $eventId]);

        for ($index = 1; $index <= 25; $index++) {
            $clonedEventId = DB::table('events')->insertGetId(array_merge($template, [
                'title' => "Completed report pagination event {$index}",
                'status' => 'Completed',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            DB::table('reports')->insert($reportData + ['event_id' => $clonedEventId]);
        }

        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();
        $firstPage = $this->actingAs($ldManager)->get('/reports')->assertOk()->viewData('reports');
        $this->assertCount(25, $firstPage);
        $this->assertTrue($firstPage->hasMorePages());

        $secondPage = $this->actingAs($ldManager)->get('/reports?page=2')->assertOk()->viewData('reports');
        $this->assertCount(1, $secondPage);
    }
}
