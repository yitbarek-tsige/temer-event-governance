<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApprovalControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejection_requires_a_note_and_resubmission_creates_a_new_round(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Draft']);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $approver = User::where('email', 'ld@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();
        $firstRoundApproval = DB::table('approvals')->where('event_id', $eventId)->where('round', 1)->first();

        $this->actingAs($approver)->from("/events/{$eventId}")->post("/approvals/{$firstRoundApproval->id}", [
            'approve' => '0',
        ])->assertSessionHasErrors(['note' => 'A rejection reason is required.']);

        $this->actingAs($approver)->post("/approvals/{$firstRoundApproval->id}", [
            'approve' => '0',
            'note' => 'Please revise the scope.',
        ])->assertRedirect();
        $this->assertDatabaseHas('approvals', [
            'id' => $firstRoundApproval->id,
            'status' => 'Rejected',
            'note' => 'Please revise the scope.',
        ]);
        $this->assertDatabaseHas('events', ['id' => $eventId, 'status' => 'Rejected']);

        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();

        $this->assertDatabaseHas('approvals', ['event_id' => $eventId, 'round' => 1]);
        $this->assertDatabaseHas('approvals', ['event_id' => $eventId, 'round' => 2]);
        $inbox = $this->actingAs($approver)->get('/inbox')->assertOk();
        $this->assertCount(1, $inbox->viewData('rows'));
        $this->assertSame(2, $inbox->viewData('rows')->first()->round);
        $inbox->assertSee('class="row-card"', false)->assertSee('href="/events/'.$eventId.'"', false);
        $dashboard = $this->actingAs($approver)->get('/')->assertOk();
        $this->assertSame(1, $dashboard->viewData('waiting'));
        $this->assertCount(1, $dashboard->viewData('waitingItems'));
        $this->assertSame($eventId, $dashboard->viewData('waitingItems')->first()->id);

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Please revise the scope.')
            ->assertSee('Earlier round 1')
            ->assertSee('Current round 2');
    }

    public function test_approval_note_is_optional(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Pending']);
        $approver = User::where('email', 'ld@temer.et')->firstOrFail();
        $approvalId = DB::table('approvals')->insertGetId([
            'event_id' => $eventId,
            'round' => 1,
            'seq' => 1,
            'role' => 'ld_manager',
            'kind' => 'approve',
            'status' => 'Pending',
            'due_at' => now()->addDay(),
        ]);

        $this->actingAs($approver)->post("/approvals/{$approvalId}", ['approve' => '1'])->assertRedirect();

        $this->assertDatabaseHas('approvals', ['id' => $approvalId, 'status' => 'Approved', 'note' => null]);
    }
}
