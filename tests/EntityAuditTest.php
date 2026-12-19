<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntityAudit;
use VnrLabs\Beehive\PlatformAuditLaravel\EntitySnapshot;
use VnrLabs\Beehive\PlatformContracts\ActorReference;
use VnrLabs\Beehive\PlatformContracts\AuditContext;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\RequestId;

final class EntityAuditTest extends TestCase
{
    public function test_preparation_uses_publisher_identity_and_keeps_safe_data_detached(): void
    {
        $model = new class extends Model {};
        $model->forceFill(['department_code' => 'Sales', 'salary' => 1000]);
        $policy = new AuditPolicy(['department_code' => 'department', 'salary' => 'salary'], ['salary' => true]);
        $before = EntitySnapshot::capture($model, $policy);
        $model->forceFill(['department_code' => 'Operations', 'salary' => 2000]);
        $after = EntitySnapshot::capture($model, $policy);

        $date = new DateTimeImmutable('2026-12-12T08:00:00Z');
        $actor = new ActorReference('account', 'operator-1');
        $request = new RequestId('request-1');
        $correlation = new CorrelationId('correlation-1');
        $context = new AuditContext($date, $actor, $request, $correlation, 'operation-1', 'tenant-1');
        $factory = new AuditEntryFactory('example/people', recorder: static fn () => throw new LogicException('Preparation cannot resolve a recorder.'));
        $metadata = ['source' => ['import']];
        $builder = $factory->create('person.updated', 'person', '42', $context)->withMetadata($metadata);
        $helper = new EntityAudit;
        $prepared = $helper->prepare($builder, $before, $after);
        $model->forceFill(['department_code' => 'Another department']);
        $metadata['source'][0] = 'changed';

        self::assertSame('example/people', $prepared->packageName);
        self::assertSame('person.updated', $prepared->action);
        self::assertSame('42', $prepared->subjectId);
        self::assertEquals($date, $prepared->occurredAt);
        self::assertSame($actor, $prepared->actor);
        self::assertSame($request, $prepared->requestId);
        self::assertSame($correlation, $prepared->correlationId);
        self::assertSame('operation-1', $prepared->operationId);
        self::assertSame('tenant-1', $prepared->tenantId);
        self::assertSame(['source' => ['import']], $prepared->metadata);
        self::assertSame([
            ['field' => 'department', 'before' => ['present' => true, 'value' => 'Sales'], 'after' => ['present' => true, 'value' => 'Operations'], 'masked' => false],
            ['field' => 'salary', 'before' => ['present' => true, 'value' => '[MASKED]'], 'after' => ['present' => true, 'value' => '[MASKED]'], 'masked' => true],
        ], $prepared->changes->jsonSerialize());

        $other = (new AuditEntryFactory('example/payroll'))->create('person.reviewed', 'person', '42', new AuditContext(correlationId: $correlation));
        $otherPrepared = $helper->prepare($other, $before, $after);
        self::assertSame('example/payroll', $otherPrepared->packageName);
        self::assertSame('person.reviewed', $otherPrepared->action);
        self::assertSame($correlation, $otherPrepared->correlationId);
        self::assertNull($otherPrepared->actor);
        self::assertNull($otherPrepared->requestId);
        self::assertNull($helper->prepare($other, $after, $after));
        self::assertNull($other->build()->changes);
    }
}
