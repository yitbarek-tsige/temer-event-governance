<?php

namespace Tests\Unit;

use App\Services\Policy;
use PHPUnit\Framework\TestCase;

class PolicyTest extends TestCase
{
    public function test_level_one_learning_event_goes_to_the_ld_manager(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'learning', 'refreshment' => 'none'],
            ['level' => 1, 'external' => false, 'flags' => [], 'exception' => false],
            [],
        );

        $this->assertSame('ld_manager', $chain[0][1]);
    }

    public function test_level_one_non_learning_event_goes_to_the_department_head(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'business', 'refreshment' => 'none'],
            ['level' => 1, 'external' => false, 'flags' => [], 'exception' => false],
            [],
        );

        $this->assertSame('dept_head', $chain[0][1]);
    }

    public function test_learning_events_receive_learning_approval_steps(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'learning', 'refreshment' => 'none'],
            ['level' => 2, 'external' => false, 'flags' => [], 'exception' => false],
            [],
        );

        $this->assertSame(
            ['dept_head', 'pc_director', 'ld_manager', 'csco'],
            array_column($chain, 1),
        );
    }

    public function test_non_learning_events_do_not_receive_learning_approval_steps(): void
    {
        $chain = Policy::chain(
            ['event_type' => 'culture', 'refreshment' => 'none'],
            ['level' => 2, 'external' => false, 'flags' => [], 'exception' => false],
            [],
        );

        $this->assertSame(['dept_head', 'csco'], array_column($chain, 1));
    }
}
