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
        foreach (['company_wide' => 'Company-wide audience', 'senior_guests' => 'Senior external guests', 'media_gov_guests' => 'Media or government guests', 'overnight' => 'Overnight travel'] as $k => $m) {
            if ($f($k)) {
                $why[] = $m;
            }
        }
        if ($cost > $s['l2_max']) {
            $why[] = "Cost above {$s['l2_max']} ETB";
        }
        $level = 3;
        if (! $why) {
            $level = 2;
            if (($e['trainer'] ?? '') === 'external' || ($e['venue'] ?? '') === 'external') {
                $why[] = 'External booking';
            }
            if (in_array($e['refreshment'] ?? '', ['snacks', 'lunch', 'dinner', 'lunch_dinner'])) {
                $why[] = 'Snacks or meals';
            }
            if ((int) ($e['departments'] ?? 1) > 1) {
                $why[] = 'More than one department';
            }
            if ($cost > $s['l1_max']) {
                $why[] = 'Cost above '.$s['l1_max'].' ETB';
            }
            if (! $why) {
                $level = 1;
                $why[] = 'All Level 1 conditions met';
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
                $flags[] = 'Month-end (last 3 working days)';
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

    /** Sequential chain: seq1 = recommend/endorse/content/add-ons, seq2 = main approver, seq3 = exception. Owner's own roles climb one level up. */
    public static function chain(array $e, array $ev, array $ownerRoles): array
    {
        $L = $ev['level'];
        $learn = ($e['event_type'] ?? '') === 'learning';
        $r = [];
        if ($L == 1) {
            $r[] = [1, $learn ? 'ld_manager' : 'dept_head', 'approve', 'Level 1 approval'];
        }
        if ($L == 2) {
            $r[] = [1, 'dept_head', 'endorse', 'Recommends'];
            if ($learn) {
                $r[] = [1, 'pc_director', 'endorse', 'Recommends (learning)'];
                $r[] = [1, 'ld_manager', 'approve', 'Learning content'];
            }
            $r[] = [2, 'csco', 'approve', 'Level 2 approval'];
        }
        if ($L == 3) {
            $r[] = [1, 'coo', 'endorse', 'Endorses'];
            $r[] = [1, 'csco', 'endorse', 'Endorses'];
            if ($learn) {
                $r[] = [1, 'ld_manager', 'approve', 'Learning content'];
            }
            $r[] = [2, 'ceo', 'approve', 'Level 3 approval'];
        }
        if (($ev['external'] || $ev['flags'] || in_array($e['refreshment'] ?? '', ['snacks', 'lunch', 'dinner', 'lunch_dinner'])) && ! collect($r)->contains(fn ($x) => $x[1] === 'csco' && $x[2] === 'approve')) {
            $r[] = [2, 'csco', 'approve', $ev['flags'] ? 'Protected period' : 'External booking or meals'];
        }
        if (! empty($e['addons']) && ! collect($r)->contains(fn ($x) => $x[1] === 'ld_manager' && $x[2] === 'approve')) {
            $r[] = [1, 'ld_manager', 'approve', 'Add-ons'];
        }
        if (! empty($e['addons']) && $ev['external'] && ! collect($r)->contains(fn ($x) => $x[1] === 'csco' && $x[2] === 'approve')) {
            $r[] = [2, 'csco', 'approve', 'External add-on'];
        }
        if ($ev['exception']) {
            $r[] = [3, $L == 1 ? 'csco' : 'ceo', 'approve', 'Exception'];
        }
        foreach ($r as &$x) {
            $n = 0;
            while (in_array($x[1], $ownerRoles) && $n++ < 4) {
                $x[1] = self::UP[$x[1]];
            }
        }   // no self-approval
        $seen = [];

        return array_values(array_filter($r, function ($x) use (&$seen) {
            $k = "$x[0]:$x[1]:$x[2]";

            return ! isset($seen[$k]) && ($seen[$k] = true);
        }));
    }

    /** Start the SLA clock for the next pending step. */
    public static function activate(int $eventId): void
    {
        $round = DB::table('approvals')->where('event_id', $eventId)->max('round');
        $seq = DB::table('approvals')->where('event_id', $eventId)->where('round', $round)->where('status', 'Pending')->min('seq');
        if (! $seq) {
            return;
        }
        $due = self::addWorking(now(), (int) self::settings()['sla_days'], self::holidays());
        DB::table('approvals')->where('event_id', $eventId)->where('round', $round)->where('seq', $seq)->where('status', 'Pending')->whereNull('due_at')->update(['due_at' => $due]);
    }
}
