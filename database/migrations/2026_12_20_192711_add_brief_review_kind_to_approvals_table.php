<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE approvals MODIFY kind ENUM('approve','consult','inform','brief') NOT NULL");
        } elseif (DB::getDriverName() === 'sqlite') {
            Schema::table('approvals', function (Blueprint $table): void {
                $table->string('kind')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE approvals MODIFY kind ENUM('approve','consult','inform') NOT NULL");
        } elseif (DB::getDriverName() === 'sqlite') {
            if (DB::table('approvals')->where('kind', 'brief')->exists()) {
                throw new RuntimeException('Brief review approvals must be removed before rolling back this migration.');
            }

            Schema::table('approvals', function (Blueprint $table): void {
                $table->enum('kind', ['approve', 'consult', 'inform'])->change();
            });
        }
    }
};
