<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EventBriefSubmittedForReview;
use App\Notifications\LevelOneEventSubmitted;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApprovalControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejection_requires_a_note_and_resubmission_creates_a_new_round(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'budget_holder' => '',
            'total_cost' => 0,
            'cost_per_head' => null,
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $approver = User::where('email', 'ld@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();
        $firstRoundApproval = DB::table('approvals')->where('event_id', $eventId)->where('round', 1)->where('kind', 'brief')->first();
        $this->assertNotNull($firstRoundApproval);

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
        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Rejected')
            ->assertSee('Please revise the scope.');

        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();

        $this->assertDatabaseHas('approvals', ['event_id' => $eventId, 'round' => 1]);
        $this->assertDatabaseHas('approvals', ['event_id' => $eventId, 'round' => 2, 'kind' => 'brief']);
        $inbox = $this->actingAs($approver)->get('/inbox')->assertOk();
        $this->assertCount(1, $inbox->viewData('briefRows'));
        $this->assertCount(0, $inbox->viewData('consultRows'));
        $this->assertCount(0, $inbox->viewData('approvalRows'));
        $this->assertSame(2, $inbox->viewData('briefRows')->first()->round);
        $inbox->assertSee('class="row-card"', false)->assertSee('href="/events/'.$eventId.'"', false);
        $dashboard = $this->actingAs($approver)->get('/')->assertOk();
        $this->assertSame(1, $dashboard->viewData('waiting'));
        Notification::assertSentTo($approver, EventBriefSubmittedForReview::class);

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Please revise the scope.')
            ->assertSee('Previous submission')
            ->assertDontSee('CEO');
    }

    public function test_level_two_consults_block_ccso_until_ld_and_department_head_respond(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'refreshment' => 'snacks',
            'budget_holder' => '',
            'total_cost' => 0,
            'cost_per_head' => null,
        ]);
        DB::table('quotes')->insert(['event_id' => $eventId, 'vendor' => 'Provider', 'amount' => 20000]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $departmentHead = User::where('email', 'head@temer.et')->firstOrFail();
        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();
        $ccso = User::where('email', 'csco@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();
        $briefReview = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'brief')->first();
        $this->assertNotNull($briefReview);
        $briefInbox = $this->actingAs($ldManager)->get('/inbox')->assertOk();
        $this->assertCount(1, $briefInbox->viewData('briefRows'));
        $this->actingAs($departmentHead)->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
            'budget_holder' => 'Sales',
            'total_cost' => 20000,
        ])->assertForbidden();
        $this->actingAs($ldManager)->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
        ])->assertSessionHasErrors(['budget_holder', 'total_cost']);
        $this->actingAs($ldManager)->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
            'budget_holder' => 'Sales',
            'total_cost' => 20000,
            'cost_per_head' => 1000,
        ])->assertRedirect();
        Notification::assertSentTo($ldManager, EventBriefSubmittedForReview::class);

        $consultations = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'consult')->orderBy('id')->get();
        $ccsoApproval = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'approve')->first();
        $this->assertCount(2, $consultations);
        $this->assertSame(['ld_manager', 'dept_head'], $consultations->pluck('role')->all());
        $this->assertSame('csco', $ccsoApproval->role);
        $this->assertSame(1, $this->actingAs($departmentHead)->get('/')->assertOk()->viewData('waiting'));
        $this->assertSame(0, $this->actingAs($ccso)->get('/')->assertOk()->viewData('waiting'));
        $this->actingAs($ccso)->post("/approvals/{$ccsoApproval->id}", ['approve' => '1'])->assertForbidden();

        $this->actingAs($departmentHead)->post("/approvals/{$consultations[1]->id}/respond", [
            'comment' => 'Department input received.',
        ])->assertRedirect();
        $this->actingAs($ccso)->get('/inbox')->assertOk()->assertViewHas('approvalRows', fn ($rows) => $rows->isEmpty());

        $this->actingAs($ldManager)->post("/approvals/{$consultations[0]->id}/respond", [
            'comment' => 'L&D input received.',
        ])->assertRedirect();

        $activeApprovals = $this->actingAs($ccso)->get('/inbox')->assertOk();
        $this->assertCount(1, $activeApprovals->viewData('approvalRows'));
        $this->actingAs($ccso)->post("/approvals/{$ccsoApproval->id}", ['approve' => '1'])->assertRedirect();
        $this->assertDatabaseHas('events', ['id' => $eventId, 'status' => 'Approved']);

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Consulted')
            ->assertSee('L&D input received.')
            ->assertSee('Department input received.')
            ->assertSee('Approver')
            ->assertDontSee('<h3>Informed</h3>', false)
            ->assertDontSee('L&D (Central Calendar)', false)
            ->assertDontSee('SLA')
            ->assertDontSee('Notify');
    }

    public function test_level_one_brief_review_continues_to_the_normal_ld_approval(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'budget_holder' => '',
            'total_cost' => 0,
            'cost_per_head' => null,
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();
        $ccso = User::where('email', 'csco@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();

        Notification::assertSentTo($ldManager, EventBriefSubmittedForReview::class);
        $briefReview = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'brief')->first();
        $this->assertNotNull($briefReview);
        $this->assertDatabaseMissing('approvals', ['event_id' => $eventId, 'kind' => 'approve']);
        $this->assertDatabaseMissing('approvals', [
            'event_id' => $eventId,
            'role' => 'csco',
            'kind' => 'inform',
        ]);

        $this->actingAs($ldManager)->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
            'budget_holder' => 'Sales',
            'total_cost' => 20000,
        ])->assertRedirect();

        $approvalCount = DB::table('approvals')->where('event_id', $eventId)->count();
        $this->actingAs($ldManager)->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
            'budget_holder' => 'Sales',
            'total_cost' => 20000,
        ])->assertForbidden();
        $this->assertSame($approvalCount, DB::table('approvals')->where('event_id', $eventId)->count());

        $this->assertDatabaseHas('approvals', [
            'event_id' => $eventId,
            'role' => 'ld_manager',
            'kind' => 'approve',
        ]);
        $this->assertDatabaseMissing('approvals', ['event_id' => $eventId, 'kind' => 'approve', 'role' => 'csco']);
        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('L&D Manager')
            ->assertSee('Brief and budget review')
            ->assertDontSee('Informed');
    }

    public function test_ld_budget_review_waits_for_required_quotes_before_continuing(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'refreshment' => 'lunch',
            'budget_holder' => '',
            'total_cost' => 0,
            'cost_per_head' => null,
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/submit")->assertRedirect();
        $briefReview = DB::table('approvals')->where('event_id', $eventId)->where('kind', 'brief')->first();
        $this->assertNotNull($briefReview);
        $this->assertSame(0, DB::table('quotes')->where('event_id', $eventId)->count());
        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertDontSee('Add quote')
            ->assertDontSee('Upload at least');
        $this->actingAs($owner)->post("/events/{$eventId}/quote", [
            'vendor' => 'Employee quote',
            'amount' => 1000,
        ])->assertForbidden();

        $this->actingAs($ldManager)->from("/events/{$eventId}")->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
            'budget_holder' => 'Sales',
            'total_cost' => 0,
        ])->assertRedirect("/events/{$eventId}")
            ->assertSessionHasErrors([
                'total_cost' => 'Upload at least 1 written quote(s) before L&D can approve this budget; 0 are attached.',
            ]);

        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'status' => 'Pending',
            'budget_holder' => 'Sales',
            'total_cost' => 0,
        ]);
        $this->assertDatabaseHas('approvals', ['id' => $briefReview->id, 'status' => 'Pending']);
        $this->actingAs($ldManager)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('Add quote')
            ->assertSee('Upload at least 1 written quote(s)');
        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertDontSee('Add quote')
            ->assertDontSee('Upload at least');

        $this->actingAs($ldManager)->post("/events/{$eventId}/quote", [
            'vendor' => 'Provider 1',
            'amount' => 10000,
        ])->assertRedirect()
            ->assertSessionHas('ok', 'Quote added successfully. L&D can approve once all required quotes are attached.');
        $quote = DB::table('quotes')->where('event_id', $eventId)->first();
        $this->actingAs($owner)->delete("/events/{$eventId}/quotes/{$quote->id}")->assertForbidden();

        $this->actingAs($ldManager)->from("/events/{$eventId}")->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
            'budget_holder' => 'Sales',
            'total_cost' => 35000,
            'cost_per_head' => 1750,
        ])->assertRedirect("/events/{$eventId}")
            ->assertSessionHasErrors([
                'total_cost' => 'Upload at least 3 written quote(s) before L&D can approve this budget; 1 are attached.',
            ]);

        for ($quoteNumber = 2; $quoteNumber <= 3; $quoteNumber++) {
            $this->actingAs($ldManager)->post("/events/{$eventId}/quote", [
                'vendor' => "Provider {$quoteNumber}",
                'amount' => 10000,
            ])->assertRedirect();
        }

        $this->actingAs($ldManager)->post("/approvals/{$briefReview->id}", [
            'approve' => '1',
            'budget_holder' => 'Sales',
            'total_cost' => 35000,
            'cost_per_head' => 1750,
        ])->assertRedirect();

        $this->assertDatabaseHas('approvals', [
            'event_id' => $eventId,
            'round' => 2,
            'kind' => 'approve',
            'role' => 'csco',
        ]);
        $this->assertSame(3, DB::table('quotes')->where('event_id', $eventId)->count());
        Notification::assertSentTo($ldManager, EventBriefSubmittedForReview::class);
    }

    public function test_ccso_can_open_their_in_app_event_notification(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        $ccso = User::where('email', 'csco@temer.et')->firstOrFail();
        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => LevelOneEventSubmitted::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $ccso->id,
            'data' => json_encode(['event_id' => $eventId]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($ccso)->post("/notifications/{$notificationId}/open")
            ->assertRedirect("/events/{$eventId}");

        $this->assertDatabaseHas('notifications', [
            'id' => $notificationId,
            'notifiable_id' => $ccso->id,
        ]);
        $this->assertNotNull(DB::table('notifications')->where('id', $notificationId)->value('read_at'));

        $employee = User::where('email', 'emp@temer.et')->firstOrFail();
        $this->actingAs($employee)->post("/notifications/{$notificationId}/open")->assertForbidden();
    }

    public function test_ld_manager_can_open_their_brief_notification(): void
    {
        $this->seed(DatabaseSeeder::class);
        $event = DB::table('events')->first();
        DB::table('events')->where('id', $event->id)->update([
            'status' => 'Draft',
            'budget_holder' => '',
            'total_cost' => 0,
            'cost_per_head' => null,
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$event->id}/submit")->assertRedirect();
        $notification = DB::table('notifications')
            ->where('type', EventBriefSubmittedForReview::class)
            ->where('notifiable_id', $ldManager->id)
            ->firstOrFail();
        $this->actingAs($ldManager)->get('/')
            ->assertOk()
            ->assertSee('New event notifications')
            ->assertSee($event->title);

        $this->actingAs($ldManager)->post("/notifications/{$notification->id}/open")
            ->assertRedirect("/events/{$event->id}");

        $this->assertNotNull(DB::table('notifications')->where('id', $notification->id)->value('read_at'));
        $this->actingAs($owner)->post("/notifications/{$notification->id}/open")->assertForbidden();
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
        ]);

        $this->actingAs($approver)->post("/approvals/{$approvalId}", ['approve' => '1'])->assertRedirect();

        $this->assertDatabaseHas('approvals', ['id' => $approvalId, 'status' => 'Approved', 'note' => null]);
    }

    public function test_consultations_and_approval_can_be_completed_from_event_details(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Pending']);
        $consultationIds = [];
        foreach (['ld_manager', 'dept_head'] as $role) {
            $consultationIds[$role] = DB::table('approvals')->insertGetId([
                'event_id' => $eventId,
                'round' => 1,
                'seq' => 1,
                'role' => $role,
                'kind' => 'consult',
                'status' => 'Pending',
            ]);
        }
        $approvalId = DB::table('approvals')->insertGetId([
            'event_id' => $eventId,
            'round' => 1,
            'seq' => 2,
            'role' => 'csco',
            'kind' => 'approve',
            'status' => 'Pending',
        ]);
        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();
        $departmentHead = User::where('email', 'head@temer.et')->firstOrFail();
        $ccso = User::where('email', 'csco@temer.et')->firstOrFail();

        $this->actingAs($ldManager)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('action="/approvals/'.$consultationIds['ld_manager'].'/respond"', false)
            ->assertSee('Send comment');
        $this->actingAs($ldManager)->from("/events/{$eventId}")->post("/approvals/{$consultationIds['ld_manager']}/respond", [
            'comment' => 'L&D has reviewed this event.',
        ])->assertRedirect("/events/{$eventId}");

        $this->actingAs($departmentHead)->from("/events/{$eventId}")->post("/approvals/{$consultationIds['dept_head']}/respond", [
            'comment' => 'Department review complete.',
        ])->assertRedirect("/events/{$eventId}");

        $this->actingAs($ccso)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('action="/approvals/'.$approvalId.'"', false)
            ->assertSee('Approve')
            ->assertSee('Reject');
        $this->actingAs($ccso)->from("/events/{$eventId}")->post("/approvals/{$approvalId}", ['approve' => '1'])
            ->assertRedirect("/events/{$eventId}");

        $this->assertDatabaseHas('events', ['id' => $eventId, 'status' => 'Approved']);
        $this->assertDatabaseHas('approvals', [
            'id' => $approvalId,
            'status' => 'Approved',
            'decided_by' => $ccso->id,
        ]);
    }

    public function test_approval_inbox_uses_separate_paged_results(): void
    {
        $this->seed(DatabaseSeeder::class);
        $ldManager = User::where('email', 'ld@temer.et')->firstOrFail();
        $template = (array) DB::table('events')->first();
        $eventId = $template['id'];
        unset($template['id']);
        DB::table('events')->where('id', $eventId)->update(['status' => 'Pending']);

        for ($index = 0; $index < 26; $index++) {
            $approvalEventId = $index === 0
                ? $eventId
                : DB::table('events')->insertGetId(array_merge($template, [
                    'title' => "Inbox pagination event {$index}",
                    'status' => 'Pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            DB::table('approvals')->insert([
                'event_id' => $approvalEventId,
                'round' => 1,
                'seq' => 1,
                'role' => 'ld_manager',
                'kind' => 'approve',
                'status' => 'Pending',
            ]);
        }

        $firstPage = $this->actingAs($ldManager)->get('/inbox')->assertOk()->viewData('approvalRows');
        $this->assertCount(25, $firstPage);
        $this->assertTrue($firstPage->hasMorePages());

        $secondPage = $this->actingAs($ldManager)->get('/inbox?approval_page=2')->assertOk()->viewData('approvalRows');
        $this->assertCount(1, $secondPage);
    }

    public function test_approval_activity_timestamps_are_displayed_in_addis_ababa_time(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        $decider = User::where('email', 'ld@temer.et')->firstOrFail();
        DB::table('approvals')->insert([
            'event_id' => $eventId,
            'round' => 1,
            'seq' => 1,
            'role' => 'ld_manager',
            'kind' => 'approve',
            'status' => 'Approved',
            'decided_by' => $decider->id,
            'decided_at' => '2026-03-10 06:30:00',
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('2026-03-10 09:30 EAT');
    }
}
