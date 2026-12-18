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
            ['Selam Worku', 'csco', 'csco', 'Corporate'], ['Biruk Assefa', 'coo', 'coo', 'Corporate'], ['Tigist Negash', 'ceo', 'ceo', 'Corporate'], ['Event Facilitator', 'event', 'event', 'Events']];
        foreach ($u as [$n,$e,$r,$d]) {
            User::create(['name' => $n, 'email' => "$e@temer.et", 'password' => 'Temer@2026', 'roles' => array_unique(['employee', $r]), 'department' => $d]);
        }
        foreach (['l1_max' => 50000, 'l2_max' => 300000, 'quote_threshold' => 30000, 'lead_1' => 2, 'lead_2' => 2, 'lead_3' => 2, 'sla_days' => 2, 'work_start' => '08:30', 'work_end' => '17:30'] as $k => $v) {
            DB::table('settings')->insert(['k' => $k, 'v' => $v]);
        }
        foreach (['2027-01-07' => 'Genna', '2027-01-19' => 'Timkat', '2027-03-02' => 'Adwa Victory', '2027-05-01' => 'Labour Day', '2027-09-11' => 'Enkutatash', '2027-09-27' => 'Meskel'] as $d => $n) {
            DB::table('holidays')->insert(['d' => $d, 'name' => $n]);
        }
        DB::table('protected_periods')->insert([['starts' => '2027-07-01', 'ends' => '2027-07-07', 'label' => 'Year-end closing'], ['starts' => '2027-03-20', 'ends' => '2027-03-26', 'label' => 'Project handover']]);
        DB::table('events')->insert(['owner_id' => 1, 'budget_holder' => 'Sales Department', 'title' => 'Customer Service Basics', 'event_type' => 'learning', 'event_date' => '2027-02-10', 'duration' => 'half', 'trainer' => 'internal', 'venue' => 'internal', 'tier' => 'C', 'total_cost' => 20000, 'level' => 1, 'status' => 'Approved', 'cal_status' => 'Approved', 'created_at' => now(), 'updated_at' => now()]);
    }
}
