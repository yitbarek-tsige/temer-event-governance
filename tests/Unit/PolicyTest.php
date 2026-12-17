<?php

namespace Tests\Unit;

use App\Services\Policy;
use PHPUnit\Framework\TestCase;

class PolicyTest extends TestCase
{
    public function test_level_one_events_require_ld_and_department_head_approval(): void
    {
        foreach (['learning', 'business'] as $eventType) {
            $chain = Policy::chain(
                ['event_type' => $eventType, 'refreshment' => 'drinks'],
                ['level' => 1, 'external' => false, 'flags' => [], 'exception' => false],
                [],
            );

            $this->assertSame(['ld_manager', 'dept_head'], array_column($chain, 1));
            $this->assertSame(['approve', 'approve'], array_column($chain, 2));
            $this->assertSame([1, 1], array_column($chain, 0));
        }
    }

    public function test_learning_events_receive_learning_approval_steps(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'learning', 'refreshment' => 'drinks'],
            ['level' => 2, 'external' => false, 'flags' => [], 'exception' => false],
            [],
        );

        $this->assertSame(
            ['dept_head', 'pc_director', 'csco'],
            array_column($chain, 1),
        );
        $this->assertSame(['consult', 'consult', 'approve'], array_column($chain, 2));
        $this->assertSame([1, 1, 2], array_column($chain, 0));
    }

    public function test_non_learning_events_do_not_receive_learning_approval_steps(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'culture', 'refreshment' => 'drinks'],
            ['level' => 2, 'external' => false, 'flags' => [], 'exception' => false],
            [],
        );

        $this->assertSame(['dept_head', 'csco'], array_column($chain, 1));
        $this->assertSame(['consult', 'approve'], array_column($chain, 2));
        $this->assertSame([1, 2], array_column($chain, 0));
    }

    public function test_level_three_keeps_consultations_but_only_ceo_approves(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'learning', 'refreshment' => 'lunch', 'addons' => 'LED screen'],
            ['level' => 3, 'external' => true, 'flags' => ['Public holiday'], 'exception' => false],
            [],
        );

        $this->assertSame(['coo', 'csco', 'ceo'], array_column($chain, 1));
        $this->assertSame(['consult', 'consult', 'approve'], array_column($chain, 2));
        $this->assertSame(['ceo'], array_column(array_filter($chain, fn ($step) => $step[2] === 'approve'), 1));
    }

    public function test_level_three_exception_is_included_in_a_single_ceo_approval(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'business', 'refreshment' => 'drinks'],
            ['level' => 3, 'external' => false, 'flags' => [], 'exception' => true],
            [],
        );
        $approvals = array_values(array_filter($chain, fn ($step) => $step[2] === 'approve'));

        $this->assertSame(1, count($approvals));
        $this->assertSame('ceo', $approvals[0][1]);
        $this->assertSame('Level 3 approval and lead-time exception', $approvals[0][3]);
    }

    public function test_owner_consultation_is_skipped_without_climbing_to_another_role(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'business', 'refreshment' => 'drinks'],
            ['level' => 2, 'external' => false, 'flags' => [], 'exception' => false],
            ['employee', 'dept_head'],
        );

        $this->assertSame([['csco', 'approve']], array_map(fn ($step) => [$step[1], $step[2]], $chain));
    }
}
