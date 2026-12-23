<?php

namespace App\Services;

use App\Models\AsyncTask;
use App\Models\Domain;
use LogicException;

/** Domain automation is unavailable in the isolated friends portal. */
class DomainService
{
    private function disabled(): never
    {
        throw new LogicException('Private portal domain helper is disabled');
    }

    public function submit(string $action, int $domainId, string $domainName): AsyncTask
    {
        $this->disabled();
    }

    public function apply(Domain $domain): array
    {
        $this->disabled();
    }

    public function renew(Domain $domain): array
    {
        $this->disabled();
    }

    public function remove(Domain $domain): array
    {
        $this->disabled();
    }

    public function status(Domain $domain): array
    {
        $this->disabled();
    }
}
