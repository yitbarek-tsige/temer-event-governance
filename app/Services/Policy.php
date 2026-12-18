<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Policy
{
    const UP = ['ld_manager' => 'pc_director', 'dept_head' => 'csco', 'pc_director' => 'csco', 'csco' => 'coo'];

    public static function settings(): array
    {
        return DB::table('settings')->pluck('v', 'k')->map(fn ($v) => is_numeric($v) ? +$v : $v)->all();
    }

    public static function evaluate(array $e): array
    {
        $settings = self::settings();
        $cost = (float) ($e['total_cost'] ?? 0);
        $refreshment = $e['refreshment'] ?? 'drinks';
        $level = $refreshment === 'drinks' ? 1 : 2;
        $why = $level === 1
            ? ['Water, tea and coffee only']
            : ['Refreshments include food'];
        $issues = [];
        $isExternal = ($e['trainer'] ?? '') === 'external' || ($e['venue'] ?? '') === 'external';

        if (($e['trainer'] ?? '') === 'external' && ! trim($e['justification'] ?? '')) {
            $issues[] = 'An external provider needs a written justification.';
        }

        $quoteRequired = $cost > 0 && (
            $isExternal
            || $refreshment !== 'drinks'
            || trim((string) ($e['addons'] ?? '')) !== ''
        );
        $startTime = $e['start_time'] ?? '09:00';
        $endTime = $e['end_time'] ?? '17:00';
        $offHours = $startTime < '08:30' || $endTime > '17:30';

        return [
            'level' => $level,
            'why' => $why,
            'flags' => [],
            'issues' => $issues,
            'lead' => null,
            'need' => null,
            'exception' => false,
            'external' => $isExternal,
            'off_hours' => $offHours,
            'quotes' => $cost > $settings['quote_threshold'] ? 3 : ($quoteRequired ? 1 : 0),
        ];
    }

    public static function chain(array $e, array $ev, array $ownerRoles): array
    {
        $steps = [];
        $addConsultation = function (string $role, string $reason) use (&$steps, $ownerRoles): void {
            if (! in_array($role, $ownerRoles, true)) {
                $steps[] = [1, $role, 'consult', $reason];
            }
        };
        $addApproval = function (int $sequence, string $role, string $reason) use (&$steps, $ownerRoles): void {
            while (in_array($role, $ownerRoles, true)) {
                $role = self::UP[$role] ?? '';
                if ($role === '') {
                    return;
                }
            }
            $steps[] = [$sequence, $role, 'approve', $reason];
        };

        if ($ev['level'] === 1) {
            $steps[] = [0, 'csco', 'inform', 'Level 1 event notification'];
            $addApproval(1, 'ld_manager', 'Level 1 approval');
        } else {
            $addConsultation('ld_manager', 'L&D consultation');
            $addConsultation('dept_head', 'Department Head consultation');
            $addApproval(2, 'csco', 'Level 2 approval');
        }

        $seen = [];

        return array_values(array_filter($steps, function ($step) use (&$seen) {
            $key = "{$step[0]}:{$step[1]}:{$step[2]}";

            return ! isset($seen[$key]) && ($seen[$key] = true);
        }));
    }
}
