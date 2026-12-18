<?php

namespace Modules\MasterData\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\MasterData\Repositories\Contracts\KatalogDataRepositoryInterface;
use Modules\MasterData\Repositories\EloquentKatalogDataRepository;
use Nwidart\Modules\Support\ModuleServiceProvider;

class MasterDataServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        parent::register();

        $this->app->bind(KatalogDataRepositoryInterface::class, EloquentKatalogDataRepository::class);
    }

    /**
     * The name of the module.
     */
    protected string $name = 'MasterData';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'masterdata';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
