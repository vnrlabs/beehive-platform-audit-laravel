<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformAuditLaravel;

use Illuminate\Support\ServiceProvider;

final class AuditLaravelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'platform-audit-laravel');
    }
}
