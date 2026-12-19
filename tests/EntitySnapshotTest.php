<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntitySnapshot;

final class EntitySnapshotTest extends TestCase
{
    public function test_captured_values_are_detached_and_compared_by_normalized_type(): void
    {
        $model = new class extends Model
        {
            protected $casts = ['amount' => 'decimal:18', 'attributes_json' => 'array', 'ordered' => 'array'];
        };
        $model->setRawAttributes([
            'name' => 'Engineer', 'amount' => '1.123456789012345671', 'attributes_json' => '{"b":2,"a":1}',
            'ordered' => '[1,2]', 'stamp' => '2026-12-12T01:00:00+01:00',
        ]);
        $policy = new AuditPolicy([
            'name' => 'title', 'amount' => 'amount', 'attributes_json' => 'details', 'ordered' => 'list', 'stamp' => 'timestamp',
        ], normalizers: ['timestamp' => static fn (string $stamp) => new DateTimeImmutable($stamp)]);
        $before = EntitySnapshot::capture($model, $policy);
        $model->forceFill([
            'name' => 'Senior Engineer', 'amount' => '1.123456789012345672', 'attributes_json' => ['a' => 1, 'b' => 2],
            'ordered' => [2, 1], 'stamp' => '2026-12-12T00:00:00Z',
        ]);

        self::assertSame([
            'title' => 'Engineer', 'amount' => '1.123456789012345671', 'list' => [1, 2],
        ], $this->previousValues($before, EntitySnapshot::capture($model, $policy)));
    }

    public function test_snapshot_retains_original_value_across_persistence_and_failed_write(): void
    {
        $previous = Model::getConnectionResolver();
        $database = new Manager;
        $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database->bootEloquent();
        try {
            $database->getConnection()->getSchemaBuilder()->create('audit_people', static function ($table): void {
                $table->id();
                $table->string('name');
                $table->string('department');
            });
            $model = new class extends Model
            {
                protected $table = 'audit_people';

                public $timestamps = false;
            };
            $model->forceFill(['name' => 'Engineer', 'department' => 'Platform'])->saveOrFail();
            $policy = new AuditPolicy(['name' => 'designation', 'department' => 'department']);
            $before = EntitySnapshot::capture($model, $policy);

            $model->forceFill(['name' => 'Senior Engineer'])->saveOrFail();
            self::assertSame(['designation' => 'Engineer'], $this->previousValues($before, EntitySnapshot::capture($model->refresh(), $policy)));

            try {
                $model->forceFill(['name' => null])->saveOrFail();
                self::fail('The required name must reject the write.');
            } catch (QueryException) {
                self::assertSame('Senior Engineer', $model->refresh()->name);
            }
        } finally {
            if ($previous === null) {
                Model::unsetConnectionResolver();
            } else {
                Model::setConnectionResolver($previous);
            }
        }
    }

    public function test_unsupported_objects_fail_visibly(): void
    {
        $model = new class extends Model {};
        $model->setRawAttributes(['value' => new stdClass]);

        $this->expectException(InvalidArgumentException::class);
        EntitySnapshot::capture($model, new AuditPolicy(['value' => 'value']));
    }

    private function previousValues(EntitySnapshot $before, EntitySnapshot $after): array
    {
        $values = [];
        foreach ($before->changesTo($after) as $change) {
            $values[$change->field] = $change->before->value;
        }

        return $values;
    }
}
