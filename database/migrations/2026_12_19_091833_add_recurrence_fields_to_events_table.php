<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('is_recurring')->default(false)->after('event_date');
            $table->string('recurrence_frequency')->nullable()->after('is_recurring');
            $table->date('recurrence_start')->nullable()->after('recurrence_frequency');
            $table->date('recurrence_end')->nullable()->after('recurrence_start');
            $table->decimal('cost_per_event', 12, 2)->nullable()->after('total_cost');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn([
                'is_recurring',
                'recurrence_frequency',
                'recurrence_start',
                'recurrence_end',
                'cost_per_event',
            ]);
        });
    }
};
