<?php

namespace App\Jobs;

use App\Services\AsyncTaskService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Reject queued jobs left over from the removed domain automation feature. */
class ApplyDomainJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public int $domainId,
        public string $action,
        public ?int $taskId = null,
        public ?string $itemKey = null,
        public ?string $domainName = null,
    ) {}

    public function handle(): void
    {
        throw new \LogicException('Private portal domain helper is disabled');
    }

    public function failed(\Throwable $exception): void
    {
        if ($this->taskId !== null && $this->itemKey !== null) {
            app(AsyncTaskService::class)->failItem(
                $this->taskId,
                $this->itemKey,
                'Domain automation is disabled in the private portal',
            );
        }
    }
}
