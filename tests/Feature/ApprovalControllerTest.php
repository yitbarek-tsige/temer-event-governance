<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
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
        $this->assertCount(0, $inbox->viewData('consultRows'));
        $this->assertCount(1, $inbox->viewData('approvalRows'));
        $this->assertSame(2, $inbox->viewData('approvalRows')->first()->round);
        $inbox->assertSee('class="row-card"', false)->assertSee('href="/events/'.$eventId.'"', false);
        $dashboard = $this->actingAs($approver)->get('/')->assertOk();
        $this->assertSame(1, $dashboard->viewData('waiting'));
        $this->assertCount(1, $dashboard->viewData('waitingItems'));
        $this->assertSame($eventId, $dashboard->viewData('waitingItems')->first()->id);

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Please revise the scope.')
            ->assertSee('Previous submission')
            ->assertDontSee('Current round')
            ->assertDontSee('Step 2');
    }

    public function test_consults_block_approvals_until_responded_and_owner_can_notify_overdue_steps(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'cal_status' => 'Proposed',
            'trainer' => 'external',
            'justification' => 'External expertise is required.',
        ]);
        DB::table('quotes')->insert(['event_id' => $eventId, 'vendor' => 'Provider', 'amount' => 20000]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $departmentHead = User::where('email', 'head@temer.et')->firstOrFail();
        $pcDirector = User::where('email', 'pc@temer.et')->firstOrFail();
        $ccso = User::where('email', 'csco@temer.et')->firstOrFail();

        $this->assertDatabaseHas('settings', ['k' => 'sla_days', 'v' => '2']);
        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();
        $consultations = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'consult')->orderBy('id')->get();
        $approvals = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'approve')->get();
        $cscoApproval = $approvals->firstWhere('role', 'csco');
        $this->assertCount(2, $consultations);
        $this->assertCount(1, $approvals);
        $this->assertNotNull($cscoApproval);
        $this->assertTrue($consultations->every(fn ($step) => $step->status === 'Pending' && $step->due_at !== null));
        $this->assertTrue($approvals->every(fn ($step) => $step->status === 'Pending' && $step->due_at === null));
        $this->assertSame(1, $this->actingAs($departmentHead)->get('/')->assertOk()->viewData('waiting'));
        $this->assertSame(0, $this->actingAs($ccso)->get('/')->assertOk()->viewData('waiting'));

        $this->actingAs($owner)->get("/events/{$eventId}")->assertDontSee('Notify');
        DB::table('approvals')->where('id', $consultations[0]->id)->update(['due_at' => now()->subMinute()]);
        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Notify')
            ->assertSee('Consulted')
            ->assertSee('Approver')
            ->assertDontSee('Informed');
        $this->actingAs($ccso)->post("/events/{$eventId}/notify")->assertForbidden();
        $this->actingAs($owner)->post("/events/{$eventId}/notify")
            ->assertRedirect()
            ->assertSessionHas('ok', 'Reminder sent to overdue participants.');
        $remindedAt = DB::table('approvals')->where('id', $consultations[0]->id)->value('reminded_at');
        $this->assertNotNull($remindedAt);

        $consultInbox = $this->actingAs($departmentHead)->get('/inbox')->assertOk();
        $this->assertCount(1, $consultInbox->viewData('consultRows'));
        $consultInbox->assertSee('Reminder from owner')
            ->assertSee(Carbon::parse($remindedAt)->format('Y-m-d'));
        $this->actingAs($ccso)->post("/approvals/{$cscoApproval->id}", ['approve' => '1'])->assertForbidden();
        $this->actingAs($departmentHead)->post("/approvals/{$consultations[0]->id}", ['approve' => '0'])->assertForbidden();

        $this->actingAs($departmentHead)->post("/approvals/{$consultations[0]->id}/respond", [])
            ->assertSessionHasErrors('comment');
        $this->actingAs($departmentHead)->post("/approvals/{$consultations[0]->id}/respond", [
            'comment' => 'Department input received.',
        ])->assertRedirect();
        $this->assertDatabaseHas('approvals', ['id' => $consultations[0]->id, 'status' => 'Responded', 'note' => 'Department input received.']);
        $this->assertDatabaseHas('approvals', ['id' => $cscoApproval->id, 'due_at' => null]);

        $this->actingAs($pcDirector)->post("/approvals/{$consultations[1]->id}/respond", [
            'comment' => 'Learning consultation complete.',
        ])->assertRedirect();
        $this->assertDatabaseMissing('approvals', ['id' => $cscoApproval->id, 'due_at' => null]);

        $activeApprovals = $this->actingAs($ccso)->get('/inbox')->assertOk();
        $this->assertCount(1, $activeApprovals->viewData('approvalRows'));
        $this->assertSame(1, $this->actingAs($ccso)->get('/')->assertOk()->viewData('waiting'));
        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Consulted')
            ->assertSee('Samuel Haile')
            ->assertSee('Comment: Department input received.')
            ->assertSee('Approver')
            ->assertSee('Selam Worku')
            ->assertSee('approval-step--responded', false)
            ->assertSee('approval-step--pending', false)
            ->assertDontSee('approval-sequence', false)
            ->assertDontSee('Current round')
            ->assertDontSee('Step 2')
            ->assertDontSee('Responded by Samuel Haile')
            ->assertDontSee('Actioned by Selam Worku')
            ->assertDontSee('Informed');
        $calendar = $this->actingAs($departmentHead)->get('/calendar')->assertOk();
        $pendingEvent = $calendar->viewData('ev')->firstWhere('id', $eventId);
        $this->assertNotNull($pendingEvent);
        $this->assertSame('Pending', $pendingEvent->status);
        $this->assertSame('Proposed', $pendingEvent->cal_status);
    }

    public function test_level_three_exception_submission_creates_only_one_ceo_approval(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'event_date' => now()->addDay()->toDateString(),
            'company_wide' => true,
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/submit", [
            'exception_reason' => 'The event date cannot be moved.',
        ])->assertRedirect();

        $ceoApprovals = DB::table('approvals')
            ->where('event_id', $eventId)
            ->where('role', 'ceo')
            ->where('kind', 'approve')
            ->get();
        $this->assertCount(1, $ceoApprovals);
        $this->assertSame('Level 3 approval and lead-time exception', $ceoApprovals->first()->why);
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
