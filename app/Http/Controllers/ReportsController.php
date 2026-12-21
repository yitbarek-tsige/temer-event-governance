<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReportsController extends Controller
{
    public function index(): View
    {
        $reports = DB::table('reports as r')
            ->join('events as e', 'e.id', '=', 'r.event_id')
            ->where('e.status', 'Completed')
            ->select(
                'e.id',
                'e.title',
                'e.event_date',
                'e.total_cost as estimated_cost',
                'r.actual_cost',
                'r.attendance',
                'r.no_shows',
                'r.feedback_summary',
                'r.outcome_measure',
                'r.outcome_result',
                DB::raw('CASE WHEN r.attendance > 0 THEN r.actual_cost / r.attendance END as cost_per_participant'),
            )
            ->orderByDesc('e.event_date')
            ->paginate(25);

        return view('reports.index', compact('reports'));
    }
}
