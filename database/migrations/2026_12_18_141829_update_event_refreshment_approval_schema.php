<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE events MODIFY refreshment ENUM('none','drinks','snacks','lunch','dinner','lunch_dinner') NOT NULL DEFAULT 'drinks'");
        }

        if (Schema::hasColumn('events', 'refreshment')) {
            DB::table('events')->where('refreshment', 'none')->update(['refreshment' => 'drinks']);
            DB::table('events')->where('refreshment', 'dinner')->update(['refreshment' => 'lunch_dinner']);
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE events MODIFY refreshment ENUM('drinks','snacks','lunch','lunch_dinner') NOT NULL DEFAULT 'drinks'");
            DB::statement("ALTER TABLE approvals MODIFY kind ENUM('approve','consult','inform') NOT NULL");
            DB::statement("ALTER TABLE approvals MODIFY status ENUM('Pending','Responded','Approved','Rejected','Informed') NOT NULL DEFAULT 'Pending'");
        }

        if (Schema::hasColumn('events', 'fasting_meal')) {
            Schema::table('events', fn (Blueprint $table) => $table->renameColumn('fasting_meal', 'fasting_option'));
        }
        if (! Schema::hasColumn('events', 'cost_per_head')) {
            Schema::table('events', fn (Blueprint $table) => $table->decimal('cost_per_head', 12, 2)->nullable());
        }
        $obsoleteEventColumns = array_values(array_filter(['exception_reason', 'flags'], fn (string $column): bool => Schema::hasColumn('events', $column)));
        if ($obsoleteEventColumns !== []) {
            Schema::table('events', fn (Blueprint $table) => $table->dropColumn($obsoleteEventColumns));
        }
        $obsoleteApprovalColumns = array_values(array_filter(['due_at', 'reminded_at'], fn (string $column): bool => Schema::hasColumn('approvals', $column)));
        if ($obsoleteApprovalColumns !== []) {
            Schema::table('approvals', fn (Blueprint $table) => $table->dropColumn($obsoleteApprovalColumns));
        }

        DB::table('settings')->whereIn('k', [
            'l1_max', 'l2_max', 'lead_1', 'lead_2', 'lead_3', 'sla_days', 'work_start', 'work_end',
        ])->delete();
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('protected_periods');

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        foreach (DB::table('users')->whereJsonContains('roles', 'ceo')->get() as $user) {
            $hasEvents = DB::table('events')->where('owner_id', $user->id)->exists();
            $hasDecisions = DB::table('approvals')->where('decided_by', $user->id)->exists();
            if (! $hasEvents && ! $hasDecisions) {
                DB::table('users')->where('id', $user->id)->delete();

                continue;
            }

            $roles = array_values(array_diff(json_decode($user->roles, true) ?? [], ['ceo']));
            DB::table('users')->where('id', $user->id)->update([
                'roles' => json_encode($roles),
                'password' => Hash::make(Str::random(64)),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');

        if (Schema::hasColumn('events', 'fasting_option')) {
            Schema::table('events', fn (Blueprint $table) => $table->renameColumn('fasting_option', 'fasting_meal'));
        }
        if (Schema::hasColumn('events', 'cost_per_head')) {
            Schema::table('events', fn (Blueprint $table) => $table->dropColumn('cost_per_head'));
        }
        Schema::table('events', function (Blueprint $table) {
            if (! Schema::hasColumn('events', 'exception_reason')) {
                $table->text('exception_reason')->nullable();
            }
            if (! Schema::hasColumn('events', 'flags')) {
                $table->json('flags')->nullable();
            }
        });
        Schema::table('approvals', function (Blueprint $table) {
            if (! Schema::hasColumn('approvals', 'due_at')) {
                $table->timestamp('due_at')->nullable();
            }
            if (! Schema::hasColumn('approvals', 'reminded_at')) {
                $table->timestamp('reminded_at')->nullable();
            }
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE events MODIFY refreshment ENUM('drinks','snacks','lunch','lunch_dinner') NOT NULL DEFAULT 'drinks'");
            DB::statement("ALTER TABLE approvals MODIFY kind ENUM('approve','consult') NOT NULL");
            DB::statement("ALTER TABLE approvals MODIFY status ENUM('Pending','Responded','Approved','Rejected') NOT NULL DEFAULT 'Pending'");
            DB::statement("ALTER TABLE events MODIFY refreshment ENUM('none','drinks','snacks','lunch','dinner','lunch_dinner') NOT NULL DEFAULT 'drinks'");
        }

        DB::table('events')->where('refreshment', 'drinks')->update(['refreshment' => 'drinks']);
        if (! Schema::hasTable('holidays')) {
            Schema::create('holidays', fn (Blueprint $table) => [$table->date('d')->primary(), $table->string('name')]);
        }
        if (! Schema::hasTable('protected_periods')) {
            Schema::create('protected_periods', fn (Blueprint $table) => [$table->id(), $table->date('starts'), $table->date('ends'), $table->string('label')]);
        }
    }
};
