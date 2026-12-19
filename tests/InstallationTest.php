<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;

final class InstallationTest extends TestCase
{
    public function test_standalone_installation_leaves_recording_to_the_host(): void
    {
        self::assertTrue(InstalledVersions::isInstalled('vnrlabs/platform-audit-laravel'));
        self::assertFalse(InstalledVersions::isInstalled('vnrlabs/platform-audit-database'));
        self::assertFalse(InstalledVersions::isInstalled('vnrlabs/ui-shell'));

        for ($boot = 0; $boot < 2; $boot++) {
            $app = Application::configure(getcwd())->create();
            try {
                $app->make(Kernel::class)->bootstrap();
                self::assertSame('The selected attribute could not be captured safely.', $app['translator']->get('platform-audit-laravel::errors.invalid_value'));
                self::assertFalse($app->bound(AuditRecorder::class));
                $recorder = new class implements AuditRecorder
                {
                    public function record(AuditEntry $entry): void
                    {
                        throw new LogicException('Boot must not record.');
                    }
                };
                $app->instance(AuditRecorder::class, $recorder);
                self::assertSame($recorder, $app->make(AuditRecorder::class));
                self::assertSame([], Model::getEventDispatcher()->getListeners('eloquent.saved: '.Model::class));
            } finally {
                restore_error_handler();
                restore_exception_handler();
            }
        }
    }
}
