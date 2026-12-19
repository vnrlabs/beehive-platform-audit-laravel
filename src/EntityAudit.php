<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformAuditLaravel;

use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditEntryBuilder;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;

final class EntityAudit
{
    public function prepare(AuditEntryBuilder $entry, EntitySnapshot $before, EntitySnapshot $after): ?AuditEntry
    {
        $changes = $before->changesTo($after);

        return count($changes) === 0 ? null : $entry->withChanges($changes)->build();
    }

    public function record(?AuditEntry $entry, ?AuditRecorder $recorder = null): void
    {
        if ($entry === null) {
            return;
        }

        if ($recorder === null) {
            throw new LogicException('platform-contracts::exceptions.audit_recorder_missing');
        }

        $recorder->record($entry);
    }

    /**
     * The operation returns the successful final model, or null for a logical delete.
     *
     * @param  Closure(): ?Model  $operation
     * @param  Closure(?Model): AuditEntryBuilder  $entry
     */
    public function run(AuditPolicy $policy, ?Model $model, Closure $operation, Closure $entry): ?Model
    {
        $before = $this->snapshot($model, $policy);
        $after = $operation();
        $changes = $before->changesTo($this->snapshot($after, $policy));
        if (count($changes) !== 0) {
            $entry($after)->withChanges($changes)->record();
        }

        return $after;
    }

    private function snapshot(?Model $model, AuditPolicy $policy): EntitySnapshot
    {
        return $model === null ? EntitySnapshot::absent() : EntitySnapshot::capture($model, $policy);
    }
}
