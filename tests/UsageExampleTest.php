<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/Fixtures/StaffAuditExample.php';
require_once __DIR__.'/TransactionTest.php';

final class UsageExampleTest extends TestCase
{
    public function test_documented_flows_produce_the_same_safe_payload_and_rollback_on_failure(): void
    {
        $previous = Model::getConnectionResolver();
        $database = new Manager;
        $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database->bootEloquent();
        try {
            $connection = $database->getConnection();
            $schema = $connection->getSchemaBuilder();
            $schema->create('example_staff', static function ($table): void {
                $table->id();
                $table->string('designation');
                $table->string('department_code');
                $table->integer('salary');
                $table->text('internal_notes');
            });
            $schema->create('audit_events', static fn ($table) => $table->text('payload'));
            $recorder = new SameConnectionRecorder($connection);
            $staff = new StaffAuditExample($connection, $recorder);
            $initial = ['designation' => 'Engineer', 'department_code' => 'PLAT', 'salary' => 1000, 'internal_notes' => 'private'];
            $connection->table('example_staff')->insert($initial);

            foreach ([$staff->promoteExplicitly(...), $staff->promoteWithCallback(...)] as $promote) {
                $connection->table('example_staff')->where('id', 1)->update($initial);
                $promote(1, 'Senior Engineer', 2000);
                $promote(1, 'Senior Engineer', 2000);

                $recorder->failure = new RuntimeException('fixture append failure');
                try {
                    $promote(1, 'Lead Engineer', 3000);
                    self::fail('Required audit failure must roll back.');
                } catch (RuntimeException $failure) {
                    self::assertSame($recorder->failure, $failure);
                }
                $recorder->failure = null;
                $person = $connection->table('example_staff')->where('id', 1)->first();
                self::assertSame('Senior Engineer', $person->designation);
                self::assertSame(2000, $person->salary);
            }

            $payloads = $connection->table('audit_events')->pluck('payload')->all();
            self::assertCount(2, $payloads);
            self::assertSame($payloads[0], $payloads[1]);
            $payload = json_decode($payloads[0], true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('staff.promoted', $payload['action']);
            self::assertNull($payload['correlation']);
            self::assertSame([
                ['field' => 'designation', 'before' => ['present' => true, 'value' => 'Engineer'], 'after' => ['present' => true, 'value' => 'Senior Engineer'], 'masked' => false],
                ['field' => 'salary', 'before' => ['present' => true, 'value' => '[MASKED]'], 'after' => ['present' => true, 'value' => '[MASKED]'], 'masked' => true],
            ], $payload['changes']);
        } finally {
            if ($previous === null) {
                Model::unsetConnectionResolver();
            } else {
                Model::setConnectionResolver($previous);
            }
        }
    }
}
