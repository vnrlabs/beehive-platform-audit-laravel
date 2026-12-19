<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntityAudit;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;

final class RecordingTest extends TestCase
{
    public function test_explicit_submission_uses_selected_recorder_and_skips_empty_result(): void
    {
        $helper = new EntityAudit;
        $entry = (new AuditEntryFactory('example/people'))->create('person.reviewed', 'person', '1')->build();
        $first = new CollectingRecorder;
        $second = new CollectingRecorder;

        $helper->record(null);
        $helper->record(null, $first);
        $helper->record($entry, $first);
        $helper->record($entry, $second);
        self::assertSame([$entry], $first->entries);
        self::assertSame([$entry], $second->entries);

        $this->expectExceptionMessage('platform-contracts::exceptions.audit_recorder_missing');
        $helper->record($entry);
    }

    public function test_callback_records_once_and_bubbles_a_required_failure(): void
    {
        $helper = new EntityAudit;
        $recorder = new CollectingRecorder;
        $factory = new AuditEntryFactory('example/people', recorder: static fn () => $recorder);
        $entry = static fn () => $factory->create('person.updated', 'person', '1');
        $policy = new AuditPolicy(['title' => 'title']);
        $model = new class extends Model {};
        $model->forceFill(['title' => 'Engineer']);

        self::assertSame($model, $helper->run($policy, $model, static fn () => $model->forceFill(['title' => 'Senior Engineer']), $entry));
        self::assertCount(1, $recorder->entries);
        self::assertSame('example/people', $recorder->entries[0]->packageName);
        $helper->run($policy, $model, static fn () => $model, $entry);
        self::assertCount(1, $recorder->entries);

        $failure = new RuntimeException('fixture recorder failure');
        $recorder->failure = $failure;
        try {
            $helper->run($policy, $model, static fn () => $model->forceFill(['title' => 'Lead Engineer']), $entry);
            self::fail('Recording failure must reach the caller.');
        } catch (RuntimeException $caught) {
            self::assertSame($failure, $caught);
            self::assertCount(1, $recorder->entries);
        }
    }

    public function test_failed_operation_never_resolves_a_recorder(): void
    {
        $helper = new EntityAudit;
        $failure = new RuntimeException('fixture operation failure');
        try {
            $helper->run(new AuditPolicy, null, static fn () => throw $failure, static fn () => self::fail('Must not build an entry.'));
            self::fail('Operation failure must reach the caller.');
        } catch (RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
    }
}

final class CollectingRecorder implements AuditRecorder
{
    public array $entries = [];

    public ?RuntimeException $failure = null;

    public function record(AuditEntry $entry): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->entries[] = $entry;
    }
}
