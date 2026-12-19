<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntitySnapshot;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;

final class PresenceTest extends TestCase
{
    public function test_create_update_and_logical_delete_preserve_presence(): void
    {
        $previous = Model::getConnectionResolver();
        $database = new Manager;
        $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database->bootEloquent();
        try {
            $database->getConnection()->getSchemaBuilder()->create('audit_notes', static function ($table): void {
                $table->id();
                $table->string('content')->nullable();
                $table->softDeletes();
            });
            $model = new class extends Model
            {
                use SoftDeletes;

                protected $table = 'audit_notes';

                public $timestamps = false;
            };
            $policy = new AuditPolicy(['content' => 'content']);
            $empty = EntitySnapshot::absent();
            $model->forceFill(['content' => null])->saveOrFail();
            $presentNull = EntitySnapshot::capture($model->refresh(), $policy);
            self::assertSame(
                [['present' => false], ['present' => true, 'value' => null]],
                $this->presence($empty, $presentNull),
            );

            $model->forceFill(['content' => 'Draft'])->saveOrFail();
            $before = EntitySnapshot::capture($model->refresh(), $policy);
            $model->forceFill(['content' => null])->saveOrFail();
            $after = EntitySnapshot::capture($model->refresh(), $policy);
            self::assertSame(
                [['present' => true, 'value' => 'Draft'], ['present' => true, 'value' => null]],
                $this->presence($before, $after),
            );
            self::assertCount(0, $presentNull->changesTo($after));

            self::assertTrue($model->delete());
            self::assertTrue($model->trashed());
            self::assertSame(
                [['present' => true, 'value' => null], ['present' => false]],
                $this->presence($after, $empty),
            );

            $event = (new AuditEntryFactory('example/notes'))->create('note.reviewed', 'note', '1')->build();
            self::assertNull($event->changes);
        } finally {
            if ($previous === null) {
                Model::unsetConnectionResolver();
            } else {
                Model::setConnectionResolver($previous);
            }
        }
    }

    private function presence(EntitySnapshot $before, EntitySnapshot $after): array
    {
        $change = $before->changesTo($after)->jsonSerialize()[0];

        return [$change['before'], $change['after']];
    }
}
