<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Policy v2.0 engine: levels, working days, protected periods, sequential approval chain. */
class Policy
{
    const UP = ['ld_manager' => 'pc_director', 'dept_head' => 'csco', 'pc_director' => 'csco', 'csco' => 'ceo', 'coo' => 'ceo', 'ceo' => 'ceo'];

    public static function settings(): array
    {
        return DB::table('settings')->pluck('v', 'k')->map(fn ($v) => is_numeric($v) ? +$v : $v)->all();
    }

    public static function holidays(): array
    {
        return DB::table('holidays')->pluck('d')->map(fn ($d) => substr($d, 0, 10))->all();
    }

    public static function work(Carbon $d, array $h): bool
    {
        return ! $d->isWeekend() && ! in_array($d->toDateString(), $h);
    }

    public static function workingDays($from, $to, array $h): int
    {
        $n = 0;
        $d = Carbon::parse($from)->startOfDay();
        $e = Carbon::parse($to)->startOfDay();
        while ($d < $e) {
            $d->addDay();
            if (self::work($d, $h)) {
                $n++;
            }
        }

        return $n;
    }

    public static function addWorking($from, int $n, array $h): Carbon
    {
        $d = Carbon::parse($from);
        while ($n > 0) {
            $d->addDay();
            if (self::work($d, $h)) {
                $n--;
            }
        }

        return $d;
    }

    public static function monthEnd(Carbon $date, array $h): bool
    {
        $x = $date->copy()->endOfMonth()->startOfDay();
        $c = 0;
        while ($c < 3) {
            if (self::work($x, $h)) {
                if ($x->isSameDay($date)) {
                    return true;
                }
                $c++;
            }
            $x->subDay();
        }

        return false;
    }

    public static function evaluate(array $e): array
    {
        $s = self::settings();
        $h = self::holidays();
        $f = fn ($k) => ! empty($e[$k]);
        $cost = (float) ($e['total_cost'] ?? 0);
        $why = [];
        foreach (['company_wide' => 'Company-wide audience', 'senior_guests' => 'External guests or speakers', 'media_gov_guests' => 'Media or government guests', 'overnight' => 'Overnight travel'] as $k => $m) {
            if ($f($k)) {
                $why[] = $m;
            }
        }
        if ($cost > $s['l2_max']) {
            $why[] = "Estimated cost above the Level 2 limit of {$s['l2_max']} ETB";
        }
        $level = 3;
        if (! $why) {
            $why = [];
            if (($e['trainer'] ?? '') === 'external' || ($e['venue'] ?? '') === 'external') {
                $why[] = 'External provider or venue';
            }
            if (in_array($e['refreshment'] ?? '', ['snacks', 'lunch', 'dinner', 'lunch_dinner'])) {
                $why[] = 'Snacks or meals';
            }
            if (! $f('company_wide') && (int) ($e['departments'] ?? 1) >= 2) {
                $why[] = 'Two or more departments';
            }
            if ($cost > $s['l1_max']) {
                $why[] = "Estimated cost above the Level 1 limit of {$s['l1_max']} ETB";
            }
            if (! $why) {
                $level = 1;
                $refreshmentReason = ($e['refreshment'] ?? 'drinks') === 'none' ? 'no refreshments' : 'basic drinks only';
                $why[] = "Internal provider and venue, $refreshmentReason, one department, and cost within the Level 1 limit";
            } else {
                $level = 2;
            }
        }
        $date = $e['event_date'] ?? null;
        $flags = [];
        $issues = [];
        $lead = null;
        $need = $s["lead_$level"];
        $off = false;
        if ($date) {
            $d = Carbon::parse($date);
            if (in_array($d->toDateString(), $h)) {
                $flags[] = 'Public holiday';
            }
            if (self::monthEnd($d, $h)) {
                $flags[] = 'Month-end (final three working days)';
            }
            foreach (DB::table('protected_periods')->get() as $p) {
                if ($d->toDateString() >= $p->starts && $d->toDateString() <= $p->ends) {
                    $flags[] = $p->label;
                }
            }
            $lead = self::workingDays(now(), $d, $h);
            $off = $d->isWeekend() || ($e['start_time'] ?? '09:00') < $s['work_start'] || ($e['end_time'] ?? '17:00') > $s['work_end'];
            if ($lead < $need) {
                $issues[] = "Lead time is $lead working days; Level $level needs $need. An exception is required.";
            }
        }
        $ext = ($e['trainer'] ?? '') === 'external' || ($e['venue'] ?? '') === 'external';
        if (($e['trainer'] ?? '') === 'external' && ! trim($e['justification'] ?? '')) {
            $issues[] = 'An external provider needs a written justification.';
        }
        $quoteRequired = $cost > 0 && (
            $ext
            || in_array($e['refreshment'] ?? '', ['snacks', 'lunch', 'dinner', 'lunch_dinner'], true)
            || trim((string) ($e['addons'] ?? '')) !== ''
        );

        return ['level' => $level, 'why' => $why, 'flags' => $flags, 'issues' => $issues, 'lead' => $lead, 'need' => $need, 'exception' => $lead !== null && $lead < $need, 'external' => $ext, 'off_hours' => $off,
            'quotes' => ($cost > $s['quote_threshold']) ? 3 : ($quoteRequired ? 1 : 0)];
    }

    /** Consultations precede approver steps; exception approvals remain last. */
    public static function chain(array $e, array $ev, array $ownerRoles): array
    {
        $L = $ev['level'];
        $learn = ($e['event_type'] ?? '') === 'learning';
        $approveSeq = $L === 1 ? 1 : 2;
        $r = [];
        $addConsult = function (string $role, string $why) use (&$r, $ownerRoles): void {
            if (! in_array($role, $ownerRoles, true)) {
                $r[] = [1, $role, 'consult', $why];
            }
        };
        $addApproval = function (int $seq, string $role, string $why) use (&$r): void {
            $r[] = [$seq, $role, 'approve', $why];
        };

        if ($L == 1) {
            $addApproval(1, $learn ? 'ld_manager' : 'dept_head', 'Level 1 approval');
        }
        if ($L == 2) {
            $addConsult('dept_head', 'Department Head consultation');
            if ($learn) {
                $addConsult('pc_director', 'P&C Director consultation for learning');
                $addApproval($approveSeq, 'ld_manager', 'Learning content');
            }
            $addApproval($approveSeq, 'csco', 'Level 2 approval');
        }
        if ($L == 3) {
            $addConsult('coo', 'COO consultation');
            $addConsult('csco', 'CCSO consultation');
            $addApproval($approveSeq, 'ceo', 'Level 3 approval');
            if ($learn) {
                $addApproval($approveSeq, 'ld_manager', 'Learning content');
            }
        }
        if (($ev['external'] || $ev['flags'] || in_array($e['refreshment'] ?? '', ['snacks', 'lunch', 'dinner', 'lunch_dinner'])) && ! collect($r)->contains(fn ($x) => $x[1] === 'csco' && $x[2] === 'approve')) {
            $addApproval($approveSeq, 'csco', $ev['flags'] ? 'Protected period' : 'External booking or meals');
        }
        if (! empty($e['addons']) && ! collect($r)->contains(fn ($x) => $x[1] === 'ld_manager' && $x[2] === 'approve')) {
            $addApproval($approveSeq, 'ld_manager', 'Add-ons');
        }
        if (! empty($e['addons']) && $ev['external'] && ! collect($r)->contains(fn ($x) => $x[1] === 'csco' && $x[2] === 'approve')) {
            $addApproval($approveSeq, 'csco', 'External add-on');
        }
        if ($ev['exception']) {
            $r[] = [3, $L == 1 ? 'csco' : 'ceo', 'approve', 'Exception'];
        }
        foreach ($r as &$x) {
            if ($x[2] === 'consult') {
                continue;
            }
            $n = 0;
            while (in_array($x[1], $ownerRoles) && $n++ < 4) {
                $x[1] = self::UP[$x[1]];
            }
        }
        unset($x);
        $seen = [];

        return array_values(array_filter($r, function ($x) use (&$seen) {
            $k = "$x[0]:$x[1]:$x[2]";

            return ! isset($seen[$k]) && ($seen[$k] = true);
        }));
    }

    /** Start the SLA clock for active consultations or the next approval sequence. */
    public static function activate(int $eventId): void
    {
        $round = DB::table('approvals')->where('event_id', $eventId)->max('round');
        $query = DB::table('approvals')->where('event_id', $eventId)->where('round', $round)->where('status', 'Pending');
        $pendingConsultations = (clone $query)->where('kind', 'consult')->exists();
        if ($pendingConsultations) {
            $due = self::addWorking(now(), (int) self::settings()['sla_days'], self::holidays());
            DB::table('approvals')->where('event_id', $eventId)->where('round', $round)->where('kind', 'consult')->where('status', 'Pending')->whereNull('due_at')->update(['due_at' => $due]);

            return;
        }
        $seq = (clone $query)->where('kind', 'approve')->min('seq');
        if (! $seq) {
            return;
        }
        $due = self::addWorking(now(), (int) self::settings()['sla_days'], self::holidays());
        DB::table('approvals')->where('event_id', $eventId)->where('round', $round)->where('seq', $seq)->where('status', 'Pending')->whereNull('due_at')->update(['due_at' => $due]);
    }
}
