<?php

namespace Modules\Laporan\Providers;

use Illuminate\Support\ServiceProvider;

class LaporanServiceProvider extends ServiceProvider
{
    protected string $name = 'Laporan';

    protected string $nameLower = 'laporan';

    public function boot(): void
    {
        $this->registerMigrations();
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    protected function registerMigrations(): void
    {
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));
    }
}
