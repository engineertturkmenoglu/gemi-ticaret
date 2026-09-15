<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Audit\Enums\AuditEvent;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Collection;

trait InteractsWithAudit
{
    /**
     * @return Collection<int, AuditLog>
     */
    protected function auditEntries(AuditEvent $event): Collection
    {
        return $this->tenant()->runAsSystem(fn () => AuditLog::query()->where('event', $event)->orderBy('id')->get());
    }
}
