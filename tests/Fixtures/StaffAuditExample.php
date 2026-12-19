<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntityAudit;
use VnrLabs\Beehive\PlatformAuditLaravel\EntitySnapshot;
use VnrLabs\Beehive\PlatformContracts\AuditEntryBuilder;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;

final readonly class StaffAuditExample
{
    private AuditPolicy $policy;

    private EntityAudit $audit;

    private AuditEntryFactory $entries;

    public function __construct(private Connection $db, private AuditRecorder $recorder)
    {
        $this->policy = new AuditPolicy(
            fields: [
                'designation' => 'designation', 'department_code' => 'department',
                'salary' => 'salary', 'internal_notes' => 'notes',
            ],
            masks: ['salary' => true],
            excluded: ['internal_notes'],
        );
        $this->audit = new EntityAudit;
        $this->entries = new AuditEntryFactory('example/staff', recorder: fn () => $this->recorder);
    }

    public function promoteExplicitly(int $staffId, string $designation, int $salary): void
    {
        $this->db->transaction(function () use ($staffId, $designation, $salary): void {
            $person = $this->person($staffId);
            $before = EntitySnapshot::capture($person, $this->policy);
            $after = EntitySnapshot::capture($this->save($person, $designation, $salary), $this->policy);
            $entry = $this->audit->prepare($this->promotion($staffId), $before, $after);

            $this->audit->record($entry, $this->recorder);
        });
    }

    public function promoteWithCallback(int $staffId, string $designation, int $salary): void
    {
        $this->db->transaction(function () use ($staffId, $designation, $salary): void {
            $person = $this->person($staffId);
            $this->audit->run(
                $this->policy,
                $person,
                fn () => $this->save($person, $designation, $salary),
                fn () => $this->promotion($staffId),
            );
        });
    }

    private function person(int $staffId): Model
    {
        $model = new class extends Model
        {
            protected $table = 'example_staff';

            public $timestamps = false;
        };

        return $model->newQuery()->lockForUpdate()->findOrFail($staffId);
    }

    private function save(Model $person, string $designation, int $salary): Model
    {
        if (! $person->forceFill(['designation' => $designation, 'salary' => $salary])->save()) {
            throw new LogicException('platform-audit-laravel::errors.example_save_failed');
        }

        return $person->refresh();
    }

    private function promotion(int $staffId): AuditEntryBuilder
    {
        return $this->entries->create('staff.promoted', 'staff', (string) $staffId);
    }
}
