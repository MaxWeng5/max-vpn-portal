<?php

namespace App\Console\Commands;

use App\Services\FriendBudgetService;
use Illuminate\Console\Command;

class ReconcileFriendBudget extends Command
{
    protected $signature = 'friends:budget-enforce';
    protected $description = 'Pause friends at the shared traffic cap; retry failed pauses and eligible cycle recoveries';

    public function handle(FriendBudgetService $budget): int
    {
        $result = $budget->reconcile();
        $this->line(json_encode($budget->status() + $result, JSON_THROW_ON_ERROR));
        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
