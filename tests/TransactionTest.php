<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntityAudit;
use VnrLabs\Beehive\PlatformAuditLaravel\EntitySnapshot;
use VnrLabs\Beehive\PlatformContracts\AuditContext;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;

final class TransactionTest extends TestCase
{
    public function test_the_caller_owns_atomicity_idempotency_and_choice_of_recording_mode(): void
    {
        $previous = Model::getConnectionResolver();
        $database = new Manager;
        $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database->bootEloquent();

        try {
            $connection = $database->getConnection();
            $schema = $connection->getSchemaBuilder();
            $schema->create('audit_staff', static function ($table): void {
                $table->id();
                $table->string('designation');
            });
            $schema->create('audit_events', static fn ($table) => $table->text('payload'));
            $schema->create('processed_operations', static fn ($table) => $table->string('operation')->primary());
            $staff = new class extends Model
            {
                protected $table = 'audit_staff';

                public $timestamps = false;
            };
            $staff->forceFill(['designation' => 'Engineer'])->saveOrFail();

            $recorder = new SameConnectionRecorder($connection);
            $helper = new EntityAudit;
            $policy = new AuditPolicy(['designation' => 'designation']);
            $factory = new AuditEntryFactory('example/staff', recorder: static fn () => $recorder);
            $context = new AuditContext(correlationId: new CorrelationId('shared-correlation'), operationId: 'shared-operation');
            $builder = static fn () => $factory->create('staff.promoted', 'staff', (string) $staff->getKey(), $context);
            $update = static function (string $designation) use ($staff): Model {
                $staff->forceFill(['designation' => $designation])->saveOrFail();

                return $staff->refresh();
            };

            $promote = static function () use ($connection, $helper, $policy, $staff, $builder, $update): void {
                $connection->transaction(static function () use ($connection, $helper, $policy, $staff, $builder, $update): void {
                    if ($connection->table('processed_operations')->insertOrIgnore(['operation' => 'promotion-1']) === 0) {
                        return;
                    }

                    $helper->run($policy, $staff->refresh(), static fn () => $update('Senior Engineer'), $builder);
                });
            };

            $promote();
            $promote();
            self::assertSame('Senior Engineer', $staff->refresh()->designation);
            self::assertSame(1, $connection->table('audit_events')->count());

            $recorder->failure = new RuntimeException('fixture append failure');
            try {
                $connection->transaction(static fn () => $helper->run($policy, $staff, static fn () => $update('Lead Engineer'), $builder));
                self::fail('The required recorder failure must reach the transaction.');
            } catch (RuntimeException $failure) {
                self::assertSame($recorder->failure, $failure);
            }
            $recorder->failure = null;
            self::assertSame('Senior Engineer', $staff->refresh()->designation);
            self::assertSame(1, $connection->table('audit_events')->count());

            $operationFailure = new RuntimeException('fixture operation failed');
            try {
                $connection->transaction(static fn () => $helper->run($policy, $staff, static function () use ($update, $operationFailure): never {
                    $update('Temporary');
                    throw $operationFailure;
                }, $builder));
                self::fail('Operation failure must roll back.');
            } catch (RuntimeException $failure) {
                self::assertSame($operationFailure, $failure);
            }
            self::assertSame('Senior Engineer', $staff->refresh()->designation);
            self::assertSame(1, $connection->table('audit_events')->count());

            $connection->beginTransaction();
            $helper->run($policy, $staff, static fn () => $update('Temporary'), $builder);
            self::assertSame(1, $connection->transactionLevel());
            $connection->rollBack();
            self::assertSame('Senior Engineer', $staff->refresh()->designation);
            self::assertSame(1, $connection->table('audit_events')->count());

            $connection->transaction(static function () use ($helper, $policy, $staff, $factory, $context, $update, $recorder): void {
                $before = EntitySnapshot::capture($staff, $policy);
                $after = EntitySnapshot::capture($update('Principal Engineer'), $policy);
                $entry = $factory->create('staff.regraded', 'staff', (string) $staff->getKey(), $context);
                $helper->record($helper->prepare($entry, $before, $after), $recorder);
            });

            $events = $connection->table('audit_events')->orderBy('rowid')->pluck('payload')
                ->map(static fn (string $payload) => json_decode($payload, true, flags: JSON_THROW_ON_ERROR))->all();
            self::assertSame(['staff.promoted', 'staff.regraded'], array_column($events, 'action'));
            self::assertSame(['shared-operation', 'shared-operation'], array_column($events, 'operation'));
            self::assertSame(['shared-correlation', 'shared-correlation'], array_column($events, 'correlation'));
            self::assertSame(['present' => true, 'value' => 'Engineer'], $events[0]['changes'][0]['before']);
            self::assertSame(['present' => true, 'value' => 'Senior Engineer'], $events[0]['changes'][0]['after']);
            self::assertSame('Principal Engineer', $staff->refresh()->designation);
        } finally {
            if ($previous === null) {
                Model::unsetConnectionResolver();
            } else {
                Model::setConnectionResolver($previous);
            }
        }
    }
}

final class SameConnectionRecorder implements AuditRecorder
{
    public ?RuntimeException $failure = null;

    public function __construct(private readonly Connection $connection) {}

    public function record(AuditEntry $entry): void
    {
        $this->connection->table('audit_events')->insert([
            'payload' => json_encode([
                'action' => $entry->action,
                'operation' => $entry->operationId,
                'correlation' => $entry->correlationId?->value,
                'changes' => $entry->changes,
            ], JSON_THROW_ON_ERROR),
        ]);

        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
