<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformAuditLaravel;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use SensitiveParameter;
use VnrLabs\Beehive\PlatformContracts\FieldChange;
use VnrLabs\Beehive\PlatformContracts\FieldChangeCollection;
use VnrLabs\Beehive\PlatformContracts\FieldValue;

final readonly class EntitySnapshot
{
    private function __construct(#[SensitiveParameter] private array $values, private ?AuditPolicy $policy = null) {}

    public static function capture(Model $model, AuditPolicy $policy): self
    {
        return new self((new EntityAttributes)->capture($model, $policy), $policy);
    }

    public static function absent(): self
    {
        return new self([]);
    }

    public function changesTo(self $after): FieldChangeCollection
    {
        if ($this->policy !== null && $after->policy !== null && $this->policy !== $after->policy) {
            throw new LogicException('platform-audit-laravel::errors.mismatched_policy');
        }

        return new FieldChangeCollection($this->changes($after));
    }

    /** @return iterable<FieldChange> */
    private function changes(self $after): iterable
    {
        foreach ($this->values + $after->values as $field => $_) {
            $beforePresent = array_key_exists($field, $this->values);
            $afterPresent = array_key_exists($field, $after->values);
            $previous = $this->values[$field] ?? null;
            $current = $after->values[$field] ?? null;
            if ($beforePresent === $afterPresent && $previous === $current) {
                continue;
            }

            $masked = isset(($this->policy ?? $after->policy)?->masks[$field]);

            yield new FieldChange(
                $field,
                $beforePresent ? FieldValue::present($masked ? '[MASKED]' : $previous) : FieldValue::absent(),
                $afterPresent ? FieldValue::present($masked ? '[MASKED]' : $current) : FieldValue::absent(),
                $masked,
            );
        }
    }

    public function __serialize(): never
    {
        throw new LogicException('platform-audit-laravel::errors.snapshot_serialization');
    }

    public function __debugInfo(): array
    {
        return [];
    }
}
