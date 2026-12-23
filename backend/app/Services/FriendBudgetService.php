<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Ledger for this isolated friends database. Never derived from mutable user totals. */
class FriendBudgetService
{
    public function sourceIpLimit(): int
    {
        $limit = (int) config('friend_budget.source_ip_limit');
        if ($limit < 1 || $limit > 10) {
            throw new InvalidArgumentException('FRIEND_SOURCE_IP_LIMIT must be 1–10');
        }
        return $limit;
    }

    public function periodStart(): string
    {
        $day = (int) config('friend_budget.cycle_day');
        if ($day < 1 || $day > 28) {
            throw new InvalidArgumentException('FRIEND_BUDGET_CYCLE_DAY must be 1–28');
        }
        $now = Carbon::now(config('friend_budget.timezone'));
        $start = $now->copy()->startOfMonth()->addDays($day - 1);
        if ($now->lt($start)) {
            $start->subMonthNoOverflow();
        }
        return $start->toDateString();
    }

    public function status(): array
    {
        $limit = (int) config('friend_budget.limit_bytes');
        if ($limit <= 0) {
            throw new InvalidArgumentException('FRIEND_BUDGET_BYTES must be positive');
        }
        $period = $this->periodStart();
        $used = (int) DB::table('friend_budget_periods')->where('period_start', $period)->value('used_bytes');
        return [
            'period_start' => $period,
            'timezone' => config('friend_budget.timezone'),
            'limit_bytes' => $limit,
            'used_bytes' => $used,
            'remaining_bytes' => max(0, $limit - $used),
            'exhausted' => $used >= $limit,
        ];
    }

    public function isExhausted(): bool
    {
        return $this->status()['exhausted'];
    }

    /** Called inside the SAME transaction as the node snapshot and user delta. */
    public function recordDelta(int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Budget increments require the traffic snapshot transaction');
        }
        $period = $this->periodStart();
        DB::table('friend_budget_periods')->insertOrIgnore([
            'period_start' => $period, 'used_bytes' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Atomic increment serializes concurrent node updates on the unique period row.
        DB::table('friend_budget_periods')->where('period_start', $period)
            ->increment('used_bytes', $bytes, ['updated_at' => now()]);
    }

    /** Retry incomplete node pauses; only automatically resume accounts held by this budget. */
    public function reconcile(): array
    {
        $result = ['paused' => 0, 'resumed' => 0, 'failed' => 0, 'acquired' => false];
        $lock = Cache::lock('friends:budget-enforcement', 300);
        if (!$lock->get()) {
            return $result;
        }
        try {
            $result['acquired'] = true;
            $ban = app(BanService::class);
            if ($this->isExhausted()) {
                User::where('approval_status', 'approved')->each(function (User $user) use ($ban, &$result) {
                    if ($user->budget_hold_at === null) {
                        $user->forceFill(['budget_hold_at' => now()])->save();
                    }
                    if ($ban->isRecentlyDisabled($user)) {
                        return;
                    }
                    $result[$ban->toggleClient($user, false) ? 'paused' : 'failed']++;
                });
            } else {
                User::whereNotNull('budget_hold_at')->with('plan')->each(function (User $user) use ($ban, &$result) {
                    if ($ban->banReason($user) !== false) {
                        return; // Still disabled, expired, unapproved or individually over quota.
                    }
                    if ($ban->toggleClient($user, true)) {
                        $user->forceFill(['budget_hold_at' => null])->save();
                        $result['resumed']++;
                    } else {
                        $result['failed']++;
                    }
                });
            }
            return $result;
        } finally {
            $lock->release();
        }
    }
}
