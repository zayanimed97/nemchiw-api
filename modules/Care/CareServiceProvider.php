<?php

namespace Modules\Care;

use Modules\Care\Console\ExportSnapshotCommand;
use Modules\Care\Console\ImportOsmCommand;
use Modules\Care\Console\ImportSnapshotCommand;
use Modules\Shared\Providers\ModuleServiceProvider;

/** Places that can stabilise someone: hospitals, health centres, civil protection. The app keeps them offline. */
class CareServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Care';
    }

    public function boot(): void
    {
        parent::boot();
        if ($this->app->runningInConsole()) {
            $this->commands([ImportOsmCommand::class, ImportSnapshotCommand::class, ExportSnapshotCommand::class]);
        }
    }
}
