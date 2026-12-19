<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntitySnapshot;

final class MaskingTest extends TestCase
{
    public function test_only_genuine_changes_survive_masking_and_exclusion(): void
    {
        $person = new class extends Model {};
        $person->setRawAttributes([
            'salary' => 125000, 'bonus' => 1000, 'password_hash' => 'old-hash', 'apiToken' => 'old-token',
            'credential' => 'old-credential', 'secret' => 'old-secret', 'notes' => 'old-note',
        ]);
        $policy = new AuditPolicy([
            'salary' => 'salary', 'bonus' => 'bonus', 'password_hash' => 'hash_value', 'apiToken' => 'key',
            'credential' => 'login', 'secret' => 'config', 'notes' => 'notes',
        ], masks: ['salary' => true, 'bonus' => true, 'notes' => true], excluded: ['notes']);
        $before = EntitySnapshot::capture($person, $policy);
        $person->forceFill([
            'salary' => 150000, 'password_hash' => 'new-hash', 'apiToken' => 'new-token',
            'credential' => 'new-credential', 'secret' => 'new-secret', 'notes' => 'new-note',
        ]);

        $changes = $before->changesTo(EntitySnapshot::capture($person, $policy));
        self::assertSame([[
            'field' => 'salary',
            'before' => ['present' => true, 'value' => '[MASKED]'],
            'after' => ['present' => true, 'value' => '[MASKED]'],
            'masked' => true,
        ]], $changes->jsonSerialize());
        self::assertSame([], $before->__debugInfo());
        $this->expectExceptionMessage('platform-audit-laravel::errors.snapshot_serialization');
        serialize($before);
    }

    public function test_nested_credentials_are_excluded_from_approved_array_snapshots(): void
    {
        $model = new class extends Model
        {
            protected $casts = ['settings' => 'array'];
        };
        $model->forceFill(['settings' => ['profile' => ['name' => 'Old', 'access_token' => 'private']]]);
        $policy = new AuditPolicy(['settings' => 'settings']);
        $before = EntitySnapshot::capture($model, $policy);
        $model->forceFill(['settings' => ['profile' => ['name' => 'New', 'access_token' => 'new-private']]]);

        self::assertSame([[
            'field' => 'settings',
            'before' => ['present' => true, 'value' => ['profile' => ['name' => 'Old']]],
            'after' => ['present' => true, 'value' => ['profile' => ['name' => 'New']]],
            'masked' => false,
        ]], $before->changesTo(EntitySnapshot::capture($model, $policy))->jsonSerialize());
    }

    public function test_unknown_mask_rule_is_rejected(): void
    {
        $this->expectExceptionMessage('platform-audit-laravel::errors.invalid_mask');

        new AuditPolicy(['salary' => 'salary'], masks: ['salary' => 'unknown']);
    }

    public function test_masked_normalizer_diagnostics_have_no_raw_value(): void
    {
        $model = new class extends Model {};
        $model->forceFill(['salary' => 125000]);
        $policy = new AuditPolicy(['salary' => 'salary'], ['salary' => true], [
            'salary' => static fn (int $value) => throw new LogicException((string) $value),
        ]);

        try {
            EntitySnapshot::capture($model, $policy);
            self::fail('Expected the invalid snapshot to fail.');
        } catch (InvalidArgumentException $failure) {
            self::assertSame('platform-audit-laravel::errors.invalid_value', $failure->getMessage());
            self::assertNull($failure->getPrevious());
        }
    }
}
