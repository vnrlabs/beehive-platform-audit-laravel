<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntityAttributes;

final class AuditPolicyTest extends TestCase
{
    public function test_capture_reads_only_explicitly_mapped_attributes(): void
    {
        $model = new class extends Model {};
        $model->setRawAttributes(['department_code' => 'sales', 'designation' => null, 'notes' => 'excluded']);
        $capture = new EntityAttributes;

        self::assertSame([], $capture->capture($model, new AuditPolicy));
        self::assertSame(['department' => 'sales', 'title' => null], $capture->capture($model, new AuditPolicy([
            'department_code' => 'department', 'designation' => 'title',
        ])));
    }

    public function test_duplicate_field_names_fail_at_policy_construction(): void
    {
        $this->expectExceptionMessage('platform-audit-laravel::errors.duplicate_field');

        new AuditPolicy(['department_code' => 'department', 'division_code' => 'department']);
    }

    public function test_mask_must_target_an_allowed_field(): void
    {
        $this->expectExceptionMessage('platform-audit-laravel::errors.invalid_mask');

        new AuditPolicy(['department_code' => 'department'], ['salary' => true]);
    }

    public function test_relationship_field_fails_without_loading_it(): void
    {
        $model = new class extends Model
        {
            public function members(): HasMany
            {
                throw new LogicException('Must never load the relation.');
            }
        };

        $this->expectExceptionMessage('platform-audit-laravel::errors.relationship_field');
        (new EntityAttributes)->capture($model, new AuditPolicy(['members' => 'members']));
    }
}
