<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $u = [['Almaz Tadesse', 'emp', 'employee', 'Sales'], ['Samuel Haile', 'head', 'dept_head', 'Sales'], ['Meron Alemu', 'ld', 'ld_manager', 'L&D'], ['Yonas Kebede', 'pc', 'pc_director', 'P&C'],
            ['Selam Worku', 'csco', 'csco', 'Corporate'], ['Biruk Assefa', 'coo', 'coo', 'Corporate'], ['Event Facilitator', 'event', 'event', 'Events']];
        foreach ($u as [$n,$e,$r,$d]) {
            User::create(['name' => $n, 'email' => "$e@temer.et", 'password' => 'Temer@2026', 'roles' => array_unique(['employee', $r]), 'department' => $d]);
        }
        foreach (['quote_threshold' => 30000] as $k => $v) {
            DB::table('settings')->insert(['k' => $k, 'v' => $v]);
        }
        DB::table('events')->insert(['owner_id' => 1, 'budget_holder' => 'Sales Department', 'title' => 'Customer Service Basics', 'event_type' => 'learning', 'event_date' => '2027-02-10', 'duration' => 'half', 'trainer' => 'internal', 'venue' => 'internal', 'tier' => 'C', 'total_cost' => 20000, 'level' => 1, 'status' => 'Approved', 'cal_status' => 'Approved', 'created_at' => now(), 'updated_at' => now()]);
    }
}
