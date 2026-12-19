<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuoteControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_quote_files_are_optional_and_available_to_event_viewers(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update(['status' => 'Draft', 'total_cost' => 30001]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->post("/events/{$eventId}/quote", [
            'vendor' => 'No-file provider',
            'amount' => 1000,
        ])->assertRedirect()->assertSessionHas('ok', 'Quote added successfully. Submit the brief when all required quotes are ready.');

        $this->actingAs($owner)->post("/events/{$eventId}/quote", [
            'vendor' => 'File provider',
            'amount' => 2000,
            'file' => UploadedFile::fake()->createWithContent('estimate.pdf', 'fake pdf content'),
        ])->assertRedirect()->assertSessionHas('ok', 'Quote added successfully. Submit the brief when all required quotes are ready.');

        $quote = DB::table('quotes')->where('event_id', $eventId)->where('vendor', 'File provider')->first();
        $this->assertNotNull($quote->file);
        Storage::disk('local')->assertExists($quote->file);

        $viewer = User::where('email', 'head@temer.et')->firstOrFail();
        $this->actingAs($viewer)->get("/events/{$eventId}")
            ->assertOk()
            ->assertSee('No-file provider')
            ->assertSee('File provider')
            ->assertSee('<b>Quote</b>', false)
            ->assertDontSee('of 3 needed')
            ->assertSee(route('events.quotes.download', [$eventId, $quote->id]));

        $this->actingAs($viewer)->get(route('events.quotes.download', [$eventId, $quote->id]))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_zero_quote_requirement_hides_quote_message_and_form(): void
    {
        $this->seed(DatabaseSeeder::class);

        $eventId = DB::table('events')->value('id');
        DB::table('events')->where('id', $eventId)->update([
            'status' => 'Draft',
            'total_cost' => 1000,
            'trainer' => 'internal',
            'venue' => 'internal',
            'refreshment' => 'drinks',
        ]);
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();

        $this->actingAs($owner)->get("/events/{$eventId}")
            ->assertOk()
            ->assertDontSee('<b>Quote</b>', false)
            ->assertDontSee('No quote required for this event')
            ->assertDontSee('Quote file (optional)')
            ->assertDontSee('Add quote')
            ->assertDontSee('name="vendor"', false)
            ->assertDontSee('name="amount"', false)
            ->assertDontSee('name="file"', false)
            ->assertSee('Submit for approval');
    }

    public function test_owner_can_delete_quotes_only_while_event_is_draft_or_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);
        $eventId = DB::table('events')->value('id');
        $owner = User::where('email', 'emp@temer.et')->firstOrFail();
        $quoteId = DB::table('quotes')->insertGetId([
            'event_id' => $eventId,
            'vendor' => 'Quote to delete',
            'amount' => 1000,
        ]);

        DB::table('events')->where('id', $eventId)->update(['status' => 'Approved']);
        $this->actingAs($owner)->delete(route('events.quotes.destroy', [$eventId, $quoteId]))->assertForbidden();
        $this->assertDatabaseHas('quotes', ['id' => $quoteId]);

        DB::table('events')->where('id', $eventId)->update(['status' => 'Draft']);
        $viewer = User::where('email', 'head@temer.et')->firstOrFail();
        $this->actingAs($viewer)->delete(route('events.quotes.destroy', [$eventId, $quoteId]))->assertForbidden();
        $this->assertDatabaseHas('quotes', ['id' => $quoteId]);

        DB::table('events')->where('id', $eventId)->update(['status' => 'Rejected']);
        $this->actingAs($owner)->delete(route('events.quotes.destroy', [$eventId, $quoteId]))
            ->assertRedirect()
            ->assertSessionHas('ok', 'Quote deleted.');
        $this->assertDatabaseMissing('quotes', ['id' => $quoteId]);
    }
}
