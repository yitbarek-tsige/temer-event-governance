<?php

namespace Tests\Unit;

use App\Services\Policy;
use PHPUnit\Framework\TestCase;

class PolicyTest extends TestCase
{
    public function test_level_one_informs_ccso_and_routes_approval_to_ld(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'learning', 'refreshment' => 'drinks'],
            ['level' => 1],
            [],
        );

        $this->assertSame(
            [[0, 'csco', 'inform'], [1, 'ld_manager', 'approve']],
            array_map(fn ($step) => [$step[0], $step[1], $step[2]], $chain),
        );
    }

    public function test_food_options_consult_ld_and_department_head_before_ccso_approval(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'culture', 'refreshment' => 'lunch'],
            ['level' => 2],
            [],
        );

        $this->assertSame(
            [[1, 'ld_manager', 'consult'], [1, 'dept_head', 'consult'], [2, 'csco', 'approve']],
            array_map(fn ($step) => [$step[0], $step[1], $step[2]], $chain),
        );
    }

    public function test_owner_consultation_is_skipped_without_changing_the_required_approver(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'business', 'refreshment' => 'snacks'],
            ['level' => 2],
            ['employee', 'dept_head'],
        );

        $this->assertSame(
            [['ld_manager', 'consult'], ['csco', 'approve']],
            array_map(fn ($step) => [$step[1], $step[2]], $chain),
        );
    }

    public function test_owner_cannot_be_assigned_to_their_own_approval(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'business', 'refreshment' => 'snacks'],
            ['level' => 2],
            ['employee', 'csco', 'coo'],
        );

        $this->assertSame([['ld_manager', 'consult'], ['dept_head', 'consult']], array_map(fn ($step) => [$step[1], $step[2]], $chain));
    }
}
