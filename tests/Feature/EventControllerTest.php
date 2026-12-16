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

    public function test_fasting_meal_is_saved_only_for_refreshments_that_include_food(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        foreach (['none', 'drinks', 'snacks', 'lunch', 'dinner', 'lunch_dinner'] as $refreshment) {
            $title = "Fasting meal normalization {$refreshment}";
            $response = $this->actingAs($user)->post('/events', $this->eventData([
                'title' => $title,
                'refreshment' => $refreshment,
                'fasting_meal' => true,
            ]));

            $response->assertRedirect();
            $this->assertDatabaseHas('events', [
                'title' => $title,
                'refreshment' => $refreshment,
                'fasting_meal' => ! in_array($refreshment, ['none', 'drinks'], true),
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
            'refreshment' => 'coffee',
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

    public function test_quote_policy_requires_one_for_costed_external_meals_and_addons_and_three_above_threshold(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $base = [
            'total_cost' => 1000,
            'trainer' => 'internal',
            'venue' => 'internal',
            'refreshment' => 'none',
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

    public function test_event_levels_follow_the_level_one_two_and_three_criteria(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'emp@temer.et')->firstOrFail();
        $base = [
            'trainer' => 'internal',
            'venue' => 'internal',
            'refreshment' => 'drinks',
            'departments' => 1,
            'total_cost' => 50000,
        ];
        $cases = [
            [$base, 1, 'Internal provider and venue'],
            [array_merge($base, ['trainer' => 'external']), 2, 'External provider or venue'],
            [array_merge($base, ['venue' => 'external']), 2, 'External provider or venue'],
            [array_merge($base, ['refreshment' => 'none']), 1, 'no refreshments'],
            [array_merge($base, ['refreshment' => 'snacks']), 2, 'Snacks or meals'],
            [array_merge($base, ['refreshment' => 'lunch']), 2, 'Snacks or meals'],
            [array_merge($base, ['departments' => 2]), 2, 'Two or more departments'],
            [array_merge($base, ['total_cost' => 50000.01]), 2, 'Level 1 limit'],
            [array_merge($base, ['total_cost' => 300000]), 2, 'Level 1 limit'],
            [array_merge($base, ['company_wide' => true]), 3, 'Company-wide audience'],
            [array_merge($base, ['senior_guests' => true]), 3, 'External guests or speakers'],
            [array_merge($base, ['media_gov_guests' => true]), 3, 'Media or government guests'],
            [array_merge($base, ['overnight' => true]), 3, 'Overnight travel'],
            [array_merge($base, ['total_cost' => 300000.01]), 3, 'Level 2 limit'],
            [array_merge($base, ['total_cost' => 300001, 'trainer' => 'external']), 3, 'Level 2 limit'],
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
