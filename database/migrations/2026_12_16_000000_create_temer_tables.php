<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => [$t->json('roles')->nullable(), $t->string('department')->nullable(), $t->foreignId('manager_id')->nullable()]);
        Schema::create('settings', fn (Blueprint $t) => [$t->string('k')->primary(), $t->string('v')]);
        Schema::create('holidays', fn (Blueprint $t) => [$t->date('d')->primary(), $t->string('name')]);
        Schema::create('protected_periods', fn (Blueprint $t) => [$t->id(), $t->date('starts'), $t->date('ends'), $t->string('label')]);
        Schema::create('events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users');
            $t->string('budget_holder');
            $t->string('title');
            $t->text('objective')->nullable();
            $t->string('audience')->nullable();
            $t->string('outcome_measure')->nullable();
            $t->enum('event_type', ['learning', 'culture', 'external', 'business']);
            $t->text('business_case')->nullable();
            $t->date('event_date')->index();
            $t->time('start_time')->nullable();
            $t->time('end_time')->nullable();
            $t->enum('duration', ['1h', '2h', 'half', 'full']);
            $t->enum('trainer', ['internal', 'external']);
            $t->enum('venue', ['internal', 'external']);
            $t->string('venue_name')->nullable();
            $t->enum('tier', ['A', 'B', 'C', 'D']);
            $t->enum('refreshment', ['none', 'drinks', 'snacks', 'lunch', 'dinner', 'lunch_dinner'])->default('drinks');
            $t->unsignedInteger('departments')->default(1);
            $t->string('addons')->nullable();
            $t->text('justification')->nullable();
            $t->decimal('total_cost', 12, 2)->default(0);
            foreach (['company_wide', 'senior_guests', 'media_gov_guests', 'overnight', 'off_hours', 'fasting_meal'] as $b) {
                $t->boolean($b)->default(false);
            }
            $t->unsignedTinyInteger('level');
            $t->enum('status', ['Draft', 'Pending', 'Approved', 'Rejected', 'Completed', 'Cancelled'])->default('Draft')->index();
            $t->enum('cal_status', ['Proposed', 'Approved', 'Completed', 'Cancelled'])->default('Proposed');
            $t->json('flags')->nullable();
            $t->text('exception_reason')->nullable();
            $t->date('postponed_until')->nullable();
            $t->decimal('cancel_cost', 12, 2)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('approvals', fn (Blueprint $t) => [$t->id(), $t->foreignId('event_id')->constrained()->cascadeOnDelete(), $t->unsignedTinyInteger('seq'), $t->string('role'),
            $t->enum('kind', ['approve', 'consult']), $t->enum('status', ['Pending', 'Responded', 'Approved', 'Rejected'])->default('Pending'), $t->string('why')->nullable(),
            $t->foreignId('decided_by')->nullable(), $t->timestamp('decided_at')->nullable(), $t->text('note')->nullable(), $t->timestamp('due_at')->nullable(), $t->timestamp('reminded_at')->nullable()]);
        Schema::create('quotes', fn (Blueprint $t) => [$t->id(), $t->foreignId('event_id')->constrained()->cascadeOnDelete(), $t->string('vendor'), $t->decimal('amount', 12, 2), $t->string('file')->nullable()]);
        Schema::create('reports', fn (Blueprint $t) => [$t->id(), $t->foreignId('event_id')->unique()->constrained()->cascadeOnDelete(), $t->unsignedInteger('attendance'), $t->unsignedInteger('no_shows'),
            $t->text('feedback_summary')->nullable(), $t->decimal('actual_cost', 12, 2)->nullable(), $t->string('outcome_measure')->nullable(), $t->text('outcome_result')->nullable(), $t->timestamps()]);
    }
};
